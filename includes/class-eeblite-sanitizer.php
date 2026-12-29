<?php
/**
 * Server-side validation and normalization for saved email templates.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applies template schema validation and output-safety policies at every
 * server-side boundary.
 *
 * @package EEBLite_Plugin
 */
class EEBLite_Sanitizer {

	const MAX_BYTES  = 1048576;
	const MAX_BLOCKS = 100;
	const MAX_DEPTH  = 6;
	const MAX_TEXT   = 20000;

	/**
	 * Blocks of the saved template by ID while a template is being stored, otherwise null.
	 *
	 * @var array|null
	 */
	private static $stored = null;

	/**
	 * Sanitizes and validates complete email template data.
	 *
	 * Enforces the maximum payload size, validates the template mode,
	 * validates and sanitizes imported HTML or block-based content, and
	 * sanitizes the design settings. Returns a WP_Error when validation fails.
	 *
	 * Blocks and settings of the separate Pro plugin are left out, so they never
	 * reach an email or a preview. When storing a template, pass its saved
	 * versions: Pro content is then copied from there, never from the request.
	 *
	 * @param mixed      $data   Template data to validate and sanitize.
	 * @param array|null $stored Saved versions of the template, the current one first.
	 * @return array|WP_Error Sanitized template data or a validation error.
	 */
	public static function template_data( $data, $stored = null ) {
		$previous     = self::$stored;
		self::$stored = is_array( $stored ) ? self::index_stored( $stored ) : null;
		$clean        = self::clean_template_data( $data );
		if ( is_array( $clean ) && is_array( self::$stored ) ) {
			$clean = self::keep_pro_data( $clean, isset( $stored[0] ) ? $stored[0] : array() );
		}
		self::$stored = $previous;
		return $clean;
	}

	/**
	 * Sanitizes a saved template for editing or copying, with its Pro content.
	 *
	 * @param mixed $data Saved template data.
	 * @return array|WP_Error
	 */
	public static function stored_template( $data ) {
		return self::template_data( $data, array( $data ) );
	}

	/**
	 * Lists the blocks of the saved versions by ID.
	 *
	 * @param array $versions Saved versions, the current one first.
	 * @return array[] Items of array( block, whether it is in the current version ).
	 */
	private static function index_stored( $versions ) {
		$index = array();
		$walk  = function ( $blocks, $current ) use ( &$walk, &$index ) {
			foreach ( is_array( $blocks ) ? $blocks : array() as $block ) {
				if ( ! is_array( $block ) || empty( $block['id'] ) || ! is_scalar( $block['id'] ) || empty( $block['type'] ) || ! isset( $block['props'] ) || ! is_array( $block['props'] ) ) {
					continue;
				}
				if ( ! isset( $index[ $block['id'] ] ) ) {
					$index[ $block['id'] ] = array( $block, $current );
				}
				if ( isset( $block['props']['blocks'] ) ) {
					$walk( $block['props']['blocks'], $current );
				}
				foreach ( isset( $block['props']['columns'] ) && is_array( $block['props']['columns'] ) ? $block['props']['columns'] : array() as $column ) {
					$walk( is_array( $column ) && isset( $column['blocks'] ) ? $column['blocks'] : array(), $current );
				}
			}
		};
		foreach ( array_values( $versions ) as $i => $version ) {
			$walk( is_array( $version ) && isset( $version['blocks'] ) ? $version['blocks'] : array(), 0 === $i );
		}
		return $index;
	}

	/**
	 * Copies the Pro parts of the saved template that are not blocks.
	 *
	 * @param array $clean  Sanitized template data.
	 * @param mixed $stored Saved template data.
	 * @return array
	 */
	private static function keep_pro_data( $clean, $stored ) {
		if ( ! empty( $stored['design']['css'] ) && is_string( $stored['design']['css'] ) ) {
			$clean['design']['css'] = $stored['design']['css'];
		}
		foreach ( array( 'globalRegistry', 'savedBlocks' ) as $key ) {
			if ( ! empty( $stored[ $key ] ) && is_array( $stored[ $key ] ) ) {
				$clean[ $key ] = $stored[ $key ];
			}
		}
		return $clean;
	}

	/**
	 * Whether a block belongs to the separate Pro plugin.
	 *
	 * @param string $type  Block type.
	 * @param array  $props Block properties.
	 * @return bool
	 */
	private static function is_pro_block( $type, $props ) {
		return in_array( $type, array( 'social', 'video', 'signature', 'testimonial', 'table' ), true )
			|| ( 'woo' === $type && isset( $props['subtype'] ) && 'subscription' === $props['subtype'] );
	}

	/**
	 * Copies the Pro settings of an ordinary block from its saved version.
	 *
	 * The link to a Pro global block is kept only when the block was not edited,
	 * otherwise Pro would replace the edit with the global version.
	 *
	 * @param array  $block   Sanitized block.
	 * @param string $subtype Block subtype.
	 * @param array  $schema  Property schema of the block.
	 * @param int    $depth   Current nesting depth.
	 * @return array
	 */
	private static function keep_pro_settings( $block, $subtype, $schema, $depth ) {
		$saved = isset( self::$stored[ $block['id'] ] ) ? self::$stored[ $block['id'] ] : null;
		if ( ! $saved || ! $saved[1] || $saved[0]['type'] !== $block['type'] ) {
			return $block;
		}
		$saved = $saved[0];
		if ( ! empty( $saved['globalId'] ) && is_scalar( $saved['globalId'] ) ) {
			$count = 0;
			$props = self::sanitize_props( $block['type'], $subtype, $saved['props'], $schema, $depth, $count );
			if ( $props == $block['props'] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- The order of the settings does not matter.
				$block['globalId'] = (string) $saved['globalId'];
			}
		}
		foreach ( array( 'customClass', 'responsive' ) as $key ) {
			if ( ! empty( $saved['props'][ $key ] ) ) {
				$block['props'][ $key ] = $saved['props'][ $key ];
			}
		}
		return $block;
	}

	/**
	 * Validates and sanitizes template data. See template_data().
	 *
	 * @param mixed $data Template data.
	 * @return array|WP_Error
	 */
	private static function clean_template_data( $data ) {
		if ( ! is_array( $data ) ) {
			return self::error( 'eeblite_invalid_data', __( 'Template data must be an object.', 'easy-email-builder-lite' ) );
		}

		$json = wp_json_encode( $data );
		if ( false === $json || strlen( $json ) > self::MAX_BYTES ) {
			return self::error( 'eeblite_template_too_large', __( 'The template is too large to save.', 'easy-email-builder-lite' ) );
		}

		$mode = isset( $data['mode'] ) && is_string( $data['mode'] ) ? sanitize_key( $data['mode'] ) : ( isset( $data['mode'] ) ? '' : 'blocks' );
		if ( 'html' === $mode ) {
			if ( ! isset( $data['html'] ) || ! is_string( $data['html'] ) ) {
				return self::error( 'eeblite_invalid_html', __( 'The HTML template is missing its document.', 'easy-email-builder-lite' ) );
			}

			$validation = EEBLite_Html_Importer::validate( $data['html'] );
			if ( empty( $validation['valid'] ) ) {
				return self::error( 'eeblite_invalid_html', __( 'The imported HTML failed validation.', 'easy-email-builder-lite' ), array( 'errors' => $validation['errors'] ) );
			}

			$html = self::sanitize_html( $data['html'] );
			return array(
				'mode'   => 'html',
				'html'   => $html,
				'blocks' => array(),
				'design' => self::sanitize_design( isset( $data['design'] ) && is_array( $data['design'] ) ? $data['design'] : array() ),
			);
		}

		if ( 'blocks' !== $mode || ! isset( $data['blocks'] ) || ! is_array( $data['blocks'] ) ) {
			return self::error( 'eeblite_invalid_data', __( 'The template block structure is invalid.', 'easy-email-builder-lite' ) );
		}

		$count  = 0;
		$blocks = self::sanitize_block_list( $data['blocks'], 0, $count );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}

		return array(
			'mode'   => 'blocks',
			'blocks' => $blocks,
			'design' => self::sanitize_design( isset( $data['design'] ) && is_array( $data['design'] ) ? $data['design'] : array() ),
		);
	}

	/**
	 * Recursively sanitizes context data for template rendering.
	 *
	 * Removes keys ending in '_html' and preserves scalar and null values.
	 * Recursively processes nested arrays and replaces unsupported value types
	 * with empty strings.
	 *
	 * @param mixed $context Context data to sanitize.
	 * @return array Sanitized context data.
	 */
	public static function context( $context ) {
		if ( ! is_array( $context ) ) {
			return array();
		}

		$clean = array();
		foreach ( $context as $key => $value ) {
			if ( is_string( $key ) && '_html' === substr( $key, -5 ) ) {
				continue;
			}
			$clean[ $key ] = is_array( $value ) ? self::context( $value ) : ( is_scalar( $value ) || null === $value ? $value : '' );
		}

		return $clean;
	}

	/**
	 * Sanitizes a list of template blocks.
	 *
	 * Enforces maximum nesting depth and block-count limits, sanitizes each
	 * block, skips blocks of the Pro plugin that are not in the saved template,
	 * and propagates any other WP_Error returned during validation.
	 *
	 * @param mixed $blocks List of template blocks to sanitize.
	 * @param int   $depth  Current nesting depth.
	 * @param int   $count  Reference to the running block count.
	 * @return array|WP_Error Sanitized block list or a validation error.
	 */
	private static function sanitize_block_list( $blocks, $depth, &$count ) {
		if ( $depth > self::MAX_DEPTH ) {
			return self::error( 'eeblite_template_too_deep', __( 'The template has too many nested blocks.', 'easy-email-builder-lite' ) );
		}
		if ( ! is_array( $blocks ) || count( $blocks ) > self::MAX_BLOCKS ) {
			return self::error( 'eeblite_too_many_blocks', __( 'The template contains too many blocks.', 'easy-email-builder-lite' ) );
		}

		$out = array();
		foreach ( $blocks as $block ) {
			++$count;
			if ( $count > self::MAX_BLOCKS ) {
				return self::error( 'eeblite_too_many_blocks', __( 'The template contains too many blocks.', 'easy-email-builder-lite' ) );
			}

			$clean = self::sanitize_block( $block, $depth, $count );
			if ( is_wp_error( $clean ) ) {
				if ( 'eeblite_pro_block' === $clean->get_error_code() ) {
					continue;
				}
				return $clean;
			}
			$out[] = $clean;
		}

		return $out;
	}

	/**
	 * Validates and sanitizes a single template block.
	 *
	 * Checks the block structure and supported type,
	 * resolves the property schema, sanitizes the properties, and generates
	 * an ID when one is missing or invalid.
	 *
	 * @param mixed $block Block data to validate and sanitize.
	 * @param int   $depth Current nesting depth.
	 * @param int   $count Reference to the running block count.
	 * @return array|WP_Error Sanitized block data or a validation error.
	 */
	private static function sanitize_block( $block, $depth, &$count ) {
		if ( ! is_array( $block ) || empty( $block['type'] ) || ! is_array( isset( $block['props'] ) ? $block['props'] : array() ) ) {
			return self::error( 'eeblite_invalid_block', __( 'A template block has an invalid structure.', 'easy-email-builder-lite' ) );
		}

		if ( ! is_string( $block['type'] ) ) {
			return self::error( 'eeblite_invalid_block_type', __( 'The template contains an unsupported block type.', 'easy-email-builder-lite' ) );
		}
		$type  = sanitize_key( $block['type'] );
		$props = isset( $block['props'] ) ? $block['props'] : array();
		if ( self::is_pro_block( $type, $props ) ) {
			$id    = isset( $block['id'] ) && is_scalar( $block['id'] ) ? (string) $block['id'] : '';
			$saved = isset( self::$stored[ $id ] ) ? self::$stored[ $id ][0] : null;
			if ( $saved && $saved['type'] === $type && self::is_pro_block( $type, $saved['props'] ) ) {
				return $saved;
			}
			return self::error( 'eeblite_pro_block', __( 'This block was made with Easy Email Builder Pro.', 'easy-email-builder-lite' ) );
		}
		$known = array( 'header', 'brandlogo', 'heading', 'text', 'image', 'button', 'divider', 'spacer', 'html', 'section', 'group', 'rating', 'iconlist', 'gallery', 'progress', 'footer', 'woo' );
		if ( ! in_array( $type, $known, true ) ) {
			return self::error( 'eeblite_invalid_block_type', __( 'The template contains an unsupported block type.', 'easy-email-builder-lite' ) );
		}

		$subtype = 'woo' === $type && isset( $props['subtype'] ) && is_string( $props['subtype'] ) ? sanitize_key( $props['subtype'] ) : '';

		$schema = self::block_schema( $type, $subtype );
		if ( null === $schema ) {
			return self::error( 'eeblite_invalid_block_subtype', __( 'The template contains an unsupported block subtype.', 'easy-email-builder-lite' ) );
		}

		$clean_props = self::sanitize_props( $type, $subtype, $props, $schema, $depth, $count );
		if ( is_wp_error( $clean_props ) ) {
			return $clean_props;
		}

		$id = isset( $block['id'] ) && is_scalar( $block['id'] ) ? sanitize_html_class( (string) $block['id'] ) : '';
		if ( '' === $id ) {
			$id = 'eb-' . str_replace( '-', '', wp_generate_uuid4() );
		}

		$clean = array(
			'id'    => substr( $id, 0, 64 ),
			'type'  => $type,
			'props' => $clean_props,
		);
		return null === self::$stored ? $clean : self::keep_pro_settings( $clean, $subtype, $schema, $depth );
	}

	/**
	 * Retrieves the property schema for a supported block type and subtype.
	 *
	 * Returns the schema defining allowed properties and their sanitization
	 * rules. WooCommerce blocks use subtype-specific schemas and include
	 * the subtype property in the returned schema.
	 *
	 * @param string $type    Block type.
	 * @param string $subtype Block subtype, primarily used for WooCommerce blocks.
	 * @return array|null Property schema, or null when the type or subtype is unsupported.
	 */
	private static function block_schema( $type, $subtype ) {
		$schemas = array(
			'header'    => array(
				'text'        => 'richtext',
				'bg'          => 'color',
				'color'       => 'color',
				'fontSize'    => 'int:8:72',
				'align'       => 'enum:left|center|right',
				'padY'        => 'int:0:100',
				'bgImage'     => 'url',
				'bgPosition'  => 'enum:center|top|bottom|left|right',
				'bgPositionX' => 'int:0:100',
				'bgPositionY' => 'int:0:100',
				'overlay'     => 'color',
				'layout'      => 'enum:text_only|logo_only|logo_text',
				'logo'        => 'url',
				'logoHeight'  => 'int:1:200',
				'gradient'    => 'gradient',
			),
			'brandlogo' => array(
				'src'   => 'url',
				'link'  => 'url',
				'width' => 'int:1:1200',
				'align' => 'enum:left|center|right',
				'padY'  => 'int:0:100',
			),
			'heading'   => array(
				'text'          => 'richtext',
				'color'         => 'color',
				'bg'            => 'color',
				'fontSize'      => 'int:8:96',
				'align'         => 'enum:left|center|right',
				'bold'          => 'bool',
				'padY'          => 'int:0:100',
				'fontFamily'    => 'font',
				'fontWeight'    => 'int:0:900',
				'letterSpacing' => 'float:-10:30',
				'textTransform' => 'enum:none|uppercase|capitalize|lowercase',
				'lineHeight'    => 'float:0.8:3',
				'padding'       => 'spacing',
				'margin'        => 'spacing',
			),
			'text'      => array(
				'text'          => 'richtext',
				'color'         => 'color',
				'bg'            => 'color',
				'fontSize'      => 'int:8:72',
				'align'         => 'enum:left|center|right',
				'padY'          => 'int:0:100',
				'lineHeight'    => 'float:0.8:3',
				'fontFamily'    => 'font',
				'fontWeight'    => 'int:0:900',
				'letterSpacing' => 'float:-10:30',
				'textTransform' => 'enum:none|uppercase|capitalize|lowercase',
				'padding'       => 'spacing',
				'margin'        => 'spacing',
			),
			'image'     => array(
				'src'       => 'url',
				'alt'       => 'text',
				'link'      => 'url',
				'align'     => 'enum:left|center|right',
				'padY'      => 'int:0:100',
				'radius'    => 'int:0:80',
				'width'     => 'int:10:100',
				'fullBleed' => 'bool',
				'padding'   => 'spacing',
				'margin'    => 'spacing',
			),
			'button'    => array(
				'text'        => 'richtext',
				'link'        => 'url',
				'bg'          => 'color',
				'color'       => 'color',
				'align'       => 'enum:left|center|right',
				'radius'      => 'int:0:80',
				'padY'        => 'int:0:100',
				'fontSize'    => 'int:8:72',
				'borderWidth' => 'int:0:12',
				'borderColor' => 'color',
				'fullWidth'   => 'bool',
				'uppercase'   => 'bool',
				'shadow'      => 'bool',
				'padding'     => 'spacing',
				'margin'      => 'spacing',
			),
			'divider'   => array(
				'color'     => 'color',
				'bg'        => 'color',
				'thickness' => 'int:1:12',
				'padY'      => 'int:0:100',
			),
			'spacer'    => array( 'height' => 'int:0:500' ),
			'html'      => array( 'code' => 'html' ),
			'section'   => array(
				'padY'          => 'int:0:100',
				'padX'          => 'int:0:100',
				'bg'            => 'color',
				'gradient'      => 'gradient',
				'bgImage'       => 'url',
				'bgPosition'    => 'enum:center|top|bottom|left|right',
				'bgPositionX'   => 'int:0:100',
				'bgPositionY'   => 'int:0:100',
				'marginY'       => 'int:0:100',
				'valign'        => 'enum:top|middle|bottom',
				'stackOnMobile' => 'bool',
				'columns'       => 'columns',
				'padding'       => 'spacing',
				'margin'        => 'spacing',
			),
			'group'     => array(
				'bg'           => 'color',
				'gradient'     => 'gradient',
				'bgImage'      => 'url',
				'bgPosition'   => 'enum:center|top|bottom|left|right',
				'bgPositionX'  => 'int:0:100',
				'bgPositionY'  => 'int:0:100',
				'padX'         => 'int:0:100',
				'padY'         => 'int:0:100',
				'marginY'      => 'int:0:100',
				'widthMode'    => 'enum:container|full',
				'radius'       => 'int:0:80',
				'roundCorners' => 'enum:all|top|bottom',
				'blocks'       => 'blocks',
				'padding'      => 'spacing',
				'margin'       => 'spacing',
			),
			'rating'    => array(
				'value'    => 'int:0:10',
				'max'      => 'int:1:10',
				'label'    => 'richtext',
				'color'    => 'color',
				'bg'       => 'color',
				'align'    => 'enum:left|center|right',
				'padY'     => 'int:0:100',
				'fontSize' => 'int:8:48',
			),
			'iconlist'  => array(
				'items'      => 'icon_items',
				'raw'        => 'text',
				'color'      => 'color',
				'bg'         => 'color',
				'fontSize'   => 'int:8:72',
				'fontWeight' => 'int:0:900',
				'padY'       => 'int:0:100',
			),
			'gallery'   => array(
				'images'  => 'url_list',
				'alts'    => 'text_list',
				'image1'  => 'url',
				'image2'  => 'url',
				'image3'  => 'url',
				'columns' => 'int:1:4',
				'gap'     => 'int:0:40',
				'bg'      => 'color',
				'padY'    => 'int:0:100',
				'radius'  => 'int:0:80',
			),
			'progress'  => array(
				'label'   => 'richtext',
				'percent' => 'int:0:100',
				'color'   => 'color',
				'bg'      => 'color',
				'track'   => 'color',
				'padY'    => 'int:0:100',
			),
			'footer'    => array(
				'text'        => 'richtext',
				'layout'      => 'enum:none|logo_only|text_only|logo_text',
				'logo'        => 'url',
				'logoHeight'  => 'int:1:200',
				'brandName'   => 'text',
				'unsub'       => 'richtext',
				'unsubUrl'    => 'url',
				'color'       => 'color',
				'bg'          => 'color',
				'bgImage'     => 'url',
				'bgPosition'  => 'enum:center|top|bottom|left|right',
				'bgPositionX' => 'int:0:100',
				'bgPositionY' => 'int:0:100',
				'fontSize'    => 'int:8:48',
				'padY'        => 'int:0:100',
			),
		);

		if ( 'woo' !== $type ) {
			return isset( $schemas[ $type ] ) ? $schemas[ $type ] : null;
		}

		$woo = array(
			'product'       => array(
				'source'      => 'enum:dynamic|specific',
				'productId'   => 'int:0:2147483647',
				'image'       => 'url',
				'name'        => 'richtext',
				'price'       => 'richtext',
				'description' => 'richtext',
				'buttonText'  => 'richtext',
				'link'        => 'url',
				'accent'      => 'color',
				'preview'     => 'preview',
			),
			'order'         => array(
				'title'    => 'richtext',
				'number'   => 'richtext',
				'date'     => 'richtext',
				'items'    => 'richtext',
				'subtotal' => 'richtext',
				'shipping' => 'richtext',
				'discount' => 'richtext',
				'tax'      => 'richtext',
				'total'    => 'richtext',
				'accent'   => 'color',
			),
			'customer'      => array(
				'title'   => 'richtext',
				'name'    => 'richtext',
				'email'   => 'richtext',
				'phone'   => 'richtext',
				'address' => 'richtext',
				'accent'  => 'color',
			),
			'coupon'        => array(
				'source'   => 'enum:dynamic|specific',
				'couponId' => 'int:0:2147483647',
				'title'    => 'richtext',
				'code'     => 'richtext',
				'amount'   => 'richtext',
				'expiry'   => 'richtext',
				'note'     => 'richtext',
				'accent'   => 'color',
			),
			'shipping'      => array(
				'title'    => 'richtext',
				'method'   => 'richtext',
				'address'  => 'richtext',
				'tracking' => 'url',
				'accent'   => 'color',
			),
			'payment'       => array(
				'title'  => 'richtext',
				'method' => 'richtext',
				'last4'  => 'richtext',
				'accent' => 'color',
			),
			'store_address' => array(
				'source'  => 'enum:dynamic|woocommerce',
				'title'   => 'richtext',
				'name'    => 'richtext',
				'address' => 'richtext',
				'phone'   => 'richtext',
				'email'   => 'richtext',
				'accent'  => 'color',
			),
		);

		return isset( $woo[ $subtype ] ) ? array_merge( array( 'subtype' => 'enum:product|order|customer|coupon|shipping|payment|store_address' ), $woo[ $subtype ] ) : null;
	}

	/**
	 * Sanitizes block properties according to their schema and supported settings.
	 *
	 * Sanitizes conditions, schema-defined
	 * fields, spacing values, and mobile-specific properties. Propagates
	 * WP_Error results returned by nested sanitization methods.
	 *
	 * @param string $type    Block type.
	 * @param string $subtype Block subtype.
	 * @param array  $props   Block properties to sanitize.
	 * @param array  $schema  Property schema defining supported fields and rules.
	 * @param int    $depth   Current nesting depth.
	 * @param int    $count   Reference to the running block count.
	 * @return array|WP_Error Sanitized properties or a sanitization error.
	 */
	private static function sanitize_props( $type, $subtype, $props, $schema, $depth, &$count ) {
		$clean = array();
		if ( isset( $props['condition'] ) && is_array( $props['condition'] ) ) {
			$clean['condition'] = array(
				'enabled' => self::bool_value( isset( $props['condition']['enabled'] ) ? $props['condition']['enabled'] : false ),
				'expr'    => self::text_value( isset( $props['condition']['expr'] ) ? $props['condition']['expr'] : '', 160 ),
			);
		}

		if ( ! empty( $schema ) ) {
			foreach ( $schema as $key => $rule ) {
				if ( ! array_key_exists( $key, $props ) ) {
					continue;
				}
				$value       = $props[ $key ];
				$clean_value = self::sanitize_field( $key, $value, $rule, $type, $subtype, $depth, $count );
				if ( is_wp_error( $clean_value ) ) {
					return $clean_value;
				}
				if ( null !== $clean_value ) {
					$clean[ $key ] = $clean_value;
				}
			}
		}

		if ( ! empty( $props ) ) {
			foreach ( array( 'padding', 'margin' ) as $box_key ) {
				if ( isset( $props[ $box_key ] ) ) {
					$clean[ $box_key ] = self::sanitize_field( $box_key, $props[ $box_key ], 'spacing', $type, $subtype, $depth, $count );
				}
			}
		}

		if ( isset( $props['mobile'] ) && is_array( $props['mobile'] ) ) {
			$allowed      = array( 'color', 'bg', 'borderColor', 'track', 'accent', 'fontSize', 'fontWeight', 'fontFamily', 'lineHeight', 'letterSpacing', 'textTransform', 'align', 'bold', 'padY', 'padX', 'marginY', 'radius', 'roundCorners', 'width', 'height', 'thickness', 'borderWidth', 'logoHeight', 'fullBleed', 'fullWidth', 'uppercase', 'shadow', 'widthMode', 'valign', 'padding', 'margin' );
			$mobile       = array_intersect_key( $props['mobile'], array_flip( $allowed ) );
			$clean_mobile = self::sanitize_props( $type, $subtype, array_diff_key( $mobile, array_flip( array( 'padding', 'margin' ) ) ), $schema, $depth, $count );
			if ( is_wp_error( $clean_mobile ) ) {
				return $clean_mobile;
			}
			foreach ( array( 'padding', 'margin' ) as $box_key ) {
				if ( isset( $mobile[ $box_key ] ) ) {
					$clean_mobile[ $box_key ] = self::sanitize_field( $box_key, $mobile[ $box_key ], 'spacing', $type, $subtype, $depth, $count );
				}
			}
			if ( $clean_mobile ) {
				$clean['mobile'] = $clean_mobile;
			}
		}
		return $clean;
	}

	/**
	 * Sanitizes a property value according to its validation rule.
	 *
	 * Supports text, URLs, colors, spacing, booleans, fonts, gradients,
	 * nested blocks and columns, icon items, previews,
	 * HTML, enumerated values, and numeric ranges.
	 *
	 * @param string $key     Property key.
	 * @param mixed  $value   Property value to sanitize.
	 * @param string $rule    Sanitization rule.
	 * @param string $type    Block type.
	 * @param string $subtype Block subtype.
	 * @param int    $depth   Current nesting depth.
	 * @param int    $count   Reference to the running block count.
	 * @return mixed|WP_Error Sanitized property value, null for unsupported rules, or a sanitization error.
	 */
	private static function sanitize_field( $key, $value, $rule, $type, $subtype, $depth, &$count ) {
		if ( 'text' === $rule ) {
			if ( self::contains_reset_link( is_scalar( $value ) ? (string) $value : '' ) && ( 'alt' === $key || ( 'woo' === $type && 'email' === $key ) ) ) {
				return '';
			}
			return self::text_value( $value );
		}
		if ( 'richtext' === $rule ) {
			return self::richtext_value( $value );
		}
		if ( 'url' === $rule ) {
			$allow_reset = in_array( $key, array( 'link', 'unsubUrl', 'tracking' ), true );
			return self::url_value( $value, $allow_reset );
		}
		if ( 'color' === $rule ) {
			// A blank WooCommerce accent means "use the brand colour", so it must stay blank.
			if ( 'accent' === $key && ( ! is_string( $value ) || '' === trim( $value ) ) ) {
				return '';
			}
			return self::color_value( $value );
		}
		if ( 'spacing' === $rule ) {
			if ( ! is_array( $value ) ) {
				return array(
					'top'    => 0,
					'right'  => 0,
					'bottom' => 0,
					'left'   => 0,
				);
			}

			$spacing = array();

			foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
				$spacing[ $side ] = self::number_value(
					isset( $value[ $side ] ) ? $value[ $side ] : 0,
					0,
					200,
					true
				);
			}

			return $spacing;
		}
		if ( 'bool' === $rule ) {
			return self::bool_value( $value );
		}
		if ( 'font' === $rule ) {
			return self::font_value( $value );
		}
		if ( 'gradient' === $rule ) {
			return self::gradient_value( $value );
		}
		if ( 'blocks' === $rule ) {
			return self::sanitize_block_list( $value, $depth + 1, $count );
		}
		if ( 'columns' === $rule ) {
			return self::sanitize_columns( $value, $depth, $count );
		}
		if ( 'icon_items' === $rule ) {
			return self::sanitize_icon_items( $value );
		}
		if ( 'url_list' === $rule ) {
			return self::sanitize_url_list( $value );
		}
		if ( 'text_list' === $rule ) {
			$texts = array();
			foreach ( array_slice( is_array( $value ) ? array_values( $value ) : array(), 0, 30 ) as $item ) {
				$texts[] = self::text_value( $item, 300 );
			}
			return $texts;
		}
		if ( 'preview' === $rule ) {
			return self::sanitize_preview( $value );
		}
		if ( 'html' === $rule ) {
			return is_string( $value ) ? self::sanitize_html( $value, false ) : '';
		}
		if ( 0 === strpos( $rule, 'enum:' ) ) {
			$choices = explode( '|', substr( $rule, 5 ) );
			return is_scalar( $value ) && in_array( (string) $value, $choices, true ) ? (string) $value : $choices[0];
		}
		if ( preg_match( '/^(int|float):(-?[0-9.]+):(-?[0-9.]+)$/', $rule, $matches ) ) {
			return self::number_value( $value, (float) $matches[2], (float) $matches[3], 'int' === $matches[1] );
		}

		return null;
	}

	/**
	 * Sanitizes column definitions and their nested blocks.
	 *
	 * Limits the number of columns to four, validates each column's width,
	 * and sanitizes its blocks while propagating any WP_Error results.
	 *
	 * @param mixed $columns Column definitions to sanitize.
	 * @param int   $depth   Current nesting depth.
	 * @param int   $count   Reference to the running block count.
	 * @return array|WP_Error Sanitized columns or a sanitization error.
	 */
	private static function sanitize_columns( $columns, $depth, &$count ) {
		if ( ! is_array( $columns ) ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $columns, 0, 4 ) as $column ) {
			if ( ! is_array( $column ) ) {
				continue;
			}
			$blocks = self::sanitize_block_list( isset( $column['blocks'] ) ? $column['blocks'] : array(), $depth + 1, $count );
			if ( is_wp_error( $blocks ) ) {
				return $blocks;
			}
			$out[] = array(
				'width'  => self::number_value( isset( $column['width'] ) ? $column['width'] : 50, 1, 100, true ),
				'blocks' => $blocks,
			);
		}
		return $out;
	}

	/**
	 * Sanitizes a list of icon items.
	 *
	 * Validates each item, limits the list to 30 entries, and sanitizes
	 * the ID, icon, and text values.
	 *
	 * @param mixed $items Icon items to sanitize.
	 * @return array<int, array{id: string, icon: string, text: string}> Sanitized icon items.
	 */
	private static function sanitize_icon_items( $items ) {
		if ( ! is_array( $items ) ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $items, 0, 30 ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$out[] = array(
				'id'   => isset( $item['id'] ) && is_scalar( $item['id'] ) ? substr( sanitize_html_class( (string) $item['id'] ), 0, 64 ) : '',
				'icon' => self::text_value( isset( $item['icon'] ) ? $item['icon'] : '', 100 ),
				'text' => self::richtext_value( isset( $item['text'] ) ? $item['text'] : '' ),
				'link' => self::url_value( isset( $item['link'] ) ? $item['link'] : '', true ),
			);
		}
		return $out;
	}

	/**
	 * Sanitizes the gallery image list.
	 *
	 * @param mixed $items Image URLs.
	 * @return string[]
	 */
	private static function sanitize_url_list( $items ) {
		if ( ! is_array( $items ) ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $items, 0, 30 ) as $item ) {
			$url = self::url_value( $item, false );
			if ( '' !== $url ) {
				$out[] = $url;
			}
		}
		return $out;
	}

	/**
	 * Sanitizes product preview data.
	 *
	 * Sanitizes the name and price as text and validates the image URL.
	 *
	 * @param mixed $preview Product preview data to sanitize.
	 * @return array{name: string, price: string, image: string} Sanitized preview data.
	 */
	private static function sanitize_preview( $preview ) {
		if ( ! is_array( $preview ) ) {
			return array();
		}
		return array(
			'name'  => self::text_value( isset( $preview['name'] ) ? $preview['name'] : '' ),
			'price' => self::text_value( isset( $preview['price'] ) ? $preview['price'] : '' ),
			'image' => self::url_value( isset( $preview['image'] ) ? $preview['image'] : '', false ),
		);
	}

	/**
	 * Sanitizes email template design settings.
	 *
	 * Validates the content width, selects an allowed font, sanitizes the
	 * background color.
	 *
	 * @param mixed $design Design settings to sanitize.
	 * @return array{width: int, font: string, bg: string} Sanitized design settings.
	 */
	private static function sanitize_design( $design ) {
		$fonts = self::allowed_fonts();
		$font  = isset( $design['font'] ) && in_array( $design['font'], $fonts, true ) ? $design['font'] : $fonts[0];
		return array(
			'width' => self::number_value( isset( $design['width'] ) ? $design['width'] : 600, 320, 700, true ),
			'font'  => $font,
			'bg'    => self::color_value( isset( $design['bg'] ) ? $design['bg'] : '#F0F2F5' ),
		);
	}

	/**
	 * Returns the list of supported font stacks.
	 *
	 * @return array<int, string> Allowlisted font stacks.
	 */
	private static function allowed_fonts() {
		return array(
			'Arial, Helvetica, sans-serif',
			"Georgia, 'Times New Roman', serif",
			"'Trebuchet MS', Tahoma, sans-serif",
			'Verdana, Geneva, sans-serif',
			'Tahoma, Geneva, sans-serif',
		);
	}

	/**
	 * Returns an allowlisted font stack or the default font.
	 *
	 * @param mixed $value Font stack to validate.
	 * @return string Validated font stack or the default font.
	 */
	public static function font_or_default( $value ) {
		$fonts = self::allowed_fonts();
		return is_string( $value ) && in_array( $value, $fonts, true ) ? $value : $fonts[0];
	}

	/**
	 * Sanitizes a font value while preserving the inherit keyword.
	 *
	 * Returns the supplied font when it is allowlisted; otherwise,
	 * returns the default font stack.
	 *
	 * @param mixed $value Font value to sanitize.
	 * @return string Sanitized font value.
	 */
	private static function font_value( $value ) {
		$fonts = self::allowed_fonts();
		if ( 'inherit' === $value ) {
			return 'inherit';
		}
		return self::font_or_default( $value );
	}

	/**
	 * Validates, clamps, and converts a numeric value.
	 *
	 * Returns the minimum value for non-numeric or non-finite input.
	 * Optionally rounds the result to an integer.
	 *
	 * @param mixed     $value   Numeric value to validate.
	 * @param int|float $min Minimum allowed value.
	 * @param int|float $max Maximum allowed value.
	 * @param bool      $integer  Whether to return a rounded integer.
	 * @return int|float Clamped numeric value.
	 */
	private static function number_value( $value, $min, $max, $integer ) {
		if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) ) {
			return $min;
		}
		$value = max( $min, min( $max, (float) $value ) );
		return $integer ? (int) round( $value ) : $value;
	}

	/**
	 * Converts supported values to a boolean.
	 *
	 * Returns true only for the boolean true, integer 1, string '1',
	 * or string 'true'.
	 *
	 * @param mixed $value Value to evaluate.
	 * @return bool True when the value matches a supported truthy value; otherwise, false.
	 */
	private static function bool_value( $value ) {
		return true === $value || 1 === $value || '1' === $value || 'true' === $value;
	}

	/**
	 * Sanitizes a scalar value as text and limits its length.
	 *
	 * Uses multibyte string handling when available and returns an empty
	 * string for non-scalar input.
	 *
	 * @param mixed $value Text value to sanitize.
	 * @param int   $max   Maximum number of characters to return.
	 * @return string Sanitized text.
	 */
	private static function text_value( $value, $max = self::MAX_TEXT ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = sanitize_textarea_field( (string) $value );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $max );
		}
		return substr( $text, 0, $max );
	}

	/**
	 * Whether a rich-text value contains HTML tags (as opposed to plain text).
	 *
	 * @param string $value Value to inspect.
	 * @return bool
	 */
	public static function has_markup( $value ) {
		return (bool) preg_match( '/<[a-z][^>]*>/i', (string) $value );
	}

	/**
	 * Returns the plain-text form of a value that has no tags.
	 *
	 * Values saved by earlier versions hold encoded entities ("Tom &amp;amp; Jerry").
	 * They are stored decoded and escaped once, at output. A value whose decoded
	 * form would look like markup is left encoded so it keeps displaying literally.
	 *
	 * @param string $value Value without HTML tags.
	 * @return string
	 */
	public static function plain_text( $value ) {
		$value   = (string) $value;
		$decoded = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return self::has_markup( $decoded ) ? $value : $decoded;
	}

	/**
	 * Sanitizes editable text that may contain inline formatting HTML.
	 *
	 * Allows links and simple inline formatting while stripping scripts,
	 * stylesheets, event attributes, and unsafe protocols.
	 *
	 * @param mixed $value Value to sanitize.
	 * @return string Sanitized inline HTML.
	 */
	private static function richtext_value( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$html = (string) $value;
		if ( function_exists( 'mb_substr' ) ) {
			$html = mb_substr( $html, 0, self::MAX_TEXT );
		} else {
			$html = substr( $html, 0, self::MAX_TEXT );
		}
		if ( ! self::has_markup( $html ) ) {
			return self::plain_text( wp_check_invalid_utf8( $html ) );
		}
		$html = preg_replace( '/<style\b[^>]*>.*?<\/style\s*>/is', '', $html );
		$html = self::strip_reset_link_attributes( $html );
		return wp_kses( $html, self::allowed_html_tags(), array( 'http', 'https', 'mailto', 'tel' ) );
	}

	/**
	 * Validates and normalizes a CSS color value.
	 *
	 * Supports hexadecimal colors, RGB/RGBA values, and transparent.
	 * Returns black when the supplied value is invalid or unsupported.
	 *
	 * @param mixed $value Color value to validate.
	 * @return string Validated color value or the default black color.
	 */
	private static function color_value( $value ) {
		if ( ! is_string( $value ) ) {
			return '#000000';
		}
		$value = trim( $value );
		if ( 'transparent' === strtolower( $value ) ) {
			return 'transparent';
		}
		if ( preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value ) ) {
			return $value;
		}
		if ( preg_match( '/^rgba?\(\s*(\d+(?:\.\d+)?)(%)?\s*,\s*(\d+(?:\.\d+)?)(%)?\s*,\s*(\d+(?:\.\d+)?)(%)?(?:\s*,\s*(0|1|0?\.\d+))?\s*\)$/i', $value, $matches ) ) {
			for ( $index = 1; $index <= 5; $index += 2 ) {
				$maximum = ! empty( $matches[ $index + 1 ] ) ? 100 : 255;
				if ( (float) $matches[ $index ] > $maximum ) {
					return '#000000';
				}
			}
			return $value;
		}
		return '#000000';
	}

	/**
	 * Validates and sanitizes a URL or dynamic merge-tag value.
	 *
	 * Supports approved URL protocols and valid merge-tag expressions.
	 * Password-reset link placeholders are accepted only when explicitly
	 * permitted by the caller.
	 *
	 * @param mixed $value           URL or merge-tag value to validate.
	 * @param bool  $allow_reset_link Whether to allow the password-reset link placeholder.
	 * @return string Sanitized URL or merge-tag value, or an empty string when invalid.
	 */
	public static function url_value( $value, $allow_reset_link = false ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( '' === $value || '#' === $value ) {
			return $value;
		}
		if ( preg_match( '/^\{\{\s*[a-zA-Z0-9_]+\.[a-zA-Z0-9_]+(?:\|[^{}]*)?\s*\}\}$/', $value ) ) {
			if ( self::contains_reset_link( $value ) && ! $allow_reset_link ) {
				return '';
			}
			return $value;
		}
		if ( self::contains_reset_link( $value ) ) {
			$pattern = '/^\{\{\s*user\.reset_password_link\s*\}\}$/i';
			return $allow_reset_link && preg_match( $pattern, $value ) ? '{{user.reset_password_link}}' : '';
		}
		// Tags inside a longer URL must survive URL cleaning, so they are swapped for safe tokens first.
		list( $masked, $tokens ) = self::mask_url_tags( $value );
		$leading                 = $tokens && 0 === strpos( $masked, 'EBURLTAG0X' );
		if ( $leading ) {
			// The address starts with a tag such as {{site.url}}; clean the rest as if on a normal host.
			$safe = esc_url_raw( 'https://' . $masked, array( 'https' ) );
			$safe = 0 === strpos( $safe, 'https://' ) ? substr( $safe, 8 ) : '';
			return '' === $safe ? '' : strtr( $safe, $tokens );
		}
		$safe   = esc_url_raw( $masked, array( 'http', 'https', 'mailto', 'tel' ) );
		$scheme = wp_parse_url( $safe, PHP_URL_SCHEME );
		return $safe && in_array( strtolower( (string) $scheme ), array( 'http', 'https', 'mailto', 'tel' ), true ) ? strtr( $safe, $tokens ) : '';
	}

	/**
	 * Swaps merge tags and Contact Form 7 mail-tags in a URL for tokens that URL cleaning leaves alone.
	 *
	 * @param string $value URL that may contain {{group.key}} or [field-name] tags.
	 * @return array{0: string, 1: array<string, string>} Masked URL and token => tag map.
	 */
	public static function mask_url_tags( $value ) {
		$tokens = array();
		$masked = preg_replace_callback(
			'/\{\{\s*[a-zA-Z0-9_]+\.[a-zA-Z0-9_]+\s*(?:\|[^{}]*)?\}\}|\[[a-zA-Z_][0-9a-zA-Z:._-]*\]/',
			function ( $m ) use ( &$tokens ) {
				$token            = 'EBURLTAG' . count( $tokens ) . 'X';
				$tokens[ $token ] = $m[0];
				return $token;
			},
			(string) $value
		);
		return array( null === $masked ? '' : $masked, $tokens );
	}

	/**
	 * Checks whether a value contains the password-reset link placeholder.
	 *
	 * @param mixed $value Value to inspect.
	 * @return bool True if the password-reset link placeholder is present; otherwise, false.
	 */
	private static function contains_reset_link( $value ) {
		return (bool) preg_match( '/\{\{\s*user\.reset_password_link\s*(?:\|[^{}]*)?\}\}/i', (string) $value );
	}

	/**
	 * Sanitizes and normalizes gradient configuration.
	 *
	 * Validates the enabled state, starting and ending colors, and gradient
	 * angle. Returns an empty array when the supplied configuration is not an array.
	 *
	 * @param mixed $gradient Gradient configuration to normalize.
	 * @return array<string, bool|int|float|string> Normalized gradient settings.
	 */
	private static function gradient_value( $gradient ) {
		if ( ! is_array( $gradient ) ) {
			return array();
		}
		return array(
			'enabled' => self::bool_value( isset( $gradient['enabled'] ) ? $gradient['enabled'] : false ),
			'from'    => self::color_value( isset( $gradient['from'] ) ? $gradient['from'] : '#111827' ),
			'to'      => self::color_value( isset( $gradient['to'] ) ? $gradient['to'] : '#000000' ),
			'angle'   => self::number_value( isset( $gradient['angle'] ) ? $gradient['angle'] : 180, 0, 360, true ),
		);
	}

	/**
	 * Sanitizes a CSS stylesheet before embedding it in email HTML.
	 *
	 * Enforces input size and nesting limits, removes CSS comments, rejects
	 * control characters, validates selectors, recursively processes supported
	 * media queries, and sanitizes CSS declarations.
	 *
	 * @param string $css   CSS stylesheet content.
	 * @param int    $depth Current nested media-query depth.
	 * @return string Sanitized CSS stylesheet, or an empty string when invalid.
	 */
	private static function sanitize_stylesheet( $css, $depth = 0 ) {
		if ( ! is_string( $css ) || '' === trim( $css ) || strlen( $css ) > 65536 || $depth > 4 ) {
			return '';
		}
		$css = preg_replace( '/\/\*.*?\*\//s', '', $css );
		if ( preg_last_error() !== PREG_NO_ERROR || preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $css ) ) {
			return '';
		}

		$out = '';
		$pos = 0;
		$len = strlen( $css );
		while ( $pos < $len ) {
			$open = strpos( $css, '{', $pos );
			if ( false === $open ) {
				break;
			}
			$header = trim( substr( $css, $pos, $open - $pos ) );
			$close  = self::css_block_end( $css, $open );
			if ( false === $close ) {
				break;
			}
			$body = substr( $css, $open + 1, $close - $open - 1 );
			$pos  = $close + 1;

			if ( 0 === stripos( $header, '@media' ) ) {
				if ( preg_match( '/^@media\s+[a-zA-Z0-9\s():.,%-]+$/', $header ) ) {
					$nested = self::sanitize_stylesheet( $body, $depth + 1 );
					if ( '' !== $nested ) {
						$out .= $header . '{' . $nested . '}';
					}
				}
				continue;
			}

			if ( '' === $header || '@' === $header[0] || ! preg_match( '/^[a-zA-Z0-9\s.#,:*>\[\]="\'-]+$/', $header ) ) {
				continue;
			}
			$declarations = self::sanitize_css_declarations( $body );
			if ( '' !== $declarations ) {
				$out .= $header . '{' . $declarations . '}';
			}
		}

		return $out;
	}

	/**
	 * Finds the closing brace of a CSS block.
	 *
	 * Tracks nested braces and quoted strings to identify the matching
	 * closing brace without treating braces inside strings as block delimiters.
	 *
	 * @param string $css  CSS content to inspect.
	 * @param int    $open Position of the opening brace.
	 * @return int|false Position of the matching closing brace, or false if none is found.
	 */
	private static function css_block_end( $css, $open ) {
		$depth = 0;
		$quote = '';
		$len   = strlen( $css );
		for ( $i = $open; $i < $len; ++$i ) {
			$char = $css[ $i ];
			if ( '' !== $quote ) {
				if ( '\\' === $char ) {
					++$i;
				} elseif ( $quote === $char ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $char || "'" === $char ) {
				$quote = $char;
			} elseif ( '{' === $char ) {
				++$depth;
			} elseif ( '}' === $char && 0 === --$depth ) {
				return $i;
			}
		}
		return false;
	}

	/**
	 * Sanitizes individual CSS property declarations.
	 *
	 * Validates property names and values, rejects unsafe CSS patterns,
	 * validates URLs to allow only HTTP and HTTPS, and applies WordPress's
	 * safe CSS attribute filtering before returning the declarations.
	 *
	 * @param string $declarations CSS declarations to sanitize.
	 * @return string Sanitized CSS declarations joined by semicolons.
	 */
	private static function sanitize_css_declarations( $declarations ) {
		$out = array();
		foreach ( explode( ';', $declarations ) as $declaration ) {
			$parts = explode( ':', $declaration, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$property = strtolower( trim( $parts[0] ) );
			$value    = trim( $parts[1] );
			if ( ! preg_match( '/^[a-z-]{1,40}$/', $property ) || '' === $value || preg_match( '/[<>\x00-\x1F]|expression\s*\(|behavior\s*:|-moz-binding|javascript\s*:|vbscript\s*:|data\s*:/i', $value ) ) {
				continue;
			}

			$bad_url = false;
			$value   = preg_replace_callback(
				'/url\(\s*(?:(["\'])(.*?)\1|([^)]*))\s*\)/i',
				function ( $matches ) use ( &$bad_url ) {
					$url    = trim( isset( $matches[2] ) && '' !== $matches[2] ? $matches[2] : ( isset( $matches[3] ) ? $matches[3] : '' ) );
					$safe   = esc_url_raw( $url, array( 'http', 'https' ) );
					$scheme = wp_parse_url( $safe, PHP_URL_SCHEME );
					if ( '' === $safe || ! in_array( strtolower( (string) $scheme ), array( 'http', 'https' ), true ) ) {
						$bad_url = true;
						return '';
					}
					return 'url("' . str_replace( '"', '%22', $safe ) . '")';
				},
				$value
			);
			if ( $bad_url || PREG_NO_ERROR !== preg_last_error() || ! function_exists( 'safecss_filter_attr' ) ) {
				continue;
			}
			$safe = function_exists( 'safecss_filter_attr' ) ? safecss_filter_attr( $property . ':' . $value ) : '';
			if ( '' !== $safe ) {
				$out[] = trim( $safe, " ;\t\n\r\0\x0B" );
			}
		}
		return implode( ';', array_filter( $out ) );
	}

	/**
	 * Sanitizes HTML content for safe use in email templates.
	 *
	 * Enforces the maximum HTML size, optionally validates complete HTML
	 * documents, sanitizes embedded stylesheets and conditional comments,
	 * removes unsafe password-reset link attributes, and filters the markup
	 * using the allowed HTML tags and protocols.
	 *
	 * @param string $html     HTML content to sanitize.
	 * @param bool   $document Whether to validate the content as a complete HTML document.
	 * @return string Sanitized HTML content, or an empty string if validation fails.
	 */
	public static function sanitize_html( $html, $document = false ) {
		if ( ! is_string( $html ) || strlen( $html ) > self::MAX_BYTES ) {
			return '';
		}
		if ( $document ) {
			$validation = EEBLite_Html_Importer::validate( $html );
			if ( empty( $validation['valid'] ) ) {
				return '';
			}
		}

		$styles = array();
		$html   = preg_replace_callback(
			'/<style\b[^>]*>(.*?)<\/style\s*>/is',
			function ( $matches ) use ( &$styles ) {
				$css = self::sanitize_stylesheet( $matches[1] );
				if ( '' === $css ) {
					return '';
				}
				$token            = 'EBSANITIZEDSTYLE' . count( $styles ) . 'TOKEN';
				$styles[ $token ] = '<style>' . $css . '</style>';
				return $token;
			},
			$html
		);
		if ( preg_last_error() !== PREG_NO_ERROR ) {
			return '';
		}

		$comments = array();
		$html     = preg_replace_callback(
			'/<!--\s*(IF\s+(.+?)|ENDIF)\s*-->/s',
			function ( $matches ) use ( &$comments ) {
				$comment = strtoupper( $matches[1] );
				if ( 0 === strpos( $comment, 'IF ' ) ) {
					$condition = trim( substr( $matches[1], 3 ) );
					if ( ! preg_match( '/^[a-zA-Z0-9_.{}|$%\s!="\'<>-]{1,160}$/', $condition ) ) {
						return '';
					}
					$comment = 'IF ' . $condition;
				}
				$token              = 'EBSANITIZEDCOMMENT' . count( $comments ) . 'TOKEN';
				$comments[ $token ] = '<!-- ' . $comment . ' -->';
				return $token;
			},
			$html
		);
		if ( preg_last_error() !== PREG_NO_ERROR ) {
			return '';
		}

		$html  = self::strip_reset_link_attributes( $html );
		$clean = wp_kses( $html, self::allowed_html_tags(), array( 'http', 'https', 'mailto', 'tel' ) );
		foreach ( $styles as $token => $style ) {
			$clean = str_replace( $token, $style, $clean );
		}
		foreach ( $comments as $token => $comment ) {
			$clean = str_replace( $token, $comment, $clean );
		}

		return $clean;
	}

	/**
	 * Removes unsafe attributes containing password-reset link references.
	 *
	 * Preserves the permitted password-reset URL placeholder only in the
	 * href attribute of an anchor element and removes other attributes
	 * containing password-reset references.
	 *
	 * @param string $html HTML content to process.
	 * @return string HTML with disallowed password-reset link attributes removed.
	 */
	private static function strip_reset_link_attributes( $html ) {
		return preg_replace_callback(
			'/<([a-z][a-z0-9:-]*)(?:"[^"]*"|\'[^\']*\'|[^\'">])*?>/is',
			function ( $tag_match ) {
				if ( 0 === strpos( $tag_match[0], '</' ) ) {
					return $tag_match[0];
				}
				$tag_name = strtolower( $tag_match[1] );
				$tag      = preg_replace_callback(
					'/\s+([a-zA-Z_:][a-zA-Z0-9:._-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?/s',
					function ( $attribute_match ) use ( $tag_name ) {
						$name  = strtolower( $attribute_match[1] );
						$value = isset( $attribute_match[2] ) && '' !== $attribute_match[2] ? $attribute_match[2] : ( isset( $attribute_match[3] ) && '' !== $attribute_match[3] ? $attribute_match[3] : ( isset( $attribute_match[4] ) ? $attribute_match[4] : '' ) );
						if ( self::contains_reset_link( $value ) ) {
							$allowed_anchor = 'a' === $tag_name && 'href' === $name && preg_match( '/^\{\{\s*user\.reset_password_link\s*\}\}$/i', trim( $value ) );
							if ( ! $allowed_anchor ) {
								return '';
							}
						}
						return $attribute_match[0];
					},
					$tag_match[0]
				);
				return is_string( $tag ) ? $tag : '';
			},
			$html
		);
	}

	/**
	 * Returns the allowlist of HTML tags and attributes permitted in email content.
	 *
	 * Defines common attributes for supported tags and adds tag-specific
	 * attributes for links, images, tables, table cells, font elements,
	 * and stylesheets.
	 *
	 * @return array<string, array<string, bool>> Allowed HTML tags and their permitted attributes.
	 */
	private static function allowed_html_tags() {
		$global = array(
			'class'   => true,
			'id'      => true,
			'style'   => true,
			'title'   => true,
			'dir'     => true,
			'lang'    => true,
			'align'   => true,
			'valign'  => true,
			'width'   => true,
			'height'  => true,
			'bgcolor' => true,
		);
		$tags   = array();
		foreach ( array( 'a', 'abbr', 'address', 'b', 'blockquote', 'body', 'br', 'center', 'cite', 'code', 'dd', 'del', 'div', 'dl', 'dt', 'em', 'font', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'hr', 'html', 'i', 'li', 'ol', 'p', 'pre', 's', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul' ) as $tag ) {
			$tags[ $tag ] = $global;
		}
		$tags['a']     = array_merge(
			$global,
			array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			)
		);
		$tags['img']   = array_merge(
			$global,
			array(
				'src'    => true,
				'alt'    => true,
				'border' => true,
			)
		);
		$tags['table'] = array_merge(
			$global,
			array(
				'role'        => true,
				'cellpadding' => true,
				'cellspacing' => true,
				'border'      => true,
				'background'  => true,
			)
		);
		$tags['td']    = array_merge(
			$global,
			array(
				'colspan'    => true,
				'rowspan'    => true,
				'background' => true,
			)
		);
		$tags['th']    = array_merge(
			$global,
			array(
				'colspan' => true,
				'rowspan' => true,
				'scope'   => true,
			)
		);
		$tags['font']  = array_merge(
			$global,
			array(
				'face'  => true,
				'size'  => true,
				'color' => true,
			)
		);
		$tags['style'] = array(
			'type'  => true,
			'media' => true,
		);
		return array_merge( $tags, self::svg_allowed_html() );
	}

	/**
	 * Inline SVG tags and attributes kept by wp_kses (icon-list icons).
	 * kses lower-cases attribute names, so viewBox is listed as viewbox.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function svg_allowed_html() {
		$common = array(
			'class'             => true,
			'id'                => true,
			'style'             => true,
			'fill'              => true,
			'fill-rule'         => true,
			'clip-rule'         => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'stroke-miterlimit' => true,
			'opacity'           => true,
			'transform'         => true,
			'aria-hidden'       => true,
			'focusable'         => true,
		);
		return array(
			'svg'      => array_merge(
				$common,
				array(
					'xmlns'   => true,
					'width'   => true,
					'height'  => true,
					'viewbox' => true,
					'role'    => true,
				)
			),
			'g'        => $common,
			'path'     => array_merge( $common, array( 'd' => true ) ),
			'circle'   => array_merge(
				$common,
				array(
					'cx' => true,
					'cy' => true,
					'r'  => true,
				)
			),
			'ellipse'  => array_merge(
				$common,
				array(
					'cx' => true,
					'cy' => true,
					'rx' => true,
					'ry' => true,
				)
			),
			'rect'     => array_merge(
				$common,
				array(
					'x'      => true,
					'y'      => true,
					'width'  => true,
					'height' => true,
					'rx'     => true,
					'ry'     => true,
				)
			),
			'line'     => array_merge(
				$common,
				array(
					'x1' => true,
					'y1' => true,
					'x2' => true,
					'y2' => true,
				)
			),
			'polyline' => array_merge( $common, array( 'points' => true ) ),
			'polygon'  => array_merge( $common, array( 'points' => true ) ),
		);
	}

	/**
	 * Creates a standardized WordPress REST API error.
	 *
	 * Sets the default HTTP status to 400 and merges any additional error
	 * data supplied by the caller.
	 *
	 * @param string               $code    Error code.
	 * @param string               $message Human-readable error message.
	 * @param array<string, mixed> $extra   Additional error data to merge with the default status.
	 * @return WP_Error WordPress error object with the supplied code, message, and data.
	 */
	private static function error( $code, $message, $extra = array() ) {
		return new WP_Error( $code, $message, array_merge( array( 'status' => 400 ), $extra ) );
	}
}

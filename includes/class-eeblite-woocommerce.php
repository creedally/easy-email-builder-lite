<?php
/**
 * WooCommerce integration: order/customer/product/coupon/store merge-tag context.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides WooCommerce data as a nested template context for resolving merge
 * tags related to orders, customers, products, coupons, and store settings.
 *
 * Formats context values as plain text so the renderer can safely escape them
 * when generating email markup.
 *
 * Handles WooCommerce email template integration, including send-time template
 * rendering and context mapping. Email-to-template assignments are managed
 * through WooCommerce's email settings, while the plugin's master toggle
 * controls whether the integration is enabled.
 *
 * @package EEBLite_Plugin
 */
class EEBLite_WooCommerce {

	const FIELD_KEY = 'eeblite_template_id';

	/**
	 * Emails whose body was already replaced via `wc_get_template`.
	 *
	 * Keyed by object id. Two send paths can fire for one message: the
	 * `wc_get_template` override (the normal route) and the
	 * `woocommerce_mail_callback_params` fallback (WooCommerce's block email
	 * editor, which never calls wc_get_template). The flag lets the fallback
	 * stand down instead of rendering the same template a second time.
	 *
	 * @var array<int, bool>
	 */
	private static $body_replaced = array();

	/**
	 * Registers the integration's WordPress and WooCommerce hooks.
	 *
	 * @param bool $send_emails Whether this plugin applies templates to WooCommerce emails.
	 * @return void
	 */
	public function __construct( $send_emails = true ) {
		add_filter( 'eeblite_merge_tag_context', array( $this, 'add_store_context' ) );
		if ( ! $send_emails ) {
			return;
		}
		add_action( 'init', array( $this, 'register_email_settings_fields' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_email_settings_script' ) );
		add_filter( 'wc_get_template', array( $this, 'override_email_template' ), 10, 5 );
		add_filter( 'woocommerce_mail_callback_params', array( $this, 'replace_mapped_message' ), 10, 2 );
	}

	/**
	 * Converts HTML content into clean plain text while preserving line breaks
	 * and decoding HTML entities.
	 *
	 * @param string $html HTML content to convert.
	 * @return string Cleaned plain-text content.
	 */
	public static function plain( $html ) {
		$html = (string) $html;
		$html = preg_replace( '/<br\s*\/?>/i', "\n", $html );
		$html = preg_replace( '/<\/(p|div|li)>/i', "\n", $html );
		$text = wp_strip_all_tags( $html );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( "\xc2\xa0", ' ', $text );
		return trim( preg_replace( "/[ \t]+\n|\n{3,}/", "\n\n", $text ) );
	}

	/**
	 * Format an amount using the store's currency settings, as plain text.
	 *
	 * @param float|string $amount   Amount to format.
	 * @param string       $currency ISO code; empty = store currency.
	 * @return string Formatted price as plain text.
	 */
	public static function money( $amount, $currency = '' ) {
		$args = $currency ? array( 'currency' => $currency ) : array();
		return self::plain( wc_price( (float) $amount, $args ) );
	}

	/**
	 * Checks whether WooCommerce prices are configured to display including tax.
	 *
	 * @return bool True if prices include tax; otherwise, false.
	 */
	private static function show_prices_incl_tax() {
		return 'incl' === get_option( 'woocommerce_tax_display_cart' );
	}

	/**
	 * The store details from WooCommerce → Settings → General.
	 *
	 * @return array { name, address (multi-line), address_line (single line), phone, email }
	 */
	public static function get_store_data() {
		$parts = array(
			'address_1' => get_option( 'woocommerce_store_address', '' ),
			'address_2' => get_option( 'woocommerce_store_address_2', '' ),
			'city'      => get_option( 'woocommerce_store_city', '' ),
			'postcode'  => get_option( 'woocommerce_store_postcode', '' ),
		);

		$address = '';
		if ( function_exists( 'WC' ) && WC()->countries ) {
			$address = self::plain(
				WC()->countries->get_formatted_address(
					array_merge(
						$parts,
						array(
							'state'   => WC()->countries->get_base_state(),
							'country' => WC()->countries->get_base_country(),
						)
					),
					"\n"
				)
			);
		}
		if ( '' === $address ) {
			$address = implode(
				"\n",
				array_filter(
					array(
						$parts['address_1'],
						$parts['address_2'],
						trim( $parts['city'] . ' ' . $parts['postcode'] ),
					)
				)
			);
		}

		$email = get_option( 'woocommerce_email_from_address', '' );
		if ( ! is_email( $email ) ) {
			$email = get_option( 'admin_email' );
		}

		$data = array(
			'name'         => EEBLite_Merge_Tags::site_name(),
			'address'      => $address,
			'address_line' => str_replace( "\n", ', ', $address ),
			'phone'        => apply_filters( 'eeblite_store_phone', get_option( 'woocommerce_store_phone', '' ) ),
			'email'        => $email,
		);

		return apply_filters( 'eeblite_store_data', $data );
	}

	/**
	 * Adds WooCommerce store details to the template context for {{store.*}} merge tags.
	 *
	 * @param array<string, mixed> $context Existing template context.
	 * @return array<string, mixed> Updated template context containing store details.
	 */
	public function add_store_context( $context ) {
		$store            = self::get_store_data();
		$context['store'] = array(
			'name'    => $store['name'],
			'address' => $store['address'],
			'phone'   => $store['phone'],
			'email'   => $store['email'],
		);
		return $context;
	}

	/**
	 * Formats a product price as a customer would see it in the shop.
	 *
	 * Respects the tax-display setting and prefixes variable prices with "From ".
	 *
	 * @param WC_Product $product Product to format.
	 * @return string Formatted product price.
	 */
	private static function product_price_text( $product ) {
		if ( $product->is_type( 'variable' ) ) {
			$min = $product->get_variation_price( 'min', self::show_prices_incl_tax() );
			$max = $product->get_variation_price( 'max', self::show_prices_incl_tax() );
			if ( '' === (string) $min ) {
				return '';
			}
			return ( $min !== $max ? __( 'From ', 'easy-email-builder-lite' ) : '' ) . self::money( $min );
		}
		$price = wc_get_price_to_display( $product );
		return '' === (string) $price ? '' : self::money( $price );
	}

	/**
	 * Retrieves a product image URL, falling back to a larger image or placeholder.
	 *
	 * @param WC_Product $product WooCommerce product object.
	 * @param string     $size    Image size to retrieve. Default 'woocommerce_single'.
	 * @return string Product image URL or placeholder image URL.
	 */
	private static function product_image_url( $product, $size = 'woocommerce_single' ) {
		$image_id = $product->get_image_id();
		$url      = $image_id ? wp_get_attachment_image_url( $image_id, $size ) : '';
		if ( ! $url && $image_id ) {
			$url = wp_get_attachment_image_url( $image_id, 'large' );
		}
		return $url ? $url : wc_placeholder_img_src( $size );
	}

	/**
	 * Builds template context data from a WooCommerce product.
	 *
	 * @param WC_Product|int|string $product Product object or product ID.
	 * @return array<string, mixed> The formatted product context, or an empty array if invalid.
	 */
	public static function build_product_context( $product ) {
		$product = is_numeric( $product ) ? wc_get_product( (int) $product ) : $product;
		if ( ! $product instanceof WC_Product ) {
			return array();
		}
		return array(
			'product' => array(
				'name'              => $product->get_name(),
				'price'             => self::product_price_text( $product ),
				'url'               => $product->get_permalink(),
				'image'             => self::product_image_url( $product ),
				'short_description' => self::plain( $product->get_short_description() ),
				'description'       => self::plain( $product->get_description() ),
				'sku'               => $product->get_sku(),
			),
		);
	}

	/**
	 * Product data for the builder's "assign a product" picker.
	 *
	 * @param WC_Product|int $product Product object or product ID.
	 * @return array|null
	 */
	public static function get_product_data( $product ) {
		$product = is_numeric( $product ) ? wc_get_product( (int) $product ) : $product;
		if ( ! $product || 'publish' !== $product->get_status() ) {
			return null;
		}
		$ctx = self::build_product_context( $product );
		if ( empty( $ctx['product'] ) ) {
			return null;
		}
		$p = $ctx['product'];
		return array(
			'id'                => $product->get_id(),
			'name'              => $p['name'],
			'price'             => $p['price'],
			'url'               => $p['url'],
			'image'             => $p['image'],
			'short_description' => $p['short_description'] ? $p['short_description'] : wp_trim_words( $p['description'], 30 ),
			'sku'               => $p['sku'],
		);
	}

	/**
	 * Searches published WooCommerce products and returns formatted data for the builder.
	 *
	 * @param string $term  Search term, product ID, or empty string to retrieve recent products.
	 * @param int    $limit Maximum number of products to retrieve. Default 12.
	 * @return array<int, array<string, mixed>> Matching product data.
	 */
	public static function search_products( $term, $limit = 12 ) {
		$term = wc_clean( wp_unslash( $term ) );
		$ids  = array();
		if ( '' === $term ) {
			$ids = wc_get_products(
				array(
					'status'  => 'publish',
					'limit'   => $limit,
					'orderby' => 'date',
					'order'   => 'DESC',
					'return'  => 'ids',
				)
			);
		} elseif ( is_numeric( $term ) && wc_get_product( (int) $term ) ) {
			$ids = array( (int) $term );
		} else {
			$ids = WC_Data_Store::load( 'product' )->search_products( $term, '', false, false, $limit );
		}
		$out = array();
		foreach ( array_slice( (array) $ids, 0, $limit ) as $id ) {
			$row = self::get_product_data( (int) $id );
			if ( $row ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * Builds template context data from a WooCommerce coupon.
	 *
	 * @param WC_Coupon|int|string $coupon Coupon object, coupon ID, or coupon code.
	 * @return array<string, mixed> The formatted coupon context, or an empty array if invalid.
	 */
	public static function build_coupon_context( $coupon ) {
		if ( ! $coupon instanceof WC_Coupon ) {
			$coupon = new WC_Coupon( is_numeric( $coupon ) ? (int) $coupon : wc_format_coupon_code( (string) $coupon ) );
		}
		if ( ! $coupon->get_id() ) {
			return array();
		}

		$type   = $coupon->get_discount_type();
		$amount = (float) $coupon->get_amount();
		if ( 'percent' === $type ) {
			$label = rtrim( rtrim( number_format( $amount, 2, '.', '' ), '0' ), '.' ) . '% ' . __( 'off', 'easy-email-builder-lite' );
		} elseif ( $amount > 0 ) {
			$label = self::money( $amount ) . ' ' . __( 'off', 'easy-email-builder-lite' );
		} else {
			$label = '';
		}
		if ( $coupon->get_free_shipping() ) {
			$label = $label ? $label . ' + ' . __( 'free shipping', 'easy-email-builder-lite' ) : __( 'Free shipping', 'easy-email-builder-lite' );
		}

		$expires = $coupon->get_date_expires();
		$min     = (float) $coupon->get_minimum_amount();

		return array(
			'coupon' => array(
				'code'        => strtoupper( $coupon->get_code() ),
				'amount'      => $label,
				'expiry'      => $expires ? sprintf( /* translators: %s: date */ __( 'Expires %s', 'easy-email-builder-lite' ), wc_format_datetime( $expires ) ) : '',
				'description' => self::plain( $coupon->get_description() ),
				'min_spend'   => $min > 0 ? self::money( $min ) : '',
			),
		);
	}

	/**
	 * Retrieves formatted coupon data for the builder's coupon picker.
	 *
	 * @param int $coupon_id WooCommerce coupon ID.
	 * @return array<string, mixed>|null Coupon data, or null if the coupon is invalid.
	 */
	public static function get_coupon_data( $coupon_id ) {
		$ctx = self::build_coupon_context( (int) $coupon_id );
		if ( empty( $ctx['coupon'] ) ) {
			return null;
		}
		return array_merge( array( 'id' => (int) $coupon_id ), $ctx['coupon'] );
	}

	/**
	 * Searches published WooCommerce coupons by code and returns formatted data.
	 *
	 * @param string $term  Search term used to find coupon codes.
	 * @param int    $limit Maximum number of coupons to retrieve. Default 12.
	 * @return array<int, array<string, mixed>> Matching coupon data.
	 */
	public static function search_coupons( $term, $limit = 12 ) {
		$ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				's'              => wc_clean( wp_unslash( $term ) ),
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$row = self::get_coupon_data( (int) $id );
			if ( $row ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * Builds template context data from a WooCommerce customer.
	 *
	 * @param WC_Customer|WP_User|int $customer Customer object, WordPress user, or customer ID.
	 * @return array<string, mixed> The formatted customer context, or an empty array if invalid.
	 */
	public static function build_customer_context( $customer ) {
		if ( $customer instanceof WP_User ) {
			$customer = $customer->ID;
		}
		if ( ! $customer instanceof WC_Customer ) {
			$customer = new WC_Customer( (int) $customer );
		}
		if ( ! $customer->get_id() ) {
			return array();
		}

		$first = $customer->get_billing_first_name() ? $customer->get_billing_first_name() : $customer->get_first_name();
		$last  = $customer->get_billing_last_name() ? $customer->get_billing_last_name() : $customer->get_last_name();
		$addr  = WC()->countries->get_formatted_address(
			array(
				'first_name' => $first,
				'last_name'  => $last,
				'company'    => $customer->get_billing_company(),
				'address_1'  => $customer->get_billing_address_1(),
				'address_2'  => $customer->get_billing_address_2(),
				'city'       => $customer->get_billing_city(),
				'state'      => $customer->get_billing_state(),
				'postcode'   => $customer->get_billing_postcode(),
				'country'    => $customer->get_billing_country(),
			),
			"\n"
		);

		return array(
			'customer' => array(
				'first_name' => $first,
				'last_name'  => $last,
				'full_name'  => trim( $first . ' ' . $last ),
				'email'      => $customer->get_billing_email() ? $customer->get_billing_email() : $customer->get_email(),
				'phone'      => $customer->get_billing_phone(),
				'company'    => $customer->get_billing_company(),
				'address'    => self::plain( $addr ),
			),
		);
	}

	/**
	 * Builds the template context from a WooCommerce order, including customer,
	 * order, shipping, billing, payment, product, and coupon details.
	 *
	 * @param WC_Order|int|string $order WooCommerce order object or order ID.
	 * @return array<string, mixed> The formatted order context, or an empty array if the order is invalid.
	 */
	public static function build_order_context( $order ) {
		$order = is_numeric( $order ) ? wc_get_order( (int) $order ) : $order;
		if ( ! $order instanceof WC_Order ) {
			return array();
		}

		$currency = $order->get_currency();
		$incl_tax = self::show_prices_incl_tax();
		$money    = function ( $amount ) use ( $currency ) {
			return self::money( $amount, $currency );
		};

		$items         = array();
		$items_summary = array();
		$first_product = null;
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			if ( ! $first_product && $product ) {
				$first_product = $product;
			}
			$qty  = (int) $item->get_quantity();
			$meta = function_exists( 'wc_display_item_meta' )
				? self::plain(
					wc_display_item_meta(
						$item,
						array(
							'echo'         => false,
							'before'       => '',
							'after'        => '',
							'separator'    => ' · ',
							'label_before' => '',
							'label_after'  => ': ',
						)
					)
				)
				: '';

			$items[]         = array(
				'name'  => $item->get_name(),
				'meta'  => $meta,
				'qty'   => $qty,
				'price' => $money( $qty ? $order->get_item_subtotal( $item, $incl_tax, true ) : 0 ),
				'total' => $money( $order->get_line_subtotal( $item, $incl_tax, true ) ),
				'image' => $product ? self::product_image_url( $product, 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' ),
				'url'   => $product ? $product->get_permalink() : '',
			);
			$items_summary[] = $item->get_name() . ' × ' . $qty;
		}

		$shipping_total = (float) $order->get_shipping_total() + ( $incl_tax ? (float) $order->get_shipping_tax() : 0 );
		if ( $order->get_shipping_methods() ) {
			$shipping_text = $shipping_total > 0 ? $money( $shipping_total ) : __( 'Free', 'easy-email-builder-lite' );
		} else {
			$shipping_text = '';
		}
		$discount = (float) $order->get_discount_total();
		$tax      = (float) $order->get_total_tax();

		$order_ctx = array(
			'number'         => $order->get_order_number(),
			'date'           => wc_format_datetime( $order->get_date_created() ),
			'status'         => wc_get_order_status_name( $order->get_status() ),
			'subtotal'       => $money( $order->get_subtotal() ),
			'shipping_total' => $shipping_text,
			'discount_total' => $discount > 0 ? '-' . $money( $discount ) : '',
			'tax_total'      => $tax > 0 ? $money( $tax ) : '',
			'total'          => $money( $order->get_total() ),
			'payment_method' => $order->get_payment_method_title(),
			'transaction_id' => (string) $order->get_transaction_id(),
			'note'           => $order->get_customer_note(),
			'customer_note'  => $order->get_customer_note(),
			'view_url'       => $order->get_view_order_url(),
			'items_table'    => implode( ', ', $items_summary ),
			'items'          => $items,
			'items_html'     => EEBLite_Renderer::items_table_html( $items ),
		);

		$tracking_url = '';
		$tracking     = $order->get_meta( '_wc_shipment_tracking_items' );
		if ( is_array( $tracking ) && $tracking ) {
			$first        = reset( $tracking );
			$tracking_url = is_array( $first ) && ! empty( $first['formatted_tracking_link'] ) ? $first['formatted_tracking_link'] : '';
		}

		$context = array(
			'customer' => array(
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
				'full_name'  => trim( $order->get_formatted_billing_full_name() ),
				'email'      => $order->get_billing_email(),
				'phone'      => $order->get_billing_phone(),
				'company'    => $order->get_billing_company(),
				'address'    => self::plain( $order->get_formatted_billing_address( '' ) ),
			),
			'order'    => $order_ctx,
			'shipping' => array(
				'method'       => $order->get_shipping_method(),
				'address'      => self::plain( $order->get_formatted_shipping_address( '' ) ),
				'cost'         => $shipping_text,
				'tracking_url' => apply_filters( 'eeblite_shipping_tracking_url', $tracking_url, $order ),
			),
			'billing'  => array(
				'address' => self::plain( $order->get_formatted_billing_address( '' ) ),
			),
			'payment'  => array(
				'method' => $order->get_payment_method_title(),
				'last4'  => apply_filters( 'eeblite_payment_last4', '', $order ),
			),
		);

		if ( $first_product ) {
			$context = array_replace_recursive( $context, self::build_product_context( $first_product ) );
		}

		$coupons = $order->get_coupon_codes();
		if ( ! empty( $coupons ) ) {
			$context = array_replace_recursive( $context, self::build_coupon_context( $coupons[0] ) );
		}

		return $context;
	}

	/**
	 * One call to build the context for any combination of WooCommerce objects.
	 *
	 * @param array $args Context arguments for order, customer, product, and coupon.
	 * @return array
	 */
	public static function build_context( $args = array() ) {
		$context = array();
		if ( ! empty( $args['order'] ) ) {
			$context = array_replace_recursive( $context, self::build_order_context( $args['order'] ) );
		}
		if ( ! empty( $args['customer'] ) ) {
			$context = array_replace_recursive( $context, self::build_customer_context( $args['customer'] ) );
		}
		if ( ! empty( $args['product'] ) ) {
			$context = array_replace_recursive( $context, self::build_product_context( $args['product'] ) );
		}
		if ( ! empty( $args['coupon'] ) ) {
			$context = array_replace_recursive( $context, self::build_coupon_context( $args['coupon'] ) );
		}
		return $context;
	}

	/**
	 * The email objects WooCommerce currently has registered.
	 *
	 * @return array<string, WC_Email>
	 */
	private static function get_registered_emails() {
		if ( ! function_exists( 'WC' ) ) {
			return array();
		}

		$mailer = WC()->mailer();

		if ( ! $mailer || ! is_callable( array( $mailer, 'get_emails' ) ) ) {
			return array();
		}

		return $mailer->get_emails();
	}

	/**
	 * Whether a template is assigned to a WooCommerce email, also while the integration is turned off.
	 *
	 * @param int $template_id Email template post ID.
	 * @return bool
	 */
	public static function is_mapped_template( $template_id ) {
		foreach ( self::get_registered_emails() as $email ) {
			if ( self::get_selected_template_id( $email ) === (int) $template_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an id belongs to a WooCommerce email that is currently registered.
	 *
	 * @param string $email_id WooCommerce email id, e.g. `new_order`.
	 * @return bool
	 */
	public static function is_registered_email( $email_id ) {
		return null !== self::find_registered_email( $email_id );
	}

	/**
	 * Find a registered WooCommerce email by its id.
	 *
	 * WC_Emails::get_emails() returns its map keyed by class name
	 * (e.g. `WC_Email_New_Order`), not by the email's own `id`, so the id has
	 * to be matched against each object.
	 *
	 * @param string $email_id WooCommerce email id, e.g. `new_order`.
	 * @return WC_Email|null
	 */
	private static function find_registered_email( $email_id ) {
		$email_id = sanitize_key( (string) $email_id );

		if ( '' === $email_id ) {
			return null;
		}

		foreach ( self::get_registered_emails() as $email ) {
			if ( $email instanceof WC_Email && isset( $email->id ) && $email_id === $email->id ) {
				return $email;
			}
		}

		return null;
	}

	/**
	 * Add the template picker to every WooCommerce email's settings screen.
	 *
	 * Runs on `init`, not `admin_init`, for two reasons: WooCommerce saves
	 * these screens from WC_Admin_Menus::save_settings() on `wp_loaded`, which
	 * is already past `admin_init`; and its mailer is built lazily, so the
	 * email ids are only known once something asks for them. The filter
	 * itself is applied live by get_form_fields() on both render and save, so
	 * hooking late in `init` is enough either way.
	 *
	 * @return void
	 */
	public function register_email_settings_fields() {
		if ( ! is_admin() || ! self::is_enabled() ) {
			return;
		}

		foreach ( self::get_registered_emails() as $email ) {
			if ( empty( $email->id ) ) {
				continue;
			}

			add_filter(
				'woocommerce_settings_api_form_fields_' . $email->id,
				function ( $fields ) use ( $email ) {
					return $this->add_email_template_field( $fields, $email );
				}
			);
		}
	}

	/**
	 * Append the "Email Template" select to one email's settings fields.
	 *
	 * @param array    $fields WooCommerce's own fields for this email.
	 * @param WC_Email $email  The email being rendered.
	 * @return array
	 */
	private function add_email_template_field( $fields, $email ) {
		if ( ! is_array( $fields ) ) {
			$fields = array();
		}

		$choices = array( '' => __( 'Use WooCommerce’s own email', 'easy-email-builder-lite' ) );

		foreach ( EEBLite_Email_Settings::template_choices() as $template_id => $template_title ) {
			$choices[ $template_id ] = $template_title;
		}

		$fields[ self::FIELD_KEY ] = array(
			'title'             => __( 'Email Template', 'easy-email-builder-lite' ),
			'type'              => 'select',
			'description'       => $this->get_email_template_field_description( $email ),
			'default'           => '',
			'desc_tip'          => false,
			'class'             => 'eb-wc-template-select',
			'options'           => $choices,
			'sanitize_callback' => array( __CLASS__, 'sanitize_template_field' ),
		);

		return $fields;
	}

	/**
	 * Settings-API sanitiser for the template select: a published template id,
	 * or '' to fall back to WooCommerce's own email.
	 *
	 * @param mixed $value Raw posted value.
	 * @return int|string
	 */
	public static function sanitize_template_field( $value ) {
		$id = absint( $value );

		return self::is_published_template( $id ) ? $id : '';
	}

	/**
	 * Copy shown under the template select: the toggle notice, plus the
	 * "Create/Edit Template" button.
	 *
	 * WooCommerce runs this through wp_kses_post() in get_description_html(),
	 * so only post-legal markup is used here.
	 *
	 * @param WC_Email $email The email being rendered.
	 * @return string
	 */
	private function get_email_template_field_description( $email ) {
		$markup = '';

		if ( ! self::is_enabled() ) {
			$markup .= '<span class="eb-wc-template-notice">' .
				sprintf(
					/* translators: %s: link to the Email Templates → Settings page. */
					esc_html__( 'WooCommerce email templates are turned off, so nothing is used yet. Turn them on under %s.', 'easy-email-builder-lite' ),
					'<a href="' . esc_url( EEBLite_Email_Settings::settings_url() ) . '">' .
						esc_html__( 'Email Templates → Settings', 'easy-email-builder-lite' ) .
					'</a>'
				) .
				'</span> ';
		}

		$selected = self::get_selected_template_id( $email );

		$base_url = EEBLite_Email_Settings::builder_url();
		if ( ! empty( $email->id ) ) {
			$base_url = add_query_arg( 'wc_email_id', $email->id, $base_url );
		}

		$edit_url = $selected ? add_query_arg( 'template_id', $selected, $base_url ) : $base_url;
		$label    = $selected
			? __( 'Edit Template', 'easy-email-builder-lite' )
			: __( 'Create New Template', 'easy-email-builder-lite' );

		$markup .= sprintf(
			'<a class="button eb-wc-template-edit" data-base-url="%1$s" data-create-label="%2$s" data-edit-label="%3$s" href="%4$s">%5$s</a>',
			esc_attr( $base_url ),
			esc_attr__( 'Create New Template', 'easy-email-builder-lite' ),
			esc_attr__( 'Edit Template', 'easy-email-builder-lite' ),
			esc_url( $edit_url ),
			esc_html( $label )
		);

		return trim( $markup );
	}

	/**
	 * Keep the "Create/Edit Template" button in sync with the picker: its URL
	 * and label follow whichever template is selected.
	 *
	 * Inline and screen-scoped: this is a few lines of progressive
	 * enhancement on another product's settings screen with no state to keep,
	 * so it is not worth a bundled entry point of its own.
	 *
	 * @return void
	 */
	public function enqueue_email_settings_script() {
		if ( ! $this->is_email_settings_screen() ) {
			return;
		}

		wp_enqueue_script( 'eeblite-template-picker', EEBLITE_PLUGIN_URL . 'assets/js/admin-template-picker.js', array(), EEBLITE_VERSION, true );
	}

	/**
	 * Whether the current request is a WooCommerce email settings screen.
	 *
	 * @return bool
	 */
	private function is_email_settings_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection, not a state-changing action.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection, not a state-changing action.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

		return 'wc-settings' === $page && 'email' === $tab;
	}

	/**
	 * Whether the WooCommerce half of "Email Templates → Settings" is on.
	 *
	 * The send-time override is gated on this, so flipping the toggle off in
	 * the plugin's Settings restores WooCommerce's own emails completely — no
	 * other switch to throw.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = EEBLite_Email_Settings::get_settings();

		return ! empty( $settings['woocommerce_enabled'] );
	}

	/**
	 * Assign a freshly created template to a WooCommerce email.
	 *
	 * Used when the builder is opened from a WooCommerce email's settings
	 * screen and the author creates a brand-new template there. Mirrors how
	 * the picker stores the mapping: into WooCommerce's own settings option
	 * for that email, under the picker's field key.
	 *
	 * @param string $email_id    WooCommerce email id, e.g. `new_order`.
	 * @param int    $template_id Newly created template post ID.
	 * @return bool True when the mapping was stored.
	 */
	public static function assign_template( $email_id, $template_id ) {
		$email_id    = sanitize_key( (string) $email_id );
		$template_id = absint( $template_id );

		if ( '' === $email_id || ! $template_id || ! self::is_enabled() || ! self::is_published_template( $template_id ) ) {
			return false;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
			return false;
		}

		$email = self::find_registered_email( $email_id );
		if ( ! $email instanceof WC_Email ) {
			return false;
		}

		$option = $email->get_option_key();
		$stored = get_option( $option, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$stored[ self::FIELD_KEY ] = $template_id;

		update_option( $option, $stored );

		return true;
	}

	/**
	 * The template chosen for a WooCommerce email, or 0 when it should use
	 * WooCommerce's own layout.
	 *
	 * Reads WooCommerce's own option rather than a plugin one: the picker
	 * lives on that email's settings screen, so WooCommerce saves and
	 * sanitises the value alongside everything else it stores for that email.
	 *
	 * Reads the raw option instead of calling WC_Email::get_option(), which
	 * asks get_form_fields() for the field default whenever a key is not yet
	 * in the in-memory settings. This method is called from inside the
	 * `woocommerce_settings_api_form_fields_*` filter that adds the picker, so
	 * going through get_option() would re-enter that filter with no base case.
	 *
	 * @param WC_Email $email WooCommerce email object.
	 * @return int Post ID, or 0.
	 */
	public static function get_selected_template_id( $email ) {
		if ( ! $email instanceof WC_Email || empty( $email->id ) ) {
			return 0;
		}

		$stored = get_option( $email->get_option_key(), array() );
		$id     = is_array( $stored ) && isset( $stored[ self::FIELD_KEY ] )
			? absint( $stored[ self::FIELD_KEY ] )
			: 0;

		return self::is_published_template( $id ) ? $id : 0;
	}

	/**
	 * Whether an id still points at a published template.
	 *
	 * An email can outlive the template it was mapped to (deleted, trashed,
	 * reverted to a draft), and the stored id is not re-validated on read.
	 *
	 * @param int $id Candidate template id.
	 * @return bool
	 */
	private static function is_published_template( $id ) {
		if ( ! $id ) {
			return false;
		}

		$post = get_post( $id );

		return $post && EEBLITE_POST_TYPE === $post->post_type && 'publish' === $post->post_status;
	}

	/**
	 * Record that this email's body was already swapped by the
	 * `wc_get_template` override, so the mail-time fallback stands down.
	 *
	 * @param WC_Email $email The email being sent.
	 * @return void
	 */
	public static function mark_body_replaced( $email ) {
		if ( $email instanceof WC_Email ) {
			self::$body_replaced[ spl_object_id( $email ) ] = true;
		}
	}

	/**
	 * Serve a mapped EB template instead of WooCommerce's own email body.
	 *
	 * WooCommerce renders each email by calling wc_get_template() with the
	 * WC_Email in `$args['email']` — once for the legacy body template
	 * (`$email->template_html`) and once for the block-editor template
	 * (`$email->template_block_content`). Returning our own file for exactly
	 * those two names replaces the whole body; because our template emits a
	 * complete HTML document, WooCommerce's header/footer wrappers are never
	 * reached.
	 *
	 * Everything else — header, footer, styles, unrelated WC templates — is
	 * returned untouched.
	 *
	 * Accepts all five args `wc_get_template` passes, but only reads the first
	 * three: the template path arguments describe where WooCommerce *would*
	 * have loaded the file from, which is exactly what this filter replaces.
	 *
	 * @param string $located       Template path WooCommerce resolved.
	 * @param string $template_name Template being rendered, e.g. `emails/customer-completed-order.php`.
	 * @param array  $args          Template args; carries `email` for WC's own emails.
	 * @param string $template_path Unused; part of the filter signature.
	 * @param string $default_path  Unused; part of the filter signature.
	 * @return string
	 */
	public function override_email_template( $located, $template_name, $args, $template_path = '', $default_path = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Parameters are required by the wc_get_template filter signature.
		if ( ! is_array( $args ) || empty( $args['email'] ) || ! $args['email'] instanceof WC_Email ) {
			return $located;
		}

		if ( ! empty( $args['plain_text'] ) ) {
			return $located;
		}

		if ( ! self::is_enabled() ) {
			return $located;
		}

		$email = $args['email'];

		$body_templates = array_filter(
			array(
				isset( $email->template_html ) ? $email->template_html : '',
				isset( $email->template_block_content ) ? $email->template_block_content : '',
			)
		);

		if ( ! in_array( $template_name, $body_templates, true ) ) {
			return $located;
		}

		if ( ! self::get_selected_template_id( $email ) ) {
			return $located;
		}

		$custom = EEBLITE_PLUGIN_DIR . 'templates/wc-email-template.php';

		return file_exists( $custom ) ? $custom : $located;
	}

	/**
	 * Last-chance body replacement, for paths that never reach wc_get_template.
	 *
	 * WooCommerce 11 can produce a body without rendering any body template at
	 * all: its block email editor returns saved block content straight from
	 * WC_Email::get_content(), and an email explicitly set to plain text is
	 * stripped from its own plain template. In both cases the filter above
	 * never fires, so the mapping would otherwise be silently ignored.
	 *
	 * By this point WooCommerce has built the message and inlined its own
	 * styles into it; the message is simply replaced. Swapping here rather
	 * than earlier also means our full HTML document is not run through
	 * WooCommerce's style inliner, which would rewrite its table markup.
	 *
	 * @param array    $params wp_mail() arguments: to, subject, message, headers, attachments.
	 * @param WC_Email $email  The email being sent.
	 * @return array
	 */
	public function replace_mapped_message( $params, $email ) {
		if ( ! is_array( $params ) || ! isset( $params[2] ) || ! $email instanceof WC_Email ) {
			return $params;
		}

		$key = spl_object_id( $email );

		if ( isset( self::$body_replaced[ $key ] ) ) {
			unset( self::$body_replaced[ $key ] );
			return $params;
		}

		if ( ! self::is_enabled() ) {
			return $params;
		}

		$template_id = self::get_selected_template_id( $email );

		if ( ! $template_id ) {
			return $params;
		}

		$html = self::render_email_body( $template_id, $email );

		if ( is_wp_error( $html ) || '' === trim( $html ) ) {
			return $params;
		}

		$params[2] = $html;

		self::force_html_content_type();

		return $params;
	}

	/**
	 * Render the mapped template for one email, with its merge-tag context.
	 *
	 * @param int      $template_id Published template id.
	 * @param WC_Email $email       The email being sent.
	 * @return string|WP_Error
	 */
	public static function render_email_body( $template_id, $email ) {
		$order = null;

		if ( isset( $email->object ) && $email->object instanceof WC_Order ) {
			$order = $email->object;
		}

		$context = $order ? self::build_order_context( $order ) : array();

		$user = null;

		if ( isset( $email->object ) && $email->object instanceof WP_User ) {
			$user = $email->object;
		} elseif ( $order && $order->get_customer_id() ) {
			$user = get_userdata( $order->get_customer_id() );
		}

		if ( $user ) {
			$context = array_replace_recursive( $context, EEBLite_Merge_Tags::build_user_context( $user ) );

			if ( ! $order ) {
				$context = array_replace_recursive( $context, self::build_customer_context( $user->ID ) );
			}

			$context['user'] = array_merge( $context['user'], self::build_account_links( $email ) );
		}

		return EEBLite_Renderer::render_by_id( $template_id, $context );
	}

	/**
	 * One-time links WooCommerce generated for the account email being sent.
	 *
	 * These live on the email object, not on the user: the reset key, the new
	 * account's "set your password" link and the confirm-email link.
	 *
	 * @param WC_Email $email The email being sent.
	 * @return array<string, string> Values for the {{user.*}} tags, only for links this email has.
	 */
	private static function build_account_links( $email ) {
		$links = array();

		if ( ! empty( $email->reset_key ) && ! empty( $email->user_login ) ) {
			// The same address WooCommerce builds in emails/customer-reset-password.php.
			$links['reset_password_link'] = add_query_arg(
				array(
					'key'   => $email->reset_key,
					'id'    => isset( $email->user_id ) ? absint( $email->user_id ) : 0,
					'login' => rawurlencode( $email->user_login ),
				),
				wc_get_endpoint_url( 'lost-password', '', wc_get_page_permalink( 'myaccount' ) )
			);
		} elseif ( ! empty( $email->set_password_url ) ) {
			$links['reset_password_link'] = (string) $email->set_password_url;
		}

		if ( ! empty( $email->verify_url ) ) {
			$links['verify_url'] = (string) $email->verify_url;
		}

		return $links;
	}

	/**
	 * Make sure a mapped body is sent as HTML.
	 *
	 * An email set to plain text would otherwise keep a text/plain
	 * Content-Type and deliver the full document as source. Registered from
	 * inside woocommerce_mail_callback_params because that filter runs while
	 * WC_Email::send() is assembling its wp_mail() call, just before wp_mail()
	 * asks for the content type — and self-removing, because wp_mail() applies
	 * the filter exactly once per send.
	 *
	 * @return void
	 */
	private static function force_html_content_type() {
		add_filter( 'wp_mail_content_type', array( __CLASS__, 'html_content_type' ) );
	}

	/**
	 * Content-Type filter callback: text/html, once.
	 *
	 * @return string
	 */
	public static function html_content_type() {
		remove_filter( 'wp_mail_content_type', array( __CLASS__, 'html_content_type' ) );

		return 'text/html';
	}

	/**
	 * Allowed HTML for rendered email bodies: post HTML plus the document,
	 * style and table markup email clients need.
	 *
	 * @return array
	 */
	public static function email_allowed_html() {
		$allowed = wp_kses_allowed_html( 'post' );

		$table_attrs = array(
			'align'       => true,
			'valign'      => true,
			'bgcolor'     => true,
			'background'  => true,
			'width'       => true,
			'height'      => true,
			'border'      => true,
			'cellpadding' => true,
			'cellspacing' => true,
			'role'        => true,
			'class'       => true,
			'id'          => true,
			'style'       => true,
			'dir'         => true,
		);

		foreach ( array( 'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th' ) as $tag ) {
			$allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? $allowed[ $tag ] : array(), $table_attrs );
		}

		$allowed['html']   = array(
			'lang'  => true,
			'dir'   => true,
			'xmlns' => true,
		);
		$allowed['head']   = array();
		$allowed['body']   = array(
			'style'   => true,
			'class'   => true,
			'bgcolor' => true,
			'dir'     => true,
		);
		$allowed['title']  = array();
		$allowed['meta']   = array(
			'charset'    => true,
			'name'       => true,
			'content'    => true,
			'http-equiv' => true,
		);
		$allowed['style']  = array(
			'type'  => true,
			'media' => true,
		);
		$allowed['center'] = array(
			'style' => true,
			'class' => true,
		);
		$allowed['font']   = array(
			'color' => true,
			'face'  => true,
			'size'  => true,
			'style' => true,
		);
		$allowed['img']    = array_merge(
			$allowed['img'],
			array(
				'border' => true,
				'align'  => true,
			)
		);

		return array_merge( $allowed, self::svg_allowed_html() );
	}

	/**
	 * Inline SVG tags and attributes kept by wp_kses (icon-list icons).
	 * kses lower-cases attribute names, so viewBox is listed as viewbox.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function svg_allowed_html() {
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
}

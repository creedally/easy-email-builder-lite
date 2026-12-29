<?php
/**
 * The "Email Template Settings" screen: maps WordPress transactional emails
 * onto saved templates, and owns the option they are stored in.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the Email Templates → Settings screen and email configuration.
 *
 * Stores and sanitizes the platform-level email settings, including master
 * enablement toggles and mappings between supported WordPress emails and
 * saved Easy Email Builder Lite templates.
 *
 * WordPress email mappings are consumed at send time by EEBLite_Default and
 * EEBLite_Contact_Form_7. WooCommerce email template mappings are managed separately
 * through WooCommerce's email settings, while this class manages the
 * WooCommerce master enablement toggle.
 *
 * Settings are registered through the WordPress Settings API and sanitized
 * consistently for both administrative and REST API updates.
 *
 * @package EEBLite_Plugin
 */
class EEBLite_Email_Settings {

	/**
	 * Option name used to store email settings.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'eeblite_email_settings';

	/**
	 * Settings API group identifier.
	 *
	 * @var string
	 */
	const GROUP = 'eeblite_email_settings_group';

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'eeblite-email-settings';

	/**
	 * Registers hooks for the email settings administration screen.
	 *
	 * Adds the settings page, registers its settings, and enqueues the
	 * required administrative assets.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * The WordPress emails this screen can point at a template.
	 *
	 * @return array Source slug => array( label, description ).
	 */
	public static function sources() {
		return array(
			'new_user_registration'       => array(
				'label'       => __( 'New User Registration', 'easy-email-builder-lite' ),
				'description' => __( 'Email sent to the user when they register.', 'easy-email-builder-lite' ),
				'icon'        => 'user-plus',
			),
			'new_user_registration_admin' => array(
				'label'       => __( 'New User Registration (Admin)', 'easy-email-builder-lite' ),
				'description' => __( 'Email sent to the site admin when a new user registers.', 'easy-email-builder-lite' ),
				'icon'        => 'user-plus',
			),
			'password_reset'              => array(
				'label'       => __( 'Password Reset Request', 'easy-email-builder-lite' ),
				'description' => __( 'Email sent when a user requests a password reset.', 'easy-email-builder-lite' ),
				'icon'        => 'key',
			),
			'password_changed'            => array(
				'label'       => __( 'Password Changed', 'easy-email-builder-lite' ),
				'description' => __( "Email sent after a user's password is changed.", 'easy-email-builder-lite' ),
				'icon'        => 'shield-check',
			),
		);
	}

	/**
	 * URL of this plugin's own "Email Templates → Settings" screen.
	 *
	 * @return string
	 */
	public static function settings_url() {
		return add_query_arg( array( 'page' => self::PAGE_SLUG ), admin_url( 'admin.php' ) );
	}

	/**
	 * URL of WooCommerce's own "Settings → Emails" screen.
	 *
	 * The per-email WooCommerce mapping is configured there rather than here,
	 * so the picker sits beside everything else that email already exposes.
	 * `tab=email` is singular — that is the slug WooCommerce registers.
	 *
	 * @return string
	 */
	public static function woocommerce_emails_url() {
		return add_query_arg(
			array(
				'page' => 'wc-settings',
				'tab'  => 'email',
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Retrieves the Contact Form 7 administration URL.
	 *
	 * Builds the URL for the Contact Form 7 management page in the WordPress
	 * administration area.
	 *
	 * @return string Contact Form 7 administration URL.
	 */
	public static function contact_forms_url() {
		return add_query_arg( 'page', 'wpcf7', admin_url( 'admin.php' ) );
	}

	/**
	 * Retrieves the default email settings.
	 *
	 * Initializes the platform-level enablement flags and WordPress email
	 * configuration. Each registered WordPress email source is enabled by
	 * default and has no template assigned until one is selected.
	 *
	 * @return array Default email settings, including platform toggles and
	 *               WordPress email source configurations.
	 */
	public static function defaults() {
		$settings = array(
			'wordpress_enabled'   => 1,
			'woocommerce_enabled' => 0,
			'cf7_enabled'         => 0,
			'wordpress'           => array(),
		);

		foreach ( array_keys( self::sources() ) as $source ) {
			$settings['wordpress'][ $source ]         = 0;
			$settings['wordpress'][ $source . '_id' ] = 0;
		}

		return $settings;
	}

	/**
	 * Current settings, normalized — every key is present, so callers and
	 * the template never need isset() checks.
	 *
	 * @return array Normalized email settings.
	 */
	public static function get_settings() {
		return self::sanitize( get_option( self::OPTION_KEY, array() ) );
	}

	/**
	 * Checks whether a template is assigned to a WordPress email source.
	 *
	 * Retrieves the saved email settings and checks whether the specified
	 * template ID matches the template assigned to any registered WordPress
	 * email source.
	 *
	 * @param int $template_id Email template post ID.
	 * @return bool True if the template is assigned to a WordPress email source,
	 *              otherwise false.
	 */
	public static function is_wordpress_mapped_template( $template_id ) {
		$settings = self::get_settings();
		foreach ( array_keys( self::sources() ) as $source ) {
			if ( (int) $settings['wordpress'][ $source . '_id' ] === (int) $template_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Checks whether the current user may change or delete a template, given where it is used.
	 *
	 * Account and store emails can carry password links, so their templates need
	 * the capability that is required to assign them.
	 *
	 * @param int $template_id Email template post ID.
	 * @return bool
	 */
	public static function can_manage_assigned_template( $template_id ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		if ( self::is_wordpress_mapped_template( $template_id ) ) {
			return false;
		}
		return current_user_can( 'manage_woocommerce' ) || ! EEBLite_WooCommerce::is_mapped_template( $template_id ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
	}

	/**
	 * Assign a freshly created template to a WordPress email.
	 *
	 * Used when the builder is opened from one of this screen's per-email
	 * "Create Template" links and the author creates a brand-new template
	 * there. Mirrors how the row's picker saves the mapping — into the
	 * plugin's own settings option, under the source's `_id` key — without
	 * touching the source's own enable flag (the row already has to be on for
	 * its button to be usable).
	 *
	 * @param string $source      Source slug from sources(), e.g. `password_reset`.
	 * @param int    $template_id Newly created template post ID.
	 * @return bool True when the mapping was stored.
	 */
	public static function assign_template( $source, $template_id ) {
		$source      = sanitize_key( (string) $source );
		$template_id = absint( $template_id );

		if ( '' === $source || ! $template_id || ! array_key_exists( $source, self::sources() ) ) {
			return false;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$template = get_post( $template_id );
		if ( ! $template || EEBLITE_POST_TYPE !== $template->post_type || 'publish' !== $template->post_status ) {
			return false;
		}

		$settings = self::get_settings();
		if ( empty( $settings['wordpress_enabled'] ) ) {
			return false;
		}

		$settings['wordpress'][ $source . '_id' ] = $template_id;

		update_option( self::OPTION_KEY, $settings );

		return true;
	}

	/**
	 * Whitelist the stored settings.
	 *
	 * Registered as the option's `sanitize_callback`, so it also runs on any
	 * `update_option()` for this key. Deliberately strict: flags become 0/1,
	 * and a template id that no longer resolves to a published
	 * `eeblite_template` post is dropped back to 0 rather than kept as a dangling
	 * reference (e.g. a template that was later trashed).
	 *
	 * @param mixed $input Raw option value.
	 * @return array Normalized settings.
	 */
	public static function sanitize( $input ) {
		$input     = is_array( $input ) ? $input : array();
		$wordpress = ( isset( $input['wordpress'] ) && is_array( $input['wordpress'] ) ) ? $input['wordpress'] : array();

		$clean = array(
			'wordpress_enabled'   => empty( $input['wordpress_enabled'] ) ? 0 : 1,
			'woocommerce_enabled' => empty( $input['woocommerce_enabled'] ) ? 0 : 1,
			'cf7_enabled'         => empty( $input['cf7_enabled'] ) ? 0 : 1,
			'wordpress'           => array(),
		);

		foreach ( array_keys( self::sources() ) as $source ) {
			$clean['wordpress'][ $source ]         = empty( $wordpress[ $source ] ) ? 0 : 1;
			$clean['wordpress'][ $source . '_id' ] = self::sanitize_template_id(
				isset( $wordpress[ $source . '_id' ] ) ? $wordpress[ $source . '_id' ] : 0
			);
		}

		return $clean;
	}

	/**
	 * Cast to a usable template id, or 0 when it doesn't resolve.
	 *
	 * @param mixed $value Raw id.
	 * @return int Post ID, or 0.
	 */
	private static function sanitize_template_id( $value ) {
		$id = absint( $value );
		if ( ! $id ) {
			return 0;
		}

		$post = get_post( $id );
		if ( ! $post || EEBLITE_POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return 0;
		}

		return $id;
	}

	/**
	 * Registers the Email Templates Settings submenu page.
	 *
	 * Adds the settings page under the Easy Email Builder Lite menu and restricts
	 * access to users with the `manage_options` capability.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			'eeblite-templates',
			__( 'Email Template Settings', 'easy-email-builder-lite' ),
			__( 'Settings', 'easy-email-builder-lite' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Registers the email settings option with the WordPress Settings API.
	 *
	 * Configures the option type, sanitization callback, and default values
	 * used when the email settings are registered or updated.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::GROUP,
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Published templates as id => title, for the select menus.
	 *
	 * Public because the WooCommerce integration reuses it to populate the
	 * per-email "Email Template" picker on WooCommerce → Settings → Emails
	 * (see EEBLite_WooCommerce::template_choices()).
	 *
	 * @return array Post ID => post title.
	 */
	public static function template_choices() {
		$posts = get_posts(
			array(
				'post_type'      => EEBLITE_POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);

		$choices = array();
		foreach ( $posts as $post ) {
			$title = trim( $post->post_title );
			if ( '' !== $title ) {
				$choices[ $post->ID ] = $title;
			}
		}

		return $choices;
	}

	/**
	 * Builder URL for a template.
	 *
	 * Public for the same reason as template_choices(): EEBLite_WooCommerce builds
	 * its "Create/Edit Template" links from here so both screens send authors
	 * to the same place.
	 *
	 * @param int $template_id Template to edit; 0 for a brand-new one.
	 * @return string
	 */
	public static function builder_url( $template_id = 0 ) {
		$args = array( 'page' => 'eeblite-builder' );

		if ( $template_id ) {
			$args['template_id'] = $template_id;
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Renders the Email Settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'easy-email-builder-lite' ) );
		}

		$settings = self::get_settings();

		$rows                   = $this->build_rows( self::sources(), $settings['wordpress'], 'eb-wp' );
		$all_templates          = self::template_choices();
		$woocommerce_enabled    = ! empty( $settings['woocommerce_enabled'] );
		$cf7_enabled            = ! empty( $settings['cf7_enabled'] );
		$has_woocommerce        = class_exists( 'WooCommerce' );
		$has_cf7                = class_exists( 'WPCF7' );
		$woocommerce_emails_url = self::woocommerce_emails_url();
		$contact_forms_url      = self::contact_forms_url();

		include EEBLITE_PLUGIN_DIR . 'templates/email-settings-page.php';
	}

	/**
	 * Turn a source map + its stored values into the rows the template renders.
	 *
	 * @param array  $sources Source slug => array( label, description ).
	 * @param array  $stored  Stored values for those slugs.
	 * @param string $prefix  Input-name prefix, e.g. `eb-wp`.
	 * @return array
	 */
	private function build_rows( $sources, $stored, $prefix ) {
		$rows = array();

		foreach ( $sources as $source => $meta ) {
			$selected = isset( $stored[ $source . '_id' ] ) ? (int) $stored[ $source . '_id' ] : 0;

			$base_url = add_query_arg( 'wp_source', $source, self::builder_url() );

			$rows[ $source ] = array(
				'label'        => $meta['label'],
				'description'  => $meta['description'],
				'icon'         => isset( $meta['icon'] ) ? $meta['icon'] : '',
				'input_id'     => $prefix . '-' . str_replace( '_', '-', $source ),
				'input_name'   => 'eeblite_' . $source,
				'enabled'      => ! empty( $stored[ $source ] ),
				'selected_id'  => $selected,
				'edit_url'     => $selected ? add_query_arg( 'template_id', $selected, $base_url ) : $base_url,
				'create_url'   => $base_url,
				'button_label' => $selected
					? __( 'Edit Template', 'easy-email-builder-lite' )
					: __( 'Create Template', 'easy-email-builder-lite' ),
			);
		}

		return $rows;
	}

	/**
	 * This screen needs its own stylesheet and a small controller bundle —
	 * not the builder, and not the shared PostCSS bundle (every class this
	 * page uses is BEM from assets/scss, plus wp-admin's own core styles).
	 */
	public function enqueue_assets() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page-routing check, not a state-changing action.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( self::PAGE_SLUG !== $page ) {
			return;
		}

		$css_rel  = 'assets/build/css/eb-email-settings.min.css';
		$css_path = EEBLITE_PLUGIN_DIR . $css_rel;
		if ( file_exists( $css_path ) ) {
			wp_enqueue_style( 'eeblite-email-settings', EEBLITE_PLUGIN_URL . $css_rel, array(), filemtime( $css_path ) );
		}

		$js_rel  = 'assets/build/js/eb-email-settings.js';
		$js_path = EEBLITE_PLUGIN_DIR . $js_rel;
		if ( ! file_exists( $js_path ) ) {
			return;
		}

		$asset = EEBLite_Admin::read_asset_file( 'eb-email-settings' );

		wp_enqueue_script(
			'eeblite-email-settings',
			EEBLITE_PLUGIN_URL . $js_rel,
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_set_script_translations( 'eeblite-email-settings', 'easy-email-builder-lite' );

		wp_localize_script(
			'eeblite-email-settings',
			'EEBLITE_EMAIL_SETTINGS',
			array(
				'restUrl' => esc_url_raw( rest_url( EEBLite_REST::NS ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
			)
		);
	}
}

<?php
/**
 * Global branding settings (logo, header, button, footer) that seed defaults for new blocks/templates.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the Email Builder branding settings.
 *
 * Provides a settings screen for configuring the brand logo, name, header
 * and button colors, footer content and colors, and unsubscribe link.
 *
 * Branding settings are supplied to the builder through EEBLITE_DATA.branding
 * and are used as default values for starter templates and newly created
 * branding-related blocks. Updating these settings does not modify
 * previously saved templates or existing blocks.
 */
class EEBLite_Branding {

	/**
	 * Option key used to store branding settings.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'eeblite_branding';

	/**
	 * Settings group used to register branding options.
	 *
	 * @var string
	 */
	const GROUP = 'eeblite_branding_group';

	/**
	 * Admin page slug for branding settings.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'eeblite-branding';

	/**
	 * Legacy option key used by previous branding implementations.
	 *
	 * @var string
	 */
	const LEGACY_OPTION_KEY = 'wpeb_branding';

	/**
	 * Initializes branding settings hooks.
	 *
	 * Registers the admin menu, settings, and required admin assets.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Retrieves the default branding settings.
	 *
	 * Provides the default values used by email blocks and starter templates.
	 * These defaults preserve the existing design until custom branding
	 * settings are saved.
	 *
	 * @return array Default branding settings.
	 */
	public static function defaults() {
		return array(
			'brand_name'   => 'Your Brand',
			'brand_logo'   => '',
			'header_bg'    => '#0E7C66',
			'header_color' => '#FFFFFF',
			'button_bg'    => '#0E7C66',
			'button_color' => '#FFFFFF',
			'footer_bg'    => '#F7F8F9',
			'footer_color' => '#9AA1AC',
			'footer_text'  => '123 Market Street, Suite 400, San Francisco, CA — You are receiving this because you subscribed.',
			'unsub_text'   => 'Unsubscribe',
			'unsub_url'    => '{{unsubscribe.url}}',
		);
	}

	/**
	 * Retrieves the saved branding settings merged with the defaults.
	 *
	 * Falls back to the default settings when the stored option is invalid
	 * and excludes the legacy social_links field from the returned data.
	 *
	 * @return array Merged branding settings.
	 */
	public static function get_branding() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$branding = array_merge( self::defaults(), $saved );
		unset( $branding['social_links'] );
		return $branding;
	}

	/**
	 * Migrates branding settings from a legacy option key to the current key.
	 *
	 * Preserves existing branding settings from the previous WP Email Builder
	 * option. Copies the legacy value only when the current option is missing
	 * or empty, then removes the legacy option.
	 *
	 * @param string $new_key Current branding option key.
	 * @param string $old_key Legacy branding option key.
	 * @return void
	 */
	private static function migrate_option_key( $new_key, $old_key ) {
		$old = get_option( $old_key, null );
		if ( null === $old || false === $old ) {
			return;
		}
		$new = get_option( $new_key, null );
		if ( ! is_array( $new ) || ! $new ) {
			update_option( $new_key, $old );
		}
		delete_option( $old_key );
	}

	/**
	 * Registers the Branding submenu under Email Templates.
	 *
	 * Restricts access to users who have the manage_options capability.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			'eeblite-templates',
			__( 'Branding', 'easy-email-builder-lite' ),
			__( 'Branding', 'easy-email-builder-lite' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Registers the branding settings and migrates legacy option data.
	 *
	 * Configures the branding option with its sanitization callback
	 * and default values.
	 *
	 * @return void
	 */
	public function register_settings() {
		self::migrate_option_key( self::OPTION_KEY, self::LEGACY_OPTION_KEY );

		register_setting(
			self::GROUP,
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitizes the submitted branding settings.
	 *
	 * Validates and sanitizes branding text, logo URL, color values, footer
	 * content, and unsubscribe settings. Uses the default values when required
	 * fields are empty or color values are invalid.
	 *
	 * @param array $input Raw branding settings submitted through the options API.
	 * @return array Sanitized branding settings.
	 */
	public function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? $input : array();

		return array(
			'brand_name'   => isset( $input['brand_name'] ) && '' !== trim( $input['brand_name'] )
				? sanitize_text_field( $input['brand_name'] )
				: $defaults['brand_name'],
			'brand_logo'   => ! empty( $input['brand_logo'] ) ? esc_url_raw( $input['brand_logo'] ) : '',
			'header_bg'    => $this->sanitize_color( $input['header_bg'] ?? '', $defaults['header_bg'] ),
			'header_color' => $this->sanitize_color( $input['header_color'] ?? '', $defaults['header_color'] ),
			'button_bg'    => $this->sanitize_color( $input['button_bg'] ?? '', $defaults['button_bg'] ),
			'button_color' => $this->sanitize_color( $input['button_color'] ?? '', $defaults['button_color'] ),
			'footer_bg'    => $this->sanitize_color( $input['footer_bg'] ?? '', $defaults['footer_bg'] ),
			'footer_color' => $this->sanitize_color( $input['footer_color'] ?? '', $defaults['footer_color'] ),
			'footer_text'  => isset( $input['footer_text'] ) && '' !== trim( $input['footer_text'] )
				? sanitize_textarea_field( $input['footer_text'] )
				: $defaults['footer_text'],
			'unsub_text'   => isset( $input['unsub_text'] ) && '' !== trim( $input['unsub_text'] )
				? sanitize_text_field( $input['unsub_text'] )
				: $defaults['unsub_text'],
			'unsub_url'    => isset( $input['unsub_url'] ) && '' !== trim( $input['unsub_url'] )
				? sanitize_text_field( $input['unsub_url'] )
				: $defaults['unsub_url'],
		);
	}

	/**
	 * Sanitizes a hexadecimal color value.
	 *
	 * Returns the specified fallback when the provided value is not a valid
	 * hexadecimal color.
	 *
	 * @param string $value    Color value to sanitize.
	 * @param string $fallback Fallback color for invalid values.
	 * @return string Sanitized hexadecimal color or the fallback value.
	 */
	private function sanitize_color( $value, $fallback ) {
		$clean = sanitize_hex_color( is_string( $value ) ? $value : '' );
		return $clean ? $clean : $fallback;
	}

	/**
	 * Enqueues assets required by the Branding settings page.
	 *
	 * Loads the WordPress color picker, media library, and shared admin
	 * stylesheet only when the Branding settings screen is active.
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by the admin_enqueue_scripts callback signature.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection, not a state-changing action.
		if ( self::PAGE_SLUG !== ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' ) ) {
			return;
		}

		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_media();
		wp_enqueue_script( 'eeblite-branding', EEBLITE_PLUGIN_URL . 'assets/js/admin-branding.js', array( 'jquery', 'wp-color-picker' ), EEBLITE_VERSION, true );
		wp_localize_script(
			'eeblite-branding',
			'EEBLITE_BRANDING',
			array(
				'brandName'  => __( 'Your Brand', 'easy-email-builder-lite' ),
				'selectLogo' => __( 'Select or upload a logo', 'easy-email-builder-lite' ),
				'useLogo'    => __( 'Use this logo', 'easy-email-builder-lite' ),
				'changeLogo' => __( 'Change logo', 'easy-email-builder-lite' ),
				'uploadLogo' => __( 'Upload logo', 'easy-email-builder-lite' ),
			)
		);

		$css_rel  = 'assets/build/css/eb-style.min.css';
		$css_path = EEBLITE_PLUGIN_DIR . $css_rel;
		if ( file_exists( $css_path ) ) {
			wp_enqueue_style( 'eeblite-builder', EEBLITE_PLUGIN_URL . $css_rel, array(), filemtime( $css_path ) );
		}
	}

	/**
	 * Renders the Branding settings page.
	 *
	 * Verifies that the current user has permission to manage site options,
	 * retrieves the saved branding settings, and loads the page template.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'easy-email-builder-lite' ) );
		}
		$branding = self::get_branding();
		include EEBLITE_PLUGIN_DIR . 'templates/branding-page.php';
	}
}

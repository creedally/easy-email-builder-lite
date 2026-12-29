<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The bootstrap class is intentionally defined in the loader.
/**
 * Plugin core loader, classes, and helper functions.
 *
 * @package EasyEmailBuilder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-post-type.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-merge-tags.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-icon-png.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-svg-image.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-renderer.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-html-importer.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-sanitizer.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-rest.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-admin.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-categories.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-branding.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-theme.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-email-settings.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-default.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-woocommerce.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-contact-form-7.php';
require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-default-templates.php';

/**
 * Main plugin bootstrap.
 */
final class EEBLite_Plugin {

	/**
	 * Holds the singleton instance.
	 *
	 * @var EEBLite_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Retrieves the singleton instance of the plugin.
	 *
	 * @return EEBLite_Plugin The plugin instance.
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initializes the plugin classes and registers integration loading.
	 */
	private function __construct() {
		new EEBLite_Post_Type();
		new EEBLite_REST();
		new EEBLite_Admin();
		new EEBLite_Categories();
		new EEBLite_Branding();
		new EEBLite_Theme();
		new EEBLite_Email_Settings();
		new EEBLite_Default_Templates();

		add_action( 'plugins_loaded', array( $this, 'load_integrations' ), 20 );
	}

	/**
	 * Loads the email handling, and integrations when their plugins are active.
	 *
	 * Initializes WooCommerce and Contact Form 7 integrations only when
	 * the corresponding plugins are available.
	 *
	 * @return void
	 */
	public function load_integrations() {
		/**
		 * Filters whether this plugin applies templates to outgoing emails.
		 *
		 * Another plugin that uses the same templates can return false and send
		 * them itself, so that an email is never processed twice.
		 *
		 * @param bool $send Whether to apply templates to emails.
		 */
		$send = (bool) apply_filters( 'eeblite_send_emails', true );

		if ( $send ) {
			new EEBLite_Default();
		}

		if ( class_exists( 'WooCommerce' ) ) {
			new EEBLite_WooCommerce( $send );
		}

		if ( $send && class_exists( 'WPCF7' ) ) {
			new EEBLite_Contact_Form_7();
		}
	}
}

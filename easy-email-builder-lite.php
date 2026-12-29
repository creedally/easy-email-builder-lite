<?php
/**
 * Plugin Name:       Easy Email Builder Lite
 * Plugin URI:        https://store.creedally.com
 * Description:       Drag-and-drop email template builder with modern starter templates, HTML import, WooCommerce and Contact Form 7 integrations, dynamic content, conditional display, and server-side email rendering.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            CreedAlly
 * Author URI:        https://creedally.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       easy-email-builder-lite
 *
 * @package EasyEmailBuilder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'EEBLITE_VERSION', '1.0.0' );
define( 'EEBLITE_PLUGIN_FILE', __FILE__ );
define( 'EEBLITE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EEBLITE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'EEBLITE_POST_TYPE', 'eeblite_template' );
define( 'EEBLITE_TAXONOMY', 'eeblite_template_cat' );
define( 'EEBLITE_CAPABILITY', 'eeblite_manage_templates' );
define( 'EEBLITE_UPGRADE_URL', 'https://easyemailbuilder.com/' );

require_once EEBLITE_PLUGIN_DIR . 'includes/class-eeblite-loader.php';

/**
 * Public helper — render a saved template to final email-ready HTML.
 *
 * Usage from your own code (e.g. a WooCommerce email class, a cron job, etc.):
 *
 *   $html = eeblite_render_template( $template_id, array(
 *       'customer' => array( 'first_name' => 'Jane', 'email' => 'jane@example.com' ),
 *       'order'    => array( 'number' => '1042', 'total' => '$84.00' ),
 *   ) );
 *
 * With WooCommerce you can build the context for you:
 *
 *   $html = eeblite_render_template( $template_id, EEBLite_WooCommerce::build_context( array( 'order' => $order ) ) );
 *
 * @param int   $template_id Post ID of the eeblite_template.
 * @param array $context     Nested associative array used to resolve {{tags}} and conditions.
 * @return string|WP_Error
 */
function eeblite_render_template( $template_id, $context = array() ) {
	return EEBLite_Renderer::render_by_id( $template_id, $context );
}

/**
 * Initializes the plugin's post type, taxonomy, role capabilities, and default
 * theme settings, then refreshes rewrite rules during activation.
 *
 * @return void
 */
function eeblite_activate() {
	$post_type = new EEBLite_Post_Type();
	$post_type->grant_role_caps();
	$post_type->register_post_type();
	$post_type->register_taxonomy();
	EEBLite_Theme::seed_on_activation();
	// This is restricted on normal requests, but required once after registering rewrites.
	// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.flush_rewrite_rules_flush_rewrite_rules -- Activation hook only.
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'eeblite_activate' );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', EEBLITE_PLUGIN_FILE, true );
		}
	}
);

/**
 * Refreshes rewrite rules when the plugin is deactivated.
 *
 * @return void
 */
function eeblite_deactivate() {
	// This is restricted on normal requests, but required once after unregistering rewrites.
	// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.flush_rewrite_rules_flush_rewrite_rules -- Deactivation hook only.
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'eeblite_deactivate' );

EEBLite_Plugin::instance();

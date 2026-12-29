<?php
/**
 * Custom post type and taxonomy registration for saved email templates.
 *
 * Registers the email template post type, template category taxonomy, and
 * role capabilities required to manage saved templates.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the storage layer for saved email templates.
 *
 * Creates a custom post type where each post represents an email template
 * and a hierarchical taxonomy for organizing templates into categories.
 * Template data is stored in post content so WordPress revisions can
 * preserve previous versions and support restoration through the builder's
 * revision endpoints.
 *
 * @package EEBLite_Plugin
 */
class EEBLite_Post_Type {

	/**
	 * Option that records that the roles received access.
	 *
	 * @var string
	 */
	const CAPS_OPTION = 'eeblite_role_access_granted';

	/**
	 * Registers hooks for capabilities, the template post type, and taxonomy.
	 *
	 * Hooks capability registration to run early during initialization and
	 * registers the custom post type and taxonomy during the WordPress init
	 * action.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'grant_role_caps' ), 0 );
		add_filter(
			'user_has_cap',
			function ( $allcaps, $caps, $args ) {
				unset( $caps );
				if ( empty( $args[0] ) || ( EEBLITE_CAPABILITY !== $args[0] && ! in_array( $args[0], array( 'eeblite_edit_template', 'eeblite_read_template', 'eeblite_delete_template' ), true ) ) ) {
					return $allcaps;
				}
				if ( empty( $allcaps['manage_options'] ) ) {
					return $allcaps;
				}
				$allcaps[ $args[0] ] = true;
				return $allcaps;
			},
			10,
			3
		);
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'register_taxonomy' ) );
	}

	/**
	 * Grants template-management capability to administrator and editor roles.
	 *
	 * Runs once for each site, so access that a site owner removes later stays removed.
	 *
	 * @return void
	 */
	public function grant_role_caps() {
		if ( get_option( self::CAPS_OPTION ) ) {
			return;
		}
		foreach ( array( 'administrator', 'editor' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( array( EEBLITE_CAPABILITY, 'eeblite_edit_template', 'eeblite_read_template', 'eeblite_delete_template' ) as $cap ) {
				if ( ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}
		}
		update_option( self::CAPS_OPTION, 1 );
	}

	/**
	 * Registers the email template post type.
	 *
	 * The post type is hidden from the public site, the WordPress admin menus
	 * and the core REST API. Templates are managed on the plugin's own screens.
	 *
	 * @return void
	 */
	public function register_post_type() {
		register_post_type(
			EEBLITE_POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Email Templates', 'easy-email-builder-lite' ),
					'singular_name' => __( 'Email Template', 'easy-email-builder-lite' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_menu'    => false,
				'show_in_rest'    => false,
				'supports'        => array( 'title', 'revisions', 'author' ),
				'capability_type' => array( 'eeblite_template', 'eeblite_templates' ),
				'capabilities'    => array(
					'edit_post'              => 'eeblite_edit_template',
					'read_post'              => 'eeblite_read_template',
					'delete_post'            => 'eeblite_delete_template',
					'read'                   => EEBLITE_CAPABILITY,
					'edit_posts'             => EEBLITE_CAPABILITY,
					'edit_others_posts'      => EEBLITE_CAPABILITY,
					'publish_posts'          => EEBLITE_CAPABILITY,
					'read_private_posts'     => EEBLITE_CAPABILITY,
					'delete_posts'           => EEBLITE_CAPABILITY,
					'delete_private_posts'   => EEBLITE_CAPABILITY,
					'delete_published_posts' => EEBLITE_CAPABILITY,
					'delete_others_posts'    => EEBLITE_CAPABILITY,
					'edit_private_posts'     => EEBLITE_CAPABILITY,
					'edit_published_posts'   => EEBLITE_CAPABILITY,
					'create_posts'           => EEBLITE_CAPABILITY,
				),
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Registers the hierarchical email template category taxonomy.
	 *
	 * Associates the template category taxonomy with the email template
	 * post type and configures its labels. The taxonomy is not exposed
	 * through the public interface, standard admin UI, or REST API.
	 *
	 * @return void
	 */
	public function register_taxonomy() {
		register_taxonomy(
			EEBLITE_TAXONOMY,
			EEBLITE_POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Template Categories', 'easy-email-builder-lite' ),
					'singular_name' => __( 'Template Category', 'easy-email-builder-lite' ),
				),
				'hierarchical' => true,
				'public'       => false,
				'show_ui'      => false,
				'show_in_rest' => false,
			)
		);
	}
}

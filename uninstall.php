<?php
/**
 * Destructive cleanup is deliberately opt-in.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Deletes plugin data for the current site when deletion is enabled.
 *
 * @return void
 */
function eeblite_uninstall_site_data() {
	global $wpdb;

	if ( ! get_option( 'eeblite_delete_data_on_uninstall', false ) ) {
		return;
	}

	// Another active plugin can use the same templates. Then only this plugin's own access rights are removed.
	$keep_shared = (bool) apply_filters( 'eeblite_keep_shared_data', false );

	do {
		if ( $keep_shared ) {
			break;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'eeblite_template',
				'post_status'    => 'any',
				'posts_per_page' => 100,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
	} while ( ! empty( $ids ) );

	$term_ids = $keep_shared ? array() : get_terms(
		array(
			'taxonomy'   => 'eeblite_template_cat',
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);
	if ( ! is_wp_error( $term_ids ) ) {
		foreach ( $term_ids as $term_id ) {
			wp_delete_term( $term_id, 'eeblite_template_cat' );
		}
	}

	$like    = $wpdb->esc_like( 'eeblite_' ) . '%';
	$options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table name is WP core; one-off uninstall cleanup.
	foreach ( $options as $option ) {
		if ( $keep_shared && in_array( $option, array( 'eeblite_email_settings', 'eeblite_default_templates_created' ), true ) ) {
			continue;
		}
		delete_option( $option );
	}
	$transients = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_eeblite_rl_' ) . '%', $wpdb->esc_like( '_transient_timeout_eeblite_rl_' ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table name is WP core; one-off uninstall cleanup.
	foreach ( $transients as $transient ) {
		delete_option( $transient );
	}
	foreach ( wp_roles()->roles as $role_name => $role_data ) {
		$role = get_role( $role_name );
		if ( $role ) {
			foreach ( array( 'eeblite_manage_templates', 'eeblite_edit_template', 'eeblite_read_template', 'eeblite_delete_template' ) as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}
}

if ( is_multisite() ) {
	$eeblite_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $eeblite_site_ids as $eeblite_site_id ) {
		switch_to_blog( $eeblite_site_id );
		eeblite_uninstall_site_data();
		restore_current_blog();
	}
} else {
	eeblite_uninstall_site_data();
}

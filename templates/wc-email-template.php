<?php
/**
 * WooCommerce email body override: renders the Email Builder template mapped
 * to this email instead of WooCommerce's own layout.
 *
 * Not included directly — EEBLite_WooCommerce::override_email_template() swaps it
 * in through the `wc_get_template` filter. By the time WooCommerce includes
 * it, `$args` has been extracted, so $email is in scope.
 *
 * All the work happens in EEBLite_WooCommerce::render_email_body(), which the
 * mail-time fallback in EEBLite_WooCommerce::replace_mapped_message() shares; this
 * file only emits the result.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! isset( $email ) || ! $email instanceof WC_Email ) {
	return;
}

$eeblite_template_id = EEBLite_WooCommerce::get_selected_template_id( $email );

if ( ! $eeblite_template_id ) {
	return;
}

$eeblite_html = EEBLite_WooCommerce::render_email_body( $eeblite_template_id, $email );

if ( is_wp_error( $eeblite_html ) || '' === trim( $eeblite_html ) ) {
	return;
}


EEBLite_WooCommerce::mark_body_replaced( $email );

echo wp_kses( $eeblite_html, EEBLite_WooCommerce::email_allowed_html() );

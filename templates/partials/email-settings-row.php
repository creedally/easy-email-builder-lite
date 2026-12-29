<?php
/**
 * One template card on the Email Templates → Settings screen: the email's
 * name and description, a toggle that opts it in, and the template picker
 * plus Manage/Create button it reveals.
 *
 * Rendered by templates/email-settings-page.php, which loops over `$rows` and
 * supplies the icon partial. WooCommerce does not use these cards — its emails
 * are configured on WooCommerce's own screen (see EEBLite_WooCommerce).
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Published templates, as post ID => title, for the select menu.
 *
 * @var array $all_templates
 */
if ( ! function_exists( 'eeblite_render_icon' ) ) {
	require_once EEBLITE_PLUGIN_DIR . 'templates/partials/icons.php';
}
?>
<?php foreach ( $rows as $eeblite_source => $eeblite_row ) : ?>
	<article class="eb-template-card">
		<div class="eb-template-card__head">
			<span class="eb-template-card__icon">
				<?php eeblite_render_icon( isset( $eeblite_row['icon'] ) ? $eeblite_row['icon'] : '' ); ?>
			</span>

			<label class="eb-settings__toggle" for="<?php echo esc_attr( $eeblite_row['input_id'] ); ?>">
				<input type="checkbox" class="eb-settings__toggle-input eb-item-toggle" id="<?php echo esc_attr( $eeblite_row['input_id'] ); ?>"
					name="<?php echo esc_attr( $eeblite_row['input_name'] ); ?>" value="1"
					<?php checked( $eeblite_row['enabled'] ); ?>>
				<span class="eb-settings__toggle-track" aria-hidden="true"></span>
				<span class="screen-reader-text">
					<?php
					printf(
						/* translators: %s: email type name, e.g. "New order". */
						esc_html__( 'Use an email template for %s', 'easy-email-builder-lite' ),
						esc_html( $eeblite_row['label'] )
					);
					?>
				</span>
			</label>
		</div>

		<h3 class="eb-template-card__title"><?php echo esc_html( $eeblite_row['label'] ); ?></h3>
		<p class="eb-template-card__desc"><?php echo esc_html( $eeblite_row['description'] ); ?></p>

		<div class="eb-template-card__foot">
			<div class="eb-select">
				<label class="screen-reader-text" for="<?php echo esc_attr( $eeblite_row['input_id'] ); ?>-template">
					<?php
					printf(
						/* translators: %s: email type name, e.g. "New order". */
						esc_html__( 'Email template for %s', 'easy-email-builder-lite' ),
						esc_html( $eeblite_row['label'] )
					);
					?>
				</label>
				<select class="eb-select__control eb-template-select" id="<?php echo esc_attr( $eeblite_row['input_id'] ); ?>-template"
					data-source="<?php echo esc_attr( $eeblite_source ); ?>" <?php disabled( empty( $eeblite_row['enabled'] ) ); ?>>
					<option value="" <?php selected( $eeblite_row['selected_id'], 0 ); ?>><?php esc_html_e( 'Select Template', 'easy-email-builder-lite' ); ?></option>
					<?php foreach ( $all_templates as $eeblite_template_id => $eeblite_template_title ) : ?>
						<option value="<?php echo esc_attr( $eeblite_template_id ); ?>" <?php selected( $eeblite_row['selected_id'], $eeblite_template_id ); ?>><?php echo esc_html( $eeblite_template_title ); ?></option>
					<?php endforeach; ?>
				</select>
				
			</div>

			<a href="<?php echo esc_url( $eeblite_row['edit_url'] ); ?>"
				class="eb-settings__button eb-template-card__button <?php echo $eeblite_row['selected_id'] ? 'eb-settings__button--filled' : ''; ?> eb-action-btn"
				data-base-url="<?php echo esc_url( $eeblite_row['create_url'] ); ?>"
				data-edit-label="<?php esc_attr_e( 'Edit Template', 'easy-email-builder-lite' ); ?>"
				data-create-label="<?php esc_attr_e( 'Create Template', 'easy-email-builder-lite' ); ?>"
				<?php echo empty( $eeblite_row['enabled'] ) ? 'aria-disabled="true" tabindex="-1"' : ''; ?>><?php echo esc_html( $eeblite_row['button_label'] ); ?></a>
		</div>
	</article>
<?php endforeach; ?>
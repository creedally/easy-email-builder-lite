<?php
/**
 * Email Templates → Settings screen: a card per WordPress email plus a card
 * per active integration.
 *
 * WordPress emails are listed here because the plugin owns their wording, so
 * this screen holds a template card for each transactional email, each with
 * its own enable toggle. WooCommerce and Contact Form 7 own their email
 * configuration screens, so each of their cards carries a master toggle and a
 * link to its own settings.
 *
 * The per-email cards are rendered by templates/partials/email-settings-row.php.
 * Presentation only; every control is bound by the same ids/classes the
 * controller in assets/js/class-eb-email-settings.js has always used.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One card per WordPress email the screen can map to a template.
 *
 * @var array $rows
 */
/**
 * Published templates, as post ID => title, for the select menus.
 *
 * @var array $all_templates
 */
/**
 * Whether the WooCommerce email mapping is on.
 *
 * @var bool $woocommerce_enabled
 */
/**
 * Whether WooCommerce is active on this site.
 *
 * @var bool $has_woocommerce
 */
/**
 * Where the "Manage in WooCommerce" link points.
 *
 * @var string $woocommerce_emails_url
 */
/**
 * Whether Contact Form 7 is active on this site.
 *
 * @var bool $has_cf7
 */
/**
 * Whether the Contact Form 7 email mapping is on.
 *
 * @var bool $cf7_enabled
 */
/**
 * Where the "Manage in Contact Form 7" link points.
 *
 * @var string $contact_forms_url
 */

$eeblite_row_markup = EEBLITE_PLUGIN_DIR . 'templates/partials/email-settings-row.php';

if ( ! function_exists( 'eeblite_render_icon' ) ) {
	require_once EEBLITE_PLUGIN_DIR . 'templates/partials/icons.php';
}
?>
<div class="wrap eb-settings">
	<header class="eb-settings__header">
		<h1 class="eb-settings__title"><?php esc_html_e( 'Email Templates', 'easy-email-builder-lite' ); ?></h1>
		<p class="eb-settings__subtitle"><?php esc_html_e( 'Manage the email templates available in your builder.', 'easy-email-builder-lite' ); ?></p>
	</header>

	<div class="eb-settings__grid">
		<?php
		require $eeblite_row_markup;
		?>

		<?php if ( $has_woocommerce ) : ?>
			<article class="eb-template-card">
				<div class="eb-template-card__head">
					<span class="eb-template-card__icon">
						<?php eeblite_render_icon( 'cart' ); ?>
					</span>

					<label class="eb-settings__toggle" for="eb-woocommerce-toggle">
						<input type="checkbox" class="eb-settings__toggle-input" id="eb-woocommerce-toggle"
							name="eeblite_woocommerce_enabled" value="1"
							<?php checked( $woocommerce_enabled ); ?>>
						<span class="eb-settings__toggle-track" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php esc_html_e( 'Enable WooCommerce email templates', 'easy-email-builder-lite' ); ?></span>
					</label>
				</div>

				<h3 class="eb-template-card__title"><?php esc_html_e( 'WooCommerce', 'easy-email-builder-lite' ); ?></h3>
				<p class="eb-template-card__desc">
					<?php esc_html_e( 'Each WooCommerce email picks its own template in WooCommerce itself. Open the Emails tab, then choose the email you want to change.', 'easy-email-builder-lite' ); ?>
				</p>

				<div class="eb-template-card__foot" id="eb-woocommerce-templates">
					<a class="eb-settings__button eb-settings__button--filled" href="<?php echo esc_url( $woocommerce_emails_url ); ?>"
						<?php echo empty( $woocommerce_enabled ) ? 'aria-disabled="true" tabindex="-1"' : ''; ?>>
						<?php esc_html_e( 'Manage in WooCommerce', 'easy-email-builder-lite' ); ?>
					</a>
				</div>
			</article>
		<?php endif; ?>

		<?php if ( $has_cf7 ) : ?>
			<article class="eb-template-card">
				<div class="eb-template-card__head">
					<span class="eb-template-card__icon">
						<?php eeblite_render_icon( 'mail' ); ?>
					</span>

					<label class="eb-settings__toggle" for="eb-cf7-toggle">
						<input type="checkbox" class="eb-settings__toggle-input" id="eb-cf7-toggle"
							name="cf7_enabled" value="1"
							<?php checked( $cf7_enabled ); ?>>
						<span class="eb-settings__toggle-track" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php esc_html_e( 'Enable Contact Form 7 email templates', 'easy-email-builder-lite' ); ?></span>
					</label>
				</div>

				<h3 class="eb-template-card__title"><?php esc_html_e( 'Contact Form 7', 'easy-email-builder-lite' ); ?></h3>
				<p class="eb-template-card__desc">
					<?php esc_html_e( 'Choose a template in each Contact Form 7 form editor. The selected template replaces that form’s outgoing email body.', 'easy-email-builder-lite' ); ?>
				</p>

				<div class="eb-template-card__foot" id="eb-cf7-settings">
					<a class="eb-settings__button eb-settings__button--filled" href="<?php echo esc_url( $contact_forms_url ); ?>"
						<?php echo empty( $cf7_enabled ) ? 'aria-disabled="true" tabindex="-1"' : ''; ?>>
						<?php esc_html_e( 'Manage in Contact Form 7', 'easy-email-builder-lite' ); ?>
					</a>
				</div>
			</article>
		<?php endif; ?>
	</div>

	<footer class="eb-settings__footer">
		<div class="eb-settings__footer-inner">
			<div class="eb-settings__notifications" aria-live="polite"></div>
			<div class="eb-settings__footer-actions">
				<button type="button" class="eb-settings__button eb-settings__button--filled" id="eb-save-settings">
					<?php esc_html_e( 'Save Changes', 'easy-email-builder-lite' ); ?>
				</button>
			</div>
		</div>
	</footer>
</div>

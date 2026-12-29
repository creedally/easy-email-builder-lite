<?php
/**
 * Renders the email branding settings page.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Branding settings passed in by the controller.
 *
 * @var array $branding
 */
$eeblite_theme_schemes = EEBLite_Theme::schemes();
$eeblite_theme         = EEBLite_Theme::get_theme();
$eeblite_theme_wp      = EEBLite_Theme::wp_palette();
$eeblite_theme_active  = ( 'wp' === $eeblite_theme['scheme'] || isset( $eeblite_theme_schemes[ $eeblite_theme['scheme'] ] ) ) ? $eeblite_theme['scheme'] : 'custom';
?>
<div class="wrap eb-settings-wrap">
	<h1><?php esc_html_e( 'Email Branding', 'easy-email-builder-lite' ); ?></h1>
	<p class="description">
		<?php esc_html_e( 'Set your brand once — new templates, and any brand-new Header, Brand logo, Button, or Footer block, start out using these. Existing blocks are never changed automatically; edit them individually if you want to match a later update here.', 'easy-email-builder-lite' ); ?>
	</p>

	<?php settings_errors(); ?>

	<form method="post" action="options.php" id="ebBrandingForm">
		<?php settings_fields( EEBLite_Branding::GROUP ); ?>
		<div class="eb-settings-section">
	<h2><?php esc_html_e( 'Theme options', 'easy-email-builder-lite' ); ?></h2>
	<p class="description" style="margin-top:0;">
		<?php esc_html_e( 'Color scheme for the plugin screens (builder, templates, settings). Does not change your email colors.', 'easy-email-builder-lite' ); ?>
	</p>

	<fieldset class="eb-scheme-grid">
		<legend class="screen-reader-text"><?php esc_html_e( 'Color scheme', 'easy-email-builder-lite' ); ?></legend>
	<label class="eb-scheme-card">
	<input type="radio" name="eeblite_theme[scheme]" value="wp" <?php checked( $eeblite_theme_active, 'wp' ); ?>>
	<span class="eb-scheme-card__body">
		<span class="eb-scheme-card__name">
			<?php
			echo esc_html( sprintf( /* translators: 1: HTML attribute name. 2: HTML tag name. */ __( 'WordPress (%s)', 'easy-email-builder-lite' ), $eeblite_theme_wp['label'] ) );
			?>
		</span>
		<span class="eb-scheme-swatches" aria-hidden="true">
			<?php foreach ( $eeblite_theme_wp['colors'] as $eeblite_hex ) : ?>
				<span style="background:<?php echo esc_attr( $eeblite_hex ); ?>;"></span>
			<?php endforeach; ?>
		</span>
	</span>
</label>
		<?php foreach ( $eeblite_theme_schemes as $eeblite_slug => $eeblite_scheme ) : ?>
			<label class="eb-scheme-card">
				<input type="radio" name="eeblite_theme[scheme]" value="<?php echo esc_attr( $eeblite_slug ); ?>" <?php checked( $eeblite_theme_active, $eeblite_slug ); ?>>
				<span class="eb-scheme-card__body">
					<span class="eb-scheme-card__name"><?php echo esc_html( $eeblite_scheme['label'] ); ?></span>
					<span class="eb-scheme-swatches" aria-hidden="true">
						<?php foreach ( $eeblite_scheme['palette'] as $eeblite_hex ) : ?>
							<span style="background:<?php echo esc_attr( $eeblite_hex ); ?>;"></span>
						<?php endforeach; ?>
					</span>
				</span>
			</label>
		<?php endforeach; ?>

		<label class="eb-scheme-card">
			<input type="radio" name="eeblite_theme[scheme]" value="custom" <?php checked( $eeblite_theme_active, 'custom' ); ?>>
			<span class="eb-scheme-card__body">
				<span class="eb-scheme-card__name"><?php esc_html_e( 'Custom', 'easy-email-builder-lite' ); ?></span>
				<span class="eb-scheme-swatches eb-scheme-custom-swatch" aria-hidden="true"></span>
			</span>
		</label>
	</fieldset>

	<div id="ebThemeCustomRow" <?php echo 'custom' === $eeblite_theme_active ? '' : 'style="display:none;"'; ?>>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="eeblite_theme_custom_color"><?php esc_html_e( 'Primary color', 'easy-email-builder-lite' ); ?></label></th>
				<td>
					<input
						type="text"
						id="eeblite_theme_custom_color"
						name="eeblite_theme[custom_color]"
						value="<?php echo esc_attr( $eeblite_theme['custom_color'] ); ?>"
						class="eb-color-field"
						data-default-color="#0E7C66"
					/>

					<input
						type="text"
						id="eeblite_theme_custom_text_color"
						name="eeblite_theme[custom_text_color]"
						value="<?php echo esc_attr( $eeblite_theme['custom_text_color'] ); ?>"
						class="eb-color-field"
						data-default-color="#FFFFFF"
					/>
				</td>
			</tr>
		</table>
	</div>
</div>
		<div class="eb-settings-section">
			<h2><?php esc_html_e( 'Brand identity', 'easy-email-builder-lite' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="eeblite_brand_name"><?php esc_html_e( 'Brand name', 'easy-email-builder-lite' ); ?></label></th>
					<td>
						<input type="text" id="eeblite_brand_name" name="eeblite_branding[brand_name]" value="<?php echo esc_attr( $branding['brand_name'] ); ?>" class="regular-text">
						<p class="description"><?php esc_html_e( 'Used as the default Header block text on a brand-new template.', 'easy-email-builder-lite' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Logo', 'easy-email-builder-lite' ); ?></th>
					<td>
						<div class="eb-media-control" id="ebLogoControl">
							<div class="eb-media-preview" id="ebLogoPreviewWrap" <?php echo $branding['brand_logo'] ? '' : 'style="display:none;"'; ?>>
								<img id="ebLogoPreview" src="<?php echo esc_url( $branding['brand_logo'] ); ?>" alt="">
							</div>
							<input type="hidden" id="eeblite_brand_logo" name="eeblite_branding[brand_logo]" value="<?php echo esc_attr( $branding['brand_logo'] ); ?>">
							<div class="eb-media-actions">
								<button type="button" class="button" id="ebChooseLogoBtn"><?php echo $branding['brand_logo'] ? esc_html__( 'Change logo', 'easy-email-builder-lite' ) : esc_html__( 'Upload logo', 'easy-email-builder-lite' ); ?></button>
								<button type="button" class="button button-link-delete" id="ebRemoveLogoBtn" <?php echo $branding['brand_logo'] ? '' : 'style="display:none;"'; ?>><?php esc_html_e( 'Remove', 'easy-email-builder-lite' ); ?></button>
							</div>
						</div>
						<p class="description"><?php esc_html_e( 'Uses the standard WordPress media uploader. Sets the default image for new Header (logo layouts) and Brand logo blocks. Leave empty to keep using the placeholder image.', 'easy-email-builder-lite' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<div class="eb-settings-section">
			<h2><?php esc_html_e( 'Header block defaults', 'easy-email-builder-lite' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="eeblite_header_bg"><?php esc_html_e( 'Header background', 'easy-email-builder-lite' ); ?></label></th>
					<td><input type="text" id="eeblite_header_bg" name="eeblite_branding[header_bg]" value="<?php echo esc_attr( $branding['header_bg'] ); ?>" class="eb-color-field" data-default-color="<?php echo esc_attr( $branding['header_bg'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="eeblite_header_color"><?php esc_html_e( 'Header text color', 'easy-email-builder-lite' ); ?></label></th>
					<td><input type="text" id="eeblite_header_color" name="eeblite_branding[header_color]" value="<?php echo esc_attr( $branding['header_color'] ); ?>" class="eb-color-field" data-default-color="<?php echo esc_attr( $branding['header_color'] ); ?>"></td>
				</tr>
			</table>
		</div>

		<div class="eb-settings-section">
			<h2><?php esc_html_e( 'Button block defaults', 'easy-email-builder-lite' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="eeblite_button_bg"><?php esc_html_e( 'Button background', 'easy-email-builder-lite' ); ?></label></th>
					<td><input type="text" id="eeblite_button_bg" name="eeblite_branding[button_bg]" value="<?php echo esc_attr( $branding['button_bg'] ); ?>" class="eb-color-field" data-default-color="<?php echo esc_attr( $branding['button_bg'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="eeblite_button_color"><?php esc_html_e( 'Button text color', 'easy-email-builder-lite' ); ?></label></th>
					<td><input type="text" id="eeblite_button_color" name="eeblite_branding[button_color]" value="<?php echo esc_attr( $branding['button_color'] ); ?>" class="eb-color-field" data-default-color="<?php echo esc_attr( $branding['button_color'] ); ?>"></td>
				</tr>
			</table>
		</div>

		<div class="eb-settings-section">
			<h2><?php esc_html_e( 'Footer block defaults', 'easy-email-builder-lite' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="eeblite_footer_text"><?php esc_html_e( 'Footer text', 'easy-email-builder-lite' ); ?></label></th>
					<td><textarea id="eeblite_footer_text" name="eeblite_branding[footer_text]" rows="3" class="large-text"><?php echo esc_textarea( $branding['footer_text'] ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><label for="eeblite_unsub_text"><?php esc_html_e( 'Unsubscribe label', 'easy-email-builder-lite' ); ?></label></th>
					<td><input type="text" id="eeblite_unsub_text" name="eeblite_branding[unsub_text]" value="<?php echo esc_attr( $branding['unsub_text'] ); ?>" class="regular-text"></td>
				</tr>
				<tr>
					<th scope="row"><label for="eeblite_unsub_url"><?php esc_html_e( 'Unsubscribe link', 'easy-email-builder-lite' ); ?></label></th>
					<td>
						<input type="text" id="eeblite_unsub_url" name="eeblite_branding[unsub_url]" value="<?php echo esc_attr( $branding['unsub_url'] ); ?>" class="regular-text" placeholder="{{unsubscribe.url}}">
						<p class="description"><?php esc_html_e( 'Usually a merge tag like {{unsubscribe.url}} resolved per-recipient at send time — but you can set a real fallback URL here (e.g. a general preferences page) instead.', 'easy-email-builder-lite' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="eeblite_footer_bg"><?php esc_html_e( 'Footer background', 'easy-email-builder-lite' ); ?></label></th>
					<td><input type="text" id="eeblite_footer_bg" name="eeblite_branding[footer_bg]" value="<?php echo esc_attr( $branding['footer_bg'] ); ?>" class="eb-color-field" data-default-color="<?php echo esc_attr( $branding['footer_bg'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="eeblite_footer_color"><?php esc_html_e( 'Footer text color', 'easy-email-builder-lite' ); ?></label></th>
					<td><input type="text" id="eeblite_footer_color" name="eeblite_branding[footer_color]" value="<?php echo esc_attr( $branding['footer_color'] ); ?>" class="eb-color-field" data-default-color="<?php echo esc_attr( $branding['footer_color'] ); ?>"></td>
				</tr>
			</table>
		</div>

		<div class="eb-settings-section">
			<h2><?php esc_html_e( 'Preview', 'easy-email-builder-lite' ); ?></h2>
			<div style="max-width:100%;border:1px solid #E2E5EA;border-radius:8px;overflow:hidden;">
				<div id="ebBrandingPreviewHeader" style="background:<?php echo esc_attr( $branding['header_bg'] ); ?>;color:<?php echo esc_attr( $branding['header_color'] ); ?>;padding:22px 24px;text-align:center;font-size:20px;font-weight:700;">
					<span id="ebBrandingPreviewName"><?php echo esc_html( $branding['brand_name'] ); ?></span>
				</div>
				<div style="padding:20px 24px;text-align:center;background:#fff;">
					<span id="ebBrandingPreviewButton" style="display:inline-block;background:<?php echo esc_attr( $branding['button_bg'] ); ?>;color:<?php echo esc_attr( $branding['button_color'] ); ?>;padding:10px 22px;border-radius:6px;font-weight:700;font-size:13px;">
						<?php esc_html_e( 'Shop Now', 'easy-email-builder-lite' ); ?>
					</span>
				</div>
				<div id="ebBrandingPreviewFooter" style="background:<?php echo esc_attr( $branding['footer_bg'] ); ?>;color:<?php echo esc_attr( $branding['footer_color'] ); ?>;padding:18px 24px;text-align:center;font-size:12px;">
					<span id="ebBrandingPreviewFooterText"><?php echo esc_html( $branding['footer_text'] ); ?></span><br>
					<span id="ebBrandingPreviewUnsub" style="text-decoration:underline;"><?php echo esc_html( $branding['unsub_text'] ); ?></span>
				</div>
			</div>
			<p class="description" style="margin-top:8px;"><?php esc_html_e( 'A rough preview — actual per-block styling (padding, font size, alignment) is still fully editable in the builder.', 'easy-email-builder-lite' ); ?></p>
		</div>

		<?php submit_button( __( 'Save branding', 'easy-email-builder-lite' ) ); ?>
	</form>
</div>

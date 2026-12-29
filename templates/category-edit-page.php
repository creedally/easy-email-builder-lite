<?php
/**
 * Renders the edit form for one template category.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Category being edited.
 *
 * @var WP_Term $editing
 */
/**
 * Categories that can be its parent.
 *
 * @var WP_Term[] $parents
 */
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Edit Category', 'easy-email-builder-lite' ); ?></h1>
	<?php EEBLite_Categories::print_notice(); ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="eeblite_save_category">
		<input type="hidden" name="id" value="<?php echo absint( $editing->term_id ); ?>">
		<?php wp_nonce_field( 'eeblite_save_category' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="eeblite-category-name"><?php esc_html_e( 'Name', 'easy-email-builder-lite' ); ?></label></th>
				<td><input type="text" class="regular-text" id="eeblite-category-name" name="name" maxlength="100" required value="<?php echo esc_attr( EEBLite_Categories::plain_name( $editing ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="eeblite-category-slug"><?php esc_html_e( 'Slug', 'easy-email-builder-lite' ); ?></label></th>
				<td><input type="text" class="regular-text" id="eeblite-category-slug" name="slug" maxlength="200" value="<?php echo esc_attr( urldecode( $editing->slug ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="eeblite-category-parent"><?php esc_html_e( 'Parent Category', 'easy-email-builder-lite' ); ?></label></th>
				<td><?php EEBLite_Categories::print_parent_select( $parents, $editing->parent ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="eeblite-category-description"><?php esc_html_e( 'Description', 'easy-email-builder-lite' ); ?></label></th>
				<td><textarea class="large-text" id="eeblite-category-description" name="description" rows="5"><?php echo esc_textarea( wp_specialchars_decode( $editing->description, ENT_QUOTES ) ); ?></textarea></td>
			</tr>
		</table>
		<p class="submit">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Update', 'easy-email-builder-lite' ); ?></button>
			<a class="button" href="<?php echo esc_url( EEBLite_Categories::url() ); ?>"><?php esc_html_e( 'Back to categories', 'easy-email-builder-lite' ); ?></a>
		</p>
	</form>
</div>

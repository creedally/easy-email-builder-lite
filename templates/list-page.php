<?php
/**
 * Renders the email templates list table and filters.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Query holding the templates to display.
 *
 * @var WP_Query $query
 */
/**
 * Available template categories.
 *
 * @var array $all_categories
 */
/**
 * Current search term.
 *
 * @var string $search
 */
/**
 * Current category filter.
 *
 * @var string $category
 */
?>
<?php
$eeblite_is_trash = EEBLite_Admin::is_trash_view();
if ( $eeblite_is_trash ) {
	$eeblite_bulk_actions   = array(
		'restore' => array(
			__( 'Restore', 'easy-email-builder-lite' ),
			/* translators: %d: number of templates. */
			__( 'Restore %d template?', 'easy-email-builder-lite' ),
			/* translators: %d: number of templates. */
			__( 'Restore %d templates?', 'easy-email-builder-lite' ),
		),
		'purge'   => array(
			__( 'Delete permanently', 'easy-email-builder-lite' ),
			/* translators: %d: number of templates. */
			__( 'Permanently delete %d template? This cannot be undone.', 'easy-email-builder-lite' ),
			/* translators: %d: number of templates. */
			__( 'Permanently delete %d templates? This cannot be undone.', 'easy-email-builder-lite' ),
		),
	);
	$eeblite_confirm_single = '';
	$eeblite_confirm_plural = '';
} else {
	$eeblite_bulk_actions = array( 'trash' => __( 'Move to Trash', 'easy-email-builder-lite' ) );
	/* translators: %d: number of templates. */
	$eeblite_confirm_single = __( 'Move %d template to the trash?', 'easy-email-builder-lite' );
	/* translators: %d: number of templates. */
	$eeblite_confirm_plural = __( 'Move %d templates to the trash?', 'easy-email-builder-lite' );
}
?>
<div class="wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Email Templates', 'easy-email-builder-lite' ); ?></h1>
	<a href="<?php echo esc_url( EEBLite_Admin::page_url( 'eb-builder' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add New', 'easy-email-builder-lite' ); ?></a>
	<a href="<?php echo esc_url( EEBLite_Admin::page_url( 'eb-builder', array( 'import' => 1 ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Import HTML', 'easy-email-builder-lite' ); ?></a>
	<hr class="wp-header-end">
	<?php EEBLite_Admin::print_list_notice(); ?>
	<?php EEBLite_Admin::print_status_views( 'eb-templates', EEBLITE_POST_TYPE ); ?>

	<form method="get" style="margin:16px 0;display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
		<input type="hidden" name="page" value="<?php echo esc_attr( EEBLite_Admin::page_slug( 'eb-templates' ) ); ?>">
		<?php if ( $eeblite_is_trash ) : ?>
			<input type="hidden" name="eb_status" value="trash">
		<?php endif; ?>
		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search templates…', 'easy-email-builder-lite' ); ?>" style="min-width:240px;">
		<select name="cat">
			<option value=""><?php esc_html_e( 'All categories', 'easy-email-builder-lite' ); ?></option>
			<?php foreach ( $all_categories as $eeblite_term ) : ?>
				<?php $eeblite_term_name = EEBLite_Categories::plain_name( $eeblite_term ); ?>
				<option value="<?php echo esc_attr( $eeblite_term_name ); ?>" <?php selected( $category, $eeblite_term_name ); ?>><?php echo esc_html( $eeblite_term_name ); ?></option>
			<?php endforeach; ?>
		</select>
		<button class="button"><?php esc_html_e( 'Filter', 'easy-email-builder-lite' ); ?></button>
		<?php if ( $search || $category ) : ?>
			<a class="button-link" href="<?php echo esc_url( EEBLite_Admin::page_url( 'eb-templates', $eeblite_is_trash ? array( 'eb_status' => 'trash' ) : array() ) ); ?>"><?php esc_html_e( 'Clear', 'easy-email-builder-lite' ); ?></a>
		<?php endif; ?>
	</form>

	<form id="eb-templates-form" class="eb-bulk-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm-delete="<?php echo esc_attr( $eeblite_confirm_single ); ?>" data-confirm-delete-plural="<?php echo esc_attr( $eeblite_confirm_plural ); ?>">
		<input type="hidden" name="action" value="eeblite_bulk_templates">
		<?php wp_nonce_field( 'eeblite_bulk_templates' ); ?>
		<?php EEBLite_Admin::print_bulk_actions( $eeblite_bulk_actions, 'top' ); ?>

		<table class="wp-list-table widefat fixed striped eb-list-table">
			<thead>
				<tr>
					<td class="manage-column column-cb check-column"><label class="screen-reader-text" for="eb-template-select-all"><?php esc_html_e( 'Select All', 'easy-email-builder-lite' ); ?></label><input id="eb-template-select-all" type="checkbox"></td>
					<th class="column-primary"><?php esc_html_e( 'Name', 'easy-email-builder-lite' ); ?></th>
					<th style="width:160px;"><?php esc_html_e( 'Category', 'easy-email-builder-lite' ); ?></th>
					<th style="width:200px;"><?php esc_html_e( 'Last modified', 'easy-email-builder-lite' ); ?></th>
					<th style="width:120px;"><?php esc_html_e( 'Actions', 'easy-email-builder-lite' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $query->have_posts() ) : ?>
					<tr class="no-items"><td colspan="5">
					<?php
					if ( $search || $category ) {
						esc_html_e( 'No templates match your search. Try another word or category, or clear the filter.', 'easy-email-builder-lite' );
					} elseif ( $eeblite_is_trash ) {
						esc_html_e( 'Trash is empty.', 'easy-email-builder-lite' );
					} else {
						esc_html_e( 'No templates yet — click "Add New" to build one.', 'easy-email-builder-lite' );
					}
					?>
					</td></tr>
				<?php else : ?>
					<?php
					foreach ( $query->posts as $eeblite_post ) :
						$eeblite_cats     = EEBLite_Categories::template_names( $eeblite_post->ID );
						$eeblite_cat_name = empty( $eeblite_cats ) ? '—' : implode( ', ', $eeblite_cats );
						$eeblite_tpl_data = json_decode( $eeblite_post->post_content, true );
						$eeblite_is_html  = is_array( $eeblite_tpl_data ) && isset( $eeblite_tpl_data['mode'] ) && 'html' === $eeblite_tpl_data['mode'];
						$eeblite_edit_url = EEBLite_Admin::page_url( 'eb-builder', array( 'template_id' => $eeblite_post->ID ) );
						$eeblite_dup_url  = wp_nonce_url( admin_url( 'admin-post.php?action=eeblite_duplicate_template&id=' . $eeblite_post->ID ), 'eeblite_duplicate_template' );
						$eeblite_del_url  = wp_nonce_url( admin_url( 'admin-post.php?action=eeblite_delete_template&id=' . $eeblite_post->ID ), 'eeblite_delete_template' );
						?>
						<tr>
							<th scope="row" class="check-column"><label class="screen-reader-text" for="eb-template-select-<?php echo absint( $eeblite_post->ID ); ?>"><?php esc_html_e( 'Select', 'easy-email-builder-lite' ); ?> <?php echo esc_html( $eeblite_post->post_title ); ?></label><input type="checkbox" name="eeblite_ids[]" id="eb-template-select-<?php echo absint( $eeblite_post->ID ); ?>" value="<?php echo absint( $eeblite_post->ID ); ?>"></th>
							<td class="column-primary"><strong>
							<?php if ( ! $eeblite_is_trash ) : ?>
								<a href="<?php echo esc_url( $eeblite_edit_url ); ?>">
							<?php endif; ?>
							<?php echo esc_html( $eeblite_post->post_title ? $eeblite_post->post_title : __( '(untitled)', 'easy-email-builder-lite' ) ); ?>
							<?php if ( ! $eeblite_is_trash ) : ?>
								</a>
							<?php endif; ?>
							</strong>
							<?php
							if ( $eeblite_is_html ) :
								?>
								<span class="eb-badge-html"><?php esc_html_e( 'HTML', 'easy-email-builder-lite' ); ?></span><?php endif; ?>
							<button type="button" class="toggle-row"><span class="screen-reader-text"><?php esc_html_e( 'Show more details', 'easy-email-builder-lite' ); ?></span></button></td>
							<td data-colname="<?php esc_attr_e( 'Category', 'easy-email-builder-lite' ); ?>"><?php echo esc_html( $eeblite_cat_name ); ?></td>
							<td data-colname="<?php esc_attr_e( 'Last modified', 'easy-email-builder-lite' ); ?>"><?php echo esc_html( get_the_modified_date( 'M j, Y g:i a', $eeblite_post ) ); ?></td>
							<td data-colname="<?php esc_attr_e( 'Actions', 'easy-email-builder-lite' ); ?>">
								<div class="eb-row-actions">
								<?php if ( $eeblite_is_trash ) : ?>
									<?php
									$eeblite_restore_url = wp_nonce_url( admin_url( 'admin-post.php?action=eeblite_restore_template&eb_status=trash&id=' . $eeblite_post->ID ), 'eeblite_restore_template' );
									$eeblite_purge_url   = wp_nonce_url( admin_url( 'admin-post.php?action=eeblite_purge_template&eb_status=trash&id=' . $eeblite_post->ID ), 'eeblite_purge_template' );
									?>
									<a class="button button-small eb-icon-btn" href="<?php echo esc_url( $eeblite_restore_url ); ?>" title="<?php esc_attr_e( 'Restore', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Restore', 'easy-email-builder-lite' ); ?>"><span class="dashicons dashicons-undo"></span></a>
									<a class="button button-small eb-icon-btn eb-icon-btn-danger" href="<?php echo esc_url( $eeblite_purge_url ); ?>" data-confirm="<?php echo esc_attr__( 'Permanently delete this template? This cannot be undone.', 'easy-email-builder-lite' ); ?>" title="<?php esc_attr_e( 'Delete permanently', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Delete permanently', 'easy-email-builder-lite' ); ?>"><span class="dashicons dashicons-trash"></span></a>
								<?php else : ?>
									<a class="button button-small eb-icon-btn" href="<?php echo esc_url( $eeblite_edit_url ); ?>" title="<?php esc_attr_e( 'Edit', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Edit', 'easy-email-builder-lite' ); ?>"><span class="dashicons dashicons-edit"></span></a>
									<a class="button button-small eb-icon-btn" href="<?php echo esc_url( $eeblite_dup_url ); ?>" title="<?php esc_attr_e( 'Duplicate', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Duplicate', 'easy-email-builder-lite' ); ?>"><span class="dashicons dashicons-admin-page"></span></a>
									<a class="button button-small eb-icon-btn eb-icon-btn-danger" href="<?php echo esc_url( $eeblite_del_url ); ?>" data-confirm="<?php echo esc_attr__( 'Move this template to trash?', 'easy-email-builder-lite' ); ?>" title="<?php esc_attr_e( 'Delete', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Delete', 'easy-email-builder-lite' ); ?>"><span class="dashicons dashicons-trash"></span></a>
								<?php endif; ?>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php EEBLite_Admin::print_bulk_actions( $eeblite_bulk_actions, 'bottom' ); ?>
	</form>
</div>

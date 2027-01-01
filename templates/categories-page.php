<?php
/**
 * Renders the template categories screen: add form, list and trash.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Categories in use.
 *
 * @var WP_Term[] $active
 */
/**
 * Rows to show, as array( category, depth ).
 *
 * @var array[] $rows
 */
/**
 * Whether the trash is shown.
 *
 * @var bool $is_trash
 */
/**
 * Number of trashed categories.
 *
 * @var int $trash_count
 */
/**
 * Search text.
 *
 * @var string $search
 */
/**
 * Sorted column, or an empty string.
 *
 * @var string $orderby
 */
/**
 * Sort direction, "asc" or "desc".
 *
 * @var string $order
 */
/**
 * Current page, number of pages and number of rows.
 *
 * @var int $paged
 * @var int $pages
 * @var int $total
 */
$eeblite_view_args = array_filter(
	array(
		'eb_status' => $is_trash ? 'trash' : '',
		's'              => rawurlencode( $search ),
	)
);
$eeblite_columns   = array(
	'name'        => __( 'Name', 'easy-email-builder-lite' ),
	'description' => __( 'Description', 'easy-email-builder-lite' ),
	'slug'        => __( 'Slug', 'easy-email-builder-lite' ),
	'count'       => __( 'Count', 'easy-email-builder-lite' ),
);
if ( $is_trash ) {
	$eeblite_bulk = array(
		'restore' => array(
			__( 'Restore', 'easy-email-builder-lite' ),
			/* translators: %d: number of categories. */
			__( 'Restore %d category?', 'easy-email-builder-lite' ),
			/* translators: %d: number of categories. */
			__( 'Restore %d categories?', 'easy-email-builder-lite' ),
		),
		'purge'   => array(
			__( 'Delete permanently', 'easy-email-builder-lite' ),
			/* translators: %d: number of categories. */
			__( 'Permanently delete %d category? Its templates are kept. This cannot be undone.', 'easy-email-builder-lite' ),
			/* translators: %d: number of categories. */
			__( 'Permanently delete %d categories? Their templates are kept. This cannot be undone.', 'easy-email-builder-lite' ),
		),
	);
} else {
	$eeblite_bulk = array(
		'trash' => array(
			__( 'Move to Trash', 'easy-email-builder-lite' ),
			/* translators: %d: number of categories. */
			__( 'Move %d category to the trash?', 'easy-email-builder-lite' ),
			/* translators: %d: number of categories. */
			__( 'Move %d categories to the trash?', 'easy-email-builder-lite' ),
		),
	);
}
?>
<div class="wrap nosubsub">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Template Categories', 'easy-email-builder-lite' ); ?></h1>
	<hr class="wp-header-end">
	<?php EEBLite_Categories::print_notice(); ?>

	<form class="search-form wp-clearfix" method="get">
		<input type="hidden" name="page" value="<?php echo esc_attr( EEBLite_Categories::PAGE_SLUG ); ?>">
		<?php if ( $is_trash ) : ?>
			<input type="hidden" name="eb_status" value="trash">
		<?php endif; ?>
		<p class="search-box">
			<label class="screen-reader-text" for="eeblite-category-search"><?php esc_html_e( 'Search categories', 'easy-email-builder-lite' ); ?></label>
			<input type="search" id="eeblite-category-search" name="s" value="<?php echo esc_attr( $search ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Search categories', 'easy-email-builder-lite' ); ?></button>
		</p>
	</form>

	<div id="col-container" class="wp-clearfix">
		<div id="col-left"><div class="col-wrap"><div class="form-wrap">
			<h2><?php esc_html_e( 'Add New Category', 'easy-email-builder-lite' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="eeblite_save_category">
				<?php wp_nonce_field( 'eeblite_save_category' ); ?>
				<div class="form-field form-required">
					<label for="eeblite-category-name"><?php esc_html_e( 'Name', 'easy-email-builder-lite' ); ?></label>
					<input type="text" id="eeblite-category-name" name="name" maxlength="100" required>
				</div>
				<div class="form-field">
					<label for="eeblite-category-slug"><?php esc_html_e( 'Slug', 'easy-email-builder-lite' ); ?></label>
					<input type="text" id="eeblite-category-slug" name="slug" maxlength="200">
					<p><?php esc_html_e( 'Leave empty to create it from the name.', 'easy-email-builder-lite' ); ?></p>
				</div>
				<div class="form-field">
					<label for="eeblite-category-parent"><?php esc_html_e( 'Parent Category', 'easy-email-builder-lite' ); ?></label>
					<?php EEBLite_Categories::print_parent_select( $active ); ?>
				</div>
				<div class="form-field">
					<label for="eeblite-category-description"><?php esc_html_e( 'Description', 'easy-email-builder-lite' ); ?></label>
					<textarea id="eeblite-category-description" name="description" rows="5"></textarea>
				</div>
				<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Add New Category', 'easy-email-builder-lite' ); ?></button></p>
			</form>
		</div></div></div>

		<div id="col-right"><div class="col-wrap">
			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( EEBLite_Categories::url() ); ?>"<?php echo $is_trash ? '' : ' class="current" aria-current="page"'; ?>><?php esc_html_e( 'All', 'easy-email-builder-lite' ); ?> <span class="count">(<?php echo esc_html( number_format_i18n( count( $active ) ) ); ?>)</span></a> |</li>
				<li><a href="<?php echo esc_url( EEBLite_Categories::url( array( 'eb_status' => 'trash' ) ) ); ?>"<?php echo $is_trash ? ' class="current" aria-current="page"' : ''; ?>><?php esc_html_e( 'Trash', 'easy-email-builder-lite' ); ?> <span class="count">(<?php echo esc_html( number_format_i18n( $trash_count ) ); ?>)</span></a></li>
			</ul>
			<br class="clear">
			<form class="eb-bulk-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="eeblite_bulk_categories">
				<?php wp_nonce_field( 'eeblite_bulk_categories' ); ?>
				<?php EEBLite_Admin::print_bulk_actions( $eeblite_bulk, 'top' ); ?>
				<table class="wp-list-table widefat fixed striped tags eb-list-table">
					<thead><tr>
						<td class="manage-column column-cb check-column"><label class="screen-reader-text" for="eeblite-category-all"><?php esc_html_e( 'Select All', 'easy-email-builder-lite' ); ?></label><input id="eeblite-category-all" type="checkbox"></td>
						<?php
						foreach ( $eeblite_columns as $eeblite_key => $eeblite_label ) :
							$eeblite_sorted = $orderby === $eeblite_key;
							$eeblite_next   = $eeblite_sorted && 'asc' === $order ? 'desc' : 'asc';
							$eeblite_sort   = EEBLite_Categories::url(
								array_merge(
									$eeblite_view_args,
									array(
										'orderby' => $eeblite_key,
										'order'   => $eeblite_next,
									)
								)
							);
							?>
							<th scope="col" class="manage-column column-<?php echo esc_attr( 'count' === $eeblite_key ? 'posts' : $eeblite_key ); ?><?php echo 'name' === $eeblite_key ? ' column-primary' : ''; ?> <?php echo esc_attr( $eeblite_sorted ? 'sorted ' . $order : 'sortable desc' ); ?>"><a href="<?php echo esc_url( $eeblite_sort ); ?>"><span><?php echo esc_html( $eeblite_label ); ?></span><span class="sorting-indicators"><span class="sorting-indicator asc" aria-hidden="true"></span><span class="sorting-indicator desc" aria-hidden="true"></span></span></a></th>
						<?php endforeach; ?>
					</tr></thead>
					<tbody>
					<?php if ( ! $rows ) : ?>
						<tr class="no-items"><td colspan="5">
						<?php
						if ( '' !== $search ) {
							esc_html_e( 'No categories match your search.', 'easy-email-builder-lite' );
						} elseif ( $is_trash ) {
							esc_html_e( 'Trash is empty.', 'easy-email-builder-lite' );
						} else {
							esc_html_e( 'No categories yet. Add one with the form.', 'easy-email-builder-lite' );
						}
						?>
						</td></tr>
					<?php endif; ?>
					<?php
					foreach ( $rows as $eeblite_row ) :
						list( $eeblite_term, $eeblite_depth ) = $eeblite_row;
						$eeblite_id                           = $eeblite_term->term_id;
						$eeblite_name                         = EEBLite_Categories::plain_name( $eeblite_term );
						$eeblite_edit                         = EEBLite_Categories::url( array( 'edit' => $eeblite_id ) );
						$eeblite_view_url                     = add_query_arg(
							array(
								'page' => EEBLite_Admin::page_slug( 'eb-templates' ),
								'cat'  => rawurlencode( $eeblite_name ),
							),
							admin_url( 'admin.php' )
						);
						?>
						<tr>
							<th scope="row" class="check-column"><label class="screen-reader-text" for="eeblite-category-<?php echo absint( $eeblite_id ); ?>"><?php esc_html_e( 'Select', 'easy-email-builder-lite' ); ?> <?php echo esc_html( $eeblite_name ); ?></label><input type="checkbox" name="eeblite_ids[]" id="eeblite-category-<?php echo absint( $eeblite_id ); ?>" value="<?php echo absint( $eeblite_id ); ?>"></th>
							<td class="name column-name column-primary" data-colname="<?php esc_attr_e( 'Name', 'easy-email-builder-lite' ); ?>">
								<strong>
								<?php echo esc_html( str_repeat( '— ', $eeblite_depth ) ); ?>
								<?php if ( $is_trash ) : ?>
									<?php echo esc_html( $eeblite_name ); ?>
								<?php else : ?>
									<a class="row-title" href="<?php echo esc_url( $eeblite_edit ); ?>"><?php echo esc_html( $eeblite_name ); ?></a>
								<?php endif; ?>
								</strong>
								<div class="row-actions">
								<?php if ( $is_trash ) : ?>
									<span class="untrash"><a href="<?php echo esc_url( EEBLite_Categories::action_url( 'restore', $eeblite_id ) ); ?>"><?php esc_html_e( 'Restore', 'easy-email-builder-lite' ); ?></a> | </span>
									<span class="delete"><a class="submitdelete" href="<?php echo esc_url( EEBLite_Categories::action_url( 'purge', $eeblite_id ) ); ?>" data-confirm="<?php esc_attr_e( 'Permanently delete this category? Its templates are kept. This cannot be undone.', 'easy-email-builder-lite' ); ?>"><?php esc_html_e( 'Delete Permanently', 'easy-email-builder-lite' ); ?></a></span>
								<?php else : ?>
									<span class="edit"><a href="<?php echo esc_url( $eeblite_edit ); ?>"><?php esc_html_e( 'Edit', 'easy-email-builder-lite' ); ?></a> | </span>
									<span class="trash"><a class="submitdelete" href="<?php echo esc_url( EEBLite_Categories::action_url( 'trash', $eeblite_id ) ); ?>"><?php esc_html_e( 'Trash', 'easy-email-builder-lite' ); ?></a> | </span>
									<span class="view"><a href="<?php echo esc_url( $eeblite_view_url ); ?>"><?php esc_html_e( 'View templates', 'easy-email-builder-lite' ); ?></a></span>
								<?php endif; ?>
								</div>
								<button type="button" class="toggle-row"><span class="screen-reader-text"><?php esc_html_e( 'Show more details', 'easy-email-builder-lite' ); ?></span></button>
							</td>
							<td class="description column-description" data-colname="<?php esc_attr_e( 'Description', 'easy-email-builder-lite' ); ?>"><?php echo esc_html( '' !== $eeblite_term->description ? wp_specialchars_decode( $eeblite_term->description, ENT_QUOTES ) : '—' ); ?></td>
							<td class="slug column-slug" data-colname="<?php esc_attr_e( 'Slug', 'easy-email-builder-lite' ); ?>"><?php echo esc_html( urldecode( $eeblite_term->slug ) ); ?></td>
							<td class="posts column-posts" data-colname="<?php esc_attr_e( 'Count', 'easy-email-builder-lite' ); ?>">
							<?php if ( $is_trash ) : ?>
								<?php echo esc_html( number_format_i18n( $eeblite_term->count ) ); ?>
							<?php else : ?>
								<a href="<?php echo esc_url( $eeblite_view_url ); ?>"><?php echo esc_html( number_format_i18n( $eeblite_term->count ) ); ?></a>
							<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php EEBLite_Admin::print_bulk_actions( $eeblite_bulk, 'bottom' ); ?>
			</form>
			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%' ),
							'format'  => '',
							'current' => $paged,
							'total'   => $pages,
						)
					)
				);
				?>
				</div></div>
			<?php endif; ?>
			<div class="form-wrap edit-term-notes"><p><?php esc_html_e( 'Moving a category to the trash does not delete its templates. If you restore the category, its templates go back into it.', 'easy-email-builder-lite' ); ?></p></div>
		</div></div>
	</div>
</div>

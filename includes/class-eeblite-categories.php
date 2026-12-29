<?php
/**
 * Template categories: the Categories screen and the helpers other classes use.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds, edits, trashes, restores and deletes template categories.
 *
 * WordPress has no trash for taxonomy terms, so a trashed category is a normal
 * term with a marker in its term meta. Its templates stay linked to it, which
 * is what makes restoring possible.
 */
class EEBLite_Categories {

	const PAGE_SLUG  = 'eeblite-categories';
	const TRASH_META = 'eeblite_trashed';
	const PER_PAGE   = 50;

	/**
	 * Registers the screen and its form handlers.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_post_eeblite_save_category', array( $this, 'handle_save' ) );
		add_action( 'admin_post_eeblite_category_action', array( $this, 'handle_action' ) );
		add_action( 'admin_post_eeblite_bulk_categories', array( $this, 'handle_bulk' ) );
	}

	/**
	 * Whether the current user can manage categories.
	 *
	 * @return bool
	 */
	private static function can_manage() {
		return current_user_can( 'manage_options' ) || current_user_can( EEBLITE_CAPABILITY );
	}

	/**
	 * Whether a category is in the trash.
	 *
	 * @param int $term_id Category ID.
	 * @return bool
	 */
	public static function is_trashed( $term_id ) {
		return (bool) get_term_meta( $term_id, self::TRASH_META, true );
	}

	/**
	 * Takes a category out of the trash.
	 *
	 * @param int $term_id Category ID.
	 * @return void
	 */
	private static function untrash( $term_id ) {
		delete_term_meta( $term_id, self::TRASH_META );
	}

	/**
	 * Category name as plain text. WordPress stores "&" as an HTML entity.
	 *
	 * @param WP_Term $term Category.
	 * @return string
	 */
	public static function plain_name( $term ) {
		return wp_specialchars_decode( $term->name, ENT_QUOTES );
	}

	/**
	 * Lists categories, sorted by name.
	 *
	 * @param bool   $trashed Whether to list the trash instead of the categories in use.
	 * @param string $search  Optional search text.
	 * @return WP_Term[]
	 */
	public static function get_all( $trashed = false, $search = '' ) {
		$terms = get_terms(
			array(
				'taxonomy'   => EEBLITE_TAXONOMY,
				'hide_empty' => false,
				'search'     => $search,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		return array_values(
			array_filter(
				$terms,
				function ( $term ) use ( $trashed ) {
					return self::is_trashed( $term->term_id ) === $trashed;
				}
			)
		);
	}

	/**
	 * Finds a category by its exact name, including the trash.
	 *
	 * @param string $name Category name.
	 * @return WP_Term|null
	 */
	private static function find( $name ) {
		$term = get_term_by( 'name', $name, EEBLITE_TAXONOMY );
		return $term instanceof WP_Term ? $term : null;
	}

	/**
	 * Names of a template's categories that are not in the trash.
	 *
	 * @param int $post_id Template ID.
	 * @return string[]
	 */
	public static function template_names( $post_id ) {
		$terms = wp_get_post_terms( $post_id, EEBLITE_TAXONOMY );
		$names = array();
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			if ( ! self::is_trashed( $term->term_id ) ) {
				$names[] = self::plain_name( $term );
			}
		}
		return $names;
	}

	/**
	 * Sets a template's category from the name typed in the builder.
	 *
	 * A new name creates the category. A name that is in the trash restores it.
	 * With no name, links to trashed categories are kept so they can be restored.
	 *
	 * @param int    $post_id Template ID.
	 * @param string $name    Category name, or an empty string for none.
	 * @return void
	 */
	public static function set_template_category( $post_id, $name ) {
		if ( '' !== $name ) {
			$term_id = self::get_or_create( $name );
			if ( ! is_wp_error( $term_id ) ) {
				wp_set_object_terms( $post_id, array( $term_id ), EEBLITE_TAXONOMY );
			}
			return;
		}
		$ids = wp_get_post_terms( $post_id, EEBLITE_TAXONOMY, array( 'fields' => 'ids' ) );
		if ( ! is_wp_error( $ids ) ) {
			wp_set_object_terms( $post_id, array_values( array_filter( array_map( 'intval', $ids ), array( __CLASS__, 'is_trashed' ) ) ), EEBLITE_TAXONOMY );
		}
	}

	/**
	 * Returns the ID of a category, creating or restoring it when needed.
	 *
	 * @param string $name Category name.
	 * @return int|WP_Error
	 */
	public static function get_or_create( $name ) {
		$term = self::find( $name );
		if ( $term ) {
			self::untrash( $term->term_id );
			return $term->term_id;
		}
		$result = wp_insert_term( wp_slash( $name ), EEBLITE_TAXONOMY );
		return is_wp_error( $result ) ? $result : (int) $result['term_id'];
	}

	/**
	 * Adds the Categories page to the Email Templates menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			'eeblite-templates',
			__( 'Template Categories', 'easy-email-builder-lite' ),
			__( 'Categories', 'easy-email-builder-lite' ),
			current_user_can( 'manage_options' ) ? 'manage_options' : EEBLITE_CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Address of the Categories screen.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE_SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Signed link that trashes, restores or permanently deletes one category.
	 *
	 * @param string $task    "trash", "restore" or "purge".
	 * @param int    $term_id Category ID.
	 * @return string
	 */
	public static function action_url( $task, $term_id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=eeblite_category_action&task=' . $task . '&id=' . $term_id ), 'eeblite_category_' . $term_id );
	}

	/**
	 * Orders categories so that children follow their parent.
	 *
	 * @param WP_Term[] $terms Categories.
	 * @return array[] Rows of array( category, depth ).
	 */
	public static function as_tree( $terms ) {
		$ids      = wp_list_pluck( $terms, 'term_id' );
		$children = array();
		foreach ( $terms as $term ) {
			$parent                = in_array( $term->parent, $ids, true ) ? $term->parent : 0;
			$children[ $parent ][] = $term;
		}
		$rows = array();
		$walk = function ( $parent_id, $depth ) use ( &$walk, &$rows, $children ) {
			foreach ( isset( $children[ $parent_id ] ) ? $children[ $parent_id ] : array() as $term ) {
				$rows[] = array( $term, $depth );
				$walk( $term->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return $rows;
	}

	/**
	 * Categories for the builder's dropdown, children after their parent.
	 *
	 * @return array[] Items of array( name, depth ).
	 */
	public static function for_builder() {
		return array_map(
			function ( $row ) {
				return array(
					'name'  => self::plain_name( $row[0] ),
					'depth' => $row[1],
				);
			},
			self::as_tree( self::get_all() )
		);
	}

	/**
	 * Renders the category list, or the edit form for one category.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'easy-email-builder-lite' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view, search and sort arguments.
		$edit_id = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0;
		$search  = isset( $_GET['s'] ) ? substr( sanitize_text_field( wp_unslash( $_GET['s'] ) ), 0, 100 ) : '';
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		$order   = isset( $_GET['order'] ) && 'desc' === sanitize_key( wp_unslash( $_GET['order'] ) ) ? 'desc' : 'asc';
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable

		$active  = self::get_all();
		$editing = $edit_id ? get_term( $edit_id, EEBLITE_TAXONOMY ) : null;
		if ( $editing instanceof WP_Term && ! self::is_trashed( $edit_id ) ) {
			$blocked = array_merge( array( $edit_id ), get_term_children( $edit_id, EEBLITE_TAXONOMY ) );
			$parents = array_filter(
				$active,
				function ( $term ) use ( $blocked ) {
					return ! in_array( $term->term_id, $blocked, true );
				}
			);
			include EEBLITE_PLUGIN_DIR . 'templates/category-edit-page.php';
			return;
		}

		$is_trash    = EEBLite_Admin::is_trash_view();
		$trash_count = count( self::get_all( true ) );
		$terms       = $is_trash || '' !== $search ? self::get_all( $is_trash, $search ) : $active;
		if ( in_array( $orderby, array( 'name', 'slug', 'description', 'count' ), true ) ) {
			$terms = wp_list_sort( $terms, $orderby, $order );
			$rows  = array_map(
				function ( $term ) {
					return array( $term, 0 );
				},
				$terms
			);
		} else {
			$orderby = '';
			$rows    = self::as_tree( $terms );
		}
		$total = count( $rows );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged = min( $paged, $pages );
		$rows  = array_slice( $rows, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE );

		include EEBLITE_PLUGIN_DIR . 'templates/categories-page.php';
	}

	/**
	 * Prints the parent dropdown used by the add and edit forms.
	 *
	 * @param WP_Term[] $terms    Categories to offer.
	 * @param int       $selected Selected category ID.
	 * @return void
	 */
	public static function print_parent_select( $terms, $selected = 0 ) {
		echo '<select name="parent" id="eeblite-category-parent"><option value="0">' . esc_html__( 'None', 'easy-email-builder-lite' ) . '</option>';
		foreach ( self::as_tree( $terms ) as $row ) {
			echo '<option value="' . absint( $row[0]->term_id ) . '"' . selected( $selected, $row[0]->term_id, false ) . '>' . esc_html( str_repeat( '— ', $row[1] ) . self::plain_name( $row[0] ) ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Stops the request when the user may not manage categories.
	 *
	 * @return void
	 */
	private static function require_access() {
		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'easy-email-builder-lite' ) );
		}
	}

	/**
	 * Saves the add or edit form.
	 *
	 * @return void
	 */
	public function handle_save() {
		check_admin_referer( 'eeblite_save_category' );
		self::require_access();

		$id   = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$name = isset( $_POST['name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['name'] ) ) ) : '';
		$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 100 ) : substr( $name, 0, 100 );
		$args = array(
			'slug'        => isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '',
			'parent'      => isset( $_POST['parent'] ) ? absint( wp_unslash( $_POST['parent'] ) ) : 0,
			'description' => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
		);
		$back = $id ? array( 'edit' => $id ) : array();

		if ( $id && ( ! get_term( $id, EEBLITE_TAXONOMY ) instanceof WP_Term || self::is_trashed( $id ) ) ) {
			self::redirect( 'category_failed' );
		}
		if ( '' === $name ) {
			self::redirect( 'category_no_name', $back );
		}
		$same = self::find( $name );
		if ( $same && $same->term_id !== $id ) {
			self::redirect( self::is_trashed( $same->term_id ) ? 'category_in_trash' : 'category_exists', $back );
		}
		if ( $args['parent'] ) {
			$parent = get_term( $args['parent'], EEBLITE_TAXONOMY );
			if ( ! $parent instanceof WP_Term || self::is_trashed( $parent->term_id ) || $parent->term_id === $id || ( $id && term_is_ancestor_of( $id, $parent->term_id, EEBLITE_TAXONOMY ) ) ) {
				$args['parent'] = 0;
			}
		}

		if ( $id ) {
			if ( '' === $args['slug'] ) {
				$args['slug'] = sanitize_title( $name );
			}
			$args['name'] = $name;
			$result       = wp_update_term( $id, EEBLITE_TAXONOMY, wp_slash( $args ) );
		} else {
			$result = wp_insert_term( wp_slash( $name ), EEBLITE_TAXONOMY, wp_slash( $args ) );
		}
		if ( is_wp_error( $result ) ) {
			self::redirect( 'duplicate_term_slug' === $result->get_error_code() || 'term_exists' === $result->get_error_code() ? 'category_slug' : 'category_failed', $back );
		}
		self::redirect( $id ? 'category_updated' : 'category_added' );
	}

	/**
	 * Trashes, restores or permanently deletes one category.
	 *
	 * Restoring and deleting only work on trashed categories. Deleting a
	 * category never deletes its templates.
	 *
	 * @param string $task    "trash", "restore" or "purge".
	 * @param int    $term_id Category ID.
	 * @return bool
	 */
	private static function apply( $task, $term_id ) {
		if ( ! $term_id || ! get_term( $term_id, EEBLITE_TAXONOMY ) instanceof WP_Term ) {
			return false;
		}
		$trashed = self::is_trashed( $term_id );
		if ( 'trash' === $task && ! $trashed ) {
			return (bool) update_term_meta( $term_id, self::TRASH_META, time() );
		}
		if ( 'restore' === $task && $trashed ) {
			self::untrash( $term_id );
			return true;
		}
		return 'purge' === $task && $trashed && true === wp_delete_term( $term_id, EEBLITE_TAXONOMY );
	}

	/**
	 * Handles the Trash, Restore, Undo and Delete Permanently links.
	 *
	 * @return void
	 */
	public function handle_action() {
		$id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		check_admin_referer( 'eeblite_category_' . $id );
		self::require_access();

		$task = isset( $_GET['task'] ) ? sanitize_key( wp_unslash( $_GET['task'] ) ) : '';
		$done = self::apply( $task, $id );
		$args = array( 'eeblite_count' => 1 );
		if ( 'trash' === $task ) {
			$args['eeblite_id'] = $id;
		} else {
			$args['eeblite_status'] = 'trash';
		}
		self::redirect( $done ? 'category_' . $task : 'category_failed', $args );
	}

	/**
	 * Handles bulk actions on the category list.
	 *
	 * @return void
	 */
	public function handle_bulk() {
		check_admin_referer( 'eeblite_bulk_categories' );
		self::require_access();

		$task  = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$ids   = isset( $_POST['eeblite_ids'] ) && is_array( $_POST['eeblite_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['eeblite_ids'] ) ) : array();
		$count = 0;
		foreach ( array_unique( $ids ) as $id ) {
			if ( self::apply( $task, $id ) ) {
				++$count;
			}
		}
		$args = array( 'eeblite_count' => $count );
		if ( 'trash' !== $task ) {
			$args['eeblite_status'] = 'trash';
		}
		self::redirect( $count ? 'category_' . $task : 'category_failed', $args );
	}

	/**
	 * Returns to the Categories screen with a result notice.
	 *
	 * @param string $notice Notice key.
	 * @param array  $args   Extra query arguments.
	 * @return void
	 */
	private static function redirect( $notice, $args = array() ) {
		$args['eeblite_notice'] = $notice;
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * Prints the result of the last action.
	 *
	 * @return void
	 */
	public static function print_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only notice flags.
		$notice = isset( $_GET['eeblite_notice'] ) ? sanitize_key( wp_unslash( $_GET['eeblite_notice'] ) ) : '';
		$id     = isset( $_GET['eeblite_id'] ) ? absint( wp_unslash( $_GET['eeblite_id'] ) ) : 0;
		$count  = isset( $_GET['eeblite_count'] ) ? absint( wp_unslash( $_GET['eeblite_count'] ) ) : 0;
		// phpcs:enable
		$messages = array(
			'category_added'    => array( 'success', __( 'Category added.', 'easy-email-builder-lite' ) ),
			'category_updated'  => array( 'success', __( 'Category updated.', 'easy-email-builder-lite' ) ),
			/* translators: %d: number of categories. */
			'category_trash'    => array( 'success', sprintf( _n( '%d category moved to the trash.', '%d categories moved to the trash.', $count, 'easy-email-builder-lite' ), $count ) ),
			/* translators: %d: number of categories. */
			'category_restore'  => array( 'success', sprintf( _n( '%d category restored.', '%d categories restored.', $count, 'easy-email-builder-lite' ), $count ) ),
			/* translators: %d: number of categories. */
			'category_purge'    => array( 'success', sprintf( _n( '%d category permanently deleted.', '%d categories permanently deleted.', $count, 'easy-email-builder-lite' ), $count ) ),
			'category_no_name'  => array( 'error', __( 'Enter a name for the category.', 'easy-email-builder-lite' ) ),
			'category_exists'   => array( 'error', __( 'A category with this name already exists.', 'easy-email-builder-lite' ) ),
			'category_in_trash' => array( 'error', __( 'A category with this name is in the trash. Restore it, or delete it permanently first.', 'easy-email-builder-lite' ) ),
			'category_slug'     => array( 'error', __( 'Another category already uses this slug. Choose a different one.', 'easy-email-builder-lite' ) ),
			'category_failed'   => array( 'error', __( 'No categories were changed.', 'easy-email-builder-lite' ) ),
		);
		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}
		$link = '';
		if ( 'category_trash' === $notice && $id && self::is_trashed( $id ) ) {
			$link = ' <a href="' . esc_url( self::action_url( 'restore', $id ) ) . '">' . esc_html__( 'Undo', 'easy-email-builder-lite' ) . '</a>';
		} elseif ( 'category_in_trash' === $notice ) {
			$link = ' <a href="' . esc_url( self::url( array( 'eeblite_status' => 'trash' ) ) ) . '">' . esc_html__( 'View trash', 'easy-email-builder-lite' ) . '</a>';
		}
		echo '<div class="notice notice-' . esc_attr( $messages[ $notice ][0] ) . ' is-dismissible"><p>' . esc_html( $messages[ $notice ][1] ) . wp_kses_post( $link ) . '</p></div>';
	}
}

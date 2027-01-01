<?php
/**
 * Admin menu registration, asset enqueueing, and the templates list/builder page controllers.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin menu registration, asset enqueueing, and page controllers.
 *
 * @package EasyEmailBuilder
 */
class EEBLite_Admin {

	/**
	 * Registers WordPress admin hooks.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'redirect_legacy_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_eeblite_delete_template', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_eeblite_duplicate_template', array( $this, 'handle_duplicate' ) );
		add_action( 'admin_post_eeblite_restore_template', array( $this, 'handle_restore' ) );
		add_action( 'admin_post_eeblite_purge_template', array( $this, 'handle_purge' ) );
		add_action( 'admin_post_eeblite_bulk_templates', array( $this, 'handle_bulk_templates' ) );
		add_filter(
			'removable_query_args',
			function ( $args ) {
				return array_merge( (array) $args, array( 'eeblite_notice', 'eeblite_id', 'eeblite_count' ) );
			}
		);
	}

	/**
	 * Read the dependencies/version wp-scripts (webpack) generated for a
	 * built JS bundle, e.g. assets/build/js/eb-script.asset.php.
	 *
	 * Shared with the other admin screens that ship their own bundle
	 * (EEBLite_Email_Settings) so there is a single place that knows the
	 * build-output layout.
	 *
	 * @param string $handle Bundle name.
	 * @return array {
	 *     @type array $dependencies Script handles.
	 *     @type string $version      Cache-busting version.
	 * }
	 */
	public static function read_asset_file( $handle ) {
		$path = EEBLITE_PLUGIN_DIR . 'assets/build/js/' . $handle . '.asset.php';
		if ( file_exists( $path ) ) {
			$asset = include $path;
			if ( is_array( $asset ) && isset( $asset['dependencies'], $asset['version'] ) ) {
				return $asset;
			}
		}
		return array(
			'dependencies' => array(),
			'version'      => EEBLITE_VERSION,
		);
	}

	/**
	 * Prints the WordPress-style bulk actions dropdown for a list table.
	 *
	 * @param array  $actions Value => label, or value => array( label, confirm text, plural confirm text ).
	 * @param string $which   Position of the bar ("top" or "bottom").
	 * @return void
	 */
	public static function print_bulk_actions( $actions, $which = 'top' ) {
		$id = 'eb-bulk-action-' . $which;
		?>
		<div class="tablenav <?php echo esc_attr( $which ); ?>">
			<div class="alignleft actions bulkactions">
				<label for="<?php echo esc_attr( $id ); ?>" class="screen-reader-text"><?php esc_html_e( 'Select bulk action', 'easy-email-builder-lite' ); ?></label>
				<select name="bulk_action" id="<?php echo esc_attr( $id ); ?>">
					<option value="-1"><?php esc_html_e( 'Bulk actions', 'easy-email-builder-lite' ); ?></option>
					<?php foreach ( $actions as $value => $label ) : ?>
						<?php $option = (array) $label; ?>
						<option value="<?php echo esc_attr( $value ); ?>"
						<?php
						if ( isset( $option[1], $option[2] ) ) :
							?>
							data-bulk-confirm="<?php echo esc_attr( $option[1] ); ?>" data-bulk-confirm-plural="<?php echo esc_attr( $option[2] ); ?>"<?php endif; ?>><?php echo esc_html( $option[0] ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button action" disabled><?php esc_html_e( 'Apply', 'easy-email-builder-lite' ); ?></button>
			</div>
			<br class="clear">
		</div>
		<?php
	}

	/**
	 * Whether the current list screen is showing the trash.
	 *
	 * @return bool
	 */
	public static function is_trash_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view flag.
		return isset( $_GET['eb_status'] ) && 'trash' === sanitize_key( wp_unslash( $_GET['eb_status'] ) );
	}

	/**
	 * Prints the "All | Trash" links above a list table.
	 *
	 * @param string $page      Admin page slug.
	 * @param string $post_type Post type being listed.
	 * @return void
	 */
	public static function print_status_views( $page, $post_type ) {
		$counts = wp_count_posts( $post_type );
		$trash  = self::is_trash_view();
		$url    = EEBLite_Admin::page_url( $page );
		$views  = array(
			array( $url, __( 'All', 'easy-email-builder-lite' ), isset( $counts->publish ) ? (int) $counts->publish : 0, ! $trash ),
			array( add_query_arg( 'eb_status', 'trash', $url ), __( 'Trash', 'easy-email-builder-lite' ), isset( $counts->trash ) ? (int) $counts->trash : 0, $trash ),
		);
		echo '<ul class="subsubsub">';
		foreach ( $views as $i => $view ) {
			echo '<li>' . ( $i ? ' | ' : '' ) . '<a href="' . esc_url( $view[0] ) . '"' . ( $view[3] ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $view[1] ) . ' <span class="count">(' . esc_html( number_format_i18n( $view[2] ) ) . ')</span></a></li>';
		}
		echo '</ul><br class="clear">';
	}

	/**
	 * Restores a trashed post as published (WordPress defaults to draft).
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	private static function untrash( $id ) {
		$publish = function () {
			return 'publish';
		};
		add_filter( 'wp_untrash_post_status', $publish );
		$restored = (bool) wp_untrash_post( $id );
		remove_filter( 'wp_untrash_post_status', $publish );
		return $restored;
	}

	/**
	 * Applies a trash, restore or permanent delete action to one template.
	 *
	 * Restore and permanent delete only work on trashed templates.
	 *
	 * @param string $action "trash", "restore" or "purge".
	 * @param int    $id     Template ID.
	 * @return bool
	 */
	private static function apply_template_action( $action, $id ) {
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || EEBLITE_POST_TYPE !== $post->post_type || ! current_user_can( 'delete_post', $id ) ) {
			return false;
		}
		if ( ! EEBLite_Email_Settings::can_manage_assigned_template( $id ) ) {
			return false;
		}
		if ( 'trash' === $action ) {
			return 'trash' !== $post->post_status && (bool) wp_trash_post( $id );
		}
		if ( 'trash' !== $post->post_status ) {
			return false;
		}
		if ( 'restore' === $action ) {
			return self::untrash( $id );
		}
		return 'purge' === $action && (bool) wp_delete_post( $id, true );
	}

	/**
	 * Whether the separate Pro plugin is active, and where a template opens in it.
	 *
	 * @return array{active: bool, editUrl: string}
	 */
	public static function pro_status() {
		$default = array(
			'state'   => '',
			'editUrl' => '',
		);

		/**
		 * Filters the state of the separate Pro plugin. Pro fills this in when it is active.
		 *
		 * @param array $status State ("active" when Pro can edit its blocks) and builder address.
		 */
		$status = apply_filters( 'eeblite_pro_status', $default );
		$status = array_merge( $default, is_array( $status ) ? array_intersect_key( $status, $default ) : array() );
		$pro_plugin_active = class_exists( 'EB_Shared_Storage' ) || class_exists( 'EB_Post_Type' );
		return array(
			'active'  => $pro_plugin_active || 'active' === $status['state'],
			'editUrl' => esc_url_raw( $status['editUrl'] ),
		);
	}

	/**
	 * Returns the admin page slug to use when Pro is active.
	 */
	public static function page_slug( $lite_slug ) {
		$map = array(
			'eeblite-templates'      => 'eb-templates',
			'eeblite-builder'        => 'eb-builder',
			'eeblite-categories'     => 'eb-categories',
			'eeblite-branding'       => 'eb-branding',
			'eeblite-email-settings' => 'eb-email-settings',
		);

		return isset( $map[ $lite_slug ] ) ? $map[ $lite_slug ] : $lite_slug;
	}

	/**
	 * Returns an admin URL for a Lite page, using the Pro equivalent when installed.
	 */
	public static function page_url( $lite_slug, $args = array() ) {
		$args = array_merge( array( 'page' => self::page_slug( $lite_slug ) ), $args );
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Redirects old Lite admin URLs to the eb-* routes.
	 */
	public function redirect_legacy_page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only redirect selection.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:enable
		$target = self::page_slug( $page );
		if ( $target === $page ) {
			return;
		}
		wp_safe_redirect( add_query_arg( array_merge( $_GET, array( 'page' => $target ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Admin menu icon: a one-colour, 20 x 20 version of the plugin logo.
	 *
	 * WordPress changes the fill colour to match the admin colour scheme.
	 *
	 * @return string SVG as a data URI, the format add_menu_page() expects.
	 */
	private static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20"><path fill="#a7aaad" fill-rule="evenodd" d="'
			. 'M5.2 1.5h7.6c.66 0 1.2.54 1.2 1.2v7.35L9 13.1 4 10.05V2.7c0-.66.54-1.2 1.2-1.2zM5.5 3v1.8h7V3zm0 3v2.4h2.9V6zm4.1 0v2.4h2.9V6z'
			. 'M1 9.4l8 4.9 8-4.9v7.1c0 1.1-.9 2-2 2H3c-1.1 0-2-.9-2-2z'
			. 'M17.2 1c.3 1.7.9 2.3 2.6 2.6-1.7.3-2.3.9-2.6 2.6-.3-1.7-.9-2.3-2.6-2.6 1.7-.3 2.3-.9 2.6-2.6z'
			. '"/></svg>';

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WordPress needs SVG menu icons in base64.
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/**
	 * Registers the Email Templates admin menu and its submenu pages.
	 *
	 * Adds menu entries for viewing all email templates and opening the
	 * email template builder.
	 *
	 * @return void
	 */
	public function register_menu() {
		if ( self::pro_status()['active'] ) {
			return;
		}

		$cap = current_user_can( 'manage_options' ) ? 'manage_options' : EEBLITE_CAPABILITY;

		add_menu_page(
			__( 'Email Templates', 'easy-email-builder-lite' ),
			__( 'Email Templates', 'easy-email-builder-lite' ),
			$cap,
			'eb-templates',
			array( $this, 'render_list_page' ),
			self::menu_icon(),
			26
		);

		add_submenu_page(
			'eb-templates',
			__( 'All Templates', 'easy-email-builder-lite' ),
			__( 'All Templates', 'easy-email-builder-lite' ),
			$cap,
			'eb-templates',
			array( $this, 'render_list_page' )
		);

		add_submenu_page(
			'eb-templates',
			__( 'Builder', 'easy-email-builder-lite' ),
			__( 'Add New', 'easy-email-builder-lite' ),
			$cap,
			'eb-builder',
			array( $this, 'render_builder_page' )
		);
	}

	/**
	 * Enqueues admin styles and scripts for the email template builder.
	 *
	 * Loads the required assets for the template listing and builder screens.
	 * Initializes the builder with template data, branding settings, merge tags,
	 * and optional WooCommerce and Contact Form 7 integration settings.
	 *
	 * @param string $hook The current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		unset( $hook );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection, not a state-changing action.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! in_array( $page, array( 'eb-builder', 'eb-templates', EEBLite_Categories::PAGE_SLUG ), true ) ) {
			return;
		}

		$css_rel  = 'assets/build/css/eb-style.min.css';
		$css_path = EEBLITE_PLUGIN_DIR . $css_rel;

		if ( ! file_exists( $css_path ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Easy Email Builder Lite: built assets are missing. Run "npm run build" in the plugin directory.', 'easy-email-builder-lite' ) . '</p></div>';
				}
			);
			return;
		}

		wp_enqueue_style( 'eeblite-builder', EEBLITE_PLUGIN_URL . $css_rel, array(), filemtime( $css_path ) );

		if ( 'eb-builder' !== $page ) {

			$settings_js    = 'assets/build/js/eb-settings.js';
			$settings_css   = 'assets/build/js/eb-settings.css';
			$settings_path  = EEBLITE_PLUGIN_DIR . $settings_js;
			$settings_css_p = EEBLITE_PLUGIN_DIR . $settings_css;
			if ( file_exists( $settings_css_p ) ) {
				wp_enqueue_style( 'eeblite-settings', EEBLITE_PLUGIN_URL . $settings_css, array(), filemtime( $settings_css_p ) );
				wp_style_add_data( 'eeblite-settings', 'rtl', 'replace' );
			}
			if ( file_exists( $settings_path ) ) {
				$asset = self::read_asset_file( 'eb-settings' );
				wp_enqueue_script( 'eeblite-settings', EEBLITE_PLUGIN_URL . $settings_js, $asset['dependencies'], $asset['version'], true );
				wp_set_script_translations( 'eeblite-settings', 'easy-email-builder-lite' );
			}
			return;
		}

		wp_enqueue_media();

		$builder_css   = 'assets/build/js/eb-script.css';
		$builder_css_p = EEBLITE_PLUGIN_DIR . $builder_css;
		if ( file_exists( $builder_css_p ) ) {
			wp_enqueue_style( 'eeblite-builder-vendor', EEBLITE_PLUGIN_URL . $builder_css, array( 'eeblite-builder' ), filemtime( $builder_css_p ) );
			wp_style_add_data( 'eeblite-builder-vendor', 'rtl', 'replace' );
		}

		$builder_js   = 'assets/build/js/eb-script.js';
		$builder_path = EEBLITE_PLUGIN_DIR . $builder_js;
		$asset        = self::read_asset_file( 'eb-script' );
		wp_enqueue_script( 'eeblite-builder', EEBLITE_PLUGIN_URL . $builder_js, $asset['dependencies'], file_exists( $builder_path ) ? filemtime( $builder_path ) : $asset['version'], true );
		wp_set_script_translations( 'eeblite-builder', 'easy-email-builder-lite' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only template ID, not a state-changing action.
		$template_id = isset( $_GET['template_id'] ) ? absint( wp_unslash( $_GET['template_id'] ) ) : 0;
		$initial     = null;
		$name        = __( 'Untitled template', 'easy-email-builder-lite' );
		$category    = '';
		$found       = false;

		if ( $template_id ) {
			$post = get_post( $template_id );
			if ( $post && EEBLITE_POST_TYPE === $post->post_type && 'trash' !== $post->post_status && current_user_can( 'edit_post', $template_id ) ) {
				$initial = EEBLite_Sanitizer::stored_template( json_decode( $post->post_content, true ) );
				if ( ! is_wp_error( $initial ) ) {
					$name     = $post->post_title;
					$found    = true;
					$cats     = EEBLite_Categories::template_names( $template_id );
					$category = empty( $cats ) ? '' : $cats[0];
				} else {
					$initial = null;
				}
			}
		}

		$branding = EEBLite_Branding::get_branding();
		$has_woo  = class_exists( 'WooCommerce' ) && class_exists( 'EEBLite_WooCommerce' );
		$can_shop = $has_woo && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only integration param, not a state-changing action.
		$cf7_form_id = isset( $_GET['cf7_form_id'] ) ? absint( wp_unslash( $_GET['cf7_form_id'] ) ) : 0;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only integration param, not a state-changing action.
		$cf7_mail_type_raw = isset( $_GET['cf7_mail_type'] ) ? sanitize_key( wp_unslash( $_GET['cf7_mail_type'] ) ) : '';
		$cf7_mail_type     = $cf7_form_id && in_array( $cf7_mail_type_raw, array( 'mail', 'mail_2' ), true ) ? $cf7_mail_type_raw : '';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only integration param, not a state-changing action.
		$wc_email_id = isset( $_GET['wc_email_id'] ) ? sanitize_key( wp_unslash( $_GET['wc_email_id'] ) ) : '';
		if ( $wc_email_id && ( ! class_exists( 'EEBLite_WooCommerce' ) || ! EEBLite_WooCommerce::is_registered_email( $wc_email_id ) ) ) {
			$wc_email_id = '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only integration param, not a state-changing action.
		$wp_source_raw = isset( $_GET['wp_source'] ) ? sanitize_key( wp_unslash( $_GET['wp_source'] ) ) : '';
		$wp_source     = ( $wp_source_raw && class_exists( 'EEBLite_Email_Settings' ) && array_key_exists( $wp_source_raw, EEBLite_Email_Settings::sources() ) )
			? $wp_source_raw
			: '';

		// Store tags are offered for any template on a WooCommerce site, not only when opened from a
		// WooCommerce email. Account emails and contact forms have no order to read them from.
		$merge_context = $cf7_form_id ? 'cf7' : ( $wc_email_id || ( $has_woo && ! $wp_source ) ? 'woo' : '' );
		$merge_tags    = EEBLite_Merge_Tags::get_groups_for( $merge_context );
		if ( 'cf7' === $merge_context && class_exists( 'EEBLite_Contact_Form_7' ) ) {
			$merge_tags = array_merge( $merge_tags, EEBLite_Contact_Form_7::builder_merge_tag_groups( $cf7_form_id ) );
		}

		wp_localize_script(
			'eeblite-builder',
			'EEBLITE_DATA',
			array(
				'restUrl'          => esc_url_raw( rest_url( EEBLite_REST::NS ) ),
				'nonce'            => wp_create_nonce( 'wp_rest' ),
				'upgradeUrl'       => esc_url_raw( EEBLITE_UPGRADE_URL ),
				'pro'              => self::pro_status(),
				'templateId'       => $found ? $template_id : 0,
				'templateName'     => $name,
				'category'         => $category,
				'categories'       => EEBLite_Categories::for_builder(),
				'categoriesUrl'    => esc_url_raw( EEBLite_Categories::url() ),
				'cf7FormId'        => $cf7_form_id,
				'cf7MailType'      => $cf7_mail_type,
				'wcEmailId'        => $wc_email_id,
				'wpSource'         => $wp_source,
				'initialData'      => $initial,
				'mergeTags'        => $merge_tags,
				'listUrl'          => esc_url_raw( self::page_url( 'eb-templates' ) ),
				'placeholderImage' => EEBLITE_PLUGIN_URL . 'assets/images/placeholder.svg',
				'brokenImage'      => EEBLITE_PLUGIN_URL . 'assets/images/broken.svg',
				'branding'         => $branding,
				'assetsUrl'        => EEBLITE_PLUGIN_URL . 'assets/',
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only UI flag, not a state-changing action.
				'openImport'       => ! empty( $_GET['import'] ) && ! $found,
				'wc'               => array(
					'active'     => $has_woo,
					'canCoupons' => $can_shop,
					'canOrders'  => $has_woo && ( current_user_can( 'edit_shop_orders' ) || $can_shop ), // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
					'store'      => $can_shop ? EEBLite_WooCommerce::get_store_data() : null,
				),
			)
		);
	}

	/**
	 * Renders the email template listing page.
	 *
	 * Checks the current user's permissions, retrieves published email templates
	 * matching the search and category filters, and loads the listing template.
	 *
	 * @return void
	 */
	public function render_list_page() {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( EEBLITE_CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'easy-email-builder-lite' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search/filter query args, not a state-changing action.
		$search = isset( $_GET['s'] ) ? substr( sanitize_text_field( wp_unslash( $_GET['s'] ) ), 0, 100 ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search/filter query args, not a state-changing action.
		$category = isset( $_GET['cat'] ) ? substr( sanitize_text_field( wp_unslash( $_GET['cat'] ) ), 0, 100 ) : '';

		$args = array(
			'post_type'      => EEBLITE_POST_TYPE,
			'post_status'    => self::is_trash_view() ? 'trash' : 'publish',
			'posts_per_page' => 50,
			's'              => $search,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);
		if ( $category ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- small taxonomy filter on an admin listing.
			$args['tax_query'] = array(
				array(
					'taxonomy' => EEBLITE_TAXONOMY,
					'field'    => 'name',
					'terms'    => $category,
				),
			);
		}
		$query          = new WP_Query( $args );
		$all_categories = EEBLite_Categories::get_all();

		include EEBLITE_PLUGIN_DIR . 'templates/list-page.php';
	}

	/**
	 * Renders the email template builder page.
	 *
	 * Checks the current user's permissions before loading the builder template.
	 *
	 * @return void
	 */
	public function render_builder_page() {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( EEBLITE_CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'easy-email-builder-lite' ) );
		}
		include EEBLITE_PLUGIN_DIR . 'templates/builder-page.php';
	}

	/**
	 * Moves a template to the trash.
	 *
	 * @return void
	 */
	public function handle_delete() {
		$this->handle_template_action( 'trash', 'eeblite_delete_template', 'trashed', 'trash_failed' );
	}

	/**
	 * Restores a template from the trash (trash view and Undo link).
	 *
	 * @return void
	 */
	public function handle_restore() {
		$this->handle_template_action( 'restore', 'eeblite_restore_template', 'restored', 'restore_failed' );
	}

	/**
	 * Permanently deletes a trashed template.
	 *
	 * @return void
	 */
	public function handle_purge() {
		$this->handle_template_action( 'purge', 'eeblite_purge_template', 'purged', 'purge_failed' );
	}

	/**
	 * Shared request handling for single template actions.
	 *
	 * @param string $action  "trash", "restore" or "purge".
	 * @param string $nonce   Nonce action.
	 * @param string $success Notice key on success.
	 * @param string $failure Notice key on failure.
	 * @return void
	 */
	private function handle_template_action( $action, $nonce, $success, $failure ) {
		check_admin_referer( $nonce );
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( EEBLITE_CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'easy-email-builder-lite' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is verified above.
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$notice = self::apply_template_action( $action, $id ) ? $success : $failure;
		$url    = self::list_url( $notice, $id );
		if ( self::is_trash_view() ) {
			$url = add_query_arg( 'eb_status', 'trash', $url );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Handles bulk actions on the templates list table.
	 *
	 * @return void
	 */
	public function handle_bulk_templates() {
		check_admin_referer( 'eeblite_bulk_templates' );
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( EEBLITE_CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'easy-email-builder-lite' ) );
		}
		$action = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$ids    = isset( $_POST['eeblite_ids'] ) && is_array( $_POST['eeblite_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['eeblite_ids'] ) ) : array();
		$count  = 0;
		foreach ( array_filter( array_unique( $ids ) ) as $id ) {
			if ( self::apply_template_action( $action, $id ) ) {
				++$count;
			}
		}

		$done = array(
			'trash'   => 'bulk_trashed',
			'restore' => 'bulk_restored',
			'purge'   => 'bulk_purged',
		);
		$url  = self::list_url( $count && isset( $done[ $action ] ) ? $done[ $action ] : 'bulk_failed', 0, $count );
		if ( 'restore' === $action || 'purge' === $action ) {
			$url = add_query_arg( 'eb_status', 'trash', $url );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Address of the template list, with an optional result notice.
	 *
	 * @param string $notice Notice key.
	 * @param int    $id     Template the notice is about.
	 * @param int    $count  Number of templates affected by a bulk action.
	 * @return string
	 */
	private static function list_url( $notice = '', $id = 0, $count = 0 ) {
		$args = array( 'page' => self::page_slug( 'eb-templates' ) );
		if ( '' !== $notice ) {
			$args['eeblite_notice'] = $notice;
			$args['eeblite_id']     = absint( $id );
			if ( $count ) {
				$args['eeblite_count'] = absint( $count );
			}
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Prints the result of the last list action (duplicate, delete, restore, bulk delete).
	 *
	 * @return void
	 */
	public static function print_list_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only notice flags.
		$notice = isset( $_GET['eeblite_notice'] ) ? sanitize_key( wp_unslash( $_GET['eeblite_notice'] ) ) : '';
		$id     = isset( $_GET['eeblite_id'] ) ? absint( wp_unslash( $_GET['eeblite_id'] ) ) : 0;
		$count  = isset( $_GET['eeblite_count'] ) ? absint( wp_unslash( $_GET['eeblite_count'] ) ) : 0;
		// phpcs:enable
		$messages = array(
			'duplicated'       => array( 'success', __( 'Template duplicated.', 'easy-email-builder-lite' ) ),
			'trashed'          => array( 'success', __( 'Template moved to the trash.', 'easy-email-builder-lite' ) ),
			'restored'         => array( 'success', __( 'Template restored.', 'easy-email-builder-lite' ) ),
			'bulk_trashed'     => array(
				'success',
				sprintf(
					/* translators: %d: number of templates. */
					_n( '%d template moved to the trash.', '%d templates moved to the trash.', $count, 'easy-email-builder-lite' ),
					$count
				),
			),
			'purged'           => array( 'success', __( 'Template permanently deleted.', 'easy-email-builder-lite' ) ),
			'bulk_restored'    => array(
				'success',
				/* translators: %d: number of templates. */
				sprintf( _n( '%d template restored.', '%d templates restored.', $count, 'easy-email-builder-lite' ), $count ),
			),
			'bulk_purged'      => array(
				'success',
				/* translators: %d: number of templates. */
				sprintf( _n( '%d template permanently deleted.', '%d templates permanently deleted.', $count, 'easy-email-builder-lite' ), $count ),
			),
			'purge_failed'     => array( 'error', __( 'The template could not be permanently deleted.', 'easy-email-builder-lite' ) ),
			'bulk_failed'      => array( 'error', __( 'No templates were changed.', 'easy-email-builder-lite' ) ),
			'duplicate_failed' => array( 'error', __( 'The template could not be duplicated.', 'easy-email-builder-lite' ) ),
			'trash_failed'     => array( 'error', __( 'The template could not be deleted.', 'easy-email-builder-lite' ) ),
			'restore_failed'   => array( 'error', __( 'The template could not be restored.', 'easy-email-builder-lite' ) ),
		);
		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}
		$link = '';
		if ( 'trashed' === $notice && $id && EEBLITE_POST_TYPE === get_post_type( $id ) && 'trash' === get_post_status( $id ) ) {
			$link = ' <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=eeblite_restore_template&id=' . $id ), 'eeblite_restore_template' ) ) . '">' . esc_html__( 'Undo', 'easy-email-builder-lite' ) . '</a>';
		} elseif ( 'duplicated' === $notice && $id && EEBLITE_POST_TYPE === get_post_type( $id ) ) {
			$link = ' <a href="' . esc_url( self::page_url( 'eb-builder', array( 'template_id' => $id ) ) ) . '">' . esc_html__( 'Edit the copy', 'easy-email-builder-lite' ) . '</a>';
		}
		echo '<div class="notice notice-' . esc_attr( $messages[ $notice ][0] ) . ' is-dismissible"><p>' . esc_html( $messages[ $notice ][1] ) . wp_kses_post( $link ) . '</p></div>';
	}

	/**
	 * Handles the duplication of an existing email template.
	 *
	 * Verifies the request nonce and user permissions, validates the source
	 * template data, creates a published copy, preserves its categories,
	 * and redirects to the email template listing page.
	 *
	 * @return void
	 */
	public function handle_duplicate() {
		check_admin_referer( 'eeblite_duplicate_template' );
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( EEBLITE_CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'easy-email-builder-lite' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is verified above; this is the record ID for the admin-post action.
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$post = $id ? get_post( $id ) : null;
		if ( $post && EEBLITE_POST_TYPE === $post->post_type && current_user_can( 'edit_post', $id ) ) {
			$data = EEBLite_Sanitizer::stored_template( json_decode( $post->post_content, true ) );
			if ( is_wp_error( $data ) ) {
				wp_safe_redirect( self::list_url( 'duplicate_failed' ) );
				exit;
			}
			$cats   = wp_get_post_terms( $id, EEBLITE_TAXONOMY, array( 'fields' => 'ids' ) );
			$new_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => EEBLITE_POST_TYPE,
						'post_status'  => 'publish',
						/* translators: %s: template name. */
						'post_title'   => sprintf( __( '%s (copy)', 'easy-email-builder-lite' ), $post->post_title ),
						'post_content' => wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
					)
				)
			);
			if ( $new_id && ! empty( $cats ) && ! is_wp_error( $cats ) ) {
				wp_set_object_terms( $new_id, $cats, EEBLITE_TAXONOMY );
			}
		}
		wp_safe_redirect( ! empty( $new_id ) ? self::list_url( 'duplicated', $new_id ) : self::list_url( 'duplicate_failed' ) );
		exit;
	}
}

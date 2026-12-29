<?php
/**
 * REST API endpoints backing the builder's save/load/duplicate/revision UI.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API surface the builder JS talks to. Template routes require the
 * plugin's custom capability and per-post meta-cap checks, and are protected by the standard WP
 * REST nonce (wp_rest), passed via X-WP-Nonce — see assets/js/eb-builder.js.
 */
class EEBLite_REST {

	const NS = 'easy-email-builder-lite/v1';

	/**
	 * Earlier versions kept for each template, so old copies do not fill the database.
	 *
	 * @var int
	 */
	const REVISION_LIMIT = 1;

	/**
	 * Registers the builder's REST routes and request filters.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'add_rate_limit_header' ), 10, 3 );
		add_filter( 'rest_pre_dispatch', array( $this, 'validate_request_arguments' ), 10, 3 );
	}

	/**
	 * Validates public request arguments for the email builder REST API.
	 *
	 * Checks string argument lengths and numeric ID values for requests
	 * belonging to the plugin's REST namespace. Returns an error response
	 * when any supported argument fails validation.
	 *
	 * @param WP_Error|bool|null $result  Previous validation result.
	 * @param WP_REST_Server     $server  REST API server instance.
	 * @param WP_REST_Request    $request Current REST API request.
	 * @return WP_Error|bool|null Validation error if arguments are invalid; otherwise, the original result.
	 */
	public function validate_request_arguments( $result, $server, $request ) {
		if ( 0 !== strpos( ltrim( $request->get_route(), '/' ), self::NS . '/' ) ) {
			return $result;
		}
		$limits = array(
			'name'     => 200,
			'category' => 100,
			'search'   => 100,
			'title'    => 200,
			'type'     => 40,
		);
		$labels = array(
			'name'     => __( 'The template name', 'easy-email-builder-lite' ),
			'category' => __( 'The category', 'easy-email-builder-lite' ),
			'search'   => __( 'The search text', 'easy-email-builder-lite' ),
			'title'    => __( 'The title', 'easy-email-builder-lite' ),
			'type'     => __( 'The type', 'easy-email-builder-lite' ),
		);
		foreach ( $limits as $key => $limit ) {
			$value = $request->get_param( $key );
			if ( null === $value ) {
				continue;
			}
			if ( ! is_scalar( $value ) ) {
				return new WP_Error( 'eeblite_bad_request', __( 'One or more request arguments are invalid.', 'easy-email-builder-lite' ), array( 'status' => 400 ) );
			}
			$length = function_exists( 'mb_strlen' ) ? mb_strlen( (string) $value ) : strlen( (string) $value );
			if ( $length > $limit ) {
				return new WP_Error(
					'eeblite_too_long',
					sprintf(
						/* translators: 1: field name, e.g. "The template name". 2: maximum length. 3: current length. */
						__( '%1$s can be up to %2$d characters long (it is %3$d now).', 'easy-email-builder-lite' ),
						$labels[ $key ],
						$limit,
						$length
					),
					array( 'status' => 400 )
				);
			}
		}
		foreach ( array( 'id', 'revision_id', 'order_id' ) as $key ) {
			$value = $request->get_param( $key );
			if ( null !== $value && ( ! is_numeric( $value ) || (int) $value < 0 ) ) {
				return new WP_Error( 'eeblite_bad_request', __( 'One or more request arguments are invalid.', 'easy-email-builder-lite' ), array( 'status' => 400 ) );
			}
		}
		return $result;
	}

	/**
	 * Adds a Retry-After header to rate-limited REST API responses.
	 *
	 * Checks whether the response belongs to the plugin's REST namespace
	 * and has an HTTP 429 status. Adds the retry delay when available.
	 *
	 * @param WP_REST_Response $response REST API response object.
	 * @param WP_REST_Server   $server   REST API server instance.
	 * @param WP_REST_Request  $request  Current REST API request.
	 * @return WP_REST_Response Modified or unchanged REST API response.
	 */
	public function add_rate_limit_header( $response, $server, $request ) {
		if ( self::NS !== substr( $request->get_route(), 1, strlen( self::NS ) ) || 429 !== $response->get_status() ) {
			return $response;
		}
		$data = $response->get_data();
		if ( isset( $data['data']['retry_after'] ) ) {
			$response->header( 'Retry-After', absint( $data['data']['retry_after'] ) );
		}
		return $response;
	}

	/**
	 * Checks whether the current user can access email builder features.
	 *
	 * @return bool True if the current user has the required plugin capability; otherwise, false.
	 */
	public function permission_check() {
		return current_user_can( 'manage_options' ) || current_user_can( EEBLITE_CAPABILITY );
	}

	/**
	 * Checks whether the current user can manage a mapped email template.
	 *
	 * Allows access when the template is not used for a WordPress or WooCommerce email.
	 * Otherwise the user needs the capability that is required to assign it.
	 *
	 * @param int $template_id ID of the email template to check.
	 * @return bool True if the template can be managed by the current user; otherwise, false.
	 */
	private function mapped_template_manage_check( $template_id ) {
		return EEBLite_Email_Settings::can_manage_assigned_template( $template_id );
	}

	/**
	 * Validates the size of an incoming REST API request body.
	 *
	 * Rejects request bodies larger than the configured maximum of 1,153,433 bytes.
	 *
	 * @param WP_REST_Request $req REST API request to validate.
	 * @return true|WP_Error True when the request size is valid, or an error if it is too large.
	 */
	private function request_size_check( WP_REST_Request $req ) {
		$body = $req->get_body();
		if ( is_string( $body ) && strlen( $body ) > 1153433 ) {
			return new WP_Error( 'eeblite_request_too_large', __( 'Request body is too large.', 'easy-email-builder-lite' ), array( 'status' => 413 ) );
		}
		return true;
	}

	/**
	 * Sanitizes a text value and limits its length.
	 *
	 * Uses multibyte string handling when available, with a standard substring
	 * fallback for environments without the mbstring extension.
	 *
	 * @param mixed $value Text value to sanitize and limit.
	 * @param int   $limit Maximum number of characters to return.
	 * @return string Sanitized text truncated to the specified limit.
	 */
	private function text_limit( $value, $limit ) {
		$value = sanitize_text_field( (string) $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $limit ) : substr( $value, 0, $limit );
	}

	/**
	 * Enforces a rate limit on template rendering requests.
	 *
	 * Retrieves the configured request limit and time window, tracks requests
	 * per user using a transient, and returns an error when the limit is reached.
	 *
	 * @return true|WP_Error True when the request is allowed, or a rate-limit error.
	 */
	private function render_rate_limit() {
		$limit = apply_filters( 'eeblite_rate_limit', array( 30, 60 ) );
		$max   = max( 1, absint( is_array( $limit ) ? $limit[0] : 30 ) );
		$ttl   = max( 1, absint( is_array( $limit ) ? $limit[1] : 60 ) );
		$key   = 'eeblite_rl_' . get_current_user_id();
		$state = get_transient( $key );
		$state = is_array( $state ) ? $state : array(
			'count' => 0,
			'start' => time(),
		);
		if ( $state['count'] >= $max ) {
			return new WP_Error(
				'eeblite_rate_limited',
				__( 'Too many render requests.', 'easy-email-builder-lite' ),
				array(
					'status'      => 429,
					'retry_after' => max( 1, $ttl - ( time() - $state['start'] ) ),
				)
			);
		}
		++$state['count'];
		set_transient( $key, $state, $ttl );
		return true;
	}

	/**
	 * Checks whether the current user can edit the requested email template.
	 *
	 * Verifies that the template exists, belongs to the email builder post type,
	 * and is editable by the current user.
	 *
	 * @param WP_REST_Request $req REST API request containing the template ID.
	 * @return bool True if the template can be edited; otherwise, false.
	 */
	public function edit_template_permission_check( WP_REST_Request $req ) {
		$id   = absint( $req['id'] );
		$post = $id ? get_post( $id ) : null;

		return $post && EEBLITE_POST_TYPE === $post->post_type && current_user_can( 'edit_post', $id );
	}

	/**
	 * Checks whether the current user can delete the requested email template.
	 *
	 * Verifies that the template exists, belongs to the email builder post type,
	 * and can be deleted by the current user.
	 *
	 * @param WP_REST_Request $req REST API request containing the template ID.
	 * @return bool True if the template can be deleted; otherwise, false.
	 */
	public function delete_template_permission_check( WP_REST_Request $req ) {
		$id   = absint( $req['id'] );
		$post = $id ? get_post( $id ) : null;

		return $post && EEBLITE_POST_TYPE === $post->post_type && current_user_can( 'delete_post', $id );
	}

	/**
	 * Checks permissions for accessing or restoring an email template revision.
	 *
	 * Verifies that the parent template exists, belongs to the email builder
	 * post type, and is editable by the current user. If a revision ID is
	 * provided, also verifies that the revision belongs to that template.
	 *
	 * @param WP_REST_Request $req REST API request containing the template ID and optional revision ID.
	 * @return bool True if the requested revision operation is permitted; otherwise, false.
	 */
	public function revision_permission_check( WP_REST_Request $req ) {
		$id          = absint( $req['id'] );
		$revision_id = absint( $req['revision_id'] );
		$parent      = $id ? get_post( $id ) : null;

		if ( ! $parent || EEBLITE_POST_TYPE !== $parent->post_type || ! current_user_can( 'edit_post', $id ) ) {
			return false;
		}

		if ( ! $revision_id ) {
			return true;
		}

		$revision = wp_get_post_revision( $revision_id );

		return $revision && (int) $revision->post_parent === $id;
	}

	/**
	 * Registers the email builder REST API routes.
	 *
	 * Defines endpoints for template management, revisions, rendering,
	 * categories, merge tags, HTML validation, previews, email settings,
	 * and WooCommerce lookups, with their corresponding callbacks and
	 * permission checks.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NS,
			'/templates',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'list_templates' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_template' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/templates/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_template' ),
					'permission_callback' => array( $this, 'edit_template_permission_check' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'update_template' ),
					'permission_callback' => array( $this, 'edit_template_permission_check' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_template' ),
					'permission_callback' => array( $this, 'delete_template_permission_check' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/templates/(?P<id>\d+)/duplicate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'duplicate_template' ),
				'permission_callback' => array( $this, 'edit_template_permission_check' ),
			)
		);

		register_rest_route(
			self::NS,
			'/templates/(?P<id>\d+)/revisions',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_revisions' ),
				'permission_callback' => array( $this, 'edit_template_permission_check' ),
			)
		);

		register_rest_route(
			self::NS,
			'/templates/(?P<id>\d+)/revisions/(?P<revision_id>\d+)/restore',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'restore_revision' ),
				'permission_callback' => array( $this, 'revision_permission_check' ),
			)
		);

		register_rest_route(
			self::NS,
			'/templates/(?P<id>\d+)/render',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'render_template' ),
				'permission_callback' => array( $this, 'edit_template_permission_check' ),
			)
		);

		register_rest_route(
			self::NS,
			'/categories',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'list_categories' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_category' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/merge-tags',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_merge_tags' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			self::NS,
			'/import/validate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'validate_html' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			self::NS,
			'/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			self::NS,
			'/settings',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'save_email_settings' ),
				'permission_callback' => array( $this, 'settings_manage_check' ),
			)
		);

		register_rest_route(
			self::NS,
			'/wc/products',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'wc_products' ),
				'permission_callback' => array( $this, 'wc_manage_check' ),
			)
		);
		register_rest_route(
			self::NS,
			'/wc/products/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'wc_product' ),
				'permission_callback' => array( $this, 'wc_manage_check' ),
			)
		);
		register_rest_route(
			self::NS,
			'/wc/coupons',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'wc_coupons' ),
				'permission_callback' => array( $this, 'wc_manage_check' ),
			)
		);
		register_rest_route(
			self::NS,
			'/wc/store',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'wc_store' ),
				'permission_callback' => array( $this, 'wc_manage_check' ),
			)
		);
	}

	/**
	 * Checks whether the current user can manage WooCommerce settings and data.
	 *
	 * Allows users with WooCommerce management capabilities or WordPress
	 * administrator capabilities.
	 *
	 * @return bool True if the current user can manage WooCommerce; otherwise, false.
	 */
	public function wc_manage_check() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
	}

	/**
	 * Checks whether the current user can manage plugin settings.
	 *
	 * Requires the WordPress manage_options capability.
	 *
	 * @return bool True if the current user can manage settings; otherwise, false.
	 */
	public function settings_manage_check() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Creates an error response when WooCommerce is unavailable.
	 *
	 * @return WP_Error Error indicating that WooCommerce is not active.
	 */
	private function no_woocommerce() {
		return new WP_Error( 'eeblite_no_woocommerce', __( 'WooCommerce is not active on this site.', 'easy-email-builder-lite' ), array( 'status' => 400 ) );
	}

	/**
	 * Reject an HTML-mode payload that isn't proper HTML. Runs on every save
	 * so the check can't be skipped by talking to the REST API directly.
	 *
	 * @param mixed      $data   Template data payload to validate.
	 * @param array|null $stored Saved versions of the template, when it is being stored.
	 * @return array|WP_Error
	 */
	private function validate_template_data( $data, $stored = null ) {
		return EEBLite_Sanitizer::template_data( $data, $stored );
	}

	/**
	 * Saved versions of a template, the current one first.
	 *
	 * Earlier versions are included so that undoing a deletion also works for
	 * blocks of the Pro plugin.
	 *
	 * @param WP_Post $post Template.
	 * @return array
	 */
	private function stored_versions( $post ) {
		$versions = array( json_decode( $post->post_content, true ) );
		foreach ( wp_get_post_revisions( $post->ID ) as $revision ) {
			$versions[] = json_decode( $revision->post_content, true );
		}
		return $versions;
	}

	/**
	 * Converts an email template post into an API response array.
	 *
	 * Retrieves the template category, decodes and sanitizes the stored
	 * template content, and returns the template's ID, name, category,
	 * modification date, and data.
	 *
	 * @param WP_Post $post Email template post object.
	 * @return array<string, mixed> Serialized template data for the REST API.
	 */
	private function template_to_json( $post ) {
		$cats = EEBLite_Categories::template_names( $post->ID );
		$data = json_decode( $post->post_content, true );
		$data = EEBLite_Sanitizer::stored_template( $data );
		if ( is_wp_error( $data ) ) {
			$data = array();
		}
		return array(
			'id'       => $post->ID,
			'name'     => $post->post_title,
			'category' => empty( $cats ) ? '' : $cats[0],
			'modified' => get_post_modified_time( 'c', false, $post ),
			'data'     => $data,
		);
	}

	/**
	 * Retrieves published email templates matching the requested filters.
	 *
	 * Supports searching by keyword and filtering by category. Returns
	 * template metadata without including the full template data payload.
	 *
	 * @param WP_REST_Request $req REST API request containing optional search and category parameters.
	 * @return WP_REST_Response REST response containing the matching template metadata.
	 */
	public function list_templates( WP_REST_Request $req ) {
		$search   = $req->get_param( 'search' );
		$args     = array(
			'post_type'      => EEBLITE_POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			's'              => $search ? $search : '',
		);
		$category = $req->get_param( 'category' );
		if ( $category ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- small taxonomy filter on the templates list endpoint.
			$args['tax_query'] = array(
				array(
					'taxonomy' => EEBLITE_TAXONOMY,
					'field'    => 'name',
					'terms'    => $category,
				),
			);
		}
		$query = new WP_Query( $args );
		$out   = array();
		foreach ( $query->posts as $post ) {
			$row = $this->template_to_json( $post );
			unset( $row['data'] );
			$out[] = $row;
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Retrieves a single email template by ID.
	 *
	 * Verifies that the template exists, belongs to the email builder post type,
	 * and can be edited by the current user before returning its serialized data.
	 *
	 * @param WP_REST_Request $req REST API request containing the template ID.
	 * @return WP_REST_Response|WP_Error REST response containing template data or an error.
	 */
	public function get_template( WP_REST_Request $req ) {
		$id   = absint( $req['id'] );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || EEBLITE_POST_TYPE !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'eeblite_not_found', __( 'Template not found.', 'easy-email-builder-lite' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( $this->template_to_json( $post ) );
	}

	/**
	 * Creates a new email template.
	 *
	 * Validates the request size and template data, creates a published
	 * template, assigns its optional category, and connects it to supported
	 * integrations such as Contact Form 7, WooCommerce, and WordPress emails
	 * when the corresponding integration parameters and classes are available.
	 *
	 * @param WP_REST_Request $req REST API request containing the template name, data, category, and optional integration settings.
	 * @return WP_REST_Response|WP_Error REST response containing the created template data or an error.
	 */
	public function create_template( WP_REST_Request $req ) {
		$size = $this->request_size_check( $req );
		if ( is_wp_error( $size ) ) {
			return $size;
		}
		$requested_name     = $req->get_param( 'name' );
		$requested_category = $req->get_param( 'category' );

		$name     = $this->text_limit( $requested_name ? $requested_name : __( 'Untitled template', 'easy-email-builder-lite' ), 200 );
		$category = $this->text_limit( $requested_category ? $requested_category : '', 100 );
		$data     = $req->get_param( 'data' );

		$data = $this->validate_template_data( $data );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => EEBLITE_POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => $name,
					'post_content' => wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				)
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		if ( $category ) {
			EEBLite_Categories::set_template_category( $post_id, $category );
		}
		wp_save_post_revision( $post_id );

		$cf7_form_id   = absint( $req->get_param( 'cf7_form_id' ) );
		$cf7_mail_type = (string) $req->get_param( 'cf7_mail_type' );
		if ( $cf7_form_id && in_array( $cf7_mail_type, array( 'mail', 'mail_2' ), true ) && class_exists( 'EEBLite_Contact_Form_7' ) ) {
			EEBLite_Contact_Form_7::assign_template( $cf7_form_id, $cf7_mail_type, $post_id );
		}

		$wc_email_id = sanitize_key( (string) $req->get_param( 'wc_email_id' ) );
		if ( $wc_email_id && class_exists( 'EEBLite_WooCommerce' ) ) {
			EEBLite_WooCommerce::assign_template( $wc_email_id, $post_id );
		}

		$wp_source = sanitize_key( (string) $req->get_param( 'wp_source' ) );
		if ( $wp_source && class_exists( 'EEBLite_Email_Settings' ) ) {
			EEBLite_Email_Settings::assign_template( $wp_source, $post_id );
		}

		return rest_ensure_response( $this->template_to_json( get_post( $post_id ) ) );
	}

	/**
	 * Updates an existing email template.
	 *
	 * Verifies template access and mapped-template permissions, validates the
	 * request size and template data, and updates the template title, content,
	 * and optional category. Prunes older revisions according to the plugin's
	 * revision-retention policy and returns the updated template data.
	 *
	 * @param WP_REST_Request $req REST API request containing the template ID and optional update fields.
	 * @return WP_REST_Response|WP_Error REST response containing the updated template data or an error.
	 */
	public function update_template( WP_REST_Request $req ) {
		$id   = absint( $req['id'] );
		$post = get_post( $id );
		if ( ! $post || EEBLITE_POST_TYPE !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'eeblite_not_found', __( 'Template not found.', 'easy-email-builder-lite' ), array( 'status' => 404 ) );
		}
		if ( ! $this->mapped_template_manage_check( $id ) ) {
			return new WP_Error( 'eeblite_forbidden', __( 'You are not allowed to change a template that is used for account or store emails.', 'easy-email-builder-lite' ), array( 'status' => 403 ) );
		}
		$size = $this->request_size_check( $req );
		if ( is_wp_error( $size ) ) {
			return $size;
		}

		$update = array( 'ID' => $id );
		if ( null !== $req->get_param( 'name' ) ) {
			$update['post_title'] = $this->text_limit( $req->get_param( 'name' ), 200 );
		}
		$data = null !== $req->get_param( 'data' ) ? $req->get_param( 'data' ) : json_decode( $post->post_content, true );
		$data = $this->validate_template_data( $data, $this->stored_versions( $post ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$update['post_content'] = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		wp_save_post_revision( $id ); // Keeps the version being replaced; does nothing when it is already stored.
		$saved = wp_update_post( wp_slash( $update ), true );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$this->prune_revisions( $id );

		if ( null !== $req->get_param( 'category' ) ) {
			$category = $this->text_limit( $req->get_param( 'category' ), 100 );
			EEBLite_Categories::set_template_category( $id, $category );
		}

		return rest_ensure_response( $this->template_to_json( get_post( $id ) ) );
	}

	/**
	 * Removes older revisions of an email template.
	 *
	 * Keeps the most recent earlier versions, up to REVISION_LIMIT.
	 * Does nothing when the template has no more than the allowed number.
	 *
	 * @param int $post_id ID of the email template whose revisions should be pruned.
	 * @return void
	 */
	private function prune_revisions( $post_id ) {
		$limit     = self::REVISION_LIMIT + 1; // The newest revision is a copy of the current version.
		$revisions = wp_get_post_revisions(
			$post_id,
			array(
				'orderby' => 'ID',
				'order'   => 'DESC',
			)
		);
		if ( count( $revisions ) <= $limit ) {
			return;
		}
		$revisions = array_values( $revisions );
		for ( $i = $limit, $len = count( $revisions ); $i < $len; $i++ ) {
			wp_delete_post_revision( $revisions[ $i ]->ID );
		}
	}

	/**
	 * Moves an email template to the WordPress Trash.
	 *
	 * Verifies that the template exists, checks the current user's deletion
	 * capability and mapped-template permissions, and returns the deletion
	 * status in a REST response.
	 *
	 * @param WP_REST_Request $req REST API request containing the template ID.
	 * @return WP_REST_Response|WP_Error REST response indicating success or describing the error.
	 */
	public function delete_template( WP_REST_Request $req ) {
		$id   = absint( $req['id'] );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || EEBLITE_POST_TYPE !== $post->post_type || ! current_user_can( 'delete_post', $id ) ) {
			return new WP_Error( 'eeblite_forbidden', __( 'You are not allowed to delete this template.', 'easy-email-builder-lite' ), array( 'status' => 403 ) );
		}
		if ( ! $this->mapped_template_manage_check( $id ) ) {
			return new WP_Error( 'eeblite_forbidden', __( 'You are not allowed to change a template that is used for account or store emails.', 'easy-email-builder-lite' ), array( 'status' => 403 ) );
		}

		$result = wp_trash_post( $id );
		if ( ! $result ) {
			return new WP_Error( 'eeblite_delete_failed', __( 'Could not delete template.', 'easy-email-builder-lite' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * Creates a duplicate of an existing email template.
	 *
	 * Checks template access and mapped-template permissions, validates the
	 * source template data, creates a published copy with a modified title,
	 * and assigns the original categories to the new template.
	 *
	 * @param WP_REST_Request $req REST API request containing the source template ID.
	 * @return WP_REST_Response|WP_Error REST response containing the duplicated template data or an error.
	 */
	public function duplicate_template( WP_REST_Request $req ) {
		$id   = absint( $req['id'] );
		$post = get_post( $id );
		if ( ! $post || EEBLITE_POST_TYPE !== $post->post_type || ! current_user_can( 'edit_post', $id ) || ! current_user_can( EEBLITE_CAPABILITY ) ) {
			return new WP_Error( 'eeblite_not_found', __( 'Template not found.', 'easy-email-builder-lite' ), array( 'status' => 404 ) );
		}
		if ( ! $this->mapped_template_manage_check( $id ) ) {
			return new WP_Error( 'eeblite_forbidden', __( 'You are not allowed to duplicate a template that is used for account or store emails.', 'easy-email-builder-lite' ), array( 'status' => 403 ) );
		}
		$data = EEBLite_Sanitizer::stored_template( json_decode( $post->post_content, true ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$cats = wp_get_post_terms( $id, EEBLITE_TAXONOMY, array( 'fields' => 'ids' ) );

		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => EEBLITE_POST_TYPE,
					'post_status'  => 'publish',
					/* translators: %s: template name. */
					'post_title'   => sprintf( __( '%s (copy)', 'easy-email-builder-lite' ), $post->post_title ),
					'post_content' => wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				)
			),
			true
		);
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
			wp_set_object_terms( $new_id, $cats, EEBLITE_TAXONOMY );
		}

		return rest_ensure_response( $this->template_to_json( get_post( $new_id ) ) );
	}

	/**
	 * Retrieves the available revisions for an email template.
	 *
	 * Verifies that the template exists, belongs to the email builder post type,
	 * and can be edited by the current user. Returns revision IDs, author names,
	 * and modification dates, up to REVISION_LIMIT.
	 *
	 * @param WP_REST_Request $req REST API request containing the template ID.
	 * @return WP_REST_Response|WP_Error REST response containing revision details or an error.
	 */
	public function list_revisions( WP_REST_Request $req ) {
		$id     = absint( $req['id'] );
		$parent = $id ? get_post( $id ) : null;
		if ( ! $parent || EEBLITE_POST_TYPE !== $parent->post_type || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'eeblite_not_found', __( 'Template not found.', 'easy-email-builder-lite' ), array( 'status' => 404 ) );
		}

		$revisions = wp_get_post_revisions(
			$id,
			array(
				'orderby' => 'ID',
				'order'   => 'DESC',
			)
		);
		$out       = array();
		foreach ( $revisions as $rev ) {
			if ( (int) $rev->post_parent !== $id || wp_is_post_autosave( $rev ) ) {
				continue;
			}
			// Restoring the version that is already live would do nothing, so it is not offered.
			if ( $rev->post_content === $parent->post_content && $rev->post_title === $parent->post_title ) {
				continue;
			}
			$out[] = array(
				'id'           => $rev->ID,
				'author'       => get_the_author_meta( 'display_name', $rev->post_author ),
				'date'         => get_the_modified_date( 'c', $rev ),
				'date_display' => get_the_modified_date( 'M j, Y g:i:s a', $rev ),
				'title'        => $rev->post_title,
			);
		}

		$out = array_slice( $out, 0, self::REVISION_LIMIT );

		return rest_ensure_response( $out );
	}

	/**
	 * Restores an email template from one of its revisions.
	 *
	 * Validates the template and revision, checks the user's permissions,
	 * prevents unauthorized restoration of mapped account-email templates,
	 * validates the revision data, updates the template content, and prunes
	 * older revisions.
	 *
	 * @param WP_REST_Request $req REST API request containing the template ID and revision ID.
	 * @return WP_REST_Response|WP_Error REST response containing the updated template data or an error.
	 */
	public function restore_revision( WP_REST_Request $req ) {
		$id          = absint( $req['id'] );
		$revision_id = absint( $req['revision_id'] );
		$parent      = $id ? get_post( $id ) : null;
		$revision    = wp_get_post_revision( $revision_id );
		if ( ! $parent || EEBLITE_POST_TYPE !== $parent->post_type || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'eeblite_not_found', __( 'Template not found.', 'easy-email-builder-lite' ), array( 'status' => 404 ) );
		}
		if ( ! $this->mapped_template_manage_check( $id ) ) {
			return new WP_Error( 'eeblite_forbidden', __( 'You are not allowed to restore a template that is used for account or store emails.', 'easy-email-builder-lite' ), array( 'status' => 403 ) );
		}
		if ( ! $revision || (int) $revision->post_parent !== $id ) {
			return new WP_Error( 'eeblite_not_found', __( 'Revision not found.', 'easy-email-builder-lite' ), array( 'status' => 404 ) );
		}
		$data = EEBLite_Sanitizer::stored_template( json_decode( $revision->post_content, true ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		wp_save_post_revision( $id ); // The version being replaced can be restored too.
		$updated = wp_update_post(
			wp_slash(
				array(
					'ID'           => $id,
					'post_title'   => $revision->post_title,
					'post_content' => wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				)
			),
			true
		);
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		$this->prune_revisions( $id );
		return rest_ensure_response( $this->template_to_json( get_post( $id ) ) );
	}

	/**
	 * Renders an existing email template using the server-side rendering engine.
	 *
	 * Validates the request size, enforces the rendering rate limit, checks
	 * template access permissions, sanitizes the supplied rendering context,
	 * and returns the generated HTML.
	 *
	 * @param WP_REST_Request $req REST API request containing the template ID and optional rendering context.
	 * @return WP_REST_Response|WP_Error REST response containing the rendered HTML or an error.
	 */
	public function render_template( WP_REST_Request $req ) {
		$size = $this->request_size_check( $req );
		if ( is_wp_error( $size ) ) {
			return $size;
		}
		$rate = $this->render_rate_limit();
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}
		$id   = absint( $req['id'] );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || EEBLITE_POST_TYPE !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'eeblite_not_found', __( 'Template not found.', 'easy-email-builder-lite' ), array( 'status' => 404 ) );
		}

		$context = $req->get_param( 'context' );
		$html    = EEBLite_Renderer::render_by_id( $id, EEBLite_Sanitizer::context( is_array( $context ) ? $context : array() ) );
		if ( is_wp_error( $html ) ) {
			return $html;
		}
		return rest_ensure_response( array( 'html' => $html ) );
	}

	/**
	 * Retrieves all email template category names.
	 *
	 * Fetches terms from the email builder taxonomy, including categories
	 * without templates. Trashed categories are left out.
	 *
	 * @return WP_REST_Response REST response containing category names.
	 */
	public function list_categories() {
		return rest_ensure_response( array_map( array( 'EEBLite_Categories', 'plain_name' ), EEBLite_Categories::get_all() ) );
	}

	/**
	 * Creates a new email template category.
	 *
	 * Validates the category name, checks whether the category already exists,
	 * and inserts it when necessary. Returns the category name in a REST response.
	 *
	 * @param WP_REST_Request $req REST API request containing the category name.
	 * @return WP_REST_Response|WP_Error REST response containing the category name or an error.
	 */
	public function create_category( WP_REST_Request $req ) {
		$name = $this->text_limit( $req->get_param( 'name' ), 100 );
		if ( ! $name ) {
			return new WP_Error( 'eeblite_bad_request', __( 'Category name required.', 'easy-email-builder-lite' ), array( 'status' => 400 ) );
		}
		$result = EEBLite_Categories::get_or_create( $name );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( array( 'name' => $name ) );
	}

	/**
	 * Retrieves the available email merge tag groups.
	 *
	 * Returns the merge tag groups provided by the merge tag handler
	 * in a REST response.
	 *
	 * @return WP_REST_Response REST response containing the merge tag groups.
	 */
	public function get_merge_tags() {
		return rest_ensure_response( EEBLite_Merge_Tags::get_groups() );
	}

	/**
	 * Validates imported HTML through the HTML importer.
	 *
	 * Retrieves the HTML from the request, validates it, and returns
	 * the validation result in a REST response.
	 *
	 * @param WP_REST_Request $req REST API request containing the HTML to validate.
	 * @return WP_REST_Response REST response containing the HTML validation result.
	 */
	public function validate_html( WP_REST_Request $req ) {
		$html   = $req->get_param( 'html' );
		$result = EEBLite_Html_Importer::validate( $html );
		return rest_ensure_response( $result );
	}

	/**
	 * Generates an email template preview from the submitted builder data.
	 *
	 * Validates the request size, enforces the rendering rate limit, and
	 * validates the template data before rendering. Uses sample merge-tag
	 * data by default, or real WooCommerce order data when a valid order ID
	 * is supplied and the current user has the required permissions.
	 *
	 * @param WP_REST_Request $req REST API request containing template data and optional preview settings.
	 * @return WP_REST_Response|WP_Error REST response containing the rendered HTML and source, or an error.
	 */
	public function preview( WP_REST_Request $req ) {
		$size = $this->request_size_check( $req );
		if ( is_wp_error( $size ) ) {
			return $size;
		}
		$rate = $this->render_rate_limit();
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}
		$data = $req->get_param( 'data' );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'eeblite_bad_request', __( 'No template data was sent.', 'easy-email-builder-lite' ), array( 'status' => 400 ) );
		}
		$data = $this->validate_template_data( $data );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$order_id = (int) $req->get_param( 'order_id' );
		$source   = 'sample';
		$context  = EEBLite_Merge_Tags::sample_context();

		if ( $order_id ) {
			if ( ! class_exists( 'WooCommerce' ) ) {
				return $this->no_woocommerce();
			}
			if ( ! current_user_can( 'edit_shop_orders' ) && ! $this->wc_manage_check() ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
				return new WP_Error( 'eeblite_forbidden', __( 'You are not allowed to preview with real order data.', 'easy-email-builder-lite' ), array( 'status' => 403 ) );
			}
			$order_ctx = EEBLite_WooCommerce::build_order_context( $order_id );
			if ( empty( $order_ctx ) ) {
				return new WP_Error( 'eeblite_order_not_found', sprintf( /* translators: %d: order number. */ __( 'Order #%d was not found.', 'easy-email-builder-lite' ), $order_id ), array( 'status' => 404 ) );
			}
			$context = array_replace_recursive( EEBLite_Merge_Tags::default_context(), $order_ctx );
			$source  = 'order';
		}

		$title = (string) $req->get_param( 'title' );
		$html  = EEBLite_Renderer::render( $data, $context, '' !== $title ? sanitize_text_field( $title ) : __( 'Email', 'easy-email-builder-lite' ) );
		return rest_ensure_response(
			array(
				'html'   => $html,
				'source' => $source,
			)
		);
	}

	/**
	 * Persist the email → template mapping from the Settings screen.
	 *
	 * The payload is whitelisted by EEBLite_Email_Settings::sanitize() before it is
	 * stored, so unknown keys and template ids that don't resolve are dropped
	 * server-side regardless of what the browser sent.
	 *
	 * @param WP_REST_Request $req Request with a `settings` object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_email_settings( WP_REST_Request $req ) {
		$raw = $req->get_param( 'settings' );
		if ( ! is_array( $raw ) ) {
			return new WP_Error( 'eeblite_bad_request', __( 'No settings were sent.', 'easy-email-builder-lite' ), array( 'status' => 400 ) );
		}

		$clean = EEBLite_Email_Settings::sanitize( $raw );
		update_option( EEBLite_Email_Settings::OPTION_KEY, $clean );

		return rest_ensure_response( array( 'settings' => $clean ) );
	}

	/**
	 * Searches WooCommerce products through the REST API.
	 *
	 * Checks whether WooCommerce is available, sanitizes and limits the search
	 * term, and returns the matching products in a REST response.
	 *
	 * @param WP_REST_Request $req REST API request containing the search parameter.
	 * @return WP_REST_Response|WP_Error REST response containing matching products or a WooCommerce error.
	 */
	public function wc_products( WP_REST_Request $req ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return $this->no_woocommerce();
		}
		return rest_ensure_response( EEBLite_WooCommerce::search_products( $this->text_limit( $req->get_param( 'search' ), 100 ) ) );
	}

	/**
	 * Retrieves a WooCommerce product by ID through the REST API.
	 *
	 * Checks whether WooCommerce is available and returns the requested
	 * product data. Returns a 404 error when the product cannot be found.
	 *
	 * @param WP_REST_Request $req REST API request containing the product ID.
	 * @return WP_REST_Response|WP_Error REST response containing product data or an error.
	 */
	public function wc_product( WP_REST_Request $req ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return $this->no_woocommerce();
		}
		$row = EEBLite_WooCommerce::get_product_data( (int) $req['id'] );
		if ( ! $row ) {
			return new WP_Error( 'eeblite_not_found', __( 'Product not found.', 'easy-email-builder-lite' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( $row );
	}

	/**
	 * Searches WooCommerce coupons through the REST API.
	 *
	 * Checks whether WooCommerce is available, sanitizes and limits the search
	 * term, and returns the matching coupons in a REST response.
	 *
	 * @param WP_REST_Request $req REST API request containing the search parameter.
	 * @return WP_REST_Response|WP_Error REST response containing matching coupons or a WooCommerce error.
	 */
	public function wc_coupons( WP_REST_Request $req ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return $this->no_woocommerce();
		}
		return rest_ensure_response( EEBLite_WooCommerce::search_coupons( $this->text_limit( $req->get_param( 'search' ), 100 ) ) );
	}

	/**
	 * Retrieves WooCommerce store information through the REST API.
	 *
	 * Checks whether WooCommerce is available and returns the store data
	 * in a REST response.
	 *
	 * @return WP_REST_Response|WP_Error REST response containing store data or a WooCommerce error.
	 */
	public function wc_store() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return $this->no_woocommerce();
		}
		return rest_ensure_response( EEBLite_WooCommerce::get_store_data() );
	}
}

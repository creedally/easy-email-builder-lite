<?php
/**
 * Contact Form 7 editor and send-time email template integration.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Integrates Easy Email Builder Lite with Contact Form 7.
 *
 * Adds email template selection to the Contact Form 7 editor, saves template
 * assignments for standard and secondary mail configurations, and replaces
 * email message bodies with rendered builder templates.
 */
class EEBLite_Contact_Form_7 {

	/**
	 * Meta key used to store the assigned email template ID.
	 *
	 * @var string
	 */
	const META_KEY = 'eeblite_cf7_template_id';

	/**
	 * Meta key used to store the assigned secondary email template ID.
	 *
	 * @var string
	 */
	const MAIL_2_META_KEY = 'eeblite_cf7_mail2_template_id';

	/**
	 * Initializes Contact Form 7 integration hooks.
	 *
	 * Registers editor panels, template assignment handling, email body
	 * replacement, and the editor JavaScript output.
	 *
	 * @return void
	 */
	public function __construct() {
		add_filter( 'wpcf7_editor_panels', array( $this, 'add_editor_panel' ) );
		add_action( 'wpcf7_after_save', array( $this, 'save_template_assignment' ) );
		add_filter( 'wpcf7_mail_components', array( $this, 'replace_mail_body' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_editor_script' ) );
	}

	/**
	 * Add an editor tab beside Contact Form 7's built-in panels.
	 *
	 * @param array $panels Editor panel definitions.
	 * @return array
	 */
	public function add_editor_panel( $panels ) {
		if ( empty( $panels ) || ! self::is_enabled() ) {
			return $panels;
		}

		$panels['email-builder-panel'] = array(
			'title'    => __( 'Email Template', 'easy-email-builder-lite' ),
			'callback' => array( $this, 'render_editor_panel' ),
		);

		return $panels;
	}

	/**
	 * Render the per-form template selector.
	 *
	 * @param WPCF7_ContactForm $contact_form The form being edited.
	 * @return void
	 */
	public function render_editor_panel( $contact_form ) {
		if ( ! $contact_form instanceof WPCF7_ContactForm ) {
			return;
		}

		$form_id = $contact_form->id();

		$mail_template_id = self::get_selected_template_id(
			$contact_form,
			self::META_KEY
		);

		$mail_2_template_id = self::get_selected_template_id(
			$contact_form,
			self::MAIL_2_META_KEY
		);

		$mail_2         = $contact_form->prop( 'mail_2' );
		$mail_2_enabled = is_array( $mail_2 ) && ! empty( $mail_2['active'] );

		$base_url = add_query_arg(
			'cf7_form_id',
			$form_id,
			EEBLite_Email_Settings::builder_url()
		);

		$mail_url = add_query_arg(
			'cf7_mail_type',
			'mail',
			$base_url
		);

		$mail_2_url = add_query_arg(
			'cf7_mail_type',
			'mail_2',
			$base_url
		);

		$mail_edit_url = $mail_template_id
			? add_query_arg( 'template_id', $mail_template_id, $mail_url )
			: $mail_url;

		$mail_2_edit_url = $mail_2_template_id
			? add_query_arg( 'template_id', $mail_2_template_id, $mail_2_url )
			: $mail_2_url;
		?>
		<div class="eb-cf7-template-panel">
			<h2><?php esc_html_e( 'Email Builder Templates', 'easy-email-builder-lite' ); ?></h2>

			<p class="description">
				<?php esc_html_e( 'Choose a separate template for each Contact Form 7 email. Save the contact form after changing your selections.', 'easy-email-builder-lite' ); ?>
			</p>

			<fieldset class="eb-cf7-template-panel__section">
				<legend>
					<strong><?php esc_html_e( 'Mail', 'easy-email-builder-lite' ); ?></strong>
				</legend>

				<label for="eb-cf7-template-id">
					<?php esc_html_e( 'Email Template', 'easy-email-builder-lite' ); ?>
				</label>

				<select
					class="widefat"
					id="eb-cf7-template-id"
					name="eeblite_cf7_template_id"
				>
					<option value="0" <?php selected( $mail_template_id, 0 ); ?>>
						<?php esc_html_e( 'Use Contact Form 7 email', 'easy-email-builder-lite' ); ?>
					</option>

					<?php foreach ( EEBLite_Email_Settings::template_choices() as $choice_id => $title ) : ?>
						<option
							value="<?php echo esc_attr( $choice_id ); ?>"
							<?php selected( $mail_template_id, $choice_id ); ?>
						>
							<?php echo esc_html( $title ); ?>
						</option>
					<?php endforeach; ?>
				</select>

					<a
						class="button button-secondary eb-cf7-edit-template"
						id="eb-cf7-edit-mail-template"
						href="<?php echo esc_url( $mail_edit_url ); ?>"
						data-base-url="<?php echo esc_url( $mail_url ); ?>"
						data-create-label="<?php esc_attr_e( 'Create New Template', 'easy-email-builder-lite' ); ?>"
						data-edit-label="<?php esc_attr_e( 'Edit Template', 'easy-email-builder-lite' ); ?>"
					>
						<?php
						echo esc_html(
							$mail_template_id
								? __( 'Edit Template', 'easy-email-builder-lite' )
								: __( 'Create New Template', 'easy-email-builder-lite' )
						);
						?>
					</a>
			</fieldset>
			<?php if ( $mail_2_enabled ) : ?>
				<fieldset class="eb-cf7-template-panel__section">
					<legend>
						<strong><?php esc_html_e( 'Mail (2)', 'easy-email-builder-lite' ); ?></strong>
					</legend>

					<label for="eb-cf7-mail2-template-id">
						<?php esc_html_e( 'Email Template', 'easy-email-builder-lite' ); ?>
					</label>

					<select
						class="widefat"
						id="eb-cf7-mail2-template-id"
						name="eeblite_cf7_mail2_template_id"
					>
						<option value="0" <?php selected( $mail_2_template_id, 0 ); ?>>
							<?php esc_html_e( 'Use Contact Form 7 email', 'easy-email-builder-lite' ); ?>
						</option>

						<?php foreach ( EEBLite_Email_Settings::template_choices() as $choice_id => $title ) : ?>
							<option
								value="<?php echo esc_attr( $choice_id ); ?>"
								<?php selected( $mail_2_template_id, $choice_id ); ?>
							>
								<?php echo esc_html( $title ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					
						<a
							class="button button-secondary eb-cf7-edit-template"
							id="eb-cf7-edit-mail2-template"
							href="<?php echo esc_url( $mail_2_edit_url ); ?>"
							data-base-url="<?php echo esc_url( $mail_2_url ); ?>"
							data-create-label="<?php esc_attr_e( 'Create New Template', 'easy-email-builder-lite' ); ?>"
							data-edit-label="<?php esc_attr_e( 'Edit Template', 'easy-email-builder-lite' ); ?>"
						>
							<?php
							echo esc_html(
								$mail_2_template_id
									? __( 'Edit Template', 'easy-email-builder-lite' )
									: __( 'Create New Template', 'easy-email-builder-lite' )
							);
							?>
						</a>
				</fieldset>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Merge-tag groups for a Contact Form 7 form opened from its editor.
	 *
	 * @param int $form_id Contact Form 7 form post ID.
	 * @return array Tag groups, or an empty array when the form is inaccessible.
	 */
	public static function builder_merge_tag_groups( $form_id ) {
		$form_id = absint( $form_id );
		if ( ! $form_id || ! function_exists( 'wpcf7_contact_form' ) ) {
			return array();
		}

		$contact_form = wpcf7_contact_form( $form_id );
		if ( ! $contact_form || ! current_user_can( 'wpcf7_edit_contact_form', $form_id ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Registered by Contact Form 7.
			return array();
		}

		$field_tags = array();
		$seen       = array();
		foreach ( $contact_form->scan_form_tags() as $form_tag ) {
			$field_name = isset( $form_tag->name ) ? (string) $form_tag->name : '';
			if ( '' === $field_name || ! preg_match( '/^[a-zA-Z_][0-9a-zA-Z:._-]*$/', $field_name ) || isset( $seen[ $field_name ] ) ) {
				continue;
			}

			$seen[ $field_name ] = true;
			$tag_type            = isset( $form_tag->basetype ) ? ' (' . $form_tag->basetype . ')' : '';
			$field_tags[]        = array( '[' . $field_name . ']', $field_name . $tag_type );
		}

		$groups = array();
		if ( $field_tags ) {
			$groups[] = array(
				'group' => __( 'Contact Form 7 fields', 'easy-email-builder-lite' ),
				'tags'  => $field_tags,
			);
		}

		return $groups;
	}

	/**
	 * Persist the selected template after CF7 has created or updated its form post.
	 *
	 * @param WPCF7_ContactForm $contact_form The saved form.
	 * @return void
	 */
	public function save_template_assignment( $contact_form ) {
		if ( ! is_admin() || ! $contact_form instanceof WPCF7_ContactForm || ! $contact_form->id() || ! isset( $_POST['eeblite_cf7_template_id'], $_POST['_wpnonce'] ) ) {
			return;
		}

		$form_id  = $contact_form->id();
		$nonce_id = isset( $_POST['post_ID'] ) ? absint( wp_unslash( $_POST['post_ID'] ) ) : -1;
		$nonce    = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'wpcf7-save-contact-form_' . $nonce_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- Registered by Contact Form 7.
		if ( ! current_user_can( 'wpcf7_edit_contact_form', $form_id ) ) {
			return;
		}

		$template_id = absint( wp_unslash( $_POST['eeblite_cf7_template_id'] ) );
		if ( self::is_published_template( $template_id ) ) {
			update_post_meta( $form_id, self::META_KEY, $template_id );
		} else {
			delete_post_meta( $form_id, self::META_KEY );
		}

		$mail_2          = $contact_form->prop( 'mail_2' );
		$mail_2_enabled  = is_array( $mail_2 ) && ! empty( $mail_2['active'] );
		$mail_2_template = isset( $_POST['eeblite_cf7_mail2_template_id'] ) ? absint( wp_unslash( $_POST['eeblite_cf7_mail2_template_id'] ) ) : 0;

		if ( $mail_2_enabled && self::is_published_template( $mail_2_template ) ) {
			update_post_meta( $form_id, self::MAIL_2_META_KEY, $mail_2_template );
		} else {
			delete_post_meta( $form_id, self::MAIL_2_META_KEY );
		}
	}

	/**
	 * Assign a freshly created template to a form's Mail or Mail (2) slot.
	 *
	 * Used when the builder is opened from the Contact Form 7 editor and the
	 * author creates a brand-new template there. Unlike the editor save flow,
	 * the form post is not being saved, so the assignment is validated and
	 * written directly to post meta.
	 *
	 * @param int    $form_id     Contact Form 7 form post ID.
	 * @param string $mail_type   Either 'mail' or 'mail_2'.
	 * @param int    $template_id Newly created template post ID.
	 * @return bool True when the assignment was stored.
	 */
	public static function assign_template( $form_id, $mail_type, $template_id ) {
		$form_id     = absint( $form_id );
		$template_id = absint( $template_id );
		$mail_type   = 'mail_2' === $mail_type ? 'mail_2' : 'mail';

		if ( ! $form_id || ! $template_id || ! function_exists( 'wpcf7_contact_form' ) ) {
			return false;
		}

		$contact_form = wpcf7_contact_form( $form_id );
		if ( ! $contact_form ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- Registered by Contact Form 7.
		if ( ! current_user_can( 'wpcf7_edit_contact_form', $form_id ) ) {
			return false;
		}

		if ( ! self::is_published_template( $template_id ) ) {
			return false;
		}

		if ( 'mail_2' === $mail_type ) {
			$mail_2         = $contact_form->prop( 'mail_2' );
			$mail_2_enabled = is_array( $mail_2 ) && ! empty( $mail_2['active'] );
			if ( ! $mail_2_enabled ) {
				return false;
			}
			$meta_key = self::MAIL_2_META_KEY;
		} else {
			$meta_key = self::META_KEY;
		}

		update_post_meta( $form_id, $meta_key, $template_id );

		return true;
	}

	/**
	 * Prints the JavaScript used to manage email template links in the Contact Form 7 editor.
	 *
	 * Updates the template action buttons when the selected email template
	 * changes, allowing users to create a new template or edit an existing one.
	 * Loads the script only on Contact Form 7 admin screens.
	 *
	 * @return void
	 */
	public function enqueue_editor_script() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin page routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! in_array( $page, array( 'wpcf7', 'wpcf7-new' ), true ) ) {
			return;
		}
		wp_enqueue_script( 'eeblite-template-picker', EEBLITE_PLUGIN_URL . 'assets/js/admin-template-picker.js', array(), EEBLITE_VERSION, true );
	}

	/**
	 * Replace the selected form's outgoing body with rendered template HTML.
	 *
	 * @param array             $components Composed email components.
	 * @param WPCF7_ContactForm $contact_form The form being submitted.
	 * @param WPCF7_Mail        $mail CF7's current mail instance.
	 * @return array
	 */
	public function replace_mail_body( $components, $contact_form, $mail ) {
		if ( ! is_array( $components ) || empty( $components['body'] ) || ! $contact_form instanceof WPCF7_ContactForm || ! is_object( $mail ) || ! is_callable( array( $mail, 'replace_tags' ) ) || ! self::is_enabled() ) {
			return $components;
		}

		$mail_name = is_callable( array( $mail, 'name' ) ) ? $mail->name() : 'mail';
		$meta_key  = 'mail_2' === $mail_name ? self::MAIL_2_META_KEY : self::META_KEY;

		$template_id = self::get_selected_template_id( $contact_form, $meta_key );
		if ( ! $template_id ) {
			return $components;
		}

		$html = EEBLite_Renderer::render_by_id( $template_id );
		if ( is_wp_error( $html ) || '' === trim( (string) $html ) ) {
			return $components;
		}

		$html = self::replace_attribute_tags( $html, $mail );

		// Contact Form 7 leaves line breaks in a message as they are; HTML email needs <br>.
		$line_breaks = function ( $replaced, $submitted, $is_html ) {
			return $is_html && is_string( $replaced ) && ! preg_match( '/<(?:br|p|div|table)\b/i', $replaced ) ? nl2br( trim( $replaced ), false ) : $replaced;
		};
		add_filter( 'wpcf7_mail_tag_replaced', $line_breaks, 99, 3 );
		$components['body'] = $mail->replace_tags( $html, array( 'html' => true ) );
		remove_filter( 'wpcf7_mail_tag_replaced', $line_breaks, 99 );

		$components['additional_headers'] = self::html_content_type_header(
			isset( $components['additional_headers'] ) ? $components['additional_headers'] : '',
			self::mail_uses_html( $contact_form, $mail )
		);

		return $components;
	}

	/**
	 * Fills in mail-tags used inside links and other attributes.
	 *
	 * Text replacement would leave spaces and line breaks in an address, so values
	 * placed inside a URL are encoded, and values in alt or title are escaped.
	 *
	 * @param string $html Rendered email.
	 * @param object $mail Contact Form 7 mail object.
	 * @return string
	 */
	private static function replace_attribute_tags( $html, $mail ) {
		$tag    = '/\[[a-zA-Z_][0-9a-zA-Z:._-]*\]/';
		$result = preg_replace_callback(
			'/(\s)(href|src|alt|title|background)="([^"]*\[[a-zA-Z_][^"]*)"/i',
			function ( $m ) use ( $mail, $tag ) {
				$is_url = in_array( strtolower( $m[2] ), array( 'href', 'src', 'background' ), true );
				$value  = preg_replace_callback(
					$tag,
					function ( $t ) use ( $mail, $m, $is_url ) {
						$plain = trim( (string) $mail->replace_tags( $t[0], array( 'html' => false ) ) );
						if ( $plain === $t[0] ) {
							return $t[0]; // Not one of this form's tags.
						}
						if ( ! $is_url ) {
							return esc_attr( preg_replace( '/\s+/', ' ', $plain ) );
						}
						if ( 0 === strpos( $m[3], $t[0] ) ) {
							return esc_url( $plain );
						}
						if ( 0 === stripos( $m[3], 'tel:' ) ) {
							return preg_replace( '/[^0-9+]/', '', $plain );
						}
						return str_replace( '%40', '@', rawurlencode( $plain ) );
					},
					$m[3]
				);
				return $m[1] . $m[2] . '="' . $value . '"';
			},
			$html
		);
		return null === $result ? $html : $result;
	}

	/**
	 * Whether this email's normal CF7 configuration already supplies HTML content type.
	 *
	 * @param WPCF7_ContactForm $contact_form The form being submitted.
	 * @param WPCF7_Mail        $mail CF7's current mail instance.
	 * @return bool
	 */
	private static function mail_uses_html( $contact_form, $mail ) {
		$name     = is_callable( array( $mail, 'get_template_name' ) ) ? $mail->get_template_name() : 'mail';
		$template = $contact_form->prop( $name );

		return is_array( $template ) && ! empty( $template['use_html'] );
	}

	/**
	 * Ensure HTML output without duplicating a configured Content-Type header.
	 *
	 * @param string $headers Existing additional headers.
	 * @param bool   $already_html Whether CF7 already sets an HTML content type.
	 * @return string
	 */
	private static function html_content_type_header( $headers, $already_html ) {
		$headers     = (string) $headers;
		$html_header = 'Content-Type: text/html; charset=UTF-8';

		if ( preg_match( '/^Content-Type\s*:/im', $headers ) ) {
			return preg_replace( '/^Content-Type\s*:\s*[^\r\n]*/im', $html_header, $headers );
		}

		if ( $already_html ) {
			return $headers;
		}

		return '' !== trim( $headers ) ? rtrim( $headers ) . "\n" . $html_header : $html_header;
	}

	/**
	 * Resolve a saved assignment, returning 0 for missing, draft, or trashed templates.
	 *
	 * @param WPCF7_ContactForm $contact_form The form to look up.
	 * @param string            $meta_key     Post meta key holding the template ID.
	 * @return int
	 */
	public static function get_selected_template_id( $contact_form, $meta_key = '' ) {
		if ( ! $contact_form instanceof WPCF7_ContactForm || ! $contact_form->id() ) {
			return 0;
		}

		$meta_key    = $meta_key ? $meta_key : self::META_KEY;
		$template_id = absint( get_post_meta( $contact_form->id(), $meta_key, true ) );

		return self::is_published_template( $template_id ) ? $template_id : 0;
	}

	/**
	 * Determines whether the Contact Form 7 integration is enabled.
	 *
	 * Retrieves the email settings and checks the integration status.
	 *
	 * @return bool True if the integration is enabled; otherwise, false.
	 */
	private static function is_enabled() {
		$settings = EEBLite_Email_Settings::get_settings();

		return ! empty( $settings['cf7_enabled'] );
	}

	/**
	 * Whether an id still points at a published email template.
	 *
	 * @param int $template_id Candidate template id.
	 * @return bool
	 */
	private static function is_published_template( $template_id ) {
		if ( ! $template_id ) {
			return false;
		}

		$post = get_post( $template_id );

		return $post && EEBLITE_POST_TYPE === $post->post_type && 'publish' === $post->post_status;
	}
}
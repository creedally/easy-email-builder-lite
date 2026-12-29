<?php
/**
 * Creates the 3 default account-email templates (same design, different content)
 * and maps them to the WordPress emails in "Email Templates → Settings".
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates the default WordPress email templates and selects them in Settings, turned off.
 */
class EEBLite_Default_Templates {

	/**
	 * Option key used to track whether the default templates have been created.
	 *
	 * @var string
	 */
	const DONE_OPTION = 'eeblite_default_templates_created';

	/**
	 * Initializes the default template creation hook.
	 *
	 * Runs the template setup after the admin initialization process.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'maybe_create' ), 30 );
	}

	/**
	 * Creates default email templates when setup requirements are met.
	 *
	 * Runs for an administrator after the email template post type is
	 * registered. Preserves valid template assignments, recreates missing
	 * default templates, updates the email settings, and records that the
	 * setup process has completed.
	 *
	 * @return void
	 */
	public function maybe_create() {
		if ( ! current_user_can( 'manage_options' ) || ! post_type_exists( EEBLITE_POST_TYPE ) ) {
			return;
		}

		// Default account-email templates are a one-time setup operation.
		// Do not recreate templates that an administrator has intentionally deleted.
		if ( get_option( self::DONE_OPTION ) ) {
			return;
		}

		$settings = EEBLite_Email_Settings::get_settings();
		$defs     = self::definitions();
		$changed  = false;
		$complete = true;

		foreach ( $defs as $source => $def ) {
			$template_id = ! empty( $settings['wordpress'][ $source . '_id' ] ) ? absint( $settings['wordpress'][ $source . '_id' ] ) : 0;
			if ( $template_id && EEBLITE_POST_TYPE === get_post_type( $template_id ) && 'publish' === get_post_status( $template_id ) ) {
				continue;
			}

			$template_id = self::create_template( $def['title'], $def['blocks'] );
			if ( ! $template_id ) {
				$complete = false;
				continue;
			}

			$settings['wordpress'][ $source ]         = 0; // The site owner turns it on in Settings.
			$settings['wordpress'][ $source . '_id' ] = $template_id;
			$changed                                  = true;
		}

		if ( $changed ) {
			$settings['wordpress_enabled'] = 1;
			update_option( EEBLite_Email_Settings::OPTION_KEY, $settings );
		}

		// Mark setup complete only after every default template exists.
		// Once marked, deleting a default template will not trigger recreation.
		if ( $complete ) {
			update_option( self::DONE_OPTION, 1 );
		}
	}
	/**
	 * Creates a published email template from the supplied block definitions.
	 *
	 * Sanitizes the template data, inserts the template as a custom post type,
	 * assigns it to the Account Emails category, and returns its post ID.
	 *
	 * @param string $title  Email template title.
	 * @param array  $blocks Email template block definitions.
	 * @return int Created template post ID, or 0 on failure.
	 */
	private static function create_template( $title, $blocks ) {
		$data = EEBLite_Sanitizer::template_data(
			array(
				'mode'   => 'blocks',
				'blocks' => $blocks,
				'design' => array(
					'width' => 600,
					'font'  => 'Arial, Helvetica, sans-serif',
					'bg'    => '#F0F2F5',
				),
			)
		);
		if ( is_wp_error( $data ) ) {
			return 0;
		}

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => EEBLITE_POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_content' => wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				)
			),
			true
		);
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return 0;
		}

		wp_set_object_terms( $post_id, array( __( 'Account Emails', 'easy-email-builder-lite' ) ), EEBLITE_TAXONOMY );

		return (int) $post_id;
	}

	/**
	 * Creates a block definition with a unique identifier.
	 *
	 * Generates a block ID and combines it with the specified block type
	 * and properties for use in an email template.
	 *
	 * @param string $type  Block type.
	 * @param array  $props Block properties.
	 * @return array Block definition containing its ID, type, and properties.
	 */
	private static function block( $type, $props ) {
		static $n = 0;
		return array(
			'id'    => 'ebdef-' . ( ++$n ) . '-' . wp_generate_password( 5, false, false ),
			'type'  => $type,
			'props' => $props,
		);
	}

	/**
	 * Builds the shared layout for the default WordPress email templates.
	 *
	 * Uses the configured branding settings to create a consistent header,
	 * heading, message, action button, divider, and footer. The email-specific
	 * heading, message, and button content are supplied through the arguments.
	 *
	 * @param string $heading     Email heading text.
	 * @param string $text        Email message content.
	 * @param string $button_text Action button label.
	 * @param string $button_link Action button URL.
	 * @return array Email template block definitions.
	 */
	private static function layout( $heading, $text, $button_text, $button_link ) {
		$brand    = EEBLite_Branding::get_branding();
		$accent   = ! empty( $brand['button_bg'] ) ? $brand['button_bg'] : '#0E7C66';
		$has_logo = ! empty( $brand['brand_logo'] );

		return array(
			self::block(
				'header',
				array(
					'text'       => $brand['brand_name'],
					'bg'         => $brand['header_bg'],
					'color'      => $brand['header_color'],
					'fontSize'   => 22,
					'align'      => 'center',
					'padY'       => 28,
					'layout'     => $has_logo ? 'logo_text' : 'text_only',
					'logo'       => $has_logo ? $brand['brand_logo'] : '',
					'logoHeight' => 40,
				)
			),
			self::block(
				'heading',
				array(
					'text'     => $heading,
					'color'    => '#171B21',
					'fontSize' => 26,
					'align'    => 'left',
					'bold'     => true,
					'padY'     => 28,
				)
			),
			self::block(
				'text',
				array(
					'text'       => $text,
					'color'      => '#3A4048',
					'fontSize'   => 15,
					'align'      => 'left',
					'padY'       => 10,
					'lineHeight' => 1.6,
				)
			),
			self::block(
				'button',
				array(
					'text'     => $button_text,
					'link'     => $button_link,
					'bg'       => $accent,
					'color'    => $brand['button_color'],
					'align'    => 'left',
					'radius'   => 6,
					'padY'     => 24,
					'fontSize' => 15,
				)
			),
			self::block(
				'divider',
				array(
					'color'     => '#E2E5EA',
					'thickness' => 1,
					'padY'      => 8,
				)
			),
			self::block(
				'footer',
				array(
					'text'     => __( 'This is an automatic email from {{site.name}}.', 'easy-email-builder-lite' ),
					'unsub'    => __( 'Visit {{site.name}}', 'easy-email-builder-lite' ),
					'unsubUrl' => '{{site.url}}',
					'color'    => $brand['footer_color'],
					'bg'       => $brand['footer_bg'],
					'fontSize' => 12,
					'padY'     => 24,
				)
			),
		);
	}

	/**
	 * Defines the default WordPress account email templates.
	 *
	 * Provides the titles and shared-layout block definitions for new user
	 * registration, password reset requests, and password change notifications.
	 * Each template uses the same branding and layout while retaining its
	 * own message content, button label, and destination URL.
	 *
	 * @return array Default email template definitions keyed by template type.
	 */
	private static function definitions() {
		return array(
			'new_user_registration'       => array(
				'title'  => __( 'New User Registration', 'easy-email-builder-lite' ),
				'blocks' => self::layout(
					__( 'Welcome to {{site.name}}, {{user.first_name|there}}!', 'easy-email-builder-lite' ),
					__( "Your account has been created.\n\n**Name:** {{user.user_name}}\n**Email:** {{user.email}}\n\nClick the button below to set your password and log in.", 'easy-email-builder-lite' ),
					__( 'Set your password', 'easy-email-builder-lite' ),
					'{{user.reset_password_link}}'
				),
			),
			'new_user_registration_admin' => array(
				'title'  => __( 'New User Registration (Admin)', 'easy-email-builder-lite' ),
				'blocks' => self::layout(
					__( 'New user registration', 'easy-email-builder-lite' ),
					__( "A new user has registered on {{site.name}}.\n\n**Name:** {{user.user_name}}\n**Email:** {{user.email}}", 'easy-email-builder-lite' ),
					__( 'View users', 'easy-email-builder-lite' ),
					admin_url( 'users.php' )
				),
			),
			'password_reset'              => array(
				'title'  => __( 'Password Reset Request', 'easy-email-builder-lite' ),
				'blocks' => self::layout(
					__( 'Reset your password', 'easy-email-builder-lite' ),
					__( "Hi {{user.first_name|there}},\n\nWe received a request to reset the password for your {{site.name}} account. Click the button below to choose a new password.\n\nIf you did not ask for this, you can safely ignore this email.", 'easy-email-builder-lite' ),
					__( 'Reset password', 'easy-email-builder-lite' ),
					'{{user.reset_password_link}}'
				),
			),
			'password_changed'            => array(
				'title'  => __( 'Password Changed', 'easy-email-builder-lite' ),
				'blocks' => self::layout(
					__( 'Your password was changed', 'easy-email-builder-lite' ),
					__( "Hi {{user.first_name|there}},\n\nThis is a confirmation that the password for **{{user.email}}** on {{site.name}} was just changed.\n\nIf you did not make this change, please reset your password right away.", 'easy-email-builder-lite' ),
					__( 'Reset password', 'easy-email-builder-lite' ),
					'{{user.lostpassword_url}}'
				),
			),
		);
	}
}

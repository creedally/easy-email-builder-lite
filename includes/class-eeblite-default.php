<?php
/**
 * Send-time wiring for the "Email Templates → Settings" screen: swaps
 * WordPress' transactional emails for the templates mapped onto them.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applies the email template assignments configured in Email Templates → Settings.
 *
 * Registers filters for supported WordPress transactional emails and replaces
 * their default message content with rendered Easy Email Builder Lite templates
 * when the relevant settings and template assignments are valid.
 *
 * The original email data is preserved when custom rendering is disabled or
 * fails, ensuring that WordPress can continue using its default email content.
 * Successfully rendered templates are sent as HTML emails.
 *
 * @package EEBLite_Plugin
 */
class EEBLite_Default {

	/**
	 * HTML email content type header.
	 *
	 * @var string
	 */
	const HTML_CONTENT_TYPE = 'Content-Type: text/html; charset=UTF-8';

	/**
	 * Password reset keys generated during this request, by user login.
	 *
	 * WordPress stores only a hash of each key and does not pass the key to
	 * the new-user email filter, so it is remembered when it is generated.
	 *
	 * @var array<string, string>
	 */
	private static $reset_keys = array();

	/**
	 * Registers filters for supported WordPress transactional emails.
	 *
	 * Hooks into user registration, password reset, password change, and email
	 * change notifications to apply the configured email templates.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'retrieve_password_key', array( $this, 'remember_reset_key' ), 10, 2 );
		add_filter( 'wp_new_user_notification_email', array( $this, 'filter_new_user_notification' ), 10, 2 );
		add_filter( 'wp_new_user_notification_email_admin', array( $this, 'filter_new_user_notification_admin' ), 10, 2 );
		add_filter( 'retrieve_password_notification_email', array( $this, 'filter_retrieve_password' ), 10, 4 );
		add_filter( 'password_change_email', array( $this, 'filter_password_change' ), 10, 3 );
		add_filter( 'email_change_email', array( $this, 'filter_password_change' ), 10, 3 );
		add_filter( 'wp_password_change_notification_email', array( $this, 'filter_password_change_notification' ), 10, 2 );
	}

	/**
	 * Remember a password reset key as WordPress generates it.
	 *
	 * @param string $user_login Username the key belongs to.
	 * @param string $key        Plain-text reset key.
	 * @return void
	 */
	public function remember_reset_key( $user_login, $key ) {
		self::$reset_keys[ (string) $user_login ] = (string) $key;
	}

	/**
	 * Email sent to the new user when they register.
	 *
	 * @param array   $email_data { to, subject, message, headers, attachments }.
	 * @param WP_User $user       The new user.
	 * @return array
	 */
	public function filter_new_user_notification( $email_data, $user ) {
		if ( ! $user instanceof WP_User ) {
			return $email_data;
		}

		$key = isset( self::$reset_keys[ $user->user_login ] ) ? self::$reset_keys[ $user->user_login ] : '';

		return $this->maybe_replace_message( $email_data, 'new_user_registration', $this->build_user_context( $user, $key ) );
	}

	/**
	 * Email sent to the site admin when a new user registers.
	 *
	 * The {{user.*}} tags describe the new user. No reset key is passed, so
	 * the admin never receives a link that sets the user's password.
	 *
	 * @param array   $email_data { to, subject, message, headers }.
	 * @param WP_User $user       The new user.
	 * @return array
	 */
	public function filter_new_user_notification_admin( $email_data, $user ) {
		if ( ! $user instanceof WP_User ) {
			return $email_data;
		}

		return $this->maybe_replace_message( $email_data, 'new_user_registration_admin', $this->build_user_context( $user ) );
	}

	/**
	 * Email sent when a user requests a password reset.
	 *
	 * Core passes `null` as the first argument on the first run and only
	 * builds its own defaults when the filtered value is still not an array,
	 * so an untouched `$email_data` here is meaningful: return it as-is.
	 *
	 * @param array   $email_data { to, subject, message, headers }.
	 * @param string  $key        The password reset key generated for this send.
	 * @param string  $user_login The requested username.
	 * @param WP_User $user       The resolved user.
	 * @return array|mixed
	 */
	public function filter_retrieve_password( $email_data, $key, $user_login, $user ) {
		if ( ! $user instanceof WP_User ) {
			return $email_data;
		}

		return $this->maybe_replace_message( $email_data, 'password_reset', $this->build_user_context( $user, $key ) );
	}

	/**
	 * Replace the WordPress password-change email with the selected template.
	 *
	 * @param array $email_data Core email data.
	 * @param array $user       Original user data.
	 * @param array $userdata   Updated user data.
	 * @return array
	 */
	public function filter_password_change( $email_data, $user, $userdata ) {
		if ( ! is_array( $email_data ) ) {
			return $email_data;
		}

		$user_id = 0;

		if ( is_array( $userdata ) && ! empty( $userdata['ID'] ) ) {
			$user_id = absint( $userdata['ID'] );
		} elseif ( is_array( $user ) && ! empty( $user['ID'] ) ) {
			$user_id = absint( $user['ID'] );
		}

		if ( ! $user_id ) {
			return $email_data;
		}

		$recipient_user = get_userdata( $user_id );

		if ( ! $recipient_user instanceof WP_User ) {
			return $email_data;
		}

		return $this->maybe_replace_message( $email_data, 'password_changed', $this->build_user_context( $recipient_user ) );
	}

	/**
	 * "Password changed" notice to the site admin when a user changes their
	 * own password — again the same mapped event.
	 *
	 * @param array   $email_data { to, subject, message, headers }.
	 * @param WP_User $user       The user whose password changed.
	 * @return array
	 */
	public function filter_password_change_notification( $email_data, $user ) {
		if ( ! $user instanceof WP_User ) {
			return $email_data;
		}

		return $this->maybe_replace_message( $email_data, 'password_changed', $this->build_user_context( $user ) );
	}


	/**
	 * Swap a transactional email's body for its mapped template, when one is
	 * mapped and renderable.
	 *
	 * @param array  $email_data Core's email array.
	 * @param string $source     Source slug from EEBLite_Email_Settings::sources().
	 * @param array  $context    Nested merge-tag context for the recipient.
	 * @return array|mixed The filtered email array, or $email_data unchanged.
	 */
	private function maybe_replace_message( $email_data, $source, $context ) {
		if ( ! is_array( $email_data ) || empty( $email_data['message'] ) ) {
			return $email_data;
		}

		$template_id = self::template_for_source( $source );

		if ( ! $template_id ) {
			return $email_data;
		}

		$html = EEBLite_Renderer::render_by_id( $template_id, $context );

		if ( is_wp_error( $html ) || '' === trim( (string) $html ) ) {
			return $email_data;
		}

		$email_data['message'] = $html;
		$email_data['headers'] = self::add_html_content_type( $email_data );

		return $email_data;
	}

	/**
	 * The template mapped to a source, or 0 when it should not be used.
	 *
	 * Checks the platform master toggle, the per-email toggle and the assigned
	 * template id — all three must be on. EEBLite_Email_Settings::sanitize()
	 * already drops ids that no longer resolve to a published template.
	 *
	 * @param string $source Source slug from EEBLite_Email_Settings::sources().
	 * @return int Post ID, or 0.
	 */
	public static function template_for_source( $source ) {
		$settings = EEBLite_Email_Settings::get_settings();

		if ( empty( $settings['wordpress_enabled'] ) ) {
			return 0;
		}

		if ( empty( $settings['wordpress'][ $source ] ) ) {
			return 0;
		}

		return isset( $settings['wordpress'][ $source . '_id' ] ) ? absint( $settings['wordpress'][ $source . '_id' ] ) : 0;
	}

	/**
	 * Append the HTML Content-Type to core's headers without duplicating it.
	 *
	 * These filters provide `headers` as a string in some core paths and as an
	 * array in others, so both are handled.
	 *
	 * @param array $email_data Core's email array.
	 * @return string|array The headers, in the shape they arrived in.
	 */
	private static function add_html_content_type( $email_data ) {
		$headers = isset( $email_data['headers'] ) ? $email_data['headers'] : '';

		if ( is_array( $headers ) ) {
			foreach ( $headers as $header ) {
				if ( is_string( $header ) && stripos( $header, 'content-type:' ) === 0 ) {
					return $headers;
				}
			}
			$headers[] = self::HTML_CONTENT_TYPE;
			return $headers;
		}

		$headers = (string) $headers;

		if ( stripos( $headers, 'content-type:' ) !== false ) {
			return $headers;
		}

		return '' !== trim( $headers ) ? $headers . "\r\n" . self::HTML_CONTENT_TYPE : self::HTML_CONTENT_TYPE;
	}

	/**
	 * {{user.*}} context for the account that receives the email.
	 *
	 * Built from the recipient (never the logged-in user), plus a real reset
	 * link for the password-reset and new-user emails — core has already
	 * generated the key for this send at that point, so `get_password_reset_key()` must not run
	 * again (it would rotate `user_activation_key` and invalidate the link in
	 * the very email being sent).
	 *
	 * @param WP_User $user Recipient.
	 * @param string  $key  Password reset key generated for this send, if any.
	 * @return array Nested context for the user group.
	 */
	private function build_user_context( $user, $key = '' ) {
		$context = EEBLite_Merge_Tags::build_user_context( $user );

		if ( '' === (string) $key ) {
			return $context;
		}

		$locale = get_user_locale( $user );

		$context['user']['reset_password_link'] = add_query_arg(
			array(
				'action'  => 'rp',
				'key'     => rawurlencode( $key ),
				'login'   => rawurlencode( $user->user_login ),
				'wp_lang' => rawurlencode( $locale ),
			),
			network_site_url( 'wp-login.php', 'login' )
		);

		return $context;
	}
}

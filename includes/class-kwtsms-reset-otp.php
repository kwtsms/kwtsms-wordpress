<?php
/**
 * Password Reset via OTP.
 *
 * Text uses plain ASCII punctuation.
 *
 * Replaces (or supplements) the default WordPress email-based password reset
 * with an SMS OTP verification step.
 *
 * Flow:
 *   1. User visits /wp-login.php?action=lostpassword.
 *   2. lostpassword_post: we intercept, look up user by login/email/phone,
 *      generate OTP, send SMS, store partial reset session, redirect to OTP page.
 *   3. OTP entry page (action=kwtsms_reset_otp): user enters code.
 *   4. On valid OTP: generate WP reset key, redirect to standard rp page.
 *   5. User sets new password via standard WP reset flow.
 *
 * Fallback: if user has no phone on file and email reset is not disabled,
 * fall back to the default WP email reset flow.
 *
 * @package KwtSMS_OTP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KwtSMS_Reset_OTP
 */
class KwtSMS_Reset_OTP {

	/**
	 * Plugin manager.
	 *
	 * @var KwtSMS_Plugin
	 */
	private $plugin;

	/**
	 * Transient key prefix for reset sessions.
	 *
	 * @var string
	 */
	const RESET_TRANSIENT_PREFIX = 'kwtsms_reset_session_';

	/**
	 * Cookie name for reset session.
	 *
	 * @var string
	 */
	private $cookie_name;

	/**
	 * Constructor.
	 *
	 * @param KwtSMS_Plugin $plugin Plugin manager.
	 */
	public function __construct( KwtSMS_Plugin $plugin ) {
		$this->plugin      = $plugin;
		$this->cookie_name = 'kwtsms_reset_' . COOKIEHASH;

		add_action( 'login_form_lostpassword', array( $this, 'watch_lost_password_form' ) );
		add_action( 'login_init', array( $this, 'handle_reset_otp_action' ) );

		// Register custom login action so wp-login.php preserves the global $action.
		add_filter( 'login_form_kwtsms_reset_otp', '__return_true' );
	}

	/**
	 * Attach to core's lost-password hooks, only on the wp-login.php form.
	 */
	public function watch_lost_password_form() {
		add_filter( 'lostpassword_user_data', array( $this, 'find_user_by_phone' ) );
		// Late, so checks added by other plugins (CAPTCHA and similar) have already run.
		add_filter( 'lostpassword_errors', array( $this, 'maybe_send_reset_otp' ), 999, 2 );
		add_filter( 'login_message', array( $this, 'add_sms_note' ) );
	}

	/**
	 * Let the form accept a phone number as well as a username or email.
	 *
	 * @param WP_User|false $user_data User found by core.
	 * @return WP_User|false
	 */
	public function find_user_by_phone( $user_data ) {
		return $user_data ? $user_data : $this->resolve_user( $this->posted_login() );
	}

	/**
	 * Send the reset code by SMS in place of the email.
	 *
	 * Returns the errors untouched when core should carry on (other checks failed, no phone, or the SMS
	 * was refused). Otherwise redirects to the code page and stops. An unknown account gets the same page.
	 *
	 * @param WP_Error      $errors    Errors collected by core and other plugins.
	 * @param WP_User|false $user_data User found, or false.
	 * @return WP_Error
	 */
	public function maybe_send_reset_otp( $errors, $user_data ) {
		// 'invalid_email' is core's "no such account", answered below like any other account.
		if ( array_diff( $errors->get_error_codes(), array( 'invalid_email' ) ) ) {
			return $errors;
		}
		$input = $this->posted_login();
		if ( '' === $input ) {
			return $errors;
		}

		if ( $user_data instanceof WP_User ) {
			$phone = (string) get_user_meta( $user_data->ID, 'kwtsms_phone', true );
			if ( '' === $phone ) {
				$this->plugin->api->write_debug_log( 'reset_otp', 'Falling back to email reset for user #' . $user_data->ID . ': no phone number on file' );
				return $errors;
			}
			// Same check as wp_is_password_reset_allowed_for_user(), which needs WordPress 6.3.
			$allowed = ! ( is_multisite() && is_user_spammy( $user_data ) );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
			if ( true !== apply_filters( 'allow_password_reset', $allowed, $user_data->ID ) ) {
				return $errors;
			}
			$user_id = $user_data->ID;
		} else {
			$normalized = KwtSMS_API::normalize_phone( KwtSMS_API::prepend_country_code_if_local( $input, KwtSMS_API::get_default_dial_code() ) );
			$phone      = preg_match( '/^[\s+()\-.\/\p{Nd}]+$/u', $input ) && ! is_wp_error( $normalized ) ? $normalized : strtolower( $input );
			$user_id    = 0;
		}

		// Rate-limit checks: per-phone, per-IP, per-account.
		if ( $this->plugin->otp->is_rate_limited( $phone, 'reset', $user_id )
			|| $this->plugin->otp->is_ip_rate_limited( 'reset', $user_id, $phone )
			|| $this->plugin->otp->is_user_rate_limited( $user_id, 'reset', $phone ) ) {
			$errors->remove( 'invalid_email' );
			$errors->add( 'kwtsms_rate_limited', __( 'Too many requests. Please wait a few minutes before trying again.', 'kwtsms' ) );
			return $errors;
		}

		$client_ip   = $this->plugin->otp->get_client_ip();
		$blocklisted = '' !== $client_ip && $this->plugin->otp->is_ip_blocklisted( $client_ip );
		if ( $blocklisted ) {
			$this->plugin->api->write_debug_log( 'reset_otp', 'Blocklisted IP attempted OTP: ' . $client_ip );
		}

		// No account, blocked phone or blocked IP: same page, no SMS.
		if ( ! $user_id || $blocklisted || $this->plugin->otp->is_phone_blocked( $phone ) ) {
			$this->plugin->otp->pause_like_send();
			$this->start_reset_session( 0, $phone );
		}

		// Send SMS only if outside the send-cooldown (prevents double-send on double-click/race).
		// Cooldown is set BEFORE sending so concurrent requests see the lock immediately.
		if ( ! $this->plugin->otp->is_send_cooldown_active( $user_id, 'reset' ) ) {
			$this->plugin->otp->set_send_cooldown( $user_id, 'reset' );

			$otp_code = $this->plugin->otp->generate( $user_id, 'reset' );
			$message  = $this->plugin->otp->build_message( $otp_code, 'reset_otp' );
			$started  = microtime( true );
			$result   = $this->plugin->api->send(
				$phone,
				$this->plugin->settings->get( 'gateway.sender_id', '' ),
				$message,
				'reset'
			);
			$this->plugin->otp->note_send_duration( microtime( true ) - $started );

			if ( is_wp_error( $result ) ) {
				$this->plugin->api->write_debug_log( 'reset_otp', 'SMS failed for user ' . $user_id . ': ' . $result->get_error_message() );
				$outcome = KwtSMS_API::send_outcome( $result );
				if ( 'unknown' !== $outcome ) {
					$this->plugin->otp->clear_send_cooldown( $user_id, 'reset' );
				}
				// Refused or not configured: fall back to email reset. Otherwise the code page, with Resend.
				if ( 'unknown' !== $outcome && 'wait' !== $outcome ) {
					return $errors;
				}
			}
		}

		$this->start_reset_session( $user_id, $phone );
		return $errors;
	}

	/**
	 * Open a reset session and go to the code page. Never returns.
	 *
	 * @param int    $user_id User ID, or 0 for a session no code can complete.
	 * @param string $phone   Phone number, or the typed text for an unknown account.
	 */
	private function start_reset_session( $user_id, $phone ) {
		$token   = wp_generate_password( 40, false );
		$session = array(
			'user_id' => $user_id,
			'phone'   => $phone,
		);
		if ( ! $user_id ) {
			// A code slot nobody receives, so wrong codes and resend behave as usual.
			$session['otp_id'] = 'rst_' . $token;
			$this->plugin->otp->generate( $session['otp_id'], 'reset' );
		}
		set_transient( self::RESET_TRANSIENT_PREFIX . $token, $session, 15 * MINUTE_IN_SECONDS );
		$this->set_reset_cookie( $token );

		wp_safe_redirect(
			add_query_arg( 'action', 'kwtsms_reset_otp', wp_login_url() )
		);
		exit;
	}

	/**
	 * The username, email or phone typed in the lost-password form.
	 *
	 * @return string
	 */
	private function posted_login() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- core's lost-password form has no nonce.
		return sanitize_text_field( wp_unslash( $_POST['user_login'] ?? '' ) );
	}

	/**
	 * Add a note about SMS OTP above the lost-password form.
	 *
	 * @param string $message Core's notice HTML.
	 * @return string
	 */
	public function add_sms_note( $message ) {
		return $message . sprintf(
			'<p class="message">%s</p>',
			esc_html__( 'If your account has a phone number registered, an OTP will be sent instead of an email reset link.', 'kwtsms' )
		);
	}

	/**
	 * Handle the kwtsms_reset_otp action on wp-login.php.
	 *
	 * Fires on `login_init`. If action matches, handles GET (render) and POST (verify).
	 */
	public function handle_reset_otp_action() {
		// WordPress sets the global $action variable in wp-login.php before login_init fires.
		// Reading it directly avoids filter_input() which the WP.org scanner flags.
		global $action;
		$kwtsms_action = ! empty( $action ) ? $action : 'login';

		if ( 'kwtsms_reset_otp' !== $kwtsms_action ) {
			return;
		}

		if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			$this->handle_reset_otp_submission();
		}

		$this->render_reset_otp_page();
		exit;
	}

	/**
	 * Handle the OTP verification form for password reset.
	 */
	private function handle_reset_otp_submission() {
		if ( ! wp_verify_nonce(
			sanitize_key( wp_unslash( $_POST['kwtsms_reset_nonce'] ?? '' ) ),
			'kwtsms_reset_otp_submit'
		) ) {
			wp_die( esc_html__( 'Security check failed. Please go back and try again.', 'kwtsms' ) );
		}

		$token = $this->get_reset_cookie_token();
		if ( empty( $token ) ) {
			$this->render_reset_otp_page( __( 'Session expired. Please start over.', 'kwtsms' ) );
			exit;
		}

		$session = get_transient( self::RESET_TRANSIENT_PREFIX . $token );
		if ( ! $session ) {
			$this->clear_reset_cookie();
			$this->render_reset_otp_page( __( 'Session expired. Please start over.', 'kwtsms' ) );
			exit;
		}

		$user_id         = absint( $session['user_id'] );
		$reset_phone     = sanitize_text_field( $session['phone'] ?? '' );
		$raw_code        = sanitize_text_field( wp_unslash( $_POST['kwtsms_code'] ?? '' ) );
		$submitted       = preg_replace( '/\D/', '', $raw_code ); // Digits only.
		$otp_id          = isset( $session['otp_id'] ) ? sanitize_text_field( $session['otp_id'] ) : $user_id;
		$expected_length = (int) $this->plugin->settings->get( 'general.otp_length', 6 );
		$raw_ip          = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip              = filter_var( $raw_ip, FILTER_VALIDATE_IP ) ? $raw_ip : '';

		// Detect and log suspicious input.
		$is_suspicious = ( strlen( $raw_code ) > 0 && strlen( $raw_code ) !== strlen( $submitted ) )
			|| ( strlen( $raw_code ) > $expected_length + 4 );

		if ( $is_suspicious ) {
			KwtSMS_API::append_attempt_log( $user_id, $reset_phone, $ip, 'reset', 'invalid_input' );
		}

		// Empty code.
		if ( '' === $submitted ) {
			$this->render_reset_otp_page( __( 'Please enter your verification code.', 'kwtsms' ) );
			exit;
		}

		$result = $this->plugin->otp->verify( $otp_id, $submitted, 'reset', $user_id, $reset_phone );
		if ( 'valid' === $result && 0 === $user_id ) {
			$result = 'invalid';
		}

		switch ( $result ) {
			case 'valid':
				delete_transient( self::RESET_TRANSIENT_PREFIX . $token );
				$this->clear_reset_cookie();
				// the code reached this phone, mark it verified.
				KwtSMS_User_Meta::mark_phone_verified( $user_id, $reset_phone );

				// Generate a WP password reset key so the user can use the standard reset form.
				$user = get_userdata( $user_id );
				if ( ! $user ) {
					wp_safe_redirect( wp_login_url() );
					exit;
				}

				$reset_key = get_password_reset_key( $user );
				if ( is_wp_error( $reset_key ) ) {
					$this->render_reset_otp_page( __( 'Could not generate reset link. Please try again.', 'kwtsms' ) );
					exit;
				}

				$rp_url = add_query_arg(
					array(
						'action' => 'rp',
						'key'    => rawurlencode( $reset_key ),
						'login'  => rawurlencode( $user->user_login ),
					),
					network_site_url( 'wp-login.php', 'login' )
				);

				wp_safe_redirect( $rp_url );
				exit;

			case 'invalid':
				$remaining = $this->plugin->otp->get_remaining_attempts( $otp_id );
				if ( 0 === $remaining ) {
					// Transient expired between verify() and get_remaining_attempts(): treat as expired.
					$this->render_reset_otp_page(
						__( 'Your code has expired. Please go back and request a new one.', 'kwtsms' )
					);
				} else {
					$this->render_reset_otp_page(
						sprintf(
							/* translators: %d: remaining attempts */
							_n(
								'Incorrect code. %d attempt remaining.',
								'Incorrect code. %d attempts remaining.',
								$remaining,
								'kwtsms'
							),
							$remaining
						)
					);
				}
				exit;

			case 'expired':
				$this->render_reset_otp_page(
					__( 'Your code has expired. Please go back and request a new one.', 'kwtsms' )
				);
				exit;

			case 'max_attempts':
				delete_transient( self::RESET_TRANSIENT_PREFIX . $token );
				$this->clear_reset_cookie();
				$this->render_reset_otp_page(
					__( 'Too many incorrect attempts. Please start the password reset process again.', 'kwtsms' )
				);
				exit;

			default:
				$this->render_reset_otp_page( __( 'Something went wrong. Please try again.', 'kwtsms' ) );
				exit;
		}
	}

	/**
	 * Render the reset OTP entry page.
	 *
	 * @param string $error_message Optional error message.
	 */
	private function render_reset_otp_page( $error_message = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- used in included view.
		nocache_headers();
		wp_enqueue_style( 'login', admin_url( 'css/login.css' ), array(), KWTSMS_OTP_VERSION );
		wp_enqueue_style( 'kwtsms-login', KWTSMS_OTP_URL . 'assets/css/login.css', array( 'login' ), KWTSMS_OTP_VERSION );
		if ( is_rtl() ) {
			wp_enqueue_style( 'kwtsms-login-rtl', KWTSMS_OTP_URL . 'assets/css/login-rtl.css', array( 'kwtsms-login' ), KWTSMS_OTP_VERSION );
		}
		wp_enqueue_script( 'kwtsms-login-js', KWTSMS_OTP_URL . 'assets/js/login.js', array(), KWTSMS_OTP_VERSION, true );
		$otp_length      = (int) $this->plugin->settings->get( 'general.otp_length', 6 );
		$cooldown        = (int) $this->plugin->settings->get( 'general.resend_cooldown', 60 );
		$is_reset        = true;
		$login_url       = wp_login_url();
		$nonce_resend    = wp_create_nonce( 'kwtsms_otp_nonce' );
		$token           = $this->get_reset_cookie_token();
		$redirect_to     = '';
		$plugin_settings = $this->plugin->settings;
		include KWTSMS_OTP_DIR . 'includes/views/page-otp.php';
	}

	// =========================================================================
	// User resolution
	// =========================================================================

	/**
	 * Resolve a user from login name, email, or phone number.
	 *
	 * @param string $input The user-provided identifier.
	 *
	 * @return WP_User|false
	 */
	private function resolve_user( $input ) {
		// Try login.
		$user = get_user_by( 'login', $input );
		if ( $user ) {
			return $user;
		}

		// Try email.
		$user = get_user_by( 'email', $input );
		if ( $user ) {
			return $user;
		}

		// Try phone meta (normalize first), only when the input looks like a phone number.
		if ( ! preg_match( '/^[\s+()\-.\/\p{Nd}]+$/u', $input ) ) {
			return false;
		}
		$normalized = KwtSMS_API::normalize_phone( KwtSMS_API::prepend_country_code_if_local( $input, KwtSMS_API::get_default_dial_code() ) );
		if ( ! is_wp_error( $normalized ) ) {
			$users = get_users(
				array(
					'meta_key'   => 'kwtsms_phone', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value' => $normalized, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'number'     => 1,
					'fields'     => 'all',
				)
			);
			if ( ! empty( $users ) ) {
				return $users[0];
			}
		}

		return false;
	}

	// =========================================================================
	// Cookie helpers
	// =========================================================================

	/**
	 * Set the reset session cookie.
	 *
	 * @param string $token Session token.
	 */
	private function set_reset_cookie( $token ) {
		setcookie(
			$this->cookie_name,
			$token,
			array(
				'expires'  => time() + 15 * MINUTE_IN_SECONDS,
				'path'     => COOKIEPATH,
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Strict',
			)
		);
	}

	/**
	 * Get the reset session token from cookie.
	 *
	 * @return string
	 */
	private function get_reset_cookie_token() {
		return sanitize_text_field( wp_unslash( $_COOKIE[ $this->cookie_name ] ?? '' ) );
	}

	/**
	 * Clear the reset session cookie.
	 */
	private function clear_reset_cookie() {
		setcookie(
			$this->cookie_name,
			'',
			array(
				'expires'  => time() - HOUR_IN_SECONDS,
				'path'     => COOKIEPATH,
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Strict',
			)
		);
	}
}

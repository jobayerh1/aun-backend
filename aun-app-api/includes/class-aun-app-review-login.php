<?php
/**
 * Play review login: ONE phone number that signs in with a fixed code instead of an SMS.
 *
 * Google Play's reviewers must be able to sign in ("Sign in details", formerly "App
 * access"), and AUN Care signs in with an SMS code to a Bangladeshi number they cannot
 * receive. Play asks for "reusable sign in details that don't expire" — so an admin picks
 * one number and generates a code here (AUN App → Play review login) and pastes both into
 * Play Console.
 *
 * ⚠️ The locks, all deliberate:
 *  - OFF until an admin turns it on; nothing happens for any other number, ever.
 *  - Only the app's own login and its "confirm this number" step. Never the website's
 *    warranty/spare-parts forms or the showroom counter (other OTP purposes).
 *  - A number that belongs to a staff/admin account is refused: the reviewer gets an
 *    ordinary customer account and nothing else.
 *  - The code is stored only as a keyed hash and shown once, when generated.
 *  - 10 wrong codes in 24 hours lock it until an admin unlocks it (no guessing).
 *  - While it is on, that number receives no login SMS — use a company SIM, never a
 *    customer's number.
 *
 * @package AUN_App_API
 */

defined( 'ABSPATH' ) || exit;

class AUN_App_Review_Login {

	/** Option: enabled, phone (8801XXXXXXXXX), code_hash, set_at, last_used, uses. */
	const OPTION = 'aun_app_review_login';

	/** Transient: wrong codes in the last 24 hours. */
	const FAILS = 'aun_app_review_login_fails';

	/** Wrong codes before it locks. */
	const MAX_FAILS = 10;

	/** Tries of any kind per day (1.125.2): wrong ones are capped by MAX_FAILS too. */
	const MAX_TRIES_PER_DAY = 40;

	/** OTP purposes it may stand in for: the app's login, and its "confirm this number". */
	const PURPOSES = array( '', 'purchase' );

	/** @return array */
	public static function settings() {
		$o = get_option( self::OPTION, array() );
		$o = is_array( $o ) ? $o : array();
		return array(
			'enabled'   => ! empty( $o['enabled'] ),
			'phone'     => (string) ( $o['phone'] ?? '' ),
			'code_hash' => (string) ( $o['code_hash'] ?? '' ),
			'set_at'    => (string) ( $o['set_at'] ?? '' ),
			'last_used' => (string) ( $o['last_used'] ?? '' ),
			'uses'      => (int) ( $o['uses'] ?? 0 ),
		);
	}

	private static function save( array $s ) {
		update_option( self::OPTION, $s, false );
	}

	private static function hash( $code ) {
		return hash_hmac( 'sha256', 'aun-review|' . (string) $code, wp_salt( 'auth' ) );
	}

	/**
	 * Is this the review number, switched on, with a code set, for a purpose it covers?
	 *
	 * @param string $canonical 8801XXXXXXXXX.
	 * @param string $purpose   OTP purpose.
	 * @return bool
	 */
	public static function applies( $canonical, $purpose = '' ) {
		if ( ! in_array( (string) $purpose, self::PURPOSES, true ) ) {
			return false;
		}
		$s = self::settings();
		return $s['enabled'] && '' !== $s['phone'] && '' !== $s['code_hash']
			&& '' !== (string) $canonical && hash_equals( $s['phone'], (string) $canonical );
	}

	/** Locked after too many wrong codes? */
	public static function locked() {
		return (int) get_transient( self::FAILS ) >= self::MAX_FAILS;
	}

	/**
	 * Stand in for AUN_App_OTP::request(): no SMS, nothing stored — the code is fixed.
	 *
	 * @return array Same shape as AUN_App_OTP::request().
	 */
	public static function request() {
		return array(
			'ok'         => true,
			'code'       => 'sent',
			'message'    => 'OTP sent.',
			'expires_in' => (int) aun_app_api_otp_settings()['otp_expiry'],
		);
	}

	/**
	 * Stand in for AUN_App_OTP::verify().
	 *
	 * @param string $otp Typed code.
	 * @return array Same shape as AUN_App_OTP::verify().
	 */
	public static function verify( $otp ) {
		if ( self::locked() ) {
			return array( 'ok' => false, 'code' => 'locked', 'message' => 'Too many wrong tries. Please request a new code.' );
		}
		$s   = self::settings();
		$otp = preg_replace( '/\D+/', '', (string) $otp );
		// ⚠️ 1.125.2 (audit): the wrong-try lock above is a read-then-write
		// counter, so guesses fired at the same moment all passed it — and this
		// code never expires. Every try (right or wrong) now claims one of a
		// fixed number of race-proof slots per day; "Unlock" starts a new set.
		$o0 = get_option( self::OPTION, array() );
		$o0 = is_array( $o0 ) ? $o0 : array();
		if ( class_exists( 'AUN_App_OTP' ) && method_exists( 'AUN_App_OTP', 'claim_slot' )
			&& 0 === AUN_App_OTP::claim_slot( 'review|' . (string) ( $o0['unlocked_at'] ?? '' ) . '|' . $s['code_hash'] . '|' . current_time( 'Ymd' ), self::MAX_TRIES_PER_DAY ) ) {
			return array( 'ok' => false, 'code' => 'locked', 'message' => 'Too many wrong tries. Please request a new code.' );
		}
		if ( '' !== $otp && hash_equals( $s['code_hash'], self::hash( $otp ) ) ) {
			$o              = get_option( self::OPTION, array() );
			$o              = is_array( $o ) ? $o : array();
			$o['last_used'] = current_time( 'mysql' );
			$o['uses']      = (int) ( $o['uses'] ?? 0 ) + 1;
			self::save( $o );
			return array( 'ok' => true, 'code' => 'verified', 'message' => 'OK' );
		}
		set_transient( self::FAILS, (int) get_transient( self::FAILS ) + 1, DAY_IN_SECONDS );
		return array( 'ok' => false, 'code' => 'mismatch', 'message' => 'Wrong code. Please try again.' );
	}

	/**
	 * Why a number may NOT be the review number ('' = it may).
	 *
	 * @param string $canonical 8801XXXXXXXXX.
	 * @return string
	 */
	public static function refuse_reason( $canonical ) {
		if ( '' === (string) $canonical ) {
			return 'That is not a valid Bangladeshi mobile number.';
		}
		foreach ( (array) AUN_App_Phone::find_users( $canonical ) as $u ) {
			if ( user_can( $u, 'edit_posts' ) ) {
				return 'That number belongs to a staff/admin account. Use a separate SIM that only the demo customer account uses.';
			}
		}
		return '';
	}

	/**
	 * Admin: set the number, switch on/off, make a new code, unlock.
	 *
	 * @param array $post Unslashed POST.
	 * @return array{notice:string,error:bool,code?:string}
	 */
	public static function handle_admin( array $post ) {
		$o      = get_option( self::OPTION, array() );
		$o      = is_array( $o ) ? $o : array();
		$action = sanitize_key( (string) ( $post['review_action'] ?? '' ) );

		if ( 'unlock' === $action ) {
			delete_transient( self::FAILS );
			$o['unlocked_at'] = (string) time(); // a fresh set of try slots
			self::save( $o );
			return array( 'notice' => 'Unlocked.', 'error' => false );
		}

		if ( 'save' === $action ) {
			$typed     = sanitize_text_field( (string) ( $post['review_phone'] ?? '' ) );
			$canonical = '' === $typed ? '' : (string) AUN_App_Phone::normalize( $typed );
			$enable    = ! empty( $post['review_enabled'] );
			if ( '' !== $typed ) {
				$why = self::refuse_reason( $canonical );
				if ( '' !== $why ) {
					return array( 'notice' => $why, 'error' => true );
				}
			}
			if ( $enable && ( '' === $canonical || empty( $o['code_hash'] ) ) ) {
				return array( 'notice' => 'Set a number and generate a code before switching it on.', 'error' => true );
			}
			if ( (string) ( $o['phone'] ?? '' ) !== $canonical ) {
				$o['code_hash'] = ''; // a new number never inherits the old code
				$o['set_at']    = '';
				$enable         = false;
			}
			$o['phone']   = $canonical;
			$o['enabled'] = $enable;
			self::save( $o );
			return array( 'notice' => $enable ? 'Saved — the review login is ON.' : 'Saved — the review login is OFF.', 'error' => false );
		}

		if ( 'generate' === $action ) {
			if ( empty( $o['phone'] ) ) {
				return array( 'notice' => 'Save the number first.', 'error' => true );
			}
			$len  = max( 4, min( 8, (int) aun_app_api_otp_settings()['otp_length'] ) );
			$code = '';
			for ( $i = 0; $i < $len; $i++ ) {
				$code .= (string) wp_rand( 0, 9 );
			}
			$o['code_hash'] = self::hash( $code );
			$o['set_at']    = current_time( 'mysql' );
			self::save( $o );
			delete_transient( self::FAILS );
			return array( 'notice' => 'New code made. Copy it now — it is not shown again.', 'error' => false, 'code' => $code );
		}

		return array( 'notice' => '', 'error' => false );
	}
}

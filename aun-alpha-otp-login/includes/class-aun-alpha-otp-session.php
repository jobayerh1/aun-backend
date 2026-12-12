<?php
/**
 * OTP session, storage, phone handling and rate limiting.
 *
 * No custom DB tables: per-visitor state lives in a transient keyed by an httpOnly
 * cookie, and rate-limit counters live in short-lived transients. OTP codes are stored
 * hashed (HMAC) so a leaked object cache never exposes a live code.
 *
 * @package AUN_Alpha_OTP_Login
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class AUN_Alpha_OTP_Session {

	const COOKIE       = 'aun_alpha_otp_sess';
	const TRANSIENT    = 'aun_alpha_otp_';      // + token
	const RL_PHONE     = 'aun_alpha_otp_rlp_';  // + md5(phone)
	const RL_IP        = 'aun_alpha_otp_rli_';  // + md5(ip)

	/**
	 * Cached session token for this request.
	 *
	 * @var string|null
	 */
	private $token = null;

	/* --------------------------------------------------------------------- *
	 * Phone helpers
	 * --------------------------------------------------------------------- */

	/**
	 * Normalize any Bangladeshi mobile input to the canonical 8801XXXXXXXXX form
	 * (the same shape the Alpha SMS plugin sends), or false if it is not a valid BD mobile.
	 *
	 * Accepts: 01712345678, +8801712345678, 8801712345678, 1712345678, with spaces/dashes.
	 *
	 * @param string $raw Raw user input.
	 * @return string|false Canonical number or false.
	 */
	public static function normalize_phone( $raw ) {
		$digits = preg_replace( '/\D+/', '', (string) $raw ); // drop +, spaces, dashes, etc.
		if ( '' === $digits ) {
			return false;
		}

		// Reduce to the local 11-digit 01XXXXXXXXX form first.
		if ( 0 === strpos( $digits, '880' ) ) {
			$local = '0' . substr( $digits, 3 );          // 880 + 1XXXXXXXXX
		} elseif ( 0 === strpos( $digits, '88' ) && strlen( $digits ) >= 13 ) {
			$local = substr( $digits, 2 );                // 88 + 01XXXXXXXXX
		} elseif ( 0 === strpos( $digits, '0' ) ) {
			$local = $digits;                             // already 01XXXXXXXXX
		} elseif ( 10 === strlen( $digits ) && '1' === $digits[0] ) {
			$local = '0' . $digits;                       // 1XXXXXXXXX
		} else {
			$local = $digits;
		}

		if ( 11 !== strlen( $local ) || '01' !== substr( $local, 0, 2 ) ) {
			return false;
		}

		$operator_prefixes = array( '013', '014', '015', '016', '017', '018', '019' );
		if ( ! in_array( substr( $local, 0, 3 ), $operator_prefixes, true ) ) {
			return false;
		}

		return '88' . $local; // 8801XXXXXXXXX
	}

	/**
	 * All stored-format variants of a canonical number, for matching user meta that may
	 * have been saved by different plugins/eras (Alpha saves 13-digit; legacy may be 11-digit).
	 *
	 * @param string $canonical 8801XXXXXXXXX
	 * @return string[]
	 */
	public static function phone_variants( $canonical ) {
		$local11 = substr( $canonical, 2 );        // 01XXXXXXXXX
		$local10 = substr( $local11, 1 );          // 1XXXXXXXXX

		return array_values(
			array_unique(
				array(
					$canonical,          // 8801XXXXXXXXX
					'+' . $canonical,    // +8801XXXXXXXXX
					$local11,            // 01XXXXXXXXX
					$local10,            // 1XXXXXXXXX
				)
			)
		);
	}

	/**
	 * Mask a canonical number for display, e.g. 017******78.
	 *
	 * @param string $canonical 8801XXXXXXXXX
	 * @return string
	 */
	public static function mask_phone( $canonical ) {
		$local = substr( $canonical, 2 ); // 01XXXXXXXXX (11)
		if ( strlen( $local ) < 5 ) {
			return $local;
		}
		return substr( $local, 0, 3 ) . str_repeat( '*', strlen( $local ) - 5 ) . substr( $local, -2 );
	}

	/**
	 * Find customer accounts whose billing_phone or mobile_phone matches the number.
	 *
	 * @param string $canonical 8801XXXXXXXXX
	 * @return WP_User[]
	 */
	public static function find_users_by_phone( $canonical ) {
		$variants = self::phone_variants( $canonical );

		$meta_query = array( 'relation' => 'OR' );
		foreach ( array( 'billing_phone', 'mobile_phone' ) as $key ) {
			foreach ( $variants as $value ) {
				$meta_query[] = array(
					'key'     => $key,
					'value'   => $value,
					'compare' => '=',
				);
			}
		}

		$query = new WP_User_Query(
			array(
				'meta_query'  => $meta_query,
				'number'      => 10,
				'count_total' => false,
				'fields'      => 'all',
			)
		);

		// A user storing the number in BOTH billing_phone and mobile_phone can match
		// more than one meta row; on some DB engines that yields the same WP_User twice.
		// De-duplicate by ID so a single account is never mistaken for several.
		$seen   = array();
		$unique = array();
		foreach ( $query->get_results() as $user ) {
			if ( ! in_array( (int) $user->ID, $seen, true ) ) {
				$seen[]   = (int) $user->ID;
				$unique[] = $user;
			}
		}

		return $unique;
	}

	/* --------------------------------------------------------------------- *
	 * Session token + transient store
	 * --------------------------------------------------------------------- */

	/**
	 * Resolve (creating if needed) the per-visitor session token, stored in an httpOnly cookie.
	 *
	 * @return string
	 */
	public function get_token() {
		if ( null !== $this->token ) {
			return $this->token;
		}

		if ( isset( $_COOKIE[ self::COOKIE ] ) ) {
			$candidate = sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
			if ( '' !== $candidate ) {
				$this->token = $candidate;
				return $this->token;
			}
		}

		$this->token = sanitize_key( wp_generate_password( 32, false, false ) );

		if ( ! headers_sent() ) {
			setcookie(
				self::COOKIE,
				$this->token,
				time() + HOUR_IN_SECONDS,
				defined( 'COOKIEPATH' ) ? COOKIEPATH : '/',
				defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
				is_ssl(),
				true // httpOnly
			);
		}
		$_COOKIE[ self::COOKIE ] = $this->token;

		return $this->token;
	}

	/**
	 * Read the current OTP payload.
	 *
	 * @return array
	 */
	public function get_data() {
		$data = get_transient( self::TRANSIENT . $this->get_token() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Persist the OTP payload.
	 *
	 * @param array $data    Payload.
	 * @param int   $seconds TTL.
	 * @return bool
	 */
	public function set_data( array $data, $seconds ) {
		$seconds = max( 60, (int) $seconds );
		return set_transient( self::TRANSIENT . $this->get_token(), $data, $seconds );
	}

	/**
	 * Clear the OTP payload.
	 */
	public function clear_data() {
		delete_transient( self::TRANSIENT . $this->get_token() );
	}

	/* --------------------------------------------------------------------- *
	 * OTP generation / verification
	 * --------------------------------------------------------------------- */

	/**
	 * Generate a numeric OTP of the given length.
	 *
	 * @param int $length Digits.
	 * @return string
	 */
	public static function generate_otp( $length ) {
		$length = max( 4, min( 8, (int) $length ) );
		$otp    = '';
		for ( $i = 0; $i < $length; $i++ ) {
			$otp .= (string) wp_rand( 0, 9 );
		}
		return $otp;
	}

	/**
	 * Hash an OTP for storage/comparison.
	 *
	 * @param string $otp Plain OTP.
	 * @return string
	 */
	public static function hash_otp( $otp ) {
		return hash_hmac( 'sha256', (string) $otp, wp_salt( 'auth' ) );
	}

	/**
	 * Store a freshly generated+sent OTP against the candidate users.
	 *
	 * @param string $canonical Canonical phone.
	 * @param string $otp       Plain OTP.
	 * @param int[]  $user_ids  Candidate user IDs.
	 * @param int    $expiry    Validity in seconds.
	 * @param int    $resend_wait Seconds before resend.
	 */
	public function store_otp( $canonical, $otp, $user_ids, $expiry, $resend_wait ) {
		$now      = time();
		$existing = $this->get_data();
		$resends  = isset( $existing['resends'] ) && $existing['phone'] === $canonical ? (int) $existing['resends'] : 0;

		$this->set_data(
			array(
				'phone'        => $canonical,
				'otp_hash'     => self::hash_otp( $otp ),
				'expires'      => $now + (int) $expiry,
				'attempts'     => 0,
				'resends'      => $resends,
				'last_sent'    => $now,
				'resend_wait'  => (int) $resend_wait,
				'user_ids'     => array_map( 'intval', (array) $user_ids ),
				'otp_verified' => false,
			),
			(int) $expiry + 60
		);
	}

	/**
	 * Verify a submitted OTP.
	 *
	 * @param string $otp         Submitted code.
	 * @param int    $max_attempts Max wrong tries before invalidation.
	 * @return array{ok:bool,reason:string} reason ∈ '', 'expired', 'mismatch', 'locked', 'none'
	 */
	public function verify_otp( $otp, $max_attempts ) {
		$data = $this->get_data();

		if ( empty( $data['otp_hash'] ) ) {
			return array(
				'ok'     => false,
				'reason' => 'none',
			);
		}

		if ( time() > (int) $data['expires'] ) {
			$this->clear_data();
			return array(
				'ok'     => false,
				'reason' => 'expired',
			);
		}

		if ( (int) $data['attempts'] >= (int) $max_attempts ) {
			$this->clear_data();
			return array(
				'ok'     => false,
				'reason' => 'locked',
			);
		}

		// ⚠️ 1.0.4 (audit 2026-12-10): the counter above is read here and written
		// back below, so guesses sent at the same moment all read "0 tries" and
		// were all compared — the 5-try limit did not hold against a script, which
		// makes guessing someone's login code realistic. Every try now first CLAIMS
		// a numbered slot that only one request can win.
		$slot = self::claim_slot( 'try|' . $this->get_token() . '|' . (string) $data['otp_hash'] . '|' . (int) $data['expires'] . '|' . (int) ( $data['last_sent'] ?? 0 ), (int) $max_attempts ); // one set per code sent
		if ( 0 === $slot ) {
			$this->clear_data();
			return array(
				'ok'     => false,
				'reason' => 'locked',
			);
		}

		if ( hash_equals( (string) $data['otp_hash'], self::hash_otp( $otp ) ) ) {
			$data['otp_verified'] = true;
			$this->set_data( $data, max( 60, (int) $data['expires'] - time() ) );
			return array(
				'ok'     => true,
				'reason' => '',
			);
		}

		// Wrong code: record the attempt.
		$data['attempts'] = max( (int) $data['attempts'] + 1, (int) $slot );
		$this->set_data( $data, max( 60, (int) $data['expires'] - time() ) );

		if ( (int) $data['attempts'] >= (int) $max_attempts ) {
			$this->clear_data();
			return array(
				'ok'     => false,
				'reason' => 'locked',
			);
		}

		return array(
			'ok'     => false,
			'reason' => 'mismatch',
		);
	}

	/* --------------------------------------------------------------------- *
	 * Rate limiting
	 * --------------------------------------------------------------------- */

	/**
	 * The visitor's IP, Cloudflare-aware (the site is behind Cloudflare).
	 *
	 * 1.0.3: the Cloudflare header is believed only when the request really comes from a
	 * Cloudflare edge (or a proxy on the host's own network); X-Forwarded-For is never used.
	 * Until now either header was taken from ANYONE, so a script could send a new made-up
	 * address with every request and never meet the limit, or send a mobile operator's
	 * shared address and use up that connection's allowance for every real customer on it.
	 * Same rule and same Cloudflare list as AUN App API and AUN Spare Parts.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$remote = self::unmap_ip( isset( $_SERVER['REMOTE_ADDR'] ) ? trim( (string) $_SERVER['REMOTE_ADDR'] ) : '' );
		$cf     = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? trim( (string) $_SERVER['HTTP_CF_CONNECTING_IP'] ) : '';

		if ( '' !== $cf && filter_var( $cf, FILTER_VALIDATE_IP ) && self::is_trusted_proxy( $remote ) ) {
			return $cf;
		}
		return filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '0.0.0.0';
	}

	/** "::ffff:1.2.3.4" (IPv4 written as IPv6, which some servers report) -> "1.2.3.4". */
	private static function unmap_ip( $ip ) {
		if ( 0 === stripos( (string) $ip, '::ffff:' ) && filter_var( substr( $ip, 7 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return substr( $ip, 7 );
		}
		return (string) $ip;
	}

	/**
	 * Whether REMOTE_ADDR is a proxy whose forwarded-IP header may be believed: a private /
	 * loopback address (a proxy on the host itself) or one of Cloudflare's published ranges
	 * (cloudflare.com/ips). Filterable, so a new range can be added without a release.
	 */
	private static function is_trusted_proxy( $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return true;
		}
		$ranges = apply_filters( 'aun_alpha_otp_trusted_proxies', array(
			'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
			'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
			'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
			'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
			'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
			'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
		) );
		foreach ( (array) $ranges as $cidr ) {
			if ( self::ip_in_cidr( $ip, $cidr ) ) {
				return true;
			}
		}
		return false;
	}

	/** IPv4 / IPv6 CIDR membership, compared byte by byte (no GMP/BCMath needed). */
	private static function ip_in_cidr( $ip, $cidr ) {
		$parts = explode( '/', (string) $cidr, 2 );
		$ipb   = @inet_pton( (string) $ip );
		$netb  = @inet_pton( $parts[0] );
		if ( false === $ipb || false === $netb || strlen( $ipb ) !== strlen( $netb ) ) {
			return false;
		}
		$bits  = isset( $parts[1] ) ? (int) $parts[1] : strlen( $ipb ) * 8;
		$whole = intdiv( $bits, 8 );
		if ( substr( $ipb, 0, $whole ) !== substr( $netb, 0, $whole ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
		return ( ord( $ipb[ $whole ] ) & $mask ) === ( ord( $netb[ $whole ] ) & $mask );
	}

	/**
	 * Whether the phone has hit its daily cap, or the connection has hit ITS (higher) cap.
	 *
	 * 1.0.3: the connection used to share the phone's cap (10). Mobile operators in
	 * Bangladesh put thousands of customers behind a few shared addresses, so ten login
	 * codes from anyone on one operator address locked out everyone else on it until the
	 * next day. The connection now has its own cap (Settings: 50 by default), and is never
	 * allowed below the phone cap.
	 *
	 * @param string   $canonical   Canonical phone.
	 * @param int      $max_per_day Per-phone cap.
	 * @param int|null $max_per_ip  Per-connection cap; null = the saved setting.
	 * @return bool
	 */
	public function is_rate_limited( $canonical, $max_per_day, $max_per_ip = null ) {
		$max_per_day = (int) $max_per_day;
		if ( $max_per_day <= 0 ) {
			return false;
		}
		if ( null === $max_per_ip ) {
			$opts       = function_exists( 'aun_alpha_otp_get_options' ) ? aun_alpha_otp_get_options() : array();
			$max_per_ip = isset( $opts['max_per_ip'] ) ? (int) $opts['max_per_ip'] : 50;
		}
		$max_per_ip = max( (int) $max_per_ip, $max_per_day );

		$phone_count = (int) get_transient( self::RL_PHONE . md5( $canonical ) );
		$ip_count    = (int) get_transient( self::RL_IP . md5( self::client_ip() ) );

		return ( $phone_count >= $max_per_day ) || ( $ip_count >= $max_per_ip );
	}

	/**
	 * A race-proof numbered slot (1.0.4), from the AUN App API plugin on the same site
	 * (AUN_App_OTP::claim_slot: a primary-key row only one request can insert).
	 *
	 * @return int 1..$max claimed, 0 = all taken, -1 = not available (old counters only).
	 */
	public static function claim_slot( $name, $max, $from = 1 ) {
		if ( ! class_exists( 'AUN_App_OTP' ) || ! method_exists( 'AUN_App_OTP', 'claim_slot' ) ) {
			return -1;
		}
		return (int) AUN_App_OTP::claim_slot( 'alpha|' . $name, (int) $max, (int) $from );
	}

	/**
	 * Claim this send against the daily caps (1.0.4). is_rate_limited() reads the
	 * counters; this is the step a burst of requests cannot all pass at once.
	 *
	 * @return bool False = over a cap: send nothing.
	 */
	public function claim_request( $canonical, $max_per_day, $max_per_ip = null ) {
		$max_per_day = (int) $max_per_day;
		if ( $max_per_day <= 0 ) {
			return true;
		}
		if ( null === $max_per_ip ) {
			$opts       = function_exists( 'aun_alpha_otp_get_options' ) ? aun_alpha_otp_get_options() : array();
			$max_per_ip = isset( $opts['max_per_ip'] ) ? (int) $opts['max_per_ip'] : 50;
		}
		$max_per_ip = max( (int) $max_per_ip, $max_per_day );
		$day        = current_time( 'Ymd' );
		if ( 0 === self::claim_slot( 'rlp|' . $canonical . '|' . $day, $max_per_day, (int) get_transient( self::RL_PHONE . md5( $canonical ) ) + 1 ) ) {
			return false;
		}
		return 0 !== self::claim_slot( 'rli|' . self::client_ip() . '|' . $day, $max_per_ip, (int) get_transient( self::RL_IP . md5( self::client_ip() ) ) + 1 );
	}

	/**
	 * Record one OTP request against the phone + IP daily counters.
	 *
	 * @param string $canonical Canonical phone.
	 */
	public function record_request( $canonical ) {
		$phone_key = self::RL_PHONE . md5( $canonical );
		$ip_key    = self::RL_IP . md5( self::client_ip() );

		set_transient( $phone_key, ( (int) get_transient( $phone_key ) ) + 1, DAY_IN_SECONDS );
		set_transient( $ip_key, ( (int) get_transient( $ip_key ) ) + 1, DAY_IN_SECONDS );
	}

	/**
	 * Seconds the visitor must still wait before a resend is allowed (0 = allowed now).
	 *
	 * @return int
	 */
	public function resend_cooldown_remaining() {
		$data = $this->get_data();
		if ( empty( $data['last_sent'] ) ) {
			return 0;
		}
		$wait      = isset( $data['resend_wait'] ) ? (int) $data['resend_wait'] : 30;
		$remaining = ( (int) $data['last_sent'] + $wait ) - time();
		return $remaining > 0 ? $remaining : 0;
	}
}

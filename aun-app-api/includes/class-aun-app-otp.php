<?php
/**
 * OTP storage, verification and rate limiting for the app login.
 *
 * The website OTP plugin keys its state to a browser cookie; an app has no
 * cookies, so here the state is keyed to the (canonical) phone number itself.
 * Codes are stored hashed (HMAC-SHA256 with the auth salt) in transients, with
 * the same attempt/resend/daily-cap rules as the website login.
 *
 * Define AUN_APP_DEV_OTP as true in wp-config.php on a TEST site only to skip
 * the SMS gateway and receive the OTP in the API response (never in production).
 *
 * @package AUN_App_API
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class AUN_App_OTP {

	const STORE    = 'aun_app_otp_';      // + md5(phone)
	const RL_PHONE = 'aun_app_otp_rlp_';  // + md5(phone)
	const RL_IP    = 'aun_app_otp_rli_';  // + md5(ip)
	const VF_IP    = 'aun_app_otp_vfi_';  // + md5(ip): wrong codes this hour

	/** Wrong codes one IP may type per hour, across all numbers (1.120.0). */
	const MAX_WRONG_PER_IP_HOUR = 30;

	/**
	 * The visitor's IP, for rate limiting — Cloudflare-aware, and not spoofable.
	 *
	 * ⚠️ This used to take the first of CF-Connecting-IP, X-Forwarded-For and
	 * REMOTE_ADDR that parsed. Both headers are plain text any client can send,
	 * so anyone reaching the server directly (not through Cloudflare) could
	 * put a new value in them on every request and get a fresh per-IP bucket
	 * each time. Here that bucket is the daily OTP cap — the one limit standing
	 * between a script and a bill for thousands of SMS.
	 *
	 * Same rule as aun_sp_client_ip() in AUN Spare Parts 0.43.0: the Cloudflare
	 * header is believed only when REMOTE_ADDR really is a Cloudflare edge (or a
	 * private/loopback proxy on the host itself). X-Forwarded-For is never used —
	 * behind Cloudflare it adds nothing CF-Connecting-IP does not already give.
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
	 * Whether REMOTE_ADDR is a proxy whose forwarded-IP header may be believed.
	 *
	 * ⚠️ The list must stay complete. The OTP cap is PER DAY, so a Cloudflare
	 * edge missing from it would pool every visitor arriving through that edge
	 * into one bucket and lock them all out of login until tomorrow. It matched
	 * cloudflare.com/ips-v4 and ips-v6 exactly (22 ranges) on 2026-09-10, and
	 * is identical to the spare-parts plugin's list. Filterable, so a new range
	 * can be added without a release.
	 */
	private static function is_trusted_proxy( $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		// Private / loopback / reserved = a proxy on the host's own network.
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return true;
		}
		$ranges = apply_filters( 'aun_app_trusted_proxies', array(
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
	 * Whether dev mode (OTP echoed in response, SMS skipped) is on.
	 *
	 * @return bool
	 */
	public static function dev_mode() {
		return defined( 'AUN_APP_DEV_OTP' ) && AUN_APP_DEV_OTP;
	}

	/**
	 * SMS Retriever: append the app signature hash on its own line at the END
	 * of the message, so Android routes the SMS to the app for OTP auto-fill.
	 * Invalid/missing hashes leave the message untouched (website OTPs never
	 * send one).
	 *
	 * @param string $body     SMS text.
	 * @param string $app_hash 11-char base64 signature hash from the app.
	 * @return string
	 */
	public static function append_app_hash( $body, $app_hash ) {
		// 1.126.3: one hash or several, comma-separated, each on its own line.
		// A Play copy whose signing key was UPGRADED (rotated) can be known by
		// more than one hash, and the app cannot tell which one Google's SMS
		// Retriever will match — so it sends all of them (app 2.8.3,
		// SmsCodeReader.kt) and the Retriever needs only one to be right.
		//
		// 1.126.10: ONE line only — the first valid hash. Three lines looked
		// odd to customers, and the first is the one that matches: the app
		// lists the legacy (oldest-key) hash first, the value Google's own
		// sample computes, and the new-key hash (what 2.8.2 sent) was proven
		// NOT to match. A copy signed with one key (own build, website APK)
		// has exactly one hash anyway. If the hash ever misses, the app's
		// "Allow" consent sheet still reads the code — nothing breaks.
		foreach ( preg_split( '/[\s,]+/', (string) $app_hash ) as $h ) {
			$h = trim( $h );
			if ( '' !== $h && preg_match( '/^[A-Za-z0-9+\/=]{8,17}$/', $h ) ) {
				return $body . "\n" . $h;
			}
		}
		return $body;
	}

	/**
	 * Every SMS-Retriever hash a request carries: `app_hash` (all app
	 * versions) plus `app_hashes` (2.8.3+, comma-separated), as one
	 * comma-separated string for append_app_hash().
	 *
	 * @param WP_REST_Request $request
	 * @return string
	 */
	public static function app_hashes_from( $request ) {
		$one  = (string) $request->get_param( 'app_hash' );
		$more = (string) $request->get_param( 'app_hashes' );
		return substr( trim( $one . ',' . $more, ', ' ), 0, 80 );
	}

	/** Where a code is kept: login codes and "confirm this number" codes never share a slot. */
	private static function store_key( $canonical, $purpose = '' ) {
		$purpose = sanitize_key( (string) $purpose );
		return self::STORE . ( '' !== $purpose ? $purpose . '_' : '' ) . md5( $canonical );
	}

	private static function hash_otp( $otp ) {
		return hash_hmac( 'sha256', (string) $otp, wp_salt( 'auth' ) );
	}

	private static function generate( $length ) {
		$length = max( 4, min( 8, (int) $length ) );
		$otp    = '';
		for ( $i = 0; $i < $length; $i++ ) {
			$otp .= (string) wp_rand( 0, 9 );
		}
		return $otp;
	}

	/**
	 * Request an OTP for a canonical phone: rate-limit, generate, store, send.
	 *
	 * @param string $canonical 8801XXXXXXXXX
	 * @param string $app_hash  Optional Google SMS-Retriever app signature hash
	 *                          (11 base64 chars). When present it is appended to
	 *                          the SMS so Android hands the message straight to
	 *                          the app — the OTP fills in by itself, no typing.
	 *                          Only the APP sends this; website OTPs unchanged.
	 * @return array{ok:bool,code:string,message:string,resend_wait?:int,expires_in?:int,dev_otp?:string}
	 */
	public static function request( $canonical, $app_hash = '', $purpose = '' ) {
		// $purpose keeps a code for one job from ever being accepted for
		// another: a "confirm this number" code (purpose 'purchase') lives in
		// its own store, so it can never be used to LOG IN, and vice versa.
		// Play review login: one admin-chosen number, a fixed code, no SMS.
		if ( class_exists( 'AUN_App_Review_Login' ) && AUN_App_Review_Login::applies( $canonical, $purpose ) ) {
			return AUN_App_Review_Login::request();
		}

		$store = self::store_key( $canonical, $purpose );
		$cfg = aun_app_api_otp_settings();

		// Resend cooldown.
		$data = get_transient( $store );
		if ( is_array( $data ) && ! empty( $data['last_sent'] ) ) {
			$remaining = ( (int) $data['last_sent'] + (int) $cfg['resend_wait'] ) - time();
			if ( $remaining > 0 ) {
				return array(
					'ok'          => false,
					'code'        => 'resend_wait',
					'message'     => 'Please wait before requesting another code.',
					'resend_wait' => $remaining,
				);
			}
		}

		// Daily caps per phone and per IP.
		//
		// NOT per IP for the showroom counter: every customer's code there is
		// sent from the same staff screen on the same connection, so an IP cap
		// would lock the showroom out for the day after a handful of customers.
		// Staff are signed-in admins; the per-phone cap still applies.
		$count_ip  = 'showroom' !== $purpose;
		$phone_key = self::RL_PHONE . md5( $canonical );
		$ip_key    = self::RL_IP . md5( self::client_ip() );
		// 1.120.2: the two caps are separate numbers. Per NUMBER stays the
		// shared max_per_day (10) — it protects one customer from SMS flooding.
		// Per CONNECTION is the app's own, higher setting (default 50): mobile
		// operators put many customers behind one public IP, and one shared
		// cap of 10 locked strangers out of login together.
		$max_phone = (int) $cfg['max_per_day'];
		// Never below the per-number cap: before 1.120.2 both caps were that one
		// number, so a site that had raised it (say to 100) must not see its
		// connection cap DROP to the new default of 50 on upgrade.
		$max_ip    = max( (int) ( $cfg['max_per_ip_day'] ?? 0 ), $max_phone );
		$limited = array(
			'ok'      => false,
			'code'    => 'rate_limited',
			'message' => 'Daily OTP limit reached. Please try again tomorrow.',
		);
		if ( ( $max_phone > 0 && (int) get_transient( $phone_key ) >= $max_phone )
			|| ( $count_ip && $max_ip > 0 && (int) get_transient( $ip_key ) >= $max_ip ) ) {
			return $limited;
		}

		// ⚠️ 1.125.2 (audit): the checks above READ a transient and the lines
		// below WRITE it back, so a burst of requests sent at the same moment all
		// read "nothing sent yet" and every one of them texted — the 30-second
		// wait and both daily caps did not hold against a script (SMS cost, and
		// a stranger's phone flooded). Each send now CLAIMS rows in the tries
		// table first, which only one request can win.
		$wait = max( 1, (int) $cfg['resend_wait'] );
		$lock = self::claim_send_lock( $store, $wait );
		if ( $lock > 0 ) {
			return array(
				'ok'          => false,
				'code'        => 'resend_wait',
				'message'     => 'Please wait before requesting another code.',
				'resend_wait' => $lock,
			);
		}
		$day = current_time( 'Ymd' );
		if ( $max_phone > 0 && 0 === self::claim_slot( 'rlp|' . $canonical . '|' . $day, $max_phone, (int) get_transient( $phone_key ) + 1 ) ) {
			return $limited;
		}
		if ( $count_ip && $max_ip > 0 && 0 === self::claim_slot( 'rli|' . self::client_ip() . '|' . $day, $max_ip, (int) get_transient( $ip_key ) + 1 ) ) {
			return $limited;
		}

		$otp = self::generate( $cfg['otp_length'] );

		set_transient(
			$store,
			array(
				'otp_hash'  => self::hash_otp( $otp ),
				'expires'   => time() + (int) $cfg['otp_expiry'],
				'attempts'  => 0,
				'last_sent' => time(),
				// Names this code's try-slots (claim_attempt). A new code gets
				// new slots, so it is never locked by the last code's tries.
				'nonce'     => wp_generate_password( 16, false, false ),
			),
			(int) $cfg['otp_expiry'] + 60
		);

		set_transient( $phone_key, ( (int) get_transient( $phone_key ) ) + 1, DAY_IN_SECONDS );
		if ( $count_ip ) {
			set_transient( $ip_key, ( (int) get_transient( $ip_key ) ) + 1, DAY_IN_SECONDS );
		}

		if ( self::dev_mode() ) {
			return array(
				'ok'         => true,
				'code'       => 'sent',
				'message'    => 'DEV MODE: OTP not sent by SMS.',
				'expires_in' => (int) $cfg['otp_expiry'],
				'dev_otp'    => $otp,
			);
		}

		$minutes  = max( 1, (int) round( (int) $cfg['otp_expiry'] / 60 ) );
		$template = 'purchase' === $purpose
			? '[otp] is your AUN Care code to confirm this number and find your purchases. Valid [min] min. Do not share it.'
			: (string) $cfg['sms_template'];
		// Read out at the counter, so it says exactly that — a code a customer is
		// asked for on a PHONE CALL is how scams work, and this makes it plain.
		if ( 'showroom' === $purpose ) {
			$template = '[otp] is your code to use your AUN rewards at our showroom. Tell it only to AUN staff at the counter, in person. Valid [min] min.';
		}
		// The website's warranty form and spare-parts form confirm the number a
		// projector is registered to (warranty plugin 3.0.2 / spare parts 0.51.3).
		if ( 'register' === $purpose ) {
			$template = '[otp] is your AUN code to register your projector. Valid [min] min. Do not share it.';
		}
		$body     = str_replace(
			array( '[site]', '[otp]', '[min]' ),
			array( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $otp, (string) $minutes ),
			$template
		);

		$body = self::append_app_hash( $body, $app_hash );

		$sent = AUN_App_SMS::send( $canonical, $body );
		if ( ! $sent['success'] ) {
			delete_transient( $store );
			self::release_send_lock( $store );
			return array(
				'ok'      => false,
				'code'    => 'sms_failed',
				'message' => 'Could not send the SMS. Please try again.',
			);
		}

		return array(
			'ok'         => true,
			'code'       => 'sent',
			'message'    => 'OTP sent.',
			'expires_in' => (int) $cfg['otp_expiry'],
		);
	}

	/**
	 * Verify a submitted OTP for a canonical phone.
	 *
	 * @param string $canonical 8801XXXXXXXXX
	 * @param string $otp       Submitted code.
	 * @return array{ok:bool,code:string,message:string}
	 */
	public static function verify( $canonical, $otp, $purpose = '' ) {
		if ( class_exists( 'AUN_App_Review_Login' ) && AUN_App_Review_Login::applies( $canonical, $purpose ) ) {
			return AUN_App_Review_Login::verify( $otp );
		}
		$cfg = aun_app_api_otp_settings();
		$key = self::store_key( $canonical, $purpose );

		$data = get_transient( $key );
		if ( ! is_array( $data ) || empty( $data['otp_hash'] ) ) {
			return array(
				'ok'      => false,
				'code'    => 'no_otp',
				'message' => 'No active code. Please request a new one.',
			);
		}

		if ( time() > (int) $data['expires'] ) {
			delete_transient( $key );
			self::release_send_lock( $key ); // used up: a new code may be asked for at once, as before
			return array(
				'ok'      => false,
				'code'    => 'expired',
				'message' => 'The code has expired. Please request a new one.',
			);
		}

		// One IP typing wrong codes for many numbers (1.120.0). Not for the
		// showroom counter: every customer there is served from one staff
		// screen on one connection (same reason request() skips its IP cap).
		$count_ip = 'showroom' !== sanitize_key( (string) $purpose );
		$ip_key   = self::VF_IP . md5( self::client_ip() );
		if ( $count_ip && (int) get_transient( $ip_key ) >= self::MAX_WRONG_PER_IP_HOUR ) {
			return array(
				'ok'      => false,
				'code'    => 'rate_limited',
				'message' => 'Too many wrong codes. Please try again in an hour.',
			);
		}

		$max = max( 1, (int) $cfg['max_attempts'] );

		// ⚠️ 1.120.0: every try now CLAIMS a numbered slot (1..max) in the
		// database before the code is compared. The old counter read the
		// transient, added one and wrote it back — so many guesses sent at the
		// same moment all read "0 tries" and all got compared, turning the
		// 5-try limit into as many tries as a script could fire at once.
		// A slot can only be claimed once, so the limit now holds.
		$slot = self::claim_attempt( $key, $data, $max );
		if ( 0 === $slot ) {
			delete_transient( $key );
			self::release_send_lock( $key ); // used up: a new code may be asked for at once, as before
			return array(
				'ok'      => false,
				'code'    => 'locked',
				'message' => 'Too many wrong tries. Please request a new code.',
			);
		}

		if ( hash_equals( (string) $data['otp_hash'], self::hash_otp( $otp ) ) ) {
			delete_transient( $key );
			self::release_send_lock( $key ); // used up: a new code may be asked for at once, as before
			return array(
				'ok'      => true,
				'code'    => 'verified',
				'message' => 'OK',
			);
		}

		if ( $count_ip ) {
			set_transient( $ip_key, (int) get_transient( $ip_key ) + 1, HOUR_IN_SECONDS );
		}

		if ( $slot >= $max ) {
			delete_transient( $key );
			self::release_send_lock( $key ); // used up: a new code may be asked for at once, as before
			return array(
				'ok'      => false,
				'code'    => 'locked',
				'message' => 'Too many wrong tries. Please request a new code.',
			);
		}

		return array(
			'ok'      => false,
			'code'    => 'mismatch',
			'message' => 'Wrong code. Please try again.',
		);
	}

	/** Table of claimed try-slots (one row per try of one code). */
	public static function tries_table() {
		global $wpdb;
		return $wpdb->prefix . 'aun_app_otp_tries';
	}

	/**
	 * Claim the next free try for this code: 1..$max, or 0 when all are used.
	 *
	 * Each slot is a primary-key row, so two requests can never claim the same
	 * one, however close together they arrive. If the table is missing (an
	 * upgrade that has not run yet) this falls back to the old counter in the
	 * code's own transient, so logins keep working either way.
	 *
	 * @param string $key  The code's transient key.
	 * @param array  $data The code's stored data.
	 * @param int    $max  Tries allowed.
	 * @return int
	 */
	private static function claim_attempt( $key, array $data, $max ) {
		global $wpdb;
		$table = self::tries_table();
		$code  = md5( $key . '|' . ( ! empty( $data['nonce'] ) ? (string) $data['nonce'] : (string) $data['otp_hash'] ) );
		$now   = time();

		for ( $n = 1; $n <= $max; $n++ ) {
			$suppress = $wpdb->suppress_errors( true );
			$wpdb->last_error = '';
			$done     = $wpdb->query( $wpdb->prepare(
				"INSERT IGNORE INTO $table (code_key, slot, created) VALUES (%s, %d, %d)",
				$code,
				$n,
				$now
			) );
			$error    = (string) $wpdb->last_error;
			$wpdb->suppress_errors( $suppress );

			if ( '' !== $error || false === $done ) {
				// No table: the pre-1.120.0 counter.
				$tries = (int) ( $data['attempts'] ?? 0 ) + 1;
				if ( $tries > $max ) {
					return 0;
				}
				$data['attempts'] = $tries;
				set_transient( $key, $data, max( 60, (int) $data['expires'] - time() ) );
				return $tries;
			}
			if ( 1 === (int) $done ) {
				return $n;
			}
		}
		return 0;
	}

	/**
	 * Claim the next free one of $max numbered slots named by $name (1.125.2).
	 * Same race-proof rows as claim_attempt(): a slot is a primary key, so two
	 * requests can never both take it. $from is where to start looking (the
	 * old transient counter), so a normal request costs one query.
	 *
	 * @return int Slot claimed (1..$max), 0 = all taken, -1 = no table (the
	 *             caller's transient check, already made, is all there is).
	 */
	public static function claim_slot( $name, $max, $from = 1 ) {
		global $wpdb;
		$table = self::tries_table();
		$now   = time();
		$max   = (int) $max;
		for ( $n = max( 1, (int) $from ); $n <= $max; $n++ ) {
			// The slot column is a tinyint: 250 slots per row key.
			$code     = md5( 'slot|' . $name . '|' . intdiv( $n - 1, 250 ) );
			$suppress = $wpdb->suppress_errors( true );
			$wpdb->last_error = '';
			$done     = $wpdb->query( $wpdb->prepare(
				"INSERT IGNORE INTO $table (code_key, slot, created) VALUES (%s, %d, %d)",
				$code,
				( ( $n - 1 ) % 250 ) + 1,
				$now
			) );
			$error    = (string) $wpdb->last_error;
			$wpdb->suppress_errors( $suppress );
			if ( '' !== $error || false === $done ) {
				return -1;
			}
			if ( 1 === (int) $done ) {
				return $n;
			}
		}
		return 0;
	}

	/**
	 * The "wait before asking again" lock for one code store (1.125.2).
	 *
	 * @return int 0 = this request may send; else seconds still to wait.
	 */
	private static function claim_send_lock( $store, $wait ) {
		global $wpdb;
		$table = self::tries_table();
		$code  = md5( 'send|' . $store );
		$now   = time();
		$suppress = $wpdb->suppress_errors( true );
		$wpdb->last_error = '';
		// An old lock (its wait is over) is cleared first; a live one stays, so
		// of several requests at once exactly one INSERT succeeds.
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE code_key = %s AND created <= %d", $code, $now - $wait ) );
		$done  = $wpdb->query( $wpdb->prepare(
			"INSERT IGNORE INTO $table (code_key, slot, created) VALUES (%s, 1, %d)",
			$code,
			$now
		) );
		$error = (string) $wpdb->last_error;
		$wpdb->suppress_errors( $suppress );
		if ( '' !== $error || false === $done || 1 === (int) $done ) {
			return 0; // claimed (or no table: the transient check already ran)
		}
		$at = (int) $wpdb->get_var( $wpdb->prepare( "SELECT created FROM $table WHERE code_key = %s", $code ) );
		return max( 1, $at + $wait - $now );
	}

	/** The SMS did not go: the customer may ask again straight away. */
	private static function release_send_lock( $store ) {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::tries_table() . ' WHERE code_key = %s', md5( 'send|' . $store ) ) );
		$wpdb->suppress_errors( $suppress );
	}

	/** Drop try-slots of codes long expired (daily cron). */
	public static function purge_tries() {
		global $wpdb;
		$table = self::tries_table();
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE created < %d", time() - DAY_IN_SECONDS ) );
	}
}

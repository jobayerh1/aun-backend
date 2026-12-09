<?php
/**
 * Bangladeshi phone-number helpers.
 *
 * Same canonicalisation rules as the AUN Alpha SMS OTP Login plugin so both login
 * surfaces (website + app) match the same accounts. Kept as an independent copy so
 * this plugin works even if that plugin is deactivated.
 *
 * @package AUN_App_API
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class AUN_App_Phone {

	/**
	 * Normalize any Bangladeshi mobile input to the canonical 8801XXXXXXXXX form,
	 * or false if it is not a valid BD mobile.
	 *
	 * Accepts: 01712345678, +8801712345678, 8801712345678, 1712345678, with spaces/dashes.
	 *
	 * @param string $raw Raw user input.
	 * @return string|false
	 */
	public static function normalize( $raw ) {
		$digits = preg_replace( '/\D+/', '', (string) $raw );
		if ( '' === $digits ) {
			return false;
		}

		if ( 0 === strpos( $digits, '880' ) ) {
			$local = '0' . substr( $digits, 3 );
		} elseif ( 0 === strpos( $digits, '88' ) && strlen( $digits ) >= 13 ) {
			$local = substr( $digits, 2 );
		} elseif ( 0 === strpos( $digits, '0' ) ) {
			$local = $digits;
		} elseif ( 10 === strlen( $digits ) && '1' === $digits[0] ) {
			$local = '0' . $digits;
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

		return '88' . $local;
	}

	/**
	 * All stored-format variants of a canonical number, for matching data saved by
	 * different plugins/eras (Alpha saves 13-digit, CF7 warranty forms saved 11-digit, ...).
	 *
	 * @param string $canonical 8801XXXXXXXXX
	 * @return string[]
	 */
	public static function variants( $canonical ) {
		$local11 = substr( $canonical, 2 );
		$local10 = substr( $local11, 1 );

		return array_values(
			array_unique(
				array(
					$canonical,
					'+' . $canonical,
					$local11,
					$local10,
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
	public static function mask( $canonical ) {
		$local = substr( (string) $canonical, 2 );
		if ( strlen( $local ) < 5 ) {
			return $local;
		}
		return substr( $local, 0, 3 ) . str_repeat( '*', strlen( $local ) - 5 ) . substr( $local, -2 );
	}

	/**
	 * Find the accounts this number belongs to: app-verified first, then website
	 * accounts whose billing_phone or mobile_phone matches (see 1.120.0 note).
	 *
	 * @param string $canonical 8801XXXXXXXXX
	 * @return WP_User[]
	 */
	public static function find_users( $canonical ) {
		$variants   = self::variants( $canonical );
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

		// 1.120.0: accounts that PROVED this number in the app come first, and
		// an account that proved a DIFFERENT number is left out even when its
		// website billing phone says this one — that field is free text, so it
		// is the account's own word, not proof. Without this, typing someone
		// else's number into "billing phone" got you their push notices,
		// transfer requests and reward look-ups. Website-only accounts (never
		// signed in to the app) still match by billing/mobile phone as before.
		$verified = self::verified_users( $canonical );

		$seen   = array();
		$unique = array();
		foreach ( array_merge( (array) $verified, (array) $query->get_results() ) as $user ) {
			if ( in_array( (int) $user->ID, $seen, true ) ) {
				continue;
			}
			$own = self::verified_phone( $user->ID );
			if ( '' !== $own && $own !== self::normalize( $canonical ) ) {
				continue;
			}
			$seen[]   = (int) $user->ID;
			$unique[] = $user;
		}

		return $unique;
	}

	/**
	 * Website accounts whose billing/mobile phone matches, ignoring app proof.
	 * Only for login_user(), which applies its own evidence rules.
	 *
	 * @param string $canonical 8801XXXXXXXXX
	 * @return WP_User[]
	 */
	private static function find_users_by_profile( $canonical ) {
		$meta_query = array( 'relation' => 'OR' );
		foreach ( array( 'billing_phone', 'mobile_phone' ) as $key ) {
			foreach ( self::variants( $canonical ) as $value ) {
				$meta_query[] = array( 'key' => $key, 'value' => $value, 'compare' => '=' );
			}
		}
		$query = new WP_User_Query( array(
			'meta_query'  => $meta_query,
			'number'      => 10,
			'count_total' => false,
			'fields'      => 'all',
			'orderby'     => 'ID',
			'order'       => 'ASC',
		) );
		return (array) $query->get_results();
	}

	/**
	 * Canonical phone of a WP user (from billing_phone, falling back to mobile_phone).
	 *
	 * @param int $user_id User ID.
	 * @return string|false
	 */
	public static function user_phone( $user_id ) {
		// 1.120.0: the number this account PROVED in the app comes first.
		//
		// ⚠️ This used to be the website billing phone, which the customer can
		// type anything into (My Account → Addresses) and which WooCommerce
		// overwrites at checkout. Every app request takes "whose projectors,
		// repairs and parts orders" from this number — so changing it on the
		// website showed another person's projectors in the app, and ordering
		// a gift with the recipient's phone quietly did the same by accident.
		// Billing/mobile phone remain the fallback for accounts that have never
		// signed in to the app.
		$verified = self::verified_phone( $user_id );
		if ( '' !== $verified ) {
			return $verified;
		}
		foreach ( array( 'billing_phone', 'mobile_phone' ) as $key ) {
			$raw = get_user_meta( $user_id, $key, true );
			if ( '' !== $raw ) {
				$canonical = self::normalize( $raw );
				if ( $canonical ) {
					return $canonical;
				}
			}
		}
		return false;
	}

	/** User meta: the number this account signed in to the app with (OTP-verified). */
	const VERIFIED_META = 'aun_app_phone';

	/** User meta: when that number was last verified. */
	const VERIFIED_AT = 'aun_app_phone_at';

	/**
	 * The number this account last proved by an app OTP, or ''.
	 *
	 * @param int $user_id User id.
	 * @return string 8801XXXXXXXXX or ''.
	 */
	public static function verified_phone( $user_id ) {
		$raw = (string) get_user_meta( (int) $user_id, self::VERIFIED_META, true );
		if ( '' === $raw ) {
			return '';
		}
		$canonical = self::normalize( $raw );
		return $canonical ? $canonical : '';
	}

	/**
	 * Record that this account just proved this number (an app OTP login).
	 *
	 * @param int    $user_id   User id.
	 * @param string $canonical 8801XXXXXXXXX.
	 */
	public static function mark_verified( $user_id, $canonical ) {
		$canonical = self::normalize( $canonical );
		if ( ! $canonical || (int) $user_id < 1 ) {
			return;
		}
		update_user_meta( (int) $user_id, self::VERIFIED_META, $canonical );
		update_user_meta( (int) $user_id, self::VERIFIED_AT, time() );
	}

	/**
	 * Accounts that proved this number in the app, in ONE order shared by
	 * login_user() and find_users(), so the account the app signs in to is
	 * also the one rewards, transfers and notices pick as "this number's":
	 * the most recently verified first; on a tie (the upgrade stamp gives
	 * every account the same moment) the username order the login always used.
	 *
	 * @param string $canonical 8801XXXXXXXXX.
	 * @return WP_User[]
	 */
	private static function verified_users( $canonical ) {
		$canonical = self::normalize( $canonical );
		if ( ! $canonical ) {
			return array();
		}
		$users = (array) get_users( array(
			'meta_key'    => self::VERIFIED_META,
			'meta_value'  => $canonical,
			'number'      => 10,
			'count_total' => false,
			'orderby'     => 'login',
			'order'       => 'ASC',
		) );
		$at = array();
		foreach ( $users as $u ) {
			$at[ $u->ID ] = (int) get_user_meta( $u->ID, self::VERIFIED_AT, true );
		}
		usort( $users, function ( $a, $b ) use ( $at ) {
			$by_time = $at[ $b->ID ] <=> $at[ $a->ID ];
			return 0 !== $by_time ? $by_time : strcasecmp( $a->user_login, $b->user_login );
		} );
		return $users;
	}

	/**
	 * The account an app OTP login for this number belongs to, or null for
	 * "create a new one".
	 *
	 * 1.120.0. Before this, the login took the FIRST website account whose
	 * billing or mobile phone matched — a field any customer can type any
	 * number into. Someone could put another person's number on their own
	 * website account, and that person's first app login (their projectors,
	 * parts orders, reward coupons) landed in an account the other person
	 * holds the password for. Now, in order:
	 *
	 *  1. An account that already PROVED this number in the app (every app
	 *     user, after the 1.120.0 upgrade stamp) — the most recent one.
	 *  2. A website account that never signed in to the app, matched by its
	 *     phone, and only with evidence the number is really theirs: one of
	 *     its own orders, delivered, carries this number. Staff accounts are
	 *     never taken over this way.
	 *  3. Otherwise null: the caller creates a fresh customer account.
	 *
	 * An account already verified on a DIFFERENT number is never taken, even
	 * when its billing phone matches.
	 *
	 * @param string $canonical 8801XXXXXXXXX (already OTP-verified).
	 * @return WP_User|null
	 */
	public static function login_user( $canonical ) {
		$canonical = self::normalize( $canonical );
		if ( ! $canonical ) {
			return null;
		}

		$stamped = self::verified_users( $canonical );
		if ( $stamped ) {
			return $stamped[0];
		}

		foreach ( self::find_users_by_profile( $canonical ) as $user ) {
			if ( '' !== self::verified_phone( $user->ID ) ) {
				continue; // proved another number: not this person's account
			}
			if ( self::is_staff( $user ) ) {
				continue;
			}
			if ( self::has_delivered_order( $user->ID, $canonical ) ) {
				return $user;
			}
		}
		return null;
	}

	/** Staff accounts (anyone who can edit content or run the shop). */
	public static function is_staff( $user ) {
		return $user instanceof WP_User
			&& ( user_can( $user, 'edit_posts' ) || user_can( $user, 'manage_woocommerce' ) || user_can( $user, 'manage_options' ) );
	}

	/**
	 * Has this account a delivered order whose billing phone is this number?
	 *
	 * Each order's own status and phone are re-checked: wc_get_orders()
	 * silently drops a status it does not know (see AUN_App_Referrals).
	 *
	 * @param int    $user_id   User id.
	 * @param string $canonical 8801XXXXXXXXX.
	 * @return bool
	 */
	public static function has_delivered_order( $user_id, $canonical ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return false;
		}
		$want   = array( 'completed', 'delivered' );
		$orders = wc_get_orders( array(
			'customer_id' => (int) $user_id,
			'status'      => array_map( function ( $s ) { return 'wc-' . $s; }, $want ),
			'limit'       => 20,
		) );
		foreach ( (array) $orders as $o ) {
			if ( is_a( $o, 'WC_Order' ) && in_array( $o->get_status(), $want, true )
				&& self::normalize( (string) $o->get_billing_phone() ) === $canonical ) {
				return true;
			}
		}
		return false;
	}
}

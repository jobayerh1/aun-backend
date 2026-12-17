<?php
/**
 * The numbers on the AUN App dashboard (1.126.11).
 *
 * Every figure comes from data the plugin already keeps — nothing new is
 * collected about anyone:
 *
 *   • ACTIVE accounts  — `aun_app_tokens.last_used`, refreshed (at most hourly)
 *     whenever a logged-in app talks to the site. "93 App Users" on the old
 *     dashboard was every login that had not EXPIRED yet (180 days), which
 *     includes people who uninstalled months ago; this counts use.
 *   • VERSIONS / DAILY — the app's own `app_open` event (first-party, see
 *     AUN_App_Events). It carries the version name, the account id when
 *     logged in, and from app 2.8.4 `store` = play | other (where the copy was
 *     installed from). Logged-out opens are counted as opens, never as people:
 *     there is deliberately no device id to count them by.
 *   • NEEDS ATTENTION  — the same counts the Repairs / Bug Reports / Spare Parts
 *     pages work from.
 *
 * All dates are compared as site-local strings, because every table here
 * stores `current_time( 'mysql' )`.
 *
 * @package AUN_App_API
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class AUN_App_Insights {

	/** User meta: when this account first logged in to the app (site-local). */
	const FIRST_LOGIN_META = '_aun_app_first_login';

	/** The first version published on Google Play (2.8.1+155, 2026-12-15). */
	const FIRST_PLAY_VERSION = '2.8.1';

	/** Site-local "now minus N days" as a mysql datetime string. */
	public static function ago( $days ) {
		return gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - (int) round( $days * DAY_IN_SECONDS ) );
	}

	/** Start of today (site-local). */
	public static function today_start() {
		return substr( current_time( 'mysql' ), 0, 10 ) . ' 00:00:00';
	}

	/* ───────────────────────────── people ───────────────────────────── */

	/**
	 * Accounts that used the app since $since (a mysql datetime).
	 */
	public static function active_since( $since ) {
		global $wpdb;
		$t = aun_app_api_tokens_table();
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT user_id) FROM $t WHERE last_used >= %s",
			$since
		) );
	}

	/** Accounts with at least one login that has not expired. */
	public static function accounts_total() {
		global $wpdb;
		$t = aun_app_api_tokens_table();
		return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT user_id) FROM $t" );
	}

	/**
	 * Accounts whose FIRST app login was in the last $days days.
	 *
	 * From 1.126.11 the first login is stamped on the account (user meta), so it
	 * survives the login expiring. Accounts from before that fall back to their
	 * oldest login still on record — the best the data allows.
	 */
	public static function new_accounts( $days = 30 ) {
		global $wpdb;
		$t    = aun_app_api_tokens_table();
		$rows = (array) $wpdb->get_results( "SELECT user_id, MIN(created_at) AS first_at FROM $t GROUP BY user_id" );
		if ( ! $rows ) {
			return 0;
		}
		update_meta_cache( 'user', array_map( function ( $r ) { return (int) $r->user_id; }, $rows ) );

		$cut = self::ago( $days );
		$n   = 0;
		foreach ( $rows as $r ) {
			$first = (string) get_user_meta( (int) $r->user_id, self::FIRST_LOGIN_META, true );
			if ( '' === $first ) {
				$first = (string) $r->first_at;
			}
			if ( $first >= $cut ) {
				$n++;
			}
		}
		return $n;
	}

	/** Called when a login is issued: remember the account's first app login. */
	public static function stamp_first_login( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id > 0 && '' === (string) get_user_meta( $user_id, self::FIRST_LOGIN_META, true ) ) {
			add_user_meta( $user_id, self::FIRST_LOGIN_META, current_time( 'mysql' ), true );
		}
	}

	/** Phones that can receive a push right now (one FCM token = one phone). */
	public static function push_reachable() {
		global $wpdb;
		$t = aun_app_api_tokens_table();
		return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT fcm_token) FROM $t WHERE fcm_token <> ''" );
	}

	/* ──────────────────────────── app opens ──────────────────────────── */

	/** Every app_open in the window, oldest first. */
	private static function opens( $days ) {
		global $wpdb;
		$t = AUN_App_Events::table();
		return (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT user_id, app_version, params, created_at FROM $t
			 WHERE event = 'app_open' AND created_at >= %s
			 ORDER BY created_at ASC, id ASC",
			self::ago( $days )
		) );
	}

	/** "play" | "other" | "" from an event's params JSON. */
	private static function store_of( $params ) {
		$p = json_decode( (string) $params, true );
		$s = is_array( $p ) && isset( $p['store'] ) ? (string) $p['store'] : '';
		return in_array( $s, array( 'play', 'other' ), true ) ? $s : '';
	}

	/**
	 * App versions in use over the window.
	 *
	 * A person is counted ONCE, under the version of their most recent open —
	 * someone who updated mid-month is on the new version, not on both.
	 *
	 * @return array {rows: [{version, people, opens, play, other, share}], people, opens, anon_opens}
	 */
	public static function versions( $days = 30 ) {
		$opens   = self::opens( $days );
		$last    = array(); // user_id => [version, store]
		$by_ver  = array();
		$anon    = 0;

		foreach ( $opens as $o ) {
			$v = trim( (string) $o->app_version );
			$v = '' === $v ? '?' : $v;
			if ( ! isset( $by_ver[ $v ] ) ) {
				$by_ver[ $v ] = array( 'version' => $v, 'people' => 0, 'opens' => 0, 'play' => 0, 'other' => 0, 'share' => 0 );
			}
			$by_ver[ $v ]['opens']++;
			$uid = (int) $o->user_id;
			if ( $uid > 0 ) {
				$last[ $uid ] = array( $v, self::store_of( $o->params ) );
			} else {
				$anon++;
			}
		}

		foreach ( $last as $vs ) {
			$by_ver[ $vs[0] ]['people']++;
			if ( '' !== $vs[1] ) {
				$by_ver[ $vs[0] ][ $vs[1] ]++;
			}
		}

		$people = count( $last );
		foreach ( $by_ver as &$r ) {
			$r['share'] = $people > 0 ? (int) round( 100 * $r['people'] / $people ) : 0;
		}
		unset( $r );

		uksort( $by_ver, function ( $a, $b ) {
			if ( '?' === $a ) {
				return 1;
			}
			if ( '?' === $b ) {
				return -1;
			}
			return version_compare( $b, $a );
		} );

		return array(
			'rows'       => array_values( $by_ver ),
			'people'     => $people,
			'opens'      => count( $opens ),
			'anon_opens' => $anon,
		);
	}

	/**
	 * One entry per day for the last $days days (today last), zero-filled.
	 *
	 * @return array[] {date, people, opens}
	 */
	public static function daily( $days = 30 ) {
		$days  = max( 1, (int) $days );
		$today = strtotime( substr( current_time( 'mysql' ), 0, 10 ) . ' 00:00:00' );
		$out   = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d         = gmdate( 'Y-m-d', $today - $i * DAY_IN_SECONDS );
			$out[ $d ] = array( 'date' => $d, 'people' => array(), 'opens' => 0 );
		}
		foreach ( self::opens( $days ) as $o ) {
			$d = substr( (string) $o->created_at, 0, 10 );
			if ( ! isset( $out[ $d ] ) ) {
				continue;
			}
			$out[ $d ]['opens']++;
			if ( (int) $o->user_id > 0 ) {
				$out[ $d ]['people'][ (int) $o->user_id ] = true;
			}
		}
		foreach ( $out as &$row ) {
			$row['people'] = count( $row['people'] );
		}
		unset( $row );
		return array_values( $out );
	}

	/** Plain-English names for the usage events shown as "top features". */
	public static function feature_label( $event ) {
		$labels = array(
			'service_opened'        => 'Opened a service',
			'home_strip_tap'        => 'Tapped a Home shortcut',
			'finder_started'        => 'Started "Help me choose"',
			'finder_result'         => 'Got a "Help me choose" result',
			'finder_product_opened' => 'Opened a recommended projector',
			'parts_form_opened'     => 'Opened the spare-parts form',
			'parts_submitted'       => 'Sent a spare-parts request',
			'quote_answered'        => 'Answered a quote',
			'pay_started'           => 'Started a payment',
			'pay_finished'          => 'Finished a payment',
			'content_opened'        => 'Opened a manual or firmware',
			'watch_opened'          => 'Watched a video guide',
			'notification_opened'   => 'Opened a notification',
			'app_problem'           => 'Hit an app problem',
		);
		return isset( $labels[ $event ] ) ? $labels[ $event ] : '';
	}

	/**
	 * The most-used features over $days days (app_open/login and internal
	 * steps left out — they are not features).
	 *
	 * @return array[] {label, hits, people}
	 */
	public static function top_features( $days = 7, $limit = 6 ) {
		$out = array();
		foreach ( AUN_App_Events::totals( $days ) as $r ) {
			$label = self::feature_label( (string) $r->event );
			if ( '' === $label ) {
				continue;
			}
			$out[] = array( 'label' => $label, 'hits' => (int) $r->hits, 'people' => (int) $r->people );
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/* ───────────────────────── needs attention ───────────────────────── */

	/**
	 * Work waiting on staff, each with where to deal with it.
	 *
	 * @return array[] {label, count, url, icon}
	 */
	public static function attention() {
		global $wpdb;
		$items = array();

		$rt        = AUN_App_Services::repairs_table();
		$items[]   = array(
			'label' => 'Repair requests waiting for approval',
			'count' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $rt WHERE status = 'submitted'" ),
			'url'   => admin_url( 'admin.php?page=aun-app-repairs' ),
			'icon'  => 'admin-tools',
		);

		$ft      = $wpdb->prefix . 'aun_app_feedback';
		$items[] = array(
			'label' => 'New bug reports',
			'count' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $ft WHERE status = 'new'" ),
			'url'   => admin_url( 'admin.php?page=aun-app-feedback' ),
			'icon'  => 'warning',
		);

		if ( class_exists( 'AUN_SP_Requests' ) && method_exists( 'AUN_SP_Requests', 'nav_counts' ) ) {
			$c       = AUN_SP_Requests::nav_counts();
			$items[] = array(
				'label' => 'Spare-part requests needing your move',
				'count' => (int) ( $c['action'] ?? 0 ),
				'url'   => admin_url( 'admin.php?page=aun-sp' ),
				'icon'  => 'admin-generic',
			);
		}

		return $items;
	}
}

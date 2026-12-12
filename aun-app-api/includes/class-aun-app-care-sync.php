<?php
/**
 * Care reminders: tells the ERP who owns each projector (1.121.0).
 *
 * The ERP runs ONE care course per owner (SMS + this app), but only the website knows the
 * owners of DEALER-sold projectors and of projectors that changed hands. This class keeps the
 * ERP told, by comparing STATE rather than hooking every form:
 *
 *   wanted = every approved warranty registration (website, app, spare-parts form, transfers,
 *            take-overs — they all end up as an approved row) + every projector linked to an
 *            app account (direct purchases)
 *   told   = what the ERP has confirmed, one row per serial in {prefix}aun_app_care_sync
 *
 * Every 10 minutes the difference is sent (POST /api/aun-care/ownership): a new or changed
 * owner as `set`, an owner who is gone (released, rejected, deleted, removed from the app) as
 * `end`. A row is only marked told after the ERP answered for it, so nothing is lost when the
 * ERP is down: the next run sends it again with the same event id (the ERP replays it).
 *
 * ⚠️ A changed phone number on a projector is a NEW owner to the ERP (full course). Same
 * person on a new number hears the course twice; a new owner is never left untold.
 * ⚠️ Direct buyers who never use the app are not here at all: the ERP knows them from the
 * sale. An `end` is only ever sent for a serial this site told the ERP about.
 */

defined( 'ABSPATH' ) || exit;

class AUN_App_Care_Sync {

	const BATCH       = 100;
	/**
	 * Requests per run. ⚠️ The ERP allows 60 API calls a minute per IP, and this website's
	 * app lookups (customers adding projectors, warranty checks) come from the same IP. A
	 * large first sync must never use that up: 8 × 100 = 800 owners per run, every 10 min.
	 */
	const MAX_REQUESTS = 8;
	const LAST_OPTION = 'aun_app_care_sync_last';
	const HOOK        = 'aun_app_care_sync';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'aun_app_care_sync';
	}

	/** The ERP's care key: wp-config AUN_CARE_SECRET, else the Settings field. */
	public static function secret() {
		if ( defined( 'AUN_CARE_SECRET' ) && '' !== (string) AUN_CARE_SECRET ) {
			return (string) AUN_CARE_SECRET;
		}
		$opts = function_exists( 'aun_app_api_get_options' ) ? aun_app_api_get_options() : array();
		return trim( (string) ( $opts['care_secret'] ?? '' ) );
	}

	/**
	 * Part of every event id. ⚠️ The ERP answers an event id it has seen with its FIRST
	 * answer. If this table were ever emptied, the per-serial counters would start again at 1
	 * and a new report could reuse an old id and be ignored. A fresh epoch whenever the table
	 * is empty makes every id new.
	 */
	public static function epoch() {
		global $wpdb;
		$epoch = (string) get_option( 'aun_app_care_epoch', '' );
		if ( '' === $epoch || ! (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() ) ) {
			$epoch = strtolower( wp_generate_password( 6, false, false ) );
			update_option( 'aun_app_care_epoch', $epoch, false );
		}
		return $epoch;
	}

	public static function configured() {
		return '' !== self::secret() && class_exists( 'AUN_App_ERP' ) && '' !== AUN_App_ERP::settings()['base'];
	}

	/** Last 10 digits of a Bangladeshi mobile, '' when it is not one. */
	public static function last10( $raw ) {
		$d = substr( preg_replace( '/\D+/', '', (string) $raw ), -10 );
		return ( 10 === strlen( $d ) && '1' === $d[0] ) ? $d : '';
	}

	/* ===================================================================== *
	 * What the ERP should know
	 * ===================================================================== */

	/**
	 * serial => [phone, name, purchase_date, source, wp_ref]
	 *
	 * @return array<string,array>
	 */
	public static function wanted() {
		global $wpdb;
		$out = array();

		if ( class_exists( 'AUN_App_Warranty' ) && AUN_App_Warranty::available() ) {
			$regs = (array) $wpdb->get_results(
				'SELECT id, serial, phone, customer_name, purchase_date FROM ' . AUN_App_Warranty::t_regs() . " WHERE status = 'approved' ORDER BY id ASC"
			);
			foreach ( $regs as $r ) {
				$serial = strtoupper( trim( (string) $r->serial ) );
				$phone  = self::last10( $r->phone );
				if ( '' === $serial || '' === $phone ) {
					continue;
				}
				$out[ $serial ] = array(
					'phone'         => $phone,
					'name'          => (string) $r->customer_name,
					'purchase_date' => self::date( $r->purchase_date ),
					'source'        => 'registration',
					'wp_ref'        => 'reg:' . (int) $r->id,
				);
			}
		}

		// Projectors linked to an app account. The account's number was proved by a code at
		// login, so it wins over a registration of the same serial (which should not exist).
		$devices = (array) $wpdb->get_results(
			'SELECT id, user_id, phone, serial, purchase_date FROM ' . aun_app_api_devices_table() . ' WHERE user_id > 0 ORDER BY id ASC'
		);
		foreach ( $devices as $d ) {
			$serial = strtoupper( trim( (string) $d->serial ) );
			$phone  = self::last10( $d->phone );
			if ( '' === $phone && class_exists( 'AUN_App_Phone' ) ) {
				$phone = self::last10( AUN_App_Phone::verified_phone( (int) $d->user_id ) );
			}
			if ( '' === $serial || '' === $phone ) {
				continue;
			}
			// ⚠️ 1.125.2 (audit): the name the customer typed in the app, never the
			// account's display name: for an account the app made, that is the phone
			// number, and it overwrote the real name the ERP had from the sale. Empty
			// = the ERP keeps the name it has.
			$out[ $serial ] = array(
				'phone'         => $phone,
				'name'          => class_exists( 'AUN_App_Profile' ) ? AUN_App_Profile::get_name( (int) $d->user_id ) : '',
				'purchase_date' => self::date( $d->purchase_date ),
				'source'        => 'app',
				'wp_ref'        => 'dev:' . (int) $d->id,
			);
		}

		return $out;
	}

	private static function date( $v ) {
		$v = substr( (string) $v, 0, 10 );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) && '0000-00-00' !== $v ? $v : '';
	}

	/** Did someone give this projector up (1.125.2)? A release marker, or any registration row. */
	private static function given_up( $serial ) {
		global $wpdb;
		if ( class_exists( 'AUN_App_Transfers' )
			&& $wpdb->get_var( $wpdb->prepare( 'SELECT serial FROM ' . AUN_App_Transfers::releases_table() . ' WHERE serial = %s', $serial ) ) ) {
			return true;
		}
		return class_exists( 'AUN_App_Warranty' ) && AUN_App_Warranty::available()
			&& (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . AUN_App_Warranty::t_regs() . ' WHERE serial = %s', $serial ) );
	}

	/** Why a serial is no longer wanted (for the ERP's history). */
	private static function end_reason( $serial ) {
		global $wpdb;
		if ( class_exists( 'AUN_App_Warranty' ) && AUN_App_Warranty::available() ) {
			$status = $wpdb->get_var( $wpdb->prepare(
				'SELECT status FROM ' . AUN_App_Warranty::t_regs() . ' WHERE serial = %s ORDER BY id DESC LIMIT 1',
				$serial
			) );
			if ( in_array( $status, array( 'released', 'rejected', 'duplicate', 'pending' ), true ) ) {
				return (string) $status;
			}
		}
		return 'removed';
	}

	/* ===================================================================== *
	 * The run
	 * ===================================================================== */

	/**
	 * The events that would bring the ERP up to date, oldest serial first.
	 *
	 * @return array[] each: event payload + '_hash'
	 */
	public static function pending_events() {
		global $wpdb;
		$wanted = self::wanted();
		$told   = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . self::table() ) as $row ) {
			$told[ (string) $row->serial ] = $row;
		}

		$events = array();
		$epoch  = self::epoch();
		foreach ( $wanted as $serial => $w ) {
			$t    = $told[ $serial ] ?? null;
			$hash = md5( 'set|' . $w['phone'] . '|' . $w['name'] . '|' . $w['purchase_date'] . '|' . $w['source'] );
			if ( $t && 'active' === $t->status && $t->hash === $hash ) {
				continue; // the ERP already has exactly this
			}
			if ( $t && $t->failed_hash === $hash ) {
				continue; // the ERP refused exactly this before; only a change retries it
			}
			$gen      = $t ? (int) $t->gen + 1 : 1;
			$events[] = array(
				'event_id'      => 'w' . $epoch . ':' . md5( $serial ) . ':' . $gen . ':' . substr( $hash, 0, 8 ),
				'type'          => 'set',
				'serial'        => (string) $serial,
				'phone'         => '0' . $w['phone'],
				'name'          => $w['name'],
				'purchase_date' => $w['purchase_date'],
				'source'        => $w['source'],
				'wp_ref'        => $w['wp_ref'],
				'_hash'         => $hash,
				'_gen'          => $gen,
			);
		}
		foreach ( $told as $serial => $t ) {
			if ( 'active' !== $t->status || isset( $wanted[ $serial ] ) ) {
				continue;
			}
			// ⚠️ 1.125.2 (audit): a projector the APP reported that is simply gone —
			// the customer deleted their app account (Play requires the option), so
			// its rows went with it. That is not "no longer mine": the ERP keeps the
			// owner it has (for a showroom sale, the buyer from the sale) and the SMS
			// reminders carry on. Only a sign that they gave it up ends it: the
			// release marker "Remove device" leaves, or a registration that ended.
			// (A new owner is a "set" from the wanted list, never an "end".)
			if ( 'app' === (string) $t->source && ! self::given_up( (string) $serial ) ) {
				continue;
			}
			$hash = md5( 'end|' . $t->phone );
			if ( $t->failed_hash === $hash ) {
				continue;
			}
			$gen      = (int) $t->gen + 1;
			$events[] = array(
				'event_id' => 'w' . $epoch . ':' . md5( $serial ) . ':' . $gen . ':' . substr( $hash, 0, 8 ),
				'type'     => 'end',
				'serial'   => (string) $serial,
				'phone'    => '0' . $t->phone,
				'reason'   => self::end_reason( $serial ),
				'_hash'    => $hash,
				'_gen'     => $gen,
				'_phone'   => $t->phone,
			);
		}
		return $events;
	}

	/**
	 * Bring the ERP up to date (cron every 10 minutes, and the "Sync now" button).
	 *
	 * @param int $budget Seconds to spend at most.
	 * @return array{ok:bool,sent:int,refused:int,left:int,message:string}
	 */
	public static function run( $budget = 25 ) {
		if ( ! self::configured() ) {
			return self::finish( array( 'ok' => false, 'sent' => 0, 'refused' => 0, 'left' => 0, 'message' => 'Not set up: the ERP care key is empty.' ) );
		}
		$lock = 'aun_app_care_sync_lock';
		if ( get_transient( $lock ) ) {
			return array( 'ok' => false, 'sent' => 0, 'refused' => 0, 'left' => 0, 'message' => 'A sync is already running.' );
		}
		set_transient( $lock, 1, 5 * MINUTE_IN_SECONDS );

		$events  = self::pending_events();
		$start   = microtime( true );
		$sent    = 0;
		$refused = 0;
		$message = '';
		$ok      = true;

		$requests = 0;
		foreach ( array_chunk( $events, self::BATCH ) as $batch ) {
			if ( microtime( true ) - $start > $budget || $requests >= self::MAX_REQUESTS ) {
				break;
			}
			$requests++;
			$res = self::post( $batch );
			if ( is_wp_error( $res ) ) {
				$ok      = false;
				$message = $res->get_error_message();
				break; // keep the order: the rest goes next run
			}
			$by_id = array();
			foreach ( (array) ( $res['results'] ?? array() ) as $r ) {
				$by_id[ (string) ( $r['event_id'] ?? '' ) ] = $r;
			}
			foreach ( $batch as $ev ) {
				$r = $by_id[ $ev['event_id'] ] ?? null;
				if ( null === $r ) {
					$ok = false; // not answered (the ERP stopped at a failure): next run
					continue;
				}
				if ( empty( $r['ok'] ) && ! empty( $r['retry'] ) ) {
					continue; // the ERP failed on its side: not refused, sent again next run
				}
				if ( empty( $r['ok'] ) ) {
					self::remember( $ev, null, (string) ( $r['error'] ?? 'refused' ) );
					$refused++;
					continue;
				}
				self::remember( $ev, (string) ( $r['result'] ?? '' ), '' );
				$sent++;
			}
			if ( ! $ok ) {
				$message = (string) ( $res['message'] ?? 'The ERP stopped part-way; the rest goes next run.' );
				break;
			}
		}

		delete_transient( $lock );
		$left = max( 0, count( $events ) - $sent - $refused );
		if ( '' === $message ) {
			$message = $left ? 'More to send; continues on the next run.' : 'Up to date.';
		}
		return self::finish( compact( 'ok', 'sent', 'refused', 'left', 'message' ) );
	}

	private static function finish( $r ) {
		update_option( self::LAST_OPTION, $r + array( 'at' => current_time( 'mysql' ) ), false );
		return $r;
	}

	/** Write what the ERP now has (or refused) for one serial. */
	private static function remember( $ev, $result, $error ) {
		global $wpdb;
		$t   = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE serial = %s", $ev['serial'] ) );
		$now = current_time( 'mysql' );
		if ( '' !== $error ) {
			$data = array( 'failed_hash' => $ev['_hash'], 'result' => substr( 'refused: ' . $error, 0, 60 ), 'told_at' => $now );
		} elseif ( 'set' === $ev['type'] ) {
			$data = array(
				'phone'         => substr( $ev['phone'], -10 ),
				'name'          => mb_substr( (string) $ev['name'], 0, 191 ),
				'purchase_date' => (string) $ev['purchase_date'],
				'source'        => (string) $ev['source'],
				'wp_ref'        => (string) $ev['wp_ref'],
				'status'        => 'active',
				'hash'          => $ev['_hash'],
				'failed_hash'   => '',
				'gen'           => (int) $ev['_gen'],
				'result'        => substr( (string) $result, 0, 60 ),
				'told_at'       => $now,
			);
		} else {
			$data = array( 'status' => 'ended', 'hash' => '', 'failed_hash' => '', 'gen' => (int) $ev['_gen'], 'result' => substr( (string) $result, 0, 60 ), 'told_at' => $now );
		}
		if ( $row ) {
			$wpdb->update( $t, $data, array( 'serial' => $ev['serial'] ) );
		} else {
			$wpdb->insert( $t, $data + array( 'serial' => $ev['serial'], 'phone' => substr( (string) $ev['phone'], -10 ), 'status' => 'refused' ) );
		}
	}

	/* ===================================================================== *
	 * HTTP
	 * ===================================================================== */

	/** @return array|WP_Error */
	private static function request( $method, $path, $body = null, $query = array() ) {
		$base = AUN_App_ERP::settings()['base'];
		$url  = add_query_arg( array_map( 'rawurlencode', $query ), $base . $path );
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array( 'X-AUN-Care-Secret' => self::secret(), 'Accept' => 'application/json' ),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$pinned = class_exists( 'AUN_App_Local_Route' ) && AUN_App_Local_Route::arm( $url );
		$resp   = wp_remote_request( $url, $args );
		if ( $pinned ) {
			AUN_App_Local_Route::disarm();
		}
		if ( $pinned && is_wp_error( $resp ) ) {
			AUN_App_Local_Route::note_failure( 'care: ' . $resp->get_error_message() );
			$resp = wp_remote_request( $url, $args );
		}
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$data = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'care_http', 'The ERP answered HTTP ' . $code . ' without data.' );
		}
		if ( 500 === $code && isset( $data['results'] ) ) {
			return $data; // stopped part-way: the answered ones count
		}
		if ( 200 !== $code || empty( $data['success'] ) ) {
			return new WP_Error( 'care_http', 'The ERP answered HTTP ' . $code . ': ' . (string) ( $data['message'] ?? '' ) );
		}
		return $data;
	}

	private static function post( $batch ) {
		$clean = array();
		foreach ( $batch as $ev ) {
			$clean[] = array_filter( $ev, function ( $k ) {
				return '_' !== $k[0];
			}, ARRAY_FILTER_USE_KEY );
		}
		return self::request( 'POST', '/api/aun-care/ownership', array( 'events' => $clean ) );
	}

	/** The ERP's counts (admin page). @return array|WP_Error */
	public static function erp_status() {
		return self::configured() ? self::request( 'GET', '/api/aun-care/status' ) : new WP_Error( 'care_off', 'Not set up.' );
	}

	/** One projector's owners and messages in the ERP (admin page). @return array|WP_Error */
	public static function erp_unit( $serial ) {
		return self::configured() ? self::request( 'GET', '/api/aun-care/unit', null, array( 'serial' => strtoupper( trim( (string) $serial ) ) ) ) : new WP_Error( 'care_off', 'Not set up.' );
	}

	/* ===================================================================== *
	 * Admin page: AUN App → Care reminders
	 * ===================================================================== */

	public static function sync_now() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'aun_app_care_sync_now' );
		self::run( 25 );
		wp_safe_redirect( admin_url( 'admin.php?page=aun-app-care' ) );
		exit;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		$last    = (array) get_option( self::LAST_OPTION, array() );
		$pending = self::configured() ? count( self::pending_events() ) : 0;
		$t       = self::table();
		$counts  = (array) $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM $t GROUP BY status", OBJECT_K );
		$refused = (array) $wpdb->get_results( "SELECT serial, result, told_at FROM $t WHERE failed_hash <> '' ORDER BY told_at DESC LIMIT 20" );
		$serial  = isset( $_GET['serial'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_GET['serial'] ) ) ) : '';

		if ( class_exists( 'AUN_App_Admin' ) ) {
			AUN_App_Admin::page_head( 'Care reminders', 'Dust-filter and vent reminders the ERP sends, and what this site sends to it.', 'heart' );
		} else {
			echo '<div class="wrap"><h1>Care reminders</h1>';
		}
		echo '<p style="max-width:820px">The ERP sends every owner their projector\'s care course (dust filter: 3 SMS, vents: 2 SMS) and the AUN Care app shows the same messages. '
			. 'This page keeps the ERP told who owns each projector: approved warranty registrations and projectors linked to an app account. '
			. 'Direct buyers the ERP already knows from the sale. It runs by itself every 10 minutes.</p>';

		if ( ! self::configured() ) {
			echo '<div class="notice notice-warning inline"><p><strong>Not set up.</strong> Put the same random key in the ERP <code>.env</code> as <code>AUN_CARE_SECRET</code> and in AUN App → Settings → "ERP care key".</p></div>';
		}

		echo '<h2>This website</h2><table class="widefat striped" style="max-width:820px"><tbody>';
		printf( '<tr><th style="width:280px">Projectors the ERP knows the owner of</th><td>%d</td></tr>', (int) ( $counts['active']->n ?? 0 ) );
		printf( '<tr><th>Ended (released, rejected, removed)</th><td>%d</td></tr>', (int) ( $counts['ended']->n ?? 0 ) );
		printf( '<tr><th>Waiting to be sent to the ERP</th><td>%d</td></tr>', (int) $pending );
		printf( '<tr><th>Last run</th><td>%s</td></tr>', esc_html( $last ? ( $last['at'] . ' — ' . $last['message'] . ' (sent ' . (int) $last['sent'] . ', refused ' . (int) $last['refused'] . ')' ) : 'never' ) );
		echo '</tbody></table>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:10px 0">';
		wp_nonce_field( 'aun_app_care_sync_now' );
		echo '<input type="hidden" name="action" value="aun_app_care_sync_now"><button class="button button-primary"' . ( self::configured() ? '' : ' disabled' ) . '>Sync now</button></form>';

		if ( $refused ) {
			echo '<h2>Refused by the ERP</h2><p>Fixed automatically when the registration changes (e.g. a corrected phone number).</p><table class="widefat striped" style="max-width:820px"><thead><tr><th>Serial</th><th>Reason</th><th>When</th></tr></thead><tbody>';
			foreach ( $refused as $r ) {
				printf( '<tr><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( $r->serial ), esc_html( $r->result ), esc_html( $r->told_at ) );
			}
			echo '</tbody></table>';
		}

		if ( self::configured() ) {
			$st = self::erp_status();
			echo '<h2>In the ERP</h2>';
			if ( is_wp_error( $st ) ) {
				echo '<p style="color:#b32d2e">' . esc_html( $st->get_error_message() ) . '</p>';
			} else {
				$labels = array( 'planned' => 'Planned', 'queued' => 'Handed to the SMS gateway', 'sent' => 'Sent', 'legacy' => 'Sent by the old system', 'skipped' => 'Not repeated (same number, another projector)', 'cancelled' => 'Cancelled (owner changed, returned)', 'failed' => 'Failed' );
				echo '<table class="widefat striped" style="max-width:820px"><tbody>';
				foreach ( (array) ( $st['owners'] ?? array() ) as $src => $n ) {
					printf( '<tr><th style="width:280px">Current owners: %s</th><td>%d</td></tr>', esc_html( array( 'direct' => 'bought directly', 'registration' => 'registered (dealer)', 'app' => 'linked in the app' )[ $src ] ?? $src ), (int) $n );
				}
				foreach ( $labels as $k => $label ) {
					if ( isset( $st['messages'][ $k ] ) ) {
						printf( '<tr><th>%s</th><td>%d</td></tr>', esc_html( $label ), (int) $st['messages'][ $k ] );
					}
				}
				printf( '<tr><th>Owners of a product with no care programme</th><td>%d</td></tr>', (int) ( $st['no_course'] ?? 0 ) );
				printf( '<tr><th>Direct sales checked up to</th><td>%s</td></tr>', esc_html( ( $st['backfill'] ?? '' ) ? 'sale #' . $st['backfill'] . ' (checked again every ERP daily run)' : 'not started yet (the next ERP daily run)' ) );
				echo '</tbody></table>';
			}

			echo '<h2>Look up a projector</h2><form method="get"><input type="hidden" name="page" value="aun-app-care">';
			printf( '<input name="serial" value="%s" placeholder="Serial" style="width:220px"> <button class="button">Show</button></form>', esc_attr( $serial ) );
			if ( '' !== $serial ) {
				$u = self::erp_unit( $serial );
				if ( is_wp_error( $u ) ) {
					echo '<p style="color:#b32d2e">' . esc_html( $u->get_error_message() ) . '</p>';
				} elseif ( empty( $u['owners'] ) ) {
					echo '<p>The ERP has no owner for this serial.</p>';
				} else {
					foreach ( $u['owners'] as $o ) {
						printf(
							'<h3 style="margin-bottom:4px">%s · %s · %s</h3><p style="margin-top:0">%s, purchased %s, joined %s%s</p>',
							esc_html( $o['name'] ?: '(no name)' ),
							esc_html( $o['mobile'] ),
							esc_html( 'active' === $o['status'] ? 'current owner' : 'ended ' . $o['ended_at'] . ' (' . $o['end_reason'] . ')' ),
							esc_html( $o['source'] . ', ' . ( $o['programme'] ?: 'no care programme' ) ),
							esc_html( $o['purchase_date'] ),
							esc_html( $o['joined_at'] ),
							''
						);
						if ( $o['steps'] ) {
							echo '<table class="widefat striped" style="max-width:820px"><thead><tr><th>Day</th><th>Status</th><th>Planned</th><th>Sent</th><th>Note</th></tr></thead><tbody>';
							foreach ( $o['steps'] as $s ) {
								printf(
									'<tr><td>%d%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
									(int) $s['day_offset'],
									! empty( $s['catchup'] ) ? ' (catch-up)' : '',
									esc_html( $s['status'] ),
									esc_html( (string) $s['due_at'] ),
									esc_html( (string) $s['send_at'] ),
									esc_html( (string) $s['note'] )
								);
							}
							echo '</tbody></table>';
						}
					}
				}
			}
		}
		echo '</div>';
	}
}

<?php
/**
 * The cleaning cycle (1.125.0): a dust filter / air vent clean that repeats for as long as
 * the customer owns the projector.
 *
 * The care course (3 messages in 90 days, or 2 in a year for a vent-only model) teaches
 * WHY. After it, dust keeps coming and the app used to fall silent. This keeps one rolling
 * date per projector, the way iRobot / Dyson / Philips apps track a part:
 *
 *   next clean = last "done" (else the purchase date) + the interval
 *
 * It is always visible in the app (My Devices, Home when due) and silent otherwise: at most
 * ONE push on the day it falls due, and the customer can switch even that off.
 *
 * One row per user + serial, so a new phone or a reinstall keeps the history, and a new
 * owner (another user) starts fresh. "Done" here also completes any open care-course
 * reminder for that projector, and "Mark as done" on a course reminder counts as a clean
 * here: one clean, never two prompts.
 */

defined( 'ABSPATH' ) || exit;

class AUN_App_Care_Cycle {

	/** The intervals a customer may choose, per programme (days). First = shortest. */
	const OPTIONS = array(
		'filter' => array( 14, 30, 60 ),
		'vent'   => array( 90, 180 ),
	);

	const DEFAULTS = array(
		'filter' => 30,
		'vent'   => 180,
	);

	/** "Done" twice within this many seconds is one clean (a double tap, a retry). */
	const SAME_CLEAN = 600;

	/** How long "Undo" stays possible after a clean (seconds). */
	const UNDO_WINDOW = 900;

	/** No push while a care-course reminder for the projector is this fresh (days). */
	const COURSE_QUIET_DAYS = 14;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'aun_app_care_cycle';
	}

	/* ===================================================================== *
	 * What a projector gets
	 * ===================================================================== */

	/**
	 * Which cycle a device is on: 'filter' (it has a filter to wash), 'vent' (no filter,
	 * only air vents, the U002 family) or '' (none: not covered yet, or not a projector).
	 *
	 * Read from the device's filter setting (AUN App → Dust filters), which the device
	 * payload already carries: 'none' there means "no dust filter", exactly the vent family.
	 *
	 * @param array $device A device payload (AUN_App_Warranty::get_devices()).
	 */
	public static function programme( array $device ) {
		$status = (string) ( $device['status'] ?? '' );
		if ( ! in_array( $status, array( 'approved', 'direct' ), true ) ) {
			return '';
		}
		// 1.125.1: EXACTLY the care course's rule (AUN_App_Notices), so the
		// cycle and the three care messages can never disagree:
		//  - the ERP product marker picks the programme: MAINT_SMS = filter,
		//    MAINT_VENT = vent (U002 family), blank = none;
		//  - AUN App → Dust filters "No dust filter" is a SAFETY NET that
		//    silences the FILTER programme for a model the ERP mis-marks
		//    (an A32 marked MAINT_SMS once was told to clean a filter it does
		//    not have). It never turns a model into a vent model: an owner
		//    who wants the A32 on vent care marks it MAINT_VENT in the ERP;
		//  - a model not set on that page still gets its cycle (its location
		//    only steers the "where is it" animation).
		// ERP not answering = no cycle shown for now, like the course.
		$p   = (string) self::erp_programme( (string) ( $device['serial'] ?? '' ) );
		$loc = (string) ( $device['filter_location'] ?? 'unknown' );
		if ( 'filter' === $p && 'none' === $loc ) {
			$p = '';
		}
		/**
		 * The care cycle of one projector: 'filter', 'vent', or '' for none.
		 *
		 * @param string $p      Programme.
		 * @param array  $device Device payload.
		 */
		$p = (string) apply_filters( 'aun_app_care_programme', $p, $device );
		return isset( self::OPTIONS[ $p ] ) ? $p : '';
	}

	/**
	 * Which care programme the ERP puts this sale in — the product marker that
	 * runs the three care messages and the SMS (MAINT_SMS = filter, MAINT_VENT =
	 * vent, neither = ''), the same one AUN_App_Notices uses. null = the ERP could not say (not set up, or unreachable). Served from
	 * the 10-minute serial cache the device list has just filled.
	 *
	 * @return string|null
	 */
	private static function erp_programme( $serial ) {
		if ( '' === $serial || ! class_exists( 'AUN_App_ERP' ) || ! AUN_App_ERP::configured() ) {
			return null;
		}
		$sale = AUN_App_ERP::lookup_serial( $serial );
		if ( is_wp_error( $sale ) ) {
			return null;
		}
		if ( ! is_array( $sale ) ) {
			return ''; // Not an ERP sale: no programme.
		}
		if ( is_array( $sale['care'] ?? null ) && '' !== (string) ( $sale['care']['programme'] ?? '' ) ) {
			return (string) $sale['care']['programme'];
		}
		return (string) ( $sale['maintenance_type'] ?? '' );
	}

	/** The date the cycle counts from before the first clean. */
	private static function start_date( array $device ) {
		foreach ( array( $device['purchase_date'] ?? '', $device['warranty']['start'] ?? '', $device['registered_at'] ?? '' ) as $d ) {
			$d = substr( (string) $d, 0, 10 );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
				return $d;
			}
		}
		return '';
	}

	private static function today() {
		return wp_date( 'Y-m-d' );
	}

	/** Whole days from $from to $to (Y-m-d), negative when $to is earlier. */
	private static function days_between( $from, $to ) {
		$a = date_create_immutable( $from . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		$b = date_create_immutable( $to . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		if ( ! $a || ! $b ) {
			return 0;
		}
		return (int) round( ( $b->getTimestamp() - $a->getTimestamp() ) / DAY_IN_SECONDS );
	}

	private static function add_days( $date, $days ) {
		$d = date_create_immutable( $date . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		return $d ? $d->modify( '+' . (int) $days . ' days' )->format( 'Y-m-d' ) : $date;
	}

	/** Rows of one user, keyed by serial. */
	public static function rows_for_user( $user_id ) {
		global $wpdb;
		$out = array();
		if ( (int) $user_id < 1 ) {
			return $out;
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM ' . self::table() . ' WHERE user_id = %d',
			(int) $user_id
		) );
		foreach ( $rows as $r ) {
			$out[ (string) $r->serial ] = $r;
		}
		return $out;
	}

	/**
	 * The cycle as the app shows it, or null when the device has none.
	 *
	 * @param array       $device Device payload.
	 * @param object|null $row    Its row (null = never touched: purchase date, defaults).
	 */
	public static function shape( array $device, $row ) {
		$p = self::programme( $device );
		if ( '' === $p ) {
			return null;
		}
		$interval = (int) ( $row->interval_days ?? 0 );
		if ( ! in_array( $interval, self::OPTIONS[ $p ], true ) ) {
			$interval = self::DEFAULTS[ $p ];
		}
		// Stored in UTC; the customer's day is Bangladesh's (the site's) day.
		$last  = $row && ! empty( $row->last_done ) ? wp_date( 'Y-m-d', (int) strtotime( (string) $row->last_done . ' UTC' ) ) : '';
		$from  = '' !== $last ? $last : self::start_date( $device );
		if ( '' === $from ) {
			$from = self::today();
		}
		$next  = self::add_days( $from, $interval );
		$undo  = $row && ! empty( $row->prev_set )
			&& ( time() - (int) strtotime( (string) $row->updated_at . ' UTC' ) ) <= self::UNDO_WINDOW
			&& '' !== $last;
		return array(
			'programme'     => $p,
			'interval_days' => $interval,
			'options'       => self::OPTIONS[ $p ],
			'default_days'  => self::DEFAULTS[ $p ],
			'last_done'     => '' !== $last ? $last : null,
			'done_count'    => (int) ( $row->done_count ?? 0 ),
			'next_due'      => $next,
			'days_left'     => self::days_between( self::today(), $next ),
			'remind'        => ! $row || (int) $row->remind === 1,
			'can_undo'      => (bool) $undo,
		);
	}

	/**
	 * Adds `care` to every device of one user (one query for all of them).
	 *
	 * @param array $devices Payloads from AUN_App_Warranty::get_devices().
	 * @param int   $user_id The app user.
	 */
	public static function attach( array $devices, $user_id ) {
		$rows = self::rows_for_user( $user_id );
		foreach ( $devices as $i => $d ) {
			if ( ! is_array( $d ) ) {
				continue;
			}
			$serial               = (string) ( $d['serial'] ?? '' );
			$devices[ $i ]['care'] = (int) $user_id > 0 ? self::shape( $d, $rows[ $serial ] ?? null ) : null;
		}
		return $devices;
	}

	/* ===================================================================== *
	 * Changes (the app's "I cleaned it today", undo, settings)
	 * ===================================================================== */

	private static function row( $user_id, $serial ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			'SELECT * FROM ' . self::table() . ' WHERE user_id = %d AND serial = %s',
			(int) $user_id,
			(string) $serial
		) );
	}

	private static function save( $user_id, $serial, array $fields ) {
		global $wpdb;
		$fields['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		if ( self::row( $user_id, $serial ) ) {
			$wpdb->update( self::table(), $fields, array( 'user_id' => (int) $user_id, 'serial' => (string) $serial ) );
		} else {
			$wpdb->insert( self::table(), array_merge( array(
				'user_id'       => (int) $user_id,
				'serial'        => (string) $serial,
				'interval_days' => 0,
				'remind'        => 1,
				'done_count'    => 0,
			), $fields ) );
		}
	}

	/**
	 * "I cleaned it today". Idempotent within SAME_CLEAN seconds.
	 *
	 * @param bool $close_course Also complete the open care-course reminders for this
	 *                           projector (false when the call COMES from completing one).
	 */
	public static function mark_done( $user_id, $serial, $close_course = true ) {
		$user_id = (int) $user_id;
		$serial  = (string) $serial;
		if ( $user_id < 1 || '' === $serial ) {
			return;
		}
		$row = self::row( $user_id, $serial );
		if ( $row && ! empty( $row->last_done )
			&& ( time() - (int) strtotime( (string) $row->last_done . ' UTC' ) ) < self::SAME_CLEAN ) {
			return; // the same clean, tapped twice
		}
		self::save( $user_id, $serial, array(
			'prev_done'  => $row ? $row->last_done : null,
			'prev_set'   => 1,
			'last_done'  => gmdate( 'Y-m-d H:i:s' ), // UTC
			'done_count' => (int) ( $row->done_count ?? 0 ) + 1,
			'pushed_for' => null,
		) );
		if ( $close_course ) {
			self::close_course_reminders( $user_id, $serial );
		}
	}

	/** Undo the last "done", within UNDO_WINDOW. Returns false when too late / nothing to undo. */
	public static function undo( $user_id, $serial ) {
		$row = self::row( $user_id, $serial );
		if ( ! $row || empty( $row->prev_set ) || empty( $row->last_done )
			|| ( time() - (int) strtotime( (string) $row->updated_at . ' UTC' ) ) > self::UNDO_WINDOW ) {
			return false;
		}
		self::save( $user_id, $serial, array(
			'last_done'  => $row->prev_done,
			'prev_done'  => null,
			'prev_set'   => 0,
			'done_count' => max( 0, (int) $row->done_count - 1 ),
		) );
		return true;
	}

	/**
	 * Interval and the due-day push. An interval that is not offered for the programme is
	 * refused (null = unchanged).
	 */
	public static function settings( $user_id, $serial, $programme, $interval = null, $remind = null ) {
		$fields = array();
		if ( null !== $interval ) {
			$interval = (int) $interval;
			if ( ! in_array( $interval, self::OPTIONS[ $programme ] ?? array(), true ) ) {
				return false;
			}
			$fields['interval_days'] = $interval;
			$fields['pushed_for']    = null; // a new date may fall due again
		}
		if ( null !== $remind ) {
			$fields['remind'] = $remind ? 1 : 0;
		}
		if ( $fields ) {
			self::save( $user_id, $serial, $fields );
		}
		return true;
	}

	/** Complete every open care-course reminder of this user for this serial. */
	private static function close_course_reminders( $user_id, $serial ) {
		global $wpdb;
		if ( ! class_exists( 'AUN_App_Notices' ) ) {
			return;
		}
		$t   = AUN_App_Notices::table();
		$ids = (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT id FROM $t WHERE user_id = %d AND type = 'maintenance' AND dedup_key LIKE %s",
			(int) $user_id,
			$wpdb->esc_like( 'maint:' . (int) $user_id . ':' . md5( $serial ) . ':' ) . '%'
		) );
		foreach ( $ids as $id ) {
			AUN_App_Notices::complete( (int) $user_id, (int) $id, false );
		}
	}

	/**
	 * A care-course reminder was marked done: that is a clean. Called by
	 * AUN_App_Notices::complete().
	 */
	public static function course_reminder_done( $user_id, $notice_id ) {
		global $wpdb;
		if ( ! class_exists( 'AUN_App_Notices' ) ) {
			return;
		}
		$n = $wpdb->get_row( $wpdb->prepare(
			'SELECT type, data FROM ' . AUN_App_Notices::table() . ' WHERE id = %d AND user_id = %d',
			(int) $notice_id,
			(int) $user_id
		) );
		if ( ! $n || 'maintenance' !== (string) $n->type ) {
			return;
		}
		$data   = json_decode( (string) $n->data, true );
		$serial = is_array( $data ) ? (string) ( $data['serial'] ?? '' ) : '';
		if ( '' !== $serial ) {
			self::mark_done( (int) $user_id, $serial, false );
		}
	}

	/* ===================================================================== *
	 * The one push on the due day
	 * ===================================================================== */

	public static function push_texts( $programme, $model ) {
		$m = '' !== trim( (string) $model ) ? trim( (string) $model ) : 'Your projector';
		if ( 'vent' === $programme ) {
			return array(
				'title'    => 'Time to clean the air vents',
				'title_bn' => 'এয়ার ভেন্ট পরিষ্কারের সময় হয়েছে',
				'body'     => $m . ': a soft brush over the vents keeps it cool. Tap when it is done.',
				'body_bn'  => $m . ': নরম ব্রাশ দিয়ে ভেন্ট পরিষ্কার করলে প্রজেক্টর ঠান্ডা থাকে। হয়ে গেলে ট্যাপ করুন।',
			);
		}
		return array(
			'title'    => 'Time to clean the dust filter',
			'title_bn' => 'ডাস্ট ফিল্টার পরিষ্কারের সময় হয়েছে',
			'body'     => $m . ': five minutes keeps it cool and bright. Tap when it is done.',
			'body_bn'  => $m . ': পাঁচ মিনিটের কাজ, প্রজেক্টর থাকবে ঠান্ডা আর উজ্জ্বল। হয়ে গেলে ট্যাপ করুন।',
		);
	}

	/**
	 * For one user (the daily maintenance run): push every cycle that fell due and has not
	 * been pushed for this due date, unless the customer switched it off or a care-course
	 * reminder for the projector is still fresh (that one already said it).
	 *
	 * @return int Pushes sent.
	 */
	public static function push_due( $user_id, $canonical ) {
		global $wpdb;
		$user_id = (int) $user_id;
		if ( $user_id < 1 || ! class_exists( 'AUN_App_Push' ) || ! AUN_App_Push::configured()
			|| ! class_exists( 'AUN_App_Warranty' ) || ! AUN_App_Warranty::available() ) {
			return 0;
		}
		$sent = 0;
		$rows = self::rows_for_user( $user_id );
		foreach ( (array) AUN_App_Warranty::get_devices( (string) $canonical, $user_id ) as $d ) {
			$serial = (string) ( $d['serial'] ?? '' );
			$row    = $rows[ $serial ] ?? null;
			$c      = self::shape( (array) $d, $row );
			if ( ! $c || ! $c['remind'] || $c['days_left'] > 0 ) {
				continue;
			}
			if ( $row && (string) $row->pushed_for === $c['next_due'] ) {
				continue; // already said once for this date
			}
			if ( self::course_is_fresh( $user_id, $serial ) ) {
				continue;
			}
			$msg = self::push_texts( $c['programme'], (string) ( $d['model'] ?? '' ) );
			AUN_App_Push::push_to_users( array( $user_id ), $msg, array(
				'type'        => 'maintenance',
				'care_serial' => $serial, // 2.8.1+: opens the care sheet
				'serial'      => $serial, // older apps: opens the projector
			) );
			// Recorded even when no phone took it: one attempt per due date, never a retry storm.
			self::save( $user_id, $serial, array( 'pushed_for' => $c['next_due'] ) );
			$sent++;
		}
		return $sent;
	}

	private static function course_is_fresh( $user_id, $serial ) {
		global $wpdb;
		if ( ! class_exists( 'AUN_App_Notices' ) ) {
			return false;
		}
		return (bool) $wpdb->get_var( $wpdb->prepare(
			'SELECT 1 FROM ' . AUN_App_Notices::table() . ' WHERE user_id = %d AND dedup_key LIKE %s AND created_at >= %s LIMIT 1',
			(int) $user_id,
			$wpdb->esc_like( 'maint:' . (int) $user_id . ':' . md5( (string) $serial ) . ':' ) . '%',
			wp_date( 'Y-m-d H:i:s', current_time( 'timestamp', true ) - self::COURSE_QUIET_DAYS * DAY_IN_SECONDS )
		) );
	}
}

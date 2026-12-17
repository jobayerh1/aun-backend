<?php
/**
 * Warranty bridge — reads/writes the SLB Warranty Registration plugin's tables
 * (wp_slb_serials, wp_slb_registrations, wp_slb_distributors, wp_slb_products)
 * and mirrors its exact business rules:
 *
 *  - Warranty runs 12 months from the start date.
 *  - Registered device  → start = purchase_date (or registration day if blank).
 *  - Unregistered serial found in dealer records → start = shipped_date
 *    (the dealer sale date imported hourly from the ERP).
 *  - Auto-approve rule, status vocabulary and SMS/email templates come from the
 *    SLB plugin's own settings so app and website registrations behave the same.
 *
 * @package AUN_App_API
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class AUN_App_Warranty {

	const WARRANTY_MONTHS = 12;
	const APP_NOTE        = 'Registered via Android app';

	/* --------------------------------------------------------------------- *
	 * Table helpers
	 * --------------------------------------------------------------------- */

	public static function t_serials() {
		global $wpdb;
		return $wpdb->prefix . 'slb_serials';
	}

	public static function t_regs() {
		global $wpdb;
		return $wpdb->prefix . 'slb_registrations';
	}

	public static function t_dist() {
		global $wpdb;
		return $wpdb->prefix . 'slb_distributors';
	}

	public static function t_prods() {
		global $wpdb;
		return $wpdb->prefix . 'slb_products';
	}

	/** Ledger of purchases a customer deliberately removed (see remove_device). */
	public static function t_dismissed() {
		return aun_app_api_dismissed_table();
	}

	/**
	 * Whether the SLB Warranty plugin's tables exist on this site.
	 *
	 * @return bool
	 */
	public static function available() {
		global $wpdb;
		$t = self::t_regs();
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) );
	}

	/**
	 * SLB Warranty plugin options.
	 *
	 * @return array
	 */
	public static function slb_opts() {
		$opts = get_option( AUN_APP_SLB_OPTION, array() );
		return is_array( $opts ) ? $opts : array();
	}

	/* --------------------------------------------------------------------- *
	 * Warranty math
	 * --------------------------------------------------------------------- */

	/**
	 * Compute the warranty window from a start date.
	 *
	 * Duration comes from the ERP product (products.warranty_id → warranties
	 * table — exactly what the sales invoice prints) whenever available; the
	 * legacy 12 months is only a fallback for serials the ERP can't resolve.
	 *
	 * Day counting is WHOLE-DAY in the site timezone: the remaining-days
	 * counter flips at midnight, never at the hour of purchase.
	 *
	 * @param string $start    Y-m-d.
	 * @param int    $duration ERP warranty duration (0 = fallback).
	 * @param string $unit     days|months|years.
	 * @return array{start:string,end:string,months:int,days_left:int,active:bool}
	 */
	public static function warranty_from( $start, $duration = 0, $unit = '' ) {
		$start_ts = strtotime( $start );
		if ( false === $start_ts ) {
			$start    = current_time( 'Y-m-d' );
			$start_ts = strtotime( $start );
		}
		$start = date( 'Y-m-d', $start_ts );

		$duration = (int) $duration;
		$unit     = strtolower( trim( (string) $unit ) );
		if ( $duration < 1 || ! in_array( $unit, array( 'days', 'months', 'years' ), true ) ) {
			$duration = self::WARRANTY_MONTHS;
			$unit     = 'months';
		}
		$end = date( 'Y-m-d', strtotime( $start . ' +' . $duration . ' ' . $unit ) );

		// Date-only midnight arithmetic — current_time() uses the site timezone.
		$today     = current_time( 'Y-m-d' );
		$days_left = (int) round( ( strtotime( $end ) - strtotime( $today ) ) / DAY_IN_SECONDS );

		$months = 'months' === $unit
			? $duration
			: ( 'years' === $unit ? $duration * 12 : max( 1, (int) round( $duration / 30 ) ) );

		return array(
			'start'     => $start,
			'end'       => $end,
			'months'    => $months,
			'days_left' => max( 0, $days_left ),
			'active'    => $days_left >= 0,
		);
	}

	/**
	 * The ERP-defined warranty for a serial: array(duration, unit) or
	 * array(0, '') when the ERP can't resolve it (→ 12-month fallback).
	 * Backed by the 10-min serial-lookup cache, so device lists stay fast.
	 *
	 * @param string $serial Serial / box barcode.
	 * @return array{0:int,1:string}
	 */
	public static function erp_warranty_for_serial( $serial ) {
		if ( '' === (string) $serial || ! AUN_App_ERP::configured() ) {
			return array( 0, '' );
		}
		$sale = AUN_App_ERP::lookup_serial( $serial );
		if ( is_array( $sale ) && null !== ( $sale['warranty_duration'] ?? null ) ) {
			return array( (int) $sale['warranty_duration'], (string) $sale['warranty_unit'] );
		}
		return array( 0, '' );
	}

	/* --------------------------------------------------------------------- *
	 * Reads
	 * --------------------------------------------------------------------- */

	/**
	 * Model name → id map (cached per request) so device payloads can link
	 * straight to their model's content.
	 *
	 * @return array<string,int>
	 */
	private static function model_map() {
		static $map = null;
		if ( null === $map ) {
			global $wpdb;
			$map = array();
			$t   = self::t_prods();
			foreach ( (array) $wpdb->get_results( "SELECT id, name FROM $t" ) as $p ) {
				$map[ strtolower( (string) $p->name ) ] = (int) $p->id;
			}
		}
		return $map;
	}

	/**
	 * Resolve a model NAME to a WP product id by EXACT (case-insensitive) match
	 * only. Deliberately NOT fuzzy — "A005" and "A005 Pro" are different products
	 * and must never share firmware/manuals. Used only as a last-resort fallback;
	 * the authoritative path is the ERP product id (see wp_product_id_from_erp).
	 *
	 * @param string $name Device model name.
	 * @return int
	 */
	public static function resolve_model_id( $name ) {
		$name = trim( strtolower( (string) $name ) );
		if ( '' === $name ) {
			return 0;
		}
		$map = self::model_map();
		return isset( $map[ $name ] ) ? $map[ $name ] : 0;
	}

	/**
	 * WP product id (slb_products.id) for an ERP product id, via the exact
	 * `slb_products.erp_product_id` link the warranty plugin + hourly sync use.
	 *
	 * @param int $erp_product_id ERP product id.
	 * @return int WP product id, or 0.
	 */
	public static function wp_product_id_from_erp( $erp_product_id ) {
		$erp_product_id = (int) $erp_product_id;
		if ( $erp_product_id <= 0 ) {
			return 0;
		}
		global $wpdb;
		$t = self::t_prods();
		// Membership test (SHOW COLUMNS ... LIKE is unreliable on SQLite).
		if ( ! in_array( 'erp_product_id', (array) $wpdb->get_col( "SHOW COLUMNS FROM $t" ), true ) ) {
			return 0; // very old install without the column
		}
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM $t WHERE erp_product_id = %d LIMIT 1",
			$erp_product_id
		) );
	}

	/**
	 * WP product id for a serial, from the hourly-synced dealer stock. The sync
	 * already resolved each serial's ERP product to slb_products.id, so this is
	 * exact and authoritative for any synced serial.
	 *
	 * @param string $serial Serial.
	 * @return int WP product id, or 0.
	 */
	public static function wp_product_id_from_serial( $serial ) {
		$serial = self::sanitize_serial( $serial );
		if ( '' === $serial ) {
			return 0;
		}
		global $wpdb;
		$t = self::t_serials();
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT product_id FROM $t WHERE serial = %s AND product_id IS NOT NULL LIMIT 1",
			$serial
		) );
	}

	/**
	 * A SKU as stored: plain text, at most the column's 100 characters.
	 *
	 * @param mixed $sku Raw.
	 * @return string
	 */
	public static function clean_sku( $sku ) {
		return substr( trim( sanitize_text_field( (string) $sku ) ), 0, 100 );
	}

	/** Whether aun_app_devices has product_sku yet (DB v25; cached per request). */
	public static function devices_have_sku() {
		static $has = null;
		if ( null === $has ) {
			global $wpdb;
			$has = in_array( 'product_sku', (array) $wpdb->get_col( 'SHOW COLUMNS FROM ' . aun_app_api_devices_table() ), true );
		}
		return $has;
	}

	/**
	 * The SKU of the ERP product a REGISTERED unit is.
	 *
	 * The dealer sync's own row for the serial; else, when the sync placed the
	 * serial (its model id is the sync's), another synced serial of that model;
	 * else the ERP for this very serial — the few the sync cannot place (a
	 * direct sale handed to someone without the app becomes a registration).
	 * ⚠️ A model id that came from the model NAME the customer picked on the
	 * form is the weakest source, so it comes after the ERP.
	 *
	 * @param string $serial   Serial.
	 * @param int    $model_id slb_products.id as device_payload() resolved it.
	 * @return string SKU, or ''.
	 */
	public static function registration_sku( $serial, $model_id ) {
		if ( ! class_exists( 'AUN_App_Projectors' ) ) {
			return '';
		}
		// Step A5: the ERP's own answer for this serial first (remembered 30 days), so a
		// copy that went stale can never decide which product a unit is. The copies below
		// only answer while the ERP has not been asked yet (or did not answer).
		$sku = self::erp_sku_for_serial( (string) $serial );
		if ( '' !== $sku ) {
			return $sku;
		}
		$sku = AUN_App_Projectors::sku_for_serial( (string) $serial );
		if ( '' !== $sku ) {
			return $sku;
		}
		// The ERP was asked above; what is left is the model the unit is listed / was
		// registered as.
		return AUN_App_Projectors::sku_for_model( (int) $model_id );
	}

	/**
	 * The SKU of the ERP product a DIRECT purchase was sold as (APB-A005-GRY).
	 *
	 * ⚠️ This is what links a directly bought projector to its website
	 * product, and with it the phone remote and the dust-filter setting. A
	 * direct sale is not dealer stock, so slb_serials never has its serial —
	 * the SKU route the dealer-sold units use — and the website product does
	 * not hold one ERP id per colour. Before 1.118.1 a direct "AUN A005
	 * (Grey)" matched nothing at all.
	 *
	 * Stored at link time from 1.118.1. For older links: another synced
	 * serial of the same ERP product (no network), else the ERP itself —
	 * kept on the row once it answers.
	 *
	 * @param object $a aun_app_devices row.
	 * @return string SKU, or ''.
	 */
	public static function direct_sku( $a ) {
		// Step A5: the ERP first (remembered 30 days); the SKU kept on the row is the
		// fallback while the ERP has not answered, and is corrected when they differ.
		$live = self::erp_sku_for_serial( (string) ( $a->serial ?? '' ), (int) ( $a->erp_product_id ?? 0 ) );
		$sku  = trim( (string) ( $a->product_sku ?? '' ) );
		if ( '' !== $live ) {
			if ( 0 !== strcasecmp( $live, $sku ) ) {
				self::write_direct_sku( $a, $live );
			}
			return $live;
		}
		if ( '' !== $sku ) {
			return $sku;
		}
		$erp = (int) ( $a->erp_product_id ?? 0 );
		if ( class_exists( 'AUN_App_Projectors' ) && $erp > 0 ) {
			$sku = AUN_App_Projectors::sku_for_model( self::wp_product_id_from_erp( $erp ) );
			if ( '' !== $sku ) {
				return $sku;
			}
		}
		$sku = self::erp_sku_for_serial( (string) ( $a->serial ?? '' ), $erp );
		if ( '' !== $sku ) {
			self::write_direct_sku( $a, $sku );
		}
		return $sku;
	}

	/**
	 * Keep the sale's SKU on a direct link — only when the sale is the SAME
	 * ERP product the link was made from (a serial typed twice into two
	 * different invoices must not hand one projector the other's product).
	 *
	 * @param object $a    aun_app_devices row.
	 * @param array  $sale AUN_App_ERP::lookup_serial() row.
	 * @return string The SKU kept, or ''.
	 */
	private static function store_direct_sku( $a, $sale ) {
		$sku = self::clean_sku( $sale['product_sku'] ?? '' );
		$erp = (int) ( $a->erp_product_id ?? 0 );
		if ( '' === $sku || ( $erp > 0 && (int) ( $sale['product_id'] ?? 0 ) !== $erp ) ) {
			return '';
		}
		self::write_direct_sku( $a, $sku );
		return $sku;
	}

	/** Write a SKU onto ONE direct link (matched by id AND serial). */
	private static function write_direct_sku( $a, $sku ) {
		if ( (int) ( $a->id ?? 0 ) < 1 || ! self::devices_have_sku() ) {
			return;
		}
		global $wpdb;
		$wpdb->update(
			aun_app_api_devices_table(),
			array( 'product_sku' => self::clean_sku( $sku ) ),
			array( 'id' => (int) $a->id, 'serial' => (string) ( $a->serial ?? '' ) )
		);
	}

	/**
	 * The ERP's SKU for a serial with no other source (an old direct link, or
	 * a registration the dealer sync cannot place). Remembered for 30 days —
	 * it is the unit's product, which does not change — and a miss for a day,
	 * so a product with no SKU in the ERP is not asked about on every view.
	 *
	 * @param string $serial         Serial.
	 * @param int    $erp_product_id When known: the sale must be this ERP product.
	 * @return string SKU, or ''.
	 */
	/**
	 * Remember the ERP's SKU for a serial from a sale just read (7 days; a day when the
	 * ERP has none). ⚠️ Audit 1.122.2: every place that reads a FRESH sale calls this
	 * (the daily direct-device check, the dealer sync's correction). With only the
	 * 30-day memo, the daily check stored a corrected SKU on the device and the next
	 * device list wrote the remembered OLD one straight back, every day for a month.
	 *
	 * @param string $serial
	 * @param array  $sale   AUN_App_ERP sale row.
	 * @return array{sku:string,pid:int}
	 */
	public static function remember_erp_sku( $serial, array $sale ) {
		$memo   = array(
			'sku' => self::clean_sku( $sale['product_sku'] ?? '' ),
			'pid' => (int) ( $sale['product_id'] ?? 0 ),
		);
		$serial = self::sanitize_serial( $serial );
		if ( '' !== $serial ) {
			set_transient( 'aun_app_sku2_' . md5( $serial ), $memo, '' !== $memo['sku'] ? self::ERP_SKU_TTL : DAY_IN_SECONDS );
		}
		return $memo;
	}

	/** Forget the remembered SKU (the dealer sync saw the ERP correct it). */
	public static function forget_erp_sku( $serial ) {
		$serial = self::sanitize_serial( $serial );
		if ( '' !== $serial ) {
			delete_transient( 'aun_app_sku2_' . md5( $serial ) );
		}
	}

	/** How long the ERP's SKU for a unit is remembered (7 days; was 30 in 1.122.0/.1). */
	const ERP_SKU_TTL = 7 * DAY_IN_SECONDS;

	public static function erp_sku_for_serial( $serial, $erp_product_id = 0 ) {
		$serial = self::sanitize_serial( $serial );
		if ( '' === $serial ) {
			return '';
		}
		// 'sku2': from 1.122.0 the answer is the VARIATION's SKU (step A2); the old memo
		// held the parent's, so it is not reused.
		$key  = 'aun_app_sku2_' . md5( $serial );
		$memo = get_transient( $key );
		if ( ! is_array( $memo ) ) {
			$sale = self::erp_sale_for_sku( $serial );
			if ( ! is_array( $sale ) ) {
				// false = the ERP has no sale for it (a day); 'down' = it did
				// not answer (10 minutes, so an outage costs one wait, not one
				// per device list); null = not asked this request.
				if ( false === $sale || 'down' === $sale ) {
					set_transient( $key, array( 'sku' => '', 'pid' => 0 ), false === $sale ? DAY_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
				}
				return '';
			}
			$memo = self::remember_erp_sku( $serial, $sale );
		}
		$erp_product_id = (int) $erp_product_id;
		if ( $erp_product_id > 0 && (int) ( $memo['pid'] ?? 0 ) !== $erp_product_id ) {
			return ''; // the ERP says this serial is another product: trust neither
		}
		return (string) ( $memo['sku'] ?? '' );
	}

	/**
	 * One ERP serial lookup for a missing SKU, at most a few per request so a
	 * device list never waits on a string of ERP calls (the rest are filled
	 * on the next view, or by the daily check). lookup_serial() caches its
	 * answers for 10 minutes.
	 *
	 * @param string $serial Serial.
	 * @return array|false|string|null Sale row; false = no such sale; 'down' = the ERP did not answer; null = not asked.
	 */
	private static function erp_sale_for_sku( $serial ) {
		if ( '' === trim( (string) $serial ) || ! class_exists( 'AUN_App_ERP' ) || ! AUN_App_ERP::configured()
			|| self::$erp_sku_budget < 1 || get_transient( self::ERP_SKU_DOWN ) ) {
			return null;
		}
		self::$erp_sku_budget--;
		$sale = AUN_App_ERP::lookup_serial( (string) $serial );
		if ( is_wp_error( $sale ) ) {
			// ⚠️ One ERP request may wait 15 s. While it is not answering, no
			// device list anywhere asks again for 10 minutes — a SKU is never
			// worth making a customer's app hang.
			set_transient( self::ERP_SKU_DOWN, 1, 10 * MINUTE_IN_SECONDS );
			return 'down';
		}
		return is_array( $sale ) ? $sale : false;
	}

	/** ERP lookups for missing SKUs still allowed in this request (see erp_sale_for_sku()). */
	private static $erp_sku_budget = 2;

	/** Transient: the ERP did not answer a SKU lookup — stop asking for a while. */
	const ERP_SKU_DOWN = 'aun_app_erp_sku_down';

	private static function product_name_by_id( $wp_id ) {
		$wp_id = (int) $wp_id;
		if ( $wp_id <= 0 ) {
			return '';
		}
		global $wpdb;
		$t = self::t_prods();
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM $t WHERE id = %d", $wp_id ) );
	}

	/**
	 * Resolve an ERP product (by its ERP product id) to the WP model — EXACTLY,
	 * via slb_products.erp_product_id. Never guesses by name.
	 *
	 * @param int    $erp_product_id ERP product id.
	 * @param string $erp_name       ERP product name (display fallback only).
	 * @return array{id:int,name:string,matched:bool}
	 */
	private static function product_from_erp( $erp_product_id, $erp_name = '' ) {
		$wp_id = self::wp_product_id_from_erp( $erp_product_id );
		if ( $wp_id > 0 ) {
			return array( 'id' => $wp_id, 'name' => self::product_name_by_id( $wp_id ), 'matched' => true );
		}
		return array( 'id' => 0, 'name' => substr( trim( (string) $erp_name ), 0, 191 ), 'matched' => false );
	}

	/**
	 * The distinct content model ids for a customer's devices (0 excluded).
	 *
	 * @param string $canonical Canonical phone.
	 * @param int    $user_id   User id.
	 * @return int[]
	 */
	public static function user_model_ids( $canonical, $user_id ) {
		$ids = array();
		foreach ( self::get_devices( $canonical, $user_id ) as $d ) {
			if ( (int) $d['model_id'] > 0 ) {
				$ids[] = (int) $d['model_id'];
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Shape one registration row for the app.
	 *
	 * @param object $r Registration row joined with distributor name.
	 * @return array
	 */
	public static function device_payload( $r ) {
		$start = ! empty( $r->purchase_date ) && '0000-00-00' !== $r->purchase_date
			? $r->purchase_date
			: date( 'Y-m-d', strtotime( $r->created_at ) );
		// Duration from the ERP product of this serial (cached lookup).
		list( $wd, $wu ) = self::erp_warranty_for_serial( (string) $r->serial );
		$warranty        = self::warranty_from( $start, $wd, $wu );

		// Authoritative: the serial's real product from the hourly sync; only
		// if unsynced do we fall back to the exact selected model name.
		$model_id = self::wp_product_id_from_serial( $r->serial )
			?: self::resolve_model_id( (string) $r->product_model );

		// The SKU of the ERP product this unit is (see registration_sku()).
		// Not worked out for a rejected registration.
		$sku = 'rejected' !== (string) $r->status ? self::registration_sku( (string) $r->serial, (int) $model_id ) : '';

		return array(
			'id'            => (int) $r->id,
			'source'        => 'registration',      // dealer purchase the customer registered
			'removable'     => true,
			'serial'        => (string) $r->serial,
			// Step A3: the website's name for this unit's product (App name → title),
			// else the name typed at registration. The lines below keep using the
			// saved name for matching.
			'model'         => class_exists( 'AUN_App_Projectors' ) && 'rejected' !== (string) $r->status
				? AUN_App_Projectors::app_name( $sku, '', '', (string) $r->product_model )
				: (string) $r->product_model,
			'model_id'      => $model_id,
			// Not shown; the planner and the dust-filter reminders match the
			// product with it, exactly as the remote does.
			'sku'           => $sku,
			// Where this model's dust filter is: back | bottom | none |
			// unknown. Sent with the DEVICE as well as with the reminder so
			// the "how do I clean it?" help can be reached from the projector
			// itself, not only from a notification the customer may have
			// already dismissed.
			'filter_location' => class_exists( 'AUN_App_Filters' )
				? AUN_App_Filters::location_for( array(
					'serial'   => (string) $r->serial,
					'model'    => (string) $r->product_model,
					'model_id' => $model_id,
					'sku'      => $sku,
				) )
				: 'unknown',
			// The phone remote for this model (null = no Remote button). Not
			// for a rejected registration: that serial is not theirs.
			'remote'        => class_exists( 'AUN_App_Remote' ) && 'rejected' !== (string) $r->status
				? AUN_App_Remote::for_device( array(
					'serial'   => (string) $r->serial,
					'model'    => (string) $r->product_model,
					'model_id' => $model_id,
					'sku'      => $sku,
				) )
				: null,
			'status'        => (string) $r->status,
			'purchase_date' => ! empty( $r->purchase_date ) && '0000-00-00' !== $r->purchase_date ? $r->purchase_date : '',
			'dealer'        => (string) ( ! empty( $r->distributor_name ) ? $r->distributor_name : $r->dealer_name ),
			'invoice_no'    => (string) $r->invoice_no,
			'registered_at' => date( 'Y-m-d', strtotime( $r->created_at ) ),
			// Warranty only counts once the registration is approved.
			'warranty'      => 'approved' === $r->status ? $warranty : null,
		);
	}

	/**
	 * Shape a direct-purchase link row (aun_app_devices) for the app. A direct
	 * purchase is always "covered" from its ERP sale date — no approval step.
	 *
	 * @param object $a Row from aun_app_devices.
	 * @return array
	 */
	public static function direct_payload( $a ) {
		$start = ! empty( $a->purchase_date ) && '0000-00-00' !== $a->purchase_date
			? $a->purchase_date
			: date( 'Y-m-d', strtotime( $a->created_at ) );

		// Duration captured at link time; live (cached) lookup covers links
		// created before v1.9.
		$wd = (int) ( $a->warranty_duration ?? 0 );
		$wu = (string) ( $a->warranty_unit ?? '' );
		if ( $wd < 1 ) {
			list( $wd, $wu ) = self::erp_warranty_for_serial( (string) $a->serial );
		}

		// The SKU of the ERP product it was sold as — what finds its website
		// product and colour variation (see direct_sku()).
		$sku = self::direct_sku( $a );

		return array(
			'id'            => (int) $a->id,
			'source'        => 'direct',            // bought directly from AUN — no registration
			'removable'     => true,
			'serial'        => (string) $a->serial,
			// Step A3: the website's name for this unit's product, else the ERP name
			// saved when it was linked.
			'model'         => class_exists( 'AUN_App_Projectors' )
				? AUN_App_Projectors::app_name( $sku, '', '', (string) $a->model )
				: (string) $a->model,
			// Not shown; lets the planner (AUN_App_REST::projectors) find the
			// owner's own product by SKU, as it does for a dealer-sold unit.
			'sku'           => $sku,
			// Authoritative: the ERP product id captured when the device was
			// linked; exact model name only as a fallback.
			'model_id'      => self::wp_product_id_from_erp( $a->erp_product_id ?? 0 )
				?: self::resolve_model_id( (string) $a->model ),
			// Where this model's dust filter is: back | bottom | none |
			// unknown. Sent with the DEVICE as well as with the reminder so
			// the "how do I clean it?" help can be reached from the projector
			// itself, not only from a notification the customer may have
			// already dismissed.
			'filter_location' => class_exists( 'AUN_App_Filters' )
				? AUN_App_Filters::location_for( array(
					'serial'         => (string) $a->serial,
					'model'          => (string) $a->model,
					'erp_product_id' => (int) ( $a->erp_product_id ?? 0 ),
					'sku'            => $sku,
				) )
				: 'unknown',
			// The phone remote for this model (null = no Remote button).
			'remote'        => class_exists( 'AUN_App_Remote' )
				? AUN_App_Remote::for_device( array(
					'serial'         => (string) $a->serial,
					'model'          => (string) $a->model,
					'erp_product_id' => (int) ( $a->erp_product_id ?? 0 ),
					'sku'            => $sku,
				) )
				: null,
			'status'        => 'direct',
			'purchase_date' => $start,
			'dealer'        => 'AUN (direct purchase)',
			'invoice_no'    => (string) $a->invoice_no,
			'registered_at' => date( 'Y-m-d', strtotime( $a->created_at ) ),
			'warranty'      => self::warranty_from( $start, $wd, $wu ),
		);
	}

	/* --------------------------------------------------------------------- *
	 * Direct-purchase links (aun_app_devices)
	 * --------------------------------------------------------------------- */

	/**
	 * Link a direct-sale device to a user (idempotent on serial). Never sends
	 * any notification and never touches the warranty-registration tables.
	 *
	 * @param array $args {user_id, phone, serial, model, purchase_date, invoice_no, erp_contact_id, erp_product_id}
	 * @return array{ok:bool,code:string,device?:array}
	 */
	public static function link_direct( $args ) {
		global $wpdb;
		$table  = aun_app_api_devices_table();
		$serial = self::sanitize_serial( $args['serial'] );
		if ( '' === $serial ) {
			return array( 'ok' => false, 'code' => 'invalid_serial' );
		}

		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE serial = %s", $serial ) );
		if ( $existing ) {
			// Already linked. If it's this user's, just return it; else it's taken.
			if ( (int) $existing->user_id === (int) $args['user_id'] ) {
				return array( 'ok' => true, 'code' => 'exists', 'device' => self::direct_payload( $existing ) );
			}
			return array( 'ok' => false, 'code' => 'owned_by_other' );
		}

		// A registration for this serial that someone ELSE holds (e.g. the
		// buyer transferred it to a person without the app) wins over the ERP
		// sale — the buyer's login sync must not pull it back.
		if ( self::available() ) {
			$reg = $wpdb->get_row( $wpdb->prepare( 'SELECT id, phone, status FROM ' . self::t_regs() . ' WHERE serial = %s', $serial ) );
			if ( $reg && ! in_array( $reg->status, array( 'released', 'rejected' ), true )
				&& ! in_array( (string) $reg->phone, AUN_App_Phone::variants( (string) $args['phone'] ), true ) ) {
				return array( 'ok' => false, 'code' => 'owned_by_other' );
			}
		}

		// The "brain" for removed devices:
		//  - AUTO path (login/refresh sync): if the customer previously removed
		//    THIS purchase, don't silently re-add it. A genuinely new purchase of
		//    the same unit (different invoice) is not "dismissed" — link it and
		//    forget the old dismissal.
		//  - MANUAL path (scan / find-by-phone / add-device): the customer is
		//    explicitly asking for it, so any dismissal is cleared and it links.
		$auto = ! empty( $args['auto'] );
		if ( $auto ) {
			if ( self::is_purchase_dismissed( (int) $args['user_id'], $serial, $args ) ) {
				return array( 'ok' => false, 'code' => 'dismissed' );
			}
		}
		// Either it's a manual add, or the auto sale differs from what was
		// dismissed — clear any stale dismissal so it can be re-linked cleanly.
		self::clear_dismissal( (int) $args['user_id'], $serial );

		$pdate = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $args['purchase_date'] ?? '' ) ) ? $args['purchase_date'] : null;

		$insert = array(
			'user_id'           => (int) $args['user_id'],
			'phone'             => (string) $args['phone'],
			'serial'            => $serial,
			'model'             => sanitize_text_field( (string) ( $args['model'] ?? '' ) ),
			'purchase_date'     => $pdate,
			'invoice_no'        => sanitize_text_field( (string) ( $args['invoice_no'] ?? '' ) ),
			'erp_contact_id'    => (int) ( $args['erp_contact_id'] ?? 0 ),
			'erp_product_id'    => (int) ( $args['erp_product_id'] ?? 0 ),
			// The invoice-printed warranty, captured at link time.
			'warranty_duration' => isset( $args['warranty_duration'] ) && null !== $args['warranty_duration']
				? (int) $args['warranty_duration'] : null,
			'warranty_unit'     => sanitize_text_field( (string) ( $args['warranty_unit'] ?? '' ) ),
			'source'            => 'direct',
			'created_at'        => current_time( 'mysql' ),
			// Just confirmed against the ERP — the daily sweep can skip it for
			// a day.
			'verified_at'       => current_time( 'mysql' ),
			'verify_misses'     => 0,
		);
		// The ERP product's SKU (v25). Only where the column exists: a failed
		// upgrade must never break linking a customer's projector.
		if ( self::devices_have_sku() ) {
			$insert['product_sku'] = self::clean_sku( $args['product_sku'] ?? '' );
		}
		$ok = $wpdb->insert( $table, $insert );

		if ( false === $ok ) {
			return array( 'ok' => false, 'code' => 'db_error' );
		}
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", (int) $wpdb->insert_id ) );
		// It has an owner again: the release marker (if any) is spent.
		if ( class_exists( 'AUN_App_Transfers' ) ) {
			AUN_App_Transfers::clear_release( $serial );
		}
		return array( 'ok' => true, 'code' => 'linked', 'device' => self::direct_payload( $row ) );
	}

	/* --------------------------------------------------------------------- *
	 * Dismissed-purchases ledger — remembers auto-linked devices the customer
	 * deliberately removed, so the ERP auto-sync doesn't resurrect them.
	 * --------------------------------------------------------------------- */

	/**
	 * Record that a customer removed an auto-linked purchase, so the login/
	 * refresh sync won't add it back. Idempotent per (user, serial).
	 *
	 * @param int    $user_id    Owner.
	 * @param string $serial     Serial being dismissed.
	 * @param string $invoice_no ERP invoice of the dismissed sale (may be '').
	 * @param string $sale_date  Purchase date Y-m-d (may be '').
	 */
	public static function record_dismissal( $user_id, $serial, $invoice_no = '', $sale_date = '' ) {
		global $wpdb;
		$serial = self::sanitize_serial( $serial );
		if ( (int) $user_id < 1 || '' === $serial ) {
			return;
		}
		$t     = self::t_dismissed();
		$pdate = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $sale_date ) ? $sale_date : null;
		$data  = array(
			'invoice_no'   => sanitize_text_field( (string) $invoice_no ),
			'sale_date'    => $pdate,
			'dismissed_at' => current_time( 'mysql' ),
		);

		// One row per (user, serial): update in place if it already exists.
		$id = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM $t WHERE user_id = %d AND serial = %s",
			(int) $user_id, $serial
		) );
		if ( $id ) {
			$wpdb->update( $t, $data, array( 'id' => (int) $id ) );
			return;
		}
		$wpdb->insert( $t, array_merge( $data, array(
			'user_id' => (int) $user_id,
			'serial'  => $serial,
		) ) );
	}

	/** Forget a dismissal (on manual re-add, or a genuinely new purchase). */
	public static function clear_dismissal( $user_id, $serial ) {
		global $wpdb;
		$serial = self::sanitize_serial( $serial );
		if ( (int) $user_id < 1 || '' === $serial ) {
			return;
		}
		$wpdb->delete( self::t_dismissed(), array( 'user_id' => (int) $user_id, 'serial' => $serial ), array( '%d', '%s' ) );
	}

	/**
	 * Is this ERP sale the same purchase the customer previously dismissed?
	 *
	 * A dismissal suppresses THAT purchase, not the unit forever. The match:
	 *  - both have an invoice → same iff the invoice matches (the strongest key);
	 *  - otherwise fall back to the sale date → same iff the date matches;
	 *  - if there's nothing to compare, treat it as the same (suppress) — with no
	 *    distinguishing info, re-adding would just reopen the loop the customer
	 *    complained about; they can always add it back manually.
	 *
	 * A different invoice (or a different date when invoices are absent) means a
	 * genuinely new purchase of the same unit → NOT dismissed.
	 *
	 * @param int    $user_id User.
	 * @param string $serial  Serial.
	 * @param array  $sale    Candidate sale: invoice_no / purchase_date.
	 * @return bool
	 */
	public static function is_purchase_dismissed( $user_id, $serial, $sale ) {
		global $wpdb;
		$serial = self::sanitize_serial( $serial );
		if ( (int) $user_id < 1 || '' === $serial ) {
			return false;
		}
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM " . self::t_dismissed() . " WHERE user_id = %d AND serial = %s",
			(int) $user_id, $serial
		) );
		if ( ! $row ) {
			return false;
		}

		$d_inv  = trim( (string) $row->invoice_no );
		$s_inv  = trim( (string) ( $sale['invoice_no'] ?? '' ) );
		if ( '' !== $d_inv && '' !== $s_inv ) {
			return strcasecmp( $d_inv, $s_inv ) === 0;
		}

		$d_date = (string) ( $row->sale_date ?? '' );
		$s_date = (string) ( $sale['purchase_date'] ?? '' );
		if ( '' !== $d_date && '' !== $s_date ) {
			return substr( $d_date, 0, 10 ) === substr( $s_date, 0, 10 );
		}

		// No invoice and no date to distinguish by → keep it suppressed.
		return true;
	}

	/**
	 * User ids that should hear about content for a model (push targeting).
	 * model_id 0 = general content → every user with a live app session.
	 *
	 * @param int $model_id WP product id (slb_products.id) or 0.
	 * @return int[]
	 */
	public static function user_ids_for_model( $model_id ) {
		global $wpdb;
		$model_id = (int) $model_id;
		$ids      = array();

		if ( $model_id <= 0 ) {
			// General content: every account that can actually receive it.
			$t = aun_app_api_tokens_table();
			return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT user_id FROM $t WHERE expires_at > %s",
				current_time( 'mysql' )
			) ) );
		}

		// Direct links: resolve each row's model the same way direct_payload
		// does (exact ERP product id first, exact name only as fallback).
		$t_dev = aun_app_api_devices_table();
		foreach ( (array) $wpdb->get_results( "SELECT user_id, model, erp_product_id FROM $t_dev" ) as $row ) {
			$mid = self::wp_product_id_from_erp( (int) ( $row->erp_product_id ?? 0 ) )
				?: self::resolve_model_id( (string) $row->model );
			if ( $mid === $model_id ) {
				$ids[] = (int) $row->user_id;
			}
		}

		// Registrations: serial → synced product id (authoritative), else the
		// registered model name; then phone → app account(s).
		$t_regs = self::t_regs();
		foreach ( (array) $wpdb->get_results( "SELECT phone, serial, product_model FROM $t_regs WHERE status <> 'released' AND NOT ( status = 'rejected' AND COALESCE(notes,'') LIKE '%[ERP DIRECT SALE]%' )" ) as $row ) {
			$mid = self::wp_product_id_from_serial( (string) $row->serial )
				?: self::resolve_model_id( (string) $row->product_model );
			if ( $mid !== $model_id ) {
				continue;
			}
			$canonical = AUN_App_Phone::normalize( (string) $row->phone );
			if ( ! $canonical ) {
				continue;
			}
			foreach ( AUN_App_Phone::find_users( $canonical ) as $user ) {
				$ids[] = (int) $user->ID;
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/* --------------------------------------------------------------------- *
	 * Re-verification of direct links against the ERP
	 *
	 * A direct link exists for exactly one reason: the ERP says this customer
	 * bought this unit. If that stops being true — the sale was RETURNED (the
	 * ERP writes quantity_returned on the sell line; the sale itself stays
	 * final, so nothing else reveals it) or the sale record was DELETED — the
	 * link must go: the device leaves My Devices, its warranty and maintenance
	 * reminders stop, and the serial is freed so the next buyer can claim it.
	 *
	 * Dealer REGISTRATIONS are deliberately untouched: those are the customer's
	 * own proof of purchase from a dealer, approved by a human in the warranty
	 * plugin, and the ERP sale behind them belongs to the dealer, not to them.
	 * --------------------------------------------------------------------- */

	/** A "sale not found" must repeat this many times before we unlink. */
	const VERIFY_MISS_LIMIT = 2;

	/** Re-check each device about once a day. */
	const VERIFY_INTERVAL = DAY_IN_SECONDS;

	/** Devices per sweep (hourly cron) — bounds the ERP calls per run. */
	const VERIFY_BATCH = 40;

	/**
	 * Verify ONE direct link against the ERP.
	 *
	 * @param object $row aun_app_devices row.
	 * @return string 'ok' | 'returned' | 'missing' | 'unavailable'
	 */
	public static function verify_direct_device( $row ) {
		if ( ! AUN_App_ERP::configured() ) {
			return 'unavailable';
		}

		$sale = AUN_App_ERP::lookup_serial( (string) $row->serial );

		// Transport/HTTP failure — the ERP is simply unreachable. NEVER treat
		// an outage as "the customer never bought it".
		if ( is_wp_error( $sale ) ) {
			return 'unavailable';
		}
		if ( is_array( $sale ) ) {
			self::remember_erp_sku( (string) $row->serial, $sale ); // the fresh answer wins (audit 1.122.2)
			// Links made before 1.118.1 have no SKU; this sale has it. And the
			// ERP is the source of the SKU: when its product's SKU is
			// corrected there (APB-U002-PRO → APB-U002-PRO-SLV, the website's),
			// the stored copy follows within a day, so owners who bought
			// before the correction reach the product too (1.120.3).
			// store_direct_sku() still refuses a sale of another ERP product.
			$have = trim( (string) ( $row->product_sku ?? '' ) );
			$now  = self::clean_sku( $sale['product_sku'] ?? '' );
			if ( '' === $have || ( '' !== $now && 0 !== strcasecmp( $have, $now ) ) ) {
				self::store_direct_sku( $row, $sale );
			}
			return ! empty( $sale['returned'] ) ? 'returned' : 'ok';
		}
		return 'missing'; // definitive found:false from the ERP
	}

	/**
	 * Apply a verification result to a device row.
	 *
	 * @param object $row    aun_app_devices row.
	 * @param string $result From verify_direct_device().
	 * @return string Action taken: 'kept' | 'unlinked' | 'strike' | 'skipped'.
	 */
	public static function apply_verification( $row, $result ) {
		global $wpdb;
		$table = aun_app_api_devices_table();
		$now   = current_time( 'mysql' );

		// ERP unreachable: leave everything exactly as it is and try later.
		if ( 'unavailable' === $result ) {
			return 'skipped';
		}

		// A return is a definitive business event — unlink at once.
		if ( 'returned' === $result ) {
			self::unlink_verified( $row, 'returned' );
			return 'unlinked';
		}

		if ( 'missing' === $result ) {
			$misses = (int) ( $row->verify_misses ?? 0 ) + 1;
			if ( $misses >= self::VERIFY_MISS_LIMIT ) {
				self::unlink_verified( $row, 'sale_deleted' );
				return 'unlinked';
			}
			$wpdb->update( $table, array(
				'verify_misses' => $misses,
				'verified_at'   => $now,
			), array( 'id' => (int) $row->id ) );
			return 'strike';
		}

		// Still a valid sale — clear any earlier strike.
		$wpdb->update( $table, array(
			'verify_misses' => 0,
			'verified_at'   => $now,
		), array( 'id' => (int) $row->id ) );
		return 'kept';
	}

	/**
	 * Remove a link the ERP no longer backs, and clean up what hangs off it.
	 *
	 * @param object $row    aun_app_devices row.
	 * @param string $reason 'returned' | 'sale_deleted'.
	 */
	private static function unlink_verified( $row, $reason ) {
		global $wpdb;

		$wpdb->delete( aun_app_api_devices_table(), array( 'id' => (int) $row->id ), array( '%d' ) );

		// Dust-filter reminders for a projector they no longer own would be
		// nonsense — drop this serial's reminders for this user.
		if ( class_exists( 'AUN_App_Notices' ) ) {
			AUN_App_Notices::delete_for_serial( (int) $row->user_id, (string) $row->serial );
		}

		error_log( sprintf(
			'AUN APP API: unlinked device %s from user #%d (%s).',
			(string) $row->serial,
			(int) $row->user_id,
			$reason
		) );
	}

	/**
	 * Hourly sweep: verify the direct links that are due (never checked, or
	 * checked more than VERIFY_INTERVAL ago), oldest first.
	 *
	 * @return array{checked:int,unlinked:int,strikes:int,skipped:int}
	 */
	public static function verify_devices_batch() {
		global $wpdb;
		$stats = array( 'checked' => 0, 'unlinked' => 0, 'strikes' => 0, 'skipped' => 0 );

		if ( ! AUN_App_ERP::configured() ) {
			return $stats;
		}

		$table = aun_app_api_devices_table();
		$due   = date( 'Y-m-d H:i:s', current_time( 'timestamp' ) - self::VERIFY_INTERVAL );

		$rows = (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM $table
			 WHERE verified_at IS NULL OR verified_at <= %s
			 ORDER BY verified_at IS NULL DESC, verified_at ASC
			 LIMIT %d",
			$due,
			self::VERIFY_BATCH
		) );

		foreach ( $rows as $row ) {
			$action = self::apply_verification( $row, self::verify_direct_device( $row ) );
			$stats['checked']++;
			if ( 'unlinked' === $action ) {
				$stats['unlinked']++;
			} elseif ( 'strike' === $action ) {
				$stats['strikes']++;
			} elseif ( 'skipped' === $action ) {
				$stats['skipped']++;
				break; // ERP is down — stop hammering it, resume next hour.
			}
		}

		return $stats;
	}

	/**
	 * Remove a device the user owns, freeing its serial for re-registration.
	 *
	 * @param int    $user_id   Requesting user.
	 * @param string $canonical Their canonical phone.
	 * @param string $source    'direct' | 'registration'.
	 * @param int    $id        Row id in the matching table.
	 * @return bool
	 */
	public static function remove_device( $user_id, $canonical, $source, $id ) {
		global $wpdb;
		$id = (int) $id;

		if ( 'direct' === $source ) {
			$table = aun_app_api_devices_table();
			$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ) );
			if ( ! $row || (int) $row->user_id !== (int) $user_id ) {
				return false;
			}
			$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
			// Remember the customer chose to remove this ERP purchase, so the
			// login/refresh auto-sync won't silently link it back. The serial
			// itself is freed (row deleted) for another buyer; this ledger is
			// per-user only.
			self::record_dismissal(
				(int) $user_id,
				(string) $row->serial,
				(string) ( $row->invoice_no ?? '' ),
				(string) ( $row->purchase_date ?? '' )
			);
			// The projector is off the account — its filter reminders go too.
			if ( class_exists( 'AUN_App_Notices' ) ) {
				AUN_App_Notices::delete_for_serial( (int) $user_id, (string) $row->serial );
			}
			// RELEASED, not forgotten: the next person to add it takes over the
			// warranty that is left, from the original sale date.
			if ( class_exists( 'AUN_App_Transfers' ) ) {
				AUN_App_Transfers::release_direct( $row );
			}
			return true;
		}

		// registration: only the owner (phone match) may remove it.
		$t_regs   = self::t_regs();
		$row      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t_regs WHERE id = %d", $id ) );
		$variants = AUN_App_Phone::variants( $canonical );
		if ( ! $row || ! in_array( (string) $row->phone, $variants, true ) ) {
			return false;
		}
		if ( class_exists( 'AUN_App_Notices' ) ) {
			AUN_App_Notices::delete_for_serial( (int) $user_id, (string) $row->serial );
		}
		if ( 'approved' === $row->status ) {
			// ⚠️ RELEASE, never delete, an approved registration. Deleting it
			// let the serial be registered again with a NEW purchase date — a
			// fresh warranty for a resold projector, or for the same owner
			// simply removing and re-adding it. The record stays, with its
			// original date; the next person to add it takes over the rest.
			$wpdb->update(
				$t_regs,
				array(
					'status' => 'released',
					'notes'  => (string) $row->notes . ' | Released by the owner (' . $row->phone . ') via the app on ' . current_time( 'Y-m-d' ) . '.',
				),
				array( 'id' => $id )
			);
			if ( class_exists( 'AUN_App_Transfers' ) ) {
				AUN_App_Transfers::cancel_pending( (string) $row->serial, 'owner released the projector' );
			}
		} else {
			// Never approved, so no warranty exists to carry over — gone.
			$wpdb->delete( $t_regs, array( 'id' => $id ), array( '%d' ) );
		}
		$wpdb->update( self::t_serials(), array( 'registered' => 0, 'registration_id' => null ), array( 'registration_id' => $id ) );
		// A removed registration that was still being checked leaves the
		// admin's queue — the badge has to know.
		self::flush_admin_badge();
		return true;
	}

	/**
	 * Clear the admin toolbar's "needs a human" badge.
	 *
	 * ⚠️ The warranty plugin calls slb_flush_manual_counts() at every one of its
	 * own write sites (2.9.0). The app writes the SAME rows — a registration
	 * awaiting review, or one removed by its owner — so without this the badge
	 * kept a count up to a minute old whenever the customer, rather than the
	 * admin, was the one who changed something. Guarded: the app-api is usable
	 * on a site whose warranty plugin is older than 2.9.0.
	 */
	private static function flush_admin_badge() {
		if ( function_exists( 'slb_flush_manual_counts' ) ) {
			slb_flush_manual_counts();
		}
	}

	/**
	 * All registrations belonging to a phone number (any stored format).
	 *
	 * @param string $canonical 8801XXXXXXXXX
	 * @return array[]
	 */
	/**
	 * Auto-discover the customer's own retail (non-Dealer) purchases from the
	 * ERP by their login phone and link them — so a device shows up in "My
	 * Devices" the moment a retail sale is recorded, with NO scanning or manual
	 * step. Dealer-group sales are deliberately left for manual registration.
	 *
	 * Throttled per user so opening the app doesn't hammer the ERP; a fresh
	 * login forces it. Because it runs on every (throttled) devices load, a
	 * sale recorded AFTER the customer installed the app is picked up on the
	 * next open too — past or future, it just appears.
	 *
	 * @param int    $user_id   User id.
	 * @param string $canonical Login phone 8801XXXXXXXXX.
	 * @param bool   $force     Skip the throttle (used on login).
	 */
	public static function sync_own_purchases( $user_id, $canonical, $force = false ) {
		$user_id = (int) $user_id;
		if ( $user_id < 1 || '' === (string) $canonical || ! AUN_App_ERP::configured() ) {
			return;
		}

		$throttle = 'aun_app_own_sync_' . $user_id;
		if ( ! $force && get_transient( $throttle ) ) {
			return;
		}

		// purchases_by_phone() links retail sales and flags dealer ones; we only
		// need the side effect (the linking) here.
		$result = self::purchases_by_phone( $canonical, array(
			'user_id' => $user_id,
			'phone'   => $canonical,
			// Passive background sync — respect devices the customer removed.
			'auto'    => true,
		) );

		// Only start the cooldown when the ERP actually answered — an outage
		// should retry on the next load, not stay silent for minutes.
		if ( ! is_wp_error( $result ) ) {
			set_transient( $throttle, 1, 5 * MINUTE_IN_SECONDS );
		}
	}

	public static function get_devices( $canonical, $user_id = 0 ) {
		global $wpdb;

		$out  = array();
		$seen = array();

		// 1. Direct purchases (bought from AUN — no registration needed).
		if ( $user_id > 0 ) {
			$table = aun_app_api_devices_table();
			$rows  = $wpdb->get_results( $wpdb->prepare(
				"SELECT * FROM $table WHERE user_id = %d ORDER BY created_at DESC",
				(int) $user_id
			) );
			foreach ( (array) $rows as $a ) {
				$out[]              = self::direct_payload( $a );
				$seen[ $a->serial ] = true;
			}
		}

		// 2. Dealer purchases the customer registered (matched by phone).
		if ( '' !== (string) $canonical ) {
			$variants     = AUN_App_Phone::variants( $canonical );
			$placeholders = implode( ',', array_fill( 0, count( $variants ), '%s' ) );
			$t_regs       = self::t_regs();
			$t_dist       = self::t_dist();

			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT r.*, d.name AS distributor_name
					 FROM $t_regs r
					 LEFT JOIN $t_dist d ON r.distributor_id = d.id
					 WHERE r.phone IN ($placeholders) AND r.status <> 'released'
					   AND NOT ( r.status = 'rejected' AND COALESCE(r.notes,'') LIKE '%[ERP DIRECT SALE]%' )
					 ORDER BY r.created_at DESC",
					$variants
				)
			);
			foreach ( (array) $rows as $r ) {
				if ( isset( $seen[ $r->serial ] ) ) {
					continue;
				}
				$out[] = self::device_payload( $r );
			}
		}

		// 1.125.0: each projector's cleaning cycle (null when it has none).
		if ( class_exists( 'AUN_App_Care_Cycle' ) ) {
			$out = AUN_App_Care_Cycle::attach( $out, (int) $user_id );
		}

		return $out;
	}

	/**
	 * The warranty plugin's shop (slb_distributors.id) for a serial, so the app
	 * can preselect it on the registration form EXACTLY — never guessed from a
	 * name ("Star Tech Ltd." in the shop list is rarely spelled the same way as
	 * the customer record in the ERP).
	 *
	 *  1. The serial's own row in the synced dealer stock. That is the shop the
	 *     registration is checked against, so preselecting it can never cause a
	 *     "sold by a different shop" mismatch.
	 *  2. The ERP customer on the sale, via the Distributors page's ERP contact
	 *     ID — for a unit sold since the last stock sync.
	 *
	 * @param string $serial         Clean serial.
	 * @param int    $erp_contact_id ERP contact id on the sale (0 = unknown).
	 * @return int 0 when neither is known.
	 */
	public static function distributor_for( $serial, $erp_contact_id = 0 ) {
		global $wpdb;
		$id = (int) $wpdb->get_var( $wpdb->prepare(
			'SELECT distributor_id FROM ' . self::t_serials() . ' WHERE serial = %s',
			(string) $serial
		) );
		if ( $id > 0 ) {
			return $id;
		}
		$erp_contact_id = (int) $erp_contact_id;
		if ( $erp_contact_id <= 0 ) {
			return 0;
		}
		$t = self::t_dist();
		// Membership test (SHOW COLUMNS ... LIKE is unreliable on SQLite); the
		// column is optional on older installs.
		if ( ! in_array( 'erp_customer_id', (array) $wpdb->get_col( "SHOW COLUMNS FROM $t" ), true ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM $t WHERE erp_customer_id = %d ORDER BY id ASC LIMIT 1",
			$erp_contact_id
		) );
	}

	/** A shop's name as the registration form lists it ('' when unknown). */
	private static function distributor_name( $id ) {
		global $wpdb;
		if ( (int) $id <= 0 ) {
			return '';
		}
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . self::t_dist() . ' WHERE id = %d', (int) $id ) );
	}

	/**
	 * Look up one serial: registered? in dealer records? unknown?
	 *
	 * @param string $serial    Serial as typed.
	 * @param string $canonical Requesting user's canonical phone.
	 * @return array
	 */
	/**
	 * 1.126.9: a website claim rejected AUTOMATICALLY because the ERP shows the unit was
	 * sold directly by AUN to someone else (warranty plugin slb_settle_direct_sales()).
	 * It owns nothing for anyone -- the ERP buyer does -- unlike a staff rejection.
	 */
	public static function is_direct_sale_claim( $reg ) {
		return $reg && 'rejected' === (string) $reg->status && false !== strpos( (string) ( $reg->notes ?? '' ), '[ERP DIRECT SALE]' );
	}

	public static function check_serial( $serial, $canonical ) {
		global $wpdb;

		$serial = self::sanitize_serial( $serial );
		if ( '' === $serial ) {
			return array( 'state' => 'invalid' );
		}

		$t_regs    = self::t_regs();
		$t_dist    = self::t_dist();
		$t_serials = self::t_serials();

		$reg = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT r.*, d.name AS distributor_name
				 FROM $t_regs r
				 LEFT JOIN $t_dist d ON r.distributor_id = d.id
				 WHERE r.serial = %s",
				$serial
			)
		);

		if ( $reg && 'released' === $reg->status ) {
			// Its owner let it go: whoever adds it next takes over the rest of
			// the ORIGINAL warranty — shown before they tap, nothing reset.
			$preview         = clone $reg;
			$preview->status = 'approved';
			return array(
				'state'  => 'released',
				'device' => self::device_payload( $preview ),
			);
		}
		if ( $reg && 'rejected' === $reg->status
			&& ( ! in_array( (string) $reg->phone, AUN_App_Phone::variants( $canonical ), true )
				|| self::is_direct_sale_claim( $reg ) ) ) {
			// 1.126.9: ...and a claim rejected AUTOMATICALLY because the ERP shows a direct
			// sale owns nothing, even for the person who made it: the ERP buyer owns the
			// projector, so they are offered "ask the owner to transfer it" like anyone
			// else (they were shown it as their own, "Rejected", with no way forward).
			// Staff turned down SOMEONE ELSE's claim. That must not block the
			// real owner for ever — they register, and it goes to review.
			$reg = null;
		}
		if ( $reg ) {
			$variants = AUN_App_Phone::variants( $canonical );
			if ( in_array( (string) $reg->phone, $variants, true ) ) {
				return array(
					'state'  => 'registered_own',
					'device' => self::device_payload( $reg ),
				);
			}
			$reg_phone = AUN_App_Phone::normalize( $reg->phone );
			return array(
				'state'        => 'registered_other',
				'masked_phone' => $reg_phone ? AUN_App_Phone::mask( $reg_phone ) : '',
			);
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT s.*, d.name AS dealer_name
				 FROM $t_serials s
				 LEFT JOIN $t_dist d ON s.distributor_id = d.id
				 WHERE s.serial = %s",
				$serial
			)
		);

		// 1.126.0: the dealer is shown, never asked -- a listed serial without one gets it
		// from the ERP now (warranty plugin 3.2.0), so the app can show it.
		if ( $row && empty( $row->distributor_id ) && function_exists( 'slb_fill_missing_dealer' ) ) {
			$dist = (int) slb_fill_missing_dealer( $serial, (int) $row->id );
			if ( $dist > 0 ) {
				$row->distributor_id = $dist;
				$row->dealer_name    = self::distributor_name( $dist );
			}
		}

		if ( $row ) {
			$supplied = ! empty( $row->shipped_date ) && '0000-00-00' !== $row->shipped_date
				? (string) $row->shipped_date
				: '';
			$shipped  = '' !== $supplied ? $supplied : date( 'Y-m-d', strtotime( $row->created_at ) );
			return array(
				'state'           => 'in_dealer_records',
				'dealer'          => (string) $row->dealer_name,
				'dealer_id'       => (int) ( $row->distributor_id ?? 0 ),
				'suggested_model' => self::product_name_by_id( (int) ( $row->product_id ?? 0 ) ),
				// ⚠️ The app's date picker opens on this day, so it is only ever the
				// REAL supply date -- the one register_device() enforces. Never the
				// day the row was added: for a serial pasted without a date that is
				// often months after the sale, and the app then refused the
				// customer's real purchase date. Blank = we do not know = no limit.
				'shipped_date'    => $supplied,
				// If never registered, warranty counts from the dealer sale date.
				'warranty'        => self::warranty_from( $shipped, ...self::erp_warranty_for_serial( $serial ) ),
				'prompt_register' => true,
			);
		}

		return array(
			'state'           => 'unknown',
			'prompt_register' => true,
		);
	}

	/**
	 * Distributor list for the registration form dropdown.
	 *
	 * @return array[]
	 */
	public static function dealers() {
		global $wpdb;
		$t    = self::t_dist();
		$rows = $wpdb->get_results( "SELECT id, name, address FROM $t ORDER BY name ASC" );
		$out  = array();
		foreach ( (array) $rows as $d ) {
			$out[] = array(
				'id'      => (int) $d->id,
				'name'    => (string) $d->name,
				'address' => (string) $d->address,
			);
		}
		return $out;
	}

	/**
	 * Product model list.
	 *
	 * @return array[]
	 */
	public static function models() {
		global $wpdb;
		$t    = self::t_prods();
		$rows = $wpdb->get_results( "SELECT id, name FROM $t ORDER BY name ASC" );
		$out  = array();
		foreach ( (array) $rows as $p ) {
			$out[] = array(
				'id'   => (int) $p->id,
				'name' => (string) $p->name,
			);
		}
		return $out;
	}

	/**
	 * How many registrations came from the app (admin stat).
	 *
	 * @return int
	 */
	public static function app_registrations_count() {
		global $wpdb;
		if ( ! self::available() ) {
			return 0;
		}
		$t = self::t_regs();
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE notes LIKE %s", self::APP_NOTE . '%' )
		);
	}

	/* --------------------------------------------------------------------- *
	 * Register a device (mirrors the CF7 flow of the SLB plugin)
	 * --------------------------------------------------------------------- */

	public static function sanitize_serial( $serial ) {
		$serial = strtoupper( trim( (string) $serial ) );
		if ( ! preg_match( '/^[A-Z0-9\-_\/]{3,60}$/', $serial ) ) {
			return '';
		}
		return $serial;
	}

	/**
	 * Create a registration with the same auto-approve rules as the website form.
	 *
	 * @param array $args {
	 *     user_id, customer_name, phone (canonical), email, serial, model,
	 *     distributor_id, dealer_name, purchase_date (Y-m-d), invoice_no, invoice_file (URL)
	 * }
	 * @return array{ok:bool,code:string,message:string,device?:array,owned_by_you?:bool}
	 */
	public static function register_device( $args ) {
		global $wpdb;

		$t_regs    = self::t_regs();
		$t_serials = self::t_serials();
		$t_dist    = self::t_dist();
		$t_prods   = self::t_prods();

		$serial = self::sanitize_serial( isset( $args['serial'] ) ? $args['serial'] : '' );
		if ( '' === $serial ) {
			return array(
				'ok'      => false,
				'code'    => 'invalid_serial',
				'message' => 'Please enter a valid serial number.',
			);
		}

		// ⚠️ OWNERSHIP FIRST. A registration must never create a second owner,
		// or restart a warranty, for a projector the ownership rules already
		// cover. This endpoint is reachable directly (and by every older app),
		// and it used to accept all three of these with a NEW purchase date:
		//  - released by its owner  -> taken over, keeping the ORIGINAL date —
		//    exactly what "Add device" does, so an older app's register form
		//    lands in the same place instead of a dead end;
		//  - held in the app as a direct purchase -> it is somebody's already;
		//  - an unclaimed AUN direct sale -> it needs no registration at all.
		if ( class_exists( 'AUN_App_Transfers' ) ) {
			$acct  = ! empty( $args['account_phone'] ) ? $args['account_phone'] : $args['phone'];
			$owner = AUN_App_Transfers::owner_of( $serial );
			if ( in_array( $owner['kind'], array( 'released_registration', 'released_direct' ), true ) ) {
				$claim = AUN_App_Transfers::claim_released( $serial, array(
					'user_id'       => (int) $args['user_id'],
					'phone'         => (string) $acct,
					'customer_name' => (string) ( $args['customer_name'] ?? '' ),
					'email'         => (string) ( $args['email'] ?? '' ),
				) );
				if ( is_wp_error( $claim ) ) {
					return array(
						'ok'           => false,
						'code'         => 'already_registered',
						'message'      => $claim->get_error_message(),
						'owned_by_you' => false,
					);
				}
				return array(
					'ok'      => true,
					'code'    => 'approved',
					'message' => 'This projector was released by its previous owner. It is now yours, and its warranty continues from the original purchase date.',
					'device'  => $claim['device'],
				);
			}
			if ( 'direct' === $owner['kind'] ) {
				return array(
					'ok'           => false,
					'code'         => 'already_registered',
					'message'      => 'This serial number is already registered.',
					'owned_by_you' => (int) $owner['user_id'] === (int) $args['user_id'],
				);
			}
			// 1.126.9: a claim rejected because the ERP shows a direct sale -- even the
			// claimant's own -- is decided by the ERP sale, never re-registered over.
			if ( 'registration' === $owner['kind'] && $owner['row'] && self::is_direct_sale_claim( $owner['row'] ) ) {
				$direct = AUN_App_Transfers::transferable_owner( $serial );
				if ( is_wp_error( $direct ) || 'erp_direct' !== $direct['kind'] ) {
					return array(
						'ok'      => false,
						'code'    => 'try_later',
						'message' => 'We could not check this projector just now. Please try again in a few minutes.',
					);
				}
				if ( ! in_array( AUN_App_Phone::normalize( (string) $direct['phone'] ), AUN_App_Phone::variants( (string) $acct ), true ) ) {
					return array(
						'ok'           => false,
						'code'         => 'already_registered',
						'message'      => 'This projector was bought directly from AUN by another customer. To take it over, add it from "Add device" with its serial number and ask them to transfer it to you.',
						'owned_by_you' => false,
					);
				}
			}
			if ( 'none' === $owner['kind'] || ( 'registration' === $owner['kind'] && $owner['row'] && self::is_direct_sale_claim( $owner['row'] ) ) ) {
				$direct = AUN_App_Transfers::transferable_owner( $serial );
				if ( ! is_wp_error( $direct ) && 'erp_direct' === $direct['kind'] ) {
					return array(
						'ok'      => false,
						'code'    => 'direct_sale',
						'message' => 'This projector was bought directly from AUN, so it needs no registration. Add it from "Add device" with its serial number.',
					);
				}
			}
		}

		// Duplicate? (serial is UNIQUE in slb_registrations)
		$existing = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, phone, status, notes, dealer_name, product_model FROM $t_regs WHERE serial = %s", $serial )
		);
		if ( $existing && 'released' === $existing->status ) {
			// Its warranty is already running — taking it over keeps the
			// original date, so it is done from "Add device", never by a new
			// registration with a new date.
			return array(
				'ok'      => false,
				'code'    => 'released',
				'message' => 'This projector was released by its previous owner. Add it from "Add device" to take over its warranty.',
			);
		}
		$replaced_rejected = '';
		if ( $existing && 'rejected' === $existing->status
			&& ! in_array( (string) $existing->phone, AUN_App_Phone::variants( ! empty( $args['account_phone'] ) ? $args['account_phone'] : $args['phone'] ), true ) ) {
			// Staff rejected SOMEONE ELSE's claim. That must not lock the real
			// owner out: their registration replaces it and always goes to a
			// person (never auto-approved), with the history kept in the note.
			$replaced_rejected = ' | [HELD FOR REVIEW] Replaces a registration by ' . $existing->phone . ' that staff had rejected.';
			$wpdb->delete( $t_regs, array( 'id' => (int) $existing->id ), array( '%d' ) );
			$existing = null;
		}
		$carry_hold     = false;
		$corrected_note = '';
		$was_mismatch   = null; // the row being corrected, when it had FAILED the shop/model check
		if ( $existing && in_array( (string) $existing->status, array( 'pending', 'not_found', 'mismatch' ), true )
			&& in_array( (string) $existing->phone, AUN_App_Phone::variants( ! empty( $args['account_phone'] ) ? $args['account_phone'] : $args['phone'] ), true ) ) {
			// ⚠️ Their OWN registration, still being checked: let them correct
			// it, as the website form always has. The mismatch SMS says "please
			// register again and select the correct model / shop" — and the app
			// used to answer "already registered", with no way to do it.
			//
			// The history is kept, and a registration held for a PERSON stays
			// held: correcting it must never become a way round the review.
			$carry_hold     = false !== strpos( (string) $existing->notes, '[HELD FOR REVIEW]' );
			$was_mismatch   = ( 'mismatch' === (string) $existing->status ) ? $existing : null;
			$corrected_note = ' | Corrected by the customer on ' . current_time( 'Y-m-d' ) . ' — before: ' . (string) $existing->notes;
			$wpdb->delete( $t_regs, array( 'id' => (int) $existing->id ), array( '%d' ) );
			$existing = null;
		}
		if ( $existing ) {
			// "Yours" means the SIGNED-IN account, even if a different contact
			// number was typed on the form this time.
			$variants = AUN_App_Phone::variants( ! empty( $args['account_phone'] ) ? $args['account_phone'] : $args['phone'] );
			return array(
				'ok'           => false,
				'code'         => 'already_registered',
				'message'      => 'This serial number is already registered.',
				'owned_by_you' => in_array( (string) $existing->phone, $variants, true ),
				// ⚠️ WHICH state, because "already registered" is wrong for a
				// registration staff REJECTED: the customer's own device list
				// shows it as Rejected, and the scan and type paths already say
				// so. Only the manual form still called it registered.
				'status'       => (string) $existing->status,
			);
		}

		// Model must be one of the configured product models (same list as the website select).
		$model = sanitize_text_field( isset( $args['model'] ) ? $args['model'] : '' );
		$model_row = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, name FROM $t_prods WHERE LOWER(name) = LOWER(%s)", $model )
		);
		$has_models = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t_prods" ) > 0;
		if ( $has_models && ! $model_row ) {
			return array(
				'ok'      => false,
				'code'    => 'invalid_model',
				'message' => 'Please choose a valid product model.',
			);
		}
		if ( $model_row ) {
			$model = (string) $model_row->name;
		}

		// Purchase date: Y-m-d, not in the future, not absurdly old.
		$pdate = isset( $args['purchase_date'] ) ? trim( (string) $args['purchase_date'] ) : '';
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $pdate, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return array(
				'ok'      => false,
				'code'    => 'invalid_date',
				'message' => 'Please enter a valid purchase date.',
			);
		}
		$pdate_ts = strtotime( $pdate . ' 00:00:00' );
		// ⚠️ "Today" in the SITE's time. date() is UTC here, six hours behind
		// Bangladesh: from midnight to 6 am a projector bought that day was refused
		// as "in the future" -- in the app and in the spare-parts form alike.
		if ( $pdate > current_time( 'Y-m-d' ) || $pdate < '2015-01-01' ) {
			return array(
				'ok'      => false,
				'code'    => 'invalid_date',
				'message' => 'The purchase date cannot be in the future.',
			);
		}

		// Dealer (1.126.0): never the customer's to choose -- it comes from the serial's
		// own dealer record further down (warranty plugin 3.2.0 does the same). What an
		// older app still sends (a list pick, or "somewhere else" text) is only noted for
		// staff, and never refused: those apps must keep registering.
		$claimed_shop = sanitize_text_field( isset( $args['dealer_name'] ) ? $args['dealer_name'] : '' );
		$claimed_id   = isset( $args['distributor_id'] ) ? (int) $args['distributor_id'] : 0;
		$picked_name  = $claimed_id > 0 ? (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM $t_dist WHERE id = %d", $claimed_id ) ) : '';
		if ( '' !== $picked_name ) {
			$claimed_shop = $picked_name;
		}
		$claimed_shop   = trim( $claimed_shop );
		$distributor_id = 0;
		$dealer_name    = '';

		// Proof is mandatory: invoice/order number + a photo of the invoice.
		$invoice_no   = sanitize_text_field( isset( $args['invoice_no'] ) ? $args['invoice_no'] : '' );
		$invoice_file = esc_url_raw( isset( $args['invoice_file'] ) ? $args['invoice_file'] : '' );
		if ( '' === $invoice_no ) {
			return array(
				'ok'      => false,
				'code'    => 'invoice_required',
				'message' => 'Please enter the invoice / order number.',
			);
		}
		if ( '' === $invoice_file ) {
			return array(
				'ok'      => false,
				'code'    => 'invoice_photo_required',
				'message' => 'Please add a photo of your invoice.',
			);
		}

		// ── Auto-approve decision (same vocabulary as the SLB plugin) ──
		// Step A4: a serial the Serials list does not have yet is looked up in the ERP now
		// (warranty plugin 3.1.0), so a dealer customer is not kept waiting for the sync.
		if ( function_exists( 'slb_pull_serial_from_erp' ) ) {
			slb_pull_serial_from_erp( $serial );
		}
		$serial_row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM $t_serials WHERE serial = %s", $serial )
		);

		// A shop cannot sell what it has not received: a purchase dated before we
		// supplied the dealer is a mistake to fix, not a case for staff (the website
		// form refuses it the same way). The ERP answers when the sync has not yet.
		$supplied = ( $serial_row && ! empty( $serial_row->shipped_date ) && '0000-00-00' !== $serial_row->shipped_date ) ? (string) $serial_row->shipped_date : '';
		if ( '' === $supplied && class_exists( 'AUN_App_ERP' ) && AUN_App_ERP::configured() ) {
			$sale = AUN_App_ERP::lookup_serial( $serial );
			if ( is_array( $sale ) && empty( $sale['returned'] ) && AUN_App_ERP::is_dealer_sale( $sale ) ) {
				$supplied = substr( (string) $sale['sale_date'], 0, 10 );
			}
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $supplied ) && $pdate < $supplied ) {
			return array(
				'ok'      => false,
				'code'    => 'invalid_date',
				'message' => sprintf( 'We supplied this projector to the dealer on %s, so it cannot have been sold before that. Please check the date on your invoice.', date_i18n( 'j F Y', strtotime( $supplied . ' 12:00:00' ) ) ),
				'min_date' => $supplied,
			);
		}

		$slb  = self::slb_opts();
		$rule = isset( $slb['auto_approve_rule'] ) ? $slb['auto_approve_rule'] : 'match_serial_and_distributor';

		// The dealer the serial's own record names (none: staff read it from the invoice).
		if ( $serial_row && ! empty( $serial_row->distributor_id ) ) {
			$name_on_record = (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM $t_dist WHERE id = %d", (int) $serial_row->distributor_id ) );
			if ( '' !== $name_on_record ) {
				$distributor_id = (int) $serial_row->distributor_id;
				$dealer_name    = $name_on_record;
			}
		}
		$hold_note = '';
		$norm      = function ( $v ) { return strtolower( preg_replace( '/[^a-z0-9]+/i', '', (string) $v ) ); };
		// PICKING a different dealer from the list than our records name (only an older app
		// can) still warns of a mistyped serial -- someone else's unit: held for a person
		// below, as before. Typed text is NOT: the shop a customer visited is often a small
		// retailer the distributor supplied, and the spare-parts form sends the ERP's own
		// spelling. That is only noted.
		$shop_conflict = '' !== $picked_name && '' !== $dealer_name && $norm( $picked_name ) !== $norm( $dealer_name );
		if ( '' !== $claimed_shop && $norm( $claimed_shop ) !== $norm( $dealer_name ) && ! $shop_conflict ) {
			$hold_note .= ' | Customer named the shop "' . $claimed_shop . '"'
				. ( '' !== $dealer_name ? '; our records say "' . $dealer_name . '" (records used).' : ' (not in our records — check the invoice).' );
		}

		if ( 'off' === $rule ) {
			$status = 'pending';
		} elseif ( ! $serial_row ) {
			$status = 'not_found';
		} elseif ( $shop_conflict && 'match_serial' !== $rule ) {
			$status     = 'mismatch';
			$hold_note .= ' | SHOP MISMATCH: selected "' . $claimed_shop . '" but serial ' . $serial . ' was sold by "' . $dealer_name . '".';
		} else {
			// The serial is ours, and the dealer is the record's own: what is left to
			// check is the model (below). Same as the website.
			$status = 'approved';
		}

		// Listed from the ERP with a dealer (or model) the lists do not have yet: there
		// is nothing to compare with, so a person decides (same as the website, 3.1.1).
		if ( 'approved' === $status && $serial_row && function_exists( 'slb_erp_live_unmapped' ) ) {
			$unmapped = slb_erp_live_unmapped( $serial_row, $rule );
			if ( '' !== $unmapped ) {
				$status     = 'pending';
				$hold_note .= ' | [HELD FOR REVIEW] ' . $unmapped;
			}
		}

		// ⚠️ Same model/shop check as the website form. The app used to compare
		// only the shop, so a registration with the WRONG model was
		// auto-approved here while the website would have held it.
		if ( 'approved' === $status && $serial_row && function_exists( 'slb_registration_match_status' ) ) {
			$srow = $wpdb->get_row( $wpdb->prepare(
				"SELECT s.*, d.name AS distributor_name, p.name AS product_name FROM $t_serials s
				 LEFT JOIN $t_dist d ON s.distributor_id = d.id LEFT JOIN $t_prods p ON s.product_id = p.id
				 WHERE s.serial = %s",
				$serial
			) );
			if ( $srow ) {
				$match = slb_registration_match_status( $model, $dealer_name, $srow, $rule );
				if ( 'approved' !== $match['status'] ) {
					$status     = $match['status'];
					$hold_note .= ' | ' . $match['note'];
				}
			}
		}

		// ⚠️ Late-date guard. The warranty counts from the date typed here, so
		// a customer registering long after buying could type a recent date
		// and gain months. A purchase dated more than 180 days after the
		// dealer received the unit — or before it — is held for a person to
		// check against the invoice instead of approving on its own.
		$shipped = ( $serial_row && ! empty( $serial_row->shipped_date ) && '0000-00-00' !== $serial_row->shipped_date ) ? $serial_row->shipped_date : '';
		if ( '' !== $shipped && in_array( $status, array( 'approved', 'mismatch' ), true ) ) {
			$gap = (int) floor( ( $pdate_ts - strtotime( $shipped . ' 00:00:00' ) ) / DAY_IN_SECONDS );
			if ( $gap < 0 || $gap > 180 ) {
				$status     = 'pending';
				$hold_note .= sprintf(
					' | [HELD FOR REVIEW] Purchase date %s is %s the dealer received this unit (%s) — check the invoice date.',
					$pdate,
					$gap < 0 ? 'BEFORE' : $gap . ' days after',
					$shipped
				);
			}
		}
		// ⚠️ A correction after a FAILED shop/model check goes to a person. Letting
		// it auto-approve meant a wrong serial could become a warranty by trying
		// shops until one matched the ERP -- the website had the same hole (warranty
		// plugin 2.9.2). The marker matters: the nightly reconciler re-approves any
		// plain 'pending' row that does not carry it.
		if ( $was_mismatch && 'approved' === $status ) {
			$status     = 'pending';
			$hold_note .= sprintf(
				' | [HELD FOR REVIEW] Corrected after a mismatch — was shop "%s", model "%s". Check the invoice before approving.',
				(string) $was_mismatch->dealer_name,
				(string) $was_mismatch->product_model
			);
		}
		if ( '' !== $replaced_rejected || $carry_hold ) {
			$status = 'pending';
		}

		$customer_name = sanitize_text_field( isset( $args['customer_name'] ) ? $args['customer_name'] : '' );
		$email         = sanitize_email( isset( $args['email'] ) ? $args['email'] : '' );

		// Registered to a different number than the one signed in? Say so in the
		// record, so staff reading it know who submitted it for whom — the phone
		// column alone would show only the number that now owns the device.
		$note = self::APP_NOTE . ' (user #' . (int) $args['user_id'] . ')';
		if ( ! empty( $args['account_phone'] )
			&& ! in_array( (string) $args['phone'], AUN_App_Phone::variants( $args['account_phone'] ), true ) ) {
			$note .= ' — registered to ' . $args['phone'] . ' by the app account ' . $args['account_phone'];
		}
		// No box: this is the (shorter) number from the projector itself, which
		// the sales records never hold — so staff match it against the invoice
		// instead of hunting for a typo.
		// Only while it IS a short number: a no-box customer who then found the
		// full 12-digit serial must not leave staff a misleading note.
		if ( ! empty( $args['no_box'] ) && strlen( $serial ) < 10 ) {
			$note .= ' | Customer has no box — this serial is the number from the projector itself.';
		}
		$note .= $hold_note . $replaced_rejected . $corrected_note;
		// $invoice_no and $invoice_file were validated + sanitised above.

		$ok = $wpdb->insert(
			$t_regs,
			array(
				'serial'         => $serial,
				'distributor_id' => $distributor_id > 0 ? $distributor_id : null,
				'customer_name'  => $customer_name,
				'phone'          => (string) $args['phone'],
				'email'          => $email,
				'product_model'  => $model,
				'invoice_no'     => $invoice_no,
				'purchase_date'  => $pdate,
				'dealer_name'    => $dealer_name,
				'invoice_file'   => $invoice_file,
				'product_photo'  => '',
				'status'         => $status,
				'notes'          => $note,
			)
		);

		if ( false === $ok ) {
			error_log( 'AUN APP API: registration insert failed for ' . $serial . ' — ' . $wpdb->last_error );
			return array(
				'ok'      => false,
				'code'    => 'db_error',
				'message' => 'Could not save the registration. Please try again.',
			);
		}

		$reg_id = (int) $wpdb->insert_id;

		// A registration the app just filed for review is one more row in the
		// admin's queue; the badge caches its count for a minute.
		if ( in_array( $status, array( 'pending', 'not_found', 'mismatch' ), true ) ) {
			self::flush_admin_badge();
		}

		if ( 'approved' === $status && $serial_row ) {
			$wpdb->update(
				$t_serials,
				array(
					'registered'      => 1,
					'registration_id' => $reg_id,
				),
				array( 'id' => $serial_row->id )
			);
		}

		// Reuse the SLB plugin's image-compression queue when it is active.
		if ( $reg_id && '' !== $invoice_file && function_exists( 'slb_queue_compression' ) ) {
			slb_queue_compression( $reg_id );
		}

		self::notify( $status, array(
			'serial'  => $serial,
			'start'   => $pdate,
			'end'     => self::warranty_from( $pdate, ...self::erp_warranty_for_serial( $serial ) )['end'],
			'invoice' => $invoice_no,
			'name'    => $customer_name,
			'phone'   => (string) $args['phone'],
		), (string) $args['phone'], $email );

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT r.*, d.name AS distributor_name FROM ' . $t_regs . ' r
				 LEFT JOIN ' . $t_dist . ' d ON r.distributor_id = d.id WHERE r.id = %d',
				$reg_id
			)
		);

		return array(
			'ok'      => true,
			'code'    => $status,
			'message' => 'approved' === $status
				? 'Registration approved — your warranty is now active.'
				: 'Registration received — we will verify and confirm by SMS.',
			'device'  => $row ? self::device_payload( $row ) : null,
		);
	}

	/* --------------------------------------------------------------------- *
	 * Notifications — same templates & credentials as the SLB plugin settings
	 * --------------------------------------------------------------------- */

	/**
	 * Send the registration status SMS/email by delegating to the AUN Warranty
	 * plugin's OWN sender functions. Those set the correct HTML email header and
	 * use the store's configured credentials, so an app registration produces the
	 * exact same message the website sends — no separately-built (and previously
	 * broken) email. If the warranty plugin is inactive, nothing is sent rather
	 * than sending a malformed message.
	 *
	 * @param string $status Status key (approved/pending/not_found/mismatch/...).
	 * @param array  $vars   Template variables.
	 * @param string $phone  Canonical phone.
	 * @param string $email  Email (may be empty).
	 */
	/** Registration status SMS/email, for callers outside this class. */
	public static function notify_status( $status, $vars, $phone, $email = '' ) {
		self::notify( $status, $vars, $phone, $email );
	}

	private static function notify( $status, $vars, $phone, $email ) {
		$slb = self::slb_opts();

		$sms_templates = isset( $slb['sms_templates'] ) && is_array( $slb['sms_templates'] ) ? $slb['sms_templates'] : array();
		$tpl_sms       = $sms_templates[ $status ] ?? ( $sms_templates['received'] ?? '' );
		if ( function_exists( 'slb_send_templated_sms' ) && '' !== $tpl_sms && '' !== $phone ) {
			slb_send_templated_sms( $phone, $tpl_sms, $vars );
		}

		$email_templates = isset( $slb['email_templates'] ) && is_array( $slb['email_templates'] ) ? $slb['email_templates'] : array();
		$tpl_email       = $email_templates[ $status ] ?? '';
		if ( function_exists( 'slb_send_templated_email' ) && '' !== $tpl_email && '' !== $email && is_email( $email ) ) {
			slb_send_templated_email( $email, $tpl_email, $vars, $status );
		}
	}

	/* --------------------------------------------------------------------- *
	 * The "brain": resolve any box barcode / serial to the right outcome
	 * --------------------------------------------------------------------- */


	/**
	 * The caller's OWN device record for a serial, as the server knows it.
	 *
	 * 1.120.0. Spare-parts and repair requests used to check ownership here and
	 * then take the model and the purchase date from what the phone SENT. The
	 * "free under warranty" flag was worked out from that date, so anyone with
	 * a login and an out-of-warranty projector could send today's date and
	 * have the request filed as in warranty. Everything a request needs to
	 * know about the projector now comes from this record instead.
	 *
	 * Same ownership rule as owns_serial() (a direct purchase on this account,
	 * or an APPROVED registration on this number), so nothing that passed
	 * before is refused now.
	 *
	 * @param int    $user_id   Caller.
	 * @param string $canonical Caller's phone.
	 * @param string $serial    Serial as sent.
	 * @return array|null get_devices() entry, or null when not theirs.
	 */
	public static function owned_device( $user_id, $canonical, $serial ) {
		$clean = self::sanitize_serial( $serial );
		if ( '' === $clean || ! self::owns_serial( $user_id, $canonical, $clean ) ) {
			return null;
		}
		foreach ( (array) self::get_devices( (string) $canonical, (int) $user_id ) as $d ) {
			if ( ! is_array( $d ) || self::sanitize_serial( (string) ( $d['serial'] ?? '' ) ) !== $clean ) {
				continue;
			}
			if ( 'direct' === (string) ( $d['source'] ?? '' ) || 'approved' === (string) ( $d['status'] ?? '' ) ) {
				return $d;
			}
		}
		return null;
	}

	/**
	 * Is this device still covered for FREE spare parts?
	 *
	 * The device's own warranty (the ERP's duration for that product, else 12
	 * months) plus the spare-parts grace days. The spare-parts setting used to
	 * be a second, separate rule ("12 months from the date the phone sent"), so
	 * a 2-year model was charged after year one and the app's warranty card and
	 * the parts order could disagree.
	 *
	 * @param array $device owned_device() entry.
	 * @return int|null 1 / 0, or null when the record carries no warranty.
	 */
	public static function parts_warranty_in( $device ) {
		$w = is_array( $device ) ? ( $device['warranty'] ?? null ) : null;
		if ( ! is_array( $w ) || empty( $w['end'] ) ) {
			return null;
		}
		if ( ! empty( $w['active'] ) ) {
			return 1;
		}
		$grace = max( 0, (int) get_option( 'aun_sp_warranty_grace_days', 4 ) );
		$until = date( 'Y-m-d', strtotime( (string) $w['end'] . ' +' . $grace . ' days' ) );
		return $until >= current_time( 'Y-m-d' ) ? 1 : 0;
	}

	/**
	 * Does this user own the given serial (direct link OR their registration)?
	 * Used to gate after-sales services to actual customers.
	 *
	 * ⚠️ Only a CONFIRMED device counts: a direct ERP link (always verified) or a
	 * registration whose status is 'approved'. A registration still pending
	 * review — or one that was rejected / didn't match — must NOT unlock spare
	 * parts or repair bookings, otherwise anyone could type a random serial and
	 * immediately use after-sales services. (Content — firmware, manuals, videos
	 * — stays open; it's public on the website anyway.)
	 *
	 * @param int    $user_id   User id.
	 * @param string $canonical Their canonical phone.
	 * @param string $serial    Serial.
	 * @return bool
	 */
	public static function owns_serial( $user_id, $canonical, $serial ) {
		global $wpdb;
		$serial = self::sanitize_serial( $serial );
		if ( '' === $serial ) {
			return false;
		}

		$t = aun_app_api_devices_table();
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE serial = %s AND user_id = %d", $serial, (int) $user_id ) ) ) {
			return true;
		}

		if ( '' !== (string) $canonical ) {
			$variants     = AUN_App_Phone::variants( $canonical );
			$placeholders = implode( ',', array_fill( 0, count( $variants ), '%s' ) );
			$t_regs       = self::t_regs();
			$params       = array_merge( array( $serial ), $variants );
			if ( (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM $t_regs WHERE serial = %s AND phone IN ($placeholders) AND status = 'approved'",
				$params
			) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a serial is already linked as someone's direct purchase.
	 *
	 * @param string $serial    Clean serial.
	 * @param string $canonical Requesting user's phone.
	 * @param int    $user_id   Requesting user id.
	 * @return array|null registered_own/registered_other payload, or null.
	 */
	private static function check_direct_link( $serial, $canonical, $user_id ) {
		global $wpdb;
		$table = aun_app_api_devices_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE serial = %s", $serial ) );
		if ( ! $row ) {
			return null;
		}
		if ( (int) $row->user_id === (int) $user_id ) {
			return array( 'state' => 'registered_own', 'device' => self::direct_payload( $row ) );
		}
		$other = AUN_App_Phone::normalize( $row->phone );
		return array(
			'state'        => 'registered_other',
			'masked_phone' => $other ? AUN_App_Phone::mask( $other ) : '',
		);
	}

	/**
	 * Decide what a scanned/typed serial means for THIS user, mirroring the
	 * website warranty logic exactly:
	 *
	 *  registered_own    → already on their account (device included)
	 *  registered_other  → claimed by another customer (masked phone) [security]
	 *  direct_sale       → bought directly from AUN → warranty from the ERP sale
	 *                      date, linked to the account. NO registration, NO
	 *                      SMS/email (the ERP sale is the proof).
	 *  dealer_stock      → belongs to the "Dealers" customer group → the
	 *                      customer must register (warranty starts at THEIR
	 *                      purchase date, which the ERP does not know). The
	 *                      website warranty plugin then sends the SMS/email.
	 *  unknown           → nowhere on record → manual-review registration
	 *
	 * @param string $serial    Raw serial/barcode.
	 * @param array  $user_args {user_id, customer_name, phone, email}
	 * @return array
	 */
	public static function resolve_serial( $serial, $user_args ) {
		$clean = self::sanitize_serial( $serial );
		if ( '' === $clean ) {
			return array( 'state' => 'invalid' );
		}

		// 1. Already linked as a direct purchase?
		$direct = self::check_direct_link( $clean, $user_args['phone'], (int) $user_args['user_id'] );
		if ( $direct ) {
			return $direct;
		}

		// 2. Already registered on the website/app (dealer registration)?
		$existing = self::check_serial( $clean, $user_args['phone'] );
		// 1.126.2: someone else's UNDECIDED website claim, saved while the ERP was down,
		// on what the ERP shows is a direct sale: settled now (warranty 3.2.2), so the
		// buyer is not told "registered to someone else" until the next night.
		if ( 'registered_other' === $existing['state'] && function_exists( 'slb_settle_direct_sales' ) && slb_settle_direct_sales( $clean ) ) {
			$existing = self::check_serial( $clean, $user_args['phone'] );
		}
		if ( in_array( $existing['state'], array( 'registered_own', 'registered_other', 'released' ), true ) ) {
			return $existing;
		}

		// 2b. A direct purchase its owner removed from the app: released, so
		// it is theirs to take over, warranty continuing from the original date.
		if ( class_exists( 'AUN_App_Transfers' ) ) {
			$owner = AUN_App_Transfers::owner_of( $clean );
			if ( 'released_direct' === $owner['kind'] ) {
				$rel = $owner['row'];
				list( $wd, $wu ) = null !== $rel->warranty_duration && '' !== (string) $rel->warranty_unit
					? array( (int) $rel->warranty_duration, (string) $rel->warranty_unit )
					: self::erp_warranty_for_serial( $clean );
				return array(
					'state'  => 'released',
					'device' => array(
						'serial'        => $clean,
						'model'         => (string) $rel->model,
						'purchase_date' => (string) $rel->purchase_date,
						'warranty'      => self::warranty_from( (string) $rel->purchase_date, $wd, $wu ),
					),
				);
			}
		}

		// 3. Ask the ERP (authoritative for the dealer-vs-direct distinction).
		$sale = AUN_App_ERP::configured() ? AUN_App_ERP::lookup_serial( $clean ) : false;

		// A returned unit is not a purchase: never link it, never grant its
		// warranty. Falls through to the local records / manual registration,
		// so a resold unit reaches its new owner through the normal review.
		if ( is_array( $sale ) && ! empty( $sale['returned'] ) ) {
			$sale = false;
		}

		if ( is_array( $sale ) ) {
			if ( AUN_App_ERP::is_dealer_sale( $sale ) ) {
				// Dealer stock → the customer registers (they set the real
				// purchase date). Notifications are the warranty plugin's job.
				$product   = self::product_from_erp( $sale['product_id'], $sale['product_name'] );
				$dealer_id = self::distributor_for( $clean, (int) ( $sale['contact_id'] ?? 0 ) );
				$shop      = self::distributor_name( $dealer_id );
				return array(
					'state'           => 'dealer_stock',
					// The shop as the registration form lists it, so the card
					// and the form never name it differently; the ERP's own
					// name only when the shop is not in the list.
					'dealer'          => '' !== $shop ? $shop : $sale['contact_name'],
					'dealer_id'       => $dealer_id,
					// The picker's first day, in the order register_device() and
					// the website check it: our own record's supply date, else the
					// ERP's. (An old CSV import can say a later day than the ERP;
					// sending the ERP's let the app offer days the server refused.)
					'shipped_date'    => ( 'in_dealer_records' === ( $existing['state'] ?? '' ) && '' !== (string) ( $existing['shipped_date'] ?? '' ) )
						? (string) $existing['shipped_date']
						: $sale['sale_date'],
					'suggested_model' => $product['matched'] ? $product['name'] : '',
					'warranty'        => self::warranty_from(
						$sale['sale_date'],
						(int) ( $sale['warranty_duration'] ?? 0 ),
						(string) ( $sale['warranty_unit'] ?? '' )
					),
					'prompt_register' => true,
				);
			}

			// ⚠️ A direct purchase links ONLY to the person who bought it.
			//
			// This used to link to whoever typed the serial first — and the
			// serial is printed on the box, so a shop hand, a repairer or a
			// visitor could take a projector before its buyer ever opened the
			// app. Now the ERP buyer's mobile must match the signed-in number;
			// anyone else can ask the buyer to transfer it to them.
			$buyer = AUN_App_Phone::normalize( (string) ( $sale['contact_mobile'] ?? '' ) );
			if ( ! $buyer || ! in_array( $buyer, AUN_App_Phone::variants( $user_args['phone'] ), true ) ) {
				return array(
					'state'        => 'registered_other',
					'masked_phone' => $buyer ? AUN_App_Phone::mask( $buyer ) : '',
				);
			}

			// Direct sale → link it, warranty from the ERP sale date. No form,
			// no notification. The customer "doesn't need to do anything".
			$product = self::product_from_erp( $sale['product_id'], $sale['product_name'] );
			$link    = self::link_direct( array(
				'user_id'           => $user_args['user_id'],
				'phone'             => $user_args['phone'],
				'serial'            => $clean,
				'model'             => $product['name'],
				'purchase_date'     => $sale['sale_date'],
				'invoice_no'        => $sale['invoice_no'],
				'erp_contact_id'    => $sale['contact_id'],
				'erp_product_id'    => $sale['product_id'],
				'product_sku'       => $sale['product_sku'] ?? '',
				'warranty_duration' => $sale['warranty_duration'] ?? null,
				'warranty_unit'     => $sale['warranty_unit'] ?? '',
			) );

			if ( $link['ok'] ) {
				return array(
					'state'  => 'direct_sale',
					'device' => $link['device'],
				);
			}
			if ( 'owned_by_other' === $link['code'] ) {
				return array( 'state' => 'registered_other', 'masked_phone' => '' );
			}
			// Fall through on db error.
		}

		// 4. ERP unreachable or no hit → local synced dealer stock, else unknown.
		//
		// ⚠️ "Not found" and "could not ask" are different answers. When the ERP
		// did not respond, the serial was never checked: say so, and the app
		// offers "try again" instead of telling a real customer their projector
		// is not in our records.
		if ( is_wp_error( $sale ) && 'unknown' === ( $existing['state'] ?? '' ) ) {
			$existing['lookup_failed'] = true;
		}
		return $existing; // in_dealer_records (dealer form) or unknown.
	}

	/**
	 * ERP purchases on a phone number. Direct purchases are LINKED to the
	 * account automatically (they need no registration); dealer purchases —
	 * which normally do not appear under a customer's own phone — are flagged
	 * for registration if they somehow do.
	 *
	 * @param string $purchase_phone Raw phone the customer used when buying.
	 * @param array  $user_args      {user_id, phone}
	 * @return array|WP_Error
	 */
	public static function purchases_by_phone( $purchase_phone, $user_args ) {
		$canonical = AUN_App_Phone::normalize( $purchase_phone );
		if ( ! $canonical ) {
			return new WP_Error( 'invalid_phone', 'Invalid phone number.' );
		}
		if ( ! AUN_App_ERP::configured() ) {
			return new WP_Error( 'erp_not_configured', 'Purchase lookup is not available right now.' );
		}

		$sales = AUN_App_ERP::lookup_phone( $canonical );
		if ( is_wp_error( $sales ) ) {
			return $sales;
		}
		// AUN Rewards: a showroom projector sale earns an Owner Reward exactly
		// as a delivered website order does. Only for the customer's OWN number
		// — a reward is locked to the phone that bought — and idempotent, so
		// doing this on every sign-in is harmless. Returns flagged by the ERP
		// take a reward back the same way.
		if ( class_exists( 'AUN_App_Owner_Rewards' ) && AUN_App_Owner_Rewards::enabled()
			&& $canonical === AUN_App_Phone::normalize( (string) ( $user_args['phone'] ?? '' ) ) ) {
			AUN_App_Owner_Rewards::sync_erp_sales( $canonical, $sales );
		}

		$out = array();
		foreach ( $sales as $sale ) {
			$serial = self::sanitize_serial( $sale['serial'] );
			if ( '' === $serial ) {
				continue;
			}
			// Returned units are not purchases (the ERP already omits them from
			// this list; this is belt and braces for older controllers).
			if ( ! empty( $sale['returned'] ) ) {
				continue;
			}
			$product = self::product_from_erp( $sale['product_id'], $sale['product_name'] );

			if ( AUN_App_ERP::is_dealer_sale( $sale ) ) {
				$out[] = array(
					'serial'     => $serial,
					'product'    => $product['name'],
					'sale_date'  => $sale['sale_date'],
					'invoice_no' => $sale['invoice_no'],
					'is_dealer'  => true,
					'linked'     => false,
					'needs_registration' => true,
				);
				continue;
			}

			// Direct purchase → link to this account. On the auto path (login/
			// refresh sync) honour the customer's earlier removal; a manual
			// find-by-phone clears any dismissal and re-links.
			$link = self::link_direct( array(
				'user_id'           => $user_args['user_id'],
				'phone'             => $user_args['phone'],
				'serial'            => $serial,
				'model'             => $product['name'],
				'purchase_date'     => $sale['sale_date'],
				'invoice_no'        => $sale['invoice_no'],
				'erp_contact_id'    => $sale['contact_id'],
				'erp_product_id'    => $sale['product_id'],
				'product_sku'       => $sale['product_sku'] ?? '',
				'warranty_duration' => $sale['warranty_duration'] ?? null,
				'warranty_unit'     => $sale['warranty_unit'] ?? '',
				'auto'              => ! empty( $user_args['auto'] ),
			) );

			$out[] = array(
				'serial'     => $serial,
				'product'    => $product['name'],
				'sale_date'  => $sale['sale_date'],
				'invoice_no' => $sale['invoice_no'],
				'is_dealer'  => false,
				'linked'     => in_array( $link['code'], array( 'linked', 'exists' ), true ),
				'taken'      => 'owned_by_other' === $link['code'],
				// Was on this account BEFORE this search (e.g. the login
				// number, whose purchases are added at sign-in) — so the app
				// says "already on your account", not "added".
				'already'    => 'exists' === $link['code'],
				'dismissed'  => 'dismissed' === $link['code'],
			);
		}

		return $out;
	}
}

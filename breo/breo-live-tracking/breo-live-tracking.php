<?php
/**
 * Plugin Name: Breo Live Tracking (Pathao)
 * Description: Order tracking for Breo Bangladesh at /track-order/. Every step Pathao reports (by webhook) is saved with its time, so the page shows a dated timeline, failed attempts with Pathao's reason and the full history, instantly. Pathao's API is the fallback for parcels booked before the webhook. Shortcode [breo_live_tracking]; the page is created on activation.
 * Version: 2.0.2
 * Author: Breo Bangladesh
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 *
 * 2.0.2 (Dec 2026): from AUN 3.0.2 -- webhook debug log (WooCommerce > Status > Logs, "breo-pathao-webhook");
 *   "Received at pickup hub" is the pick-up, not the customer's local hub.
 * 2.0.1 (Dec 2026): from AUN 3.0.1 -- a delivered parcel known only from Pathao's API showed its 4th step as
 *   "At local hub"; now only while it is at the hub.
 * 2.0.0 (Dec 2026): the AUN Live Tracking 3.0.0 engine, in Breo's design.
 *  - Pathao's webhook messages are saved (table {prefix}breo_trk_events) by listening BESIDE the official
 *    Pathao plugin's /ptc/v1/webhook (and slb-send-to-erp's /slb-ste/v1/pathao): same signature check,
 *    never changes what they answer. The page reads its own saved steps first (instant, every step dated,
 *    never archived) and asks Pathao's API only for parcels it has no fresh message for.
 *  - New result design: a dark status band (Breo's dark sections, warm glow) with five icon steps, then
 *    failed attempts / holds / returns with Pathao's reason, every update, and the order in cream cards.
 *  - Fixes carried over from AUN 3.0.0: a phone search showed an OLD order instead of the customer's new
 *    one; "Delivery failed" / "Pickup failed" could read as "Cancelled"; the official plugin's booked number
 *    (ptc_consignment_id) was never read; another courier's number was sent to Pathao; only the first of
 *    several parcels was shown; behind Cloudflare every customer shared one rate limit; Bangla digits typed
 *    in the box were not understood; draft orders and refunds could be shown; a number that merely
 *    CONTAINED the phone digits matched; every search made the official plugin log in to Pathao again.
 *  - Kept from 1.0: vanilla JS (no jQuery), inline SVG icons, /track-order/?order=1024 deep link, the page
 *    created on activation, and a friendly fallback when Pathao is unreachable.
 *  - No settings: the Pathao login and webhook secret come from the official Pathao plugin.
 */

defined( 'ABSPATH' ) || exit;

define( 'BREO_TRK_VERSION', '2.0.2' );
define( 'BREO_TRK_URL', plugin_dir_url( __FILE__ ) );

class Breo_Live_Tracking {

	const NONCE   = 'breo_tracking_nonce';
	const DB_VER  = '1';
	const ID_RE   = '/^[A-Z0-9]{8,30}$/';
	const HIDDEN  = array( 'checkout-draft', 'trash', 'auto-draft', 'draft' );
	const API_TTL = 600;   // seconds an API answer is reused
	const STALE   = 10800; // a parcel's last webhook step older than this (and not final): also ask the API

	/** Pathao's events: step level (1-5, 0 = not a step), kind, and the words. */
	private static function catalog() {
		return array(
			'order.created'                   => array( 1, 'step', 'Booked with Pathao', 'পাঠাওতে বুক হয়েছে' ),
			'order.pickup-requested'          => array( 1, 'step', 'Pickup requested', 'পিকআপের অনুরোধ করা হয়েছে' ),
			'order.assigned-for-pickup'       => array( 1, 'step', 'Rider assigned for pickup', 'পিকআপের জন্য রাইডার ঠিক হয়েছে' ),
			'order.picked'                    => array( 2, 'step', 'Picked up by Pathao', 'পাঠাও পিকআপ করেছে' ),
			'order.pickup-failed'             => array( 0, 'pickup_problem', 'Pickup attempt missed', 'পিকআপ হয়নি' ),
			'order.pickup-cancelled'          => array( 0, 'cancelled', 'Pickup cancelled', 'পিকআপ বাতিল হয়েছে' ),
			'order.at-the-sorting-hub'        => array( 3, 'step', 'At the sorting hub', 'সর্টিং হাবে' ),
			'order.in-transit'                => array( 3, 'step', 'In transit', 'পথে আছে' ),
			'order.received-at-last-mile-hub' => array( 4, 'step', 'Reached your local hub', 'আপনার এলাকার হাবে পৌঁছেছে' ),
			'order.assigned-for-delivery'     => array( 4, 'step', 'Out for delivery', 'ডেলিভারির পথে' ),
			'order.delivered'                 => array( 5, 'step', 'Delivered', 'ডেলিভারি হয়েছে' ),
			'order.partial-delivery'          => array( 5, 'step', 'Partly delivered', 'আংশিক ডেলিভারি হয়েছে' ),
			'order.exchanged'                 => array( 5, 'step', 'Exchange completed', 'এক্সচেঞ্জ সম্পন্ন' ),
			'order.delivery-failed'           => array( 0, 'problem', 'Delivery attempt missed', 'ডেলিভারি করা যায়নি' ),
			'order.on-hold'                   => array( 0, 'problem', 'On hold at Pathao', 'পাঠাওতে হোল্ডে আছে' ),
			'order.returned'                  => array( 0, 'returned', 'Returned to us', 'আমাদের কাছে ফেরত এসেছে' ),
			'order.paid-return'               => array( 0, 'returned', 'Returned to us', 'আমাদের কাছে ফেরত এসেছে' ),
			'order.paid'                      => array( 5, 'hidden', 'Delivered', 'ডেলিভারি হয়েছে' ), // Pathao paid us: implies delivered
			'order.updated'                   => array( 0, 'hidden', 'Updated', 'আপডেট হয়েছে' ),
		);
	}

	/** The five steps on the band. */
	private static function steps() {
		return array(
			1 => array( 'booked', 'Booked', 'বুক হয়েছে' ),
			2 => array( 'picked', 'Picked up', 'পিকআপ' ),
			3 => array( 'transit', 'In transit', 'পথে' ),
			4 => array( 'out', 'Out for delivery', 'রাইডারের কাছে' ),
			5 => array( 'delivered', 'Delivered', 'পৌঁছেছে' ),
		);
	}

	public static function init() {
		add_shortcode( 'breo_live_tracking', array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );

		add_action( 'wp_ajax_breo_track_order', array( __CLASS__, 'ajax_track' ) );
		add_action( 'wp_ajax_nopriv_breo_track_order', array( __CLASS__, 'ajax_track' ) );
		// Fresh-nonce endpoint: see mint_nonce() for why this has to exist.
		add_action( 'wp_ajax_breo_track_nonce', array( __CLASS__, 'mint_nonce' ) );
		add_action( 'wp_ajax_nopriv_breo_track_nonce', array( __CLASS__, 'mint_nonce' ) );

		add_action( 'admin_notices', array( __CLASS__, 'dependency_notice' ) );
		add_action( 'init', array( __CLASS__, 'maybe_install' ) );
		// Read Pathao's messages on their way to the official plugin (or slb-send-to-erp). Priority 9:
		// before slb-send-to-erp's own reader; the result is never changed.
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'listen' ), 9, 3 );
	}

	/* ================================================================== setup */

	/** Create the "Track Your Order" page once (never overwrites an existing one). */
	public static function activate() {
		self::maybe_install();
		if ( get_page_by_path( 'track-order' ) ) {
			return;
		}
		$id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Track Your Order',
			'post_name'    => 'track-order',
			'post_excerpt' => 'Enter your order number or the phone number you ordered with to see where your parcel is.',
			'post_content' => "<!-- wp:shortcode -->\n[breo_live_tracking]\n<!-- /wp:shortcode -->",
		) );
		if ( $id && ! is_wp_error( $id ) ) {
			update_option( 'breo_trk_page_id', (int) $id );
		}
	}

	public static function dependency_notice() {
		if ( function_exists( 'pt_hms_get_token' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		echo '<div class="notice notice-info"><p><strong>Breo Live Tracking:</strong> install and connect the official <em>Pathao Courier</em> plugin to show live courier updates. Until then, customers still see their order status.</p></div>';
	}

	/* ================================================================== storage */

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'breo_trk_events';
	}

	/** Checked on every load, not only on activation: an upload over the old version is not an activation. */
	public static function maybe_install() {
		if ( self::DB_VER === get_option( 'breo_trk_db' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		dbDelta( "CREATE TABLE $t (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			consignment varchar(32) NOT NULL,
			event varchar(40) NOT NULL,
			happened_at datetime NOT NULL,
			received_at datetime NOT NULL,
			reason varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY ev (consignment,event,happened_at),
			KEY consignment (consignment)
		) " . $wpdb->get_charset_collate() . ';' );
		update_option( 'breo_trk_db', self::DB_VER, true );
	}

	/* ================================================================== webhook */

	/** Every secret Pathao may sign with on this site (the official plugin's, and slb-send-to-erp's own). */
	private static function secrets() {
		$out = array();
		$o   = get_option( 'pt_hms_settings', array() );
		if ( is_array( $o ) && ! empty( $o['webhook_secret'] ) ) {
			$out[] = (string) $o['webhook_secret'];
		}
		$s = get_option( 'slb_ste_settings', array() );
		if ( is_array( $s ) && ! empty( $s['pathao_secret'] ) ) {
			$out[] = (string) $s['pathao_secret'];
		}
		return $out;
	}

	public static function listen( $result, $server, $request ) {
		try {
			if ( ! ( $request instanceof WP_REST_Request ) || 'POST' !== $request->get_method() ) {
				return $result;
			}
			$route = untrailingslashit( (string) $request->get_route() );
			if ( '/ptc/v1/webhook' !== $route && '/slb-ste/v1/pathao' !== $route ) {
				return $result;
			}
			$sig = (string) $request->get_header( 'X-Pathao-Signature' );
			if ( '' === $sig && isset( $_SERVER['HTTP_X_PATHAO_SIGNATURE'] ) ) {
				$sig = (string) $_SERVER['HTTP_X_PATHAO_SIGNATURE']; // phpcs:ignore
			}
			$ok = false;
			foreach ( self::secrets() as $secret ) {
				if ( '' !== $sig && hash_equals( $secret, $sig ) ) {
					$ok = true;
				}
			}
			$data = $request->get_json_params();
			$data = is_array( $data ) ? $data : array();
			if ( $ok ) {
				$event = strtolower( trim( (string) ( $data['event'] ?? '' ) ) );
				$cid   = strtoupper( trim( (string) ( $data['consignment_id'] ?? '' ) ) );
				$step  = isset( self::catalog()[ $event ] ) && preg_match( self::ID_RE, $cid );
				$saved = self::record( $data );
				self::log_hook( $route, $data, $saved ? 'saved' : ( $step ? 'already had this step' : ( 'webhook_integration' === $event ? 'Pathao connection test: OK' : 'signed, but not a parcel step (nothing to save)' ) ) );
			} else {
				self::log_hook( $route, $data, '' === $sig ? 'REJECTED: no signature sent' : 'REJECTED: the signature does not match the webhook secret saved on this site' );
			}
		} catch ( \Throwable $e ) {
			error_log( 'breo-live-tracking: webhook: ' . $e->getMessage() ); // phpcs:ignore
		}
		return $result; // never changes what the official plugin / slb-send-to-erp answer
	}

	/**
	 * Debug log of EVERY message that reaches Pathao's webhook addresses, signed or not:
	 * WooCommerce > Status > Logs, source "breo-pathao-webhook" (WooCommerce keeps 30 days).
	 * Answers "is Pathao reaching us, and is the secret right?" without a settings page.
	 * The signature itself is never written down.
	 */
	private static function log_hook( $route, array $data, $outcome ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		$secrets = self::secrets();
		$line    = sprintf(
			'%s | event=%s | consignment=%s | order=%s | from %s | %s',
			$route,
			substr( sanitize_text_field( (string) ( $data['event'] ?? '-' ) ), 0, 60 ),
			substr( sanitize_text_field( (string) ( $data['consignment_id'] ?? '-' ) ), 0, 40 ),
			substr( sanitize_text_field( (string) ( $data['merchant_order_id'] ?? '-' ) ), 0, 20 ),
			self::client_ip(),
			$outcome
		);
		if ( 0 === strpos( $outcome, 'REJECTED' ) ) {
			$line .= ' (webhook secrets saved here: ' . count( $secrets ) . ')';
		}
		wc_get_logger()->log( 0 === strpos( $outcome, 'REJECTED' ) ? 'warning' : 'info', $line, array( 'source' => 'breo-pathao-webhook' ) );
	}

	/**
	 * Save one Pathao message. Returns true when a new step was saved.
	 * Public for tests; only ever called with a SIGNED message.
	 */
	public static function record( array $data, $now = null ) {
		global $wpdb;
		$now   = $now ?: time();
		$event = strtolower( trim( (string) ( $data['event'] ?? '' ) ) );
		$cid   = strtoupper( trim( (string) ( $data['consignment_id'] ?? '' ) ) );
		$cat   = self::catalog();
		if ( ! isset( $cat[ $event ] ) || ! preg_match( self::ID_RE, $cid ) ) {
			return false;
		}
		self::maybe_install();

		$given = '';
		foreach ( array( 'updated_at', 'timestamp', 'created_at' ) as $k ) {
			if ( ! empty( $data[ $k ] ) && is_scalar( $data[ $k ] ) ) {
				$given = (string) $data[ $k ];
				break;
			}
		}
		$ts = '' !== $given ? self::parse_time( $given, $now ) : null;
		if ( ! $ts || $ts > $now + 900 || $ts < $now - 400 * DAY_IN_SECONDS ) {
			$ts = $now;
		}
		$reason = '';
		foreach ( array( 'reason', 'failed_reason', 'failure_reason', 'delivery_failed_reason', 'hold_reason', 'return_reason', 'comment', 'note' ) as $k ) {
			if ( ! empty( $data[ $k ] ) && is_scalar( $data[ $k ] ) ) {
				$reason = self::clip( sanitize_text_field( (string) $data[ $k ] ), 200 );
				break;
			}
		}

		$t = self::table();
		// A parcel has a dozen steps; more is a fault or abuse of a leaked secret.
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE consignment = %s", $cid ) ) >= 80 ) { // phpcs:ignore
			return false;
		}
		$at = gmdate( 'Y-m-d H:i:s', $ts );
		// Pathao repeats messages. With no time of its own, a repeat within 10 minutes is the same step.
		if ( '' === $given && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE consignment = %s AND event = %s AND happened_at >= %s", $cid, $event, gmdate( 'Y-m-d H:i:s', $ts - 600 ) ) ) ) { // phpcs:ignore
			return false;
		}
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE consignment = %s AND event = %s AND happened_at = %s", $cid, $event, $at ) ) ) { // phpcs:ignore
			return false;
		}
		$ok = $wpdb->insert( $t, array(
			'consignment' => $cid,
			'event'       => $event,
			'happened_at' => $at,
			'received_at' => gmdate( 'Y-m-d H:i:s', $now ),
			'reason'      => $reason,
		) );
		delete_transient( 'breo_pathao_' . md5( $cid ) );
		update_option( 'breo_trk_last_message', gmdate( 'Y-m-d H:i:s', $now ) . ' ' . $event . ' ' . $cid, false );
		if ( 1 === wp_rand( 1, 200 ) ) { // now and then: forget parcels older than two years
			$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE received_at < %s", gmdate( 'Y-m-d H:i:s', $now - 730 * DAY_IN_SECONDS ) ) ); // phpcs:ignore
		}
		return (bool) $ok;
	}

	/**
	 * Pathao's times. Its API gives UTC without a zone (checked against Pathao's own tracking page),
	 * so a bare time is read as UTC, unless that would put it in the future, which can only mean it
	 * was Bangladesh time.
	 */
	public static function parse_time( $s, $now = null ) {
		$now = $now ?: time();
		$s   = trim( (string) $s );
		if ( '' === $s ) {
			return null;
		}
		if ( ctype_digit( $s ) ) {
			$n = (int) $s;
			return $n > 100000000000 ? (int) floor( $n / 1000 ) : $n;
		}
		if ( preg_match( '/(Z|[+-]\d{2}:?\d{2})$/i', $s ) ) {
			$ts = strtotime( $s );
			return false === $ts ? null : $ts;
		}
		$utc = strtotime( $s . ' UTC' );
		if ( false === $utc ) {
			return null;
		}
		if ( $utc > $now + 900 ) {
			try {
				return ( new DateTimeImmutable( $s, wp_timezone() ) )->getTimestamp();
			} catch ( \Exception $e ) {
				return $utc;
			}
		}
		return $utc;
	}

	/* ================================================================== front end */

	/** Is this page shown in Bangla (TranslatePress /bn/, or a Bangla site)? breo.bd is English today. */
	public static function page_is_bn() {
		global $TRP_LANGUAGE;
		if ( ! empty( $TRP_LANGUAGE ) ) {
			return 0 === stripos( (string) $TRP_LANGUAGE, 'bn' );
		}
		$loc = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		if ( 0 === stripos( (string) $loc, 'bn' ) ) {
			return true;
		}
		return (bool) preg_match( '#^/bn(/|$)#', (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ) ); // phpcs:ignore
	}

	private static function register() {
		if ( wp_script_is( 'breo-tracking', 'registered' ) ) {
			return;
		}
		wp_register_style( 'breo-tracking', BREO_TRK_URL . 'assets/breo-tracking.css', array(), BREO_TRK_VERSION );
		wp_register_script( 'breo-tracking', BREO_TRK_URL . 'assets/breo-tracking.js', array(), BREO_TRK_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}

	public static function assets() {
		self::register();
		// Load early (in <head>) on pages that carry the shortcode, to avoid a flash of unstyled form.
		$post = get_post();
		if ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'breo_live_tracking' ) ) {
			self::enqueue();
		}
	}

	private static function enqueue() {
		if ( wp_script_is( 'breo-tracking', 'enqueued' ) ) {
			return;
		}
		self::register();
		$bn = self::page_is_bn();
		wp_enqueue_style( 'breo-tracking' );
		wp_enqueue_script( 'breo-tracking' );
		wp_localize_script( 'breo-tracking', 'breoTracking', array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( self::NONCE ),
			'lang'  => $bn ? 'bn' : 'en',
			'i18n'  => $bn ? array(
				'empty'    => 'অর্ডার নম্বর বা ফোন নম্বর লিখুন।',
				'track'    => 'ট্র্যাক করুন',
				'tracking' => 'খোঁজা হচ্ছে…',
				'fetching' => 'আপনার ডেলিভারির খবর আনা হচ্ছে…',
				'conn'     => 'সংযোগে সমস্যা হয়েছে। আবার চেষ্টা করুন।',
				'generic'  => 'কিছু একটা ভুল হয়েছে। আবার চেষ্টা করুন।',
				'reload'   => 'পেজটি রিলোড করে আবার চেষ্টা করুন।',
			) : array(
				'empty'    => 'Please enter your order number or phone number.',
				'track'    => 'Track order',
				'tracking' => 'Tracking…',
				'fetching' => 'Fetching your delivery updates…',
				'conn'     => 'Connection error. Please try again.',
				'generic'  => 'Something went wrong. Please try again.',
				'reload'   => 'Security check failed. Please reload the page.',
			),
		) );
	}

	public static function render() {
		self::enqueue();
		$bn = self::page_is_bn();
		$t  = function ( $en, $b ) use ( $bn ) { return $bn ? $b : $en; };
		$q  = isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		ob_start();
		?>
		<div class="breo-trk" data-breo-trk data-lang="<?php echo $bn ? 'bn' : 'en'; ?>">
			<form class="breo-trk__form" novalidate>
				<label class="breo-trk__label" for="breo-trk-q"><?php echo esc_html( $t( 'Order number or phone number', 'অর্ডার নম্বর বা ফোন নম্বর' ) ); ?></label>
				<div class="breo-trk__row">
					<span class="breo-trk__field">
						<?php echo self::icon( 'search' ); // phpcs:ignore ?>
						<input id="breo-trk-q" type="text" autocomplete="off" spellcheck="false" placeholder="<?php echo esc_attr( $t( 'e.g. 1024 or 017XXXXXXXX', 'যেমন ১০২৪ বা ০১৭XXXXXXXX' ) ); ?>" value="<?php echo esc_attr( $q ); ?>" required>
					</span>
					<button type="submit" class="breo-trk__btn"><?php echo esc_html( $t( 'Track order', 'ট্র্যাক করুন' ) ); ?></button>
				</div>
				<p class="breo-trk__hint"><?php echo esc_html( $t( 'Use the phone number you placed the order with. Personal details are partly hidden for your privacy.', 'যে ফোন নম্বরে অর্ডার করেছেন সেটি দিন। আপনার গোপনীয়তার জন্য ব্যক্তিগত তথ্য আংশিক লুকানো থাকে।' ) ); ?></p>
			</form>
			<div class="breo-trk__result" aria-live="polite"></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/* ================================================================== the AJAX answer */

	/** Bangla mode for the current answer. */
	private static $bn = false;

	private static function t( $en, $bn ) {
		return self::$bn ? $bn : $en;
	}

	/** English digits to Bangla (only in Bangla mode). */
	public static function num( $s ) {
		return self::$bn ? strtr( (string) $s, array( '0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯' ) ) : (string) $s;
	}

	/** Bangla (and Arabic-Indic) digits typed by a customer, to English. */
	public static function ascii_digits( $s ) {
		$map = array();
		foreach ( array( '০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯' ) as $i => $d ) {
			$map[ $d ] = (string) $i;
		}
		foreach ( array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' ) as $i => $d ) {
			$map[ $d ] = (string) $i;
		}
		return strtr( (string) $s, $map );
	}

	/** "16 Dec, 9:02 am" / "১৬ ডিসে, সকাল ৯:০২" in the site's time zone. */
	public static function when( $ts, $with_year = false ) {
		if ( ! self::$bn ) {
			return wp_date( $with_year ? 'j M Y, g:i a' : 'j M, g:i a', $ts );
		}
		$m    = array( 1 => 'জানু', 'ফেব্রু', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টে', 'অক্টো', 'নভে', 'ডিসে' );
		$h    = (int) wp_date( 'G', $ts );
		$part = $h < 4 ? 'রাত' : ( $h < 12 ? 'সকাল' : ( $h < 15 ? 'দুপুর' : ( $h < 18 ? 'বিকাল' : ( $h < 20 ? 'সন্ধ্যা' : 'রাত' ) ) ) );
		$day  = wp_date( 'j', $ts ) . ' ' . $m[ (int) wp_date( 'n', $ts ) ] . ( $with_year ? ' ' . wp_date( 'Y', $ts ) : '' );
		return self::num( $day . ', ' . $part . ' ' . wp_date( 'g:i', $ts ) );
	}

	/** Short date, for under the step icons. */
	private static function day( $ts ) {
		if ( ! self::$bn ) {
			return wp_date( 'j M', $ts ) . '<br>' . wp_date( 'g:i a', $ts );
		}
		return str_replace( ', ', '<br>', esc_html( self::when( $ts ) ) );
	}

	private static function ago( $ts, $now ) {
		$d = max( 0, $now - $ts );
		if ( $d < 90 ) {
			return self::t( 'just now', 'এইমাত্র' );
		}
		if ( $d < 3600 ) {
			$n = (int) round( $d / 60 );
			return self::t( $n . ' min ago', self::num( $n ) . ' মিনিট আগে' );
		}
		if ( $d < 86400 ) {
			$n = (int) round( $d / 3600 );
			return self::t( $n . ( 1 === $n ? ' hour ago' : ' hours ago' ), self::num( $n ) . ' ঘণ্টা আগে' );
		}
		$n = (int) round( $d / 86400 );
		return self::t( $n . ( 1 === $n ? ' day ago' : ' days ago' ), self::num( $n ) . ' দিন আগে' );
	}

	private static function clip( $s, $n ) {
		return function_exists( 'mb_substr' ) ? mb_substr( (string) $s, 0, $n ) : substr( (string) $s, 0, $n );
	}

	/**
	 * Fresh nonce for the browser. The form's nonce is printed into HTML that WP Rocket caches; a nonce
	 * lives ~12-24 h but a cached page far longer, so the browser mints a fresh one at the moment of use
	 * and retries. Deliberately unguarded: it reveals nothing a page load does not, and the action it
	 * protects is rate-limited.
	 */
	public static function mint_nonce() {
		wp_send_json_success( array( 'nonce' => wp_create_nonce( self::NONCE ) ) );
	}

	/**
	 * The visitor's IP for the rate limit. breo.bd is behind Cloudflare: REMOTE_ADDR is then one of
	 * Cloudflare's own addresses, shared by many customers at once, so the real address is taken from
	 * CF-Connecting-IP, but ONLY when the request really came from Cloudflare (anyone can send the header).
	 */
	public static function client_ip() {
		$ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore
		$cf = (string) ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '' ); // phpcs:ignore
		if ( '' !== $cf && filter_var( $cf, FILTER_VALIDATE_IP ) && self::is_cloudflare( $ip ) ) {
			$ip = $cf;
		}
		$ip = (string) apply_filters( 'breo_trk_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	public static function is_cloudflare( $ip ) {
		$ranges = array(
			'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
			'190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
			'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
			'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
		);
		$bin = @inet_pton( (string) $ip ); // phpcs:ignore
		if ( false === $bin ) {
			return false;
		}
		foreach ( $ranges as $r ) {
			list( $net, $bits ) = explode( '/', $r );
			$nb = inet_pton( $net );
			if ( strlen( $nb ) !== strlen( $bin ) ) {
				continue;
			}
			$bits  = (int) $bits;
			$bytes = intdiv( $bits, 8 );
			if ( substr( $bin, 0, $bytes ) !== substr( $nb, 0, $bytes ) ) {
				continue;
			}
			$rem = $bits % 8;
			if ( 0 === $rem || ( ( ord( $bin[ $bytes ] ) ^ ord( $nb[ $bytes ] ) ) & ( 0xFF << ( 8 - $rem ) & 0xFF ) ) === 0 ) {
				return true;
			}
		}
		return false;
	}

	public static function ajax_track() {
		// Soft check: a hard check_ajax_referer() would wp_die('-1') with a bare 403, which the browser can
		// only report as "Connection error". A coded refusal lets the form mint a fresh nonce and retry.
		self::$bn = 'bn' === ( $_POST['lang'] ?? '' ); // phpcs:ignore
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'code' => 'bad_nonce', 'message' => self::t( 'Security check failed. Please reload the page.', 'নিরাপত্তা যাচাই ব্যর্থ হয়েছে। পেজটি রিলোড করুন।' ) ), 403 );
		}

		// Rate limit: 20 searches per visitor per 5 minutes.
		$bucket   = floor( time() / ( 5 * MINUTE_IN_SECONDS ) );
		$rate_key = 'breo_trk_rl_' . md5( self::client_ip() . '_' . $bucket );
		$attempts = (int) get_transient( $rate_key );
		if ( $attempts >= 20 ) {
			wp_send_json_error( self::t( 'Too many searches. Please wait a few minutes and try again.', 'অনেকবার খোঁজা হয়েছে। কয়েক মিনিট পরে আবার চেষ্টা করুন।' ), 429 );
		}
		set_transient( $rate_key, $attempts + 1, 6 * MINUTE_IN_SECONDS );

		$search = trim( self::ascii_digits( sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) ) ) ); // phpcs:ignore
		if ( '' === $search ) {
			wp_send_json_error( self::t( 'Please enter your order number or phone number.', 'অর্ডার নম্বর বা ফোন নম্বর লিখুন।' ), 400 );
		}

		list( $order, $others ) = self::find( $search );
		if ( ! $order ) {
			wp_send_json_error( self::t( 'We could not find an order with that number or phone. Please check and try again.', 'এই নম্বরে কোনো অর্ডার পাওয়া যায়নি। নম্বরটি আবার দেখে চেষ্টা করুন।' ), 404 );
		}
		wp_send_json_success( array( 'html' => self::render_order( $order, $others ) ) );
	}

	/**
	 * The order to show, and the customer's other recent orders (by phone only).
	 *
	 * @return array [ WC_Order|null, WC_Order[] ]
	 */
	public static function find( $search ) {
		$s = ltrim( preg_replace( '/\s+/', '', (string) $search ), '#' );

		$digits = preg_replace( '/\D/', '', $s );
		$phone  = strlen( $digits ) >= 10 && preg_match( '/^(?:\+?88)?0?1[3-9]\d{8}$/', preg_replace( '/[\s\-()]/', '', $s ) );

		if ( ! $phone && ctype_digit( $s ) && strlen( $s ) <= 9 ) {
			$o = wc_get_order( (int) $s );
			return array( self::showable( $o ) ? $o : null, array() );
		}
		if ( ! $phone ) {
			return array( null, array() );
		}

		$last10 = substr( $digits, -10 );
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $last10 );
		$hpos = class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' ) && Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		$norm = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(%s, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '')";
		if ( $hpos ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT order_id FROM {$wpdb->prefix}wc_order_addresses WHERE address_type = 'billing' AND " . sprintf( $norm, 'phone' ) . ' LIKE %s ORDER BY order_id DESC LIMIT 15', $like ) ); // phpcs:ignore
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_billing_phone' AND " . sprintf( $norm, 'meta_value' ) . ' LIKE %s ORDER BY post_id DESC LIMIT 15', $like ) ); // phpcs:ignore
		}
		$orders = array();
		foreach ( $ids as $id ) {
			$o = wc_get_order( (int) $id );
			if ( self::showable( $o ) ) {
				$orders[] = $o;
			}
		}
		if ( ! $orders ) {
			return array( null, array() );
		}
		// The NEWEST order the customer is still waiting for (1.0 showed the newest one that had a tracking
		// number, so a returning customer could see an old delivered order instead of today's).
		$pick = null;
		foreach ( $orders as $o ) {
			if ( ! in_array( $o->get_status(), array( 'cancelled', 'failed', 'refunded' ), true ) ) {
				$pick = $o;
				break;
			}
		}
		$pick   = $pick ?: $orders[0];
		$others = array();
		foreach ( $orders as $o ) {
			if ( $o->get_id() !== $pick->get_id() && count( $others ) < 3 ) {
				$others[] = $o;
			}
		}
		return array( $pick, $others );
	}

	private static function showable( $o ) {
		return $o instanceof WC_Order && 'shop_order' === $o->get_type() && ! in_array( $o->get_status(), self::HIDDEN, true );
	}

	/**
	 * Every parcel number on the order: [ ['id'=>, 'pathao'=>bool, 'provider'=>] ].
	 * The official plugin's own number first (written when the parcel is BOOKED; bulk booking writes '-'
	 * until Pathao's message brings the real one), then Shipment Tracking (AST) entries.
	 */
	public static function parcels( WC_Order $order ) {
		$out = array();
		$add = function ( $num, $pathao, $provider = '' ) use ( &$out ) {
			$num = strtoupper( trim( (string) strtok( trim( (string) $num ), '&? ' ) ) );
			if ( ! preg_match( self::ID_RE, $num ) ) {
				return;
			}
			foreach ( $out as $p ) {
				if ( $p['id'] === $num ) {
					return;
				}
			}
			$out[] = array( 'id' => $num, 'pathao' => $pathao, 'provider' => $provider );
		};
		$add( $order->get_meta( 'ptc_consignment_id' ), true );
		foreach ( array( 'pathao_consignment_id', '_pathao_consignment_id' ) as $k ) {
			$add( $order->get_meta( $k ), true );
		}
		$items = $order->get_meta( '_wc_shipment_tracking_items' );
		foreach ( is_array( $items ) ? $items : array() as $it ) {
			if ( ! is_array( $it ) ) {
				continue;
			}
			$prov = trim( (string) ( $it['custom_tracking_provider'] ?? '' ) . ' ' . (string) ( $it['tracking_provider'] ?? '' ) );
			$is   = '' === $prov || false !== stripos( $prov, 'pathao' );
			$add( $it['tracking_number'] ?? '', $is, $is ? '' : self::provider_name( $prov ) );
		}
		foreach ( array( '_tracking_number', 'tracking_number' ) as $k ) {
			$v = (string) $order->get_meta( $k );
			$add( $v, (bool) preg_match( '/^[A-Z]{2}\d{6}[A-Z0-9]{4,}$/i', trim( (string) strtok( $v, '&? ' ) ) ) );
		}
		return $out;
	}

	private static function provider_name( $prov ) {
		$p = trim( preg_replace( '/[-_]+/', ' ', preg_replace( '/^cp-/', '', (string) $prov ) ) );
		return '' === $p ? 'courier' : ucwords( $p );
	}

	/** Saved webhook steps of one parcel, oldest first: [ ['event','ts','reason','src'] ]. */
	public static function saved_events( $cid ) {
		global $wpdb;
		$t = self::table();
		if ( self::DB_VER !== get_option( 'breo_trk_db' ) ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT event, happened_at, reason FROM $t WHERE consignment = %s ORDER BY happened_at ASC, id ASC", $cid ) ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array( 'event' => (string) $r->event, 'ts' => strtotime( $r->happened_at . ' UTC' ), 'reason' => (string) $r->reason, 'src' => 'webhook' );
		}
		return $out;
	}

	/** Pathao's own status name (API) as one of the webhook events. */
	public static function event_from_status( $status ) {
		$s   = trim( preg_replace( '/[^a-z0-9]+/', '_', strtolower( (string) $status ) ), '_' );
		$map = array(
			'pending' => 'order.created', 'order_created' => 'order.created', 'created' => 'order.created', 'accepted' => 'order.created',
			'order_updated' => 'order.updated', 'pickup_requested' => 'order.pickup-requested', 'assigned_for_pickup' => 'order.assigned-for-pickup',
			'picked' => 'order.picked', 'pickup_failed' => 'order.pickup-failed', 'pickup_cancelled' => 'order.pickup-cancelled', 'pickup_cancel' => 'order.pickup-cancelled',
			'at_the_sorting_hub' => 'order.at-the-sorting-hub', 'in_transit' => 'order.in-transit', 'received_at_last_mile_hub' => 'order.received-at-last-mile-hub',
			'ready_for_delivery' => 'order.received-at-last-mile-hub', 'assigned_for_delivery' => 'order.assigned-for-delivery', 'delivered' => 'order.delivered',
			'partial_delivery' => 'order.partial-delivery', 'return' => 'order.returned', 'returned' => 'order.returned', 'delivery_failed' => 'order.delivery-failed',
			'on_hold' => 'order.on-hold', 'hold' => 'order.on-hold', 'paid_return' => 'order.paid-return', 'exchange' => 'order.exchanged', 'exchanged' => 'order.exchanged',
			'payment_invoice' => 'order.paid', 'paid' => 'order.paid',
		);
		if ( isset( $map[ $s ] ) ) {
			return $map[ $s ];
		}
		// Unknown wording. A failed attempt is NOT a cancellation.
		if ( false !== strpos( $s, 'fail' ) ) {
			return false !== strpos( $s, 'pick' ) ? 'order.pickup-failed' : 'order.delivery-failed';
		}
		if ( false !== strpos( $s, 'cancel' ) ) {
			return 'order.pickup-cancelled';
		}
		if ( false !== strpos( $s, 'return' ) ) {
			return 'order.returned';
		}
		if ( false !== strpos( $s, 'hold' ) ) {
			return 'order.on-hold';
		}
		if ( false !== strpos( $s, 'partial' ) ) {
			return 'order.partial-delivery';
		}
		if ( false !== strpos( $s, 'deliver' ) && false === strpos( $s, 'assign' ) && false === strpos( $s, 'ready' ) ) {
			return 'order.delivered';
		}
		if ( false !== strpos( $s, 'assigned' ) && false !== strpos( $s, 'deliver' ) ) {
			return 'order.assigned-for-delivery';
		}
		// "Received at pickup hub" is the PICK-UP (Pathao's own page files it under Picked), not the hub near
		// the customer: it used to read "At your local Pathao hub" while the parcel was still in Dhaka.
		if ( false !== strpos( $s, 'pick' ) && false !== strpos( $s, 'hub' ) ) {
			return 'order.picked';
		}
		if ( false !== strpos( $s, 'sort' ) ) {
			return 'order.at-the-sorting-hub';
		}
		if ( false !== strpos( $s, 'hub' ) || false !== strpos( $s, 'ready' ) ) {
			return 'order.received-at-last-mile-hub';
		}
		if ( false !== strpos( $s, 'transit' ) ) {
			return 'order.in-transit';
		}
		if ( false !== strpos( $s, 'pick' ) ) {
			return 'order.picked';
		}
		return 'order.created';
	}

	/** Pathao's API for one parcel: [events] or a WP_Error. Cached; a new webhook step clears the cache. */
	public static function api_events( $cid ) {
		$key  = 'breo_pathao_' . md5( $cid );
		$body = get_transient( $key );
		if ( false === $body ) {
			if ( ! function_exists( 'pt_hms_get_token' ) ) {
				return new WP_Error( 'no_plugin', 'Pathao plugin not active' );
			}
			// The official plugin's saved token (it renews it when it expires). 1.0 passed `true`, which
			// made the official plugin log in to Pathao AGAIN on every search. Now a fresh login only when
			// Pathao refuses the saved token.
			$opt  = get_option( 'pt_hms_settings' );
			$base = ( is_array( $opt ) && 'staging' === ( $opt['environment'] ?? '' ) ) ? 'https://api-hermes-staging.pathao.com' : 'https://api-hermes.pathao.com';
			$res  = null;
			foreach ( array( false, true ) as $fresh ) {
				$token = pt_hms_get_token( $fresh );
				if ( empty( $token ) ) {
					return new WP_Error( 'no_token', 'No Pathao token' );
				}
				add_action( 'http_api_curl', array( __CLASS__, 'force_ipv4' ) );
				$res = wp_remote_get( $base . '/aladdin/api/v1/orders/' . rawurlencode( $cid ), array(
					'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json' ),
					'timeout' => 20,
				) );
				remove_action( 'http_api_curl', array( __CLASS__, 'force_ipv4' ) );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				if ( 401 !== (int) wp_remote_retrieve_response_code( $res ) ) {
					break;
				}
			}
			if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				return new WP_Error( 'http', 'Pathao answered ' . (int) wp_remote_retrieve_response_code( $res ) );
			}
			$body = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( ! is_array( $body ) || ( isset( $body['type'] ) && 'error' === $body['type'] ) || empty( $body['data'] ) || ! is_array( $body['data'] ) ) {
				return new WP_Error( 'empty', 'No data (archived?)' );
			}
			set_transient( $key, $body, self::API_TTL );
		}
		$d   = $body['data'];
		$now = time();
		$out = array();
		if ( ! empty( $d['order_created_at'] ) && ( $ts = self::parse_time( $d['order_created_at'], $now ) ) ) { // phpcs:ignore
			$out[] = array( 'event' => 'order.created', 'ts' => $ts, 'reason' => '', 'src' => 'api' );
		}
		$status = (string) ( $d['order_status_slug'] ?? '' );
		$status = '' !== $status ? $status : (string) ( $d['order_status'] ?? '' );
		$ev     = '' !== $status ? self::event_from_status( $status ) : '';
		$when   = '';
		foreach ( array( 'order_status_updated_at', 'updated_at' ) as $k ) {
			if ( ! empty( $d[ $k ] ) ) {
				$when = (string) $d[ $k ];
				break;
			}
		}
		$ts = '' !== $when ? self::parse_time( $when, $now ) : null;
		if ( $ev && 'order.created' !== $ev ) {
			$out[] = array( 'event' => $ev, 'ts' => $ts ?: 0, 'reason' => '', 'src' => 'api' );
		}
		return $out;
	}

	public static function force_ipv4( $handle ) {
		curl_setopt( $handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4 ); // phpcs:ignore
	}

	/**
	 * Everything the page shows about one Pathao parcel.
	 *
	 * @return array { events, level, current, state: moving|problem|pickup_problem|delivered|returned|cancelled|waiting|unavailable,
	 *                 step_ts[1..5], live:bool, updated, reason, missed, out_ts }
	 */
	public static function parcel_view( $cid, $now = null ) {
		$now        = $now ?: time();
		$cat        = self::catalog();
		$events     = self::saved_events( $cid );
		$last       = $events ? end( $events ) : null;
		$final      = array( 'order.delivered', 'order.partial-delivery', 'order.exchanged', 'order.returned', 'order.paid-return', 'order.paid', 'order.pickup-cancelled' );
		$api_failed = false;
		if ( ! $events || ( ! in_array( $last['event'], $final, true ) && $now - $last['ts'] > self::STALE ) ) {
			$api = self::api_events( $cid );
			if ( is_wp_error( $api ) ) {
				$api_failed = true;
			} else {
				$have = array();
				foreach ( $events as $e ) {
					$have[ $e['event'] ] = true;
				}
				foreach ( $api as $e ) {
					if ( isset( $have[ $e['event'] ] ) ) {
						continue;
					}
					// The API knows only "now": a step older than our newest saved one is not news.
					if ( $last && 'order.created' !== $e['event'] && ( ! $e['ts'] || $e['ts'] <= $last['ts'] ) ) {
						continue;
					}
					$events[] = $e;
				}
				usort( $events, function ( $a, $b ) { return $a['ts'] === $b['ts'] ? 0 : ( $a['ts'] < $b['ts'] ? -1 : 1 ); } );
			}
		}

		$v = array( 'events' => $events, 'level' => 0, 'current' => '', 'state' => 'waiting', 'step_ts' => array(), 'live' => false, 'updated' => 0, 'reason' => '', 'missed' => 0, 'out_ts' => 0 );
		if ( ! $events ) {
			$v['state'] = $api_failed ? 'unavailable' : 'waiting';
			return $v;
		}
		foreach ( $events as $e ) {
			$c = $cat[ $e['event'] ] ?? array( 0, 'hidden' );
			if ( 'webhook' === $e['src'] ) {
				$v['live'] = true;
			}
			if ( $c[0] > 0 ) {
				$v['level'] = max( $v['level'], $c[0] );
				if ( empty( $v['step_ts'][ $c[0] ] ) && $e['ts'] && 'hidden' !== $c[1] ) {
					$v['step_ts'][ $c[0] ] = $e['ts'];
				}
			}
			// Step 4 is two of Pathao's stages: at the local hub, then a rider assigned. Its date is the
			// rider's (the LATEST, after a missed attempt), else the hub's.
			if ( 'order.assigned-for-delivery' === $e['event'] && $e['ts'] ) {
				$v['out_ts'] = $e['ts'];
			}
			if ( 'order.delivery-failed' === $e['event'] ) {
				$v['missed']++;
			}
			if ( 'hidden' !== $c[1] || ( 'order.paid' === $e['event'] && ! $v['current'] ) ) {
				$v['current'] = $e['event'];
				$v['reason']  = $e['reason'];
				$v['updated'] = $e['ts'];
			}
		}
		// order.paid alone (Pathao paid us) = delivered.
		if ( 'order.paid' === $v['current'] ) {
			$v['current'] = 'order.delivered';
		}
		$kind = $cat[ $v['current'] ][1] ?? 'step';
		switch ( $kind ) {
			case 'problem':
				$v['state'] = 'problem';
				break;
			case 'pickup_problem':
				$v['state'] = 'pickup_problem';
				break;
			case 'returned':
				$v['state'] = 'returned';
				break;
			case 'cancelled':
				$v['state'] = 'cancelled';
				break;
			default:
				$v['state'] = $v['level'] >= 5 ? 'delivered' : 'moving';
		}
		return $v;
	}

	/* ================================================================== rendering */

	private static function icon( $name, $class = 'breo-trk-ico' ) {
		$p = array(
			'search'    => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
			'booked'    => '<rect x="6" y="4" width="12" height="17" rx="2"/><path d="M9 3.5h6v3H9zM9 13.5l2 2 4-4"/>',
			'picked'    => '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/>',
			'transit'   => '<path d="M2.5 6.5h11v10h-11zM13.5 9.5h4l3 3.2v3.8h-7"/><circle cx="6.5" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
			'out'       => '<circle cx="5.5" cy="17" r="2.6"/><circle cx="18.5" cy="17" r="2.6"/><path d="M8.1 17h6.4l3-6.5h-3.6M13.5 6h2.6l1.4 4.5M8.1 17l2.9-5.5h4"/>',
			'delivered' => '<path d="M4 11l8-7 8 7v9.5H4z"/><path d="M9 15l2 2 4-4"/>',
			'x'         => '<path d="M6.5 6.5l11 11M17.5 6.5l-11 11"/>',
			'return'    => '<path d="M9 14L4 9l5-5"/><path d="M4 9h11a5 5 0 010 10h-3"/>',
			'alert'     => '<path d="M12 3.5l9.5 16.5h-19z"/><path d="M12 10v4.5M12 17.2v.3"/>',
			'clock'     => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
			'user'      => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
			'receipt'   => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
			'external'  => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 01-1 1H5a1 1 0 01-1-1V7a1 1 0 011-1h5"/>',
		);
		return '<svg class="' . esc_attr( $class ) . '" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ( $p[ $name ] ?? '' ) . '</svg>';
	}

	/** "Biplob H.": the order number alone must not tell anyone a stranger's full name. */
	public static function short_name( $first, $last ) {
		$first = trim( (string) $first );
		$last  = trim( (string) $last );
		if ( '' === $first && '' !== $last ) {
			$first = $last;
			$last  = '';
		}
		$words = preg_split( '/\s+/u', $first );
		$name  = (string) $words[0];
		$rest  = trim( ( count( $words ) > 1 ? implode( ' ', array_slice( $words, 1 ) ) . ' ' : '' ) . $last );
		if ( '' !== $rest ) {
			$lw    = preg_split( '/\s+/u', $rest );
			$name .= ' ' . self::clip( end( $lw ), 1 ) . '.';
		}
		return '' === $name ? '—' : $name;
	}

	public static function render_order( WC_Order $order, array $others = array() ) {
		$now     = time();
		$parcels = self::parcels( $order );
		$created = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : $now;

		$pathao = array_values( array_filter( $parcels, function ( $p ) { return $p['pathao']; } ) );
		$other  = array_values( array_filter( $parcels, function ( $p ) { return ! $p['pathao']; } ) );

		$html = '<div class="breo-trk-res">';
		if ( $pathao ) {
			$n = count( $pathao );
			foreach ( $pathao as $i => $p ) {
				$html .= self::render_parcel( $order, $p['id'], self::parcel_view( $p['id'], $now ), $now, $n > 1 ? array( $i + 1, $n ) : null );
			}
		} else {
			$html .= self::render_no_tracking( $order, $other );
		}

		$html .= self::details_html( $order, $created );
		if ( $pathao ) {
			$last  = end( $pathao );
			$html .= '<div class="breo-trk-foot"><a class="breo-trk-ext" href="' . esc_url( 'https://merchant.pathao.com/public-tracking?consignment_id=' . rawurlencode( $last['id'] ) ) . '" target="_blank" rel="noopener">'
				. esc_html( self::t( 'See every scan on Pathao', 'পাঠাওতে প্রতিটি স্ক্যান দেখুন' ) ) . self::icon( 'external' ) . '</a></div>';
		}
		if ( $others ) {
			$links = array();
			foreach ( $others as $o ) {
				$links[] = '<button type="button" class="breo-trk-chip" data-breo-trk-search="' . esc_attr( $o->get_order_number() ) . '">#' . esc_html( $o->get_order_number() ) . '</button>';
			}
			$html .= '<div class="breo-trk-others"><span>' . esc_html( self::t( 'Your other orders', 'আপনার অন্য অর্ডার' ) ) . '</span>' . implode( '', $links ) . '</div>';
		}
		return $html . '</div>';
	}

	private static function hero_for( $v, $now ) {
		$today = $v['updated'] && wp_date( 'Y-m-d', $v['updated'] ) === wp_date( 'Y-m-d', $now );
		switch ( $v['state'] ) {
			case 'delivered':
				return 'order.partial-delivery' === $v['current'] ? self::t( 'Partly delivered', 'আংশিক ডেলিভারি হয়েছে' )
					: ( 'order.exchanged' === $v['current'] ? self::t( 'Exchange completed', 'এক্সচেঞ্জ সম্পন্ন হয়েছে' ) : self::t( 'Delivered', 'ডেলিভারি হয়েছে' ) );
			case 'returned':
				return self::t( 'Returned to Breo Bangladesh', 'পার্সেলটি আমাদের কাছে ফেরত এসেছে' );
			case 'cancelled':
				return self::t( 'This parcel was cancelled', 'এই পার্সেলটি বাতিল হয়েছে' );
			case 'problem':
				return 'order.on-hold' === $v['current'] ? self::t( 'On hold at Pathao', 'পাঠাওতে হোল্ডে আছে' ) : self::t( 'Delivery attempt missed', 'ডেলিভারি করা যায়নি' );
			case 'pickup_problem':
				return self::t( 'Waiting for pickup', 'পিকআপের অপেক্ষায়' );
			case 'waiting':
				return self::t( 'Booked with Pathao', 'পাঠাওতে বুক হয়েছে' );
			case 'unavailable':
				return self::t( 'Tracking number ready', 'ট্র্যাকিং নম্বর তৈরি' );
		}
		switch ( $v['current'] ) {
			case 'order.assigned-for-delivery':
				return $today ? self::t( 'Out for delivery today', 'আজ ডেলিভারির পথে' ) : self::t( 'Out for delivery', 'ডেলিভারির পথে' );
			case 'order.received-at-last-mile-hub':
				return self::t( 'At your local Pathao hub', 'আপনার এলাকার পাঠাও হাবে' );
			case 'order.in-transit':
			case 'order.at-the-sorting-hub':
				return self::t( 'On the way to you', 'আপনার কাছে আসছে' );
			case 'order.picked':
				return self::t( 'Picked up by Pathao', 'পাঠাও পিকআপ করেছে' );
		}
		return self::t( 'Booked, waiting for pickup', 'বুক হয়েছে, পিকআপের অপেক্ষায়' );
	}

	private static function render_parcel( WC_Order $order, $cid, array $v, $now, $nth ) {
		$cat  = self::catalog();
		$bad  = in_array( $v['state'], array( 'returned', 'cancelled' ), true );
		$cls  = $bad ? ' is-bad' : ( 'delivered' === $v['state'] ? ' is-done' : '' );
		$h    = '<section class="breo-trk-parcel"><div class="breo-trk-band' . $cls . '">';
		$eyeb = $v['live'] ? '<span class="breo-trk-live" aria-hidden="true"></span>' . esc_html( self::t( 'Live from Pathao', 'পাঠাও থেকে সরাসরি' ) ) : esc_html( self::t( 'Pathao tracking', 'পাঠাও ট্র্যাকিং' ) );
		if ( $nth ) {
			$eyeb .= '<span class="breo-trk-band__sep">·</span>' . esc_html( self::t( 'Parcel ' . $nth[0] . ' of ' . $nth[1], self::num( $nth[1] ) . 'টির মধ্যে ' . self::num( $nth[0] ) . ' নম্বর পার্সেল' ) );
		}
		$h  .= '<p class="breo-trk-band__eyebrow">' . $eyeb . '</p>';
		$h  .= '<h3 class="breo-trk-band__hero">' . esc_html( self::hero_for( $v, $now ) ) . '</h3>';
		$sub = self::t( 'Order', 'অর্ডার' ) . ' <b>#' . esc_html( $order->get_order_number() ) . '</b><span class="breo-trk-band__sep">·</span>' . esc_html( self::t( 'Tracking', 'ট্র্যাকিং' ) ) . ' <b class="breo-trk-mono">' . esc_html( $cid ) . '</b>';
		if ( $v['updated'] ) {
			$sub .= '<span class="breo-trk-band__upd">' . self::icon( 'clock' ) . esc_html( self::t( 'Updated', 'আপডেট' ) . ' ' . self::ago( $v['updated'], $now ) ) . '</span>';
		}
		$h .= '<p class="breo-trk-band__sub">' . $sub . '</p>';

		if ( ! in_array( $v['state'], array( 'cancelled', 'unavailable' ), true ) ) {
			$h    .= '<ol class="breo-trk-steps">';
			$level = 'returned' === $v['state'] ? $v['level'] : max( 1, $v['level'] );
			foreach ( self::steps() as $i => $s ) {
				if ( 'returned' === $v['state'] && 5 === $i ) {
					$st   = 'bad';
					$icon = 'return';
					$lab  = self::t( 'Returned', 'ফেরত' );
					$ts   = $v['updated'];
				} else {
					$done = $i < $level || ( $i === $level && in_array( $v['state'], array( 'delivered', 'returned' ), true ) );
					$st   = $done ? 'done' : ( $i === $level && 'returned' !== $v['state'] ? 'now' : 'todo' );
					$icon = $s[0];
					$lab  = self::t( $s[1], $s[2] );
					$ts   = $v['step_ts'][ $i ] ?? 0;
					if ( 4 === $i && 'todo' !== $st ) {
						if ( $v['out_ts'] ) {
							$ts = $v['out_ts'];
						} elseif ( 'now' === $st ) {
							// Only while the parcel is AT the hub. Once it is past this step (a delivered
							// parcel known only from Pathao's API has no rider event) it was out for delivery.
							$lab = self::t( 'At local hub', 'হাবে' );
						}
					}
					if ( 'todo' === $st ) {
						$ts = 0;
					}
				}
				$h .= '<li class="breo-trk-step is-' . $st . '"' . ( 'now' === $st ? ' aria-current="step"' : '' ) . '><span class="breo-trk-step__ic">' . self::icon( $icon ) . '</span>'
					. '<span class="breo-trk-step__label">' . esc_html( $lab ) . '</span>'
					. '<span class="breo-trk-step__date">' . ( $ts ? self::day( $ts ) : '&nbsp;' ) . '</span></li>';
			}
			$h .= '</ol>';
		}
		$h .= '</div>';

		// What went wrong, and what the customer can do.
		$why = '' !== $v['reason'] ? self::t( 'Reason from Pathao: ', 'পাঠাওয়ের কারণ: ' ) . $v['reason'] . '. ' : '';
		if ( 'problem' === $v['state'] && 'order.on-hold' === $v['current'] ) {
			$h .= self::alert( 'warn', self::t( 'Your parcel is on hold at Pathao', 'আপনার পার্সেলটি পাঠাওতে হোল্ডে আছে' ), $why . self::t( 'Pathao will contact you, or message us and we will sort it out.', 'পাঠাও আপনার সাথে যোগাযোগ করবে, অথবা আমাদের মেসেজ করুন।' ) );
		} elseif ( 'problem' === $v['state'] ) {
			$h .= self::alert( 'warn', self::t( 'Pathao could not deliver it', 'পাঠাও ডেলিভারি করতে পারেনি' ) . ( $v['updated'] ? ' (' . self::when( $v['updated'] ) . ')' : '' ), $why . self::t( 'They will try again. Please keep your phone switched on.', 'তারা আবার চেষ্টা করবে। দয়া করে ফোন চালু রাখুন।' ) );
		} elseif ( 'pickup_problem' === $v['state'] ) {
			$h .= self::alert( 'warn', self::t( 'Pathao has not picked it up from us yet', 'পাঠাও এখনও আমাদের কাছ থেকে পিকআপ করেনি' ), self::t( 'We will hand it over again. Nothing for you to do.', 'আমরা আবার হস্তান্তর করব। আপনাকে কিছু করতে হবে না।' ) );
		} elseif ( 'returned' === $v['state'] ) {
			$h .= self::alert( 'bad', self::t( 'This parcel came back to us', 'পার্সেলটি আমাদের কাছে ফেরত এসেছে' ), $why . self::t( 'Please message or call us to arrange delivery again.', 'আবার ডেলিভারির ব্যবস্থা করতে আমাদের মেসেজ বা কল করুন।' ) );
		} elseif ( 'cancelled' === $v['state'] ) {
			$h .= self::alert( 'bad', self::t( 'This Pathao booking was cancelled', 'এই পাঠাও বুকিংটি বাতিল হয়েছে' ), self::t( 'If your order is still active, a new tracking number will appear here once it is booked again.', 'আপনার অর্ডার চালু থাকলে, আবার বুক করা হলে এখানে নতুন ট্র্যাকিং নম্বর দেখাবে।' ) );
		} elseif ( 'unavailable' === $v['state'] ) {
			$h .= self::alert( 'warn', self::t( 'Live updates are not available right now', 'এই মুহূর্তে আপডেট পাওয়া যাচ্ছে না' ), self::t( 'Please try again a little later, or follow the parcel on Pathao below.', 'একটু পরে আবার চেষ্টা করুন, অথবা নিচে পাঠাওতে দেখুন।' ) );
		} elseif ( $v['missed'] && 'delivered' !== $v['state'] ) {
			$h .= self::alert( 'warn', self::t( 'Missed delivery attempts: ', 'ডেলিভারি হয়নি: ' ) . self::num( $v['missed'] ) . self::t( '', ' বার' ), self::t( 'Please keep your phone switched on so the rider can reach you.', 'রাইডার যেন আপনাকে পায়, তাই ফোন চালু রাখুন।' ) );
		}

		// Every update, newest first.
		$rows = array();
		foreach ( array_reverse( $v['events'] ) as $e ) {
			$c = $cat[ $e['event'] ] ?? null;
			if ( ! $c || 'hidden' === $c[1] || ! $e['ts'] ) {
				continue;
			}
			$p      = in_array( $c[1], array( 'problem', 'pickup_problem', 'returned', 'cancelled' ), true );
			$rows[] = '<li' . ( $p ? ' class="is-problem"' : '' ) . '><span class="breo-trk-hist__when">' . esc_html( self::when( $e['ts'] ) ) . '</span><span class="breo-trk-hist__what">' . esc_html( self::t( $c[2], $c[3] ) )
				. ( '' !== $e['reason'] ? '<span class="breo-trk-hist__why">' . esc_html( $e['reason'] ) . '</span>' : '' ) . '</span></li>';
		}
		if ( $rows ) {
			$h .= '<div class="breo-trk-card"><h4 class="breo-trk-card__h">' . esc_html( self::t( 'All updates', 'সব আপডেট' ) ) . '</h4><ul class="breo-trk-hist">' . implode( '', array_slice( $rows, 0, 5 ) ) . '</ul>';
			if ( count( $rows ) > 5 ) {
				$more = count( $rows ) - 5;
				$h   .= '<details class="breo-trk-more"><summary>' . esc_html( self::t( 'Show ' . $more . ' earlier ' . ( 1 === $more ? 'update' : 'updates' ), 'আগের আরও ' . self::num( $more ) . 'টি আপডেট দেখুন' ) ) . '</summary><ul class="breo-trk-hist">' . implode( '', array_slice( $rows, 5 ) ) . '</ul></details>';
			}
			$h .= '</div>';
		}
		return $h . '</section>';
	}

	private static function alert( $kind, $title, $text ) {
		return '<div class="breo-trk-alert is-' . ( 'bad' === $kind ? 'bad' : 'warn' ) . '" role="status">' . self::icon( 'bad' === $kind ? 'x' : 'alert' )
			. '<div><strong>' . esc_html( $title ) . '</strong><span>' . esc_html( $text ) . '</span></div></div>';
	}

	/** An order without a Pathao number: being prepared, delivered by hand / another courier, or cancelled. */
	private static function render_no_tracking( WC_Order $order, array $other ) {
		$status = $order->get_status();
		$cls    = '';
		$icon   = 'booked';
		if ( in_array( $status, array( 'cancelled', 'failed' ), true ) ) {
			$hero = self::t( 'Order cancelled', 'অর্ডার বাতিল হয়েছে' );
			$text = self::t( 'If you think this is a mistake, please message us.', 'ভুল মনে হলে আমাদের মেসেজ করুন।' );
			$cls  = ' is-bad';
			$icon = 'x';
		} elseif ( 'refunded' === $status ) {
			$hero = self::t( 'Order refunded', 'অর্ডারের টাকা ফেরত দেওয়া হয়েছে' );
			$text = self::t( 'The money for this order has been returned.', 'এই অর্ডারের টাকা ফেরত দেওয়া হয়েছে।' );
			$cls  = ' is-bad';
			$icon = 'return';
		} elseif ( $other ) {
			$p    = $other[0];
			$done = in_array( $status, array( 'completed', 'delivered' ), true );
			$hero = $done ? self::t( 'Delivered', 'ডেলিভারি হয়েছে' ) : self::t( 'On its way', 'পথে আছে' );
			$text = $done
				? self::t( 'Delivered by ' . $p['provider'] . '. Tracking number: ', $p['provider'] . ' ডেলিভারি করেছে। ট্র্যাকিং নম্বর: ' ) . $p['id']
				: self::t( 'Sent with ' . $p['provider'] . '. Tracking number: ', $p['provider'] . ' দিয়ে পাঠানো হয়েছে। ট্র্যাকিং নম্বর: ' ) . $p['id'];
			$cls  = $done ? ' is-done' : '';
			$icon = $done ? 'delivered' : 'transit';
		} elseif ( in_array( $status, array( 'completed', 'shipped', 'delivered' ), true ) ) {
			$hero = 'shipped' === $status ? self::t( 'On its way', 'পথে আছে' ) : self::t( 'Delivered', 'ডেলিভারি হয়েছে' );
			$text = 'shipped' === $status ? self::t( 'Sent with our own team or a partner courier.', 'আমাদের নিজস্ব টিম বা সহযোগী কুরিয়ারে পাঠানো হয়েছে।' ) : self::t( 'Delivered by our own team or a partner courier. Enjoy your Breo!', 'আমাদের নিজস্ব টিম বা সহযোগী কুরিয়ার ডেলিভারি করেছে।' );
			$cls  = 'shipped' === $status ? '' : ' is-done';
			$icon = 'shipped' === $status ? 'transit' : 'delivered';
		} elseif ( 'pending' === $status ) {
			$hero = self::t( 'Waiting for payment', 'পেমেন্টের অপেক্ষায়' );
			$text = self::t( 'We will prepare your order as soon as the payment is complete.', 'পেমেন্ট সম্পন্ন হলেই আমরা অর্ডারটি প্রস্তুত করব।' );
		} else {
			$hero = self::t( 'We are preparing your order', 'আমরা আপনার অর্ডার প্রস্তুত করছি' );
			$text = self::t( 'Tracking will appear here as soon as it is booked with Pathao.', 'পাঠাওতে বুক হলেই এখানে ট্র্যাকিং দেখাবে।' );
			$icon = 'picked';
		}
		return '<section class="breo-trk-parcel"><div class="breo-trk-band breo-trk-band--plain' . $cls . '"><span class="breo-trk-band__ic">' . self::icon( $icon ) . '</span><div>'
			. '<p class="breo-trk-band__eyebrow">' . esc_html( self::t( 'Order status', 'অর্ডারের অবস্থা' ) ) . '</p>'
			. '<h3 class="breo-trk-band__hero">' . esc_html( $hero ) . '</h3>'
			. '<p class="breo-trk-band__sub">' . esc_html( self::t( 'Order', 'অর্ডার' ) ) . ' <b>#' . esc_html( $order->get_order_number() ) . '</b><br>' . esc_html( $text ) . '</p></div></div></section>';
	}

	private static function details_html( WC_Order $order, $created ) {
		$phone = preg_replace( '/\D/', '', (string) $order->get_billing_phone() );
		$phone = strlen( $phone ) > 11 ? substr( $phone, -11 ) : $phone; // drop the 880 country code
		$mask  = strlen( $phone ) >= 8 ? substr( $phone, 0, 3 ) . str_repeat( '•', strlen( $phone ) - 6 ) . substr( $phone, -3 ) : ( '' === $phone ? '—' : '•••' );
		$city  = $order->get_shipping_city() ?: $order->get_billing_city();
		$st    = $order->get_status();
		$pay   = (string) $order->get_payment_method_title();
		if ( in_array( $st, array( 'cancelled', 'failed' ), true ) ) {
			$pay = ( $pay ?: 'Cash on Delivery' ) . ' (' . self::t( 'cancelled', 'বাতিল' ) . ')';
		} elseif ( 'refunded' === $st ) {
			$pay = ( $pay ?: 'Online payment' ) . ' (' . self::t( 'refunded', 'টাকা ফেরত' ) . ')';
		}
		$total = html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' );

		$items = '';
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			$name    = wp_strip_all_tags( html_entity_decode( $item->get_name(), ENT_QUOTES, 'UTF-8' ) );
			$url     = $product ? $product->get_permalink() : '';
			$items  .= '<li><span class="breo-trk-items__q">' . esc_html( self::num( $item->get_quantity() ) ) . '×</span>'
				. ( $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>' : '<span>' . esc_html( $name ) . '</span>' ) . '</li>';
		}

		$row = function ( $k, $v ) {
			return '<p><span>' . esc_html( $k ) . '</span><b>' . esc_html( $v ) . '</b></p>';
		};
		return '<div class="breo-trk-grid">'
			. '<div class="breo-trk-box"><h4>' . self::icon( 'user' ) . esc_html( self::t( 'Delivery to', 'ডেলিভারি' ) ) . '</h4>'
			. $row( self::t( 'Name', 'নাম' ), self::short_name( $order->get_billing_first_name(), $order->get_billing_last_name() ) )
			. $row( self::t( 'Phone', 'ফোন' ), $mask )
			. $row( self::t( 'Area', 'এলাকা' ), $city ?: self::t( 'Not given', 'দেওয়া হয়নি' ) )
			. $row( self::t( 'Ordered', 'অর্ডারের তারিখ' ), self::when( $created, true ) ) . '</div>'
			. '<div class="breo-trk-box"><h4>' . self::icon( 'receipt' ) . esc_html( self::t( 'Order', 'অর্ডার' ) ) . ' #' . esc_html( $order->get_order_number() ) . '</h4>'
			. '<ul class="breo-trk-items">' . $items . '</ul>'
			. $row( self::t( 'Total', 'মোট' ), self::num( $total ) )
			. $row( self::t( 'Payment', 'পেমেন্ট' ), $pay ?: '—' ) . '</div>'
			. '</div>';
	}
}

Breo_Live_Tracking::init();
register_activation_hook( __FILE__, array( 'Breo_Live_Tracking', 'activate' ) );

register_uninstall_hook( __FILE__, 'breo_live_tracking_uninstall' );
function breo_live_tracking_uninstall() {
	global $wpdb;
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'breo_trk_events' ); // phpcs:ignore
	delete_option( 'breo_trk_db' );
	delete_option( 'breo_trk_last_message' );
}

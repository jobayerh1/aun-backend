<?php
/**
 * Repair quotations in the app (Nov 2026).
 *
 * The service team sends a quotation from the ERP job sheet ("Parts needed & quotation"). The
 * customer used to answer it only on the website (the SMS link). Now the app shows it on the
 * repair screen and its owner approves or declines it there, and pays an approved one online
 * or on delivery — the same flow as a spare-parts quote.
 *
 * Who does what:
 *  - The ERP owns the quotation (RepairStatusApiController `data.quote`, POST /api/repair-quote
 *    with channel "app"): it re-checks the job sheet number + serial, that the quotation is the
 *    latest and still waiting, records the answer and moves the status on.
 *  - The website's AUN Repair Tracker plugin owns the PAYMENT (2.6.0+, SLB_Repair_Tracker::app()):
 *    one WooCommerce order per job sheet, its checks, the report to the ERP, the muted SMS, the
 *    clean-up. The app never makes its own repair order — two order makers would be two ledgers.
 *  - This class only decides that the signed-in customer may act (the repair must be one their
 *    account can open: AUN_App_Services::repair_detail) and shapes what the phone sees.
 *
 * @package AUN_App_API
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class AUN_App_Repair_Quotes {

	/**
	 * The states the app shows a card for. 'closed' / 'replaced' quotations are not shown (as on the
	 * website). 'cancelled' (ERP Nov 2026 "Repair not done"): the approved repair could not be done.
	 */
	const SHOWN = array( 'waiting', 'approved', 'declined', 'cancelled' );

	/** Why a repair was not done (the ERP's codes); anything else reads as 'other'. */
	const NOT_DONE_WHY = array( 'parts', 'unrepairable', 'customer', 'other' );

	/** Service lines ("Service Charge - Standard") get a tools icon, not a part picture — the website's rule. */
	const SERVICE_RE = '/\b(service|servicing|charges?|labou?r|fees?|repairing)\b/i';

	/**
	 * The ERP's quotation as the app may see it (nothing internal), or null.
	 *
	 * @param mixed $q `data.quote` from the ERP status API.
	 * @return array|null
	 */
	public static function shape( $q ) {
		if ( ! is_array( $q ) || empty( $q['id'] ) ) {
			return null;
		}
		$state = (string) ( $q['state'] ?? '' );
		if ( ! in_array( $state, array( 'waiting', 'approved', 'declined', 'cancelled', 'closed', 'replaced' ), true ) ) {
			return null;
		}
		$tracker = self::tracker();
		$lines   = array();
		foreach ( (array) ( $q['lines'] ?? array() ) as $l ) {
			if ( ! is_array( $l ) ) {
				continue;
			}
			$name = trim( (string) ( $l['name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}
			$kind  = preg_match( self::SERVICE_RE, $name ) ? 'service' : 'part';
			$image = '';
			// The website's own small signed thumbnail (cached, resized). Without the
			// tracker plugin there is no picture: the app draws the icon instead.
			if ( 'part' === $kind && $tracker && method_exists( $tracker, 'app_image' ) && '' !== (string) ( $l['image'] ?? '' ) ) {
				$image = (string) $tracker->app_image( (string) $l['image'] );
			}
			$lines[] = array(
				'name'       => $name,
				'qty'        => round( (float) ( $l['qty'] ?? 0 ), 2 ),
				'unit_price' => round( (float) ( $l['unit_price'] ?? 0 ), 2 ),
				'total'      => round( (float) ( $l['total'] ?? 0 ), 2 ),
				'covered'    => ! empty( $l['covered'] ),
				'kind'       => $kind,
				'image'      => $image,
			);
		}
		$via = (string) ( $q['via'] ?? '' );
		return array(
			'id'         => (int) $q['id'],
			'no'         => (int) ( $q['no'] ?? 1 ),
			'state'      => $state,
			// "no_answer" = closed by the ERP after the reminders: never "you declined".
			'via'        => $via,
			'sent_at'    => (string) ( $q['sent_at'] ?? '' ),
			'decided_at' => (string) ( $q['decided_at'] ?? '' ),
			'deadline'   => (string) ( $q['deadline'] ?? '' ),
			'total'      => round( (float) ( $q['total'] ?? 0 ), 2 ),
			'note'       => trim( (string) ( $q['note'] ?? '' ) ),
			'lines'      => $lines,
			// "Repair not done" (state cancelled): why, and when. The note is the words the
			// customer is shown for "other" (the website's rule); the amount kept stays internal.
			'not_done'   => self::not_done( 'cancelled' === $state ? ( $q['not_done'] ?? null ) : null ),
			// The customer declined a NEWER quotation, so this earlier approval still stands (the
			// ERP sends the approved one, with the declined one's number, total and date).
			'declined_newer' => self::declined_newer( 'approved' === $state ? ( $q['declined_newer'] ?? null ) : null ),
			// What the ERP itself knows about the money; the detail screen replaces it with the
			// website's live figures (pay_for) when the tracker plugin can give them.
			'pay'        => self::erp_pay( isset( $q['pay'] ) && is_array( $q['pay'] ) ? $q['pay'] : array() ),
		);
	}

	/** "Repair not done" for the app: {reason, note, at}, or null. */
	private static function not_done( $nd ) {
		if ( ! is_array( $nd ) ) {
			return null;
		}
		$why = (string) ( $nd['reason'] ?? '' );
		return array(
			'reason' => in_array( $why, self::NOT_DONE_WHY, true ) ? $why : 'other',
			'note'   => 'other' === $why || ! in_array( $why, self::NOT_DONE_WHY, true ) ? trim( (string) ( $nd['note'] ?? '' ) ) : '',
			'at'     => (string) ( $nd['at'] ?? '' ),
		);
	}

	/** The declined newer quotation, for the "your earlier approval still stands" line, or null. */
	private static function declined_newer( $nw ) {
		if ( ! is_array( $nw ) ) {
			return null;
		}
		return array(
			'no'         => (int) ( $nw['no'] ?? 0 ),
			'total'      => round( (float) ( $nw['total'] ?? 0 ), 2 ),
			'decided_at' => (string) ( $nw['decided_at'] ?? '' ),
		);
	}

	/** The ERP's payState as the app's pay block. Online payment is never offered from this alone. */
	private static function erp_pay( array $p ) {
		$rows = array();
		foreach ( (array) ( $p['payments'] ?? array() ) as $x ) {
			if ( ! is_array( $x ) || ! in_array( $x['event'] ?? '', array( 'paid', 'refunded' ), true ) ) {
				continue;
			}
			$rows[] = array(
				'what'   => (string) $x['event'],
				'amount' => round( (float) ( $x['amount'] ?? 0 ), 2 ),
				'no'     => (string) ( $x['order_no'] ?? '' ),
				'at'     => (string) ( $x['at'] ?? '' ),
			);
		}
		$a = isset( $p['address'] ) && is_array( $p['address'] ) ? $p['address'] : array();
		return array(
			'online'     => false,
			'open'       => false,
			'reason'     => (string) ( $p['reason'] ?? '' ),
			'total'      => round( (float) ( $p['total'] ?? 0 ), 2 ),
			'paid'       => round( (float) ( $p['paid'] ?? 0 ), 2 ),
			'balance'    => round( (float) ( $p['balance'] ?? 0 ), 2 ),
			'refund_due' => round( max( 0, (float) ( $p['refund_due'] ?? 0 ) ), 2 ),
			'rows'       => $rows,
			'address'    => self::address( $a ),
		);
	}

	private static function address( array $a ) {
		return array(
			'name'  => (string) ( $a['name'] ?? '' ),
			'phone' => (string) ( $a['phone'] ?? '' ),
			'line'  => (string) ( $a['line'] ?? '' ),
			'city'  => (string) ( $a['city'] ?? '' ),
		);
	}

	/** The website's repair tracker, when it can take a repair payment (2.6.0+). */
	public static function tracker() {
		if ( ! class_exists( 'SLB_Repair_Tracker' ) || ! method_exists( 'SLB_Repair_Tracker', 'app' ) ) {
			return null;
		}
		$t = SLB_Repair_Tracker::app();
		return ( $t && method_exists( $t, 'app_pay' ) && method_exists( $t, 'app_pay_info' ) ) ? $t : null;
	}

	/**
	 * The live pay block for the detail screen: the website's own figures (this site's orders count
	 * at once), or the ERP's when the tracker cannot say.
	 *
	 * @param array  $erp       Normalised job sheet (AUN_App_ERP), with 'quote' shaped.
	 * @param string $canonical The signed-in customer's phone (8801…).
	 * @param int    $user_id   The signed-in customer.
	 * @return array|null The pay block, or null when there is no quotation.
	 */
	public static function pay_for( array $erp, $canonical = '', $user_id = 0 ) {
		$q = $erp['quote'] ?? null;
		if ( ! is_array( $q ) ) {
			return null;
		}
		$t = self::tracker();
		if ( ! $t || ! in_array( $q['state'], array( 'approved', 'declined', 'cancelled' ), true ) ) {
			return self::own_address( $q['pay'], $canonical, $user_id );
		}
		try {
			$info = $t->app_pay_info( (string) $erp['job_sheet_no'], (string) $erp['serial_number'] );
		} catch ( Throwable $e ) {
			error_log( 'AUN APP API: repair pay info failed — ' . $e->getMessage() );
			$info = null;
		}
		if ( ! is_array( $info ) ) {
			return self::own_address( $q['pay'], $canonical, $user_id );
		}
		$rows = array();
		foreach ( (array) ( $info['rows'] ?? array() ) as $x ) {
			$rows[] = array(
				'what'   => 'refunded' === ( $x['what'] ?? '' ) ? 'refunded' : 'paid',
				'amount' => round( (float) ( $x['amount'] ?? 0 ), 2 ),
				'no'     => (string) ( $x['no'] ?? '' ),
				'at'     => (string) ( $x['at'] ?? '' ),
			);
		}
		return self::own_address( array(
			// Online payment needs WooCommerce + the switch in Settings → Repair Tracker.
			'online'     => ! empty( $info['online'] ),
			// Only an APPROVED quotation can be paid; a declined one only shows money already taken.
			'open'       => 'approved' === $q['state'] && ! empty( $info['open'] ),
			'reason'     => 'declined' === $q['state'] ? 'declined' : ( 'cancelled' === $q['state'] ? 'not_done' : (string) ( $info['reason'] ?? '' ) ),
			'total'      => round( (float) ( $info['total'] ?? 0 ), 2 ),
			'paid'       => round( (float) ( $info['paid'] ?? 0 ), 2 ),
			'balance'    => round( (float) ( $info['balance'] ?? 0 ), 2 ),
			'refund_due' => round( max( 0, (float) ( $info['refund_due'] ?? 0 ) ), 2 ),
			'rows'       => $rows,
			'address'    => self::address( isset( $info['address'] ) && is_array( $info['address'] ) ? $info['address'] : array() ),
		), $canonical, $user_id );
	}

	/**
	 * The delivery address the app fills in, never someone else's.
	 *
	 * Before anything is paid the address is the job sheet's CONTACT (the ERP record). Since
	 * 1.117.1 a customer may pay for their registered projector on a job sheet that is under
	 * another contact ("Walk-In Customer", a relative's number): they must not be shown that
	 * contact's name and address, and a hurried "Continue" must not send their projector there.
	 * When the contact's number is not theirs, the form starts from their own name and number.
	 *
	 * @param array  $pay       Pay block.
	 * @param string $canonical Customer phone (8801…).
	 * @param int    $user_id   Customer.
	 * @return array
	 */
	private static function own_address( array $pay, $canonical, $user_id ) {
		if ( '' === (string) $canonical || ! empty( $pay['rows'] ) ) {
			return $pay;
		}
		$a    = isset( $pay['address'] ) && is_array( $pay['address'] ) ? $pay['address'] : array();
		$them = '' !== (string) ( $a['phone'] ?? '' ) ? AUN_App_Phone::normalize( (string) $a['phone'] ) : '';
		if ( $them && $them === (string) $canonical ) {
			return $pay;
		}
		$pay['address'] = array(
			'name'  => $user_id && class_exists( 'AUN_App_Profile' ) ? (string) AUN_App_Profile::get_name( (int) $user_id ) : '',
			'phone' => '0' . substr( (string) $canonical, 3 ),
			'line'  => '',
			'city'  => '',
		);
		return $pay;
	}

	/* --------------------------------------------------------------------- *
	 * Who may act
	 * --------------------------------------------------------------------- */

	/**
	 * The repair, when the signed-in customer may act on its quotation: the same rule that lets
	 * them open it (their own app request, or a job sheet under their number).
	 *
	 * @return array{ok:bool, code?:string, erp?:array}
	 */
	public static function own_repair( $ref, $canonical, $user_id ) {
		$ref = trim( (string) $ref );
		if ( '' === $ref || '' === (string) $canonical ) {
			return array( 'ok' => false, 'code' => 'not_found' );
		}
		$detail = AUN_App_Services::repair_detail( $ref, $canonical, $user_id );
		$erp    = is_array( $detail ) ? ( $detail['erp'] ?? null ) : null;
		if ( ! is_array( $erp ) || '' === (string) ( $erp['job_sheet_no'] ?? '' ) || '' === (string) ( $erp['serial_number'] ?? '' ) ) {
			return array( 'ok' => false, 'code' => 'not_found' );
		}
		return array( 'ok' => true, 'erp' => $erp, 'detail' => $detail );
	}

	/** A per-account limit (an hour). */
	public static function allow( $what, $user_id, $limit ) {
		$key = 'aun_app_rq_' . $what . '_' . (int) $user_id;
		$n   = (int) get_transient( $key );
		if ( $n >= $limit ) {
			return false;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return true;
	}

	/* --------------------------------------------------------------------- *
	 * The answer
	 * --------------------------------------------------------------------- */

	/**
	 * Approve or decline. The ERP decides (latest quotation, still waiting, job sheet open).
	 *
	 * @param array  $erp      Normalised job sheet the customer owns.
	 * @param int    $quote_id The quotation they were looking at.
	 * @param string $decision approve|decline.
	 * @param string $reason   Optional, for a decline.
	 * @return string ok | replaced | already | closed | no_quote | not_found | down
	 */
	public static function answer( array $erp, $quote_id, $decision, $reason = '' ) {
		$reason = trim( (string) $reason );
		$reason = function_exists( 'mb_substr' ) ? mb_substr( $reason, 0, 300 ) : substr( $reason, 0, 300 );
		$code   = self::post_erp( array(
			'job_sheet_no' => (string) $erp['job_sheet_no'],
			'serial'       => (string) $erp['serial_number'],
			'quote_id'     => (int) $quote_id,
			'decision'     => 'approve' === $decision ? 'approve' : 'decline',
			'reason'       => 'decline' === $decision ? $reason : '',
			'channel'      => 'app',
			'client_ip'    => self::client_ip(),
		) );
		if ( in_array( $code, array( 'ok', 'replaced', 'already', 'closed' ), true ) ) {
			self::forget();
		}
		return $code;
	}

	/** Every remembered ERP answer is old now — the app's AND the website's (they share the number). */
	public static function forget() {
		update_option( 'slb_erp_gen', (int) get_option( 'slb_erp_gen', 0 ) + 1, false );
	}

	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/** POST /api/repair-quote. @return string ok | replaced | already | closed | no_quote | not_found | down */
	private static function post_erp( array $body ) {
		if ( ! AUN_App_ERP::repair_configured() ) {
			return 'down';
		}
		$s    = AUN_App_ERP::settings();
		$url  = $s['base'] . '/api/repair-quote';
		$args = array(
			'timeout' => 15,
			'headers' => array(
				'X-API-KEY' => AUN_App_ERP::repair_api_key(),
				'Accept'    => 'application/json',
			),
			'body'    => $body,
		);
		$pinned = class_exists( 'AUN_App_Local_Route' ) && AUN_App_Local_Route::arm( $url );
		$res    = wp_remote_post( $url, $args );
		if ( $pinned ) {
			AUN_App_Local_Route::disarm();
		}
		if ( $pinned && is_wp_error( $res ) ) {
			AUN_App_Local_Route::note_failure( 'repair-quote: ' . $res->get_error_message() );
			$res = wp_remote_post( $url, $args );
		}
		if ( is_wp_error( $res ) ) {
			error_log( 'AUN APP API: repair quotation answer not delivered — ' . $res->get_error_message() );
			return 'down';
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			error_log( 'AUN APP API: repair quotation answer: not JSON (HTTP ' . $code . ')' );
			return 'down';
		}
		if ( 200 === $code && ! empty( $data['success'] ) ) {
			return 'ok';
		}
		if ( 409 === $code ) {
			$c = (string) ( $data['code'] ?? '' );
			return in_array( $c, array( 'replaced', 'already', 'no_quote', 'closed' ), true ) ? $c : 'already';
		}
		if ( 404 === $code ) {
			return 'not_found';
		}
		error_log( 'AUN APP API: repair quotation answer refused: HTTP ' . $code . ' ' . (string) ( $data['code'] ?? '' ) );
		return 'down';
	}

	/* --------------------------------------------------------------------- *
	 * Telling the owner
	 * --------------------------------------------------------------------- */

	/**
	 * A quotation is waiting: one notice (and push) per quotation. The ERP's SMS still goes out;
	 * this is the tap that opens it in the app.
	 *
	 * @param int    $user_id Customer.
	 * @param string $ref     What the app opens the repair by (RP- ref, or the job sheet number).
	 * @param array  $erp     Normalised job sheet.
	 */
	public static function notify_waiting( $user_id, $ref, $erp ) {
		$q = is_array( $erp ) ? ( $erp['quote'] ?? null ) : null;
		if ( (int) $user_id < 1 || ! is_array( $q ) || 'waiting' !== $q['state'] || '' === (string) $ref || ! class_exists( 'AUN_App_Notices' ) ) {
			return;
		}
		AUN_App_Notices::repair_quote_sent( (int) $user_id, (string) $ref, (string) $erp['job_sheet_no'], (int) $q['id'], (float) $q['total'] );
	}
}

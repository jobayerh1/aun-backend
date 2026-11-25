<?php
/**
 * Customer tracking — shortcode [aun_spare_parts_tracking].
 *
 * Track by SP- reference or phone number, see each part's status, and (if we've
 * asked for a better photo, i.e. the request is "waiting on customer") re-upload a
 * corrected photo right from the page. Shows status only — no address/PII.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class AUN_SP_Tracking {

	public function __construct() {
		add_shortcode( 'aun_spare_parts_tracking', array( $this, 'render' ) );
		add_action( 'wp_ajax_aun_sp_track',           array( $this, 'ajax_track' ) );
		add_action( 'wp_ajax_nopriv_aun_sp_track',     array( $this, 'ajax_track' ) );
		add_action( 'wp_ajax_aun_sp_reupload',         array( $this, 'ajax_reupload' ) );
		add_action( 'wp_ajax_nopriv_aun_sp_reupload',  array( $this, 'ajax_reupload' ) );
		add_action( 'wp_ajax_aun_sp_approve',          array( $this, 'ajax_approve' ) );
		add_action( 'wp_ajax_nopriv_aun_sp_approve',   array( $this, 'ajax_approve' ) );
		// "Pay online" — mints the WooCommerce order on demand and hands back its pay
		// page. Not choosing this simply leaves the request as cash on delivery.
		add_action( 'wp_ajax_aun_sp_pay',             array( $this, 'ajax_pay' ) );
		add_action( 'wp_ajax_nopriv_aun_sp_pay',      array( $this, 'ajax_pay' ) );
		// "I still want this part" on an expired quote — asks us for a fresh price.
		add_action( 'wp_ajax_aun_sp_revive',          array( $this, 'ajax_revive' ) );
		add_action( 'wp_ajax_nopriv_aun_sp_revive',   array( $this, 'ajax_revive' ) );
	}

	/**
	 * The customer asks us to re-quote an expired quote.
	 *
	 * Rate-limited and state-claimed inside revive_quote(), so repeat taps can't spam
	 * the admin mailbox or reopen anything that isn't actually expired.
	 */
	public function ajax_revive() {
		$this->check_nonce();
		if ( ! $this->rate_ok( 'revive', 10 ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_busy' ) ), 429 );
		}

		global $wpdb;
		$ref = strtoupper( sanitize_text_field( wp_unslash( $_POST['ref'] ?? '' ) ) );
		$t   = AUN_SP_Install::table( 'requests' );
		$id  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE ref = %s LIMIT 1", $ref ) );
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_ru_notfound' ) ) );
		}

		$res = AUN_SP_Requests::revive_quote( $id, 'web' );
		if ( empty( $res['ok'] ) ) {
			wp_send_json_error( array( 'message' => $res['message'], 'code' => $res['code'] ) );
		}
		wp_send_json_success( array( 'message' => $res['message'] ) );
	}

	/** Render one string in the language the SITE is showing (TranslatePress-aware —
	 *  see AUN_SP_I18N::current_lang()). Both languages stay editable in Translations. */
	private static function t( $en, $bn ) {
		$p = AUN_SP_I18N::php_pair( $en, $bn );
		return esc_html( $p[ AUN_SP_I18N::current_lang() ] );
	}

	public function render( $atts ) {
		wp_enqueue_style( 'aun-sp-form' );
		wp_enqueue_script( 'aun-sp-track' );

		$ajax  = esc_url( admin_url( 'admin-ajax.php' ) );
		$nonce = wp_create_nonce( 'aun_sp_public' );
		$lang  = AUN_SP_I18N::current_lang();

		ob_start();
		?>
		<?php /* data-no-translation: we already emit the active language, so TranslatePress
		         must leave this subtree alone (no double-translation, no string bloat). */ ?>
		<div class="aun-sp aun-sp-track lang-<?php echo esc_attr( $lang ); ?>" data-no-translation data-lang="<?php echo esc_attr( $lang ); ?>" data-ajax="<?php echo $ajax; ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-i18n="<?php echo esc_attr( wp_json_encode( AUN_SP_I18N::js_track_payload() ) ); ?>">
			<div class="aun-sp-find-step">
				<h3 class="aun-sp-h"><?php echo self::t( 'Track your spare-part request', 'আপনার পার্টস অনুরোধ ট্র্যাক করুন' ); ?></h3>
				<?php /* 0.52.0: one box, like the request form and the repair tracker. The server
				         works out whether it is an SP- reference or a mobile number. */ ?>
				<div class="aun-sp-find-row">
					<input type="text" class="aun-sp-tq" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="40" aria-label="<?php echo esc_attr( self::t( 'SP- reference or mobile number', 'SP- রেফারেন্স বা মোবাইল নম্বর' ) ); ?>" placeholder="<?php echo esc_attr( self::t( 'SP- reference or mobile number', 'SP- রেফারেন্স বা মোবাইল নম্বর' ) ); ?>">
					<button type="button" class="aun-sp-btn aun-sp-track-btn"><?php echo self::t( 'Track', 'ট্র্যাক' ); ?></button>
				</div>
				<p class="aun-sp-hint aun-sp-track-help"><?php echo self::t( 'Your SP- reference is in the SMS we sent you. Your mobile number works too: we send a short code to confirm it is yours.', 'SP- রেফারেন্সটি আমাদের পাঠানো SMS-এ আছে। মোবাইল নম্বর দিয়েও খোঁজা যায়: নম্বরটি আপনার কি না নিশ্চিত করতে আমরা একটি ছোট কোড পাঠাই।' ); ?></p>
				<p class="aun-sp-msg aun-sp-track-msg" role="status"></p>
			</div>
			<div class="aun-sp-track-results"></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/* -------------------------------------------------------------------- Endpoints */

	public function ajax_track() {
		$this->check_nonce();
		if ( ! $this->rate_ok( 'track', 30 ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_rate_limited' ) ), 429 );
		}

		global $wpdb;
		$by    = sanitize_text_field( wp_unslash( $_POST['by'] ?? 'ref' ) );
		$query = sanitize_text_field( wp_unslash( $_POST['query'] ?? '' ) );
		if ( $query === '' ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_track_enter' ) ) );
		}

		$t_req  = AUN_SP_Install::table( 'requests' );
		$t_item = AUN_SP_Install::table( 'request_items' );

		// One box since 0.52.0: a mobile number is recognised by its shape, anything
		// else is a reference. (Pages cached with the old tabs still send 'by'.)
		$local = self::local_phone( $query );
		$by    = ( '' !== $local && 0 !== stripos( trim( $query ), 'SP' ) ) ? 'phone' : 'ref';
		$token = '';

		if ( 'phone' === $by ) {
			// Match any stored format — app-created requests hold 8801XXXXXXXXX while
			// the web form stores 01XXXXXXXXX (see aun_sp_phone_where()).
			$reqs = $wpdb->get_results(
				"SELECT * FROM $t_req WHERE " . aun_sp_phone_where( 'phone_current', $local ) . " ORDER BY created_at DESC LIMIT 20"
			);
			/*
			 * A mobile number alone used to list every request of that number, and a
			 * reference is all it takes to approve or decline a quote, start a payment
			 * or replace a photo: knowing someone's number was enough to act for them
			 * (dealers' numbers are on the website). Now the number must receive a code.
			 * Sent only when the number HAS a request, and remembered on the phone.
			 */
			if ( ! empty( $reqs ) && self::otp_on() && ! self::phone_remembered( $local, wp_unslash( $_POST['tok'] ?? '' ) ) ) {
				$otp = preg_replace( '/\D+/', '', strtr( sanitize_text_field( wp_unslash( $_POST['otp'] ?? '' ) ), array( '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9' ) ) );
				if ( '' !== $otp ) {
					$v = AUN_App_OTP::verify( '88' . $local, $otp, 'parts' );
					if ( empty( $v['ok'] ) ) {
						$map = array( 'mismatch' => 'otp_wrong', 'expired' => 'otp_expired', 'no_otp' => 'otp_expired', 'locked' => 'otp_locked' );
						wp_send_json_error( array( 'code' => $map[ $v['code'] ?? '' ] ?? 'otp_wrong', 'message' => 'That code is not right.' ) );
					}
					$token = self::phone_token( $local );
				} else {
					if ( ! $this->rate_ok( 'trackotp', 4 ) ) {
						wp_send_json_error( array( 'code' => 'otp_limit', 'message' => AUN_SP_I18N::msg( 'srv_rate_limited' ) ), 429 );
					}
					$s = self::otp_send( $local );
					if ( ! empty( $s['ok'] ) || 'resend_wait' === ( $s['code'] ?? '' ) ) {
						$cfg  = aun_app_api_otp_settings();
						$data = array(
							'code' => 'otp_sent', 'phone' => $local, 'length' => ! empty( $s['dev_otp'] ) ? strlen( (string) $s['dev_otp'] ) : 4,
							'resend_wait' => (int) ( $s['resend_wait'] ?? ( $cfg['resend_wait'] ?? 30 ) ),
							// Shown only by a page cached before 0.52.0, whose script has no code box.
							'message' => 'Please reload this page, then search again.',
						);
						if ( ! empty( $s['dev_otp'] ) ) { $data['dev_otp'] = (string) $s['dev_otp']; }   // test sites only
						wp_send_json_error( $data );
					}
					wp_send_json_error( array( 'code' => 'rate_limited' === ( $s['code'] ?? '' ) ? 'otp_limit' : 'otp_failed', 'message' => 'We could not send the SMS.' ) );
				}
			}
		} else {
			$reqs = $wpdb->get_results( $wpdb->prepare(
				"SELECT * FROM $t_req WHERE ref = %s LIMIT 1",
				strtoupper( trim( $query ) )
			) );
		}

		if ( empty( $reqs ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_track_none' ) ) );
		}

		// The customer's own photos for every request shown — one query, not one per request.
		$photos  = self::customer_photos( wp_list_pluck( $reqs, 'id' ) );
		$t_event = AUN_SP_Install::table( 'events' );
		$ov      = AUN_SP_Requests::overall_statuses();
		$ist     = AUN_SP_Requests::item_statuses();
		$out     = array();

		foreach ( $reqs as $r ) {
			$items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t_item WHERE request_id = %d ORDER BY id ASC", $r->id ) );
			$parts = array();
			$money = 0.0; // Σ unit × qty of the lines we can actually charge for
			$open_payable = 0; // priced lines not yet handed to the courier
			foreach ( (array) $items as $it ) {
				$cat   = AUN_SP_Parts::get( $it->part_type );
				$qty   = max( 1, (int) ( $it->qty ?? 1 ) );
				$unit  = (float) $it->unit_price;
				// A part we can't supply, or that isn't going ahead, must not be billed.
				$chargeable = AUN_SP_Requests::is_chargeable_line( $it->line_status );
				if ( $chargeable ) {
					$money += $unit * $qty;
					if ( $unit > 0 && ! in_array( $it->line_status, AUN_SP_Requests::HANDED_OVER, true ) ) {
						$open_payable++;
					}
				}
				$parts[] = array(
					'chargeable' => $chargeable,
					// True for the one part whose photo we sent back, so the tracking page
					// can put the request right next to the photo it is about.
					'needs_photo' => ( 'waiting_customer' === $r->overall_status
						&& (int) ( $r->photo_item_id ?? 0 ) === (int) $it->id ),
					// The photo the customer sent for this part ('' if none) — shown as a
					// thumbnail that opens in the same lightbox as the reference photo.
					'photo'      => $photos[ (int) $r->id ][ (int) $it->id ] ?? '',
					'label'     => $it->part_label,
					'label_bn'  => ( $cat && ! empty( $cat['label_bn'] ) ) ? $cat['label_bn'] : $it->part_label,
					'qty'       => $qty,
					'status'    => $ist[ $it->line_status ] ?? $it->line_status,
					'key'       => $it->line_status,
					'eta'       => ( $it->eta && $it->eta !== '0000-00-00' ) ? date_i18n( 'j M Y', strtotime( $it->eta ) ) : '',
					'price'     => number_format( $unit, 2 ),              // unit price
					'line_total' => number_format( $unit * $qty, 2 ),      // unit × qty
					'ref_image' => ( $cat && ! empty( $cat['ref_image'] ) ) ? $cat['ref_image'] : '',
					'tracking_no'  => isset( $it->tracking_no ) ? $it->tracking_no : '',
					// Shared with the admin badge (AUN_SP_Requests::courier_url) and
					// returns '' for anything that isn't a usable consignment ID — so a
					// mangled or legacy value shows no chip at all, rather than a link
					// to a Pathao page that finds nothing.
					'tracking_url' => AUN_SP_Requests::courier_url( isset( $it->tracking_no ) ? $it->tracking_no : '' ),
				);
			}
			// Allow-list, not deny-list — see AUN_SP_Requests::PUBLIC_EVENTS for why.
			$allowed  = "'" . implode( "','", AUN_SP_Requests::PUBLIC_EVENTS ) . "'";
			$ev       = $wpdb->get_results( $wpdb->prepare(
				"SELECT type, message, new_value, created_at FROM $t_event
				 WHERE request_id = %d AND type IN ($allowed) ORDER BY id ASC LIMIT 40",
				$r->id
			) );
			$timeline = array();
			foreach ( (array) $ev as $e ) {
				// Money events are re-worded for the customer instead of showing the
				// internal note, which names the WooCommerce order and its plumbing.
				if ( 'payment' === $e->type ) {
					// No explicit language: msg() falls back to req_lang(), which reads the
					// language the calling page was rendered in — the right source here,
					// since admin-ajax runs outside TranslatePress's URL context.
					$paid   = AUN_SP_Woo::is_active() ? AUN_SP_Woo::order_for( (int) $r->id ) : null;
					$amount = $paid ? (float) $paid->get_total() : 0.0;
					$text   = $amount > 0
						? AUN_SP_I18N::msg( 'tl_payment', array( 'amount' => number_format( $amount, 2 ) ) )
						: AUN_SP_I18N::msg( 'tl_payment_plain' );
				} elseif ( 'reupload' === $e->type ) {
					// Stored as "Customer re-uploaded a photo" — written for the admin
					// list, so the customer was reading about themselves in the third
					// person, in English.
					$text = AUN_SP_I18N::msg( 'tl_photo_sent' );
				} elseif ( 'photo_request' === $e->type ) {
					// The stored message is INTERNAL: English, with the admin's own
					// dropdown label, the part name and the note quoted back. Showing it
					// raw put all of that in front of the customer, untranslated. The
					// reason KEY is on the event, so it can be re-worded properly here —
					// including for an ask that has long since been answered.
					$pr   = AUN_SP_Requests::photo_reason_text( (string) $e->new_value );
					$text = ( '' !== $pr['what'] )
						? AUN_SP_I18N::msg( 'tl_photo_ask', array( 'reason' => $pr['what'] ) )
						: AUN_SP_I18N::msg( 'tl_photo_ask_plain' );
				} elseif ( 'refund' === $e->type ) {
					$amount = (float) $r->refund_amount;
					$text   = $amount > 0
						? AUN_SP_I18N::msg( 'tl_refund', array( 'amount' => number_format( $amount, 2 ) ) )
						: AUN_SP_I18N::msg( 'tl_refund_plain' );
				} else {
					$text = $e->message;
				}
				$timeline[] = array(
					'date' => $e->created_at ? date_i18n( 'j M Y, g:i a', strtotime( $e->created_at ) ) : '',
					'text' => $text,
				);
			}

			$out[] = array(
				'ref'          => $r->ref,
				'model'        => $r->model,
				'status'       => $ov[ $r->overall_status ] ?? $r->overall_status,
				'status_key'   => $r->overall_status,
				'created'      => $r->created_at ? date_i18n( 'j M Y', strtotime( $r->created_at ) ) : '',
				'waiting'      => ( 'waiting_customer' === $r->overall_status ),
				'rejected'     => ( 'rejected' === $r->overall_status ),
				'reason'       => 'rejected' === $r->overall_status ? (string) $r->admin_note : '',
				// Money the customer owes. Shown whenever ANY part carries a price —
				// not only while a quote awaits approval, which used to mean the amount
				// (and the payment instructions) disappeared the moment they approved,
				// and never appeared at all if the admin priced the parts and skipped
				// the approval step. Approve / Decline still only appear when we are
				// actually waiting on their decision ('awaiting').
				// Total is summed from the same lines shown above, so it can never
				// disagree with them. A ৳0 request (in warranty / free) shows nothing.
				// Live WooCommerce order, only if they already chose to pay online.
				'order'        => AUN_SP_Woo::customer_summary( (int) $r->id ),
				// Whether to offer "Pay online" at all. It used to be "money > 0 and the
				// request isn't cancelled", which left the button sitting on a DELIVERED
				// request — the customer had already paid the courier in cash, and the
				// button invited them to pay a second time. Now it also requires:
				//   - the request is not finished ('closed'), and
				//   - at least one priced part has NOT yet been dispatched or delivered.
				// Cash on delivery is simply what happens when they don't take this.
				'can_pay'      => ( $money > 0 && $open_payable > 0 && AUN_SP_Woo::is_active()
					&& ! AUN_SP_Requests::is_cancelled( $r->overall_status )
					&& 'closed' !== $r->overall_status ),
				// An unanswered quote carries a deadline: the customer needs to see it
				// next to the Approve button, not only in the SMS they may have lost.
				'expires'      => ( 'quote_sent' === $r->overall_status && ! empty( $r->quote_expires_at ) )
					? date_i18n( 'j M Y', strtotime( (string) $r->quote_expires_at ) ) : '',
				'days_left'    => ( 'quote_sent' === $r->overall_status && ! empty( $r->quote_expires_at ) )
					? max( 0, (int) ceil( ( strtotime( (string) $r->quote_expires_at ) - current_time( 'timestamp' ) ) / DAY_IN_SECONDS ) ) : null,
				// Expired = they never answered (NOT declined). One tap puts it back in
				// front of us for a fresh price, which is the whole point of expiring
				// rather than rejecting.
				'expired'      => ( 'expired' === $r->overall_status ),
				// Declined = they said no. Also recoverable, because Decline is one tap
				// away from Approve on a phone and was previously irreversible.
				'declined'     => ( 'declined' === $r->overall_status ),
				// Delivery is charged on the order, so it must appear here too —
				// otherwise the block totals ৳3,400 while the Pay button says ৳3,520.
				'delivery'     => ( isset( $r->delivery_charge ) && (float) $r->delivery_charge > 0 ) ? number_format( (float) $r->delivery_charge, 2 ) : '',
				'quote'        => ( $money > 0 ) ? array(
					'total'    => number_format( $money + ( isset( $r->delivery_charge ) ? (float) $r->delivery_charge : 0 ), 2 ),
					'note'     => (string) $r->quote_note,
					'pay'      => in_array( $r->overall_status, array( 'declined', 'rejected', 'closed', 'expired' ), true ) ? '' : AUN_SP_Messages::pay_info(),
					'awaiting' => ( 'quote_sent' === $r->overall_status ),
				) : null,
				'timeline'     => $timeline,
				'parts'        => $parts,
				// Why we sent their photo back. Without this the page could only say
				// "we need a clear, correct photo" — which fixes a blurry photo and does
				// nothing at all when they photographed the wrong part.
				'photo_ask'    => ( 'waiting_customer' === $r->overall_status )
					? self::photo_ask( $r )
					: null,
				// Latest photo re-sent after we asked for a clearer one. A TARGETED
				// re-upload is filed against its part, so it is already on screen as that
				// part's thumbnail — showing it again here rendered the same image twice
				// and downloaded it twice on a phone.
				'resent_photo' => self::resent_photo( $photos[ (int) $r->id ] ?? array(), $parts ),
			);
		}

		wp_send_json_success( '' !== $token ? array( 'requests' => $out, 'token' => $token ) : array( 'requests' => $out ) );
	}

	public function ajax_reupload() {
		$this->check_nonce();
		if ( ! $this->rate_ok( 'reupload', 10 ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_rate_limited' ) ), 429 );
		}

		global $wpdb;
		$ref = strtoupper( sanitize_text_field( wp_unslash( $_POST['ref'] ?? '' ) ) );
		if ( $ref === '' || empty( $_FILES['photo']['name'] ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_ru_choose' ) ) );
		}

		$t_req = AUN_SP_Install::table( 'requests' );
		$req   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t_req WHERE ref = %s LIMIT 1", $ref ) );
		if ( ! $req ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_ru_notfound' ) ) );
		}
		// Validate the file BEFORE claiming the "waiting for a photo" state below.
		// This used to check only the size here and leave the rest to the upload step,
		// so a file the server refused (bigger than the host's upload limit, or not an
		// image) still flipped the request to "in progress" and back again — and a
		// photo that was simply too big was reported as the wrong file type.
		$err = isset( $_FILES['photo']['error'] ) ? (int) $_FILES['photo']['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_INI_SIZE === $err || UPLOAD_ERR_FORM_SIZE === $err
			|| (int) $_FILES['photo']['size'] > 15 * 1024 * 1024 ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_ru_large' ) ) );
		}
		if ( UPLOAD_ERR_OK !== $err || empty( $_FILES['photo']['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_ru_badtype' ) ) );
		}
		// Real content check (not just the file name) — same rule as the request form.
		$type = wp_check_filetype_and_ext( $_FILES['photo']['tmp_name'], $_FILES['photo']['name'],
			array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' ) );
		if ( empty( $type['ext'] ) || empty( $type['type'] ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_ru_badtype' ) ) );
		}

		// Anti-abuse: only accept a re-upload when the request is actually waiting for one,
		// and claim that state atomically. This caps the customer to ONE upload per "ask for
		// a better photo" cycle — they can't keep uploading again and again (or upload to a
		// closed/rejected request), because this very first upload flips it out of "waiting"
		// and any further call finds nothing to claim. Race-safe via the conditional UPDATE.
		// The part this photo was asked for, captured BEFORE the claim clears it.
		$target = (int) ( $req->photo_item_id ?? 0 );
		$claimed = (int) $wpdb->query( $wpdb->prepare(
			"UPDATE $t_req SET overall_status = 'in_progress', photo_reason = '', photo_note = '', photo_item_id = 0, updated_at = %s
			 WHERE id = %d AND overall_status = 'waiting_customer'",
			current_time( 'mysql' ), (int) $req->id
		) );
		if ( ! $claimed ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_ru_notwaiting' ) ) );
		}

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$allowed    = array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' );
		$dir_filter = function ( $dirs ) {
			$dirs['subdir'] = '/aun-spare-parts' . $dirs['subdir'];
			$dirs['path']   = $dirs['basedir'] . $dirs['subdir'];
			$dirs['url']    = $dirs['baseurl'] . $dirs['subdir'];
			return $dirs;
		};
		add_filter( 'upload_dir', $dir_filter );
		$moved = wp_handle_upload( $_FILES['photo'], array( 'test_form' => false, 'mimes' => $allowed ) );
		remove_filter( 'upload_dir', $dir_filter );

		if ( empty( $moved['url'] ) || ! empty( $moved['error'] ) ) {
			// Upload failed — release the claim so the customer can try again with a valid
			// file, restoring the reason with it so they still see what was wrong.
			$wpdb->update( $t_req, array(
				'overall_status' => 'waiting_customer',
				'photo_reason'   => (string) ( $req->photo_reason ?? '' ),
				'photo_note'     => (string) ( $req->photo_note ?? '' ),
				'photo_item_id'  => $target,
				'updated_at'     => current_time( 'mysql' ),
			), array( 'id' => (int) $req->id ) );
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_ru_badtype' ) ) );
		}

		// Status was already moved to "in progress" by the atomic claim above.
		$wpdb->insert( AUN_SP_Install::table( 'attachments' ), array(
			'request_id'   => (int) $req->id,
			'item_id'      => $target,
			'kind'         => 'reupload',
			'file_url'     => esc_url_raw( $moved['url'] ),
			'bytes_before' => isset( $moved['file'] ) && is_file( $moved['file'] ) ? (int) filesize( $moved['file'] ) : 0,
			'created_at'   => current_time( 'mysql' ),
		) );

		$wpdb->insert( AUN_SP_Install::table( 'events' ), array(
			'request_id' => (int) $req->id,
			'type'       => 'reupload',
			'message'    => 'Customer re-uploaded a photo',
			'by_user'    => 'customer',
			'created_at' => current_time( 'mysql' ),
		) );

		AUN_SP_Image::queue( (int) $req->id );

		$to = get_option( 'aun_sp_alert_email', get_option( 'admin_email' ) );
		if ( is_email( $to ) ) {
			wp_mail( $to, 'New photo on ' . $ref, $req->customer_name . " re-uploaded a photo for {$ref}.\n\n" . admin_url( 'admin.php?page=aun-sp&request=' . (int) $req->id ) );
		}

		wp_send_json_success( array( 'message' => AUN_SP_I18N::msg( 'srv_ru_ok' ) ) );
	}

	/** Customer approves or declines a quote from the tracking page. */
	public function ajax_approve() {
		$this->check_nonce();
		if ( ! $this->rate_ok( 'approve', 15 ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_rate_limited' ) ), 429 );
		}

		global $wpdb;
		$ref      = strtoupper( sanitize_text_field( wp_unslash( $_POST['ref'] ?? '' ) ) );
		$decision = sanitize_text_field( wp_unslash( $_POST['decision'] ?? '' ) );
		if ( $ref === '' || ! in_array( $decision, array( 'approve', 'decline' ), true ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_invalid' ) ) );
		}

		$t_req = AUN_SP_Install::table( 'requests' );
		$req   = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM $t_req WHERE ref = %s LIMIT 1", $ref ) );
		if ( ! $req ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_ru_notfound' ) ) );
		}

		// The whole decision — atomic claim, SMS, audit log, admin email — lives in
		// AUN_SP_Requests::customer_decision() so this page and the AUN Care app
		// behave identically. See that method for why the UPDATE is conditional.
		$result = AUN_SP_Requests::customer_decision( (int) $req->id, $decision, 'web' );

		if ( empty( $result['ok'] ) ) {
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}
		// Approving offers the online-payment choice straight away (no order is
		// created until they take it — otherwise the request is cash on delivery).
		wp_send_json_success( array(
			'message'  => $result['code'],
			'can_pay'  => ( 'approved' === $result['code'] && AUN_SP_Woo::is_active() ),
		) );
	}

	/**
	 * Customer chose "Pay online". Builds (or refreshes) the WooCommerce order at
	 * THIS moment — so the amount always reflects the current parts, quantities and
	 * prices — and returns its payment page. Cash on delivery needs no order, which
	 * is why nothing is created until this is called.
	 */
	public function ajax_pay() {
		$this->check_nonce();
		if ( ! $this->rate_ok( 'pay', 15 ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_rate_limited' ) ), 429 );
		}
		if ( ! AUN_SP_Woo::is_active() ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_pay_unavailable' ) ) );
		}

		global $wpdb;
		$ref = strtoupper( sanitize_text_field( wp_unslash( $_POST['ref'] ?? '' ) ) );
		if ( $ref === '' ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_invalid' ) ) );
		}
		$t_req = AUN_SP_Install::table( 'requests' );
		$req   = $wpdb->get_row( $wpdb->prepare( "SELECT id, overall_status FROM $t_req WHERE ref = %s LIMIT 1", $ref ) );
		if ( ! $req ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_ru_notfound' ) ) );
		}
		// Nothing to pay on a request we've closed off — an EXPIRED quote (the pay
		// button is hidden for it, but the customer still holds the pay link we
		// texted), a completed one, or one whose parts are all already with the
		// courier, where the money is being collected in cash on delivery. This
		// endpoint is the real gate: the button is only a hint.
		$pay_state = AUN_SP_Requests::payable_state( (int) $req->id );

		// ⚠️ THE PAID CHECK COMES FIRST, before create_order() is allowed to run.
		// It used to sit AFTER it, testing an empty pay_url — by which point
		// create_order() had already reused the settled order's shell and wiped
		// its line items to rebuild them. The guard fired, correctly, on an order
		// it had just damaged.
		if ( ! empty( $pay_state['paid'] ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_already_paid' ) ) );
		}
		if ( ! $pay_state['can_pay'] ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_pay_unavailable' ) ) );
		}

		// Paying is a stronger "yes" than pressing Approve, so a customer who goes
		// straight to payment (e.g. from the pay link we texted) approves the quote
		// implicitly — otherwise the request would stay stuck awaiting a decision
		// even after their money arrived.
		if ( 'quote_sent' === $req->overall_status ) {
			AUN_SP_Requests::customer_decision( (int) $req->id, 'approve', 'payment' );
		}

		$order_id = AUN_SP_Woo::create_order( (int) $req->id );
		if ( ! $order_id ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_pay_unavailable' ) ) );
		}
		$summary = AUN_SP_Woo::customer_summary( (int) $req->id );
		if ( empty( $summary['pay_url'] ) ) {
			// Already settled.
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_already_paid' ) ) );
		}
		wp_send_json_success( array( 'pay_url' => $summary['pay_url'], 'total' => $summary['total'] ) );
	}

	/**
	 * The re-sent photo, but only when it is not already visible somewhere else on
	 * the card. Returns '' when the same file is already a part's thumbnail.
	 */
	private static function resent_photo( $photos, $parts ) {
		$url = $photos['resent'] ?? ( $photos[0] ?? '' );
		if ( '' === $url ) {
			return '';
		}
		foreach ( (array) $parts as $p ) {
			if ( ! empty( $p['photo'] ) && $p['photo'] === $url ) {
				return '';
			}
		}
		return $url;
	}

	/**
	 * What we told the customer was wrong with their photo, in their own language.
	 *
	 * Returns null when no reason was recorded — a request put into "waiting on
	 * customer" by an older version, or by hand. The page then falls back to its
	 * original generic wording rather than showing an empty box.
	 */
	private static function photo_ask( $r ) {
		$key = (string) ( $r->photo_reason ?? '' );
		if ( '' === $key ) {
			return null;
		}
		$text = AUN_SP_Requests::photo_reason_text( $key );
		if ( '' === $text['what'] ) {
			return null;
		}
		return array(
			'what'    => $text['what'],
			'how'     => $text['how'],
			'note'    => (string) ( $r->photo_note ?? '' ),
			'item_id' => (int) ( $r->photo_item_id ?? 0 ),
		);
	}

	/**
	 * The customer's own photos, ready for display: request_id => [ item_id => url ].
	 * Key 0 holds the latest re-sent photo (re-uploads aren't tied to one part).
	 *
	 * Only URLs that resolve to a REAL file inside uploads/aun-spare-parts/ are
	 * returned. A removed file then shows no broken thumbnail, and this public page
	 * can never be made to display anything else, whatever the column holds.
	 */
	private static function customer_photos( $request_ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', (array) $request_ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$t    = AUN_SP_Install::table( 'attachments' );
		// Integers only (intval above), so they are safe to inline.
		$rows = $wpdb->get_results( "SELECT request_id, item_id, kind, file_url FROM $t WHERE request_id IN (" . implode( ',', $ids ) . ") ORDER BY id ASC" );
		$dir  = DIRECTORY_SEPARATOR . 'aun-spare-parts' . DIRECTORY_SEPARATOR;
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$path = AUN_SP_Image::url_to_path( $row->file_url );
			if ( '' === $path || false === strpos( $path, $dir ) ) {
				continue;
			}
			$url = esc_url_raw( $row->file_url );
			$rid = (int) $row->request_id;
			// Oldest first, so a later photo for the same slot wins.
			$out[ $rid ][ (int) $row->item_id ] = $url;
			// A re-upload aimed at a specific part now carries that part's item_id, so
			// it lands in the slot above and replaces the photo it was sent to correct.
			// Track it here as well, or the "new photo you sent us" confirmation would
			// only ever appear for the untargeted case.
			if ( 'reupload' === $row->kind ) {
				$out[ $rid ]['resent'] = $url;
			}
		}
		return $out;
	}

	/* --------------------------------------------------------------------- Helpers */

	/* ---- A mobile-number search: SMS code + "remembered on this phone" (0.52.0) ---- */

	/** 01XXXXXXXXX from any spelling of a Bangladeshi mobile number, or ''. */
	public static function local_phone( $raw ) {
		$d = preg_replace( '/\D+/', '', strtr( (string) $raw, array( '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9' ) ) );
		if ( 0 === strpos( $d, '880' ) ) { $d = substr( $d, 2 ); } elseif ( 10 === strlen( $d ) && '1' === $d[0] ) { $d = '0' . $d; }
		return preg_match( '/^01[3-9]\d{8}$/', $d ) ? $d : '';
	}

	/** Codes come from the AUN App API plugin; without it the search works as before. */
	private static function otp_on() {
		return class_exists( 'AUN_App_OTP' ) && function_exists( 'aun_app_api_otp_settings' );
	}

	private static function phone_token( $local ) {
		$payload = 'p|' . $local . '|' . ( time() + 30 * DAY_IN_SECONDS );
		return rtrim( strtr( base64_encode( $payload ), '+/', '-_' ), '=' ) . '.' . substr( hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) . '|aun-sp-track' ), 0, 32 );
	}

	/** True when the browser holds a live token for this number ($raw = JSON list of tokens). */
	private static function phone_remembered( $local, $raw ) {
		$list = json_decode( (string) $raw, true );
		foreach ( array_slice( is_array( $list ) ? $list : array(), 0, 8 ) as $t ) {
			if ( ! is_string( $t ) || ! preg_match( '/^([A-Za-z0-9_\-]{4,120})\.([a-f0-9]{32})$/', $t, $m ) ) { continue; }
			$payload = (string) base64_decode( strtr( $m[1], '-_', '+/' ) );
			if ( ! hash_equals( substr( hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) . '|aun-sp-track' ), 0, 32 ), $m[2] ) ) { continue; }
			$p = explode( '|', $payload );
			if ( 3 === count( $p ) && 'p' === $p[0] && $p[1] === $local && (int) $p[2] >= time() ) { return true; }
		}
		return false;
	}

	/** Always 4 digits, your own wording (Messages), plus the line a phone needs to fill the code in. */
	private static function otp_send( $local ) {
		$tpl = function ( $v ) {
			$v    = is_array( $v ) ? $v : array();
			$text = AUN_SP_Messages::sms( AUN_SP_Messages::OPT_SMS_TRACK_OTP );
			if ( false === strpos( $text, '[otp]' ) ) { $d = AUN_SP_Messages::sms_defaults(); $text = $d[ AUN_SP_Messages::OPT_SMS_TRACK_OTP ]; }
			$v['sms_template'] = $text . "\n\n@" . (string) wp_parse_url( home_url(), PHP_URL_HOST ) . ' #[otp]';
			$v['otp_length']   = 4;
			return $v;
		};
		$opt = defined( 'AUN_APP_OTP_OPTION' ) ? AUN_APP_OTP_OPTION : '';
		if ( '' !== $opt ) { add_filter( 'option_' . $opt, $tpl, 99 ); add_filter( 'default_option_' . $opt, $tpl, 99 ); }
		$r = AUN_App_OTP::request( '88' . $local, '', 'parts' );
		if ( '' !== $opt ) { remove_filter( 'option_' . $opt, $tpl, 99 ); remove_filter( 'default_option_' . $opt, $tpl, 99 ); }
		return is_array( $r ) ? $r : array( 'ok' => false, 'code' => 'failed' );
	}

	private function check_nonce() {
		if ( ! wp_verify_nonce( $_POST['_nonce'] ?? '', 'aun_sp_public' ) ) {
			// code:bad_nonce tells the JS to fetch a fresh nonce and retry — the page
			// (and its embedded nonce) may be served from a long-lived WP Rocket cache.
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_session' ), 'code' => 'bad_nonce' ), 403 );
		}
	}

	private function rate_ok( $action, $max ) {
		$ip     = aun_sp_client_ip(); // spoof-proof — see aun_sp_client_ip()
		$bucket = floor( time() / 60 );
		$key    = 'aun_sp_rl_' . $action . '_' . md5( $ip . '_' . $bucket );
		$count  = (int) get_transient( $key );
		if ( $count >= $max ) {
			return false;
		}
		set_transient( $key, $count + 1, 65 );
		return true;
	}
}

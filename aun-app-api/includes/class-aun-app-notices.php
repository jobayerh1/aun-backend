<?php
/**
 * In-app notification centre.
 *
 * Notices are either PERSONAL (user_id > 0: maintenance reminders, repair
 * decisions) or BROADCAST (user_id = 0, optionally targeted at one product
 * model: new firmware/manual/video/tip). Read/dismiss state is per user in
 * aun_app_notice_state.
 *
 * Maintenance (dust-filter) reminders mirror the ERP MaintenanceSmsService:
 * products flagged product_custom_field1 = 'MAINT_SMS' get reminders at
 * +30/+60/+90 days after purchase, same three messages. They are materialised
 * ON DEMAND per user+serial+offset (dedup_key), with created_at set to the
 * ORIGINAL due date — so a customer who installs the app two months after
 * buying immediately sees the past months' reminders in the panel.
 *
 * @package AUN_App_API
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class AUN_App_Notices {

	const FEED_WINDOW_DAYS = 180;
	const FEED_LIMIT       = 50;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'aun_app_notices';
	}

	public static function state_table() {
		global $wpdb;
		return $wpdb->prefix . 'aun_app_notice_state';
	}

	/* --------------------------------------------------------------------- *
	 * Creation
	 * --------------------------------------------------------------------- */

	/** Whether the last create() call actually inserted (vs deduped). */
	public static $last_was_new = false;

	/**
	 * Create a notice (idempotent when dedup_key is given).
	 *
	 * @param array $args user_id, model_id, type, title, title_bn, body,
	 *                    body_bn, data (array), dedup_key, created_at.
	 * @return int Notice id (existing one when deduped), 0 on failure.
	 */
	public static function create( $args ) {
		global $wpdb;
		$t = self::table();

		self::$last_was_new = false;

		$dedup = trim( (string) ( $args['dedup_key'] ?? '' ) );
		if ( '' !== $dedup ) {
			$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE dedup_key = %s", $dedup ) );
			if ( $existing ) {
				return (int) $existing;
			}
		}

		$ok = $wpdb->insert( $t, array(
			'user_id'    => (int) ( $args['user_id'] ?? 0 ),
			'model_id'   => (int) ( $args['model_id'] ?? 0 ),
			'type'       => sanitize_key( (string) ( $args['type'] ?? 'general' ) ),
			'title'      => substr( sanitize_text_field( (string) ( $args['title'] ?? '' ) ), 0, 191 ),
			'title_bn'   => substr( sanitize_text_field( (string) ( $args['title_bn'] ?? '' ) ), 0, 191 ),
			'body'       => sanitize_textarea_field( (string) ( $args['body'] ?? '' ) ),
			'body_bn'    => sanitize_textarea_field( (string) ( $args['body_bn'] ?? '' ) ),
			'data'       => wp_json_encode( (array) ( $args['data'] ?? array() ) ),
			'dedup_key'  => '' !== $dedup ? $dedup : null,
			'created_at' => (string) ( $args['created_at'] ?? current_time( 'mysql' ) ),
		) );

		self::$last_was_new = (bool) $ok;
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * The first meaningful line of an HTML block, as plain text.
	 *
	 * Handles the shapes the WordPress editor produces for a short changelog —
	 * a bullet list, a paragraph, or lines split by <br> — because the first
	 * BULLET is what an admin writes as the headline, and the raw string would
	 * put "<ul><li>" in a push notification.
	 */
	private static function first_line( $html ) {
		$html = (string) $html;
		if ( '' === trim( $html ) ) {
			return '';
		}
		// Block boundaries become newlines BEFORE tags are stripped, or every
		// bullet runs into the next one as a single sentence.
		$txt = preg_replace( '~<(?:br\s*/?|/li|/p|/h[1-6]|/div)\s*>~i', "\n", $html );
		$txt = wp_strip_all_tags( (string) $txt );
		$txt = html_entity_decode( $txt, ENT_QUOTES, 'UTF-8' );
		$txt = str_replace( "\xC2\xA0", ' ', $txt );

		foreach ( preg_split( '/\R/u', $txt ) as $line ) {
			// Drop a bullet character the admin may have typed themselves.
			$line = trim( preg_replace( '/^[\s\-\*\x{2022}]+/u', '', trim( $line ) ) );
			if ( '' !== $line ) {
				// The OS truncates anyway, but doing it here keeps the stored
				// notice body sane too.
				//
				// ⚠️ The mbstring fallback must still CUT. An earlier version
				// returned the line untouched when mb_* was unavailable, so a
				// server without the extension quietly stored a 500-character
				// body — the one case the limit exists for. Bangla is
				// multi-byte, so the byte-based fallback is generous and cuts
				// on a space to avoid splitting a character mid-sequence.
				if ( function_exists( 'mb_strlen' ) ) {
					return mb_strlen( $line ) > 120
						? rtrim( mb_substr( $line, 0, 117 ) ) . '...'
						: $line;
				}
				if ( strlen( $line ) > 360 ) {
					$cut = substr( $line, 0, 357 );
					$sp  = strrpos( $cut, ' ' );
					return rtrim( false !== $sp && $sp > 200 ? substr( $cut, 0, $sp ) : $cut ) . '...';
				}
				return $line;
			}
		}
		return '';
	}

	/**
	 * Broadcast notice when new content is published for a model.
	 *
	 * @param int    $content_id Content row id.
	 * @param string $type       firmware|manual|video|tip.
	 * @param int    $model_id   0 = all models.
	 * @param string $title      Content title.
	 * @param string $model_name Resolved model name ('' when all models).
	 * @param string $changelog  Firmware "what's new" HTML, for the body.
	 * @param string $title_bn   Bangla title (1.124.0), '' = the English one for both.
	 */
	public static function content_published( $content_id, $type, $model_id, $title, $model_name, $changelog = '', $title_bn = '' ) {
		$labels = array(
			'firmware' => array( 'New firmware update', 'নতুন ফার্মওয়্যার আপডেট' ),
			'manual'   => array( 'New user manual', 'নতুন ইউজার ম্যানুয়াল' ),
			'video'    => array( 'New video guide', 'নতুন ভিডিও গাইড' ),
			'tip'      => array( 'New tip for you', 'আপনার জন্য নতুন টিপস' ),
		);
		$label = $labels[ $type ] ?? array( 'New in the app', 'অ্যাপে নতুন' );

		$suffix    = '' !== $model_name ? ' — ' . $model_name : '';
		$suffix_bn = '' !== $model_name ? ' — ' . $model_name : '';

		// A title is a name; the changelog is a REASON. "New firmware update"
		// over "A45 Pro firmware 2.1.0" tells the customer only that a number
		// changed — "Fixes no sound over HDMI on some TVs" is what makes
		// someone go and install it. First line only: a notification is a
		// headline, and the full list is one tap away.
		$body    = self::first_line( $changelog );
		$body_bn = $body;
		if ( '' === $body ) {
			$body    = (string) $title;
			$body_bn = '' !== trim( (string) $title_bn ) ? (string) $title_bn : $body;
		}

		$id = self::create( array(
			'user_id'   => 0,
			'model_id'  => (int) $model_id,
			'type'      => $type,
			'title'     => $label[0] . $suffix,
			'title_bn'  => $label[1] . $suffix_bn,
			'body'      => $body,
			'body_bn'   => $body_bn,
			'data'      => array( 'content_id' => (int) $content_id, 'content_type' => $type, 'model_id' => (int) $model_id ),
			'dedup_key' => 'content:' . (int) $content_id,
		) );

		// Push to the owners of this model only (all app users for model 0).
		if ( $id && self::$last_was_new && AUN_App_Push::configured() ) {
			AUN_App_Push::push_to_users(
				AUN_App_Warranty::available()
					? AUN_App_Warranty::user_ids_for_model( (int) $model_id )
					: array(),
				array(
					'title'    => $label[0] . $suffix,
					'title_bn' => $label[1] . $suffix_bn,
					'body'     => $body,
					'body_bn'  => $body,
				),
				// content_id + model_id let a tap on the notification open the
				// actual firmware/manual/video/tip screen in the app.
				array(
					'notice_id'  => $id,
					'type'       => $type,
					'content_id' => (int) $content_id,
					'model_id'   => (int) $model_id,
				)
			);
		}
	}

	/**
	 * Personal notice when a repair request is approved or rejected.
	 *
	 * @param int    $user_id  Customer.
	 * @param string $ref      RP- reference.
	 * @param bool   $approved Approved (vs rejected).
	 * @param string $note     Admin note.
	 */
	public static function repair_decision( $user_id, $ref, $approved, $note = '' ) {
		if ( $user_id < 1 ) {
			return;
		}
		$title    = $approved
			? "Repair $ref approved — please send the projector"
			: "Repair $ref could not be accepted";
		$title_bn = $approved
			? "মেরামত $ref অনুমোদিত — প্রজেক্টরটি পাঠান"
			: "মেরামত $ref গ্রহণ করা যায়নি";

		$id = self::create( array(
			'user_id'   => (int) $user_id,
			'type'      => 'repair',
			'title'     => $title,
			'title_bn'  => $title_bn,
			'body'      => (string) $note,
			'body_bn'   => (string) $note,
			'data'      => array( 'ref' => (string) $ref ),
			'dedup_key' => 'repair:' . $ref . ':' . ( $approved ? 'approved' : 'rejected' ),
		) );

		if ( $id && self::$last_was_new && AUN_App_Push::configured() ) {
			AUN_App_Push::push_to_users(
				array( (int) $user_id ),
				array(
					'title'    => $title,
					'title_bn' => $title_bn,
					'body'     => (string) $note,
					'body_bn'  => (string) $note,
				),
				array( 'notice_id' => $id, 'type' => 'repair', 'ref' => (string) $ref )
			);
		}
	}

	/**
	 * Personal notice + push when the ERP repair status changes (e.g. Received →
	 * Under Repair → Ready → Delivered). The status label comes straight from the
	 * ERP (the business's own wording); we show it in both languages. Deduped per
	 * (ref, status) so the same status never notifies twice.
	 *
	 * @param int    $user_id Customer.
	 * @param string $ref     RP- reference.
	 * @param string $status  ERP status label.
	 */
	public static function repair_status_changed( $user_id, $ref, $status ) {
		$user_id = (int) $user_id;
		$status  = trim( (string) $status );
		if ( $user_id < 1 || '' === $status ) {
			return;
		}
		$title    = "Repair update — $ref";
		$title_bn = "মেরামত আপডেট — $ref";

		$id = self::create( array(
			'user_id'   => $user_id,
			'type'      => 'repair',
			'title'     => $title,
			'title_bn'  => $title_bn,
			'body'      => 'Status: ' . $status,
			'body_bn'   => 'স্ট্যাটাস: ' . $status,
			'data'      => array( 'ref' => (string) $ref ),
			// One notice per distinct status for this repair.
			'dedup_key' => 'repair_status:' . $ref . ':' . md5( strtolower( $status ) ),
		) );

		if ( $id && self::$last_was_new && AUN_App_Push::configured() ) {
			AUN_App_Push::push_to_users(
				array( $user_id ),
				array(
					'title'    => $title,
					'title_bn' => $title_bn,
					'body'     => 'Status: ' . $status,
					'body_bn'  => 'স্ট্যাটাস: ' . $status,
				),
				array( 'notice_id' => $id, 'type' => 'repair', 'ref' => (string) $ref )
			);
		}
	}

	/**
	 * Personal notice + push the moment a repair request is matched to its
	 * UltimatePOS job sheet — i.e. the projector physically arrived and the
	 * service centre booked it in.
	 *
	 * This is separate from repair_status_changed() on purpose. The status poll
	 * deliberately treats its first observation of a job sheet as a silent
	 * baseline (so it doesn't announce a status the customer has already been
	 * looking at), which meant the arrival itself — the one moment a customer
	 * who has posted their projector actually wants confirmed — was never
	 * announced at all. Deduped per ref, so it can only ever fire once.
	 *
	 * @param int    $user_id      Customer.
	 * @param string $ref          RP- reference.
	 * @param string $job_sheet_no ERP job sheet number.
	 * @param string $status       ERP status label at booking-in time.
	 */
	public static function repair_received( $user_id, $ref, $job_sheet_no, $status ) {
		$user_id = (int) $user_id;
		$ref     = (string) $ref;
		if ( $user_id < 1 || '' === $ref ) {
			return;
		}

		$title    = "We have received your projector — $ref";
		$title_bn = "আপনার প্রজেক্টর আমরা পেয়েছি — $ref";
		$body     = 'Job sheet ' . $job_sheet_no . ' is open. Status: ' . $status . '. We will keep you posted here.';
		$body_bn  = 'জব শিট ' . $job_sheet_no . ' খোলা হয়েছে। স্ট্যাটাস: ' . $status . '। আমরা এখানেই আপডেট জানাব।';

		$id = self::create( array(
			'user_id'   => $user_id,
			'type'      => 'repair',
			'title'     => $title,
			'title_bn'  => $title_bn,
			'body'      => $body,
			'body_bn'   => $body_bn,
			'data'      => array( 'ref' => $ref, 'job_sheet_no' => (string) $job_sheet_no ),
			'dedup_key' => 'repair_received:' . $ref,
		) );

		if ( $id && self::$last_was_new && class_exists( 'AUN_App_Push' ) && AUN_App_Push::configured() ) {
			AUN_App_Push::push_to_users(
				array( $user_id ),
				array(
					'title'    => $title,
					'title_bn' => $title_bn,
					'body'     => $body,
					'body_bn'  => $body_bn,
				),
				array( 'notice_id' => $id, 'type' => 'repair', 'ref' => $ref )
			);
		}
	}

	/**
	 * Personal notice + push when the service team sends a repair QUOTATION (the ERP job sheet's
	 * "Parts needed & quotation"). The ERP texts the website link; this is the tap that opens the
	 * quotation in the app, where the customer can approve or decline it.
	 *
	 * One per quotation (a second quotation on the same job sheet is a new question). Sent only
	 * while it is still waiting: see AUN_App_Repair_Quotes::notify_waiting().
	 *
	 * @param int    $user_id  Customer.
	 * @param string $ref      What the app opens the repair by (RP- ref or the job sheet number).
	 * @param string $job_no   Job sheet number.
	 * @param int    $quote_id ERP quotation id.
	 * @param float  $total    Quotation total.
	 */
	public static function repair_quote_sent( $user_id, $ref, $job_no, $quote_id, $total ) {
		$user_id = (int) $user_id;
		$ref     = (string) $ref;
		if ( $user_id < 1 || '' === $ref || (int) $quote_id < 1 ) {
			return;
		}
		$amount   = round( (float) $total, 2 );
		$money    = '৳' . number_format( $amount, floor( $amount ) == $amount ? 0 : 2 );
		$title    = 'Repair quotation ready — ' . $job_no;
		$title_bn = 'মেরামতের কোটেশন প্রস্তুত — ' . $job_no;
		$body     = 'Total ' . $money . '. Open it to see the parts and approve or decline the repair here in the app.';
		$body_bn  = 'মোট ' . $money . '। পার্টসের তালিকা দেখে এখানেই অ্যাপে মেরামতের অনুমোদন দিন বা বাতিল করুন।';

		$id = self::create( array(
			'user_id'   => $user_id,
			'type'      => 'repair',
			'title'     => $title,
			'title_bn'  => $title_bn,
			'body'      => $body,
			'body_bn'   => $body_bn,
			'data'      => array( 'ref' => $ref, 'job_sheet_no' => (string) $job_no, 'quote_id' => (int) $quote_id ),
			'dedup_key' => 'repair_quote:' . $user_id . ':' . $job_no . ':' . (int) $quote_id,
		) );

		if ( $id && self::$last_was_new && class_exists( 'AUN_App_Push' ) && AUN_App_Push::configured() ) {
			AUN_App_Push::push_to_users(
				array( $user_id ),
				array(
					'title'    => $title,
					'title_bn' => $title_bn,
					'body'     => $body,
					'body_bn'  => $body_bn,
				),
				array( 'notice_id' => $id, 'type' => 'repair', 'ref' => $ref )
			);
		}
	}

	/**
	 * Personal notice + push when a spare-parts request changes status.
	 *
	 * The spare-parts plugin only ever talked to the customer by SMS, so the app
	 * showed a new quote silently — no notification at all. This mirrors the
	 * repair flow: one notice per (ref, status), so the same status never
	 * notifies twice no matter how often we sync.
	 *
	 * 'quote_sent' is the one that MATTERS: it is the only status the customer
	 * has to answer, and its body tells them they can answer right in the app.
	 *
	 * @param int    $user_id     Customer.
	 * @param string $ref         SP- reference.
	 * @param string $status_key  Machine status (quote_sent, approved, …).
	 * @param string $label       Human status label from the plugin.
	 * @param float  $quote_total Quote total, for the quote_sent wording.
	 * @param string $round       Distinguishes one quote round from the next — see
	 *                            the dedup note below. Pass the row's `quoted_at`.
	 */
	public static function parts_status_changed( $user_id, $ref, $status_key, $label, $quote_total = 0, $round = '', $photo_reason = '' ) {
		$user_id = (int) $user_id;
		$ref     = (string) $ref;
		if ( $user_id < 1 || '' === $ref || '' === $status_key ) {
			return;
		}

		// Why the photo came back, in both languages (spare parts 0.45.0).
		// "Please send a clearer photo" is exactly the message the reason codes
		// exist to replace: it fixes a blurry photo and does nothing whatever
		// when the customer photographed the wrong part — they send the same
		// part again, sharper. If we know, we say.
		$why_en = '';
		$why_bn = '';
		if ( '' !== (string) $photo_reason && method_exists( 'AUN_SP_Requests', 'photo_reason_text' ) ) {
			$why_en = (string) AUN_SP_Requests::photo_reason_text( (string) $photo_reason, 'en' )['what'];
			$why_bn = (string) AUN_SP_Requests::photo_reason_text( (string) $photo_reason, 'bn' )['what'];
		}

		// Statuses worth interrupting someone for. Internal churn (submitted,
		// in_progress) is visible in the app but never pushed — a notification
		// per bookkeeping step is how people learn to ignore your app.
		$total = number_format_i18n( (float) $quote_total, 0 );
		$copy  = array(
			'quote_sent'       => array(
				"Quote ready for $ref — ৳$total",
				"$ref-এর কোটেশন প্রস্তুত — ৳$total",
				'Tap to approve or decline right here in the app.',
				'অ্যাপ থেকেই অনুমোদন বা বাতিল করতে ট্যাপ করুন।',
			),
			'approved'          => array(
				"Approved — sourcing parts for $ref",
				"অনুমোদিত — $ref-এর পার্টস সংগ্রহ চলছে",
				'We have started sourcing your parts.',
				'আমরা আপনার পার্টস সংগ্রহ শুরু করেছি।',
			),
			'waiting_customer' => array(
				"We need one more photo for $ref",
				"$ref-এর জন্য আরেকটি ছবি প্রয়োজন",
				'' !== $why_en ? $why_en . ' Tap to send a new one.' : 'Open the request to send a new photo.',
				'' !== $why_bn ? $why_bn . ' নতুন ছবি পাঠাতে ট্যাপ করুন।' : 'নতুন ছবি পাঠাতে অনুরোধটি খুলুন।',
			),
			'ready'            => array(
				"Your parts for $ref are ready",
				"$ref-এর পার্টস প্রস্তুত",
				'They are ready to dispatch.',
				'পাঠানোর জন্য প্রস্তুত।',
			),
			'closed'           => array(
				"$ref completed",
				"$ref সম্পন্ন",
				'Thank you for choosing AUN Care.',
				'AUN Care বেছে নেওয়ার জন্য ধন্যবাদ।',
			),
			'rejected'         => array(
				"$ref could not be accepted",
				"$ref গ্রহণ করা যায়নি",
				(string) $label,
				(string) $label,
			),
			// Expiry is NOT a rejection and must never be worded like one: the
			// customer did nothing wrong, nothing was ordered, and one tap gets
			// them a fresh price. Saying "nothing was ordered" is the whole
			// point — the usual reason a quote goes quiet is someone believing
			// that asking for the part already ordered it.
			'expired'          => array(
				"Quote for $ref has expired",
				"$ref-এর কোটেশনের মেয়াদ শেষ",
				'We did not hear back, so nothing was ordered. Tap if you still want the part.',
				'উত্তর না পাওয়ায় কিছু অর্ডার করা হয়নি। পার্টটি এখনও প্রয়োজন হলে ট্যাপ করুন।',
			),
			// Yes, they did this themselves — and that is exactly why it is
			// worth a notice. Decline is one tap on a phone, and a mis-tap is
			// otherwise completely silent: no receipt, no way back, a request
			// quietly dead. This is their record that it happened and their
			// route to undo it. (Spare parts 0.32.0 texts them for the same
			// reason.) Deduped per status, so declining in the app shows this
			// once and never nags.
			'declined'         => array(
				"$ref cancelled as you asked",
				"$ref আপনার অনুরোধে বাতিল করা হয়েছে",
				'Nothing was ordered and nothing is owed. Changed your mind? Tap to ask for a new quote.',
				'কিছু অর্ডার করা হয়নি, কোনো টাকাও বাকি নেই। মত পরিবর্তন হলে নতুন কোটেশন চাইতে ট্যাপ করুন।',
			),
		);

		if ( ! isset( $copy[ $status_key ] ) ) {
			return;
		}
		list( $title, $title_bn, $body, $body_bn ) = $copy[ $status_key ];

		$id = self::create( array(
			'user_id'   => $user_id,
			'type'      => 'parts',
			'title'     => $title,
			'title_bn'  => $title_bn,
			'body'      => $body,
			'body_bn'   => $body_bn,
			'data'      => array( 'ref' => $ref, 'status' => (string) $status_key ),
			// One notice per distinct status for this request.
			//
			// ⚠️ `$round` is why a SECOND quote still notifies. Spare parts 0.31.0
			// can send a request round the quote loop more than once (expired →
			// the customer taps "I still want this part" → a fresh quote), and
			// without the round in this key the new quote would collide with the
			// old notice and be dropped in silence — the one status the customer
			// has to answer, arriving as nothing at all.
			//
			// ⚠️ ASKING FOR A PHOTO REPEATS THE SAME WAY, and used to hit the same
			// wall: ask → they send another wrong photo → ask again → the SMS
			// went out and the app said NOTHING, because (ref, waiting_customer)
			// had already been used. The caller passes the ask's own event id, so
			// every ask is its own notice. Statuses that genuinely happen once
			// per request still pass ''.
			'dedup_key' => 'parts_status:' . $ref . ':' . $status_key
				. ( '' !== (string) $round ? ':' . md5( (string) $round ) : '' ),
		) );

		if ( $id && self::$last_was_new && class_exists( 'AUN_App_Push' ) && AUN_App_Push::configured() ) {
			AUN_App_Push::push_to_users(
				array( $user_id ),
				array(
					'title'    => $title,
					'title_bn' => $title_bn,
					'body'     => $body,
					'body_bn'  => $body_bn,
				),
				array( 'notice_id' => $id, 'type' => 'parts', 'ref' => $ref )
			);
		}
	}

	/**
	 * The app's half of the spare-parts quote chase (spare parts 0.31.0).
	 *
	 * The plugin texts an unanswered quote on day N and again the day before it
	 * lapses. An app customer would otherwise get the SMS and nothing in the
	 * place where they can actually answer with one tap — so each nudge is
	 * mirrored here as a notice + push.
	 *
	 * Two things this deliberately does NOT do:
	 *  - It does not invent a third nudge. The SMS ladder is two, and the app
	 *    matching it exactly is what keeps "three touches then stop" true. A
	 *    push that arrives on a day the SMS does not would be a fourth chase
	 *    wearing a different hat.
	 *  - It never repeats. Deduped on (ref, quote round, which nudge), so a
	 *    cron re-run, a manual "run now" or a re-sync cannot re-push a reminder
	 *    the customer already dismissed.
	 *
	 * @param int    $user_id Customer.
	 * @param string $ref     SP- reference.
	 * @param int    $which   1 = first nudge, 2 = final one before expiry.
	 * @param float  $total   Quote total.
	 * @param string $expires Human date the quote lapses ('' when it never does).
	 * @param string $round   The row's `quoted_at` — see parts_status_changed().
	 */
	public static function parts_quote_reminder( $user_id, $ref, $which, $total = 0, $expires = '', $round = '' ) {
		$user_id = (int) $user_id;
		$ref     = (string) $ref;
		$which   = ( 2 === (int) $which ) ? 2 : 1;
		if ( $user_id < 1 || '' === $ref ) {
			return;
		}

		$amt = number_format_i18n( (float) $total, 0 );

		if ( 2 === $which ) {
			$title    = "Last day to answer — $ref";
			$title_bn = "উত্তর দেওয়ার শেষ দিন — $ref";
			// The deadline is the reason this one is urgent, so it goes in the
			// body when we have it; without it the sentence still stands alone.
			$body    = '' !== $expires
				? "Your ৳$amt quote expires on $expires and your part has not been ordered. Tap to approve."
				: "Your ৳$amt quote is still unanswered and your part has not been ordered. Tap to approve.";
			$body_bn = '' !== $expires
				? "৳$amt-এর কোটেশনের মেয়াদ $expires তারিখে শেষ হবে, আপনার পার্টটি এখনও অর্ডার করা হয়নি। অনুমোদন করতে ট্যাপ করুন।"
				: "৳$amt-এর কোটেশনের উত্তর এখনও পাইনি, আপনার পার্টটি অর্ডার করা হয়নি। অনুমোদন করতে ট্যাপ করুন।";
		} else {
			$title    = "Your quote for $ref is waiting";
			$title_bn = "$ref-এর কোটেশন অপেক্ষা করছে";
			$body     = "We have NOT ordered your part yet — we start only once you approve the ৳$amt quote.";
			$body_bn  = "আমরা এখনও আপনার পার্টটি অর্ডার করিনি — ৳$amt কোটেশন অনুমোদন করলেই আমরা শুরু করব।";
		}

		$id = self::create( array(
			'user_id'   => $user_id,
			'type'      => 'parts',
			'title'     => $title,
			'title_bn'  => $title_bn,
			'body'      => $body,
			'body_bn'   => $body_bn,
			'data'      => array( 'ref' => $ref, 'status' => 'quote_sent', 'reminder' => $which ),
			'dedup_key' => 'parts_remind:' . $ref . ':' . $which
				. ( '' !== (string) $round ? ':' . md5( (string) $round ) : '' ),
		) );

		if ( $id && self::$last_was_new && class_exists( 'AUN_App_Push' ) && AUN_App_Push::configured() ) {
			AUN_App_Push::push_to_users(
				array( $user_id ),
				array(
					'title'    => $title,
					'title_bn' => $title_bn,
					'body'     => $body,
					'body_bn'  => $body_bn,
				),
				array( 'notice_id' => $id, 'type' => 'parts', 'ref' => $ref )
			);
		}
	}

	/* --------------------------------------------------------------------- *
	 * Maintenance (dust-filter) reminders — mirrors MaintenanceSmsService
	 * --------------------------------------------------------------------- */

	/**
	 * Same three messages the ERP sends by SMS (EN), with Bangla companions.
	 *
	 * @return array<int,array{title:string,title_bn:string,body:string,body_bn:string}>
	 */
	public static function maintenance_messages() {
		/*
		 * App copy, NOT the SMS copy.
		 *
		 * The SMS versions are written for a 160-character billed message with
		 * no formatting and no way to act on them, so they have to compress
		 * everything into one dense sentence. In the app the customer has room
		 * to read, a "Mark as done" button, and their own projector on file —
		 * so the message can do what the SMS cannot: say plainly WHAT to do,
		 * WHY, and (by month three) what it costs them not to.
		 *
		 * The three-step escalation is kept deliberately, because it matches
		 * the real risk curve: months one and two are education, month three
		 * is the warranty consequence. The last one states that consequence
		 * without threatening — a customer who feels punished stops reading,
		 * and this is the message that most needs to land.
		 */
		return array(
			30 => array(
				'title'    => 'Time to clean your dust filter',
				'title_bn' => 'ডাস্ট ফিল্টার পরিষ্কার করার সময়',
				'body'     => "Your projector has been with you a month now. Its dust filter pulls in air to keep the lamp cool, and in Bangladesh's dust that filter fills up faster than most people expect.\n\nFive minutes, once a month, is all it takes. Tap “Show me where it is” below and the app will show you exactly where the filter sits on your model, and how to clean it.",
				'body_bn'  => "এক মাস হলো আপনি প্রজেক্টরটি ব্যবহার করছেন। ল্যাম্প ঠান্ডা রাখতে ডাস্ট ফিল্টার বাতাস টেনে নেয়, আর বাংলাদেশের ধুলায় এই ফিল্টার অনেকের ধারণার চেয়ে দ্রুত ভরে যায়।\n\nমাসে একবার, মাত্র পাঁচ মিনিট। নিচের “কোথায় আছে দেখান” বাটনে চাপ দিন — আপনার মডেলে ফিল্টারটি ঠিক কোথায় আছে এবং কীভাবে পরিষ্কার করবেন, অ্যাপ দেখিয়ে দেবে।",
			),
			60 => array(
				'title'    => 'Second reminder: check the dust filter',
				'title_bn' => 'দ্বিতীয় রিমাইন্ডার: ডাস্ট ফিল্টার দেখুন',
				'body'     => "A blocked filter is the most common reason a projector starts to struggle. As dust builds up, airflow drops and heat stays inside — you may notice the fan running louder, the picture dimming, or the projector shutting itself off mid-film.\n\nAll of that is avoidable. Clean the filter today and your projector keeps running as it did on day one. If you have not found the filter yet, tap “Show me where it is” below.",
				'body_bn'  => "ফিল্টার বন্ধ হয়ে যাওয়াই প্রজেক্টরে সমস্যা শুরুর সবচেয়ে সাধারণ কারণ। ধুলা জমলে বাতাস চলাচল কমে যায় ও ভেতরে তাপ আটকে থাকে — ফ্যানের শব্দ বাড়তে পারে, ছবি কম উজ্জ্বল হতে পারে, এমনকি চলতে চলতে প্রজেক্টর বন্ধ হয়ে যেতে পারে।\n\nএগুলো সহজেই এড়ানো যায়। আজই ফিল্টার পরিষ্কার করুন, প্রজেক্টর প্রথম দিনের মতোই চলবে। ফিল্টারটি এখনো খুঁজে না পেলে নিচের “কোথায় আছে দেখান” বাটনে চাপ দিন।",
			),
			90 => array(
				'title'    => 'Important: dust damage is not covered by warranty',
				'title_bn' => 'গুরুত্বপূর্ণ: ধুলাজনিত ক্ষতি ওয়ারেন্টিতে নেই',
				'body'     => "We want to be straight with you about one thing, because it is the repair we see most often.\n\nYour warranty covers manufacturing faults. It does not cover heat damage caused by a filter that was never cleaned — that is true of every projector brand, not just ours, because the damage comes from use rather than a defect. A burnt-out light engine is an expensive repair, and an entirely preventable one.\n\nPlease clean the filter this week, and keep doing it monthly. Tap “Show me where it is” below for your model — and if your projector does not match the picture, message us and we will send you the right one.",
				'body_bn'  => "একটি বিষয় আপনাকে স্পষ্ট করে জানাতে চাই, কারণ এই মেরামতটিই আমরা সবচেয়ে বেশি পাই।\n\nআপনার ওয়ারেন্টি উৎপাদনজনিত ত্রুটি কভার করে। কিন্তু ফিল্টার পরিষ্কার না করার কারণে অতিরিক্ত গরমে হওয়া ক্ষতি কভার করে না — এটি শুধু আমাদের নয়, সব ব্র্যান্ডের ক্ষেত্রেই প্রযোজ্য, কারণ এই ক্ষতি ত্রুটি নয় বরং ব্যবহারের ফল। লাইট ইঞ্জিন পুড়ে গেলে মেরামত ব্যয়বহুল, অথচ এটি পুরোপুরি প্রতিরোধযোগ্য।\n\nএই সপ্তাহেই ফিল্টার পরিষ্কার করুন এবং প্রতি মাসে করতে থাকুন। নিচের “কোথায় আছে দেখান” বাটনে চাপ দিলে আপনার মডেলের নির্দেশনা দেখতে পাবেন — ছবির সঙ্গে আপনার প্রজেক্টর না মিললে আমাদের মেসেজ দিন, আমরা সঠিক ছবি পাঠিয়ে দেব।",
			),
		);
	}

	/**
	 * The VENT programme — projectors with no dust filter (U002 family).
	 *
	 * Mirrors the ERP's MAINT_VENT SMS at 180 and 360 days, in the app's longer
	 * voice. Same relationship the filter messages have to their SMS: the text
	 * is not a copy, because here there is room to explain and a button to act.
	 *
	 * ⚠️ Two reminders in a year, not three in ninety days. There is no filter
	 * filling up, so a monthly nag would teach people to dismiss it. Six-monthly
	 * is roughly the rate at which an intake grille in this dust actually needs
	 * attention.
	 *
	 * ⚠️ The first message AGREES with what the customer was sold. They bought a
	 * projector advertised as dustproof, and it is — the optical engine is
	 * sealed and no dust reaches the panel. Telling them "your projector gets
	 * dusty" contradicts the box and invites an argument; telling them "the
	 * inside is sealed, the vents are not" is both true and useful.
	 *
	 * @return array<int,array{title:string,title_bn:string,body:string,body_bn:string}>
	 */
	public static function vent_messages() {
		return array(
			180 => array(
				'title'    => 'Time to clean your projector vents',
				'title_bn' => 'প্রজেক্টরের ভেন্ট পরিষ্কার করার সময়',
				'body'     => "Your projector has been with you six months. It has no dust filter to clean — the optical engine is sealed, which is why dust never reaches the picture.\n\nThe air vents are a different matter. They pull air across the lamp to keep it cool, and in Bangladesh's dust they slowly clog. Brush them clean from the outside and your projector keeps breathing.",
				'body_bn'  => "ছয় মাস হলো আপনি প্রজেক্টরটি ব্যবহার করছেন। এতে পরিষ্কার করার মতো কোনো ডাস্ট ফিল্টার নেই — ভেতরের অপটিক্যাল অংশ সিল করা, তাই ছবিতে কখনো ধুলা পড়ে না।\n\nকিন্তু বাতাস চলাচলের ভেন্টগুলো আলাদা বিষয়। ল্যাম্প ঠান্ডা রাখতে এগুলো বাতাস টেনে নেয়, আর বাংলাদেশের ধুলায় ধীরে ধীরে বন্ধ হয়ে আসে। বাইরে থেকে ব্রাশ দিয়ে পরিষ্কার করে দিলেই প্রজেক্টর ঠিকমতো শ্বাস নিতে পারবে।",
			),
			360 => array(
				'title'    => 'Important: blocked vents can burn out the display',
				'title_bn' => 'গুরুত্বপূর্ণ: ভেন্ট বন্ধ হলে ডিসপ্লে পুড়ে যেতে পারে',
				'body'     => "Your projector has been with you a year now.\n\nThere is still nothing to take out and wash — the optical engine is sealed. But the vents that keep the lamp cool have been drawing room air the whole time, and dust builds up in them.\n\nThis is the part worth taking seriously. Once the vents block, the projector cannot get rid of its own heat. The fan works harder, the picture dims, and if it keeps running that way the display can burn out for good. That is a major repair, and it comes on slowly enough that most people never notice until it is too late.\n\nFive minutes with a soft brush, twice a year, prevents all of it. This is the second of the two.",
				'body_bn'  => "এক বছর হলো আপনি প্রজেক্টরটি ব্যবহার করছেন।\n\nএখনও খুলে ধোয়ার মতো কিছু নেই — ভেতরের অপটিক্যাল অংশ সিল করা। কিন্তু ল্যাম্প ঠান্ডা রাখার ভেন্টগুলো সারা বছর ঘরের বাতাস টেনেছে, আর তাতে ধুলা জমেছে।\n\nএই বিষয়টি গুরুত্ব দিয়ে দেখা দরকার। ভেন্ট বন্ধ হয়ে গেলে প্রজেক্টর নিজের তাপ বের করতে পারে না। ফ্যানকে বেশি চাপ নিতে হয়, ছবি কম উজ্জ্বল হয়, আর এভাবে চলতে থাকলে ডিসপ্লে পুরোপুরি পুড়ে যেতে পারে। এটি একটি বড় মেরামত, আর সমস্যাটি এত ধীরে বাড়ে যে বেশিরভাগ মানুষ দেরি হয়ে যাওয়ার আগে বুঝতেই পারেন না।\n\nবছরে দুইবার, নরম ব্রাশ দিয়ে পাঁচ মিনিট — এতেই পুরো ঝুঁকিটা এড়ানো যায়। এটি সেই দুইবারের দ্বিতীয়বার।",
			),
		);
	}

	/**
	 * Materialise due maintenance reminders for one user's devices.
	 * created_at = the original due date (purchase + offset, 10:00) so late
	 * app installers still see the earlier months' reminders. Throttled to
	 * once per 6 h per user; force with $force (tests, first login).
	 *
	 * @param int    $user_id   User id.
	 * @param string $canonical Phone 8801XXXXXXXXX.
	 * @param bool   $force     Skip the 6-h throttle.
	 * @param bool   $push      Also push each NEWLY created reminder. The
	 *                          in-app feed path leaves this false (the customer
	 *                          is already inside the app); the daily cron sets
	 *                          it so due reminders arrive as real push.
	 */
	public static function materialize_maintenance( $user_id, $canonical, $force = false, $push = false ) {
		if ( $user_id < 1
			|| ! class_exists( 'AUN_App_Warranty' )
			|| ! AUN_App_Warranty::available()
			|| ! AUN_App_ERP::configured() ) {
			return;
		}

		$throttle = 'aun_app_maint_chk_' . (int) $user_id;
		if ( ! $force && get_transient( $throttle ) ) {
			return;
		}
		set_transient( $throttle, 1, 6 * HOUR_IN_SECONDS );

		$now_ts = current_time( 'timestamp' );

		foreach ( (array) AUN_App_Warranty::get_devices( $canonical, $user_id ) as $device ) {
			$serial = (string) ( $device['serial'] ?? '' );
			if ( '' === $serial ) {
				continue;
			}

			// Same eligibility rule as the ERP SMS service — and the same
			// PROGRAMME. A projector with a cleanable filter and one with none
			// need different advice on a different rhythm, and the ERP's
			// product marker is the single place that decides which.
			$sale = AUN_App_ERP::lookup_serial( $serial );
			if ( ! is_array( $sale ) ) {
				continue;
			}

			// ⭐ 1.121.0: the ERP runs the care course (one calendar per owner, SMS and app
			// alike). The app shows each message once the ERP has sent it, never on its own.
			if ( array_key_exists( 'care', $sale ) ) {
				self::materialize_from_care( (int) $user_id, (string) $canonical, (array) $device, $sale['care'], $now_ts, $push );
				continue;
			}

			$programme = (string) ( $sale['maintenance_type'] ?? '' );
			if ( '' === $programme && ! empty( $sale['maintenance'] ) ) {
				$programme = 'filter'; // ERP older than maintenance_type.
			}

			if ( 'vent' === $programme ) {
				$messages = self::vent_messages();
			} elseif ( 'filter' === $programme ) {
				$messages = self::maintenance_messages();
			} else {
				continue; // Not enrolled in either programme.
			}

			// ⚠️ An admin kill switch, no longer the programme selector.
			//
			// AUN App → Dust filters can still silence a model outright, which
			// stays useful for an accessory or a one-off. But WHICH programme a
			// projector belongs to is now the ERP's product marker, not a
			// WordPress setting — two places deciding the same thing is two
			// places to disagree, and the ERP is the one the SMS already obeys.
			$model_name = (string) ( $device['model'] ?? '' );
			if ( 'filter' === $programme
				&& class_exists( 'AUN_App_Filters' )
				&& ! AUN_App_Filters::reminders_enabled_for( (array) $device ) ) {
				continue;
			}

			$start = (string) ( $device['purchase_date'] ?? '' );
			if ( '' === $start && ! empty( $device['warranty']['start'] ) ) {
				$start = (string) $device['warranty']['start'];
			}
			if ( '' === $start ) {
				continue;
			}

			foreach ( $messages as $offset => $msg ) {
				$due_ts = strtotime( $start . " +{$offset} days" );
				if ( false === $due_ts || $due_ts > $now_ts ) {
					continue; // not due yet
				}
				$id = self::create( array(
					'user_id'    => (int) $user_id,
					'type'       => 'maintenance',
					'title'      => $msg['title'],
					'title_bn'   => $msg['title_bn'],
					'body'       => $msg['body'],
					'body_bn'    => $msg['body_bn'],
					'data'       => array(
						'serial' => $serial,
						'model'  => $model_name,
						'offset' => (int) $offset,
						// Which animation the app should play beside this
						// reminder: back | bottom | unknown. Carried on the
						// NOTICE rather than looked up in the app, so the
						// picture always matches what the admin set at the
						// moment the reminder was raised.
						'filter_location' => 'vent' === $programme
							? 'vents_only'
							: ( class_exists( 'AUN_App_Filters' )
								? AUN_App_Filters::location_for( (array) $device )
								: 'unknown' ),
						// Which programme raised this, so the app can show the
						// right guide without re-deriving it from the model.
						'programme'       => $programme,
					),
					// ⚠️ The programme is IN the dedup key. Without it a device
					// that moved between programmes — or a day offset that ever
					// appeared in both — would collide with a reminder from the
					// other programme and silently never be raised.
					'dedup_key'  => 'maint:' . (int) $user_id . ':' . md5( $serial )
						. ':' . $programme . ':' . (int) $offset,
					'created_at' => date( 'Y-m-d 10:00:00', $due_ts ),
				) );

				if ( $push && $id && self::$last_was_new && AUN_App_Push::configured() ) {
					AUN_App_Push::push_to_users(
						array( (int) $user_id ),
						$msg, // carries title/title_bn/body/body_bn already
						// `serial` so a tap on the SYSTEM notification opens the
						// projector the reminder is about. Without it the tray tap
						// could only reach the notification centre while an in-app
						// tap went straight to the device — same notice, two
						// different destinations depending on where you tapped.
						array( 'notice_id' => $id, 'type' => 'maintenance', 'serial' => $serial )
					);
				}
			}
		}
	}

	/**
	 * The app text for one care message. A CATCH-UP message (an owner who joined late:
	 * registered months after buying, or a new owner after a transfer) must not say "a
	 * month now" or "six months" — only the opening line changes.
	 *
	 * @return array{title:string,title_bn:string,body:string,body_bn:string}|null
	 */
	public static function care_text( $programme, $offset, $catchup ) {
		$set = 'vent' === $programme ? self::vent_messages() : ( 'filter' === $programme ? self::maintenance_messages() : array() );
		if ( ! isset( $set[ (int) $offset ] ) ) {
			return null;
		}
		$msg = $set[ (int) $offset ];
		if ( ! $catchup ) {
			return $msg;
		}
		$swap = array(
			'filter:30' => array(
				array( 'Your projector has been with you a month now. Its dust filter', "Your projector's dust filter" ),
				array( 'এক মাস হলো আপনি প্রজেক্টরটি ব্যবহার করছেন। ল্যাম্প ঠান্ডা রাখতে', 'আপনার প্রজেক্টরের ল্যাম্প ঠান্ডা রাখতে' ),
			),
			'vent:180'  => array(
				array( 'Your projector has been with you six months. It has no dust filter', 'Your projector has no dust filter' ),
				array( 'ছয় মাস হলো আপনি প্রজেক্টরটি ব্যবহার করছেন। এতে পরিষ্কার', 'আপনার প্রজেক্টরে পরিষ্কার' ),
			),
			'vent:360'  => array(
				array( 'Your projector has been with you a year now.', 'Your projector has been with you over a year now.' ),
				array( 'এক বছর হলো আপনি', 'এক বছরের বেশি হলো আপনি' ),
			),
		);
		foreach ( $swap[ $programme . ':' . (int) $offset ] ?? array() as $pair ) {
			$msg['body']    = str_replace( $pair[0], $pair[1], $msg['body'] );
			$msg['body_bn'] = str_replace( $pair[0], $pair[1], $msg['body_bn'] );
		}
		return $msg;
	}

	/**
	 * Care-course mode (1.121.0): raise exactly the messages the ERP has sent to THIS
	 * account's number, at the time the SMS went. Nothing for a pending or rejected
	 * registration (the ERP has no owner for it), nothing for someone else's projector.
	 *
	 * @param array|null $care From /api/app-lookup/serial.
	 */
	private static function materialize_from_care( $user_id, $canonical, $device, $care, $now_ts, $push ) {
		if ( ! is_array( $care ) || empty( $care['steps'] ) ) {
			return;
		}
		$mine = substr( preg_replace( '/\D+/', '', (string) $canonical ), -10 );
		if ( '' === $mine || (string) ( $care['owner_mobile'] ?? '' ) !== $mine ) {
			return;
		}
		$programme = (string) ( $care['programme'] ?? '' );
		if ( 'filter' === $programme
			&& class_exists( 'AUN_App_Filters' )
			&& ! AUN_App_Filters::reminders_enabled_for( $device ) ) {
			return;
		}
		$serial = (string) ( $device['serial'] ?? '' );
		foreach ( (array) $care['steps'] as $s ) {
			if ( ! in_array( (string) ( $s['status'] ?? '' ), array( 'queued', 'sending', 'sent', 'legacy' ), true ) ) {
				continue;
			}
			$at = strtotime( (string) ( $s['send_at'] ?? '' ) );
			if ( false === $at || $at > $now_ts ) {
				continue; // handed to the SMS gateway for later today: show it when it goes
			}
			$offset = (int) ( $s['offset'] ?? 0 );
			$msg    = self::care_text( $programme, $offset, ! empty( $s['catchup'] ) );
			if ( ! $msg ) {
				continue;
			}
			$id = self::create( array(
				'user_id'    => (int) $user_id,
				'type'       => 'maintenance',
				'title'      => $msg['title'],
				'title_bn'   => $msg['title_bn'],
				'body'       => $msg['body'],
				'body_bn'    => $msg['body_bn'],
				'data'       => array(
					'serial'          => $serial,
					'model'           => (string) ( $device['model'] ?? '' ),
					'offset'          => $offset,
					'filter_location' => 'vent' === $programme
						? 'vents_only'
						: ( class_exists( 'AUN_App_Filters' ) ? AUN_App_Filters::location_for( $device ) : 'unknown' ),
					'programme'       => $programme,
				),
				// Same key as the old calculation: a reminder this account already has is
				// never raised twice when the ERP takes over.
				'dedup_key'  => 'maint:' . (int) $user_id . ':' . md5( $serial ) . ':' . $programme . ':' . $offset,
				'created_at' => date( 'Y-m-d H:i:s', $at ),
			) );
			if ( $push && $id && self::$last_was_new && AUN_App_Push::configured() ) {
				AUN_App_Push::push_to_users(
					array( (int) $user_id ),
					$msg,
					array( 'notice_id' => $id, 'type' => 'maintenance', 'serial' => $serial )
				);
			}
		}
	}

	/**
	 * Admin-only: send ONE real maintenance reminder to a phone number right
	 * now, bypassing the purchase-date/eligibility check entirely.
	 *
	 * The real pipeline can't be tested on demand — the first reminder is 30
	 * days after a real ERP sale — so this exists purely so the app can be
	 * verified end to end (feed → Home card → push → mark done / snooze)
	 * without waiting a month. Every call inserts a FRESH row (dedup_key
	 * includes the current timestamp) so it can be sent repeatedly, and it
	 * never touches or resembles the real `maint:` dedup keys the daily cron
	 * uses, so a test send can never suppress or collide with a real one.
	 *
	 * @param string $phone  Any phone number the app recognises (need not own
	 *                       a device — this is a pure UI/pipeline test).
	 * @param int    $offset 30, 60 or 90 — which of the three messages.
	 * @return array{ok:bool,message:string}
	 */
	public static function send_test_maintenance( $phone, $offset ) {
		if ( ! class_exists( 'AUN_App_Phone' ) ) {
			return array( 'ok' => false, 'message' => 'Phone helper unavailable.' );
		}
		$canonical = AUN_App_Phone::normalize( (string) $phone );
		if ( '' === $canonical ) {
			return array( 'ok' => false, 'message' => 'Enter a valid mobile number.' );
		}
		// Same resolution path the app's own login/warranty matching uses —
		// so "does this number have an account" means the same thing here as
		// it does everywhere else in the plugin.
		$users = AUN_App_Phone::find_users( $canonical );
		if ( empty( $users ) ) {
			return array( 'ok' => false, 'message' => 'No app account is registered to that number yet — the customer must log into the app at least once.' );
		}
		$user_id = (int) $users[0]->ID;

		$messages = self::maintenance_messages();
		if ( ! isset( $messages[ (int) $offset ] ) ) {
			$offset = 30;
		}
		$msg = $messages[ (int) $offset ];

		$id = self::create( array(
			'user_id'   => (int) $user_id,
			'type'      => 'maintenance',
			'title'     => $msg['title'],
			'title_bn'  => $msg['title_bn'],
			'body'      => $msg['body'],
			'body_bn'   => $msg['body_bn'],
			'data'      => array( 'serial' => 'TEST', 'model' => '', 'offset' => (int) $offset ),
			// ⚠️ `time()` alone has 1-second resolution — two test sends fired
			// within the same second got the SAME dedup key, and the second one
			// was silently swallowed as a "duplicate" (caught by the bench
			// test). uniqid() with the extra-entropy flag makes every call
			// unique regardless of timing.
			'dedup_key' => 'admintest:' . (int) $user_id . ':' . uniqid( '', true ),
		) );

		if ( ! $id ) {
			return array( 'ok' => false, 'message' => 'Could not create the notice — check the database.' );
		}

		$pushed = 0;
		if ( class_exists( 'AUN_App_Push' ) && AUN_App_Push::configured() ) {
			// Count of tokens actually pushed to (0 = configured but no live
			// session on that account, e.g. logged out everywhere).
			$pushed = (int) AUN_App_Push::push_to_users(
				array( (int) $user_id ),
				$msg,
				array( 'notice_id' => $id, 'type' => 'maintenance' )
			);
		}

		return array(
			'ok'      => true,
			'message' => 'Sent to user #' . (int) $user_id . '. It will appear in the notification panel and as a task card on Home the next time the app talks to the server.'
				. ( $pushed > 0 ? ' A push notification was also sent.' : ' (No push delivered — the account may be logged out everywhere, or push is unconfigured. The in-app card will still appear on next refresh.)' ),
		);
	}

	/**
	 * Daily cron: materialise due maintenance reminders for every user who has
	 * a live app session, WITH push — so "clean your dust filter" month 2/3
	 * arrives even if the app never gets opened. Dedup keys make this safe to
	 * run any number of times.
	 */
	public static function daily_maintenance_run() {
		global $wpdb;

		$t        = aun_app_api_tokens_table();
		$user_ids = (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT user_id FROM $t WHERE expires_at > %s",
			current_time( 'mysql' )
		) );

		foreach ( $user_ids as $uid ) {
			$canonical = AUN_App_Phone::user_phone( (int) $uid );
			if ( ! $canonical ) {
				continue;
			}
			// force=true: the cron must not be blocked by an app-open earlier
			// today — dedup keys already prevent double reminders.
			self::materialize_maintenance( (int) $uid, $canonical, true, true );
			// 1.125.0: then the cleaning cycle's one push on the due day.
			if ( class_exists( 'AUN_App_Care_Cycle' ) ) {
				AUN_App_Care_Cycle::push_due( (int) $uid, $canonical );
			}
		}
	}

	/**
	 * Drop every maintenance reminder for one user+serial — used when a device
	 * leaves the account (returned to us, sale deleted, or removed by the
	 * customer), so nobody is told to clean a filter they no longer own.
	 * Their read/dismiss state goes with them.
	 *
	 * @param int    $user_id User id.
	 * @param string $serial  Device serial.
	 */
	public static function delete_for_serial( $user_id, $serial ) {
		global $wpdb;
		$user_id = (int) $user_id;
		$serial  = (string) $serial;
		if ( $user_id < 1 || '' === $serial ) {
			return;
		}

		$t      = self::table();
		$prefix = 'maint:' . $user_id . ':' . md5( $serial ) . ':';
		$ids    = (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT id FROM $t WHERE user_id = %d AND dedup_key LIKE %s",
			$user_id,
			$wpdb->esc_like( $prefix ) . '%'
		) );

		foreach ( $ids as $id ) {
			$wpdb->delete( self::state_table(), array( 'notice_id' => (int) $id ), array( '%d' ) );
			$wpdb->delete( $t, array( 'id' => (int) $id ), array( '%d' ) );
		}
	}

	/* --------------------------------------------------------------------- *
	 * Feed / state
	 * --------------------------------------------------------------------- */

	/**
	 * The user's notification feed (newest first) + unread count.
	 *
	 * @param int    $user_id   User id.
	 * @param string $canonical Phone.
	 * @return array{items:array[],unread:int}
	 */
	public static function feed( $user_id, $canonical ) {
		global $wpdb;

		self::materialize_maintenance( $user_id, $canonical );

		$model_ids = ( class_exists( 'AUN_App_Warranty' ) && AUN_App_Warranty::available() && '' !== $canonical )
			? AUN_App_Warranty::user_model_ids( $canonical, $user_id )
			: array();
		$model_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $model_ids ) ) ) );

		$t  = self::table();
		$ts = self::state_table();

		$model_sql = 'n.model_id = 0';
		$params    = array( (int) $user_id, (int) $user_id );
		if ( $model_ids ) {
			$ph        = implode( ',', array_fill( 0, count( $model_ids ), '%d' ) );
			$model_sql = "(n.model_id = 0 OR n.model_id IN ($ph))";
		}

		$since = date( 'Y-m-d H:i:s', current_time( 'timestamp' ) - self::FEED_WINDOW_DAYS * DAY_IN_SECONDS );

		$sql = "SELECT n.*, s.read_at, s.dismissed, s.completed_at, s.snoozed_until
			 FROM $t n
			 LEFT JOIN $ts s ON s.notice_id = n.id AND s.user_id = %d
			 WHERE (n.user_id = %d OR (n.user_id = 0 AND $model_sql))
			   AND n.created_at >= %s
			 ORDER BY n.created_at DESC, n.id DESC
			 LIMIT " . self::FEED_LIMIT;

		$params   = array_merge( $params, $model_ids, array( $since ) );
		$rows     = (array) $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
		$items    = array();
		$unread   = 0;
		$now      = current_time( 'timestamp' );

		foreach ( $rows as $r ) {
			if ( ! empty( $r->dismissed ) ) {
				continue;
			}
			$read = ! empty( $r->read_at );
			if ( ! $read ) {
				$unread++;
			}
			// Snoozed-but-past-due counts as active again — "remind me later"
			// is a delay, not a second dismiss.
			$snoozed_until = (string) ( $r->snoozed_until ?? '' );
			$snoozing      = '' !== $snoozed_until && strtotime( $snoozed_until ) > $now;

			$items[] = array(
				'id'            => (int) $r->id,
				'type'          => (string) $r->type,
				'title'         => (string) $r->title,
				'title_bn'      => (string) $r->title_bn,
				'body'          => (string) $r->body,
				'body_bn'       => (string) $r->body_bn,
				'data'          => json_decode( (string) $r->data, true ) ?: array(),
				'created_at'    => (string) $r->created_at,
				'read'          => $read,
				// Task-style state — meaningful for type='maintenance' today,
				// harmless (always false/null) for every other notice type.
				'completed'     => ! empty( $r->completed_at ),
				'snoozed_until' => $snoozing ? $snoozed_until : null,
			);
		}

		return array(
			'items'  => $items,
			'unread' => $unread,
		);
	}

	/**
	 * Mark a maintenance reminder done — "yes, I cleaned it". Idempotent.
	 *
	 * @param int $user_id
	 * @param int $notice_id
	 */
	public static function complete( $user_id, $notice_id, $count_clean = true ) {
		self::upsert_state( $user_id, $notice_id, array(
			'completed_at'  => current_time( 'mysql' ),
			'snoozed_until' => null, // "done" beats any pending snooze
		) );
		// 1.125.0: "Mark as done" on a care reminder IS a clean — the projector's
		// cleaning cycle restarts from today (one clean, never two prompts).
		if ( $count_clean && class_exists( 'AUN_App_Care_Cycle' ) ) {
			AUN_App_Care_Cycle::course_reminder_done( (int) $user_id, (int) $notice_id );
		}
	}

	/**
	 * Push a reminder's due-again date forward — "remind me later". Clears
	 * any earlier completion, so re-snoozing after marking done (rare, but a
	 * mis-tap should be recoverable) is not a dead end.
	 *
	 * @param int $user_id
	 * @param int $notice_id
	 * @param int $days      1–14, enforced server-side regardless of what the
	 *                       app sends.
	 */
	public static function snooze( $user_id, $notice_id, $days ) {
		$days = max( 1, min( 14, (int) $days ) );
		self::upsert_state( $user_id, $notice_id, array(
			// Site-local time, matching every other timestamp in this class
			// (created_at, read_at, completed_at) — mixing UTC in here would
			// make snoozed_until compare wrong against current_time('timestamp')
			// in feed() by the site's UTC offset.
			'snoozed_until' => date( 'Y-m-d H:i:s', current_time( 'timestamp' ) + $days * DAY_IN_SECONDS ),
			'completed_at'  => null,
		) );
	}

	/** Upsert one user's state row for a notice. */
	private static function upsert_state( $user_id, $notice_id, $fields ) {
		global $wpdb;
		$ts = self::state_table();

		$existing = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM $ts WHERE user_id = %d AND notice_id = %d",
			(int) $user_id, (int) $notice_id
		) );
		if ( $existing ) {
			$wpdb->update( $ts, $fields, array( 'id' => (int) $existing ) );
			return;
		}
		$wpdb->insert( $ts, array_merge( array(
			'user_id'   => (int) $user_id,
			'notice_id' => (int) $notice_id,
		), $fields ) );
	}

	/**
	 * Mark notices read. $ids = null → everything currently in the feed
	 * (opening the panel resets the counter).
	 *
	 * @param int        $user_id   User.
	 * @param string     $canonical Phone.
	 * @param int[]|null $ids       Specific notice ids, or null for all.
	 */
	public static function mark_read( $user_id, $canonical, $ids = null ) {
		$now = current_time( 'mysql' );

		if ( null === $ids ) {
			$feed = self::feed( $user_id, $canonical );
			$ids  = array();
			foreach ( $feed['items'] as $item ) {
				if ( empty( $item['read'] ) ) {
					$ids[] = (int) $item['id'];
				}
			}
		}

		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			if ( $id > 0 ) {
				self::upsert_state( $user_id, $id, array( 'read_at' => $now ) );
			}
		}
	}

	/**
	 * Dismiss (swipe away) one notice for this user.
	 *
	 * @param int $user_id   User.
	 * @param int $notice_id Notice.
	 */
	public static function dismiss( $user_id, $notice_id ) {
		self::upsert_state( $user_id, (int) $notice_id, array(
			'dismissed' => 1,
			'read_at'   => current_time( 'mysql' ),
		) );
	}
}

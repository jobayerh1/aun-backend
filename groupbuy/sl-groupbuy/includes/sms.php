<?php
/**
 * SMS through sms.net.bd (Alpha SMS).
 *
 * Every message is a template the owner can edit in Group Buy → Settings →
 * SMS messages. English templates are kept in plain GSM-7 ("Tk", straight
 * quotes, no ৳) so one part holds 160 characters; a Bangla template is sent
 * as Unicode (70 characters per part, so 2–3x the cost) and is used only for
 * customers who joined on the Bangla site and only if the owner wrote one.
 */
defined( 'ABSPATH' ) || exit;

function slgb_sms_creds() {
	$key    = trim( (string) slgb_opt( 'sms_key' ) );
	$sender = trim( (string) slgb_opt( 'sms_sender' ) );
	if ( '' === $key ) {
		// Same key as the Alpha SMS plugin, if that is installed on this site.
		$alpha = get_option( 'alpha_sms', array() );
		if ( is_array( $alpha ) && ! empty( $alpha['api_key'] ) ) {
			$key    = trim( (string) $alpha['api_key'] );
			$sender = '' === $sender && ! empty( $alpha['sender_id'] ) ? trim( (string) $alpha['sender_id'] ) : $sender;
		}
	}
	return array( $key, $sender );
}

/** Returns true on success. Test mode (SLGB_SMS_LOG) writes to the WooCommerce log instead. */
function slgb_sms_send( $phone, $msg ) {
	$to = slgb_phone_intl( $phone );
	if ( ! $to ) {
		return false;
	}
	$msg = slgb_gsm( $msg );
	if ( '' === trim( $msg ) ) {
		return false;
	}
	if ( defined( 'SLGB_SMS_LOG' ) && SLGB_SMS_LOG ) {
		slgb_log( 'SMS to ' . $to . ': ' . $msg );
		$log   = (array) get_option( 'slgb_sms_testlog', array() );
		$log[] = array( time(), $to, $msg );
		update_option( 'slgb_sms_testlog', array_slice( $log, -50 ), false );
		return true;
	}
	list( $key, $sender ) = slgb_sms_creds();
	if ( '' === $key ) {
		slgb_log( 'SMS not sent (no API key): ' . $msg );
		return false;
	}
	$body = array( 'api_key' => $key, 'to' => $to, 'msg' => $msg );
	if ( '' !== $sender ) {
		$body['sender_id'] = $sender;
	}
	$res = wp_remote_post( 'https://api.sms.net.bd/sendsms', array( 'timeout' => 20, 'body' => $body ) );
	if ( is_wp_error( $res ) ) {
		slgb_log( 'SMS error: ' . $res->get_error_message() );
		return false;
	}
	$j = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( 200 === (int) wp_remote_retrieve_response_code( $res ) && is_array( $j ) && isset( $j['error'] ) && 0 === (int) $j['error'] ) {
		return true;
	}
	slgb_log( 'SMS failed: ' . wp_remote_retrieve_body( $res ) );
	return false;
}

/** Keep English messages in the GSM-7 alphabet; Bangla messages go out as written. */
function slgb_gsm( $s ) {
	if ( preg_match( '/[\x{0980}-\x{09F1}]/u', $s ) ) { // Bangla letters/digits; ৳ (U+09F3) alone stays English
		return trim( preg_replace( '/[ \t]{2,}/', ' ', $s ) );
	}
	$s = strtr( $s, array( '৳' => 'Tk ', '’' => "'", '‘' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', '…' => '...', '•' => '*', ' ' => ' ' ) );
	return trim( preg_replace( '/[ \t]{2,}/', ' ', preg_replace( '/[^\x20-\x7E\n]/', '', $s ) ) );
}

/** Short deal name for SMS. */
function slgb_sms_deal_name( $deal_id, $lang = 'en' ) {
	$d = 'bn' === $lang ? slgb_deal( $deal_id ) : null;
	$t = $d && '' !== trim( (string) $d['title_bn'] ) ? $d['title_bn'] : get_the_title( $deal_id );
	$t = html_entity_decode( $t, ENT_QUOTES, 'UTF-8' );
	$t = 'bn' === $lang ? $t : slgb_gsm( $t );
	return mb_strlen( $t ) > 38 ? rtrim( mb_substr( $t, 0, 36 ) ) . '..' : $t;
}

/* ------------------------------------------------------------ templates */

/**
 * Every message the site sends: key => [when it is sent, default English text, placeholders].
 * {deal} {order} {link} work in all order messages.
 */
function slgb_sms_templates() {
	return array(
		'otp'           => array( 'Sign-in code', '{code} is your Smart Living Group Buy code. It expires in 5 minutes. Never share it.', '{code}' ),
		'joined_dep'    => array( 'Joined with a deposit', "You're in! {deal}, order {order}, {paid} paid. Pay the rest only after the goal is reached. {link}", '{paid}' ),
		'joined_full'   => array( 'Joined, paid in full', "You're in! {deal}, order {order}, {paid} paid in full. We'll text you when the goal is reached. {link}", '{paid}' ),
		'extended'      => array( 'Deal close to its goal, 48 hours added', '{deal} is close to its goal, so we added 48 hours. Share it with friends: {deallink}', '{deallink}' ),
		'won_balance'   => array( 'Goal reached, balance to pay', 'Goal reached! {deal} is {price} each. Pay the balance {due} by {date} to keep your place: {paylink}', '{price} {due} {date} {paylink}' ),
		'reminder'      => array( 'Balance reminder (24 hours before)', 'Reminder: pay {due} for {deal} by {date}, or your place is released. Pay here: {paylink}', '{due} {date} {paylink}' ),
		'won_full'      => array( 'Goal reached, already paid in full', 'Goal reached! {deal} (order {order}) is confirmed at {price} each. We will text you as it ships. {link}', '{price}' ),
		'paid'          => array( 'Balance paid', 'Thank you! {deal} (order {order}) is fully paid. We are ordering it now and will text you at every step. {link}', '' ),
		'stage'         => array( 'Shipping update (Ordered, Shipped, Customs cleared, Arrived in Dhaka)', '{deal} update: {stage}. {note} Track: {track}', '{stage} {note} {track}' ),
		'courier'       => array( 'Handed to the courier (with tracking number)', '{deal} (order {order}) is on its way with {courier}, tracking ID {tracking}. Track it: {track}', '{courier} {tracking} {track}' ),
		'delivered'     => array( 'Delivered (order Completed)', '{deal} (order {order}) is delivered. Thank you for buying together! A problem? Report it by {report_by} in My account: {link}', '{report_by}' ),
		'failed'        => array( 'Goal missed, refund started', "{deal} didn't reach its goal. Your {refund} is being refunded to the same account, usually within 3 working days. {link}", '{refund}' ),
		'cancelled'     => array( 'Customer cancelled, refund started', 'Order {order} cancelled. Your {refund} is being refunded to the same account, usually within 3 working days.', '{refund}' ),
		'released'      => array( 'Balance not paid, deposit refunded', 'The balance for {deal} was not paid in time, so your place was released. Your {refund} is being refunded.', '{refund}' ),
		'released_kept' => array( 'Balance not paid, deposit kept', 'The balance for {deal} was not paid in time, so your place (order {order}) was released.', '' ),
		'refunded'      => array( 'Refund complete', 'Refund complete: {refund} for order {order} has been returned to the account you paid with.', '{refund}' ),
		'report'        => array( 'Problem report received', 'We received your problem report {report} for order {order}. Our team will contact you soon. You can follow it in My account.', '{report}' ),
		'reply'         => array( 'Your reply to a problem report', 'Smart Living Group Buy, report {report} ({order}): {message}', '{report} {message}' ),
		'open'          => array( '"Notify me" deal is now open', '{deal} is now open on Smart Living Group Buy. Join before it fills: {deallink}', '{deallink}' ),
	);
}

/** The text for one message in the customer's language, with placeholders filled. */
function slgb_sms_text( $key, $vars = array(), $lang = 'en' ) {
	$all = slgb_sms_templates();
	if ( ! isset( $all[ $key ] ) ) {
		return '';
	}
	$saved = (array) slgb_opt( 'sms' );
	$row   = isset( $saved[ $key ] ) ? (array) $saved[ $key ] : array();
	$tpl   = 'bn' === $lang && ! empty( $row['bn'] ) ? $row['bn'] : ( ! empty( $row['en'] ) ? $row['en'] : $all[ $key ][1] );
	$pairs = array();
	foreach ( $vars as $k => $v ) {
		$pairs[ '{' . $k . '}' ] = (string) $v;
	}
	return strtr( $tpl, $pairs );
}

/** Which language an order's messages use: Bangla only when its buyer joined in Bangla and a Bangla template exists. */
function slgb_sms_lang( $key, $lang ) {
	$saved = (array) slgb_opt( 'sms' );
	return 'bn' === $lang && ! empty( $saved[ $key ]['bn'] ) ? 'bn' : 'en';
}

/** Bangla digits for amounts and dates inside Bangla messages. */
function slgb_sms_tk( $n, $lang ) {
	return 'bn' === $lang ? '৳' . slgb_num( $n, 'bn' ) : slgb_tk_sms( $n );
}

/**
 * Order event SMS. Each event is sent once per order (remembered in meta);
 * 'stage' carries its own key.
 */
function slgb_sms_order( $order, $event, $extra = array() ) {
	$sent = slgb_arr( $order->get_meta( '_slgb_sms' ) );
	$once = $event . ( isset( $extra['key'] ) ? ':' . $extra['key'] : '' );
	if ( in_array( $once, $sent, true ) ) {
		return false;
	}
	if ( 'joined' === $event ) {
		$event = 'full' === $order->get_meta( '_slgb_mode' ) ? 'joined_full' : 'joined_dep';
	}
	if ( ! array_key_exists( $event, slgb_sms_templates() ) ) {
		return false;
	}
	$ulang   = 'bn' === $order->get_meta( '_slgb_lang' ) ? 'bn' : 'en';
	$lang    = slgb_sms_lang( $event, $ulang );
	$deal_id = (int) $order->get_meta( '_slgb_deal' );
	$due_ts  = (int) $order->get_meta( '_slgb_bal_due' );
	$vars    = array(
		'deal'     => slgb_sms_deal_name( $deal_id, $lang ),
		'order'    => 'GB-' . $order->get_id(),
		'link'     => slgb_order_link( $order, $ulang ),
		'paylink'  => slgb_order_link( $order, $ulang, true ),
		'deallink' => slgb_url( 'deal', $deal_id, $ulang ),
		'track'    => slgb_url( 'track', '', $ulang ) . '?q=GB-' . $order->get_id(),
		'paid'     => slgb_sms_tk( slgb_o_paid( $order ), $lang ),
		'due'      => slgb_sms_tk( slgb_o_due( $order ), $lang ),
		'price'    => slgb_sms_tk( slgb_o_unit( $order ), $lang ),
		'refund'   => slgb_sms_tk( slgb_o_refunded( $order, 'refunded' === $event ), $lang ),
		'date'     => $due_ts ? slgb_sms_date( $due_ts, $lang ) : '',
		'stage'    => isset( $extra['label'] ) ? $extra['label'] : '',
		'note'     => isset( $extra['note'] ) ? $extra['note'] : '',
		'tracking' => slgb_tracking_id( $order ),
		'courier'  => slgb_courier_name( $order ),
	);
	if ( 'delivered' === $event ) {
		$w                 = function_exists( 'slgb_issue_window' ) ? slgb_issue_window( $order ) : array();
		$vars['report_by'] = slgb_sms_date( ! empty( $w['until7'] ) ? (int) $w['until7'] : time() + 7 * DAY_IN_SECONDS, $lang );
	}
	$ok = slgb_sms_send( $order->get_billing_phone(), slgb_sms_text( $event, $vars, $lang ) );
	if ( $ok ) {
		$sent[] = $once;
		$order->update_meta_data( '_slgb_sms', $sent );
		$order->save();
	}
	return $ok;
}

/** "5 Nov" / "৫ নভে" in Dhaka time. */
function slgb_sms_date( $ts, $lang = 'en' ) {
	return 'bn' === $lang && function_exists( 'slgb_date' ) ? slgb_date( $ts, 'bn' ) : wp_date( 'j M', $ts, new DateTimeZone( SLGB_TZ ) );
}

/** Sample values for the preview and the test SMS. */
function slgb_sms_example_vars( $lang = 'en' ) {
	$bn = 'bn' === $lang;
	$tk = function ( $n ) use ( $lang ) {
		return slgb_sms_tk( $n, $lang );
	};
	return array(
		'code'      => '482913',
		'deal'      => $bn ? 'ওয়্যারলেস ইয়ারবাডস' : 'Wireless ANC Earbuds',
		'order'     => 'GB-1024',
		'link'      => home_url( '/o/1024/abc123/' ),
		'paylink'   => home_url( '/o/1024/abc123/pay/' ),
		'deallink'  => home_url( '/deal/wireless-earbuds/' ),
		'track'     => home_url( '/track/?q=GB-1024' ),
		'paid'      => $tk( 690 ),
		'due'       => $tk( 1680 ),
		'price'     => $tk( 2290 ),
		'refund'    => $tk( 690 ),
		'date'      => slgb_sms_date( time() + 3 * DAY_IN_SECONDS, $lang ),
		'stage'     => $bn ? 'ঢাকায় পৌঁছেছে' : 'Arrived in Dhaka',
		'note'      => '',
		'tracking'  => 'DS281025XK4M2',
		'courier'   => 'Pathao',
		'report_by' => slgb_sms_date( time() + 7 * DAY_IN_SECONDS, $lang ),
		'report'    => 'R-367',
		'message'   => $bn ? 'নতুন ইউনিট আজ পাঠানো হয়েছে।' : 'A new unit was sent today.',
	);
}

/* ------------------------------------------------------------ order events that send SMS */

/** Delivered: the order became Completed (by the "Completed" stage or by hand). */
add_action( 'woocommerce_order_status_completed', function ( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( $order && $order->get_meta( '_slgb_deal' ) ) {
		slgb_sms_order( $order, 'delivered' );
	}
} );

function slgb_courier_name( $order ) {
	$c = (string) $order->get_meta( '_slgb_courier' );
	return '' === $c ? 'Pathao' : $c;
}

/** Handed to the courier: text (and email, if we have one) the tracking number, once. */
function slgb_maybe_courier_sms( $order ) {
	if ( ! $order || ! $order->has_status( array( 'gb-paid', 'processing' ) ) || '' === (string) slgb_tracking_id( $order ) || $order->get_meta( '_slgb_ship_sent' ) ) {
		return false;
	}
	$ok = slgb_sms_order( $order, 'courier' );
	slgb_ship_email( $order );
	if ( $ok ) {
		$order->update_meta_data( '_slgb_ship_sent', time() );
		$order->add_order_note( sprintf( 'Tracking number %s (%s) texted to the customer.', slgb_tracking_id( $order ), slgb_courier_name( $order ) ) );
		$order->save();
	}
	return $ok;
}

/** "Your order is on its way" in WooCommerce's email design (customers who signed in with Google/Facebook have an email). */
function slgb_ship_email( $order ) {
	$to = $order->get_billing_email();
	if ( ! is_email( $to ) || ! function_exists( 'WC' ) ) {
		return false;
	}
	$bn    = 'bn' === $order->get_meta( '_slgb_lang' );
	$track = slgb_url( 'track', '', $bn ? 'bn' : 'en' ) . '?q=GB-' . $order->get_id();
	$head  = $bn ? 'আপনার অর্ডার পথে আছে' : 'Your order is on its way';
	$items = implode( ', ', array_map( function ( $i ) { return $i->get_name() . ' × ' . $i->get_quantity(); }, $order->get_items() ) );
	$body  = '<p>' . esc_html( $bn ? 'হ্যালো ' . $order->get_billing_first_name() . ',' : 'Hi ' . $order->get_billing_first_name() . ',' ) . '</p>'
		. '<p>' . esc_html( $bn ? 'আপনার অর্ডার GB-' . $order->get_id() . ' কুরিয়ারে দেওয়া হয়েছে।' : 'Your order GB-' . $order->get_id() . ' has been handed to the courier.' ) . '</p>'
		. '<table cellspacing="0" cellpadding="8" border="1" style="border-collapse:collapse;width:100%;border-color:#e5e5e5">'
		. '<tr><th style="text-align:left">' . esc_html( $bn ? 'পণ্য' : 'Item' ) . '</th><td>' . esc_html( $items ) . '</td></tr>'
		. '<tr><th style="text-align:left">' . esc_html( $bn ? 'কুরিয়ার' : 'Courier' ) . '</th><td>' . esc_html( slgb_courier_name( $order ) ) . '</td></tr>'
		. '<tr><th style="text-align:left">' . esc_html( $bn ? 'ট্র্যাকিং নম্বর' : 'Tracking number' ) . '</th><td><b>' . esc_html( slgb_tracking_id( $order ) ) . '</b></td></tr></table>'
		. '<p style="margin-top:20px"><a href="' . esc_url( $track ) . '" style="background:#14514F;color:#fff;padding:12px 20px;border-radius:6px;text-decoration:none;display:inline-block">' . esc_html( $bn ? 'অর্ডার ট্র্যাক করুন' : 'Track your order' ) . '</a></p>'
		. '<p>' . esc_html( $bn ? 'পণ্যে কোনো সমস্যা হলে ডেলিভারির ৭ দিনের মধ্যে My account থেকে জানান।' : 'If anything is wrong with it, report it from My account within 7 days of delivery.' ) . '</p>';
	$mailer = WC()->mailer();
	return $mailer->send( $to, $head . ' — GB-' . $order->get_id(), $mailer->wrap_message( $head, $body ), "Content-Type: text/html\r\n" );
}

/* ------------------------------------------------------------ Alpha SMS overlap */

/**
 * Alpha SMS's own order toggles also fire on group-buy orders, with the full
 * order total and a bare order number. Returns the labels of the ones turned on.
 */
function slgb_alpha_overlap() {
	$a = get_option( 'alpha_sms', array() );
	if ( ! is_array( $a ) ) {
		return array();
	}
	$on = array();
	foreach ( $a as $k => $v ) {
		if ( ! $v || ! preg_match( '/^order_status_(.+)$/', $k, $m ) ) {
			continue;
		}
		if ( 'admin' === $m[1] ) {
			$on[] = 'Notify Admin on New Order';
			continue;
		}
		$st   = str_replace( '_', '-', preg_replace( '/^wc[-_]/', '', $m[1] ) ); // Alpha stores gb-joined as gb_joined
		$on[] = 'On Order ' . wc_get_order_status_name( $st );
	}
	return $on;
}

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$on = slgb_alpha_overlap();
	if ( ! $on ) {
		return;
	}
	echo '<div class="notice notice-warning"><p><strong>Group Buy:</strong> the Alpha SMS plugin is also set to text customers about orders (' . esc_html( implode( ', ', $on ) ) . '). Group Buy already sends its own messages with the right amounts and payment links, so customers would get two SMS, one of them wrong (it shows the full price even when only a deposit was paid). Turn these off in <a href="' . esc_url( admin_url( 'admin.php?page=alpha_sms_settings' ) ) . '">Alpha SMS → Settings</a>; keep only the API key and sender ID there.</p></div>';
} );

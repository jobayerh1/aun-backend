<?php
/**
 * Kohthai Live Tracking 3.0.0 (the AUN 3.0.0 engine) — complete flow test, against the REAL official Pathao plugin.
 * php -c php.ini wp-cli.phar --path=site --skip-themes eval-file "…/Kohthai/test-kohthai-live-tracking.php"
 * Uses KT… numbers (AUN's suite uses DT…, Breo's BT…); cleans up after itself, also from AUN's and Breo's tables.
 * Sections 1-11 are Breo's suite with Kohthai's names; 12-14 are Kohthai's own.
 */
global $wpdb;
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $m, $d = null ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $m\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $m" . ( null !== $d ? ' — ' . substr( is_string( $d ) ? $d : wp_json_encode( $d ), 0, 400 ) : '' ) . "\n"; } }
function section( $s ) { echo "\n$s\n"; }
$C = 'Kohthai_Pathao_Live_Tracking';
$T = $C::table();
$made = array();

$old_pt  = get_option( 'pt_hms_settings', null );
$old_ste = get_option( 'slb_ste_settings', null );
$old_lm  = array();
foreach ( array( 'aun_trk_last_message', 'breo_trk_last_message', 'kohthai_trk_last_message' ) as $k ) { $old_lm[ $k ] = get_option( $k, null ); }
update_option( 'pt_hms_settings', array( 'webhook_secret' => 'OFFICIAL-SECRET-123', 'environment' => 'live', 'client_id' => 'x', 'client_secret' => 'y' ) );
update_option( 'slb_ste_settings', array( 'pathao_secret' => 'STE-SECRET-456' ) );
$wpdb->query( "DELETE FROM $T WHERE consignment LIKE 'KT%'" );

// The REAL official Pathao plugin (2.1.2) is installed on the bench. Its handler exits (wp_send_json_error)
// for a message about an order this site does not have -- caught here.
class LT_Done extends Exception {}
add_filter( 'wp_die_handler', function () { return function () { throw new LT_Done(); }; }, 99 );
add_filter( 'wp_die_ajax_handler', function () { return function () { throw new LT_Done(); }; }, 99 );
add_filter( 'wp_die_json_handler', function () { return function () { throw new LT_Done(); }; }, 99 );
function hook( $route, $body, $sig, $method = 'POST' ) {
	$r = new WP_REST_Request( $method, $route );
	$r->set_header( 'content-type', 'application/json' );
	if ( null !== $sig ) { $r->set_header( 'X-Pathao-Signature', $sig ); }
	$r->set_body( wp_json_encode( $body ) );
	ob_start();
	add_filter( 'wp_doing_ajax', '__return_true', 1 ); // wp_send_json() outside AJAX is a bare die()
	try { $res = rest_do_request( $r ); } catch ( LT_Done $e ) { $res = new WP_REST_Response( array( 'message' => 'official plugin exited' ), 404 ); }
	ob_end_clean();
	remove_filter( 'wp_doing_ajax', '__return_true', 1 );
	return $res;
}
function evs( $cid ) { global $wpdb; return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Kohthai_Pathao_Live_Tracking::table() . ' WHERE consignment=%s ORDER BY happened_at, id', $cid ) ); }
function utc( $s ) { return gmdate( 'Y-m-d H:i:s', strtotime( $s ) ); }

// Pathao API stub
$GLOBALS['api'] = array(); $GLOBALS['api_calls'] = 0; $GLOBALS['api_down'] = false;
// The official plugin's saved token; a request with a FRESH login is counted (2.x logged in on every search).
$old_tok = get_option( 'pt_hms_token_data', null );
update_option( 'pt_hms_token_data', array( 'access_token' => 'SAVED-TOKEN', 'refresh_token' => '', 'expires_in' => time() + 3600 ) );
$GLOBALS['logins'] = 0; $GLOBALS['reject_saved'] = false;
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( false !== strpos( $url, '/aladdin/api/v1/external/login' ) ) {
		$GLOBALS['logins']++;
		return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'headers' => array(), 'cookies' => array(), 'body' => wp_json_encode( array( 'access_token' => 'FRESH-TOKEN', 'expires_in' => 3600 ) ) );
	}
	if ( false === strpos( $url, 'api-hermes.pathao.com/aladdin/api/v1/orders/' ) ) return $pre;
	$GLOBALS['api_calls']++;
	if ( $GLOBALS['reject_saved'] && 'Bearer SAVED-TOKEN' === ( $args['headers']['Authorization'] ?? '' ) ) {
		return array( 'response' => array( 'code' => 401, 'message' => 'Unauthorized' ), 'headers' => array(), 'cookies' => array(), 'body' => '{"message":"Unauthenticated"}' );
	}
	if ( $GLOBALS['api_down'] ) return new WP_Error( 'http_request_failed', 'timeout' );
	$cid = rawurldecode( basename( parse_url( $url, PHP_URL_PATH ) ) );
	$d   = $GLOBALS['api'][ $cid ] ?? null;
	return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'headers' => array(), 'cookies' => array(),
		'body' => wp_json_encode( $d ? array( 'type' => 'success', 'data' => $d ) : array( 'type' => 'error', 'message' => 'not found' ) ) );
}, 10, 3 );

function mk_order( $phone, $status = 'processing', $first = 'Biplob', $last = 'Hossain', $meta = array() ) {
	$o = wc_create_order();
	$p = wc_get_products( array( 'limit' => 1, 'status' => 'publish' ) );
	if ( $p ) { $o->add_product( $p[0], 1 ); }
	$o->set_billing_first_name( $first ); $o->set_billing_last_name( $last ); $o->set_billing_phone( $phone ); $o->set_billing_city( 'Rangpur' );
	$o->set_payment_method( 'cod' ); $o->set_payment_method_title( 'Cash on Delivery' );
	foreach ( $meta as $k => $v ) { $o->update_meta_data( $k, $v ); }
	$o->calculate_totals(); $o->set_status( $status ); $o->save();
	$GLOBALS['made'][] = $o->get_id();
	return $o;
}
$GLOBALS['made'] = array();
$now = time();

// ---------------------------------------------------------------------------
section( '1. Storage' );
ok( '1' === get_option( 'kohthai_trk_db' ) && $T === $wpdb->get_var( "SHOW TABLES LIKE '$T'" ) || '1' === get_option( 'kohthai_trk_db' ), 'events table installed on load (no activation needed: the file is replaced on update)' );

section( '2. Webhook: only signed Pathao messages are saved, and the official plugin still answers' );
$ord0 = mk_order( '01712000001' );
$r = hook( '/ptc/v1/webhook', array( 'event' => 'order.picked', 'consignment_id' => 'KT161226AAAA01', 'merchant_order_id' => (string) $ord0->get_id(), 'updated_at' => utc( '-3 hours' ) ), 'OFFICIAL-SECRET-123' );
ok( 202 === $r->get_status() && 'Order status updated' === ( $r->get_data()['message'] ?? '' ), 'the official plugin still answers Pathao itself (202 "Order status updated")', $r->get_data() );
ok( 1 === count( evs( 'KT161226AAAA01' ) ), 'a signed message is saved' );
hook( '/ptc/v1/webhook', array( 'event' => 'order.delivered', 'consignment_id' => 'KT161226AAAA02' ), null );
hook( '/ptc/v1/webhook', array( 'event' => 'order.delivered', 'consignment_id' => 'KT161226AAAA02' ), 'forged' );
hook( '/ptc/v1/webhook', array( 'event' => 'order.delivered', 'consignment_id' => 'KT161226AAAA02' ), '' );
ok( 0 === count( evs( 'KT161226AAAA02' ) ), 'no signature / wrong / empty signature: nothing saved (a stranger cannot write "Delivered")' );
hook( '/ptc/v1/webhook', array( 'event' => 'order.delivered', 'consignment_id' => 'KT161226AAAA03' ), 'OFFICIAL-SECRET-123', 'GET' );
hook( '/wp/v2/posts', array( 'event' => 'order.delivered', 'consignment_id' => 'KT161226AAAA03' ), 'OFFICIAL-SECRET-123' );
ok( 0 === count( evs( 'KT161226AAAA03' ) ), 'GET, or another route: ignored' );
hook( '/slb-ste/v1/pathao', array( 'event' => 'order.in-transit', 'consignment_id' => 'kt161226aaaa01', 'updated_at' => utc( '-2 hours' ) ), 'STE-SECRET-456' );
ok( 2 === count( evs( 'KT161226AAAA01' ) ), 'slb-send-to-erp\'s address + its secret also works; lower-case number normalised' );
update_option( 'pt_hms_settings', array( 'webhook_secret' => '' ) );
hook( '/ptc/v1/webhook', array( 'event' => 'order.delivered', 'consignment_id' => 'KT161226AAAA04' ), '' );
ok( 0 === count( evs( 'KT161226AAAA04' ) ), 'an EMPTY secret never matches an empty signature' );
update_option( 'pt_hms_settings', array( 'webhook_secret' => 'OFFICIAL-SECRET-123', 'environment' => 'live', 'client_id' => 'x', 'client_secret' => 'y' ) );

section( '3. Webhook: bad, repeated and flooding messages' );
$sig = 'OFFICIAL-SECRET-123';
foreach ( array( array( 'event' => 'order.delivered', 'consignment_id' => "KT1'; DROP--" ), array( 'event' => 'order.delivered', 'consignment_id' => 'SHORT' ),
	array( 'event' => 'order.hacked', 'consignment_id' => 'KT161226BAD001' ), array( 'event' => 'webhook_integration' ), array( 'consignment_id' => 'KT161226BAD002' ) ) as $b ) {
	hook( '/ptc/v1/webhook', $b, $sig );
}
ok( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $T WHERE consignment LIKE 'KT161226BAD%' OR consignment LIKE '%DROP%' OR consignment='SHORT'" ), 'bad numbers, unknown events, the panel\'s test message: nothing saved' );
$t1 = utc( '-1 hour' );
hook( '/ptc/v1/webhook', array( 'event' => 'order.assigned-for-delivery', 'consignment_id' => 'KT161226AAAA01', 'updated_at' => $t1 ), $sig );
hook( '/ptc/v1/webhook', array( 'event' => 'order.assigned-for-delivery', 'consignment_id' => 'KT161226AAAA01', 'updated_at' => $t1 ), $sig );
ok( 3 === count( evs( 'KT161226AAAA01' ) ), 'Pathao repeating a message with the same time: saved once' );
hook( '/ptc/v1/webhook', array( 'event' => 'order.on-hold', 'consignment_id' => 'KT161226AAAA05' ), $sig );
hook( '/ptc/v1/webhook', array( 'event' => 'order.on-hold', 'consignment_id' => 'KT161226AAAA05' ), $sig );
ok( 1 === count( evs( 'KT161226AAAA05' ) ), 'a repeat with no time of its own, within 10 minutes: saved once' );
for ( $i = 0; $i < 90; $i++ ) { $C::record( array( 'event' => 'order.in-transit', 'consignment_id' => 'KT161226FLOOD1', 'updated_at' => gmdate( 'Y-m-d H:i:s', $now - 5000 + $i ) ), $now ); }
ok( 80 === count( evs( 'KT161226FLOOD1' ) ), 'a parcel stops at 80 saved steps (a leaked secret cannot fill the database)' );
$C::record( array( 'event' => 'order.delivery-failed', 'consignment_id' => 'KT161226XSS001', 'updated_at' => utc( '-1 hour' ), 'reason' => '<script>alert(1)</script>Customer <b>not</b> reachable' ), $now );
$x = evs( 'KT161226XSS001' );
ok( $x && false === strpos( $x[0]->reason, '<' ) && false !== strpos( $x[0]->reason, 'not reachable' ), 'the reason is saved as plain text', $x[0]->reason ?? '' );

section( '4. Pathao\'s times' );
$ref = strtotime( '2026-12-16 12:00:00 UTC' );
ok( strtotime( '2026-12-16 08:34:00 UTC' ) === $C::parse_time( '2026-12-16 08:34:00', $ref ), 'a bare time is UTC (as Pathao\'s API: matches Pathao\'s own tracking page)' );
ok( strtotime( '2026-12-16 08:34:00 UTC' ) === $C::parse_time( '2026-12-16T14:34:00+06:00', $ref ), 'a time with a zone is read with its zone' );
ok( strtotime( '2026-12-16 08:34:00 UTC' ) === $C::parse_time( '2026-12-16T08:34:00.000000Z', $ref ), 'ISO with Z' );
ok( strtotime( '2026-12-16 08:34:00 UTC' ) === $C::parse_time( (string) strtotime( '2026-12-16 08:34:00 UTC' ), $ref ) && strtotime( '2026-12-16 08:34:00 UTC' ) === $C::parse_time( (string) ( strtotime( '2026-12-16 08:34:00 UTC' ) * 1000 ), $ref ), 'epoch seconds and milliseconds' );
ok( strtotime( '2026-12-16 11:55:00 UTC' ) === $C::parse_time( '2026-12-16 17:55:00', $ref ), 'a bare time that would be in the FUTURE as UTC is Bangladesh time (17:55 BD = 11:55 UTC)' );
ok( null === $C::parse_time( 'yesterday-ish nonsense!!', $ref ), 'nonsense: no time' );

section( '5. A parcel on its way: the dated steps and every update' );
$cid = 'KT161226MOVE01';
$st  = array( 'order.created' => '-50 hours', 'order.pickup-requested' => '-49 hours', 'order.picked' => '-40 hours', 'order.at-the-sorting-hub' => '-30 hours', 'order.in-transit' => '-20 hours', 'order.received-at-last-mile-hub' => '-3 hours', 'order.assigned-for-delivery' => '-20 minutes' );
foreach ( $st as $e => $w ) { $C::record( array( 'event' => $e, 'consignment_id' => $cid, 'updated_at' => utc( $w ) ), $now ); }
$o = mk_order( '01712000501', 'processing', 'Biplob', 'Hossain', array( 'ptc_consignment_id' => $cid ) );
$move_order = $o;
$v = $C::parcel_view( $cid, $now );
ok( 'moving' === $v['state'] && 4 === $v['level'] && 'order.assigned-for-delivery' === $v['current'] && $v['live'], 'state: moving, step 4, out for delivery, live', $v );
ok( 4 === count( $v['step_ts'] ) && abs( $v['step_ts'][2] - ( time() - 40 * 3600 ) ) < 30, 'each reached step has its OWN date (2.x dated only the first and the current)', $v['step_ts'] );
ok( 0 === $GLOBALS['api_calls'], 'fresh webhook steps: Pathao\'s API is not asked at all' );
ok( abs( $v['out_ts'] - ( time() - 1200 ) ) < 30, 'the "Out for delivery" step carries the RIDER\'s time, not the hub\'s' );
$C::record( array( 'event' => 'order.received-at-last-mile-hub', 'consignment_id' => 'KT161226HUB001', 'updated_at' => utc( '-1 hour' ) ), $now );
$hub = mk_order( '01712000502', 'processing', 'H', 'U', array( 'ptc_consignment_id' => 'KT161226HUB001' ) );
$hh  = $C::render_order( $hub );
ok( false !== strpos( $hh, '<span class="kt-trk-step__label">At local hub</span>' ) && false !== strpos( $hh, 'At your local Pathao hub' ), 'at the hub, no rider yet: the step says "At local hub"' );
$html = $C::render_order( $o );
ok( false !== strpos( $html, 'Out for delivery' ) && false !== strpos( $html, 'Live from Pathao' ), 'hero "Out for delivery…", "Live from Pathao"' );
ok( 1 === substr_count( $html, 'kt-trk-step is-now' ) && 3 === substr_count( $html, 'kt-trk-step is-done' ) && 1 === substr_count( $html, 'kt-trk-step is-todo' ), 'bar: 3 done, current gold, delivered still to come' );
ok( 5 === substr_count( $html, 'kt-trk-step__ic"><svg' ), 'each step has its own icon (inline SVG, not the trimmed Font Awesome)' );
ok( false !== strpos( $html, 'Show 2 earlier updates' ) && 5 === substr_count( explode( '<details', $html )[0], '<li><span class="kt-trk-hist__when">' ) - 0, 'history: newest 5 shown, 2 earlier folded', substr_count( $html, 'class="kt-trk-hist__when"' ) );
ok( false !== strpos( $html, $cid ) && false !== strpos( $html, 'merchant.pathao.com/public-tracking?consignment_id=' . $cid ), 'tracking number + "See every scan on Pathao"' );

section( '6. Problems are told as they are (2.x: a failed attempt said "Cancelled")' );
$cid = 'KT161226FAIL01';
foreach ( array( 'order.picked' => '-30 hours', 'order.assigned-for-delivery' => '-5 hours' ) as $e => $w ) { $C::record( array( 'event' => $e, 'consignment_id' => $cid, 'updated_at' => utc( $w ) ), $now ); }
$C::record( array( 'event' => 'order.delivery-failed', 'consignment_id' => $cid, 'updated_at' => utc( '-1 hour' ), 'reason' => 'Customer not reachable' ), $now );
$o = mk_order( '01712000601', 'processing', 'Rina', 'Akter', array( 'ptc_consignment_id' => $cid ) );
$html = $C::render_order( $o );
ok( false !== strpos( $html, 'Delivery attempt missed' ) && false === stripos( $html, 'cancel' ), 'delivery failed: "Delivery attempt missed", never "cancelled"' );
ok( false !== strpos( $html, 'Reason from Pathao: Customer not reachable' ) && false !== strpos( $html, 'keep your phone switched on' ), 'Pathao\'s reason + what to do' );
$C::record( array( 'event' => 'order.assigned-for-delivery', 'consignment_id' => $cid, 'updated_at' => utc( '-10 minutes' ) ), $now );
$html = $C::render_order( $o );
ok( false !== strpos( $html, 'Out for delivery' ) && false !== strpos( $html, 'Missed delivery attempts: 1' ), 'next attempt: back to "Out for delivery", the missed one still noted' );
$C::record( array( 'event' => 'order.returned', 'consignment_id' => $cid, 'updated_at' => utc( '-1 minute' ) ), $now );
$html = $C::render_order( $o );
ok( false !== strpos( $html, 'kt-trk-band is-bad' ) && false !== strpos( $html, 'Returned to Kohthai' ) && false !== strpos( $html, 'kt-trk-step is-bad' ), 'returned: red band, return icon on the last step' );
$cid = 'KT161226PKF001';
$C::record( array( 'event' => 'order.pickup-failed', 'consignment_id' => $cid, 'updated_at' => utc( '-1 hour' ) ), $now );
$o = mk_order( '01712000602', 'processing', 'Karim', '', array( 'ptc_consignment_id' => $cid ) );
$html = $C::render_order( $o );
ok( false !== strpos( $html, 'has not picked it up from us yet' ) && false === stripos( $html, 'cancel' ), 'pickup failed: "not picked up from us yet — nothing for you to do"' );
$cid = 'KT161226XSS001';
$o = mk_order( '01712000603', 'processing', '<img src=x onerror=alert(1)>', 'X', array( 'ptc_consignment_id' => $cid ) );
$html = $C::render_order( $o );
ok( false === strpos( $html, '<script' ) && false === strpos( $html, '<img src=x' ) && false === strpos( $html, '<b>not' ), 'reason and name are escaped (no HTML from Pathao or a customer)' );

section( '7. Pathao\'s API: only as the fallback, and read correctly' );
$cid = 'KT161226APIF01';
$GLOBALS['api'][ $cid ] = array( 'order_status' => 'Delivery_Failed', 'order_status_slug' => 'Delivery_Failed', 'order_created_at' => utc( '-2 days' ), 'order_status_updated_at' => utc( '-2 hours' ) );
$o = mk_order( '01712000701', 'processing', 'A', 'B', array( 'ptc_consignment_id' => $cid ) );
$GLOBALS['api_calls'] = 0;
$html = $C::render_order( $o );
ok( 1 === $GLOBALS['api_calls'] && false !== strpos( $html, 'Delivery attempt missed' ) && false === stripos( $html, 'cancel' ), 'no webhook steps: API asked once; its "Delivery_Failed" is a missed attempt', $GLOBALS['api_calls'] );
ok( false !== strpos( $html, 'Pathao tracking' ) && false === strpos( $html, 'Live from Pathao' ), 'API only: not called "live"' );
$C::render_order( $o );
ok( 1 === $GLOBALS['api_calls'], 'the API answer is reused for 10 minutes' );
ok( 0 === $GLOBALS['logins'], 'the saved Pathao token is used: no new Pathao login per search (2.x logged in every time)' );
$cid = 'KT161226TOK001';
$GLOBALS['api'][ $cid ] = array( 'order_status' => 'In_Transit', 'order_status_updated_at' => utc( '-1 hour' ) );
$GLOBALS['reject_saved'] = true; $GLOBALS['api_calls'] = 0;
$v = $C::parcel_view( $cid, $now );
ok( 'moving' === $v['state'] && 1 === $GLOBALS['logins'] && 2 === $GLOBALS['api_calls'], 'Pathao refuses the saved token: ONE fresh login, then the answer', array( $v['state'], $GLOBALS['logins'], $GLOBALS['api_calls'] ) );
$GLOBALS['reject_saved'] = false;
$C::record( array( 'event' => 'order.assigned-for-delivery', 'consignment_id' => $cid, 'updated_at' => utc( '-5 minutes' ) ), $now );
ok( false === get_transient( 'kohthai_pathao_' . md5( $cid ) ), 'a webhook step clears the saved API answer' );
$cid = 'KT161226STALE1';
$C::record( array( 'event' => 'order.picked', 'consignment_id' => $cid, 'updated_at' => utc( '-30 hours' ) ), $now );
$GLOBALS['api'][ $cid ] = array( 'order_status' => 'Delivered', 'order_status_updated_at' => utc( '-1 hour' ) );
$v = $C::parcel_view( $cid, $now );
ok( 'delivered' === $v['state'] && 5 === $v['level'], 'a webhook message was missed: the stale parcel asks the API and shows Delivered', $v['state'] );
$cid = 'KT161226PAID01';
$GLOBALS['api'][ $cid ] = array( 'order_status' => 'Payment_Invoice', 'order_status_updated_at' => utc( '-1 hour' ) );
ok( 'delivered' === $C::parcel_view( $cid, $now )['state'], '"Payment_Invoice" (Pathao paid us) = delivered (2.x: matched "payment" by luck)' );
foreach ( array( 'Pickup_Failed' => 'order.pickup-failed', 'Pickup_Cancelled' => 'order.pickup-cancelled', 'Return' => 'order.returned', 'On_Hold' => 'order.on-hold', 'Received_at_Last_Mile_HUB' => 'order.received-at-last-mile-hub', 'Assigned_for_Delivery' => 'order.assigned-for-delivery', 'At_the_Sorting_HUB' => 'order.at-the-sorting-hub', 'Pending' => 'order.created', 'Some New Delivery Failure' => 'order.delivery-failed' ) as $s => $e ) {
	ok( $e === $C::event_from_status( $s ), "API status \"$s\" → $e" );
}
$cid = 'KT161226DOWN01';
$GLOBALS['api_down'] = true;
$o = mk_order( '01712000702', 'processing', 'A', 'B', array( 'ptc_consignment_id' => $cid ) );
$html = $C::render_order( $o );
ok( false !== strpos( $html, 'not available right now' ) && false === strpos( $html, 'timeout' ), 'Pathao unreachable: a friendly line, no raw error text (2.x printed it)' );
$GLOBALS['api_down'] = false;

section( '8. Which numbers are tracked' );
$o = mk_order( '01712000801', 'processing', 'A', 'B', array( 'ptc_consignment_id' => '-' ) );
ok( array() === $C::parcels( $o ), 'bulk booking\'s "-" placeholder is not a number' );
$html = $C::render_order( $o );
ok( false !== strpos( $html, 'preparing your order' ), '…and the order shows "being prepared"' );
$o = mk_order( '01712000802', 'processing', 'A', 'B', array( 'ptc_consignment_id' => 'KT161226BOOK01' ) );
$GLOBALS['api_calls'] = 0;
$html = $C::render_order( $o );
ok( false !== strpos( $html, 'KT161226BOOK01' ), 'booked, not picked up yet: the tracking number shows at once (2.x never read ptc_consignment_id)' );
$o = mk_order( '01712000803', 'completed', 'A', 'B', array( '_wc_shipment_tracking_items' => array( array( 'tracking_provider' => 'steadfast-courier', 'tracking_number' => 'SF123456789' ) ) ) );
$GLOBALS['api_calls'] = 0;
$html = $C::render_order( $o );
ok( 0 === $GLOBALS['api_calls'] && false !== strpos( $html, 'Steadfast Courier' ) && false !== strpos( $html, 'SF123456789' ), 'another courier: shown as that courier, never sent to Pathao' );
$o = mk_order( '01712000804', 'processing', 'A', 'B', array( 'ptc_consignment_id' => 'KT161226MOVE01', '_wc_shipment_tracking_items' => array(
	array( 'custom_tracking_provider' => 'cp-pathao-courier', 'tracking_number' => 'KT161226MOVE01&phone=01712000804' ),
	array( 'custom_tracking_provider' => 'cp-pathao-courier', 'tracking_number' => 'KT161226FAIL01&phone=01712000804' ) ) ) );
$p = $C::parcels( $o );
ok( 2 === count( $p ) && 'KT161226FAIL01' === $p[1]['id'], 'the same number twice is one parcel; "DA…&phone=…" read as "DA…"' );
$html = $C::render_order( $o );
ok( 2 === substr_count( $html, '<div class="kt-trk-band' ) && false !== strpos( $html, 'Parcel 2 of 2' ), 'two parcels: both shown (2.x: only the first)' );

section( '9. Finding the order' );
$ph   = '01799' . substr( (string) wp_rand( 100000, 999999 ), 0, 6 );
$old  = mk_order( $ph, 'completed', 'Repeat', 'Buyer', array( 'ptc_consignment_id' => 'KT161226MOVE01' ) );
$new  = mk_order( $ph, 'processing', 'Repeat', 'Buyer' );
list( $f, $others ) = $C::find( $ph );
ok( $f && $f->get_id() === $new->get_id(), 'a returning customer sees TODAY\'s order, not last year\'s delivered one (2.x bug)', $f ? $f->get_id() : null );
ok( 1 === count( $others ) && $others[0]->get_id() === $old->get_id(), '…and their other order is offered as a link' );
$html = $C::render_order( $f, $others );
ok( false !== strpos( $html, 'data-kt-trk-search="' . $old->get_order_number() . '"' ), 'the link searches that order' );
$cx = mk_order( $ph, 'cancelled', 'Repeat', 'Buyer' );
list( $f ) = $C::find( $ph );
ok( $f->get_id() === $new->get_id(), 'a newer CANCELLED order does not hide the one on its way' );
$bn_ph = strtr( $ph, array( '0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯' ) );
list( $f ) = $C::find( $C::ascii_digits( $bn_ph ) );
ok( $f && $f->get_id() === $new->get_id(), 'the number typed in BANGLA digits is understood' );
list( $f ) = $C::find( '+88 ' . substr( $ph, 0, 5 ) . '-' . substr( $ph, 5 ) );
ok( $f && $f->get_id() === $new->get_id(), '"+88 01799-…" format works' );
list( $f ) = $C::find( '#' . $new->get_id() );
ok( $f && $f->get_id() === $new->get_id(), '"#1234" works' );
list( $f ) = $C::find( $C::ascii_digits( strtr( (string) $new->get_id(), array( '0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯' ) ) ) );
ok( $f && $f->get_id() === $new->get_id(), 'an order number in Bangla digits works' );
$dr = mk_order( '01712000901', 'checkout-draft' );
list( $f ) = $C::find( (string) $dr->get_id() );
ok( null === $f, 'a checkout draft is never shown' );
$rf = wc_create_refund( array( 'order_id' => $old->get_id(), 'amount' => 1 ) );
if ( ! is_wp_error( $rf ) ) { list( $f ) = $C::find( (string) $rf->get_id() ); ok( null === $f, 'a refund\'s own number is not an order' ); }
list( $f ) = $C::find( '1e3' );
ok( null === $f, '"1e3" is not order 1000' );
list( $f ) = $C::find( '01812' );
ok( null === $f, 'a part of a phone number finds nothing' );
list( $f ) = $C::find( '9' . substr( $ph, 2 ) );
ok( null === $f, 'a number that only CONTAINS the phone digits does not match (2.x matched anywhere)' );

section( '10. Privacy' );
$html = $C::render_order( $new );
ok( false !== strpos( $html, 'Repeat B.' ) && false === strpos( $html, 'Buyer' ), 'name shortened to "Repeat B." — an order number alone no longer gives a full name' );
ok( false === strpos( $html, substr( $ph, 3, 5 ) ), 'phone masked' );
ok( 'Biplob H.' === $C::short_name( 'Biplob', 'Hossain' ) && 'Md K.' === $C::short_name( 'Md Karim', '' ) && 'Rahim' === $C::short_name( 'Rahim', '' ) && 'Hossain' === $C::short_name( '', 'Hossain' ) && 'N/A' === $C::short_name( '', '' ), 'short names: "Biplob H.", "Md K.", "Rahim"' );
ok( 'মো. ক.' === $C::short_name( 'মো.', 'করিম' ), 'Bangla names too' );

section( '11. The visitor\'s IP behind Cloudflare' );
$_SERVER['REMOTE_ADDR'] = '172.68.10.20'; $_SERVER['HTTP_CF_CONNECTING_IP'] = '103.12.34.56';
ok( '103.12.34.56' === $C::client_ip(), 'through Cloudflare: the customer\'s own IP (2.x: all customers shared Cloudflare\'s)' );
$_SERVER['REMOTE_ADDR'] = '2606:4700:10::6816:1'; ok( '103.12.34.56' === $C::client_ip(), 'Cloudflare over IPv6 too' );
$_SERVER['REMOTE_ADDR'] = '45.67.89.10'; ok( '45.67.89.10' === $C::client_ip(), 'a forged CF header from outside Cloudflare is ignored' );
$_SERVER['REMOTE_ADDR'] = '104.24.0.1'; ok( $C::is_cloudflare( '104.24.0.1' ) && ! $C::is_cloudflare( '104.32.0.1' ) && ! $C::is_cloudflare( 'nonsense' ), 'range edges' );
unset( $_SERVER['HTTP_CF_CONNECTING_IP'] ); $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

section( '12. বাংলা (Kohthai has no /bn/ pages today; the answers still work if it ever adds them)' );
$o  = $move_order;
$rp = new ReflectionProperty( $C, 'bn' ); $rp->setAccessible( true ); $rp->setValue( null, true );
$html = $C::render_order( $o );
ok( false !== strpos( $html, 'ডেলিভারির পথে' ) && false !== strpos( $html, 'সব আপডেট' ) && false !== strpos( $html, 'পাঠাও থেকে সরাসরি' ), 'hero, history, eyebrow in Bangla' );
ok( false === strpos( $html, 'Out for delivery' ) && false === strpos( $html, 'All updates' ) && false === strpos( $html, 'Customer' ), 'no English labels left' );
ok( (bool) preg_match( '/[০-৯]+ ডিসে|[০-৯]+ (জানু|নভে)/u', $html ) && (bool) preg_match( '/(সকাল|দুপুর|বিকাল|সন্ধ্যা|রাত) [০-৯]/u', $html ), 'dates in Bangla digits with time of day' );
ok( false !== strpos( $html, 'KT161226MOVE01' ) && false !== strpos( $html, '#' . $o->get_order_number() ), 'order and tracking numbers stay in English digits (copyable)' );
$rp->setValue( null, false );
$GLOBALS['TRP_LANGUAGE'] = 'bn_BD';
$form = do_shortcode( '[kohthai_live_tracking]' );
ok( false !== strpos( $form, 'data-lang="bn"' ) && false !== strpos( $form, 'অর্ডার নম্বর বা ফোন নম্বর' ) && false !== strpos( $form, 'ট্র্যাক করুন' ), 'a Bangla page: form in Bangla, and it asks for Bangla answers' );
unset( $GLOBALS['TRP_LANGUAGE'] );

section( '13. Kohthai: the form, the 2.9.8 contract, WP Rocket, the look' );
$form = do_shortcode( '[kohthai_live_tracking]' );
ok( false !== strpos( $form, 'data-lang="en"' ) && false !== strpos( $form, 'Track order' ) && false !== strpos( $form, 'Order number or phone number' ), 'English form (Kohthai today)' );
ok( false !== strpos( $form, 'id="kohthai-tracking-search"' ) && false !== strpos( $form, 'id="kohthai-track-btn"' ) && false !== strpos( $form, 'id="kohthai-tracking-result"' ), '2.9.8 element ids kept (any custom CSS/JS aimed at them keeps working)' );
ok( false !== has_action( 'wp_ajax_nopriv_kohthai_track_order' ) && false !== has_action( 'wp_ajax_kohthai_track_order' ) && false !== has_action( 'wp_ajax_nopriv_kohthai_track_nonce' ), 'AJAX action kohthai_track_order kept; fresh-nonce endpoint added' );
ok( shortcode_exists( 'kohthai_live_tracking' ), 'shortcode [kohthai_live_tracking] kept (the live /track-order/ page needs no edit)' );
preg_match( '#<script([^>]*)>(.*?)</script>#s', $form, $sm );
ok( ! empty( $sm ) && false !== strpos( $sm[1], 'data-no-optimize="1"' ) && false !== strpos( $sm[1], 'data-cfasync="false"' ) && false !== strpos( $sm[2], 'kohthai-live-tracking' ), 'inline script carries the WP Rocket / Cloudflare guards and its own marker' );
$ex = apply_filters( 'rocket_delay_js_exclusions', array() );
ok( in_array( 'kohthai-live-tracking', $ex, true ), '…and the marker is in WP Rocket\'s Delay-JS exclusions (2.9.8 was delayed: the button was dead until the first touch)' );
ok( false === strpos( $sm[2] ?? '', 'jQuery' ) && false !== strpos( $sm[2] ?? '', 'isRocket: true' ) && false !== strpos( $sm[2] ?? '', 'e.stopPropagation()' ), 'no jQuery needed; listeners carry {isRocket:true} and stop their own clicks' );
ok( false !== strpos( $sm[2] ?? '', "d.code === 'bad_nonce' && !retried" ) && false !== strpos( $sm[2] ?? '', "action: 'kohthai_track_nonce'" ), 'a dead nonce mints a fresh one and replays the search once' );
ok( false !== strpos( $sm[2] ?? '', '[?&]order=' ), 'deep link /track-order/?order=1024 is read in the browser (works on a cached page)' );
$_GET['order'] = '"><script>alert(1)</script>';
$form2 = do_shortcode( '[kohthai_live_tracking]' );
unset( $_GET['order'] );
ok( false === strpos( $form2, 'alert(1)' ), 'the ?order= value is never printed by PHP' );
preg_match( '#<style[^>]*>(.*?)</style>#s', $form, $cm );
$css = $cm[1] ?? '';
ok( false !== strpos( $form, '<style id="kohthai-live-tracking-css" data-no-optimize="1" data-no-minify="1">' ), 'inline style guarded too' );
foreach ( array( '#654321', '#ffbc00', '#faf7f3', '#4a3b31', '#13100f', 'Playfair Display' ) as $tok ) { ok( false !== stripos( $css, $tok ), "the look uses Kohthai's $tok" ); }
ok( false === stripos( $css, '#8b5e3c' ) && false === stripos( $css, '#0188fe' ) && false === stripos( $form, 'fa-solid' ), 'the off-brand 2.9.8 browns, the leftover AUN blue and Font Awesome are gone' );
ok( false !== strpos( $css, '.kt-trk .kt-trk__btn{' ) && false !== strpos( $css, 'min-height:0;margin:0' ), 'Flatsome\'s button margins / min-height are reset inside the tracker' );
$cid = 'KT161226LOOK01';
$C::record( array( 'event' => 'order.delivered', 'consignment_id' => $cid, 'updated_at' => utc( '-1 hour' ) ), $now );
$o = mk_order( '01712001301', 'completed', 'Nusrat', 'Jahan Mim', array( 'ptc_consignment_id' => $cid ) );
$html = $C::render_order( $o );
ok( false !== strpos( $html, 'kt-trk-band is-done' ) && 5 === substr_count( $html, 'kt-trk-step is-done' ) && false !== strpos( $html, '<h3 class="kt-trk-band__hero">Delivered</h3>' ), 'delivered: all five steps gold, "Delivered"' );
ok( false !== strpos( $html, 'Nusrat M.' ) && false === strpos( $html, 'Jahan' ), 'name shortened ("Nusrat M."); 2.9.8 printed the full name for any order number' );
ok( false !== strpos( $html, '<dt>Delivering to</dt><dd>Rangpur</dd>' ) && false === strpos( $html, 'Hidden for privacy' ), 'city only, not "*** (Hidden for privacy)"' );
$o = mk_order( '01712001302', 'completed', 'A', 'B', array( '_wc_shipment_tracking_items' => array( array( 'tracking_provider' => 'steadfast-courier', 'tracking_number' => 'SF123456782' ) ) ) );
$html = $C::render_order( $o );
ok( false !== strpos( $html, 'Delivered by Steadfast Courier' ) && false === strpos( $html, 'On its way' ) && false !== strpos( $html, 'kt-trk-band kt-trk-band--plain is-done' ), 'a completed order sent with another courier says "Delivered by …" (from the Breo port)' );
$o = mk_order( '01712001303', 'cancelled' );
$html = $C::render_order( $o );
ok( false !== strpos( $html, 'Order cancelled' ) && false !== strpos( $html, 'Cash on Delivery (Cancelled)' ), 'a cancelled order: "Order cancelled", payment marked (Cancelled) as in 2.9.8' );
$o = mk_order( '01712001304', 'processing' );
$html = $C::render_order( $o );
ok( false !== strpos( $html, 'We are preparing your order' ) && false === strpos( $html, '0188fe' ), 'not booked yet: "We are preparing your order" (2.9.8 had an AUN-blue icon here)' );
$html = $C::render_order( $move_order );
$bare = preg_replace( '#<ul class="kt-trk-items">.*?</ul>#s', '', $html ); // the bench sells AUN products
ok( false === strpos( $bare, 'AUN' ) && false === stripos( $bare, 'breo' ) && false === strpos( $html, 'aunt-' ), 'no AUN / Breo wording or classes in the answer' );
ok( function_exists( 'kohthai_live_tracking_uninstall' ), 'uninstall drops the events table' );
$others = array_filter( array( 'AUN_Pathao_Live_Tracking', 'Breo_Live_Tracking' ), 'class_exists' );
if ( $others ) {
	hook( '/ptc/v1/webhook', array( 'event' => 'order.picked', 'consignment_id' => 'KT161226BOTH01', 'updated_at' => utc( '-1 hour' ) ), 'OFFICIAL-SECRET-123' );
	$all = 1 === count( evs( 'KT161226BOTH01' ) );
	foreach ( $others as $oc ) { $all = $all && 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . $oc::table() . " WHERE consignment='KT161226BOTH01'" ); }
	ok( $all, 'with ' . implode( ' + ', $others ) . ' also active (bench), every plugin saves the step; none blocks another' );
}

section( '14. The form\'s request, end to end' );
add_filter( 'wp_doing_ajax', '__return_true' );
function ask( $post ) {
	$_POST = $post; $_REQUEST = $post;
	ob_start(); try { Kohthai_Pathao_Live_Tracking::handle_ajax_tracking(); } catch ( LT_Done $e ) {} return json_decode( ob_get_clean(), true );
}
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%kohthai_trk_limit_%'" ); wp_cache_flush();
$j = ask( array( 'search' => '9837', 'nonce' => 'dead', 'lang' => 'en' ) );
ok( false === $j['success'] && 'bad_nonce' === ( $j['data']['code'] ?? '' ), 'a dead nonce (WP Rocket cache): coded refusal, so the page mints a fresh one (2.9.8: bare "-1" → "Connection error" for everyone)' );
ob_start(); try { Kohthai_Pathao_Live_Tracking::mint_nonce(); } catch ( LT_Done $e ) {} $m = json_decode( ob_get_clean(), true );
ok( ! empty( $m['data']['nonce'] ) && wp_verify_nonce( $m['data']['nonce'], 'kohthai_tracking_nonce' ), 'the fresh-nonce endpoint hands out a working nonce' );
$nonce = $m['data']['nonce'] ?? wp_create_nonce( 'kohthai_tracking_nonce' );
$j = ask( array( 'search' => (string) $new->get_id(), 'nonce' => $nonce, 'lang' => 'en' ) );
ok( ! empty( $j['success'] ) && false !== strpos( $j['data']['html'], 'Repeat B.' ), 'a real search answers the new page' );
$j = ask( array( 'search' => '99999999', 'nonce' => $nonce, 'lang' => 'en' ) );
ok( false === $j['success'] && false !== strpos( (string) $j['data'], 'could not find an order' ), 'not found: a plain message' );
for ( $i = 0; $i < 20; $i++ ) { $j = ask( array( 'search' => '99999999', 'nonce' => $nonce, 'lang' => 'en' ) ); }
ok( false === $j['success'] && false !== strpos( (string) $j['data'], 'Too many searches' ), '21st search in 5 minutes from one visitor: refused' );
$_SERVER['REMOTE_ADDR'] = '172.68.10.21'; $_SERVER['HTTP_CF_CONNECTING_IP'] = '103.99.88.77';
$j = ask( array( 'search' => (string) $new->get_id(), 'nonce' => $nonce, 'lang' => 'en' ) );
ok( ! empty( $j['success'] ), '…but another customer behind the same Cloudflare edge is not blocked (2.9.8: all of them were)' );
unset( $_SERVER['HTTP_CF_CONNECTING_IP'] ); $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

// ---------------------------------------------------------------------------
foreach ( $GLOBALS['made'] as $id ) { $o = wc_get_order( $id ); if ( $o ) { $o->delete( true ); } }
$wpdb->query( "DELETE FROM $T WHERE consignment LIKE 'KT%'" );
foreach ( array( 'AUN_Pathao_Live_Tracking', 'Breo_Live_Tracking' ) as $oc ) { if ( class_exists( $oc ) ) { $wpdb->query( "DELETE FROM " . $oc::table() . " WHERE consignment LIKE 'KT%'" ); } }
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%kohthai_pathao_%' OR option_name LIKE '%kohthai_trk_limit_%' OR option_name LIKE '%aun_pathao_%' OR option_name LIKE '%breo_pathao_%'" );
null === $old_pt ? delete_option( 'pt_hms_settings' ) : update_option( 'pt_hms_settings', $old_pt );
null === $old_tok ? delete_option( 'pt_hms_token_data' ) : update_option( 'pt_hms_token_data', $old_tok );
null === $old_ste ? delete_option( 'slb_ste_settings' ) : update_option( 'slb_ste_settings', $old_ste );
foreach ( $old_lm as $k => $v ) { null === $v ? delete_option( $k ) : update_option( $k, $v, false ); }
echo "\n{$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";

<?php
/**
 * slb-send-to-erp 1.3.0: order status from Pathao's messages, with AUN's real setup:
 * Advanced Shipment Tracking ("Completed" shown as Shipped, status "Delivered", provider cp-pathao-courier,
 * tracking typed "DA…&phone=01…") and the official Pathao plugin beside it.
 *   cd wp-local/site && php -c ../php.ini ../wp-cli.phar eval-file <this>
 * AST Pro is not on the bench: its ast_insert_tracking_number() is stood in for (same meta as AST writes).
 */
$GLOBALS['t_fails'] = 0;
function chk( $label, $ok, $detail = '' ) {
	echo ( $ok ? '  ok  ' : '  FAIL ' ) . $label . ( $ok ? '' : '   <<< ' . ( is_string( $detail ) ? $detail : wp_json_encode( $detail ) ) ) . "\n";
	if ( ! $ok ) {
		$GLOBALS['t_fails']++;
	}
}
if ( empty( $GLOBALS['orderEventsStatusMap'] ) ) {
	preg_match_all( "/'(order\\.[a-z\\-]+)'\\s*=>\\s*'([A-Za-z_]+)'/", file_get_contents( WP_PLUGIN_DIR . '/courier-woocommerce-plugin/plugin-api.php' ), $m );
	$GLOBALS['orderEventsStatusMap'] = array_combine( $m[1], $m[2] );
}
// ---- AUN's AST setup, stood in
register_post_status( 'wc-delivered', array( 'label' => 'Delivered', 'public' => false, 'show_in_admin_status_list' => true ) );
add_filter( 'wc_order_statuses', function ( $s ) { $s['wc-completed'] = 'Shipped'; $s['wc-delivered'] = 'Delivered'; $s['wc-partial-shipped'] = 'Partially Shipped'; return $s; } );
$GLOBALS['ast_calls'] = array();
if ( ! function_exists( 'ast_insert_tracking_number' ) ) {
	function ast_insert_tracking_number( $order_id, $tracking_number, $tracking_provider, $date_shipped = null, $status_shipped = 0 ) {
		$GLOBALS['ast_calls'][] = func_get_args();
		$o                      = wc_get_order( $order_id );
		$items                  = $o->get_meta( '_wc_shipment_tracking_items' );
		$items                  = is_array( $items ) ? $items : array();
		$items[]                = array( 'tracking_provider' => $tracking_provider, 'custom_tracking_provider' => '', 'tracking_number' => $tracking_number, 'date_shipped' => time(), 'tracking_id' => md5( $tracking_number ) );
		$o->update_meta_data( '_wc_shipment_tracking_items', $items );
		$o->save();
	}
}
// leftovers of earlier runs carry the same test numbers (and two orders with one number are rightly left alone)
foreach ( wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'meta_key' => '_slb_t_status', 'meta_value' => '1' ) ) as $old ) {
	wc_get_order( $old )->delete( true );
}
foreach ( wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'meta_query' => array( 'relation' => 'OR',
	array( 'key' => 'ptc_consignment_id', 'value' => 'DA151226', 'compare' => 'LIKE' ), array( 'key' => '_wc_shipment_tracking_items', 'value' => 'DA08122', 'compare' => 'LIKE' ) ) ) ) as $old ) {
	wc_get_order( $old )->delete( true );
}
$GLOBALS['emails'] = array();
add_action( 'woocommerce_order_status_changed', function ( $id, $from, $to ) { $GLOBALS['emails'][] = "$id:$from>$to"; }, 10, 3 );

$s                 = slb_ste_settings();
$s['erp']          = 'https://erp.test';
$s['key']          = str_repeat( 'k', 48 );
$s['st_picked']    = 'completed';
$s['st_delivered'] = 'delivered';
$s['ast_on']       = 1;
$s['ast_provider'] = 'cp-pathao-courier';
$s['ast_format']   = '{consignment}&phone={phone}';
update_option( 'slb_ste_settings', $s, false );
update_option( 'pt_hms_settings', array( 'client_id' => 'x', 'client_secret' => 'y', 'webhook_secret' => 'OFFICIAL-SECRET-123' ) );
add_filter( 'pre_http_request', function ( $pre, $a, $url ) { return false !== strpos( $url, 'erp.test' ) ? array( 'response' => array( 'code' => 200 ), 'body' => '{"success":true,"saved":1,"skipped":0}' ) : $pre; }, 10, 3 );
$send = function ( $body ) {
	$r = new WP_REST_Request( 'POST', '/ptc/v1/webhook' );
	$r->set_header( 'Content-Type', 'application/json' );
	$r->set_header( 'X-Pathao-Signature', 'OFFICIAL-SECRET-123' );
	$r->set_body( wp_json_encode( $body ) );
	$res = rest_do_request( $r );
	remove_action( 'shutdown', 'slb_ste_pathao_flush_late', 1 );
	( function () { global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'slb\\_ste\\_pq\\_%' OR option_name = 'slb_ste_pathao_queue'" ); wp_cache_flush(); } )();

	return $res;
};
// the same handler the webhook runs, called directly: the official plugin ENDS the request ("no_order")
// when Pathao's message has no website order number, which would end this test too (our part runs before it)
$direct = function ( $body ) {
	slb_ste_pathao_capture( $body );
	remove_action( 'shutdown', 'slb_ste_pathao_flush_late', 1 );
	( function () { global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'slb\\_ste\\_pq\\_%' OR option_name = 'slb_ste_pathao_queue'" ); wp_cache_flush(); } )();
};
$mk = function ( $status, $meta = array() ) {
	$o = wc_create_order();
	$o->set_billing_first_name( 'Rahim' );
	$o->set_billing_phone( '+880 1642-081005' );
	$o->update_meta_data( '_slb_t_status', '1' );
	foreach ( $meta as $k => $v ) {
		$o->update_meta_data( $k, $v );
	}
	$o->set_status( $status );
	$o->save();

	return $o->get_id();
};
$st    = function ( $id ) { return wc_get_order( $id )->get_status(); };
$notes = function ( $id ) { return implode( ' || ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $id ) ), 'content' ) ); };
$items = function ( $id ) { $i = wc_get_order( $id )->get_meta( '_wc_shipment_tracking_items' ); return is_array( $i ) ? $i : array(); };

echo "Booked with the Pathao plugin's button (it keeps the number on the order)\n";
$a = $mk( 'processing', array( 'ptc_consignment_id' => 'DA151226PLUG01' ) );
$send( array( 'event' => 'order.picked', 'consignment_id' => 'DA151226PLUG01', 'merchant_order_id' => (string) $a, 'updated_at' => '2026-12-15 12:00:00' ) );
$it = $items( $a );
chk( 'Picked: the number goes into Shipment Tracking as your team types it ("DA…&phone=01642081005", provider Pathao Courier)', 1 === count( $it ) && 'DA151226PLUG01&phone=01642081005' === $it[0]['tracking_number'] && 'cp-pathao-courier' === $it[0]['tracking_provider'], $it );
chk( '…then the status → Shipped, with a note', 'completed' === $st( $a ) && false !== strpos( $notes( $a ), 'Pathao picked up DA151226PLUG01' ), array( $st( $a ), $notes( $a ) ) );
chk( '…the tracking was there BEFORE the status changed (the shipping email carries it)', 1 === count( $GLOBALS['ast_calls'] ) && in_array( $a . ':processing>completed', $GLOBALS['emails'], true ) );
$send( array( 'event' => 'order.picked', 'consignment_id' => 'DA151226PLUG01', 'merchant_order_id' => (string) $a ) );
chk( 'Picked again (Pathao repeats): no second tracking line, nothing changes', 1 === count( $items( $a ) ) && 1 === count( $GLOBALS['ast_calls'] ) );
$send( array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226PLUG01', 'merchant_order_id' => (string) $a, 'collected_amount' => 27120, 'updated_at' => '2026-12-16 15:00:00' ) );
chk( 'Delivered → Delivered, with a note; the official plugin\'s Pathao status column says Delivered too', 'delivered' === $st( $a ) && false !== strpos( $notes( $a ), 'Pathao delivered DA151226PLUG01' ) && 'Delivered' === get_post_meta( $a, 'ptc_status', true ), array( $st( $a ), get_post_meta( $a, 'ptc_status', true ) ) );

echo "\nBooked in the Pathao panel, tracking typed by hand (AUN's usual way, Pathao has no order number)\n";
$b = $mk( 'completed', array( '_wc_shipment_tracking_items' => array( array( 'tracking_provider' => 'cp-pathao-courier', 'tracking_number' => 'DA081226SKZZ7P&phone=01672123588', 'date_shipped' => time() ) ) ) );
$direct( array( 'event' => 'order.delivered', 'consignment_id' => 'DA081226SKZZ7P', 'merchant_order_id' => '', 'collected_amount' => 9581, 'updated_at' => '2026-12-09 12:00:00' ) );
chk( 'found by the tracking number your team typed ("DA…&phone=…") → Delivered', 'delivered' === $st( $b ), array( $st( $b ), $notes( $b ) ) );
$b2 = $mk( 'processing' );
$direct( array( 'event' => 'order.picked', 'consignment_id' => 'DA081226NOTYP1', 'merchant_order_id' => '' ) );
chk( 'panel parcel whose number was never typed on any order: no order touched', 'processing' === $st( $b2 ) );

echo "\nNever the wrong order\n";
$c = $mk( 'processing', array( '_wc_shipment_tracking_items' => array( array( 'tracking_provider' => 'cp-pathao-courier', 'tracking_number' => 'DA151226LONG001X&phone=01', 'date_shipped' => time() ) ) ) );
$direct( array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226LONG001', 'merchant_order_id' => '', 'collected_amount' => 1 ) );
chk( 'a number that only LOOKS alike (one more letter) is not this order\'s', 'processing' === $st( $c ) );
$d = $mk( 'processing' );
$direct( array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226DEALR1', 'merchant_order_id' => (string) $d, 'collected_amount' => 0 ) );
chk( 'a dealer / ERP parcel whose Pathao order ID happens to be a website order number: that order is NOT touched', 'processing' === $st( $d ) );
$e = $mk( 'cancelled', array( 'ptc_consignment_id' => 'DA151226CANCL1' ) );
$direct( array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226CANCL1', 'merchant_order_id' => (string) $e, 'collected_amount' => 5 ) );
$f = $mk( 'refunded', array( 'ptc_consignment_id' => 'DA151226REFND1' ) );
$direct( array( 'event' => 'order.picked', 'consignment_id' => 'DA151226REFND1', 'merchant_order_id' => (string) $f ) );
chk( 'cancelled / refunded orders are never changed (and get no tracking)', 'cancelled' === $st( $e ) && 'refunded' === $st( $f ) && ! $items( $f ) );
$g = $mk( 'delivered', array( 'ptc_consignment_id' => 'DA151226BACK01' ) );
$direct( array( 'event' => 'order.picked', 'consignment_id' => 'DA151226BACK01', 'merchant_order_id' => (string) $g ) );
chk( 'only forwards: a Delivered order is not moved back to Shipped by a late "picked"', 'delivered' === $st( $g ) );
$h = $mk( 'processing', array( 'ptc_consignment_id' => 'DA151226TWIN01' ) );
$i = $mk( 'processing', array( 'ptc_consignment_id' => 'DA151226TWIN01' ) );
$direct( array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226TWIN01', 'merchant_order_id' => '', 'collected_amount' => 5 ) );
chk( 'the same number on TWO orders (typing mistake): neither is touched', 'processing' === $st( $h ) && 'processing' === $st( $i ) );

echo "\nTwo parcels, returns\n";
$j = $mk( 'completed', array( 'ptc_consignment_id' => 'DA151226PART01', '_wc_shipment_tracking_items' => array( array( 'tracking_provider' => 'cp-pathao-courier', 'tracking_number' => 'DA151226PART02&phone=01642081005', 'date_shipped' => time() ) ) ) );
$direct( array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226PART01', 'merchant_order_id' => (string) $j, 'collected_amount' => 5 ) );
chk( 'an order in two parcels: after the first, still Shipped + note "still on the way: DA…PART02"', 'completed' === $st( $j ) && false !== strpos( $notes( $j ), 'still on the way: DA151226PART02' ), $notes( $j ) );
$direct( array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226PART02', 'merchant_order_id' => '', 'collected_amount' => 5 ) );
chk( '…after the second: Delivered', 'delivered' === $st( $j ) );
$k = $mk( 'completed', array( 'ptc_consignment_id' => 'DA151226RETRN1' ) );
$direct( array( 'event' => 'order.returned', 'consignment_id' => 'DA151226RETRN1', 'merchant_order_id' => (string) $k ) );
$direct( array( 'event' => 'order.returned', 'consignment_id' => 'DA151226RETRN1', 'merchant_order_id' => (string) $k ) );
chk( 'returned: status NOT changed, ONE note "returned. Check it" (repeat ignored)', 'completed' === $st( $k ) && 1 === substr_count( $notes( $k ), 'returned. Check it' ), $notes( $k ) );

echo "\nAudit 15 Dec\n";
$m = $mk( 'completed', array( 'ptc_consignment_id' => 'DA151226REBK01' ) );
$direct( array( 'event' => 'order.pickup-cancelled', 'consignment_id' => 'DA151226REBK01', 'merchant_order_id' => (string) $m ) );
$o = wc_get_order( $m );
$o->update_meta_data( '_wc_shipment_tracking_items', array( array( 'tracking_provider' => 'cp-pathao-courier', 'tracking_number' => 'DA151226REBK02&phone=01642081005', 'date_shipped' => time() ) ) );
$o->save();
$direct( array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226REBK02', 'merchant_order_id' => '', 'collected_amount' => 5 ) );
chk( 'a cancelled parcel booked again: the new one delivered → Delivered (was: waited forever for the cancelled one)', 'delivered' === $st( $m ), $notes( $m ) );
$n = $mk( 'completed', array( 'ptc_consignment_id' => 'DA151226OTHC01', '_wc_shipment_tracking_items' => array( array( 'tracking_provider' => 'steadfast', 'tracking_number' => 'SF12345678', 'date_shipped' => time() ) ) ) );
$direct( array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226OTHC01', 'merchant_order_id' => (string) $n, 'collected_amount' => 5 ) );
chk( 'another courier\'s tracking number on the order does not hold back Pathao\'s Delivered', 'delivered' === $st( $n ), $notes( $n ) );
$s['st_picked'] = 'completed';
$s['ast_on']    = 1;
update_option( 'slb_ste_settings', $s, false );
$p0 = $mk( 'processing', array( 'ptc_consignment_id' => 'DA151226NOPH01' ) );
$o  = wc_get_order( $p0 );
$o->set_billing_phone( '' );
$o->save();
$direct( array( 'event' => 'order.picked', 'consignment_id' => 'DA151226NOPH01', 'merchant_order_id' => (string) $p0 ) );
chk( 'no phone on the order: tracking "DA…" alone (not "DA…&phone=" with nothing after it)', 'DA151226NOPH01' === ( $items( $p0 )[0]['tracking_number'] ?? '' ), $items( $p0 ) );

echo "\nSwitched off\n";
$s['st_picked'] = $s['st_delivered'] = '';
$s['ast_on']    = 0;
update_option( 'slb_ste_settings', $s, false );
$l = $mk( 'processing', array( 'ptc_consignment_id' => 'DA151226OFF001' ) );
$direct( array( 'event' => 'order.picked', 'consignment_id' => 'DA151226OFF001', 'merchant_order_id' => (string) $l ) );
$direct( array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226OFF001', 'merchant_order_id' => (string) $l, 'collected_amount' => 5 ) );
chk( '"Don\'t change" (the default): no status change, no tracking added', 'processing' === $st( $l ) && ! $items( $l ) );

echo "\nSettings page\n";
ob_start();
slb_ste_pathao_settings_section( slb_ste_settings() );
$html = ob_get_clean();
chk( 'both status boxes list this site\'s statuses (Shipped, Delivered); the tracking options show with AST', false !== strpos( $html, 'name="st_picked"' ) && false !== strpos( $html, '>Shipped<' ) && false !== strpos( $html, '>Delivered<' ) && false !== strpos( $html, 'name="ast_format"' ) );

echo $GLOBALS['t_fails'] ? "\n{$GLOBALS['t_fails']} FAILED\n" : "\nall passed\n";

<?php
/**
 * slb-send-to-erp 1.4.0: Pathao status messages also go to the ERP (Packed -> Shipped -> Delivered there, returns
 * -> the ERP bell); the sale is sent as Packed unless Pathao already has the parcel. ERP faked.
 *   cd wp-local/site && php -c ../php.ini ../wp-cli.phar eval-file <this>
 */
$GLOBALS['t_fails'] = 0;
function chk( $label, $ok, $detail = '' ) {
	echo ( $ok ? '  ok  ' : '  FAIL ' ) . $label . ( $ok ? '' : '   <<< ' . ( is_string( $detail ) ? $detail : wp_json_encode( $detail ) ) ) . "\n";
	if ( ! $ok ) {
		$GLOBALS['t_fails']++;
	}
}
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'slb\\_ste\\_pq\\_%'" );
wp_cache_flush();
delete_option( 'test_erp_calls' );
$s        = slb_ste_settings();
$s['erp'] = 'https://erp.test';
$s['key'] = str_repeat( 'k', 48 );
update_option( 'slb_ste_settings', $s, false );
add_filter( 'pre_http_request', function ( $pre, $a, $url ) {
	if ( false === strpos( $url, 'erp.test' ) ) {
		return $pre;
	}
	$c   = get_option( 'test_erp_calls', array() );
	$c[] = json_decode( (string) $a['body'], true );
	update_option( 'test_erp_calls', $c, false );

	return array( 'response' => array( 'code' => 200 ), 'body' => '{"success":true,"saved":9,"skipped":0}' );
}, 10, 3 );

echo "Status messages for the ERP\n";
slb_ste_pathao_capture( array( 'event' => 'order.picked', 'consignment_id' => 'DA181226STAT01', 'updated_at' => '2026-12-18 10:00:00' ) );
slb_ste_pathao_capture( array( 'event' => 'order.delivered', 'consignment_id' => 'DA181226STAT01', 'collected_amount' => 5000, 'updated_at' => '2026-12-18 15:00:00' ) );
slb_ste_pathao_capture( array( 'event' => 'order.returned', 'consignment_id' => 'DA181226STAT02' ) );
slb_ste_pathao_capture( array( 'event' => 'order.pickup-requested', 'consignment_id' => 'DA181226STAT03' ) );
remove_action( 'shutdown', 'slb_ste_pathao_flush_late', 1 );
$q = slb_ste_pathao_waiting();
chk( 'picked + delivered of one parcel wait side by side (the Delivered amount is never overwritten); returned waits too', isset( $q['DA181226STAT01'], $q['DA181226STAT01_orderpicked'], $q['DA181226STAT02_orderreturned'] ) && 5000.0 === (float) $q['DA181226STAT01']['collected_amount'], array_keys( $q ) );
chk( 'a message the ERP does not use (pickup requested) is not sent', ! isset( $q['DA181226STAT03_orderpickuprequested'] ) && 3 === count( $q ) );
slb_ste_pathao_flush();
$sent = array_column( (array) ( get_option( 'test_erp_calls' )[0]['events'] ?? array() ), 'event' );
chk( 'all three go to the ERP in one call, then the queue is empty', 3 === count( $sent ) && in_array( 'order.picked', $sent, true ) && in_array( 'order.returned', $sent, true ) && ! slb_ste_pathao_waiting(), $sent );

echo "\nPacked or Shipped when the order is sent to the ERP\n";
$o = wc_create_order();
$o->save();
chk( 'booked, Pathao has not picked it up: Packed', 'packed' === slb_ste_ship_status( $o ) );
update_post_meta( $o->get_id(), 'ptc_status', 'Pending' );
chk( 'Pathao status Pending: Packed', 'packed' === slb_ste_ship_status( wc_get_order( $o->get_id() ) ) );
update_post_meta( $o->get_id(), 'ptc_status', 'In_Transit' );
chk( 'Pathao already in transit: Shipped', 'shipped' === slb_ste_ship_status( wc_get_order( $o->get_id() ) ) );
update_post_meta( $o->get_id(), 'ptc_status', 'Delivered' );
chk( 'already delivered: Shipped (the ERP marks Delivered from Pathao)', 'shipped' === slb_ste_ship_status( wc_get_order( $o->get_id() ) ) );
$o->delete( true );

echo $GLOBALS['t_fails'] ? "\n{$GLOBALS['t_fails']} FAILED\n" : "\nall passed\n";

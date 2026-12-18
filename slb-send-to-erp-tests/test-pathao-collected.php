<?php
/**
 * slb-send-to-erp 1.2.0: Pathao "Delivered" messages → the ERP. Runs on the WP bench with WooCommerce and the
 * OFFICIAL Pathao plugin (courier-woocommerce-plugin) active. The ERP is faked (pre_http_request).
 *   cd wp-local/site && php -c ../php.ini ../wp-cli.phar eval-file <this> [phase]
 * phase "" = main checks; "die1" + "die2" = a message for a parcel with no website order (the official
 * plugin ends the request with wp_send_json_error): it still reaches the ERP.
 */
$phase = $args[0] ?? '';
$GLOBALS['slb_test_fails'] = 0;
function chk( $label, $ok, $detail = '' ) {
	echo ( $ok ? '  ok  ' : '  FAIL ' ) . $label . ( $ok ? '' : '   <<< ' . ( is_string( $detail ) ? $detail : wp_json_encode( $detail ) ) ) . "\n";
	if ( ! $ok ) {
		$GLOBALS['slb_test_fails']++;
	}
}
// WP-CLI loads plugins inside a function, so the official plugin's top-level $orderEventsStatusMap is not a
// global here (on a live site it is). Rebuilt as the live site has it, from the plugin's own file.
if ( empty( $GLOBALS['orderEventsStatusMap'] ) ) {
	preg_match_all( "/'(order\.[a-z\-]+)'\s*=>\s*'([A-Za-z_]+)'/", file_get_contents( WP_PLUGIN_DIR . '/courier-woocommerce-plugin/plugin-api.php' ), $m );
	$GLOBALS['orderEventsStatusMap'] = array_combine( $m[1], $m[2] );
}

// the ERP, faked: records every call; 'erp_down' option = it does not answer
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		if ( false === strpos( $url, 'erp.test' ) ) {
			return $pre;
		}
		$calls   = get_option( 'test_erp_calls', array() );
		$calls[] = array( 'url' => $url, 'body' => json_decode( (string) ( $args['body'] ?? '' ), true ), 'key' => $args['headers']['X-AUN-Order-Key'] ?? '' );
		update_option( 'test_erp_calls', $calls, false );
		if ( get_option( 'test_erp_down' ) ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		}
		$n = count( (array) ( json_decode( (string) $args['body'], true )['events'] ?? array() ) );

		return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'body' => wp_json_encode( array( 'success' => true, 'saved' => $n, 'skipped' => 0 ) ), 'headers' => array(), 'cookies' => array() );
	},
	10,
	3
);
$send = function ( $route, $body, $sig ) {
	$r = new WP_REST_Request( 'POST', $route );
	$r->set_header( 'Content-Type', 'application/json' );
	if ( null !== $sig ) {
		$r->set_header( 'X-Pathao-Signature', $sig );
	}
	$r->set_body( wp_json_encode( $body ) );

	return rest_do_request( $r );
};
$queue = function () { return slb_ste_pathao_waiting(); };

if ( 'die1' === $phase ) {
	// a dealer parcel booked in the Pathao panel: no WooCommerce order 999999 -> the official plugin answers 404 and EXITS
	delete_option( 'test_erp_calls' );
	$send( '/ptc/v1/webhook', array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226PANEL1', 'merchant_order_id' => '999999', 'collected_amount' => 0, 'updated_at' => '2026-12-15 16:00:00' ), 'OFFICIAL-SECRET-123' );
	echo "not reached\n";
	return;
}
if ( 'die2' === $phase ) {
	$calls = get_option( 'test_erp_calls', array() );
	$ev    = $calls ? ( end( $calls )['body']['events'] ?? array() ) : array();
	chk( 'a parcel with NO website order (booked in the Pathao panel, collected ৳0): the official plugin ends the request, yet the ERP got it', $ev && 'DA151226PANEL1' === $ev[0]['consignment_id'] && 0.0 === (float) $ev[0]['collected_amount'], $calls );
	chk( '…and it left the queue', ! isset( $queue()['DA151226PANEL1'] ) );
	echo $GLOBALS['slb_test_fails'] ? "\n{$GLOBALS['slb_test_fails']} FAILED\n" : "\nall passed\n";
	return;
}

// ------------------------------------------------------------------ setup
( function () { global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'slb\\_ste\\_pq\\_%' OR option_name = 'slb_ste_pathao_queue'" ); wp_cache_flush(); } )();
delete_option( 'slb_ste_pathao_status' );
delete_option( 'test_erp_calls' );
delete_option( 'test_erp_down' );
$s                  = slb_ste_settings();
$s['erp']           = 'https://erp.test';
$s['key']           = str_repeat( 'k', 48 );
$s['pathao_secret'] = '';
update_option( 'slb_ste_settings', $s, false );
$own = slb_ste_pathao_secret();
update_option( 'pt_hms_settings', array( 'client_id' => 'x', 'client_secret' => 'y', 'webhook_secret' => 'OFFICIAL-SECRET-123' ) );
$order = wc_create_order();
$order->set_billing_first_name( 'Rahim' );
$order->save();
$oid = $order->get_id();
remove_action( 'shutdown', 'slb_ste_pathao_flush_late', 1 );
$noLate = function () { remove_action( 'shutdown', 'slb_ste_pathao_flush_late', 1 ); };

echo "This plugin's own address (Kohthai, Breo; or any site)\n";
chk( 'a secret is made once, 32 letters', 32 === strlen( $own ) && $own === slb_ste_pathao_secret() );
$r = $send( '/slb-ste/v1/pathao', array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226AAAAA1', 'collected_amount' => 9990 ), null );
chk( 'no signature: refused, nothing kept', $r->get_status() >= 401 && ! $queue(), $r->get_status() );
$r = $send( '/slb-ste/v1/pathao', array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226AAAAA1', 'collected_amount' => 9990 ), 'wrong' );
chk( 'wrong signature: refused, nothing kept', $r->get_status() >= 401 && ! $queue(), $r->get_status() );
$r = $send( '/slb-ste/v1/pathao', array( 'event' => 'webhook_integration' ), $own );
chk( 'Pathao\'s check when the webhook is saved: 202 + the header Pathao expects', 202 === $r->get_status() && 'f3992ecc-59da-4cbe-a049-a13da2018d51' === ( $r->get_headers()['X-Pathao-Merchant-Webhook-Integration-Secret'] ?? '' ), array( $r->get_status(), $r->get_headers() ) );
$r = $send( '/slb-ste/v1/pathao', array( 'event' => 'order.delivered', 'consignment_id' => 'da151226aaaaa1', 'merchant_order_id' => (string) $oid, 'collected_amount' => 9990, 'updated_at' => '2026-12-15 15:00:00' ), $own );
$noLate();
chk( 'a Delivered message: accepted (202) and kept for the ERP (number in capitals)', 202 === $r->get_status() && 9990.0 === $queue()['DA151226AAAAA1']['collected_amount'], array( $r->get_status(), $queue() ) );
chk( '…the official Pathao plugin got it too: the order\'s Pathao status is "Delivered"', 'Delivered' === get_post_meta( $oid, 'ptc_status', true ), get_post_meta( $oid, 'ptc_status', true ) );
slb_ste_pathao_flush();
$calls = get_option( 'test_erp_calls', array() );
$c     = end( $calls );
chk( 'passed to the ERP: /api/web-order/pathao-collected with the key, the parcel and 9,990', $c && 'https://erp.test/api/web-order/pathao-collected' === $c['url'] && str_repeat( 'k', 48 ) === $c['key']
	&& 'DA151226AAAAA1' === $c['body']['events'][0]['consignment_id'] && 9990.0 === (float) $c['body']['events'][0]['collected_amount'], $c );
chk( '…the ERP confirmed: the queue is empty, "Passed to the ERP" time shown', ! $queue() && '' !== slb_ste_pathao_status()['sent'] );
$n = count( get_option( 'test_erp_calls', array() ) );
$r = $send( '/slb-ste/v1/pathao', array( 'event' => 'order.in-transit', 'consignment_id' => 'DA151226AAAAA1', 'merchant_order_id' => (string) $oid ), $own );
$noLate();
chk( 'in transit (1.4.0): accepted, goes to the ERP as a status message (no amount); the official plugin still updates the status', 202 === $r->get_status() && array_keys( $queue() ) === array( 'DA151226AAAAA1_orderintransit' ) && 'In_Transit' === get_post_meta( $oid, 'ptc_status', true ), array_keys( $queue() ) );
slb_ste_pathao_flush();

echo "\nBeside the official Pathao plugin's own address (AUN: nothing to change in Pathao)\n";
$r = $send( '/ptc/v1/webhook', array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226BBBBB2', 'merchant_order_id' => (string) $oid, 'collected_amount' => 0, 'updated_at' => '2026-12-15 15:10:00' ), 'OFFICIAL-SECRET-123' );
$noLate();
chk( 'signed with the official plugin\'s secret: kept (a dealer\'s 0 too), and the official plugin answered as always', 0.0 === $queue()['DA151226BBBBB2']['collected_amount'] && 202 === $r->get_status() && 'Delivered' === get_post_meta( $oid, 'ptc_status', true ), array( $r->get_status(), $queue() ) );
chk( '…the settings page now says "nothing to set up"', ! empty( slb_ste_pathao_status()['via_official'] ) );
$r = $send( '/ptc/v1/webhook', array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226CCCCC3', 'merchant_order_id' => (string) $oid, 'collected_amount' => 500 ), 'forged' );
$noLate();
chk( 'a forged message to the official address: not kept, and the official plugin refuses it as before', ! isset( $queue()['DA151226CCCCC3'] ) && $r->get_status() >= 401, $r->get_status() );

echo "\nThe ERP away\n";
update_option( 'test_erp_down', 1 );
slb_ste_pathao_flush();
$st = slb_ste_pathao_status();
chk( 'ERP not answering: the message stays in the queue, the error is shown', isset( $queue()['DA151226BBBBB2'] ) && false !== strpos( $st['error'], 'did not answer in time' ), $st );
$send( '/slb-ste/v1/pathao', array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226BBBBB2', 'merchant_order_id' => (string) $oid, 'collected_amount' => 5, 'updated_at' => '2026-12-15 15:20:00' ), $own );
$noLate();
chk( 'a newer message for the same parcel replaces the waiting one (one Delivered per parcel)', 5.0 === $queue()['DA151226BBBBB2']['collected_amount'] && 1 === count( array_filter( array_keys( $queue() ), function ( $k ) { return 0 === strpos( $k, 'DA151226BBBBB2' ) && false === strpos( $k, '_' ); } ) ), array_keys( $queue() ) );
delete_option( 'test_erp_down' );
chk( 'the hourly retry is scheduled', (bool) wp_next_scheduled( 'slb_ste_pathao_retry' ) );
do_action( 'slb_ste_pathao_retry' );
chk( 'ERP back: the hourly retry sends it, the queue empties, the error clears', ! $queue() && '' === slb_ste_pathao_status()['error'] );
// a newer message arriving WHILE a batch is on its way stays for the next round
update_option( SLB_STE_PQ . 'DA151226DDDDD4', array( 'consignment_id' => 'DA151226DDDDD4', 'collected_amount' => 100.0, 'event' => 'order.delivered', 'updated_at' => '1', 'merchant_order_id' => '' ), false );
add_filter(
	'pre_http_request',
	$mid = function ( $pre, $args, $url ) {
		$e                     = get_option( SLB_STE_PQ . 'DA151226DDDDD4' );
		$e['collected_amount'] = 200.0;   // the newer message came in during the call
		update_option( SLB_STE_PQ . 'DA151226DDDDD4', $e, false );

		return $pre;
	},
	5,
	3
);
slb_ste_pathao_flush();
remove_filter( 'pre_http_request', $mid, 5 );
chk( 'a newer message that arrived during the send is NOT dropped', 200.0 === ( $queue()['DA151226DDDDD4']['collected_amount'] ?? null ), $queue() );
slb_ste_pathao_flush();
chk( '…and goes on the next round', ! $queue() );

echo "\nAudit 15 Dec: two messages at the same moment\n";
// another request saves parcel B while this one is saving parcel A (Pathao sends in bursts)
add_filter(
	'pre_update_option_' . SLB_STE_PQ . 'DA151226RACEA1',
	$other = function ( $new ) {
		update_option( SLB_STE_PQ . 'DA151226RACEB2', array( 'consignment_id' => 'DA151226RACEB2', 'collected_amount' => 500.0, 'event' => 'order.delivered', 'updated_at' => '', 'merchant_order_id' => '' ), false );

		return $new;
	}
);
slb_ste_pathao_capture( array( 'event' => 'order.delivered', 'consignment_id' => 'DA151226RACEA1', 'collected_amount' => 900 ) );
remove_action( 'shutdown', 'slb_ste_pathao_flush_late', 1 );
remove_filter( 'pre_update_option_' . SLB_STE_PQ . 'DA151226RACEA1', $other );
$q = $queue();
chk( 'both are kept (was: the second save overwrote the first, one Delivered message lost)', isset( $q['DA151226RACEA1'], $q['DA151226RACEB2'] ), array_keys( $q ) );
( function () { global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'slb\\_ste\\_pq\\_%' OR option_name = 'slb_ste_pathao_queue'" ); wp_cache_flush(); } )();
update_option( 'slb_ste_pathao_queue', array( 'DA151226OLDQ01' => array( 'consignment_id' => 'DA151226OLDQ01', 'collected_amount' => 7.0, 'event' => 'order.delivered', 'updated_at' => '', 'merchant_order_id' => '' ) ), false );
chk( 'what 1.2.0 / 1.3.0 left waiting is moved over, not lost', 7.0 === ( $queue()['DA151226OLDQ01']['collected_amount'] ?? null ) && false === get_option( 'slb_ste_pathao_queue' ) );
( function () { global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'slb\\_ste\\_pq\\_%' OR option_name = 'slb_ste_pathao_queue'" ); wp_cache_flush(); } )();
slb_ste_pathao_capture( array( 'event' => 'order.in-transit', 'consignment_id' => 'DA151226LAST01' ) );
chk( 'the settings page shows the last message of ANY kind (proof the line works on quiet days)', false !== strpos( slb_ste_pathao_status()['last'], 'order.in-transit DA151226LAST01' ), slb_ste_pathao_status() );

echo "\nSettings page\n";
delete_option( 'slb_ste_pathao_status' );
ob_start();
slb_ste_pathao_settings_section( slb_ste_settings() );
$html = ob_get_clean();
chk( 'until a message has come in through the official address: shows the Callback URL + secret to type into Pathao', false !== strpos( $html, rest_url( 'slb-ste/v1/pathao' ) ) && false !== strpos( $html, $own ) && false !== strpos( $html, 'handed on to it too' ) );

echo $GLOBALS['slb_test_fails'] ? "\n{$GLOBALS['slb_test_fails']} FAILED\n" : "\nall passed\n";

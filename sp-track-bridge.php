<?php
/**
 * Browser-test bridge for the spare-parts TRACKING page: answers one admin-ajax call with the
 * real plugin code. SP_CALL='{"ip":"..","post":{...}}'  -> prints "\n@@JSON@@" + the answer.
 * SP_CALL='{"dump":"en"}' writes tests/out/sp-track-en.html (the shortcode's HTML).
 * SP_CALL='{"wipe":1}' forgets limits and codes. Bench requests SP-2026-BENCH1/2 are made on demand.
 */
$call = json_decode( (string) getenv( 'SP_CALL' ), true );
global $wpdb;
if ( ! empty( $call['dump'] ) ) {
	$lang = 'bn' === $call['dump'] ? 'bn' : 'en';
	add_filter( 'aun_sp_language', function () use ( $lang ) { return $lang; } );
	file_put_contents( __DIR__ . "/out/sp-track-$lang.html", do_shortcode( '[aun_spare_parts_tracking]' ) );
	echo "dumped $lang\n";
	return;
}
if ( ! empty( $call['wipe'] ) ) {
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%aun\\_app\\_otp\\_%' OR option_name LIKE '%\\_transient\\_%aun\\_sp\\_rl%'" );
	wp_cache_flush();
	echo "wiped\n";
	return;
}
$t_req  = AUN_SP_Install::table( 'requests' );
$t_item = AUN_SP_Install::table( 'request_items' );
foreach ( array( array( 'SP-2026-BENCH1', '01799550009', 'in_progress' ), array( 'SP-2026-BENCH2', '8801799550009', 'closed' ) ) as $f ) {
	if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t_req WHERE ref = %s", $f[0] ) ) ) {
		$wpdb->insert( $t_req, array( 'ref' => $f[0], 'customer_name' => 'Bench Customer', 'phone_current' => $f[1], 'model' => 'AUN A45 Pro', 'overall_status' => $f[2], 'created_at' => current_time( 'mysql' ) ) );
		$wpdb->insert( $t_item, array( 'request_id' => (int) $wpdb->insert_id, 'part_type' => 'lcd', 'part_label' => 'LCD screen', 'qty' => 1, 'line_status' => 'closed' === $f[2] ? 'delivered' : 'pending', 'unit_price' => 0 ) );
	}
}
class SpBridgeDie extends Exception {}
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_ajax_handler', function () { return function () { throw new SpBridgeDie(); }; } );
$_SERVER['REMOTE_ADDR'] = (string) ( $call['ip'] ?? '198.51.100.1' );
$_POST = (array) ( $call['post'] ?? array() );
$_POST['_nonce'] = wp_create_nonce( 'aun_sp_public' );
$action = (string) ( $_POST['action'] ?? '' );
ob_start();
try {
	if ( 'aun_sp_track' === $action ) { ( new AUN_SP_Tracking() )->ajax_track(); } else { echo '{"success":true,"data":{}}'; }
} catch ( SpBridgeDie $e ) {}
echo "\n@@JSON@@" . ob_get_clean();

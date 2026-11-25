<?php
/**
 * Warranty 3.0.4 + SLB ERP Sync 1.1.1 — a listed serial WITHOUT a supply date.
 *
 * Owner's report (2026-11-05): a serial sold to a dealer on 10 Jan 2026 left the
 * purchase-date picker unlimited. Serials added with "Paste serials" (no date, no
 * model) or a CSV without dates had no supply date, and the hourly sync skipped them
 * because they already existed, so the date limit, the 180-day check and the app's
 * limit never worked for them.
 *
 * Run:  cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file tests/test-serial-missing-date.php --skip-themes
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
function section( $t ) { echo "\n$t\n"; }

if ( ! function_exists( 'slb_wr_fill_from_erp' ) ) { echo "warranty 3.0.4 not active\n"; exit( 1 ); }
if ( ! function_exists( 'slb_sync_run' ) ) {
	require_once 'C:/Users/Jobayer Hossain/Downloads/Claude session/slb-erp-sync.php';
}
slb_sync_activate();

global $wpdb;
$p        = $wpdb->prefix;
$tag      = wp_rand( 1000, 9999 );
$old_sync = get_option( 'slb_sync_settings', [] );
update_option( 'slb_sync_settings', array_merge( (array) $old_sync, [ 'erp_base_url' => 'https://erp.test', 'erp_secret' => 'x', 'dealer_group_id' => 5 ] ) );

// The ERP, scripted: the app's per-serial lookup and the sync's dealer-serial list.
$GLOBALS['erp'] = []; $GLOBALS['erp_down'] = false; $GLOBALS['erp_calls'] = 0; $GLOBALS['sync_rows'] = [];
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$reply = function ( $code, $body ) { return [ 'response' => [ 'code' => $code, 'message' => '' ], 'body' => $body, 'headers' => [], 'cookies' => [] ]; };
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
	if ( false !== strpos( (string) $url, 'app-lookup/serial' ) ) {
		$GLOBALS['erp_calls']++;
		if ( $GLOBALS['erp_down'] ) { return $reply( 503, 'down' ); }
		$row = $GLOBALS['erp'][ $q['serial'] ?? '' ] ?? null;
		return $reply( 200, wp_json_encode( [ 'success' => true, 'found' => (bool) $row, 'data' => $row ] ) );
	}
	if ( false !== strpos( (string) $url, 'warranty-serials' ) ) {
		return $reply( 200, wp_json_encode( [ 'success' => true, 'data' => $GLOBALS['sync_rows'], 'rows' => count( $GLOBALS['sync_rows'] ), 'has_more' => false ] ) );
	}
	return $reply( 200, '{"success":true,"data":[]}' );
}, 1, 3 );

// Records: a dealer and a model, both linked to their ERP ids.
$wpdb->insert( "{$p}slb_distributors", [ 'name' => 'MD Dealer ' . $tag, 'address' => 'Mirpur', 'erp_customer_id' => 7000 + $tag ] ); $dist = (int) $wpdb->insert_id;
$wpdb->insert( "{$p}slb_products", [ 'name' => 'AUN MD ' . $tag, 'erp_product_id' => 6000 + $tag ] ); $prod = (int) $wpdb->insert_id;
$wpdb->insert( "{$p}slb_products", [ 'name' => 'AUN MD Other ' . $tag, 'erp_product_id' => 6500 + $tag ] ); $prod2 = (int) $wpdb->insert_id;

$serials = [];
$sn = function ( $n ) use ( $tag, &$serials ) { $s = '8' . str_pad( (string) ( $tag * 100 + $n ), 11, '0', STR_PAD_LEFT ); $serials[] = $s; return $s; };
$listed = function ( $serial, $shipped, $prod_id, $dist_id, $source ) use ( $wpdb, $p ) {
	$wpdb->insert( "{$p}slb_serials", [ 'serial' => $serial, 'product_id' => $prod_id, 'distributor_id' => $dist_id, 'shipped_date' => $shipped, 'source' => $source ] );
};
$erp_sale = function ( $serial, $date, $erp_prod, $group = 5 ) use ( $tag ) {
	$GLOBALS['erp'][ $serial ] = [ 'serial' => $serial, 'sale_date' => $date . ' 11:20:00', 'contact_id' => 7000 + $tag, 'customer_group_id' => $group, 'product_id' => $erp_prod ];
};
$row = function ( $serial ) use ( $wpdb, $p ) { wp_cache_flush(); return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$p}slb_serials WHERE serial = %s", $serial ) ); };
$fresh = function ( $serial ) { delete_transient( 'aun_app_erp_s_' . md5( strtoupper( $serial ) ) ); };
$min = function ( $serial ) { $l = slb_wr_lookup( $serial ); return [ $l['state'], slb_wr_min_date( $l['record'] ), $l['record']['model'] ?? '' ]; };

// ------------------------------------------------------------------------------------
section( 'Website form: a serial added with "Paste serials" (no date, no model)' );
$a = $sn( 1 );
$listed( $a, null, null, $dist, 'manual' );
$erp_sale( $a, '2026-01-10', 6000 + $tag );
$c0 = $GLOBALS['erp_calls'];
[ $state, $m, $model ] = $min( $a );
ok( 'dealer' === $state, 'it is still a dealer unit (shop known from the list)' );
ok( '2026-01-10' === $m, "the date picker starts on the day we supplied the dealer, from the ERP: $m (was 2015-01-01 = unlimited)" );
ok( 'AUN MD ' . $tag === $model, 'the model the paste left empty is filled in too: ' . $model );
$r = $row( $a );
ok( '2026-01-10' === $r->shipped_date && (int) $r->product_id === $prod, 'both are SAVED on the serial (the app and the 180-day check read them there)' );
ok( (int) $r->distributor_id === $dist && 'manual' === $r->source, 'nothing else on the row changed (shop, source)' );
$c1 = $GLOBALS['erp_calls'];
ok( $c1 - $c0 === 1, 'the first lookup asked the ERP exactly once (the fill reuses the cached answer of the direct-sale check)' );
$fresh( $a );
$rec = slb_wr_record( $a );
ok( '2026-01-10' === $rec['shipped'] && $GLOBALS['erp_calls'] === $c1, 'from then on the record has the date by itself: the fill does not ask the ERP again' );

section( 'Website form: what must NOT change' );
$b = $sn( 2 );
$listed( $b, '2026-03-01', $prod, $dist, 'erp_sync' );
$erp_sale( $b, '2026-02-01', 6500 + $tag );
$fresh( $b ); $c = $GLOBALS['erp_calls'];
$rec = slb_wr_record( $b );
ok( '2026-03-01' === $rec['shipped'] && $GLOBALS['erp_calls'] === $c, 'a serial that already has its date and model: the fill never asks the ERP' );
[ , $m ] = $min( $b );
$r = $row( $b );
ok( '2026-03-01' === $m && '2026-03-01' === $r->shipped_date && (int) $r->product_id === $prod, 'and the lookup leaves it exactly as it was (ERP says 1 Feb + another model: ignored)' );

$cc = $sn( 3 );
$listed( $cc, '2026-04-04', null, $dist, 'csv' );
$erp_sale( $cc, '2026-02-02', 6000 + $tag );
$fresh( $cc );
[ , $m, $model ] = $min( $cc );
$r = $row( $cc );
ok( '2026-04-04' === $m && '2026-04-04' === $r->shipped_date, 'has a date but no model: the date we have is KEPT even though the ERP says another' );
ok( (int) $r->product_id === $prod && 'AUN MD ' . $tag === $model, 'and only the missing model is filled in' );

$d = $sn( 4 );
$listed( $d, null, null, $dist, 'manual' );
$erp_sale( $d, '2026-01-15', 6000 + $tag );
$fresh( $d ); $GLOBALS['erp_down'] = true;
[ $state, $m ] = $min( $d );
$r = $row( $d );
ok( 'dealer' === $state && '2015-01-01' === $m && null === $r->shipped_date, 'ERP down: the form still works (no limit, as before), nothing saved' );
$GLOBALS['erp_down'] = false; $fresh( $d );
[ , $m ] = $min( $d );
ok( '2026-01-15' === $m, 'and the next lookup once the ERP is back fills it in' );

$e = $sn( 5 );
$listed( $e, null, null, $dist, 'manual' );
$erp_sale( $e, '2026-01-20', 6000 + $tag, 9 );   // sold to a customer, not a dealer
$fresh( $e );
[ , $m ] = $min( $e );
ok( '2015-01-01' === $m && null === $row( $e )->shipped_date, 'ERP says it was not a dealer sale: nothing is taken from it' );

$f = $sn( 6 );
$listed( $f, '0000-00-00', $prod, $dist, 'csv' );
$erp_sale( $f, '2026-01-25', 6000 + $tag );
$fresh( $f );
[ , $m ] = $min( $f );
ok( '2026-01-25' === $m, 'a CSV "0000-00-00" date counts as missing: filled in' );

// ------------------------------------------------------------------------------------
section( 'SLB ERP Sync: the Backfill now fills in old serials instead of skipping them' );
$g = $sn( 7 ); $h = $sn( 8 ); $i = $sn( 9 ); $j = $sn( 10 );
$listed( $g, null, null, $dist, 'manual' );          // pasted: no date, no model
$listed( $h, '2026-02-10', $prod, $dist, 'erp_sync' ); // complete
$listed( $i, '2026-02-11', $prod, null, 'erp_sync' );  // synced before its dealer was linked
$item = function ( $serial, $date, $erp_prod ) use ( $tag ) {
	return [ 'serial' => $serial, 'sale_date' => $date . ' 10:00:00', 'contact_id' => 7000 + $tag, 'dealer_name' => 'MD Dealer', 'product_id' => $erp_prod, 'product_sku' => 'SKU' ];
};
$GLOBALS['sync_rows'] = [ $item( $g, '2026-01-10', 6000 + $tag ), $item( $h, '2026-01-01', 6500 + $tag ), $item( $i, '2026-02-11', 6000 + $tag ), $item( $j, '2026-03-03', 6000 + $tag ) ];
$res = slb_sync_run( slb_sync_get_settings(), '2026-01-01' );
ok( is_array( $res ) && 1 === $res['new'] && 2 === $res['filled'] && 3 === $res['skipped'], 'result: 1 new, 2 old serials filled in, 3 already listed (' . wp_json_encode( $res ) . ')' );
$r = $row( $g );
ok( '2026-01-10' === $r->shipped_date && (int) $r->product_id === $prod, 'the pasted serial got its supply date and model' );
$r = $row( $h );
ok( '2026-02-10' === $r->shipped_date && (int) $r->product_id === $prod, 'a complete serial is NOT overwritten (date and model stay)' );
ok( (int) $row( $i )->distributor_id === $dist, 'a serial synced before its dealer was linked gets the shop' );
$r = $row( $j );
ok( $r && '2026-03-03' === $r->shipped_date && 'erp_sync' === $r->source, 'a new serial is still imported as before' );
wp_cache_flush();
$log = $wpdb->get_row( "SELECT * FROM {$p}slb_sync_log ORDER BY id DESC LIMIT 1" );
ok( $log && false !== strpos( (string) $log->message, 'Filled in the missing date / model / shop on 2 serials' ), 'the sync log says how many were filled in: ' . ( $log ? $log->message : '-' ) );
$res2 = slb_sync_run( slb_sync_get_settings(), '2026-01-01' );
ok( 0 === $res2['new'] && 0 === $res2['filled'], 'running it again changes nothing (safe to repeat)' );

// ------------------------------------------------------------------------------------
foreach ( $serials as $s ) { $wpdb->delete( "{$p}slb_serials", [ 'serial' => $s ] ); delete_transient( 'aun_app_erp_s_' . md5( $s ) ); }
$wpdb->delete( "{$p}slb_distributors", [ 'id' => $dist ] );
foreach ( [ $prod, $prod2 ] as $x ) { $wpdb->delete( "{$p}slb_products", [ 'id' => $x ] ); }
$wpdb->query( $wpdb->prepare( "DELETE FROM {$p}slb_sync_log WHERE serials_total = %d AND erp_since = %s", 4, '2026-01-01' ) );
update_option( 'slb_sync_settings', $old_sync );
echo "\n== serial-missing-date: {$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";

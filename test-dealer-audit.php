<?php
/**
 * AUDIT of 3.2.0 / 1.126.0 — findings, each proven here first — "the dealer comes from our records, never the customer".
 *
 *  1. App (new version): no dealer sent -> dealer from the serial's record, approved.
 *  2. App (old version): the locked dealer id it still sends -> same, no extra note.
 *  3. App (old version): a DIFFERENT dealer named -> mismatch (wrong-serial warning kept).
 *  4. App: serial not in our records, "other shop" text -> not_found, no shop saved, claim noted.
 *  5. App: listed serial without a dealer -> the lookup fills it from the ERP and shows it;
 *     the registration saves it.
 *  6. App: ERP dealer not in the Dealers list (erp_live) -> held for a person.
 *  7. Dealers admin page: ERP status + button, delete refused for a dealer in use,
 *     allowed for an unused one; the dropdown / add form are folded while the fill works.
 *
 * Run: php -c php.ini wp-cli.phar --path=site eval-file tests/test-dealer-from-records.php --skip-themes
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l, $dbg = null ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; if ( null !== $dbg ) { echo '        ' . substr( print_r( $dbg, true ), 0, 600 ) . "\n"; } } }
function section( $t ) { echo "\n$t\n"; }

if ( ! function_exists( 'slb_register' ) || ! function_exists( 'slb_fill_missing_dealer' ) || ! class_exists( 'AUN_App_Warranty' ) ) { echo "plugins not active (or not 3.2.0)\n"; exit( 1 ); }

global $wpdb;
$p   = $wpdb->prefix;
$tag = wp_rand( 1000, 9999 ); $GLOBALS['tagn'] = $tag;
$old_opts = get_option( 'slb_warranty_opts', [] ); $old_sync = get_option( 'slb_sync_settings', [] );
$opts = (array) $old_opts; $opts['alpha_api_key'] = 'BENCH'; $opts['auto_approve_rule'] = 'match_serial_and_distributor';
update_option( 'slb_warranty_opts', $opts );
update_option( 'slb_sync_settings', array_merge( (array) $old_sync, [ 'erp_base_url' => 'https://erp.test', 'erp_secret' => 'x', 'dealer_group_id' => 5 ] ) );
$old_app_erp = get_option( AUN_APP_API_OPTION );
update_option( AUN_APP_API_OPTION, array_merge( (array) $old_app_erp, [ 'erp_base_url' => 'https://erp.test', 'erp_secret' => 'x', 'erp_dealer_group_id' => 5 ] ) );
$old_dir = get_option( 'aun_app_erp_directory_last' );

$GLOBALS['erp'] = []; $GLOBALS['sms'] = []; $GLOBALS['dir_calls'] = 0;
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$reply = function ( $code, $body ) { return [ 'response' => [ 'code' => $code, 'message' => '' ], 'body' => $body, 'headers' => [], 'cookies' => [] ]; };
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
	if ( false !== strpos( (string) $url, 'app-lookup/serial' ) ) {
		$row = $GLOBALS['erp'][ $q['serial'] ?? '' ] ?? null;
		return $reply( 200, wp_json_encode( [ 'success' => true, 'found' => (bool) $row, 'data' => $row ] ) );
	}
	if ( false !== strpos( (string) $url, 'app-lookup/directory' ) ) {
		$GLOBALS['dir_calls']++;
		return $reply( 200, wp_json_encode( [ 'success' => true, 'data' => [ 'dealers' => [], 'products' => [] ] ] ) );
	}
	if ( false !== strpos( (string) $url, 'sms.net.bd' ) ) {
		return $reply( 200, '{"error":0,"msg":"ok"}' );
	}
	return $reply( 200, '{"success":true,"data":[]}' );
}, 1, 3 );
add_filter( 'pre_wp_mail', '__return_true', 1 );

$cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$p}slb_distributors" );
if ( ! in_array( 'erp_customer_id', $cols, true ) ) { AUN_App_Directory::ensure_columns(); }
$dealer = 'DFR Dealer ' . $tag; $other = 'DFR Other ' . $tag; $model = 'AUN DFR ' . $tag;
$wpdb->insert( "{$p}slb_distributors", [ 'name' => $dealer, 'address' => 'Mirpur', 'erp_customer_id' => 60000 + $tag ] ); $dist = (int) $wpdb->insert_id;
$wpdb->insert( "{$p}slb_distributors", [ 'name' => $other ] ); $dist2 = (int) $wpdb->insert_id;
$wpdb->insert( "{$p}slb_distributors", [ 'name' => 'DFR Unused ' . $tag ] ); $dist3 = (int) $wpdb->insert_id;
$wpdb->insert( "{$p}slb_products", [ 'name' => $model ] ); $prod = (int) $wpdb->insert_id;
$shipped = gmdate( 'Y-m-d', strtotime( '-20 days' ) ); $bought = gmdate( 'Y-m-d', strtotime( '-5 days' ) );
foreach ( [ 'prod', 'model', 'shipped', 'bought' ] as $g ) { $GLOBALS[ $g ] = $$g; }

$GLOBALS['serials'] = [];
function sn( $n ) { $s = '7' . str_pad( (string) ( $GLOBALS['tagn'] * 100 + $n ), 11, '0', STR_PAD_LEFT ); $GLOBALS['serials'][] = $s; return $s; }
function stock( $serial, $dist, $source = 'bench' ) {
	global $wpdb;
	$wpdb->insert( $wpdb->prefix . 'slb_serials', [ 'serial' => $serial, 'product_id' => $GLOBALS['prod'], 'distributor_id' => $dist, 'shipped_date' => $GLOBALS['shipped'], 'source' => $source ] );
}
function erp( $serial, $contact ) {
	$GLOBALS['erp'][ $serial ] = [ 'serial' => $serial, 'sale_date' => $GLOBALS['shipped'] . ' 10:00:00', 'invoice_no' => 'SLA-D', 'contact_id' => $contact, 'contact_name' => 'ERP spelling', 'contact_mobile' => '01700000050', 'customer_group_id' => 5, 'product_id' => 70, 'product_name' => $GLOBALS['model'] ];
}
function app_reg( $serial, $phone, $dist_id = 0, $dealer_text = '' ) {
	return AUN_App_Warranty::register_device( [ 'user_id' => 0, 'customer_name' => 'App User', 'phone' => $phone, 'account_phone' => $phone, 'email' => '', 'serial' => $serial,
		'model' => $GLOBALS['model'], 'distributor_id' => $dist_id, 'dealer_name' => $dealer_text, 'purchase_date' => $GLOBALS['bought'], 'invoice_no' => 'M1', 'invoice_file' => 'https://bench/inv.jpg' ] );
}
function reg_row( $s ) { global $wpdb; return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}slb_registrations WHERE serial = %s", $s ) ); }


section( 'F1. A shop typed as free text is not evidence of a wrong serial' );
// Old app "Other shop": a customer who bought from a small retail shop types ITS name,
// while our record names the distributor that supplied it. Not a contradiction.
$f1 = sn( 1 ); stock( $f1, $dist );
app_reg( $f1, '01811000101', 0, 'Rahman Electronics, Tangail' );
$r = reg_row( $f1 );
ok( $r && 'approved' === $r->status && $dealer === $r->dealer_name, 'free-text shop + our dealer on record: approved with OUR dealer (was: mismatch)', $r );
ok( $r && false !== strpos( (string) $r->notes, 'Rahman Electronics' ), 'their words still noted for staff' );
// A different LIST dealer picked is still the wrong-serial warning.
$f1b = sn( 2 ); stock( $f1b, $dist );
app_reg( $f1b, '01811000102', $dist2 );
ok( 'mismatch' === reg_row( $f1b )->status, 'a DIFFERENT dealer picked from the list: still mismatch' );
// Spare-parts form: sends the ERP contact name as text when it had no list id.
$f1c = sn( 3 ); stock( $f1c, $dist );
app_reg( $f1c, '01811000103', 0, 'ERP Spelling Of The Dealer Ltd' );
ok( 'approved' === reg_row( $f1c )->status, 'spare-parts style call (ERP spelling as text): approved, not mismatch' );

section( 'F2a. Dealer AND model unknown, only the dealer gets added: stays held' );
$f2m = sn( 6 ); $GLOBALS['erp'][ $f2m ] = [ 'serial' => $f2m, 'sale_date' => $shipped . ' 10:00:00', 'invoice_no' => 'SLA-D', 'contact_id' => 779000 + $tag, 'contact_name' => 'X', 'contact_mobile' => '0170', 'customer_group_id' => 5, 'product_id' => 99999, 'product_name' => 'Unknown model' ];
app_reg( $f2m, '01811000106' );
$wpdb->insert( "{$p}slb_distributors", [ 'name' => 'DFR Late ' . $tag, 'erp_customer_id' => 779000 + $tag ] ); $dist4 = (int) $wpdb->insert_id;
delete_transient( 'slb_dealer_try_' . md5( $f2m ) );
slb_reconcile_pending_registrations( null, 500 );
ok( 'pending' === reg_row( $f2m )->status && false !== strpos( reg_row( $f2m )->notes, '[HELD FOR REVIEW]' ), 'model still unknown: stays with staff' );
$wpdb->delete( "{$p}slb_distributors", [ 'id' => $dist4 ] );

section( 'F2. Held only because the dealer was not in the list yet: re-checked automatically' );
$f2 = sn( 4 ); $wpdb->update( "{$p}slb_products", [ 'erp_product_id' => 70 ], [ 'id' => $prod ] ); erp( $f2, 777000 + $tag );   // ERP dealer not in the Dealers list
app_reg( $f2, '01811000104' );
$r = reg_row( $f2 );
ok( $r && 'pending' === $r->status && false !== strpos( (string) $r->notes, 'lists do not have yet' ), 'held, as designed (nothing to compare with)', $r );
// Next day: the dealer is in the list now (ERP fill), linked by its ERP id.
$wpdb->update( "{$p}slb_distributors", [ 'erp_customer_id' => 777000 + $tag ], [ 'id' => $dist2 ] );
delete_transient( 'slb_dealer_try_' . md5( $f2 ) );
slb_reconcile_pending_registrations( null, 500 );
$r = reg_row( $f2 );
ok( $r && 'approved' === $r->status && (int) $dist2 === (int) $r->distributor_id, 'the nightly re-check approves it once the dealer is known (was: waited for staff forever)', $r );
// A row held for ANOTHER reason too must stay held.
$f2b = sn( 5 ); erp( $f2b, 778000 + $tag );
app_reg( $f2b, '01811000105' );
$wpdb->query( $wpdb->prepare( "UPDATE {$p}slb_registrations SET notes = CONCAT( notes, ' | [HELD FOR REVIEW] Purchase date X is BEFORE the dealer received this unit' ) WHERE serial = %s", $f2b ) );
$wpdb->update( "{$p}slb_distributors", [ 'erp_customer_id' => 778000 + $tag ], [ 'id' => $dist3 ] );
delete_transient( 'slb_dealer_try_' . md5( $f2b ) );
slb_reconcile_pending_registrations( null, 500 );
ok( 'approved' !== reg_row( $f2b )->status, 'held for a second reason as well: stays with staff' );
// --------------------------------------------------------------------------- cleanup
foreach ( $GLOBALS['serials'] as $s ) {
	$wpdb->delete( "{$p}slb_registrations", [ 'serial' => $s ] );
	$wpdb->delete( "{$p}slb_serials", [ 'serial' => $s ] );
	if ( class_exists( 'AUN_App_Transfers' ) ) { $wpdb->delete( AUN_App_Transfers::table(), [ 'serial' => $s ] ); }
	delete_transient( 'aun_app_erp_s_' . md5( strtoupper( $s ) ) );
	delete_transient( 'slb_dealer_try_' . md5( $s ) );
}
foreach ( [ $dist, $dist2, $dist3 ] as $id ) { $wpdb->delete( "{$p}slb_distributors", [ 'id' => $id ] ); }
$wpdb->delete( "{$p}slb_products", [ 'id' => $prod ] );
delete_transient( 'slb_pull_dir_refresh' );
update_option( 'slb_warranty_opts', $old_opts ); update_option( 'slb_sync_settings', $old_sync ); update_option( AUN_APP_API_OPTION, $old_app_erp );
false === $old_dir ? delete_option( 'aun_app_erp_directory_last' ) : update_option( 'aun_app_erp_directory_last', $old_dir, false );

echo "\n{$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";

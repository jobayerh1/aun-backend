<?php
/**
 * Warranty 3.2.0 + AUN App API 1.126.0 — "the dealer comes from our records, never the customer".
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

section( '1. New app: sends no dealer at all' );
$s1 = sn( 1 ); stock( $s1, $dist );
$res = app_reg( $s1, '01811000001' );
$r = reg_row( $s1 );
ok( ! empty( $res['ok'] ), 'accepted — the dealer is no longer required from the app', $res );
ok( $r && 'approved' === $r->status && $dealer === $r->dealer_name && (int) $dist === (int) $r->distributor_id, 'approved, with the dealer from the serial\'s record', $r );
ok( $r && false === strpos( (string) $r->notes, 'Customer named' ), 'nothing to note' );

section( '2. Old app: sends the dealer it showed locked' );
$s2 = sn( 2 ); stock( $s2, $dist );
app_reg( $s2, '01811000002', $dist );
$r = reg_row( $s2 );
ok( $r && 'approved' === $r->status && $dealer === $r->dealer_name && false === strpos( (string) $r->notes, 'Customer named' ), 'approved, no note (same dealer)', $r );

section( '3. Old app: names a DIFFERENT dealer (the wrong-serial warning)' );
$s3 = sn( 3 ); stock( $s3, $dist );
app_reg( $s3, '01811000003', $dist2 );
$r = reg_row( $s3 );
ok( $r && 'mismatch' === $r->status && false !== strpos( (string) $r->notes, 'SHOP MISMATCH' ), 'held as mismatch, reason stated', $r );
ok( $r && $dealer === $r->dealer_name && (int) $dist === (int) $r->distributor_id, 'the record still carries OUR dealer, not the one they named' );
$s3b = sn( 31 ); stock( $s3b, $dist );
app_reg( $s3b, '01811000031', 0, 'Some Bazar Shop' );
$r = reg_row( $s3b );
ok( $r && 'approved' === $r->status && $dealer === $r->dealer_name && false !== strpos( (string) $r->notes, 'Some Bazar Shop' ), 'old app "other shop" TEXT (often the small retailer): approved with our dealer, their words noted (audit F1)', $r );

section( '4. Serial not in our records' );
$s4 = sn( 4 );
$res = app_reg( $s4, '01811000004', 0, 'Corner Electronics' );
$r = reg_row( $s4 );
ok( ! empty( $res['ok'] ) && $r && 'not_found' === $r->status, 'saved, waiting for a person', $res );
ok( $r && '' === (string) $r->dealer_name && empty( $r->distributor_id ), 'no shop saved from the customer\'s words' );
ok( $r && false !== strpos( (string) $r->notes, 'Customer named the shop "Corner Electronics" (not in our records — check the invoice)' ), 'their words noted for staff', $r ? $r->notes : null );
// It syncs later, with its dealer: the nightly re-check approves it (no shop to contradict).
stock( $s4, $dist );
slb_reconcile_pending_registrations( $s4 );
$r = reg_row( $s4 );
ok( $r && 'approved' === $r->status && (int) $dist === (int) $r->distributor_id, 'synced later: approved by the nightly re-check, linked to our dealer', $r );
$s4b = sn( 41 );
app_reg( $s4b, '01811000041' );
ok( 'not_found' === reg_row( $s4b )->status, 'new app, unknown serial, no shop: saved as not found (nothing refused)' );

section( '5. A listed serial without a dealer: filled from the ERP' );
$s5 = sn( 5 ); stock( $s5, null ); erp( $s5, 60000 + $tag );
$chk = AUN_App_Warranty::check_serial( $s5, '01811000005' );
ok( 'in_dealer_records' === ( $chk['state'] ?? '' ) && $dealer === ( $chk['dealer'] ?? '' ) && (int) $dist === (int) ( $chk['dealer_id'] ?? 0 ), 'the app\'s lookup shows the dealer (named as the Dealers list names it)', $chk );
app_reg( $s5, '01811000005' );
$r = reg_row( $s5 );
ok( $r && 'approved' === $r->status && $dealer === $r->dealer_name, 'registered with it, approved', $r );

section( '6. ERP dealer not in the Dealers list' );
$s6 = sn( 6 ); erp( $s6, 999999 );
$calls = $GLOBALS['dir_calls'];
delete_transient( 'slb_pull_dir_refresh' );
app_reg( $s6, '01811000006' );
$r = reg_row( $s6 );
ok( $r && 'approved' !== $r->status && false !== strpos( (string) $r->notes, '[HELD FOR REVIEW]' ) && false !== strpos( (string) $r->notes, 'lists do not have yet' ), 'held for a person, reason stated', $r );
ok( $GLOBALS['dir_calls'] > $calls, 'the Dealers list was filled from the ERP first (in case the dealer was just added there)' );
ok( $r && '' === (string) $r->dealer_name, 'no dealer invented' );

section( '7. Dealers admin page' );
wp_set_current_user( (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->users} u JOIN {$wpdb->usermeta} m ON m.user_id = u.ID AND m.meta_key = '{$p}capabilities' AND m.meta_value LIKE '%administrator%' LIMIT 1" ) );
update_option( 'aun_app_erp_directory_last', [ 'ok' => true, 'at' => '2026-12-15 03:00:00', 'error' => '', 'dealers_added' => 2, 'dealers_linked' => 1, 'dealers_filled' => 0, 'models_added' => 0, 'models_linked' => 0, 'skipped' => [ 'Shop "Twin" (ERP contact 5): the name is already used by ERP contact 6.', 'Model "X" (ERP product 1): no website product has its SKU, so it was not added.' ] ], false );
$_GET = []; $_POST = [];
ob_start(); slb_admin_distributors(); $html = ob_get_clean();
ok( false !== strpos( $html, '<h1 class="slb-title"><span class="dashicons dashicons-businessperson"></span> Dealers</h1>' ), 'titled "Dealers"' );
ok( false !== strpos( $html, 'Last fill <strong>2026-12-15 03:00:00</strong>: 2 dealers added' ) && false !== strpos( $html, 'Fill from the ERP now' ), 'shows the last ERP fill and the button' );
ok( false !== strpos( $html, 'Shop &quot;Twin&quot;' ) && false === strpos( $html, 'Model &quot;X&quot;' ), 'lists dealers the fill skipped (not the model notes)' );
ok( false !== strpos( $html, '#' . ( 60000 + $tag ) ) && false !== strpos( $html, 'Old entry · not in ERP' ), 'ERP-linked vs old hand-typed rows are told apart' );
ok( false === strpos( $html, '<details style="margin-top:24px;max-width:900px" open' ), 'the by-hand tools are folded while the ERP fill works' );
ok( false === strpos( $html, 'action=delete_dist' ), 'no Delete button while the fill works' );
update_option( 'aun_app_erp_directory_last', [ 'ok' => false, 'at' => '2026-12-15 03:00:00', 'error' => 'ERP timed out' ], false );
ob_start(); slb_admin_distributors(); $html = ob_get_clean();
ok( false !== strpos( $html, 'failed:</span> ERP timed out' ) && false !== strpos( $html, '<details style="margin-top:24px;max-width:900px" open' ), 'fill failed: the reason, and the by-hand tools open' );
ok( false !== strpos( $html, 'id=' . $dist3 . '&amp;slb_delete_nonce' ) || false !== strpos( $html, 'id=' . $dist3 . '&#038;slb_delete_nonce' ), 'Delete offered for an unused dealer', null );
ok( false === strpos( $html, 'id=' . $dist . '&amp;slb_delete_nonce' ) && false === strpos( $html, 'id=' . $dist . '&#038;slb_delete_nonce' ), 'never for one serials / registrations point at' );
// Server side too: a crafted delete link for a dealer in use is refused.
remove_all_filters( 'wp_redirect' ); add_filter( 'wp_redirect', function ( $loc ) { throw new Exception( 'REDIRECT ' . $loc ); } );
$_GET = [ 'action' => 'delete_dist', 'id' => $dist, 'slb_delete_nonce' => wp_create_nonce( 'slb_delete_dist' ) ]; $_REQUEST = $_GET;
$loc = ''; try { ob_start(); slb_admin_distributors(); ob_end_clean(); } catch ( Exception $e ) { ob_end_clean(); $loc = $e->getMessage(); }
ok( false !== strpos( $loc, 'slb_msg=in_use' ) && (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}slb_distributors WHERE id = %d", $dist ) ), 'a crafted delete of a dealer in use: refused, row kept', $loc );
$_GET = [ 'action' => 'delete_dist', 'id' => $dist3, 'slb_delete_nonce' => wp_create_nonce( 'slb_delete_dist' ) ]; $_REQUEST = $_GET;
$loc = ''; try { ob_start(); slb_admin_distributors(); ob_end_clean(); } catch ( Exception $e ) { ob_end_clean(); $loc = $e->getMessage(); }
ok( false !== strpos( $loc, 'slb_msg=deleted' ) && ! (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}slb_distributors WHERE id = %d", $dist3 ) ), 'an unused one: deleted' );
remove_all_filters( 'wp_redirect' ); $_GET = []; $_REQUEST = [];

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

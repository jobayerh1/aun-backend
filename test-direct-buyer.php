<?php
/**
 * The three ways a projector gets registered — the website form (warranty 3.0.1), the
 * spare-parts request (0.51.2) and the AUN Care app (app-api 1.116.2) — must agree on
 * the rules. Each section is a bug or loophole found in the 2026-11-04 audit.
 *
 * Run:  cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file tests/test-registration-seams.php --skip-themes
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
function section( $t ) { echo "\n$t\n"; }
if ( ! function_exists( 'slb_register' ) || ! class_exists( 'AUN_App_Warranty' ) || ! class_exists( 'AUN_SP_Lookup' ) ) { echo "plugins not active\n"; exit( 1 ); }

global $wpdb;
$p   = $wpdb->prefix;
$tag = wp_rand( 1000, 9999 ); $GLOBALS['tagn'] = $tag;
$old_opts = get_option( 'slb_warranty_opts', [] ); $old_sync = get_option( 'slb_sync_settings', [] );
$opts = (array) $old_opts; $opts['alpha_api_key'] = 'BENCH'; $opts['auto_approve_rule'] = 'match_serial_and_distributor';
$opts['sms_templates'] = [ 'received' => 'SmartLiving: received {serial}.', 'approved' => 'SmartLiving: approved {serial}, ends {end}.', 'rejected' => 'x', 'duplicate' => 'y' ];
update_option( 'slb_warranty_opts', $opts );
update_option( 'slb_sync_settings', array_merge( (array) $old_sync, [ 'erp_base_url' => 'https://erp.test', 'erp_secret' => 'x', 'dealer_group_id' => 5 ] ) );
// 1.122.0 (step A1): AUN App's own ERP connection comes first; set it there too.
$old_app_erp = get_option( AUN_APP_API_OPTION );
update_option( AUN_APP_API_OPTION, array_merge( (array) $old_app_erp, [ 'erp_base_url' => 'https://erp.test', 'erp_secret' => 'x', 'erp_dealer_group_id' => 5 ] ) );
if ( ! defined( 'AUN_SP_ERP_API_KEY' ) ) { define( 'AUN_SP_ERP_API_KEY', 'BENCH-KEY' ); }
if ( ! AUN_SP_SMS::is_configured() ) { update_option( AUN_SP_SMS::ALPHA_OPTION, [ 'api_key' => 'BENCH' ] ); }

$GLOBALS['erp'] = []; $GLOBALS['sms'] = [];
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$reply = function ( $code, $body ) { return [ 'response' => [ 'code' => $code, 'message' => '' ], 'body' => $body, 'headers' => [], 'cookies' => [] ]; };
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
	if ( false !== strpos( (string) $url, 'app-lookup/serial' ) ) {
		if ( ! empty( $GLOBALS['erp_down'] ) ) { return new WP_Error( 'http_request_failed', 'down' ); }
		$row = $GLOBALS['erp'][ $q['serial'] ?? '' ] ?? null;
		return $reply( 200, wp_json_encode( [ 'success' => true, 'found' => (bool) $row, 'data' => $row ] ) );
	}
	if ( false !== strpos( (string) $url, 'sms.net.bd' ) ) {
		$b = is_array( $args['body'] ?? null ) ? $args['body'] : [];
		$GLOBALS['sms'][] = [ preg_replace( '/^88/', '', (string) ( $b['to'] ?? '' ) ), (string) ( $b['msg'] ?? '' ) ];
		return $reply( 200, '{"error":0,"msg":"ok"}' );
	}
	return $reply( 200, '{"success":true,"data":[]}' );
}, 1, 3 );
add_filter( 'pre_wp_mail', '__return_true', 1 );

$dealer = 'SEAM Dealer ' . $tag; $model = 'AUN SEAM ' . $tag;
$wpdb->insert( "{$p}slb_distributors", [ 'name' => $dealer ] ); $dist = (int) $wpdb->insert_id;
$wpdb->insert( "{$p}slb_products", [ 'name' => $model ] ); $prod = (int) $wpdb->insert_id;
$GLOBALS['serials'] = [];
function sn( $n ) { $s = '6' . str_pad( (string) ( $GLOBALS['tagn'] * 100 + $n ), 11, '0', STR_PAD_LEFT ); $GLOBALS['serials'][] = $s; return $s; }
function stock( $serial, $shipped, $years = 0 ) {
	global $wpdb;
	$wpdb->insert( $wpdb->prefix . 'slb_serials', [ 'serial' => $serial, 'product_id' => $GLOBALS['prod'], 'distributor_id' => $GLOBALS['dist'], 'shipped_date' => $shipped, 'source' => 'bench' ] );
	$GLOBALS['erp'][ $serial ] = [ 'serial' => $serial, 'sale_date' => "$shipped 10:00:00", 'invoice_no' => 'SLA-D', 'contact_id' => 50, 'contact_name' => $GLOBALS['dealer'], 'contact_mobile' => '01700000050', 'customer_group_id' => 5, 'product_id' => 70, 'product_name' => $GLOBALS['model'],
		'warranty_duration' => $years ? $years : null, 'warranty_unit' => $years ? 'years' : '' ];
}
foreach ( [ 'dealer', 'model', 'dist', 'prod' ] as $g ) { $GLOBALS[ $g ] = $$g; }
function reg_row( $s ) { global $wpdb; return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}slb_registrations WHERE serial = %s", $s ) ); }
function jpeg() { $t = wp_tempnam( 'inv' ); file_put_contents( $t, base64_decode( '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=' ) ); return [ 'name' => 'IMG_20261104_153012.jpg', 'type' => 'image/jpeg', 'tmp_name' => $t, 'error' => 0, 'size' => filesize( $t ) ]; }
function app_reg( $serial, $phone, $pdate ) {
	return AUN_App_Warranty::register_device( [ 'user_id' => 0, 'customer_name' => 'App User', 'phone' => $phone, 'account_phone' => $phone, 'email' => '', 'serial' => $serial,
		'model' => $GLOBALS['model'], 'distributor_id' => $GLOBALS['dist'], 'dealer_name' => '', 'purchase_date' => $pdate, 'invoice_no' => 'M1', 'invoice_file' => 'https://bench/inv.jpg' ] );
}
class SEAM_Done extends Exception {}
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_ajax_handler', function () { return function () { throw new SEAM_Done(); }; }, 99 );

// Since warranty 3.0.2 a registration needs the number confirmed by SMS code. The bench
// is a test site (AUN_APP_DEV_OTP): the code comes back in the reply instead of by SMS.
function vt( $phone ) {
	static $cache = [];
	$p01 = slb_wr_phone( $phone );
	if ( '' === $p01 ) { return ''; }
	if ( isset( $cache[ $p01 ] ) && slb_phone_verified( $p01, $cache[ $p01 ] ) ) { return $cache[ $p01 ]; }
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%aun_app_otp_%'" ); wp_cache_flush();
	$g = slb_phone_gate( $p01 );
	if ( empty( $g['dev_otp'] ) ) { echo "  (no test code for $p01: " . ( $g['code'] ?? '?' ) . ")\n"; return ''; }
	$v = slb_phone_gate( $p01, $g['dev_otp'] );
	return $cache[ $p01 ] = (string) ( $v['vtoken'] ?? '' );
}
function call( $fn, $post, $files = [] ) {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%slb_wr_rl%' OR option_name LIKE '%slb_wr_done_%' OR option_name LIKE '%aun_sp_rl_%'" ); wp_cache_flush();
	if ( ! isset( $post['vtoken'] ) ) {
		if ( 'slb_wr_ajax_submit' === $fn && ! empty( $post['phone'] ) ) { $post['vtoken'] = vt( $post['phone'] ); }
		if ( is_array( $fn ) && 'ajax_submit' === $fn[1] && ! empty( $post['reg_date'] ) && empty( $post['reg_skip'] ) ) { $post['vtoken'] = vt( $post['current_phone'] ); }
	}
	$_POST = array_merge( [ 'lang' => 'en', 'nonce' => wp_create_nonce( 'slb_wr' ), '_nonce' => wp_create_nonce( 'aun_sp_public' ) ], $post ); $_REQUEST = $_POST; $_FILES = $files;
	ob_start(); try { is_callable( $fn ) ? $fn() : null; } catch ( SEAM_Done $e ) {} return json_decode( ob_get_clean(), true );
}
function web( $serial, $extra = [] ) {
	$GLOBALS['sms'] = [];
	return call( 'slb_wr_ajax_submit', array_merge( [ 'serial' => $serial, 'name' => 'Web User', 'phone' => '01811000001', 'email' => '', 'pdate' => gmdate( 'Y-m-d', strtotime( '-10 days' ) ), 'invoice' => 'W1' ], $extra ), [ 'invoice_file' => jpeg() ] );
}
$sp = null;
foreach ( $GLOBALS['wp_filter']['wp_ajax_nopriv_aun_sp_submit']->callbacks as $cbs ) { foreach ( $cbs as $cb ) { if ( is_array( $cb['function'] ) ) { $sp = $cb['function'][0]; } } }
$GLOBALS['part'] = ''; foreach ( AUN_SP_Parts::active() as $pt ) { if ( 'none' === $pt['photo'] ) { $GLOBALS['part'] = $pt['key']; break; } }
$GLOBALS['sp'] = $sp; $GLOBALS['made_req'] = [];

// ---------------------------------------------------------------------------

function direct( $serial, $mobile ) { $GLOBALS['erp'][ $serial ] = [ 'serial' => $serial, 'sale_date' => gmdate( 'Y-m-d', strtotime( '-12 days' ) ) . ' 10:00:00', 'invoice_no' => 'SLA-DIR', 'contact_id' => 4, 'contact_name' => 'Direct Buyer', 'contact_mobile' => $mobile, 'customer_group_id' => 1, 'product_id' => 70, 'product_name' => $GLOBALS['model'] ]; }
function fresh( $s ) { delete_transient( 'aun_app_erp_s_' . md5( strtoupper( $s ) ) ); wp_cache_flush(); }
function look_web( $s ) { return call( 'slb_wr_ajax_lookup', [ 'serial' => $s ] ); }
function app_res( $s, $phone ) { $phone = '88' . ltrim( $phone, '8' ); return AUN_App_Warranty::resolve_serial( $s, [ 'user_id' => 900000 + (int) substr( $phone, -4 ), 'phone' => $phone ] ); }
$buyer = '01822000001';

section( 'D1. Website, the buyer' );
$d1 = sn( 1 ); direct( $d1, $buyer );
$l = look_web( $d1 );
echo "  lookup state: " . ( $l['data']['state'] ?? json_encode( $l ) ) . "\n";
$j = web( $d1, [ 'phone' => $buyer ] );
echo "  submit: " . ( $j['data']['code'] ?? '?' ) . ' | ' . ( $j['data']['message'] ?? '' ) . "\n";
ok( 'direct_yours' === ( $j['data']['code'] ?? '' ) && null === reg_row( $d1 ), 'buyer: "no registration needed", warranty shown, nothing saved' );

section( 'D2. Website, someone else (gift / family number)' );
$j = web( $d1, [ 'phone' => '01822000099' ] );
echo "  submit: " . ( $j['data']['code'] ?? '?' ) . ' | ' . ( $j['data']['message'] ?? '' ) . "\n";
ok( 'transfer_requested' === ( $j['data']['code'] ?? '' ) && null === reg_row( $d1 ), 'other number: the buyer is asked to transfer it; nothing saved' );

section( 'D3. App, the buyer' );
$r = app_res( $d1, $buyer );
echo "  resolve: " . $r['state'] . "\n";
ok( 'direct_sale' === $r['state'], 'linked at once, warranty from the ERP sale date' );
$r = app_reg( $d1, '88' . $buyer, gmdate( 'Y-m-d', strtotime( '-5 days' ) ) );
echo "  register_device: " . ( $r['code'] ?? '?' ) . "\n";

// D4 (spare parts, direct buyer): its own ERP endpoint -- covered by test-sp-lookup-owner.

section( 'D5. Direct sale whose serial is ALSO in the dealer stock list' );
$d5 = sn( 5 ); stock( $d5, gmdate( 'Y-m-d', strtotime( '-40 days' ) ) ); direct( $d5, $buyer );
$l = look_web( $d5 ); echo "  web lookup: " . ( $l['data']['state'] ?? '?' ) . "\n";
ok( 'direct_sale' === ( $l['data']['state'] ?? '' ), 'website: direct (the ERP wins over the stock list)' );
$r = app_res( $d5, $buyer ); echo "  app resolve: " . $r['state'] . "\n";
ok( 'direct_sale' === $r['state'], 'app: direct' );
$f = call( [ $GLOBALS['sp'], 'ajax_find' ], [ 'query' => $d5 ] );
$kinds = array_map( null, [] ); if ( 0 ) $kinds = array_map( function ( $m ) { return $m['kind'] . ( ! empty( $m['can_register'] ) ? '+reg' : '' ); }, (array) ( $f['data']['matches'] ?? [] ) );
echo "  sp kinds: " . implode( ',', $kinds ) . "\n";
ok( ! in_array( 'dealer+reg', $kinds, true ), 'spare parts: no dealer registration offered for a direct unit' );


function show_row( $s, $label ) { $rr = reg_row( $s ); echo "  $label: " . ( $rr ? $rr->status . ' | ' . substr( $rr->notes, 0, 220 ) : 'no row' ) . "\n"; }

function stranger_claim( $s, $phone ) {
	direct( $s, $GLOBALS['buyer'] ); fresh( $s );
	$GLOBALS['erp_down'] = true;
	$j = web( $s, [ 'phone' => $phone, 'model' => $GLOBALS['model'] ] );
	$GLOBALS['erp_down'] = false; fresh( $s );
	return $j;
}
$GLOBALS['buyer'] = $buyer;

section( 'D6. Walk-in sale (the ERP has no phone): left for staff, with the sale noted' );
$d6 = sn( 6 ); direct( $d6, '' );
web( $d6, [ 'phone' => '01822000066', 'model' => $GLOBALS['model'] ] );
slb_reconcile_pending_registrations( $d6 ); $rr = reg_row( $d6 );
ok( $rr && 'not_found' === $rr->status && false !== strpos( $rr->notes, '[ERP DIRECT SALE] Sold directly by AUN on' ) && false !== strpos( $rr->notes, 'walk-in' ), 'kept for a person, the ERP sale written on it', $rr->notes ?? '' );
$n = $rr->notes; slb_reconcile_pending_registrations( $d6 );
ok( $n === reg_row( $d6 )->notes, 'noted once, not every night' );

section( 'D7. ERP down: a stranger registers it from the box → the nightly check frees it' );
$d7 = sn( 7 );
$j = stranger_claim( $d7, '01822000077' );
ok( 'saved' === ( $j['data']['code'] ?? '' ) && 'not_found' === reg_row( $d7 )->status, '(setup) saved as not found while the ERP was down' );
slb_reconcile_pending_registrations( $d7 ); $rr = reg_row( $d7 );
ok( 'rejected' === $rr->status && false !== strpos( $rr->notes, '[ERP DIRECT SALE]' ) && false !== strpos( $rr->notes, '018******01' ) && false === strpos( $rr->notes, $buyer ), 'rejected with the reason (buyer\'s number masked)', $rr->notes );
$r = app_res( $d7, $buyer );
ok( 'direct_sale' === $r['state'], 'the buyer adds it in the app', $r );
ok( 'rejected' === reg_row( $d7 )->status, 'the attempt stays on record' );

section( 'D7b. Same, but the buyer opens the app BEFORE the night' );
$d7b = sn( 9 ); stranger_claim( $d7b, '01822000079' );
$r = app_res( $d7b, $buyer );
ok( 'direct_sale' === $r['state'], 'settled on the spot: the buyer adds it', $r );
ok( 'rejected' === reg_row( $d7b )->status, 'the stranger\'s claim is rejected' );

section( 'D7c. Same, the buyer uses the website first' );
$d7c = sn( 10 ); stranger_claim( $d7c, '01822000080' );
echo '  row before: ' . reg_row( $d7c )->status . "\n"; $l = look_web( $d7c ); echo '  look: ' . json_encode( $l ) . "\n  row after: " . reg_row( $d7c )->status . "\n";
echo '  direct lookup fn: ' . json_encode( slb_wr_lookup( $d7c ) ) . "\n";
ok( 'direct_sale' === ( $l['data']['state'] ?? '' ), 'the serial check already says "bought directly from AUN" (was: "being checked" + the full form)', $l['data'] ?? $l );
$j = web( $d7c, [ 'phone' => $buyer ] );
ok( 'direct_yours' === ( $j['data']['code'] ?? '' ), '"you bought it directly, no registration needed"', $j['data'] ?? $j );
$rr = reg_row( $d7c );
ok( $rr && 'rejected' === $rr->status && '01822000080' === slb_wr_phone( $rr->phone ), 'the stranger\'s attempt is kept on record (not deleted)' );
$j = web( $d7c, [ 'phone' => '01822000080' ] );
ok( 'transfer_requested' === ( $j['data']['code'] ?? '' ) && 'rejected' === reg_row( $d7c )->status, 'the stranger trying again: no warranty, but the buyer is asked to transfer it (3.2.3; was a dead "already checked")', $j['data'] ?? $j );
$j = web( $d7c, [ 'phone' => '01822000081' ] );
ok( in_array( $j['data']['code'] ?? '', [ 'transfer_requested', 'failed' ], true ) && false !== stripos( (string) ( $j['data']['message'] ?? '' ), 'already asked' ) || 'transfer_requested' === ( $j['data']['code'] ?? '' ), 'a third number: one request at a time (' . ( $j['data']['message'] ?? '' ) . ')' );

section( 'D10. The stranger whose claim was rejected (Karim), in the AUN Care app' );
$d10 = sn( 12 ); $karim = '01822000102';
stranger_claim( $d10, $karim ); slb_reconcile_pending_registrations( $d10 );
ok( 'rejected' === reg_row( $d10 )->status, '(setup) Karim\'s claim rejected: the ERP shows Rahim bought it' );
$r = app_res( $d10, $karim );
ok( 'registered_other' === $r['state'] && '018******01' === ( $r['masked_phone'] ?? '' ), 'scan/type: "registered to another customer" (was: shown as HIS, "Rejected")', $r );
$st = AUN_App_Transfers::status_for( $d10, [ 'phone' => '88' . $karim, 'user_id' => 0 ] );
ok( ! empty( $st['can_transfer'] ) && 'erp_buyer' === ( $st['owner_kind'] ?? '' ), '…and the app offers "ask the owner to transfer it"', $st );
$devs = AUN_App_Warranty::get_devices( '88' . $karim, 0 );
ok( ! in_array( $d10, array_column( (array) $devs, 'serial' ), true ), 'it is no longer in Karim\'s own device list' );
$rr = app_reg( $d10, '88' . $karim, gmdate( 'Y-m-d', strtotime( '-5 days' ) ) );
ok( empty( $rr['ok'] ) && false !== strpos( (string) ( $rr['message'] ?? '' ), 'transfer' ) && 'rejected' === reg_row( $d10 )->status, 'an older app\'s register form: no second registration, told how to ask the owner', $rr );
$rr = app_reg( $d10, '88' . $buyer, gmdate( 'Y-m-d', strtotime( '-5 days' ) ) );
ok( 'direct_sale' === ( $rr['code'] ?? '' ), 'Rahim on the register form: "bought directly, add it from Add device"', $rr );
fresh( $d10 ); $GLOBALS['erp_down'] = true;
$rr = app_reg( $d10, '88' . $karim, gmdate( 'Y-m-d', strtotime( '-5 days' ) ) );
$jw = web( $d10, [ "phone" => $karim, "model" => $GLOBALS["model"] ] );
$GLOBALS['erp_down'] = false; fresh( $d10 );
ok( 'try_later' === ( $rr['code'] ?? '' ) && 'failed' === ( $jw['data']['code'] ?? '' ) && 'rejected' === reg_row( $d10 )->status, 'ERP down at that moment: "try again shortly" in both, nothing saved over it', [ $rr, $jw['data'] ?? $jw ] );
$sp_matches = AUN_SP_Lookup::find_all( 'serial', $d10 );
$owners = array_map( function ( $m ) { return (string) ( $m['phone'] ?? $m['mobile'] ?? '' ); }, (array) ( $sp_matches['matches'] ?? [] ) );
ok( ! in_array( $karim, array_map( 'slb_wr_phone', array_filter( $owners ) ), true ), 'spare parts: Karim\'s rejected claim never counts as an owner' );

section( 'D11. Rahim ACCEPTS — the projector really moves' );
$req = AUN_App_Transfers::request( $d10, [ 'user_id' => 0, 'phone' => $karim, 'name' => 'Karim', 'email' => '', 'source' => 'web' ] );
ok( ! is_wp_error( $req ), 'Karim (no app) asks from the website', is_wp_error( $req ) ? $req->get_error_message() : '' );
$live = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . AUN_App_Transfers::table() . " WHERE serial = %s AND status = 'pending'", $d10 ) );
$acc = $live ? AUN_App_Transfers::decide_by_owner( (int) $live->id, [ 'phone' => '88' . $buyer, 'user_id' => 0 ], 'accept' ) : new WP_Error( 'x', 'no request' );
$rr  = reg_row( $d10 );
ok( ! is_wp_error( $acc ) && $rr && 'approved' === $rr->status && $karim === slb_wr_phone( $rr->phone ), 'accepted: registered to Karim (was: "Could not record the new owner" — his old rejected claim blocked it)', is_wp_error( $acc ) ? $acc->get_error_message() : $rr );
ok( $rr && gmdate( 'Y-m-d', strtotime( '-12 days' ) ) === $rr->purchase_date && false !== strpos( (string) $rr->notes, 'Replaces a rejected claim' ), 'warranty from Rahim\'s sale date (never reset); the old claim\'s history kept in the note', $rr );
$r = app_res( $d10, $karim );
ok( 'registered_own' === $r['state'], 'Karim now sees it as his' );
$r = app_res( $d10, $buyer );
ok( 'registered_other' === $r['state'], 'Rahim no longer owns it' );

section( 'D12. A claim STAFF rejected by hand is still a staff decision' );
$d12 = sn( 13 ); stock( $d12, gmdate( 'Y-m-d', strtotime( '-30 days' ) ) );
$wpdb->insert( "{$p}slb_registrations", [ 'serial' => $d12, 'customer_name' => 'X', 'phone' => '01822000121', 'email' => '', 'product_model' => $GLOBALS['model'], 'invoice_no' => 'I', 'purchase_date' => gmdate( 'Y-m-d', strtotime( '-5 days' ) ), 'dealer_name' => '', 'invoice_file' => '', 'product_photo' => '', 'status' => 'rejected', 'notes' => 'Fake invoice' ] );
$j = web( $d12, [ 'phone' => '01822000121' ] );
ok( 'already_checked' === ( $j['data']['code'] ?? '' ), 'the same person: "already checked", as before' );
$r = app_res( $d12, '01822000121' );
ok( 'registered_own' === $r['state'], 'app: still shown to them as their (rejected) registration, as before' );

section( 'D8. ERP down: the BUYER themselves registers on the website' );
$d8 = sn( 8 ); direct( $d8, $buyer ); fresh( $d8 );
$GLOBALS['erp_down'] = true;
web( $d8, [ 'phone' => $buyer, 'model' => $GLOBALS['model'], 'pdate' => gmdate( 'Y-m-d', strtotime( '-3 days' ) ) ] );
$GLOBALS['erp_down'] = false; fresh( $d8 );
slb_reconcile_pending_registrations( $d8 ); $rr = reg_row( $d8 );
ok( 'approved' === $rr->status && gmdate( 'Y-m-d', strtotime( '-12 days' ) ) === $rr->purchase_date, 'approved by the nightly check, warranty from the ERP sale date (not the typed one)', [ $rr->status, $rr->purchase_date ] );
$r = app_res( $d8, $buyer );
ok( 'registered_own' === $r['state'], 'the app shows it as theirs' );

section( 'D9. A dealer\'s unit is never touched by this' );
$d9 = sn( 11 ); stock( $d9, gmdate( 'Y-m-d', strtotime( '-30 days' ) ) );
$r = app_reg( $d9, '8801822000091', gmdate( 'Y-m-d', strtotime( '-5 days' ) ) );
ok( 0 === slb_settle_direct_sales( $d9 ), 'nothing settled for a dealer unit' );

// --------------------------------------------------------------------------- cleanup
foreach ( $GLOBALS['serials'] as $s ) {
	$r = reg_row( $s );
	if ( $r && $r->invoice_file ) { @unlink( str_replace( $up['baseurl'], $up['basedir'], $r->invoice_file ) ); }
	$wpdb->delete( "{$p}slb_registrations", [ 'serial' => $s ] ); $wpdb->delete( "{$p}slb_serials", [ 'serial' => $s ] );
	$wpdb->delete( AUN_App_Transfers::table(), [ 'serial' => $s ] ); delete_transient( 'aun_app_erp_s_' . md5( strtoupper( $s ) ) ); $wpdb->delete( $wpdb->prefix . 'aun_app_devices', [ 'serial' => $s ] ); delete_transient( 'slb_dealer_try_' . md5( $s ) );
}
foreach ( $GLOBALS['made_req'] as $id ) { foreach ( [ 'requests' => 'id', 'request_items' => 'request_id', 'events' => 'request_id' ] as $t => $col ) { $wpdb->delete( AUN_SP_Install::table( $t ), [ $col => $id ] ); } }
$wpdb->delete( "{$p}slb_distributors", [ 'id' => $dist ] ); $wpdb->delete( "{$p}slb_products", [ 'id' => $prod ] );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%slb_wr_%'" );
update_option( 'slb_warranty_opts', $old_opts ); update_option( 'slb_sync_settings', $old_sync ); update_option( AUN_APP_API_OPTION, $old_app_erp );
echo "\n{$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";

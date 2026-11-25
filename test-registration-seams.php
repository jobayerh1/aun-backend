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
if ( ! defined( 'AUN_SP_ERP_API_KEY' ) ) { define( 'AUN_SP_ERP_API_KEY', 'BENCH-KEY' ); }
if ( ! AUN_SP_SMS::is_configured() ) { update_option( AUN_SP_SMS::ALPHA_OPTION, [ 'api_key' => 'BENCH' ] ); }

$GLOBALS['erp'] = []; $GLOBALS['sms'] = [];
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$reply = function ( $code, $body ) { return [ 'response' => [ 'code' => $code, 'message' => '' ], 'body' => $body, 'headers' => [], 'cookies' => [] ]; };
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
	if ( false !== strpos( (string) $url, 'app-lookup/serial' ) ) {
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
section( '1. "Today" is Bangladesh\'s today, not UTC\'s (app + spare parts)' );
if ( (int) gmdate( 'G' ) >= 10 ) {
	// A zone 14 hours ahead puts the site's date one day past UTC's -- what Dhaka is
	// every night from midnight to 6 am.
	add_filter( 'pre_option_timezone_string', function () { return 'Etc/GMT-14'; } );
	$today = current_time( 'Y-m-d' );
	ok( $today > gmdate( 'Y-m-d' ), "site date $today is ahead of UTC's " . gmdate( 'Y-m-d' ) . ' (the 00:00–06:00 case)' );
	$s1 = sn( 1 ); stock( $s1, gmdate( 'Y-m-d', strtotime( '-30 days' ) ) );
	$r = app_reg( $s1, '8801711000001', $today );
	ok( ! empty( $r['ok'] ), 'the app registers a projector bought "today" (was: "cannot be in the future")' . ( empty( $r['ok'] ) ? ' — ' . ( $r['message'] ?? '' ) : '' ) );
	$r = app_reg( sn( 2 ), '8801711000002', gmdate( 'Y-m-d', strtotime( $today . ' +1 day' ) ) );
	ok( empty( $r['ok'] ) && 'invalid_date' === $r['code'], 'tomorrow (site time) is still refused' );
	remove_all_filters( 'pre_option_timezone_string' );
} else {
	echo "  SKIP  (UTC hour < 10: a site date ahead of UTC cannot be simulated right now)\n";
}

section( '2. Not before we supplied the dealer — the same in all three' );
$supplied = gmdate( 'Y-m-d', strtotime( '-30 days' ) ); $before = gmdate( 'Y-m-d', strtotime( '-31 days' ) );
$s3 = sn( 3 ); stock( $s3, $supplied );
$r = app_reg( $s3, '8801711000003', $before );
ok( empty( $r['ok'] ) && 'invalid_date' === $r['code'] && false !== strpos( $r['message'], 'supplied this projector to the dealer' ) && null === reg_row( $s3 ), 'app: refused with the reason (was: saved and held for staff)' );
ok( 'invalid_date' === $r['code'], '(the app shows its own translated "choose a valid purchase date" for this code)' );
$r = app_reg( $s3, '8801711000003', $supplied );
ok( ! empty( $r['ok'] ) && 'approved' === reg_row( $s3 )->status, 'app: the dealer\'s own day is fine' );
$s4 = sn( 4 ); stock( $s4, $supplied );
$j = web( $s4, [ 'pdate' => $before ] );
ok( isset( $j['data']['fields']['pdate'] ) && null === reg_row( $s4 ), 'website: refused (3.0)' );
// Spare parts: a dealer unit nobody registered, with the memo
$s5 = sn( 5 ); stock( $s5, $supplied );
$f = call( [ $sp, 'ajax_find' ], [ 'query' => $s5 ] );
$m = $f['data']['matches'][0] ?? [];
ok( ! empty( $m['can_register'] ) && $supplied === ( $m['reg_min'] ?? '' ) && current_time( 'Y-m-d' ) === ( $m['reg_max'] ?? '' ), 'spare parts: the form gets the same range (dealer date … today) from the server' );
$base = [ 'search_by' => 'auto', 'query' => $s5, 'selected_source' => 'dealer', 'selected_order' => $m['order_number'] ?? '', 'parts' => [ $GLOBALS['part'] ], 'qty' => [ $GLOBALS['part'] => 1 ], 'confirm_duplicate' => '1', 'current_name' => 'Parts Buyer', 'current_phone' => '01811000005', 'current_address' => 'Khulna' ];
$j = call( [ $sp, 'ajax_submit' ], $base + [ 'reg_date' => $before ], [ 'reg_memo' => jpeg() ] );
ok( empty( $j['success'] ) && false !== strpos( $j['data']['message'] ?? '', 'supplied this projector to the dealer' ) && null === reg_row( $s5 ), 'spare parts: refused before anything is saved' );
$j = call( [ $sp, 'ajax_submit' ], $base + [ 'reg_date' => $supplied ], [ 'reg_memo' => jpeg() ] );
$r5 = reg_row( $s5 );
ok( ! empty( $j['success'] ) && $r5 && 'approved' === $r5->status, 'spare parts: the dealer\'s day registers' );
if ( ! empty( $j['data']['ref'] ) ) { $GLOBALS['made_req'][] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . AUN_SP_Install::table( 'requests' ) . ' WHERE ref = %s', $j['data']['ref'] ) ); }

section( '3. One warranty end date everywhere (a 2-year product)' );
$s6 = sn( 6 ); $bought = gmdate( 'Y-m-d', strtotime( '-14 months' ) ); stock( $s6, gmdate( 'Y-m-d', strtotime( '-15 months' ) ), 2 );
$r = app_reg( $s6, '8801711000006', $bought );
$sms_end = slb_warranty_end( $bought, $s6 );
ok( ! empty( $r['ok'] ) && $sms_end === gmdate( 'Y-m-d', strtotime( $bought . ' +2 years' ) ), "the warranty SMS and the app say $sms_end (two years)" );
$w = AUN_SP_Lookup::warranty( $bought, $s6 );
ok( ! empty( $w['in_warranty'] ) && $sms_end === $w['ends'], 'spare parts now says the same: in warranty until ' . $w['ends'] . ' (was: "out of warranty" after 12 months + 4 days)' );
$f = call( [ $sp, 'ajax_find' ], [ 'query' => '01711000006' ] );
$hit = array_values( array_filter( (array) ( $f['data']['matches'] ?? [] ), function ( $x ) { return 'registered' === $x['source']; } ) );
ok( $hit && ! empty( $hit[0]['warranty']['in_warranty'] ), 'and the parts form, found by phone, shows "in warranty" — a free part, not a quote' );
$w12 = AUN_SP_Lookup::warranty( $bought );
ok( empty( $w12['in_warranty'] ), '(no serial — an online order found by phone — still uses the 12-month setting)' );

section( '4. Across the three: whoever registers first, the others agree' );
$s7 = sn( 7 ); stock( $s7, $supplied );
$r = app_reg( $s7, '8801711000007', $supplied );
$j = web( $s7, [ 'phone' => '01711000007', 'pdate' => $supplied ] );
ok( 'already_yours' === ( $j['data']['code'] ?? '' ), 'registered in the app as 8801…, typed on the website as 01…: "already registered to you"' );
$j = web( $s7, [ 'phone' => '01911222333', 'name' => 'Other' ] );
ok( 'transfer_requested' === ( $j['data']['code'] ?? '' ) && '8801711000007' === reg_row( $s7 )->phone, 'someone else on the website: a transfer request; the app owner keeps it' );
$f = call( [ $sp, 'ajax_find' ], [ 'query' => $s7 ] );
ok( 'registered' === ( $f['data']['matches'][0]['source'] ?? '' ) && empty( $f['data']['matches'][0]['can_register'] ), 'spare parts by serial: finds the registration, offers no second one' );
$s8 = sn( 8 ); stock( $s8, $supplied );
$j = web( $s8, [ 'phone' => '01711000008', 'pdate' => $supplied ] );
$r = app_reg( $s8, '8801711000009', $supplied );
ok( empty( $r['ok'] ) && 'already_registered' === $r['code'] && false === ( $r['owned_by_you'] ?? null ), 'registered on the website, then someone else in the app: refused (the app then offers a transfer)' );
$r = app_reg( $s8, '8801711000008', $supplied );
ok( empty( $r['ok'] ) && true === ( $r['owned_by_you'] ?? null ), 'the website registrant in the app: "already registered to you"' );
$devs = AUN_App_Warranty::get_devices( '8801711000008', 0 );
ok( (bool) array_filter( (array) $devs, function ( $d ) use ( $s8 ) { return ( $d['serial'] ?? '' ) === $s8; } ), 'and it is in their app device list' );

section( '5. A "duplicate" decision stands (website)' );
$s9 = sn( 9 ); stock( $s9, $supplied );
$wpdb->insert( "{$p}slb_registrations", [ 'serial' => $s9, 'phone' => '01711000010', 'status' => 'duplicate', 'product_model' => $model, 'dealer_name' => $dealer, 'purchase_date' => $supplied, 'customer_name' => 'Dup', 'notes' => '[DECISION] duplicate by bench' ] );
$l = call( 'slb_wr_ajax_lookup', [ 'serial' => $s9 ] );
ok( 'registered' === ( $l['data']['state'] ?? '' ), 'lookup: name and number only, not the full form' );
$j = web( $s9, [ 'phone' => '01711000010', 'pdate' => $supplied ] );
ok( 'already_checked' === ( $j['data']['code'] ?? '' ) && 'duplicate' === reg_row( $s9 )->status && ! $GLOBALS['sms'], 'same number re-sending: "already checked" — no longer re-evaluated and auto-approved' );

section( '6. Invoice photos get names nobody can guess' );
$s10 = sn( 10 ); stock( $s10, $supplied );
web( $s10, [ 'phone' => '01711000011', 'pdate' => $supplied ] );
$name = basename( (string) reg_row( $s10 )->invoice_file );
ok( 0 === strpos( $name, 'invoice-' ) && false === strpos( $name, 'IMG_2026' ) && strlen( $name ) >= 30, "website: $name" );
$mname = basename( (string) $r5->invoice_file );
ok( 0 === strpos( $mname, 'invoice-' ) && false === strpos( $mname, 'IMG_2026' ), "spare parts: $mname" );
$rest = new ReflectionMethod( 'AUN_App_REST', 'handle_invoice_upload' ); $rest->setAccessible( true );
$url  = $rest->invoke( ( new ReflectionClass( 'AUN_App_REST' ) )->newInstanceWithoutConstructor(), jpeg() );
$aname = is_string( $url ) ? basename( $url ) : '';
ok( 0 === strpos( $aname, 'invoice-' ) && false === strpos( $aname, 'IMG_2026' ), "app: $aname" );
$up = wp_upload_dir();
if ( $aname ) { @unlink( str_replace( $up['baseurl'], $up['basedir'], $url ) ); }

section( '7. A daily limit on looking serials up (website)' );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%slb_wr_rl%'" ); wp_cache_flush();
$_POST = [ 'nonce' => wp_create_nonce( 'slb_wr' ), 'serial' => $s3, 'lang' => 'en' ]; $_REQUEST = $_POST;
$last = null; $refused_at = 0;
for ( $i = 1; $i <= 151; $i++ ) {
	if ( 0 === $i % 35 ) { foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '_transient_slb_wr_rl_lookup_%'" ) as $k ) { delete_transient( substr( $k, 11 ) ); } }
	ob_start(); try { slb_wr_ajax_lookup(); } catch ( SEAM_Done $e ) {} $last = json_decode( ob_get_clean(), true );
	if ( ! $refused_at && 'rate' === ( $last['data']['code'] ?? '' ) ) { $refused_at = $i; }
}
ok( 151 === $refused_at, "the 151st lookup in a day is refused, even when the 10-minute window resets (refused at #$refused_at)" );

// --------------------------------------------------------------------------- cleanup
foreach ( $GLOBALS['serials'] as $s ) {
	$r = reg_row( $s );
	if ( $r && $r->invoice_file ) { @unlink( str_replace( $up['baseurl'], $up['basedir'], $r->invoice_file ) ); }
	$wpdb->delete( "{$p}slb_registrations", [ 'serial' => $s ] ); $wpdb->delete( "{$p}slb_serials", [ 'serial' => $s ] );
	$wpdb->delete( AUN_App_Transfers::table(), [ 'serial' => $s ] ); delete_transient( 'aun_app_erp_s_' . md5( strtoupper( $s ) ) );
}
foreach ( $GLOBALS['made_req'] as $id ) { foreach ( [ 'requests' => 'id', 'request_items' => 'request_id', 'events' => 'request_id' ] as $t => $col ) { $wpdb->delete( AUN_SP_Install::table( $t ), [ $col => $id ] ); } }
$wpdb->delete( "{$p}slb_distributors", [ 'id' => $dist ] ); $wpdb->delete( "{$p}slb_products", [ 'id' => $prod ] );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%slb_wr_%'" );
update_option( 'slb_warranty_opts', $old_opts ); update_option( 'slb_sync_settings', $old_sync );
echo "\n{$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";

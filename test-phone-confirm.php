<?php
/**
 * Warranty 3.0.2 / spare parts 0.51.3 — the mobile number is confirmed by SMS code
 * before a projector is registered to it. Through the real endpoints and the AUN Care
 * app's own code engine (AUN_App_OTP, purpose 'register'). The bench is a test site:
 * AUN_APP_DEV_OTP hands the code back in the reply instead of texting it.
 *
 * Run:  cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file tests/test-phone-confirm.php --skip-themes
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
function section( $t ) { echo "\n$t\n"; }
if ( ! function_exists( 'slb_phone_gate' ) || ! class_exists( 'AUN_App_OTP' ) || ! AUN_App_OTP::dev_mode() ) { echo "needs warranty 3.0.2 + app api in dev-OTP mode\n"; exit( 1 ); }

global $wpdb;
$p = $wpdb->prefix; $tag = wp_rand( 1000, 9999 );
$old_opts = get_option( 'slb_warranty_opts', [] ); $old_otp = get_option( 'aun_alpha_otp', false );
$opts = (array) $old_opts; $opts['alpha_api_key'] = 'BENCH'; $opts['auto_approve_rule'] = 'match_serial_and_distributor';
$opts['sms_templates'] = [ 'received' => 'received {serial}', 'approved' => 'approved {serial}', 'rejected' => 'x', 'duplicate' => 'y' ];
update_option( 'slb_warranty_opts', $opts );
if ( ! defined( 'AUN_SP_ERP_API_KEY' ) ) { define( 'AUN_SP_ERP_API_KEY', 'BENCH-KEY' ); }
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$r = function ( $b ) { return [ 'response' => [ 'code' => 200, 'message' => '' ], 'body' => $b, 'headers' => [], 'cookies' => [] ]; };
	if ( false !== strpos( (string) $url, 'app-lookup/serial' ) ) { return $r( '{"success":true,"found":false,"data":null}' ); }
	if ( false !== strpos( (string) $url, 'sms.net.bd' ) ) { return $r( '{"error":0,"msg":"ok"}' ); }
	return $r( '{"success":true,"data":[]}' );
}, 1, 3 );
add_filter( 'pre_wp_mail', '__return_true', 1 );

$dealer = 'OTP Dealer ' . $tag; $model = 'AUN OTP ' . $tag;
$wpdb->insert( "{$p}slb_distributors", [ 'name' => $dealer ] ); $dist = (int) $wpdb->insert_id;
$wpdb->insert( "{$p}slb_products", [ 'name' => $model ] ); $prod = (int) $wpdb->insert_id;
$serials = [];
foreach ( [ 1, 2, 3, 4 ] as $n ) {
	$s = '5' . str_pad( (string) ( $tag * 100 + $n ), 11, '0', STR_PAD_LEFT ); $serials[] = $s;
	$wpdb->insert( "{$p}slb_serials", [ 'serial' => $s, 'product_id' => $prod, 'distributor_id' => $dist, 'shipped_date' => gmdate( 'Y-m-d', strtotime( '-40 days' ) ), 'source' => 'bench' ] );
}
function reg_row( $s ) { global $wpdb; return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}slb_registrations WHERE serial = %s", $s ) ); }
function fresh_limits() { global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%aun_app_otp_%' OR option_name LIKE '%slb_wr_rl%' OR option_name LIKE '%slb_wr_done_%' OR option_name LIKE '%aun_sp_rl_%'" ); wp_cache_flush(); }
function jpeg() { $t = wp_tempnam( 'inv' ); file_put_contents( $t, base64_decode( '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=' ) ); return [ 'name' => 'm.jpg', 'type' => 'image/jpeg', 'tmp_name' => $t, 'error' => 0, 'size' => filesize( $t ) ]; }
class PC_Done extends Exception {}
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_ajax_handler', function () { return function () { throw new PC_Done(); }; }, 99 );
function call( $fn, $post, $files = [] ) {
	$_POST = array_merge( [ 'lang' => 'en', 'nonce' => wp_create_nonce( 'slb_wr' ), '_nonce' => wp_create_nonce( 'aun_sp_public' ) ], $post ); $_REQUEST = $_POST; $_FILES = $files;
	ob_start(); try { $fn(); } catch ( PC_Done $e ) {} return json_decode( ob_get_clean(), true );
}
function phone( $number, $otp = '' ) { return call( 'slb_wr_ajax_phone', array_filter( [ 'phone' => $number, 'otp' => $otp ], 'strlen' ) ); }
function web( $serial, $number, $vtoken ) {
	return call( 'slb_wr_ajax_submit', [ 'serial' => $serial, 'name' => 'Karim', 'phone' => $number, 'email' => '', 'pdate' => gmdate( 'Y-m-d', strtotime( '-30 days' ) ), 'invoice' => 'M1', 'vtoken' => $vtoken ], [ 'invoice_file' => jpeg() ] );
}

// ---------------------------------------------------------------------------
section( '1. Nothing is registered to a number nobody confirmed' );
fresh_limits();
$j = web( $serials[0], '01711000101', '' );
ok( 'otp_needed' === ( $j['data']['code'] ?? '' ) && null === reg_row( $serials[0] ), 'no code entered: refused, nothing saved' );
$j = web( $serials[0], '01711000101', 'made-up-token' );
ok( 'otp_needed' === ( $j['data']['code'] ?? '' ) && null === reg_row( $serials[0] ), 'an invented token: refused' );

section( '2. ⭐ The customer types a WRONG number and presses Register' );
fresh_limits();
$wrong = '01711000999'; $right = '01711000102';
$j = phone( $wrong );
ok( 'otp_sent' === ( $j['data']['code'] ?? '' ) && $wrong === ( $j['data']['phone'] ?? '' ), "a code goes to the number they typed ($wrong), and the screen shows that number in full" );
$code_to_stranger = (string) ( $j['data']['dev_otp'] ?? '' );
$j = phone( $wrong, '000000' === $code_to_stranger ? '111111' : '000000' );
ok( 'otp_wrong' === ( $j['data']['code'] ?? '' ), 'they never got that SMS, so whatever they guess is "not right"' );
ok( null === reg_row( $serials[0] ), 'and still nothing is saved' );
fresh_limits();
$j = phone( $right );
ok( 'otp_sent' === ( $j['data']['code'] ?? '' ), '"Wrong number? Change it": a code goes to the corrected number' );
$j2 = phone( $right, $code_to_stranger );
ok( empty( $j2['success'] ), "the stranger's code does not confirm the right number" );
$j3 = phone( $right, (string) $j['data']['dev_otp'] );
$vt = (string) ( $j3['data']['vtoken'] ?? '' );
ok( ! empty( $j3['success'] ) && '' !== $vt, 'the code from their own SMS confirms it' );
$j = web( $serials[0], $wrong, $vt );
ok( 'otp_needed' === ( $j['data']['code'] ?? '' ) && null === reg_row( $serials[0] ), 'the confirmation is for THAT number only: switching back to the wrong one is refused' );
$j = web( $serials[0], $right, $vt );
$r = reg_row( $serials[0] );
ok( 'saved' === ( $j['data']['code'] ?? '' ) && $r && $right === $r->phone, 'registered — to the right number' );
ok( $r && false !== strpos( (string) $r->notes, 'number confirmed by SMS code' ), 'staff can see the number was confirmed' );

section( '3. A second projector in the same visit is not asked again' );
$j = web( $serials[1], $right, $vt );
ok( 'saved' === ( $j['data']['code'] ?? '' ) && $right === reg_row( $serials[1] )->phone, 'same number, same token: registered without a new code (30 minutes)' );

section( '4. The code: length, wait, wrong tries' );
fresh_limits();
$j = phone( '01711000103' );
ok( 4 === ( $j['data']['length'] ?? 0 ) && 4 === strlen( (string) ( $j['data']['dev_otp'] ?? '' ) ), 'always 4 digits since 3.0.5, whatever the site\'s login setting says (bench: 6)' );
// 3.0.5: our own wording (Settings), plus the line a phone needs to fill the code in.
$GLOBALS['pc_seen'] = array();
$pc_cap = function ( $v ) { if ( is_array( $v ) && false !== strpos( (string) ( $v['sms_template'] ?? '' ), '#[otp]' ) ) { $GLOBALS['pc_seen'] = $v; } return $v; };
add_filter( 'option_' . AUN_APP_OTP_OPTION, $pc_cap, 100 ); add_filter( 'default_option_' . AUN_APP_OTP_OPTION, $pc_cap, 100 );
$pc_opts = get_option( 'slb_warranty_opts', array() );
update_option( 'slb_warranty_opts', array_merge( (array) $pc_opts, array( 'otp_sms' => 'AUN warranty code [otp] ([min] min)' ) ) );
fresh_limits(); phone( '01711000109' );
ok( 0 === strpos( (string) ( $GLOBALS['pc_seen']['sms_template'] ?? '' ), 'AUN warranty code [otp] ([min] min)' ) && false !== strpos( $GLOBALS['pc_seen']['sms_template'], ' #[otp]' ), 'the SMS uses the wording from Settings, with the autofill line added' );
update_option( 'slb_warranty_opts', array_merge( (array) $pc_opts, array( 'otp_sms' => 'no code in this text' ) ) );
fresh_limits(); phone( '01711000110' );
ok( 0 === strpos( (string) ( $GLOBALS['pc_seen']['sms_template'] ?? '' ), '[otp] is your AUN code to register your projector' ), 'a saved text without [otp] is ignored: the built-in wording goes out' );
update_option( 'slb_warranty_opts', $pc_opts );
remove_filter( 'option_' . AUN_APP_OTP_OPTION, $pc_cap, 100 ); remove_filter( 'default_option_' . AUN_APP_OTP_OPTION, $pc_cap, 100 );
fresh_limits();
$j = phone( '01711000103' );
$j = phone( '01711000103' );
ok( 'otp_sent' === ( $j['data']['code'] ?? '' ) && ( $j['data']['resend_wait'] ?? 0 ) > 0 && empty( $j['data']['dev_otp'] ), 'asking again at once: no second SMS, the box shows the wait before "Send a new code"' );
fresh_limits();
update_option( 'aun_alpha_otp', array_merge( (array) $old_otp, [ 'otp_length' => 4 ] ) );
$j = phone( '01711000104' );
ok( 4 === ( $j['data']['length'] ?? 0 ) && 4 === strlen( (string) ( $j['data']['dev_otp'] ?? '' ) ), 'set to 4 (as on the live site, and the app): a 4-digit code, and the form is told 4' );
$good = (string) $j['data']['dev_otp']; $bad = '0000' === $good ? '1111' : '0000';
$codes = [];
for ( $i = 0; $i < 5; $i++ ) { $codes[] = phone( '01711000104', $bad )['data']['code'] ?? ''; }
ok( 'otp_wrong' === $codes[0] && 'otp_locked' === end( $codes ), 'five wrong tries: locked ("Send a new code")' );
ok( empty( phone( '01711000104', $good )['success'] ), 'and even the right code no longer works until a new one is sent' );
false === $old_otp ? delete_option( 'aun_alpha_otp' ) : update_option( 'aun_alpha_otp', $old_otp );
ok( 'otp_phone' === ( call( 'slb_wr_ajax_phone', [ 'phone' => '12345' ] )['data']['fields'] ? 'otp_phone' : '' ), 'not a mobile number: no SMS, the field is marked' );
$codes_cross = slb_phone_gate( '01711000105' );
ok( ! AUN_App_OTP::verify( AUN_App_Phone::normalize( '01711000105' ), (string) ( $codes_cross['dev_otp'] ?? '' ), '' )['ok'], 'a registration code cannot be used to LOG IN to the app (its own purpose)' );

section( '5. Spare parts: asked only when the request registers the projector' );
fresh_limits();
$sp = null;
foreach ( $GLOBALS['wp_filter']['wp_ajax_nopriv_aun_sp_submit']->callbacks as $cbs ) { foreach ( $cbs as $cb ) { if ( is_array( $cb['function'] ) ) { $sp = $cb['function'][0]; } } }
$part = ''; foreach ( AUN_SP_Parts::active() as $pt ) { if ( 'none' === $pt['photo'] ) { $part = $pt['key']; break; } }
$f = call( [ $sp, 'ajax_find' ], [ 'query' => $serials[2] ] );
$m = $f['data']['matches'][0] ?? [];
$base = [ 'search_by' => 'auto', 'query' => $serials[2], 'selected_source' => 'dealer', 'selected_order' => $m['order_number'] ?? '', 'parts' => [ $part ], 'qty' => [ $part => 1 ], 'confirm_duplicate' => '1', 'current_name' => 'Parts', 'current_phone' => '01711000106', 'current_address' => 'Sylhet', 'reg_date' => gmdate( 'Y-m-d', strtotime( '-30 days' ) ) ];
$j = call( [ $sp, 'ajax_submit' ], $base, [ 'reg_memo' => jpeg() ] );
$reqs = function () use ( $wpdb ) { return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . AUN_SP_Install::table( 'requests' ) ); };
ok( 'otp_needed' === ( $j['data']['code'] ?? '' ) && null === reg_row( $serials[2] ), 'registering without a confirmed number: refused before anything is saved' );
$g = call( [ $sp, 'ajax_reg_phone' ], [ 'phone' => '01711000106' ] );
ok( 'otp_sent' === ( $g['data']['code'] ?? '' ) && '01711000106' === ( $g['data']['phone'] ?? '' ), 'the parts form gets the same code step' );
$v = call( [ $sp, 'ajax_reg_phone' ], [ 'phone' => '01711000106', 'otp' => (string) $g['data']['dev_otp'] ] );
$before = $reqs();
$j = call( [ $sp, 'ajax_submit' ], $base + [ 'vtoken' => (string) ( $v['data']['vtoken'] ?? '' ) ], [ 'reg_memo' => jpeg() ] );
$r = reg_row( $serials[2] );
ok( ! empty( $j['success'] ) && $r && '01711000106' === $r->phone && false !== strpos( (string) $r->notes, 'number confirmed by SMS code' ), 'with the code: the request is sent and the projector registered to the confirmed number' );
$made = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . AUN_SP_Install::table( 'requests' ) . ' WHERE ref = %s', $j['data']['ref'] ?? '-' ) );
$f4 = call( [ $sp, 'ajax_find' ], [ 'query' => $serials[3] ] );
$j = call( [ $sp, 'ajax_submit' ], array_merge( $base, [ 'query' => $serials[3], 'selected_order' => $f4['data']['matches'][0]['order_number'] ?? '', 'current_phone' => '01711000107', 'reg_skip' => '1', 'reg_date' => '' ] ) );
$made2 = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . AUN_SP_Install::table( 'requests' ) . ' WHERE ref = %s', $j['data']['ref'] ?? '-' ) );
ok( ! empty( $j['success'] ) && $made2 && null === reg_row( $serials[3] ), '"I don\'t have the memo" (nothing registered): no code asked, the request goes through as before' );

// --------------------------------------------------------------------------- cleanup
$up = wp_upload_dir();
foreach ( $serials as $s ) { $r = reg_row( $s ); if ( $r && $r->invoice_file ) { @unlink( str_replace( $up['baseurl'], $up['basedir'], $r->invoice_file ) ); } $wpdb->delete( "{$p}slb_registrations", [ 'serial' => $s ] ); $wpdb->delete( "{$p}slb_serials", [ 'serial' => $s ] ); }
foreach ( array_filter( [ $made, $made2 ] ) as $id ) { foreach ( [ 'requests' => 'id', 'request_items' => 'request_id', 'events' => 'request_id' ] as $t => $col ) { $wpdb->delete( AUN_SP_Install::table( $t ), [ $col => $id ] ); } }
$wpdb->delete( "{$p}slb_distributors", [ 'id' => $dist ] ); $wpdb->delete( "{$p}slb_products", [ 'id' => $prod ] );
fresh_limits(); $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%slb_pv_%'" );
update_option( 'slb_warranty_opts', $old_opts );
echo "\n{$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";

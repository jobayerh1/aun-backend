<?php
/**
 * Spare parts 0.52.0 — the tracking page: one box, and an SMS code for a mobile-number search.
 * Before: a mobile number alone listed that number's requests, and a reference is all it takes
 * to approve / decline a quote, start a payment or replace a photo.
 *
 * Run:  cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file tests/test-sp-track-code.php --skip-themes
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
function section( $t ) { echo "\n$t\n"; }
class SpTrackDie extends Exception {}
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_ajax_handler', function () { return function () { throw new SpTrackDie(); }; } );
if ( ! method_exists( 'AUN_SP_Tracking', 'local_phone' ) || ! class_exists( 'AUN_App_OTP' ) ) { echo "spare parts 0.52 / app api not active\n"; exit( 1 ); }

global $wpdb;
$t_req = AUN_SP_Install::table( 'requests' );
$GLOBALS['trk'] = new AUN_SP_Tracking();
$GLOBALS['ipn'] = 40;
function wipe() { global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%aun\\_app\\_otp\\_%' OR option_name LIKE '%\\_transient\\_%aun\\_sp\\_rl%'" ); wp_cache_flush(); }
function track( $query, $extra = array(), $new_visitor = true ) {
	if ( $new_visitor ) { $GLOBALS['ipn']++; }
	$_SERVER['REMOTE_ADDR'] = '203.0.113.' . $GLOBALS['ipn'];
	$_POST = array_merge( array( '_nonce' => wp_create_nonce( 'aun_sp_public' ), 'by' => 'auto', 'query' => $query, 'lang' => 'en' ), $extra );
	ob_start();
	try { $GLOBALS['trk']->ajax_track(); } catch ( SpTrackDie $e ) {}
	return (array) json_decode( (string) ob_get_clean(), true );
}
$tag   = wp_rand( 1000, 9999 );
$phone = '0179955' . $tag;
$other = '0188844' . $tag;
$made  = array();
foreach ( array( array( 'SP-2026-T' . $tag . 'A', $phone ), array( 'SP-2026-T' . $tag . 'B', '88' . $phone ), array( 'SP-2026-T' . $tag . 'C', $other ) ) as $r ) {
	$wpdb->insert( $t_req, array( 'ref' => $r[0], 'customer_name' => 'Bench', 'phone_current' => $r[1], 'model' => 'AUN A45 Pro', 'overall_status' => 'in_progress', 'created_at' => current_time( 'mysql' ) ) );
	$made[] = (int) $wpdb->insert_id;
}
wipe();

section( 'One box: a reference' );
$a = track( 'sp-2026-t' . $tag . 'a' );
ok( ! empty( $a['success'] ) && 1 === count( $a['data']['requests'] ) && 'SP-2026-T' . $tag . 'A' === $a['data']['requests'][0]['ref'], 'a reference (typed in small letters) opens that request, no code asked' );
$old = track( 'SP-2026-T' . $tag . 'A', array( 'by' => 'ref' ) );
ok( ! empty( $old['success'] ), 'a page cached with the old tabs (by=ref) still works' );
$nf = track( 'SP-2026-NOPE99' );
ok( empty( $nf['success'] ) && empty( $nf['data']['code'] ), 'an unknown reference: "not found", as before' );

section( 'One box: a mobile number needs its SMS code' );
$none = track( '01700000001' );
ok( empty( $none['success'] ) && 'otp_sent' !== ( $none['data']['code'] ?? '' ) && empty( $none['data']['dev_otp'] ), 'a number with no request: "not found", and NO code is sent to it' );
$s = track( '+880 ' . substr( $phone, 1, 4 ) . '-' . substr( $phone, 5 ) );
ok( empty( $s['success'] ) && 'otp_sent' === ( $s['data']['code'] ?? '' ) && $phone === ( $s['data']['phone'] ?? '' ) && empty( $s['data']['requests'] ), 'a number with requests (typed as +880 ...): a code is sent, nothing is listed yet' );
$code = (string) ( $s['data']['dev_otp'] ?? '' );
ok( 4 === strlen( $code ) && 4 === ( $s['data']['length'] ?? 0 ), 'the code is 4 digits' );
$oldjs = track( $phone, array( 'by' => 'phone' ) );
ok( empty( $oldjs['success'] ) && false !== strpos( (string) ( $oldjs['data']['message'] ?? '' ), 'reload' ), 'a page cached with the old script: told to reload (it has no code box), nothing listed' );
$w = track( $phone, array( 'otp' => '0000' === $code ? '1111' : '0000' ) );
ok( empty( $w['success'] ) && 'otp_wrong' === ( $w['data']['code'] ?? '' ), 'a wrong code: refused' );
$v = track( $phone, array( 'otp' => $code ) );
$refs = wp_list_pluck( $v['data']['requests'] ?? array(), 'ref' ); sort( $refs );
ok( ! empty( $v['success'] ) && array( 'SP-2026-T' . $tag . 'A', 'SP-2026-T' . $tag . 'B' ) === $refs, 'the right code: both of this number\'s requests (stored as 01... and 8801...), and nobody else\'s' );
$tok = (string) ( $v['data']['token'] ?? '' );
ok( '' !== $tok, 'and a "remembered on this phone" token comes back' );
$again = track( $phone, array( 'tok' => wp_json_encode( array( $tok ) ) ) );
ok( ! empty( $again['success'] ) && 2 === count( $again['data']['requests'] ), 'next search from that phone: straight in, no new code' );
$steal = track( $other, array( 'tok' => wp_json_encode( array( $tok ) ) ) );
ok( 'otp_sent' === ( $steal['data']['code'] ?? '' ), 'that token does not open another number' );
$forged = track( $phone, array( 'tok' => wp_json_encode( array( preg_replace( '/\.[a-f0-9]+$/', '.' . str_repeat( 'b', 32 ), $tok ), 'junk', 5 ) ) ) );
ok( 'otp_sent' === ( $forged['data']['code'] ?? '' ) || 'otp_limit' === ( $forged['data']['code'] ?? '' ), 'a forged token opens nothing' );

section( 'The code SMS text' );
$seen = array();
// Keep the settings as they were at the moment the SMS was built (they are read again afterwards).
$cap = function ( $val ) use ( &$seen ) { if ( is_array( $val ) && false !== strpos( (string) ( $val['sms_template'] ?? '' ), '#[otp]' ) ) { $seen = $val; } return $val; };
foreach ( array( 'AUN parts code [otp], valid [min] min' => 'AUN parts code [otp], valid [min] min', '' => '[otp] is your AUN code to see your spare-parts requests' ) as $set => $expect ) {
	if ( '' === $set ) { delete_option( AUN_SP_Messages::OPT_SMS_TRACK_OTP ); } else { update_option( AUN_SP_Messages::OPT_SMS_TRACK_OTP, $set ); }
	wipe(); $seen = array();
	add_filter( 'option_' . AUN_APP_OTP_OPTION, $cap, 100 ); add_filter( 'default_option_' . AUN_APP_OTP_OPTION, $cap, 100 );
	track( $phone );
	remove_filter( 'option_' . AUN_APP_OTP_OPTION, $cap, 100 ); remove_filter( 'default_option_' . AUN_APP_OTP_OPTION, $cap, 100 );
	$tpl = (string) ( $seen['sms_template'] ?? '' );
	ok( 0 === strpos( $tpl, $expect ) && false !== strpos( $tpl, ' #[otp]' ) && 4 === (int) ( $seen['otp_length'] ?? 0 ), ( '' === $set ? 'no text saved: the built-in wording' : 'your own wording from Messages' ) . ', plus the autofill line, 4 digits' );
}
delete_option( AUN_SP_Messages::OPT_SMS_TRACK_OTP );

foreach ( $made as $id ) { $wpdb->delete( $t_req, array( 'id' => $id ) ); }
wipe();
echo "\n== sp-track-code: {$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";

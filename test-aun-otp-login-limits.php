<?php
/**
 * AUN Alpha OTP Login 1.0.3 — separate per-phone and per-connection limits, trusted client IP.
 *
 * Run:  cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file tests/test-aun-otp-login-limits.php --skip-themes
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
function section( $t ) { echo "\n$t\n"; }
if ( ! class_exists( 'AUN_Alpha_OTP_Session' ) ) { echo "aun-alpha-otp-login not active\n"; exit( 1 ); }

global $wpdb;
function wipe() { global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%aun\\_alpha\\_otp\\_rl%'" ); wp_cache_flush(); }
function from( $remote, $cf = null, $xff = null ) {
	$_SERVER['REMOTE_ADDR'] = $remote;
	if ( null === $cf ) { unset( $_SERVER['HTTP_CF_CONNECTING_IP'] ); } else { $_SERVER['HTTP_CF_CONNECTING_IP'] = $cf; }
	if ( null === $xff ) { unset( $_SERVER['HTTP_X_FORWARDED_FOR'] ); } else { $_SERVER['HTTP_X_FORWARDED_FOR'] = $xff; }
}
$old_opts = get_option( AUN_ALPHA_OTP_OPTION, null );

section( 'Which address counts as the visitor\'s' );
from( '172.64.10.20', '103.230.104.5' );
ok( '103.230.104.5' === AUN_Alpha_OTP_Session::client_ip(), 'a request that really comes through Cloudflare: the visitor\'s own address from Cloudflare\'s header' );
from( '2606:4700:10::1', '103.230.104.6' );
ok( '103.230.104.6' === AUN_Alpha_OTP_Session::client_ip(), 'the same through a Cloudflare IPv6 edge' );
from( '203.0.113.9', '1.2.3.4' );
ok( '203.0.113.9' === AUN_Alpha_OTP_Session::client_ip(), 'a made-up Cloudflare header from anyone else is ignored (it used to be believed)' );
from( '203.0.113.9', null, '5.6.7.8' );
ok( '203.0.113.9' === AUN_Alpha_OTP_Session::client_ip(), 'a made-up X-Forwarded-For header is ignored too' );
from( '127.0.0.1', '103.230.104.7' );
ok( '103.230.104.7' === AUN_Alpha_OTP_Session::client_ip(), 'a proxy on the host itself is still trusted' );

section( 'Two limits instead of one' );
$sess = new AUN_Alpha_OTP_Session();
update_option( AUN_ALPHA_OTP_OPTION, array_merge( (array) $old_opts, array( 'max_per_day' => 10 ) ) );   // saved before 1.0.3: no max_per_ip
$o = aun_alpha_otp_get_options();
ok( 50 === (int) $o['max_per_ip'], 'settings saved before 1.0.3 get the new connection limit of 50 automatically' );
wipe(); from( '172.64.10.20', '103.230.104.50' );   // one mobile-operator address, many customers
$blocked_at = 0;
for ( $i = 1; $i <= 60; $i++ ) {
	$phone = '88017' . str_pad( (string) $i, 8, '0', STR_PAD_LEFT );
	if ( $sess->is_rate_limited( $phone, 10 ) ) { $blocked_at = $i; break; }
	$sess->record_request( $phone );
}
ok( 51 === $blocked_at, 'customers sharing one operator address: the 51st code request is the first refused (it used to be the 11th) [' . $blocked_at . ']' );
wipe(); from( '172.64.10.20', '103.230.104.51' );
$n = 0;
while ( ! $sess->is_rate_limited( '8801711000001', 10 ) && $n < 30 ) { $sess->record_request( '8801711000001' ); $n++; }
ok( 10 === $n, 'one phone number still gets 10 codes a day (' . $n . ')' );
ok( ! $sess->is_rate_limited( '8801711000002', 10 ), 'and the next customer on that same address is not affected' );
wipe(); from( '172.64.10.20', '103.230.104.52' );
for ( $i = 0; $i < 10; $i++ ) { $sess->record_request( '8801711000003' ); }
ok( $sess->is_rate_limited( '8801711000004', 10, 10 ) && ! $sess->is_rate_limited( '8801711000004', 10, 50 ), 'the connection limit follows the setting' );
ok( $sess->is_rate_limited( '8801711000004', 10, 5 ), 'a connection limit set below the phone limit is raised to it, never lower' );

section( 'Spoofed headers no longer dodge the limit' );
wipe(); $n = 0;
for ( $i = 1; $i <= 80; $i++ ) {
	from( '203.0.113.77', '10.0.' . intdiv( $i, 250 ) . '.' . ( $i % 250 ) );   // a new made-up address every time
	$phone = '88019' . str_pad( (string) $i, 8, '0', STR_PAD_LEFT );
	if ( $sess->is_rate_limited( $phone, 10 ) ) { break; }
	$sess->record_request( $phone ); $n++;
}
ok( 50 === $n, 'a script inventing a new address for every request is stopped at 50 (before: never) [' . $n . ']' );

section( 'The settings screen' );
if ( ! class_exists( 'AUN_Alpha_OTP_Admin' ) ) { require_once WP_PLUGIN_DIR . '/aun-alpha-otp-login/admin/class-aun-alpha-otp-admin.php'; }   // loaded only inside wp-admin
wp_set_current_user( 1 ); $adm = new AUN_Alpha_OTP_Admin();
$base = aun_alpha_otp_get_options();
$c1 = $adm->sanitize( array_merge( $base, array( 'max_per_ip' => 5 ) ) );
$c2 = $adm->sanitize( array_merge( $base, array( 'max_per_ip' => 99999 ) ) );
$c3 = $adm->sanitize( array_merge( $base, array( 'max_per_ip' => 120 ) ) );
ok( 10 === $c1['max_per_ip'] && 1000 === $c2['max_per_ip'] && 120 === $c3['max_per_ip'], 'connection limit saved within 10 to 1000 (5 -> 10, 99999 -> 1000, 120 stays)' );
ob_start(); $adm->render_page(); $page = (string) ob_get_clean();
ok( false !== strpos( $page, '[max_per_ip]' ) && false !== strpos( $page, 'Max OTPs per connection per day' ), 'the settings page shows the new "per connection" field' );

wipe();
if ( null === $old_opts ) { delete_option( AUN_ALPHA_OTP_OPTION ); } else { update_option( AUN_ALPHA_OTP_OPTION, $old_opts ); }
unset( $_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'] );
echo "\n== otp-login-limits: {$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";

<?php
/**
 * AUN Spare Parts 0.49.0 — customer SMS for a MASKED sender ID.
 *
 * Run:  cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file <this file> --skip-themes
 *
 * Owner, 2026-10-21: the final quote reminder said "...or reply to this number if you
 * have a question." Our SMS come from a masked sender name ("AUN"); nobody can reply.
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
if ( ! class_exists( 'AUN_SP_Messages' ) ) { echo "plugin not active\n"; exit( 1 ); }
global $wpdb;
wp_set_current_user( 1 );
$M = 'AUN_SP_Messages';

/* capture SMS (priority 20: the bench SMS stub sits at 10) */
$GLOBALS['sms'] = array();
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( false !== strpos( (string) $url, 'sms.net.bd' ) ) {
		$body = is_array( $args['body'] ?? null ) ? $args['body'] : array();
		parse_str( is_string( $args['body'] ?? null ) ? $args['body'] : '', $parsed );
		$GLOBALS['sms'][] = (string) ( $body['msg'] ?? $parsed['msg'] ?? '' );
		return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'body' => '{"error":0,"msg":"Request successfully submitted","data":{"request_id":1}}', 'headers' => array(), 'cookies' => array() );
	}
	return $pre;
}, 20, 3 );
if ( ! AUN_SP_SMS::is_configured() ) { update_option( AUN_SP_SMS::ALPHA_OPTION, array( 'api_key' => 'BENCH' ) ); }

$keep_phone = get_option( 'aun_sp_contact_phone', '' );
$saved = array();
foreach ( array_keys( $M::sms_defaults() ) as $k ) { $saved[ $k ] = get_option( $k, null ); }

echo "\n=== 1. The default wording never asks for a reply ===\n";
foreach ( array_keys( $M::sms_defaults() ) as $k ) { delete_option( $k ); }
ok( array() === $M::asks_for_reply(), 'no default message says "reply" (the WhatsApp chase is exempt: a reply there reaches us)' );
ok( false === stripos( $M::sms( $M::OPT_SMS_REMIND2 ), 'reply' ), 'final reminder: the "reply to this number" sentence is gone' );
ok( false === stripos( $M::sms( $M::OPT_SMS_RECEIVED ), 'save this number' ), 'request received: no "save this number" (there is no number to save)' );
ok( false !== strpos( $M::sms( $M::OPT_SMS_REJECT ), '{contact}' ) && false !== strpos( $M::sms( $M::OPT_SMS_DONE ), '{contact}' ), 'rejection and delivered messages carry {contact}' );

echo "\n=== 2. A live site still on the OLD wording is updated on plugin update ===\n";
update_option( $M::OPT_SMS_REMIND2, 'AUN: last reminder - your spare-parts quote {ref} (Tk {total}) expires on {expires} and your part has not been ordered. Approve here: {track} - or reply to this number if you have a question.' );
update_option( $M::OPT_SMS_RECEIVED, 'AUN: thank you! Your spare-parts request {ref} has been received. Save this number and track it any time here: {track}' );
update_option( $M::OPT_SMS_REJECT, 'AUN: update on your spare-parts request {ref}. {reason} {coupon}' );
update_option( $M::OPT_SMS_DONE, 'AUN: your spare parts for {ref} have been delivered - thank you for staying with AUN. If anything is wrong with the part, contact us within 3 days. {phone}' );
update_option( $M::OPT_SMS_QUOTE, 'MY OWN QUOTE WORDING {ref} {track}' ); // an admin's own edit
update_option( 'aun_sp_db_version', '12' );
AUN_SP_Install::activate();
$d = $M::sms_defaults();
ok( (int) get_option( 'aun_sp_db_version' ) >= 13, 'the migration ran (DB version 13 or later)' );
ok( get_option( $M::OPT_SMS_REMIND2 ) === $d[ $M::OPT_SMS_REMIND2 ], 'final reminder -> new wording' );
ok( get_option( $M::OPT_SMS_RECEIVED ) === $d[ $M::OPT_SMS_RECEIVED ], 'request received -> new wording' );
ok( get_option( $M::OPT_SMS_REJECT ) === $d[ $M::OPT_SMS_REJECT ], 'rejection -> new wording' );
ok( get_option( $M::OPT_SMS_DONE ) === $d[ $M::OPT_SMS_DONE ], 'delivered -> new wording' );
ok( 'MY OWN QUOTE WORDING {ref} {track}' === get_option( $M::OPT_SMS_QUOTE ), 'a message the admin wrote themselves is left exactly as it was' );
ok( null !== get_option( $M::OPT_SMS_CONTACT, null ), 'the new contact line is stored, so it shows on the Messages page' );

echo "\n=== 3. A CUSTOMISED message keeps its wording - only the reply sentence goes ===\n";
update_option( $M::OPT_SMS_REMIND2, 'AUN: FINAL notice for {ref} - approve now: {track} - or reply to this number if you have a question.' );
update_option( 'aun_sp_db_version', '12' );
AUN_SP_Install::activate();
ok( 'AUN: FINAL notice for {ref} - approve now: {track} {contact}' === get_option( $M::OPT_SMS_REMIND2 ), 'became: "' . get_option( $M::OPT_SMS_REMIND2 ) . '"' );

echo "\n=== 4. What the customer actually receives ===\n";
foreach ( array_keys( $M::sms_defaults() ) as $k ) { delete_option( $k ); }
$t_req  = AUN_SP_Install::table( 'requests' );
$wpdb->delete( $t_req, array( 'ref' => 'SP-2026-X7XJVG' ) ); // left over if an earlier run stopped half-way
$wpdb->insert( $t_req, array( 'ref' => 'SP-2026-X7XJVG', 'model' => 'AUN U002', 'customer_name' => 'Masked Test', 'phone_current' => '01799000666',
	'overall_status' => 'quote_sent', 'quote_total' => 250, 'quoted_at' => current_time( 'mysql' ),
	'quote_expires_at' => '2026-10-21 23:59:00', 'created_at' => current_time( 'mysql' ) ) );
$rid = (int) $wpdb->insert_id;
ok( $rid > 0, 'test request created' );
$sc = new ReflectionMethod( 'AUN_SP_Requests', 'sms_customer' ); $sc->setAccessible( true );
$send = function ( $type, $reason = '' ) use ( $sc, $rid ) { $GLOBALS['sms'] = array(); $sc->invoke( new AUN_SP_Requests(), $rid, $type, 'quote_sent', $reason ); return $GLOBALS['sms'][0] ?? ''; };

update_option( 'aun_sp_contact_phone', '01787698268' );
$final = $send( 'remind_final' );
echo "        final reminder: $final\n";
ok( false === stripos( $final, 'reply' ), 'no "reply" in the final reminder' );
ok( false !== strpos( $final, 'Need help? Call or WhatsApp 01787698268.' ), 'it ends with a real number to call or WhatsApp' );
$is_gsm = ! preg_match( '/[^\x0A\x0D\x20-\x7E]/', $final );
$parts  = strlen( $final ) <= 160 ? 1 : (int) ceil( strlen( $final ) / 153 );
ok( $is_gsm && $parts <= 2, 'plain GSM text, ' . strlen( $final ) . ' characters = ' . $parts . ' SMS part(s) (the old text was 2 as well)' );
$rej = $send( 'rejected', 'We checked with the factory: this part is discontinued.' );
echo "        rejection:      $rej\n";
ok( false !== strpos( $rej, 'Need help? Call or WhatsApp 01787698268.' ), 'rejection: tells them how to take up "we can suggest an upgrade"' );
$done = $send( 'done', 'LCD screen' );
echo "        delivered:      $done\n";
ok( false !== strpos( $done, 'tell us within 3 days. Need help? Call or WhatsApp 01787698268.' ), 'delivered: "tell us within 3 days" + how' );

update_option( 'aun_sp_contact_phone', '' );
$final = $send( 'remind_final' );
echo "        final, no phone: $final
";
ok( false === strpos( $final, 'Need help' ) && '?ref=SP-2026-X7XJVG' === substr( $final, -19 ), 'no contact phone set: the line is left out (no dangling "Need help?"), message ends on the link' );
$done = $send( 'done', 'LCD screen' );
ok( 'tell us within 3 days.' === substr( $done, -22 ), 'delivered, no phone: ends cleanly' );

echo "\n=== 5. The Messages page ===\n";
if ( ! class_exists( 'AUN_SP_Admin' ) ) { require_once WP_PLUGIN_DIR . '/aun-spare-parts/includes/class-aun-sp-admin.php'; } // admin-only include
$adm = new AUN_SP_Admin();
update_option( 'aun_sp_contact_phone', '' );
update_option( $M::OPT_SMS_PAID, 'AUN: paid {ref}. Reply YES to confirm.' );
ob_start(); $adm->page_messages(); $page = ob_get_clean();
ok( false !== strpos( $page, 'Customers cannot reply to these SMS.' ) && false !== strpos( $page, 'Payment received' ), 'a message that asks for a reply is flagged by name' );
ok( false !== strpos( $page, 'No contact phone set.' ), 'a missing contact phone is flagged' );
ok( false !== strpos( $page, 'name="sms_contact"' ), 'the contact line can be edited' );
delete_option( $M::OPT_SMS_PAID );
update_option( 'aun_sp_contact_phone', '01787698268' );
ob_start(); $adm->page_messages(); $page = ob_get_clean();
ok( false === strpos( $page, 'Customers cannot reply to these SMS.' ) && false === strpos( $page, 'No contact phone set.' ), 'with the defaults and a phone set: no warnings' );
$_POST = array( 'aun_sp_messages_nonce' => wp_create_nonce( 'aun_sp_messages' ), 'sms_contact' => 'Questions? WhatsApp {phone}.', 'r_count' => 0 );
foreach ( array( 'sms_received','sms_status','sms_parts','sms_reject','sms_photo','sms_quote','sms_approved','sms_pay','sms_paid','sms_refund','sms_remind','sms_remind_final','sms_expired','sms_declined','sms_coupon','sms_done','wa_chase' ) as $f ) { $_POST[ $f ] = 'x {ref}'; }
ob_start(); $adm->page_messages(); ob_end_clean();
ok( 'Questions? WhatsApp {phone}.' === get_option( $M::OPT_SMS_CONTACT ), 'saving the page stores an edited contact line' );
$_POST = array();

echo "\n=== 6. Tracking page: no 'reply' beside the Approve button ===\n";
$js = file_get_contents( WP_PLUGIN_DIR . '/aun-spare-parts/assets/sp-track.js' );
ok( false !== strpos( $js, "reply_by: 'Please decide by {date}'" ) && false !== strpos( $js, "last_day: 'Last day to decide'" ), 'deadline says "Please decide by …" / "Last day to decide"' );

/* tidy */
$wpdb->delete( $t_req, array( 'id' => $rid ) );
foreach ( $saved as $k => $v ) { if ( null === $v ) { delete_option( $k ); } else { update_option( $k, $v ); } }
update_option( 'aun_sp_contact_phone', $keep_phone );
printf( "\n%d passed, %d failed\n", $GLOBALS['g_pass'], $GLOBALS['g_fail'] );
exit( $GLOBALS['g_fail'] ? 1 : 0 );

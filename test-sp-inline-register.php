<?php
/**
 * AUN Spare Parts 0.51 -- a dealer's unit is registered with the parts request.
 *
 * Through the real ajax_find() / ajax_submit(), with the app's real registration code
 * (AUN_App_Warranty::register_device) and the warranty plugin's real tables. The ERP and
 * the SMS gateway are scripted.
 *
 * Run:  cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file tests/test-sp-inline-register.php --skip-themes
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
function section( $t ) { echo "\n$t\n"; }

if ( ! class_exists( 'AUN_SP_Form' ) || ! class_exists( 'AUN_App_Warranty' ) || ! function_exists( 'slb_send_sms' ) ) { echo "spare parts / app api / warranty plugin not active\n"; exit( 1 ); }
if ( ! defined( 'AUN_SP_ERP_API_KEY' ) ) { define( 'AUN_SP_ERP_API_KEY', 'BENCH-KEY' ); }

global $wpdb;
$tag      = 'REG' . wp_rand( 1000, 9999 );
$old_sync = get_option( 'slb_sync_settings', array() );
$old_slb  = get_option( 'slb_warranty_opts', array() );
update_option( 'slb_sync_settings', array_merge( (array) $old_sync, array( 'erp_base_url' => 'https://erp.test', 'erp_secret' => 'x', 'dealer_group_id' => 5 ) ) );
// The warranty plugin's own SMS, switched on so we can see where it goes.
$slb = (array) $old_slb;
$slb['alpha_api_key']     = 'BENCH';
$slb['auto_approve_rule'] = 'match_serial_and_distributor';
$slb['sms_templates']     = array_merge( (array) ( $slb['sms_templates'] ?? array() ), array(
	'received'  => 'SmartLiving: We received your warranty registration for serial {serial}.',
	'approved'  => 'SmartLiving: Registration approved for serial {serial}. Warranty starts {start} and ends {end}.',
	'mismatch'  => 'SmartLiving: Serial {serial} exists but the details do not match.',
	'not_found' => 'SmartLiving: We could not find serial {serial}.',
) );
update_option( 'slb_warranty_opts', $slb );
if ( ! AUN_SP_SMS::is_configured() ) { update_option( AUN_SP_SMS::ALPHA_OPTION, array( 'api_key' => 'BENCH' ) ); }

$GLOBALS['erp_app'] = array(); $GLOBALS['erp_sales'] = array(); $GLOBALS['sms'] = array(); $GLOBALS['mail'] = null;
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$reply = function ( $code, $body ) { return array( 'response' => array( 'code' => $code, 'message' => '' ), 'body' => $body, 'headers' => array(), 'cookies' => array() ); };
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
	if ( false !== strpos( (string) $url, 'sales-lookup' ) ) {
		$rows = $GLOBALS['erp_sales'][ $q['search_by'] . ':' . $q['query'] ] ?? array();
		return $reply( 200, wp_json_encode( array( 'success' => true, 'count' => count( $rows ), 'data' => $rows ) ) );
	}
	if ( false !== strpos( (string) $url, 'app-lookup/serial' ) ) {
		$row = $GLOBALS['erp_app'][ $q['serial'] ] ?? null;
		return $reply( 200, wp_json_encode( array( 'success' => true, 'found' => (bool) $row, 'data' => $row ) ) );
	}
	if ( false !== strpos( (string) $url, 'sms.net.bd' ) ) {
		$b = is_array( $args['body'] ?? null ) ? $args['body'] : array();
		$GLOBALS['sms'][] = array( preg_replace( '/^88/', '', (string) ( $b['to'] ?? ( $q['to'] ?? '' ) ) ), (string) ( $b['msg'] ?? ( $q['msg'] ?? '' ) ) );
		return $reply( 200, '{"error":0,"msg":"ok"}' );
	}
	return $reply( 200, '{}' );
}, 1, 3 );
add_filter( 'pre_wp_mail', function ( $r, $atts ) { $GLOBALS['mail'] = $atts; return true; }, 1, 2 );

$t_reg  = AUN_App_Warranty::t_regs();
$t_ser  = $wpdb->prefix . 'slb_serials';
$t_dist = $wpdb->prefix . 'slb_distributors';
$t_prod = $wpdb->prefix . 'slb_products';
$t_req  = AUN_SP_Install::table( 'requests' );

$dealer  = 'Bench Dealer ' . $tag;
$d_phone = '01700000077';
$model   = 'AUN Bench ' . $tag;
$wpdb->insert( $t_dist, array( 'name' => $dealer ) ); $dist_id = (int) $wpdb->insert_id;
$wpdb->insert( $t_prod, array( 'name' => $model ) );  $prod_id = (int) $wpdb->insert_id;
// eval-file runs this file inside a function: anything the helpers read must be a real global.
foreach ( array( 'dealer', 'd_phone', 'model', 'dist_id', 'prod_id' ) as $g ) { $GLOBALS[ $g ] = $$g; }
$GLOBALS['serials'] = array();

$shipped     = gmdate( 'Y-m-d', strtotime( '-60 days' ) );
$bought      = gmdate( 'Y-m-d', strtotime( '-50 days' ) );
$old_ship    = gmdate( 'Y-m-d', strtotime( '-420 days' ) );
function serial( $n ) { return '8' . str_pad( (string) ( $GLOBALS['tagn'] * 100 + $n ), 11, '0', STR_PAD_LEFT ); }
$GLOBALS['tagn'] = (int) substr( $tag, 3 );
function stock( $serial, $shipped, $with_row = true ) {
	global $wpdb;
	if ( $with_row ) {
		$wpdb->insert( $wpdb->prefix . 'slb_serials', array( 'serial' => $serial, 'product_id' => $GLOBALS['prod_id'], 'distributor_id' => $GLOBALS['dist_id'], 'shipped_date' => $shipped ) );
	}
	$GLOBALS['erp_app'][ $serial ] = array( 'serial' => $serial, 'sale_date' => "$shipped 10:00:00", 'invoice_no' => 'SLA-D' . substr( $serial, -4 ), 'contact_id' => 77, 'contact_name' => $GLOBALS['dealer'], 'contact_mobile' => $GLOBALS['d_phone'], 'customer_group_id' => 5, 'product_id' => 9901, 'product_name' => $GLOBALS['model'], 'product_sku' => 'X' );
	$GLOBALS['serials'][] = $serial;
}
$s_ok   = serial( 1 ); stock( $s_ok, $shipped );                  // straightforward
$s_late = serial( 2 ); stock( $s_late, $old_ship );               // customer date long after the dealer's
$s_skip = serial( 3 ); stock( $s_skip, $shipped );                // customer has no memo
$s_mod  = serial( 4 ); stock( $s_mod, $shipped, false );          // no stock row, ERP name not in the list
$GLOBALS['erp_app'][ $s_mod ]['product_name'] = 'Some ERP Name ' . $tag;
$s_rej  = serial( 5 ); stock( $s_rej, $shipped );                 // someone else's rejected claim
$wpdb->insert( $t_reg, array( 'serial' => $s_rej, 'phone' => '01811111111', 'status' => 'rejected', 'product_model' => $model, 'purchase_date' => $bought, 'customer_name' => 'Someone Else' ) );

// ---------------------------------------------------------------------------- harness
class Reg_Done extends Exception {}
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_ajax_handler', function () { return function () { throw new Reg_Done(); }; }, 99 );
$form = null;
foreach ( $GLOBALS['wp_filter']['wp_ajax_nopriv_aun_sp_submit']->callbacks as $cbs ) { foreach ( $cbs as $cb ) { if ( is_array( $cb['function'] ) ) { $form = $cb['function'][0]; } } }
$GLOBALS['form'] = $form;
$GLOBALS['part'] = ''; foreach ( AUN_SP_Parts::active() as $pt ) { if ( 'none' === $pt['photo'] ) { $GLOBALS['part'] = $pt['key']; break; } }
$GLOBALS['made_req'] = array();

function memo_file( $bytes = null ) {
	$tmp = wp_tempnam( 'memo' );
	// The smallest valid JPEG (1x1): getimagesize() reads it without GD.
	file_put_contents( $tmp, null !== $bytes ? $bytes : base64_decode( '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=' ) );
	return array( 'name' => 'memo.jpg', 'type' => 'image/jpeg', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize( $tmp ) );
}
function call( $form, $method, $post, $files = array() ) {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%aun_sp_rl_%'" );
	$_POST = array_merge( array( '_nonce' => wp_create_nonce( 'aun_sp_public' ), 'lang' => 'en' ), $post );
	$_REQUEST = $_POST; $_FILES = $files;
	$lvl = error_reporting( E_ALL );
	ob_start();
	try { $form->$method(); } catch ( Reg_Done $e ) {}
	$raw = ob_get_clean();
	error_reporting( $lvl );
	return array( $raw, json_decode( $raw, true ) );
}
function find( $q ) { return call( $GLOBALS['form'], 'ajax_find', array( 'query' => $q ) ); }
function submit( $serial, $pick, $extra, $files = array() ) {
	$part = $GLOBALS['part'];
	$GLOBALS['sms'] = array(); $GLOBALS['mail'] = null;
	return call( $GLOBALS['form'], 'ajax_submit', array_merge( array(
		'search_by' => 'auto', 'query' => $serial, 'selected_source' => 'dealer', 'selected_order' => $pick,
		'parts' => array( $part ), 'qty' => array( $part => 1 ), 'confirm_duplicate' => '1',
		'current_name' => 'Karim Mia', 'current_address' => 'House 4, Rajshahi',
	), $extra ), $files );
}
function saved( $res ) {
	global $wpdb;
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . AUN_SP_Install::table( 'requests' ) . ' WHERE ref = %s', $res[1]['data']['ref'] ?? '-' ) );
	if ( $r ) { $GLOBALS['made_req'][] = (int) $r->id; }
	return $r;
}
function reg_row( $serial ) { global $wpdb; return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . AUN_App_Warranty::t_regs() . ' WHERE serial = %s', $serial ) ); }
function req_count() { global $wpdb; return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . AUN_SP_Install::table( 'requests' ) ); }
function to( $phone ) { return array_values( array_filter( $GLOBALS['sms'], function ( $s ) use ( $phone ) { return $s[0] === $phone; } ) ); }

// ---------------------------------------------------------------------------
section( '1. Database and page' );
ok( version_compare( (string) get_option( 'aun_sp_db_version' ), '15', '>=' ), 'database is on version 15' );
$cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM $t_req" );
ok( in_array( 'reg_id', $cols, true ) && in_array( 'memo_url', $cols, true ), 'reg_id and memo_url columns exist' );
$html = do_shortcode( '[aun_spare_parts]' );
ok( false !== strpos( $html, 'placeholder="Phone, serial or invoice number"' ), 'the box says phone, serial or invoice number' );
ok( false !== strpos( $html, 'class="aun-sp-fieldset aun-sp-register" hidden' ) && false !== strpos( $html, 'name="reg_memo"' ) && false !== strpos( $html, 'name="reg_date"' ), 'the registration box is on the page, hidden until needed' );
ok( false !== strpos( $html, 'name="reg_skip" value="0"' ), 'with its "no memo" switch' );

section( '2. Finding a dealer unit nobody registered' );
list( $raw, $j ) = find( $s_ok );
$m = $j['data']['matches'][0] ?? array();
ok( ! empty( $j['success'] ) && 'dealer' === ( $m['kind'] ?? '' ), 'found as a dealer unit' );
ok( true === ( $m['can_register'] ?? null ) && false === ( $m['need_model'] ?? null ), 'the form can register it, and knows the model' );
ok( false === stripos( $raw, $dealer ) && false === strpos( $raw, $d_phone ) && false === strpos( $raw, '"shop' ), 'the shop it will use stays on the server' );
$pick = $m['order_number'] ?? '';

section( '3. What is checked before anything is saved' );
$n = req_count();
list( , $e ) = submit( $s_ok, $pick, array( 'current_phone' => '01912300001' ) );
ok( empty( $e['success'] ) && false !== stripos( $e['data']['message'] ?? '', 'purchase date' ), 'no date: asked for the date' );
list( , $e ) = submit( $s_ok, $pick, array( 'current_phone' => '01912300001', 'reg_date' => gmdate( 'Y-m-d', strtotime( '+3 days' ) ) ), array( 'reg_memo' => memo_file() ) );
ok( empty( $e['success'] ) && false !== stripos( $e['data']['message'] ?? '', 'purchase date' ), 'a date in the future is refused' );
list( , $e ) = submit( $s_ok, $pick, array( 'current_phone' => '01912300001', 'reg_date' => '2026-02-30' ), array( 'reg_memo' => memo_file() ) );
ok( empty( $e['success'] ), 'an impossible date is refused' );
list( , $e ) = submit( $s_ok, $pick, array( 'current_phone' => '01912300001', 'reg_date' => $bought ) );
ok( empty( $e['success'] ) && false !== stripos( $e['data']['message'] ?? '', 'memo' ), 'no memo photo: asked for it, or "I don\'t have the memo"' );
list( , $e ) = submit( $s_ok, $pick, array( 'current_phone' => '01912300001', 'reg_date' => $bought ), array( 'reg_memo' => memo_file( 'this is not a picture' ) ) );
ok( empty( $e['success'] ) && false !== stripos( $e['data']['message'] ?? '', 'JPG' ), 'a file that is not a photo is refused' );
ok( req_count() === $n && null === reg_row( $s_ok ), 'none of those saved a request or a registration' );

section( '4. Registered with the request' );
$res = submit( $s_ok, $pick, array( 'current_phone' => '01912300001', 'reg_date' => $bought ), array( 'reg_memo' => memo_file() ) );
$row = saved( $res );
$reg = reg_row( $s_ok );
ok( ! empty( $res[1]['success'] ) && true === ( $res[1]['data']['registered'] ?? null ), 'request sent, and the browser is told it is registered' );
ok( $reg && '01912300001' === $reg->phone && 'Karim Mia' === $reg->customer_name, "registered to the customer's own phone and name" );
ok( $reg && 'approved' === $reg->status, 'auto-approved: shop and model match, date is close to the dealer\'s' );
ok( $reg && $dist_id === (int) $reg->distributor_id && $dealer === $reg->dealer_name && $model === $reg->product_model && $bought === $reg->purchase_date, 'with the shop, model and date the warranty plugin expects' );
ok( $reg && $row && 0 === strpos( (string) $reg->notes, 'Registered on the website with spare-parts request ' . $row->ref ), 'the note says it came from this request, not "Android app"' );
ok( $reg && false === strpos( (string) $reg->notes, 'Android app' ), 'no app label left behind' );
ok( $row && (int) $row->reg_id === (int) $reg->id, 'the request points at the registration' );
ok( $row && '' !== $row->memo_url && $row->memo_url === $reg->invoice_file, 'the memo is on both' );
$up   = wp_upload_dir();
$file = $row ? str_replace( $up['baseurl'], $up['basedir'], $row->memo_url ) : '';
ok( $row && false !== strpos( $row->memo_url, '/warranty-invoices/' ) && is_file( $file ), 'stored where the app and the warranty page keep memos' );
ok( $row && $bought === $row->purchase_date && 1 === (int) $row->warranty_in && 0 === (int) $row->warranty_check, 'request: their own date, in warranty' );
$w = AUN_SP_Lookup::request_warranty( $row );
ok( ! empty( $w['known'] ) && ! empty( $w['in_warranty'] ), 'the admin page shows the same' );
$srow = $wpdb->get_row( $wpdb->prepare( "SELECT registered, registration_id FROM $t_ser WHERE serial = %s", $s_ok ) );
ok( $srow && 1 === (int) $srow->registered && (int) $srow->registration_id === (int) $reg->id, 'the stock row is marked registered, as the app does' );
$mine = to( '01912300001' );
ok( 2 === count( $mine ), 'the customer gets two SMS: warranty approved, and request received' );
ok( $mine && false !== stripos( $mine[0][1], 'approved' ), 'the first is the warranty plugin\'s own approval SMS' );
ok( ! to( $d_phone ), 'nothing goes to the dealer' );
$mail = (string) ( $GLOBALS['mail']['message'] ?? '' );
ok( false !== strpos( $mail, 'registered with this request (registration #' . (int) $reg->id . ', approved)' ), 'the admin email says it was registered' );
$ev = $row ? $wpdb->get_var( $wpdb->prepare( 'SELECT type FROM ' . AUN_SP_Install::table( 'events' ) . " WHERE request_id = %d AND type = 'registered'", $row->id ) ) : '';
ok( 'registered' === $ev && ! in_array( 'registered', AUN_SP_Requests::PUBLIC_EVENTS, true ), 'logged for the admin, not shown to the customer' );

section( '5. Next time' );
list( , $j ) = find( '01912300001' );
$m = $j['data']['matches'][0] ?? array();
ok( ! empty( $j['success'] ) && 'registered' === ( $m['source'] ?? '' ) && 'own' === ( $m['kind'] ?? '' ), 'their phone number finds it' );
list( , $j ) = find( $s_ok );
$m = $j['data']['matches'][0] ?? array();
ok( 'registered' === ( $m['source'] ?? '' ) && empty( $m['can_register'] ), 'the serial now finds their registration, and offers no second one' );
$dev = AUN_App_Warranty::get_devices( '8801912300001', 0 );
$hit = array_filter( (array) $dev, function ( $d ) use ( $s_ok ) { return ( $d['serial'] ?? '' ) === $s_ok; } );
ok( (bool) $hit, 'the AUN Care app lists it for that phone number' );

section( '6. A purchase date long after the dealer got the unit' );
list( , $j ) = find( $s_late );
$res = submit( $s_late, $j['data']['matches'][0]['order_number'], array( 'current_phone' => '01912300002', 'reg_date' => $bought ), array( 'reg_memo' => memo_file() ) );
$row = saved( $res );
$reg = reg_row( $s_late );
ok( $reg && 'pending' === $reg->status && false !== strpos( (string) $reg->notes, '[HELD FOR REVIEW]' ), 'held for a person, exactly as the app would' );
ok( $row && 1 === (int) $row->warranty_check, 'the request says "to be confirmed"' );
ok( ! empty( AUN_SP_Lookup::request_warranty( $row )['check'] ), 'and so does the admin page' );
$wpdb->update( $t_reg, array( 'status' => 'approved' ), array( 'id' => (int) $reg->id ) );
$w = AUN_SP_Lookup::request_warranty( $row );
ok( ! empty( $w['known'] ) && ! empty( $w['in_warranty'] ), 'approving it in Warranty registrations updates the request' );
ok( false !== strpos( (string) ( $GLOBALS['mail']['message'] ?? '' ), 'pending' ), 'the admin email said it was waiting' );

section( '7. "I don\'t have the memo"' );
list( , $j ) = find( $s_skip );
$res = submit( $s_skip, $j['data']['matches'][0]['order_number'], array( 'current_phone' => '01912300003', 'reg_skip' => '1', 'reg_date' => $bought ), array( 'reg_memo' => memo_file() ) );
$row = saved( $res );
ok( ! empty( $res[1]['success'] ) && false === ( $res[1]['data']['registered'] ?? null ), 'the request still goes through' );
ok( null === reg_row( $s_skip ) && $row && 0 === (int) $row->reg_id && '' === $row->memo_url, 'nothing is registered, nothing stored' );
ok( $row && 'dealer' === $row->source_type && empty( $row->purchase_date ), 'it stays a dealer unit, as before' );
ok( 1 === count( to( '01912300003' ) ), 'one SMS: request received' );
ok( false !== strpos( (string) ( $GLOBALS['mail']['message'] ?? '' ), 'not registered: the customer has no memo' ), 'the admin email says why it is not registered' );

section( '8. When our records cannot say the model' );
list( , $j ) = find( $s_mod );
$m = $j['data']['matches'][0] ?? array();
ok( ! empty( $m['can_register'] ) && true === ( $m['need_model'] ?? null ), 'the form asks the customer to choose it' );
list( , $e ) = submit( $s_mod, $m['order_number'], array( 'current_phone' => '01912300004', 'reg_date' => $bought ), array( 'reg_memo' => memo_file() ) );
ok( empty( $e['success'] ) && false !== stripos( $e['data']['message'] ?? '', 'model' ), 'not chosen: asked for it' );
list( , $e ) = submit( $s_mod, $m['order_number'], array( 'current_phone' => '01912300004', 'reg_date' => $bought, 'reg_model' => 'Not sure' ), array( 'reg_memo' => memo_file() ) );
ok( empty( $e['success'] ), '"not sure" is not a model the registration accepts' );
$res = submit( $s_mod, $m['order_number'], array( 'current_phone' => '01912300004', 'reg_date' => $bought, 'reg_model' => $model ), array( 'reg_memo' => memo_file() ) );
$row = saved( $res );
$reg = reg_row( $s_mod );
ok( $reg && $model === $reg->product_model && '01912300004' === $reg->phone, 'registered with the model they chose' );
ok( $reg && 'approved' !== $reg->status, 'not in dealer stock, so it waits for a person' );
ok( $row && 1 === (int) $row->warranty_check, 'and the request says "to be confirmed"' );

section( '9. A serial someone else already claimed' );
list( , $j ) = find( $s_rej );
$m = $j['data']['matches'][0] ?? array();
ok( 'dealer' === ( $m['kind'] ?? '' ) && empty( $m['can_register'] ), 'offers no registration over a rejected claim' );
$res = submit( $s_rej, $m['order_number'], array( 'current_phone' => '01912300005' ) );
$row = saved( $res );
ok( ! empty( $res[1]['success'] ) && $row && 0 === (int) $row->reg_id, 'the request goes through without one' );
ok( 'rejected' === reg_row( $s_rej )->status && '01811111111' === reg_row( $s_rej )->phone, 'the rejected claim is untouched' );

section( '10. Invoice numbers still work in the same box' );
$GLOBALS['erp_sales']['order:SLA' . $GLOBALS['tagn']] = array( array( 'invoice_no' => 'SLA' . $GLOBALS['tagn'], 'product_name' => 'AUN A45 Pro', 'sale_date' => $bought . ' 10:00:00', 'customer_name' => 'Direct Buyer', 'mobile' => '01912300009', 'address' => 'Dhaka' ) );
list( , $j ) = find( 'SLA' . $GLOBALS['tagn'] );
ok( ! empty( $j['success'] ) && 'own' === ( $j['data']['matches'][0]['kind'] ?? '' ), 'an SLA invoice number finds the purchase' );

// --------------------------------------------------------------------------- cleanup
foreach ( $GLOBALS['serials'] as $s ) {
	$r = reg_row( $s );
	if ( $r && ! empty( $r->invoice_file ) ) { @unlink( str_replace( $up['baseurl'], $up['basedir'], $r->invoice_file ) ); }
	$wpdb->delete( $t_reg, array( 'serial' => $s ) );
	$wpdb->delete( $t_ser, array( 'serial' => $s ) );
	delete_transient( 'aun_app_erp_s_' . md5( strtoupper( $s ) ) );
}
foreach ( $GLOBALS['made_req'] as $id ) {
	$wpdb->delete( $t_req, array( 'id' => $id ) );
	$wpdb->delete( AUN_SP_Install::table( 'request_items' ), array( 'request_id' => $id ) );
	$wpdb->delete( AUN_SP_Install::table( 'events' ), array( 'request_id' => $id ) );
}
$wpdb->delete( $t_dist, array( 'id' => $dist_id ) );
$wpdb->delete( $t_prod, array( 'id' => $prod_id ) );
update_option( 'slb_sync_settings', $old_sync );
update_option( 'slb_warranty_opts', $old_slb );

echo "\n{$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";

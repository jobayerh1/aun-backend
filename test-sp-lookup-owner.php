<?php
/**
 * AUN Spare Parts 0.50 -- who owns the projector?
 *
 * Every kind of buyer through the one search box, then through the real ajax_find()
 * and ajax_submit(): direct, registered, dealer, no box. The rule under test: nothing
 * about a dealer reaches the customer's browser, and no SMS goes to a dealer.
 *
 * Run:  cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file tests/test-sp-lookup-owner.php --skip-themes
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
function section( $t ) { echo "\n$t\n"; }

if ( ! class_exists( 'AUN_SP_Form' ) || ! class_exists( 'AUN_App_ERP' ) ) { echo "spare parts / app api not active\n"; exit( 1 ); }
if ( ! defined( 'AUN_SP_ERP_API_KEY' ) ) { define( 'AUN_SP_ERP_API_KEY', 'BENCH-KEY' ); }

global $wpdb;
$prefix = 'OWN' . wp_rand( 1000, 9999 );
$old    = get_option( 'slb_sync_settings', array() );
update_option( 'slb_sync_settings', array_merge( (array) $old, array( 'erp_base_url' => 'https://erp.test', 'erp_secret' => 'x', 'dealer_group_id' => 5 ) ) );
if ( ! AUN_SP_SMS::is_configured() ) { update_option( AUN_SP_SMS::ALPHA_OPTION, array( 'api_key' => 'BENCH' ) ); }

// The ERP, scripted. erp_sales: "by:query" => rows; erp_app: serial => row.
$GLOBALS['erp_sales'] = array(); $GLOBALS['erp_app'] = array(); $GLOBALS['erp_down'] = false;
$GLOBALS['erp_calls'] = array(); $GLOBALS['sms'] = array();
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$reply = function ( $code, $body ) { return array( 'response' => array( 'code' => $code, 'message' => '' ), 'body' => $body, 'headers' => array(), 'cookies' => array() ); };
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
	if ( false !== strpos( (string) $url, 'sales-lookup' ) ) {
		if ( $GLOBALS['erp_down'] ) { return $reply( 503, 'down' ); }
		$GLOBALS['erp_calls'][] = $q['search_by'] . ':' . $q['query'];
		$rows = $GLOBALS['erp_sales'][ $q['search_by'] . ':' . $q['query'] ] ?? array();
		return $reply( 200, wp_json_encode( array( 'success' => true, 'count' => count( $rows ), 'data' => $rows ) ) );
	}
	if ( false !== strpos( (string) $url, 'app-lookup/serial' ) ) {
		$row = $GLOBALS['erp_app'][ $q['serial'] ] ?? null;
		return $reply( 200, wp_json_encode( array( 'success' => true, 'found' => (bool) $row, 'data' => $row ) ) );
	}
	if ( false !== strpos( (string) $url, 'sms.net.bd' ) ) {
		$b = is_array( $args['body'] ?? null ) ? $args['body'] : array();
		$GLOBALS['sms'][] = (string) ( $b['to'] ?? ( $q['to'] ?? '' ) );
		return $reply( 200, '{"error":0,"msg":"ok"}' );
	}
	return $reply( 200, '{}' );
}, 1, 3 );
add_filter( 'pre_wp_mail', function ( $r, $atts ) { $GLOBALS['mail'] = $atts; return true; }, 1, 2 );

function erp_row( $invoice, $model, $date, $name, $mobile, $address ) {
	return array( 'invoice_no' => $invoice, 'product_name' => $model, 'sale_date' => "$date 10:00:00", 'customer_name' => $name, 'mobile' => $mobile, 'address' => $address );
}
function app_row( $serial, $group, $name, $model, $date, $invoice ) {
	return array( 'serial' => $serial, 'sale_date' => "$date 10:00:00", 'invoice_no' => $invoice, 'contact_id' => 7, 'contact_name' => $name, 'contact_mobile' => '01700000099', 'customer_group_id' => $group, 'product_id' => 1, 'product_name' => $model, 'product_sku' => 'X' );
}

$t_reg  = $wpdb->prefix . 'slb_registrations';
$t_ser  = $wpdb->prefix . 'slb_serials';
$t_dist = $wpdb->prefix . 'slb_distributors';
$t_prod = $wpdb->prefix . 'slb_products';
$made   = array( 'reg' => array(), 'ser' => array(), 'dist' => array(), 'prod' => array() );
function reg( $serial, $phone, $status, $model, $date, $name = 'Rahim Uddin' ) {
	global $wpdb;
	$wpdb->insert( $wpdb->prefix . 'slb_registrations', array( 'serial' => $serial, 'phone' => $phone, 'status' => $status, 'product_model' => $model, 'purchase_date' => $date, 'customer_name' => $name, 'dealer_name' => 'Mirpur Shop' ) );
	$GLOBALS['made_reg'][] = (int) $wpdb->insert_id;
}
$GLOBALS['made_reg'] = array();

$recent  = gmdate( 'Y-m-d', strtotime( '-3 months' ) );
$old_day = gmdate( 'Y-m-d', strtotime( '-3 years' ) );
$dealer  = 'Bench Dealer ' . $prefix;
$d_phone = '01700000099';
$wpdb->insert( $t_dist, array( 'name' => $dealer ) ); $dist_id = (int) $wpdb->insert_id;
$wpdb->insert( $t_prod, array( 'name' => 'AUN Bench ' . $prefix ) ); $prod_id = (int) $wpdb->insert_id;

// ---------------------------------------------------------------------------
section( 'What was typed' );
$L = 'AUN_SP_Lookup';
foreach ( array( '01711561441', '+8801711561441', '8801711561441', '017-1156 1441', '০১৭১১৫৬১৪৪১' ) as $v ) {
	ok( 'mobile' === $L::detect( $L::ascii_digits( $v ) ), "$v is a phone" );
}
foreach ( array( 'SO-006209', 'so006209', 'SLA000698', 'sla 000698' ) as $v ) { ok( 'order' === $L::detect( $v ), "$v is an invoice" ); }
foreach ( array( '523986765361', '0195703' ) as $v ) { ok( 'serial' === $L::detect( $v ), "$v is a serial" ); }
ok( 'SO-006209' === $L::normalize_order( 'so006209' ) && 'SO-006209' === $L::normalize_order( 'so-006209' ) && 'SLA000698' === $L::normalize_order( 'sla000698' ), 'invoice numbers are put back in stored form' );

// ---------------------------------------------------------------------------
section( '1. Bought directly (found by phone, unchanged)' );
$p1 = '01811' . wp_rand( 100000, 999999 );
$GLOBALS['erp_sales'][ 'mobile:' . $p1 ] = array( erp_row( 'SLA' . $prefix, 'AUN U002', $recent, 'Karim', $p1, 'House 1, Mirpur, Dhaka' ) );
$r = $L::find_all( 'auto', $p1 );
ok( ! empty( $r['found'] ) && 'erp' === $r['matches'][0]['source'] && 'own' === $r['matches'][0]['kind'], 'found as their own purchase' );
ok( 'Karim' === $r['matches'][0]['customer_name'] && $p1 === $r['matches'][0]['phone'], 'with their own name and phone' );
ok( ! empty( $r['matches'][0]['warranty']['in_warranty'] ), 'warranty from the sale date' );

// ---------------------------------------------------------------------------
section( '2. Bought from a dealer, then REGISTERED: found by phone now' );
$p2 = '01911' . wp_rand( 100000, 999999 ); $s2 = '52' . wp_rand( 1000000000, 9999999999 );
reg( $s2, $p2, 'approved', 'AUN A30C Pro', $recent );
$GLOBALS['erp_calls'] = array();
$r = $L::find_all( 'auto', $p2 );
ok( ! empty( $r['found'] ) && 'registered' === $r['matches'][0]['source'], 'phone search finds the registered projector' );
ok( 'AUN A30C Pro' === $r['matches'][0]['model'] && $recent === $r['matches'][0]['purchase_date'], "with the customer's model and THEIR date" );
ok( ! empty( $r['matches'][0]['warranty']['in_warranty'] ), 'warranty counted from their own date' );
ok( '' === $r['matches'][0]['address'], 'no address on file, so the form will ask' );

section( '   ... and by serial, the registration beats the dealer sale' );
$GLOBALS['erp_app'][ $s2 ] = app_row( $s2, 5, $dealer, 'AUN A30C Pro', $old_day, 'SLA-D1' );
$GLOBALS['erp_sales'][ 'serial:' . $s2 ] = array( erp_row( 'SLA-D1', 'AUN A30C Pro', $old_day, $dealer, $d_phone, 'Dealer road' ) );
$GLOBALS['erp_calls'] = array();
$r = $L::find_all( 'auto', $s2 );
ok( 'registered' === $r['matches'][0]['source'] && 'Rahim Uddin' === $r['matches'][0]['customer_name'] && $p2 === $r['matches'][0]['phone'], "owner's name and phone, not the dealer's" );
ok( $recent === $r['matches'][0]['purchase_date'], "the customer's date, not the dealer's" );
ok( empty( $GLOBALS['erp_calls'] ), 'the ERP is not even asked' );

// ---------------------------------------------------------------------------
section( '3. Registration states' );
$p3 = '01611' . wp_rand( 100000, 999999 );
$s3a = '53' . wp_rand( 1000000000, 9999999999 ); $s3b = '54' . wp_rand( 1000000000, 9999999999 );
$s3c = '55' . wp_rand( 1000000000, 9999999999 ); $s3d = '56' . wp_rand( 1000000000, 9999999999 );
reg( $s3a, $p3, 'pending', 'AUN A', $recent );
reg( $s3b, $p3, 'rejected', 'AUN B', $recent );
reg( $s3c, $p3, 'released', 'AUN C', $recent );
reg( $s3d, $p3, 'duplicate', 'AUN D', $recent );
$r = $L::find_all( 'auto', $p3 );
ok( 1 === count( $r['matches'] ) && 'AUN A' === $r['matches'][0]['model'], 'pending counts; rejected, released and duplicate do not' );
ok( ! empty( $r['matches'][0]['warranty']['check'] ), 'but its warranty waits for a person' );
ok( empty( $L::find_all( 'auto', $s3c )['found'] ), 'a released serial does not bring back the old owner' );

section( '   the same projector is not listed twice' );
$p3b = '01511' . wp_rand( 100000, 999999 ); $s3e = '57' . wp_rand( 1000000000, 9999999999 ); $s3f = '58' . wp_rand( 1000000000, 9999999999 );
$GLOBALS['erp_sales'][ 'mobile:' . $p3b ] = array( erp_row( 'SLA-X' . $prefix, 'AUN U002', $recent, 'Salma', $p3b, 'Dhanmondi, Dhaka' ) );
reg( $s3e, $p3b, 'approved', 'U002', $recent );
reg( $s3f, $p3b, 'approved', 'A30C', $recent );
$r = $L::find_all( 'auto', $p3b );
ok( 2 === count( $r['matches'] ), 'a registered copy of a direct sale is dropped; a second projector stays' );

// ---------------------------------------------------------------------------
section( '4. Bought from a dealer, NOT registered' );
$s4 = '59' . wp_rand( 1000000000, 9999999999 );
$GLOBALS['erp_app'][ $s4 ] = app_row( $s4, 5, $dealer, 'AUN A45 Pro', $recent, 'SLA-D2' );
$GLOBALS['erp_sales'][ 'serial:' . $s4 ] = array( erp_row( 'SLA-D2', 'AUN A45 Pro', $recent, $dealer, $d_phone, 'Dealer road, Chattogram' ) );
$r = $L::find_all( 'auto', $s4 );
$m = $r['matches'][0];
ok( 'dealer' === $m['kind'] && 'AUN A45 Pro' === $m['model'], 'found as a dealer unit, with the model' );
ok( '' === $m['customer_name'] && '' === $m['phone'] && '' === $m['address'] && '' === $m['purchase_date'], "the dealer's name, phone, address and date are NOT the customer's" );
ok( $dealer === $m['dealer_name'] && $recent === $m['dealer_date'], 'they are kept for the admin' );
ok( ! empty( $m['warranty']['in_warranty'] ), 'sold to the dealer 3 months ago: certainly in warranty' );

$s4b = '60' . wp_rand( 1000000000, 9999999999 );
$GLOBALS['erp_app'][ $s4b ] = app_row( $s4b, 5, $dealer, 'AUN A45 Pro', $old_day, 'SLA-D3' );
$GLOBALS['erp_sales'][ 'serial:' . $s4b ] = array( erp_row( 'SLA-D3', 'AUN A45 Pro', $old_day, $dealer, $d_phone, 'Dealer road' ) );
$m = $L::find_all( 'auto', $s4b )['matches'][0];
ok( ! empty( $m['warranty']['check'] ) && empty( $m['warranty']['in_warranty'] ), 'sold to the dealer 3 years ago: "to be confirmed", never "out of warranty"' );

section( '   a direct sale with the serial is still the buyer\'s' );
$s4c = '61' . wp_rand( 1000000000, 9999999999 ); $p4c = '01312' . wp_rand( 100000, 999999 );
$GLOBALS['erp_app'][ $s4c ] = app_row( $s4c, 2, 'Nasrin', 'AUN U001', $recent, 'SLA-D4' );
$GLOBALS['erp_sales'][ 'serial:' . $s4c ] = array( erp_row( 'SLA-D4', 'AUN U001', $recent, 'Nasrin', $p4c, 'Uttara, Dhaka' ) );
$m = $L::find_all( 'auto', $s4c )['matches'][0];
ok( 'own' === $m['kind'] && 'Nasrin' === $m['customer_name'] && $p4c === $m['phone'], 'direct buyer keeps their details' );

section( '   dealer stock only in our serial table (ERP knows nothing)' );
$s4d = '62' . wp_rand( 1000000000, 9999999999 );
$wpdb->insert( $t_ser, array( 'serial' => $s4d, 'product_id' => $prod_id, 'distributor_id' => $dist_id, 'shipped_date' => $old_day ) );
$m = $L::find_all( 'auto', $s4d )['matches'][0] ?? array();
ok( 'dealer' === ( $m['kind'] ?? '' ) && 'AUN Bench ' . $prefix === $m['model'] && $dealer === $m['dealer_name'], 'recognised from the synced serial list' );

section( '   a dealer invoice number' );
$GLOBALS['erp_sales'][ 'order:SLA-D2' ] = array( erp_row( 'SLA-D2', 'AUN A45 Pro', $recent, $dealer, $d_phone, 'Dealer road, Chattogram' ) );
$m = $L::find_all( 'auto', 'SLA-D2' )['matches'][0] ?? array();
ok( 'dealer' === ( $m['kind'] ?? '' ) && '' === $m['phone'], 'also hides the dealer' );

// ---------------------------------------------------------------------------
section( '5. Nothing found / ERP down' );
$GLOBALS['erp_calls'] = array();
$r = $L::find_all( 'auto', '01411000000' );
ok( empty( $r['found'] ) && 'mobile' === $r['searched_as'], 'an unknown phone says so' );
ok( in_array( 'mobile:01411000000', $GLOBALS['erp_calls'], true ), 'after asking the ERP' );
$GLOBALS['erp_down'] = true;
$r = $L::find_all( 'auto', '01411000000' );
ok( empty( $r['found'] ) && ! empty( $r['erp_unavailable'] ), '"could not ask" stays "could not ask", it does not turn into "not found"' );
$GLOBALS['erp_down'] = false;
ok( empty( $L::find_all( 'serial', '12345' )['found'] ), 'too short to search as a serial' );

// ---------------------------------------------------------------------------
section( '6. Through the real form' );
class Own_Done extends Exception {}
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_ajax_handler', function () { return function () { throw new Own_Done(); }; }, 99 );
$form = null;
foreach ( $GLOBALS['wp_filter']['wp_ajax_nopriv_aun_sp_submit']->callbacks as $cbs ) { foreach ( $cbs as $cb ) { if ( is_array( $cb['function'] ) ) { $form = $cb['function'][0]; } } }
$GLOBALS['part'] = ''; foreach ( AUN_SP_Parts::active() as $pt ) { if ( 'none' === $pt['photo'] ) { $GLOBALS['part'] = $pt['key']; break; } }

function call( $form, $method, $post ) {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%aun_sp_rl_%'" );
	$_POST = array_merge( array( '_nonce' => wp_create_nonce( 'aun_sp_public' ), 'lang' => 'en' ), $post );
	$_REQUEST = $_POST; $_FILES = array();
	$lvl = error_reporting( E_ALL );
	ob_start();
	try { $form->$method(); } catch ( Own_Done $e ) {}
	$raw = ob_get_clean();
	error_reporting( $lvl );
	return array( $raw, json_decode( $raw, true ) );
}
function submit( $form, $extra ) {
	$part = $GLOBALS['part'];
	$GLOBALS['sms'] = array();
	return call( $form, 'ajax_submit', array_merge( array( 'search_by' => 'auto', 'parts' => array( $part ), 'qty' => array( $part => 1 ), 'current_phone' => '', 'current_address' => '', 'confirm_duplicate' => '1' ), $extra ) );
}
function saved( $res ) {
	global $wpdb;
	$ref = $res[1]['data']['ref'] ?? '';
	$r   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . AUN_SP_Install::table( 'requests' ) . ' WHERE ref = %s', $ref ) );
	if ( $r ) { $GLOBALS['made_req'][] = (int) $r->id; }
	return $r;
}
$GLOBALS['made_req'] = array();

ok( version_compare( (string) get_option( 'aun_sp_db_version' ), '14', '>=' ), 'database is on version 14 or later' );
$cols = $wpdb->get_col( 'SHOW COLUMNS FROM ' . AUN_SP_Install::table( 'requests' ) );
ok( ! array_diff( array( 'serial', 'dealer_name', 'dealer_date', 'warranty_check' ), (array) $cols ), 'the new columns exist' );

section( '   dealer unit: the browser learns nothing about the dealer' );
list( $raw, $j ) = call( $form, 'ajax_find', array( 'query' => $s4 ) );
ok( ! empty( $j['success'] ) && 'dealer' === $j['data']['matches'][0]['kind'], 'found' );
ok( 'AUN A45 Pro' === $j['data']['matches'][0]['model'], 'shows the model' );
ok( false === stripos( $raw, 'Bench Dealer' ) && false === strpos( $raw, $d_phone ) && false === strpos( $raw, substr( $d_phone, -4 ) ) && false === stripos( $raw, 'Chattogram' ), "no dealer name, phone or address in the answer" );
ok( false === strpos( $raw, 'SLA-D2' ), "not even the dealer's invoice number" );
$w_end = (string) $j['data']['matches'][0]['warranty']['ends'];
ok( '' === $w_end, 'the warranty end date, which would reveal their date, is left out too' );
$pick = $j['data']['matches'][0]['order_number'];

list( , $e ) = submit( $form, array( 'query' => $s4, 'selected_source' => 'dealer', 'reg_skip' => '1', 'selected_order' => $pick ) );
ok( empty( $e['success'] ), 'cannot submit without their own details' );
list( , $e ) = submit( $form, array( 'query' => $s4, 'selected_source' => 'dealer', 'reg_skip' => '1', 'selected_order' => $pick, 'current_phone' => '01912345678', 'current_address' => 'House 9, Sylhet' ) );
ok( empty( $e['success'] ) && false !== stripos( (string) ( $e['data']['message'] ?? '' ), 'name' ), 'name is required' );
$res = submit( $form, array( 'query' => $s4, 'selected_source' => 'dealer', 'reg_skip' => '1', 'selected_order' => $pick, 'current_name' => 'Jamal Hossain', 'current_phone' => '01912345678', 'current_address' => 'House 9, Sylhet' ) );
$row = saved( $res );
ok( $row && 'Jamal Hossain' === $row->customer_name && '01912345678' === $row->phone_current, "request is in the customer's name and number" );
ok( $row && 'House 9, Sylhet' === $row->address_current, 'and goes to their address' );
ok( $row && 'dealer' === $row->source_type && $dealer === $row->dealer_name && $recent === $row->dealer_date && $s4 === $row->serial, 'admin keeps dealer, date and serial' );
ok( $row && '' === $row->phone_onfile && empty( $row->purchase_date ), 'the dealer is not recorded as the customer' );
ok( $row && 1 === (int) $row->warranty_in, 'in warranty' );
ok( array( '8801912345678' ) === $GLOBALS['sms'] || array( '01912345678' ) === $GLOBALS['sms'], 'the SMS goes to the customer' );
ok( ! in_array( '88' . $d_phone, $GLOBALS['sms'], true ) && ! in_array( $d_phone, $GLOBALS['sms'], true ), 'and never to the dealer' );
$w = $L::request_warranty( $row );
ok( ! empty( $w['in_warranty'] ), 'the admin sees the same warranty' );

section( '   an older dealer unit' );
list( , $j ) = call( $form, 'ajax_find', array( 'query' => $s4b ) );
$res = submit( $form, array( 'query' => $s4b, 'selected_source' => 'dealer', 'reg_skip' => '1', 'selected_order' => $j['data']['matches'][0]['order_number'], 'current_name' => 'Old Unit', 'current_phone' => '01912345679', 'current_address' => 'Bogura' ) );
$row = saved( $res );
ok( $row && 1 === (int) $row->warranty_check && 0 === (int) $row->warranty_in, 'marked "to be confirmed"' );
$w = $L::request_warranty( $row );
ok( ! empty( $w['check'] ), 'and the admin page says so' );

section( '   registered customer: phone is on file, address is not' );
list( $raw, $j ) = call( $form, 'ajax_find', array( 'query' => $p2 ) );
ok( ! empty( $j['success'] ) && 'registered' === $j['data']['matches'][0]['source'] && empty( $j['data']['matches'][0]['has_address'] ), 'found, and the form knows to ask for an address' );
ok( false === strpos( $raw, $p2 ), 'their phone stays masked' );
$pick = $j['data']['matches'][0]['order_number'];
list( , $e ) = submit( $form, array( 'query' => $p2, 'selected_source' => 'registered', 'selected_order' => $pick ) );
ok( empty( $e['success'] ), 'no address, no request' );
$res = submit( $form, array( 'query' => $p2, 'selected_source' => 'registered', 'selected_order' => $pick, 'current_address' => 'Khulna' ) );
$row = saved( $res );
ok( $row && 'Rahim Uddin' === $row->customer_name && $p2 === $row->phone_current && $s2 === $row->serial, 'request carries the registered owner' );
ok( in_array( '88' . $p2, $GLOBALS['sms'], true ) || in_array( $p2, $GLOBALS['sms'], true ), 'SMS goes to the registered number' );
$res = submit( $form, array( 'query' => $p2, 'selected_source' => 'registered', 'selected_order' => $pick, 'current_address' => 'Khulna', 'current_phone' => '01912345670' ) );
$row = saved( $res );
ok( $row && '01912345670' === $row->phone_current && $p2 === $row->phone_onfile, 'a changed phone is the one used, the old one is kept as "on file"' );
ok( in_array( '8801912345670', $GLOBALS['sms'], true ) || in_array( '01912345670', $GLOBALS['sms'], true ), 'SMS follows the changed number' );

section( '   no box: continue without it' );
$base = array( 'search_by' => 'manual', 'query' => '', 'selected_source' => 'manual', 'selected_order' => '' );
list( , $e ) = submit( $form, $base );
ok( empty( $e['success'] ) && false !== stripos( (string) ( $e['data']['message'] ?? '' ), 'model' ), 'a model is required' );
$res = submit( $form, array_merge( $base, array( 'manual_model' => 'AUN A30C', 'manual_shop' => 'Bogura Electronics', 'current_name' => 'No Box', 'current_phone' => '01912345671', 'current_address' => 'Rajshahi' ) ) );
$row = saved( $res );
ok( $row && 'manual' === $row->source_type && 'AUN A30C' === $row->model && 'Bogura Electronics' === $row->dealer_name, 'filed with what they told us' );
ok( $row && 1 === (int) $row->warranty_check, 'warranty left to confirm' );
ok( false !== strpos( (string) ( $GLOBALS['mail']['message'] ?? '' ), 'NOT MATCHED' ), 'the admin email flags it' );
$res = submit( $form, array_merge( $base, array( 'query' => '523986765361', 'manual_model' => 'Not sure', 'current_name' => 'Typed Serial', 'current_phone' => '01912345672', 'current_address' => 'Rangpur' ) ) );
$row = saved( $res );
ok( $row && '523986765361' === $row->serial, 'a serial that was typed but not found is kept for the admin' );
$res = submit( $form, array_merge( $base, array( 'query' => '01911112222', 'manual_model' => 'Not sure', 'current_name' => 'Typed Phone', 'current_phone' => '01912345673', 'current_address' => 'Barishal' ) ) );
$row = saved( $res );
ok( $row && '' === $row->serial, 'a phone number is not stored as a serial' );

section( '   not-found messages' );
list( , $j ) = call( $form, 'ajax_find', array( 'query' => '01411000000' ) );
ok( 'not_found' === ( $j['data']['code'] ?? '' ) && false !== stripos( $j['data']['message'], 'dealer' ), 'phone: points a dealer buyer to the serial' );
list( , $j ) = call( $form, 'ajax_find', array( 'query' => '0195703' ) );
ok( false !== stripos( $j['data']['message'] ?? '', '12 digits' ), 'the short SN number: says use the 12-digit one' );
list( , $j ) = call( $form, 'ajax_find', array( 'query' => '999988887777' ) );
ok( false !== stripos( $j['data']['message'] ?? '', 'barcode' ), 'a wrong 12-digit serial: says check it against the barcode' );
$GLOBALS['erp_down'] = true;
list( , $j ) = call( $form, 'ajax_find', array( 'query' => '01411000000' ) );
ok( 'not_found' !== ( $j['data']['code'] ?? '' ), 'ERP down: never reported as not found' );
$GLOBALS['erp_down'] = false;

section( '   typed on a Bangla keyboard' );
$bn = strtr( $p1, array( '0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯' ) );
list( , $j ) = call( $form, 'ajax_find', array( 'query' => $bn ) );
ok( ! empty( $j['success'] ), 'Bangla digits find the same purchase' );

section( '   a page that still has the old tabs cached' );
list( , $j ) = call( $form, 'ajax_find', array( 'search_by' => 'mobile', 'query' => $p1 ) );
ok( ! empty( $j['success'] ), 'the old search still works until the cache clears' );

// --------------------------------------------------------------------------- cleanup
foreach ( $GLOBALS['made_reg'] as $id ) { $wpdb->delete( $t_reg, array( 'id' => $id ) ); }
$wpdb->delete( $t_ser, array( 'serial' => $s4d ) );
$wpdb->delete( $t_dist, array( 'id' => $dist_id ) );
$wpdb->delete( $t_prod, array( 'id' => $prod_id ) );
foreach ( $GLOBALS['made_req'] as $id ) {
	$wpdb->delete( AUN_SP_Install::table( 'requests' ), array( 'id' => $id ) );
	$wpdb->delete( AUN_SP_Install::table( 'request_items' ), array( 'request_id' => $id ) );
	$wpdb->delete( AUN_SP_Install::table( 'events' ), array( 'request_id' => $id ) );
}
foreach ( array( $s2, $s4, $s4b, $s4c, $s4d, $s3c, '0195703', '999988887777' ) as $s ) { delete_transient( 'aun_app_erp_s_' . md5( strtoupper( $s ) ) ); }
update_option( 'slb_sync_settings', $old );

echo "\n{$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";

<?php
/**
 * AUN Warranty Registration 3.0 — the serial-first form.
 *
 * Every state a serial can be in, through the real AJAX handlers, the real
 * slb_register(), the app's real ownership engine, and the warranty tables.
 * The ERP and every SMS are scripted (pre_http_request); nothing leaves the bench.
 *
 * Run:  cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file tests/test-warranty-serial-first.php --skip-themes
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
function section( $t ) { echo "\n$t\n"; }

if ( ! function_exists( 'slb_register' ) || ! function_exists( 'slb_wr_lookup' ) || ! class_exists( 'AUN_App_Transfers' ) ) { echo "warranty 3.0 / app api not active\n"; exit( 1 ); }

global $wpdb;
$p        = $wpdb->prefix;
$tag      = wp_rand( 1000, 9999 );
$GLOBALS['tagn'] = $tag;
$old_opts = get_option( 'slb_warranty_opts', [] );
$old_sync = get_option( 'slb_sync_settings', [] );
$old_ver  = get_option( 'slb_warranty_version', false );
$old_ret  = get_option( 'slb_warranty_retired_templates', false );

// Settings as on the live site before 3.0: all eight messages present.
$opts = (array) $old_opts;
$opts['alpha_api_key']     = 'BENCH';
$opts['auto_approve_rule'] = 'match_serial_and_distributor';
$opts['sms_templates']     = [
	'received' => 'SmartLiving: We received your warranty registration for serial {serial}. We will verify and confirm.',
	'approved' => 'SmartLiving: Registration approved for serial {serial}. Warranty starts {start} and ends {end}.',
	'rejected' => 'SmartLiving: Registration for serial {serial} could not be verified.',
	'duplicate' => 'SmartLiving: Serial {serial} is already registered under invoice {invoice}.',
	'not_found' => 'SmartLiving: We could not find serial {serial}.',
	'mismatch' => 'SmartLiving: Serial {serial} exists but the details do not match.',
	'model_mismatch' => 'SmartLiving: Serial {serial} is registered to a different model. Please register again.',
	'shop_mismatch' => 'SmartLiving: Serial {serial} was sold by a different shop. Please register again and select the correct shop.',
];
$opts['email_templates'] = [ 'approved' => 'Hello {name}, approved {serial}', 'received' => 'Hello {name}, received {serial}', 'shop_mismatch' => 'x', 'shop_mismatch_subject' => 'y' ];
update_option( 'slb_warranty_opts', $opts );
update_option( 'slb_sync_settings', array_merge( (array) $old_sync, [ 'erp_base_url' => 'https://erp.test', 'erp_secret' => 'x', 'dealer_group_id' => 5 ] ) );
// 1.122.0 (step A1): AUN App's own ERP connection comes first; set it there too.
$old_app_erp = get_option( AUN_APP_API_OPTION );
update_option( AUN_APP_API_OPTION, array_merge( (array) $old_app_erp, [ 'erp_base_url' => 'https://erp.test', 'erp_secret' => 'x', 'erp_dealer_group_id' => 5 ] ) );

// The ERP and the SMS gateway, scripted.
$GLOBALS['erp'] = []; $GLOBALS['erp_down'] = false; $GLOBALS['sms'] = []; $GLOBALS['mail'] = [];
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$reply = function ( $code, $body ) { return [ 'response' => [ 'code' => $code, 'message' => '' ], 'body' => $body, 'headers' => [], 'cookies' => [] ]; };
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
	if ( false !== strpos( (string) $url, 'app-lookup/serial' ) ) {
		if ( $GLOBALS['erp_down'] ) { return $reply( 503, 'down' ); }
		$row = $GLOBALS['erp'][ $q['serial'] ?? '' ] ?? null;
		return $reply( 200, wp_json_encode( [ 'success' => true, 'found' => (bool) $row, 'data' => $row ] ) );
	}
	if ( false !== strpos( (string) $url, 'sms.net.bd' ) ) {
		$b = is_array( $args['body'] ?? null ) ? $args['body'] : [];
		$to = preg_replace( '/^88/', '', (string) ( $b['to'] ?? ( $q['to'] ?? '' ) ) );
		$GLOBALS['sms'][] = [ $to, (string) ( $b['msg'] ?? ( $q['msg'] ?? '' ) ) ];
		return $reply( 200, '{"error":0,"msg":"ok"}' );
	}
	return $reply( 200, '{"success":true,"data":[]}' );
}, 1, 3 );
add_filter( 'pre_wp_mail', function ( $r, $atts ) { $GLOBALS['mail'][] = $atts; return true; }, 1, 2 );

// Records: one dealer, two models, serials in the stock table.
$dealer = 'WR Dealer ' . $tag;
$wpdb->insert( "{$p}slb_distributors", [ 'name' => $dealer, 'address' => 'Mirpur' ] ); $dist = (int) $wpdb->insert_id;
$wpdb->insert( "{$p}slb_distributors", [ 'name' => 'WR Other ' . $tag ] ); $dist2 = (int) $wpdb->insert_id;
$model  = 'AUN WR ' . $tag;
$wpdb->insert( "{$p}slb_products", [ 'name' => $model ] ); $prod = (int) $wpdb->insert_id;
$wpdb->insert( "{$p}slb_products", [ 'name' => 'AUN WR Other ' . $tag ] ); $prod2 = (int) $wpdb->insert_id;
$dist_cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$p}slb_distributors" );
if ( in_array( 'erp_customer_id', $dist_cols, true ) ) { $wpdb->update( "{$p}slb_distributors", [ 'erp_customer_id' => 9000 + $tag ], [ 'id' => $dist ] ); }
$prod_cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$p}slb_products" );
if ( in_array( 'erp_product_id', $prod_cols, true ) ) { $wpdb->update( "{$p}slb_products", [ 'erp_product_id' => 8000 + $tag ], [ 'id' => $prod ] ); }
foreach ( [ 'dealer', 'model', 'dist', 'dist2', 'prod', 'prod2' ] as $g ) { $GLOBALS[ $g ] = $$g; }

$GLOBALS['serials'] = [];
function sn( $n ) { $s = '7' . str_pad( (string) ( $GLOBALS['tagn'] * 100 + $n ), 11, '0', STR_PAD_LEFT ); $GLOBALS['serials'][] = $s; return $s; }
function stock( $serial, $shipped, $prod = null, $dist = null ) {
	global $wpdb;
	$wpdb->insert( $wpdb->prefix . 'slb_serials', [ 'serial' => $serial, 'product_id' => $prod, 'distributor_id' => $dist, 'shipped_date' => $shipped, 'source' => 'bench' ] );
}
function reg_row( $serial ) { global $wpdb; return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}slb_registrations WHERE serial = %s", $serial ) ); }
function sms_to( $phone ) { return array_values( array_filter( $GLOBALS['sms'], function ( $s ) use ( $phone ) { return $s[0] === $phone; } ) ); }

$shipped = gmdate( 'Y-m-d', strtotime( '-40 days' ) );
$bought  = gmdate( 'Y-m-d', strtotime( '-30 days' ) );

// ---------------------------------------------------------------------------- harness
class WR_Done extends Exception {}
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_ajax_handler', function () { return function () { throw new WR_Done(); }; }, 99 );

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
function wr_call( $fn, $post, $files = [], $nonce = true, $fresh = true ) {
	global $wpdb;
	// Raw SQL leaves WordPress's in-memory copy of the options behind: flush it too.
	if ( $fresh ) { $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%slb_wr_rl_%' OR option_name LIKE '%slb_wr_done_%'" ); wp_cache_flush(); }
	if ( 'slb_wr_ajax_submit' === $fn && ! isset( $post['vtoken'] ) && ! empty( $post['phone'] ) ) { $post['vtoken'] = vt( $post['phone'] ); }
	$_POST = array_merge( [ 'lang' => 'en' ], $nonce ? [ 'nonce' => wp_create_nonce( 'slb_wr' ) ] : [], $post );
	$_REQUEST = $_POST; $_FILES = $files;
	ob_start();
	try { $fn(); } catch ( WR_Done $e ) {}
	$raw = ob_get_clean();
	return json_decode( $raw, true );
}
function look( $serial ) { return wr_call( 'slb_wr_ajax_lookup', [ 'serial' => $serial ] ); }
function photo() {
	$tmp = wp_tempnam( 'inv' );
	file_put_contents( $tmp, base64_decode( '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=' ) );
	return [ 'invoice_file' => [ 'name' => 'invoice.jpg', 'type' => 'image/jpeg', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize( $tmp ) ] ];
}
function send( $serial, $extra = [], $files = null, $fresh = true ) {
	$GLOBALS['sms'] = []; $GLOBALS['mail'] = [];
	$post = array_merge( [ 'serial' => $serial, 'name' => 'Karim Mia', 'phone' => '01911000001', 'email' => '', 'pdate' => $GLOBALS['bought_day'], 'invoice' => 'MEMO-55' ], $extra );
	return wr_call( 'slb_wr_ajax_submit', $post, null === $files ? photo() : $files, true, $fresh );
}
$GLOBALS['bought_day'] = $bought;
$up = wp_upload_dir();
function file_of( $url ) { return str_replace( $GLOBALS['up_base'][0], $GLOBALS['up_base'][1], (string) $url ); }
$GLOBALS['up_base'] = [ $up['baseurl'], $up['basedir'] ];

// ---------------------------------------------------------------------------
section( '1. Upgrade to 3.0' );
delete_option( 'slb_warranty_version' ); delete_option( 'slb_warranty_retired_templates' );
slb_maybe_upgrade();
$o = get_option( 'slb_warranty_opts' );
ok( '3.0.0' === get_option( 'slb_warranty_version' ), 'version recorded' );
ok( ! isset( $o['sms_templates']['not_found'], $o['sms_templates']['mismatch'], $o['sms_templates']['model_mismatch'], $o['sms_templates']['shop_mismatch'] ), 'the four retired SMS texts are gone from the settings' );
ok( isset( $o['sms_templates']['received'], $o['sms_templates']['approved'], $o['sms_templates']['rejected'], $o['sms_templates']['duplicate'] ), 'the four in use are kept' );
$ret = get_option( 'slb_warranty_retired_templates' );
ok( is_array( $ret ) && false !== strpos( $ret['sms_templates']['shop_mismatch'] ?? '', 'select the correct shop' ) && isset( $ret['email_templates']['shop_mismatch_subject'] ), 'their texts are kept in a backup option, not lost' );
ok( array_keys( slb_message_keys() ) === [ 'received', 'approved', 'rejected', 'duplicate' ], 'settings page lists only the four in use' );

section( '2. Looking up a serial: what the form is told' );
$s_ok = sn( 1 ); stock( $s_ok, $shipped, $prod, $dist );
$j = look( $s_ok );
ok( ! empty( $j['success'] ) && 'dealer' === $j['data']['state'], 'dealer stock: found' );
ok( $model === $j['data']['model'] && $dealer . ' (Mirpur)' === $j['data']['shop'], 'model and shop prefilled from our records (shop as the list shows it)' );
ok( ! isset( $j['data']['shipped'] ) && $shipped === $j['data']['min_date'] && 1 === substr_count( wp_json_encode( $j ), $shipped ), "the dealer's date reaches the browser only as the date picker's first day" );
ok( 'dealer' === look( strtr( $s_ok, [ '0' => '০', '7' => '৭', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '8' => '৮', '9' => '৯' ] ) )['data']['state'], 'typed on a Bangla keyboard: same answer' );
ok( 'serial' === ( look( '12345' )['data']['code'] ?? '' ), 'too short: asked for the 12 digits' );
$s_part = sn( 2 ); stock( $s_part, $shipped, null, null );
$j = look( $s_part );
ok( 'dealer' === $j['data']['state'] && '' === $j['data']['model'] && '' === $j['data']['shop'], 'in stock but model/shop not mapped: the form asks for those two' );
$s_nf = sn( 3 );
ok( 'not_found' === look( $s_nf )['data']['state'], 'nowhere in our records: not found' );
$GLOBALS['erp_down'] = true; $s_down = sn( 4 );
$j = look( $s_down );
ok( 'not_found' === $j['data']['state'] && true === $j['data']['erp_down'], 'ERP unreachable: "we could not check", never "not found"' );
$GLOBALS['erp_down'] = false;
$s_erp = sn( 5 );
$GLOBALS['erp'][ $s_erp ] = [ 'serial' => $s_erp, 'sale_date' => $shipped . ' 10:00:00', 'invoice_no' => 'SLA-D1', 'contact_id' => 9000 + $tag, 'contact_name' => $dealer, 'contact_mobile' => '01700000077', 'customer_group_id' => 5, 'product_id' => 8000 + $tag, 'product_name' => 'ERP name' ];
$j = look( $s_erp );
ok( 'dealer' === $j['data']['state'] && $model === $j['data']['model'] && 0 === strpos( $j['data']['shop'], $dealer ), 'sold to a dealer an hour ago, not synced yet: still prefilled, straight from the ERP' );
$s_direct = sn( 6 );
$GLOBALS['erp'][ $s_direct ] = [ 'serial' => $s_direct, 'sale_date' => $bought . ' 10:00:00', 'invoice_no' => 'SLA1', 'contact_id' => 4, 'contact_name' => 'Direct Buyer', 'contact_mobile' => '01922000002', 'customer_group_id' => 1, 'product_id' => 1, 'product_name' => 'X' ];
ok( 'direct_sale' === look( $s_direct )['data']['state'], 'bought directly from AUN: "no registration needed"' );
$j = wr_call( 'slb_wr_ajax_lookup', [ 'serial' => $s_ok ], [], false );
ok( 'bad_nonce' === ( $j['data']['code'] ?? '' ), 'a stale nonce is answered as bad_nonce (the page fetches a fresh one)' );
$n = wr_call( 'slb_wr_ajax_nonce', [] );
ok( ! empty( $n['data']['nonce'] ), 'the nonce endpoint hands out a fresh one' );

section( '3. Submitting: what is checked first' );
$j = send( $s_ok, [ 'name' => '', 'phone' => '123', 'email' => 'nope', 'pdate' => gmdate( 'Y-m-d', strtotime( '+2 days' ) ), 'invoice' => '' ], [] );
$f = $j['data']['fields'] ?? [];
ok( isset( $f['name'], $f['phone'], $f['email'], $f['pdate'], $f['invoice'], $f['invoice_file'] ), 'every missing or wrong field is named' );
ok( ! isset( $f['model'], $f['shop'] ), 'model and shop are not asked: they came from our records' );
ok( null === reg_row( $s_ok ) && ! $GLOBALS['sms'], 'nothing saved, nothing sent' );

section( '4. A dealer unit, registered' );
$j = send( $s_ok, [ 'model' => 'AUN WR Other ' . $tag, 'shop' => 'WR Other ' . $tag, 'phone' => '+880 1911-000001' ] );
$r = reg_row( $s_ok );
ok( ! empty( $j['success'] ) && 'saved' === $j['data']['code'] && 'approved' === $j['data']['status'], 'approved at once' );
ok( $r && $model === $r->product_model && $dealer === $r->dealer_name, 'with the model and shop from our RECORDS — what the browser sent is ignored' );
ok( $r && '01911000001' === $r->phone && 'Karim Mia' === $r->customer_name && $bought === $r->purchase_date && 'MEMO-55' === $r->invoice_no, 'their own name, number (stored as 01…), date and memo number' );
ok( $r && false !== strpos( (string) $r->invoice_file, '/warranty-invoices/' ) && is_file( file_of( $r->invoice_file ) ), 'invoice stored where the app and the old form keep them' );
ok( $r && 0 === strpos( (string) $r->notes, 'Website form · model from our records · shop from our records' ) && false === strpos( (string) $r->notes, 'Customer named' ), 'staff can see where it came from (the shop a stale page posted is not even noted)' );
ok( 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT registered FROM {$p}slb_serials WHERE serial = %s", $s_ok ) ), 'the stock row is marked registered' );
$m = sms_to( '01911000001' );
ok( 1 === count( $GLOBALS['sms'] ) && $m && false !== strpos( $m[0][1], 'approved' ), 'ONE SMS: approved, with the dates' );
ok( ! $GLOBALS['mail'], 'no email: they gave none (email is optional now)' );
ok( '' !== ( $j['data']['end'] ?? '' ) && false !== strpos( $j['data']['message'], $j['data']['end'] ), 'the screen shows the warranty end date' );
$j2 = send( $s_ok, [ 'model' => 'AUN WR Other ' . $tag, 'shop' => 'WR Other ' . $tag, 'phone' => '+880 1911-000001' ], null, false );
ok( 'saved' === $j2['data']['code'] && 'approved' === $j2['data']['status'] && ! $GLOBALS['sms'], 'a second tap within 2 minutes gets the same answer, and no second SMS' );

section( '5. ⭐ Already registered — someone tries again' );
// Same person, same number
$before = reg_row( $s_ok );
$inv_dir = dirname( file_of( $before->invoice_file ) );
$files_before = count( (array) glob( $inv_dir . '/*' ) );
$j = send( $s_ok, [ 'name' => 'Karim Mia', 'phone' => '01911000001', 'pdate' => gmdate( 'Y-m-d', strtotime( '-5 days' ) ), 'invoice' => 'NEW' ] );
$after = reg_row( $s_ok );
ok( 'already_yours' === $j['data']['code'], 'same number: "already registered to you"' );
ok( false !== strpos( $j['data']['message'], $j['data']['end'] ) && $after->purchase_date === $before->purchase_date && 'MEMO-55' === $after->invoice_no, 'shows the warranty end; the date and memo on record are NOT changed (no new warranty)' );
ok( ! $GLOBALS['sms'] && ! $GLOBALS['mail'], 'no SMS, no email (the old form sent a "duplicate" SMS here)' );
ok( count( (array) glob( $inv_dir . '/*' ) ) === $files_before, 'the invoice photo they uploaded again is deleted, not kept' );
// Lookup first — what the second person sees before typing anything
ok( 'registered' === look( $s_ok )['data']['state'], 'lookup: "already registered", only name and number asked' );
// Someone else
$j = wr_call( 'slb_wr_ajax_submit', [ 'serial' => $s_ok, 'name' => 'Rahim Second', 'phone' => '01922333444' ] + [] , [] );
$GLOBALS['sms'] = $GLOBALS['sms'];
$after2 = reg_row( $s_ok );
ok( 'transfer_requested' === ( $j['data']['code'] ?? '' ), 'another number: a transfer request, not a second registration' );
ok( $after2->phone === '01911000001' && 'approved' === $after2->status, 'the owner keeps it: nothing moves without their answer' );
$owner_sms = sms_to( '01911000001' );
ok( $owner_sms && false !== strpos( $owner_sms[0][1], 'aun_wt=' ), 'the OWNER gets an SMS with an accept / decline link' );
ok( ! sms_to( '01922333444' ), 'the person asking gets no SMS now (they see it on screen; they get one when the owner answers)' );
ok( false !== strpos( $j['data']['message'], '019' ) && false === strpos( $j['data']['message'], '01911000001' ), "the screen names the owner's number only masked" );
$GLOBALS['sms'] = [];
$j = wr_call( 'slb_wr_ajax_submit', [ 'serial' => $s_ok, 'name' => 'Third Person', 'phone' => '01933444555' ], [] );
ok( 'failed' === ( $j['data']['code'] ?? '' ) && false !== stripos( $j['data']['message'], 'already asked' ) && ! $GLOBALS['sms'], 'a third person while one request is open: told to try later, the owner is not texted again' );

section( '6. Being checked — someone sends it again' );
$s_late = sn( 7 ); stock( $s_late, gmdate( 'Y-m-d', strtotime( '-400 days' ) ), $prod, $dist );
$j = send( $s_late, [ 'phone' => '01911000002' ] );
$r = reg_row( $s_late );
ok( 'saved' === $j['data']['code'] && 'pending' === $r->status && false !== strpos( $r->notes, '[HELD FOR REVIEW]' ), 'purchase date long after the dealer got it: held for a person' );
$m = sms_to( '01911000002' );
ok( 1 === count( $m ) && false !== strpos( $m[0][1], 'received' ), 'one SMS: "received, we will verify"' );
ok( 'in_review' === look( $s_late )['data']['state'], 'lookup: "already being checked"' );
$j = send( $s_late, [ 'phone' => '01944000004', 'name' => 'Other Person' ] );
$r = reg_row( $s_late );
ok( 'being_verified' === $j['data']['code'] && '01911000002' === $r->phone, 'another number: not applied, the first one is kept' );
ok( false !== strpos( $r->notes, 'Conflicting submission from 01944000004' ) && ! $GLOBALS['sms'], 'noted for staff, no SMS' );
$j = send( $s_late, [ 'phone' => '01911000002', 'pdate' => gmdate( 'Y-m-d', strtotime( '-20 days' ) ), 'invoice' => 'FIXED-1' ] );
$r = reg_row( $s_late );
ok( 'saved' === $j['data']['code'] && 'FIXED-1' === $r->invoice_no && false !== strpos( $r->notes, 'Re-submitted' ), 'same number: their correction is applied' );
ok( 'pending' === $r->status, 'and a held registration stays with a person (2.9.2 rule)' );

section( '7. Rejected before — someone tries again' );
$s_rej = sn( 8 ); stock( $s_rej, $shipped, $prod, $dist );
$wpdb->insert( "{$p}slb_registrations", [ 'serial' => $s_rej, 'phone' => '01955000005', 'status' => 'rejected', 'product_model' => $model, 'purchase_date' => $bought, 'customer_name' => 'Rejected One', 'notes' => '[DECISION] rejected by bench' ] );
ok( 'dealer' === look( $s_rej )['data']['state'], 'lookup: offered as a normal registration' );
$j = send( $s_rej, [ 'phone' => '01955000005' ] );
ok( 'already_checked' === $j['data']['code'] && 'rejected' === reg_row( $s_rej )->status && ! $GLOBALS['sms'], 'the same number: "already checked, contact support", no SMS' );
$j = send( $s_rej, [ 'phone' => '01966000006', 'name' => 'Real Owner' ] );
$r = reg_row( $s_rej );
ok( 'saved' === $j['data']['code'] && '01966000006' === $r->phone && 'pending' === $r->status && false !== strpos( $r->notes, 'Replaces a registration by 01955000005' ), 'a different number: replaces the rejected claim, held for a person' );

section( '8. Released by its owner — the next person' );
$s_rel = sn( 9 ); stock( $s_rel, $shipped, $prod, $dist );
$orig = gmdate( 'Y-m-d', strtotime( '-90 days' ) );
$wpdb->insert( "{$p}slb_registrations", [ 'serial' => $s_rel, 'phone' => '01977000007', 'status' => 'released', 'product_model' => $model, 'purchase_date' => $orig, 'customer_name' => 'Old Owner', 'dealer_name' => $dealer ] );
ok( 'released' === look( $s_rel )['data']['state'], 'lookup: "released — register it to you"' );
$j = wr_call( 'slb_wr_ajax_submit', [ 'serial' => $s_rel, 'name' => 'New Owner', 'phone' => '01988000008' ], [] );
$r = reg_row( $s_rel );
ok( 'released_claimed' === ( $j['data']['code'] ?? '' ) && slb_same_phone( '01988000008', $r->phone ) && 'approved' === $r->status, 'name and number only: it is theirs' );
ok( $orig === $r->purchase_date, 'with the ORIGINAL purchase date — the warranty is never reset' );

section( '9. Bought directly from AUN' );
$j = wr_call( 'slb_wr_ajax_submit', [ 'serial' => $s_direct, 'name' => 'Direct Buyer', 'phone' => '01922000002' ], [] );
ok( 'direct_yours' === ( $j['data']['code'] ?? '' ) && null === reg_row( $s_direct ), 'the buyer: "no registration needed", warranty date shown, nothing saved' );
$GLOBALS['sms'] = [];
$j = wr_call( 'slb_wr_ajax_submit', [ 'serial' => $s_direct, 'name' => 'Second Hand', 'phone' => '01922000099' ], [] );
ok( 'transfer_requested' === ( $j['data']['code'] ?? '' ) && sms_to( '01922000002' ), 'someone else: the buyer is asked to transfer it' );

section( '10. Not in our records' );
$j = send( $s_nf, [ 'phone' => '01911000010' ] );
ok( isset( $j['data']['fields']['model'] ) && ! isset( $j['data']['fields']['shop'] ), '3.2.0: the model is chosen from the list, the shop is NEVER asked' );
$j = send( $s_nf, [ 'phone' => '01911000010', 'model' => 'Made Up Model', 'shop' => $dealer ] );
ok( isset( $j['data']['fields']['model'] ), 'a model that is not on the list is refused' );
$j = send( $s_nf, [ 'phone' => '01911000010', 'model' => 'AUN WR Other ' . $tag, 'shop' => 'WR Other ' . $tag ] );
$r = reg_row( $s_nf );
ok( 'saved' === $j['data']['code'] && 'not_found' === $r->status && false !== strpos( $r->notes, 'serial not in our records' ), 'saved, waiting for a person' );
ok( '' === (string) $r->dealer_name && empty( $r->distributor_id ) && false !== strpos( $r->notes, 'shop not in our records (read it from the invoice)' ), '3.2.0: no shop saved (a stale page posted one: ignored); staff told to read it from the invoice' );
ok( 1 === count( $GLOBALS['sms'] ) && false !== strpos( $GLOBALS['sms'][0][1], 'received' ), 'one SMS: "received" (not the retired "not found" text)' );
// The serial syncs later -- for a DIFFERENT shop and model than they chose
stock( $s_nf, $shipped, $prod, $dist );
$GLOBALS['sms'] = [];
slb_reconcile_pending_registrations( $s_nf );
$r = reg_row( $s_nf );
ok( 'mismatch' === $r->status && ! $GLOBALS['sms'], 'synced with a different shop: held as mismatch, and NO "register again and pick another shop" SMS' );
// And one that syncs matching
$s_nf2 = sn( 10 );
$j = send( $s_nf2, [ 'phone' => '01911000011', 'model' => $model, 'shop' => $dealer ] );
stock( $s_nf2, $shipped, $prod, $dist );
$GLOBALS['sms'] = [];
slb_reconcile_pending_registrations( $s_nf2 );
ok( 'approved' === reg_row( $s_nf2 )->status && 1 === count( sms_to( '01911000011' ) ), 'synced and matching: approved automatically, approval SMS' );

section( '11. Not synced yet, but the ERP knows it' );
$j = send( $s_erp, [ 'phone' => '01911000012' ] );
$r = reg_row( $s_erp );
ok( 'saved' === $j['data']['code'] && $model === $r->product_model && $dealer === $r->dealer_name, 'model and shop from the ERP' );
// Warranty 3.1.0 (step A4): no waiting for the sync any more. The ERP's dealer sale is listed
// at once (source erp_live) and the normal rules approve it (before 3.1.0: not_found until the sync).
ok( 'approved' === $r->status, 'approved at once, from the ERP (no waiting for the sync)', $r->status );
$srow = $wpdb->get_row( $wpdb->prepare( "SELECT source, distributor_id, product_id FROM {$wpdb->prefix}slb_serials WHERE serial = %s", $s_erp ) );
ok( $srow && 'erp_live' === $srow->source && (int) $srow->distributor_id === (int) $dist && (int) $srow->product_id === (int) $prod, 'listed like the sync would (shop + model mapped, source erp_live)', $srow );

section( '12. Part of it in our records' );
$j = send( $s_part, [ 'phone' => '01911000013' ] );
ok( isset( $j['data']['fields']['model'] ) && ! isset( $j['data']['fields']['shop'] ), 'unmapped model: asked for; unmapped shop: NOT asked (3.2.0)' );
$j = send( $s_part, [ 'phone' => '01911000013', 'model' => $model, 'shop' => $dealer ] );
ok( 'saved' === $j['data']['code'] && false !== strpos( reg_row( $s_part )->notes, 'model not in our records, customer chose the model' ) && false !== strpos( reg_row( $s_part )->notes, 'shop not in our records' ), 'saved, and staff can see the customer chose the model and no shop is known' );
ok( '' === (string) reg_row( $s_part )->dealer_name, 'the shop the page posted is not saved' );

section( '13. The page' );
$html = do_shortcode( '[aun_warranty_form]' );
ok( false !== strpos( $html, 'name="serial"' ) && false !== strpos( $html, 'class="slb-wr-s2" hidden' ), 'the form starts with the serial only' );
ok( false !== strpos( $html, 'data-no-translation' ) && false !== strpos( $html, 'data-i18n=' ), 'its own language, its own messages' );
ok( false === strpos( $html, 'name="nonce"' ) && false === strpos( $html, wp_create_nonce( 'slb_wr' ) ), 'no nonce printed into the cached page' );
ok( false !== strpos( $html, 'Where do I find the serial number?' ), 'the serial-location help is there' );
ok( false === strpos( $html, 'name="shop"' ) && false === strpos( $html, 'Choose the shop' ), '3.2.0: no shop list on the page' );
ok( false !== strpos( $html, 'with the shop’s name on it' ), 'the invoice hint asks for the shop name to be visible' );
add_filter( 'slb_wr_language', function () { return 'bn'; } );
$bn = do_shortcode( '[aun_warranty_form]' );
ok( false !== strpos( $bn, 'সিরিয়াল নম্বর' ) && false !== strpos( $bn, 'ওয়ারেন্টি রেজিস্টার করুন' ), 'Bangla page: Bangla form' );
remove_all_filters( 'slb_wr_language' );
ob_start(); do_action( 'wp_footer' ); $foot = ob_get_clean();
ok( false !== strpos( $foot, 'slb-wr-form' ) && false !== strpos( $foot, 'data-no-optimize="1"' ) && false !== strpos( $foot, 'isRocket' ), 'the script carries the WP Rocket guards' );
ok( in_array( 'slb-wr-form', (array) apply_filters( 'rocket_delay_js_exclusions', [] ), true ), 'and is excluded from Delay JS' );

section( '14. Rate limit' );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%slb_wr_rl_%'" ); wp_cache_flush();
$_POST = [ 'nonce' => wp_create_nonce( 'slb_wr' ), 'serial' => $s_ok, 'lang' => 'en' ]; $_REQUEST = $_POST;
$last = null;
for ( $i = 0; $i < 41; $i++ ) { ob_start(); try { slb_wr_ajax_lookup(); } catch ( WR_Done $e ) {} $last = json_decode( ob_get_clean(), true ); }
ok( 'rate' === ( $last['data']['code'] ?? '' ), 'the 41st lookup in 10 minutes is refused' );

section( '15. Purchase date: from the day we supplied the dealer, to today' );
$s_dt = sn( 11 ); $dealer_day = gmdate( 'Y-m-d', strtotime( '-20 days' ) ); stock( $s_dt, $dealer_day, $prod, $dist );
$j = look( $s_dt );
ok( $dealer_day === $j['data']['min_date'] && current_time( 'Y-m-d' ) === $j['data']['today'], 'the form gets the range: dealer date to today (today from the server, not the cached page)' );
ok( false !== strpos( $j['data']['min_message'], gmdate( 'j F Y', strtotime( $dealer_day ) ) ), 'and the sentence explaining the first date' );
$j = send( $s_dt, [ 'phone' => '01911000020', 'pdate' => gmdate( 'Y-m-d', strtotime( $dealer_day . ' -1 day' ) ) ] );
ok( false !== strpos( $j['data']['fields']['pdate'] ?? '', 'supplied this projector to the dealer' ) && null === reg_row( $s_dt ), 'one day before the dealer had it: refused, with the reason; nothing saved' );
$j = send( $s_dt, [ 'phone' => '01911000020', 'pdate' => gmdate( 'Y-m-d', strtotime( '+1 day', strtotime( current_time( 'Y-m-d' ) ) ) ) ] );
ok( isset( $j['data']['fields']['pdate'] ) && null === reg_row( $s_dt ), 'tomorrow: refused' );
$j = send( $s_dt, [ 'phone' => '01911000020', 'pdate' => $dealer_day ] );
ok( 'saved' === $j['data']['code'] && 'approved' === $j['data']['status'], 'the dealer\'s own day: accepted (and approved)' );
$s_dt2 = sn( 12 ); stock( $s_dt2, $dealer_day, $prod, $dist );
$j = send( $s_dt2, [ 'phone' => '01911000021', 'pdate' => current_time( 'Y-m-d' ) ] );
ok( 'saved' === $j['data']['code'], 'bought today: accepted' );
$j = look( sn( 13 ) );
ok( 'not_found' === $j['data']['state'] && '2015-01-01' === $j['data']['min_date'] && '' === $j['data']['min_message'], 'a serial we do not know: no dealer date to hold it to' );
add_filter( 'slb_wr_language', function () { return 'bn'; } );
ok( '১ মে ২০২৬' === slb_wr_date_label( '2026-05-01' ), 'Bangla page: the date reads "১ মে ২০২৬"' );
remove_all_filters( 'slb_wr_language' );
ok( '1 May 2026' === slb_wr_date_label( '2026-05-01' ), 'English page: "1 May 2026"' );

section( '16. (3.2.0) A listed serial without a dealer gets it from the ERP' );
$s_fill = sn( 14 ); stock( $s_fill, $shipped, $prod, null );
$GLOBALS['erp'][ $s_fill ] = [ 'serial' => $s_fill, 'sale_date' => $shipped . ' 10:00:00', 'invoice_no' => 'SLA-F1', 'contact_id' => 9000 + $tag, 'contact_name' => 'ERP spelling of the dealer', 'contact_mobile' => '01700000077', 'customer_group_id' => 5, 'product_id' => 8000 + $tag, 'product_name' => 'ERP name' ];
$j = look( $s_fill );
ok( 'dealer' === $j['data']['state'] && $dealer . ' (Mirpur)' === $j['data']['shop'], 'the lookup SHOWS the dealer, named by the Dealers list (not the ERP spelling)', $j['data'] );
ok( (int) $dist === (int) $wpdb->get_var( $wpdb->prepare( "SELECT distributor_id FROM {$p}slb_serials WHERE serial = %s", $s_fill ) ), 'and links it on the serial, for the app and staff' );
$j = send( $s_fill, [ 'phone' => '01911000030' ] );
$r = reg_row( $s_fill );
ok( 'saved' === $j['data']['code'] && 'approved' === $r->status && $dealer === $r->dealer_name && (int) $dist === (int) $r->distributor_id, 'registered and approved with that dealer', $r );
// An ERP dealer that is not in the Dealers list: nothing invented, nothing linked.
$s_unk = sn( 15 ); stock( $s_unk, $shipped, $prod, null );
$GLOBALS['erp'][ $s_unk ] = [ 'serial' => $s_unk, 'sale_date' => $shipped . ' 10:00:00', 'invoice_no' => 'SLA-F2', 'contact_id' => 777777, 'contact_name' => 'Brand New Shop', 'contact_mobile' => '01700000078', 'customer_group_id' => 5, 'product_id' => 8000 + $tag, 'product_name' => 'ERP name' ];
$j = look( $s_unk );
ok( 'dealer' === $j['data']['state'] && '' === $j['data']['shop'] && $model === $j['data']['model'], 'an ERP dealer not in the list: the model is shown, no dealer (the page says "we\'ll confirm it from your invoice")' );
ok( empty( $wpdb->get_var( $wpdb->prepare( "SELECT distributor_id FROM {$p}slb_serials WHERE serial = %s", $s_unk ) ) ), 'nothing linked' );
$GLOBALS['erp'][ $s_unk ]['contact_id'] = 9000 + $tag; // fixed in the ERP later...
ok( '' === look( $s_unk )['data']['shop'], '...not asked again within the day (one ERP question per serial per day)' );
delete_transient( 'slb_dealer_try_' . md5( $s_unk ) ); delete_transient( 'aun_app_erp_s_' . md5( strtoupper( $s_unk ) ) ); // the ERP answer cache expires too
ok( 0 === strpos( look( $s_unk )['data']['shop'], $dealer ), 'the next day: linked and shown' );

// --------------------------------------------------------------------------- cleanup
foreach ( $GLOBALS['serials'] as $s ) {
	$r = reg_row( $s );
	if ( $r && $r->invoice_file ) { @unlink( file_of( $r->invoice_file ) ); }
	$wpdb->delete( "{$p}slb_registrations", [ 'serial' => $s ] );
	$wpdb->delete( "{$p}slb_serials", [ 'serial' => $s ] );
	$wpdb->delete( AUN_App_Transfers::table(), [ 'serial' => $s ] );
	delete_transient( 'aun_app_erp_s_' . md5( strtoupper( $s ) ) );
	delete_transient( 'slb_dealer_try_' . md5( $s ) );
}
foreach ( [ $dist, $dist2 ] as $id ) { $wpdb->delete( "{$p}slb_distributors", [ 'id' => $id ] ); }
foreach ( [ $prod, $prod2 ] as $id ) { $wpdb->delete( "{$p}slb_products", [ 'id' => $id ] ); }
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%slb_wr_%'" );
update_option( 'slb_warranty_opts', $old_opts );
update_option( 'slb_sync_settings', $old_sync ); update_option( AUN_APP_API_OPTION, $old_app_erp );
false === $old_ver ? delete_option( 'slb_warranty_version' ) : update_option( 'slb_warranty_version', $old_ver );
false === $old_ret ? delete_option( 'slb_warranty_retired_templates' ) : update_option( 'slb_warranty_retired_templates', $old_ret );

echo "\n{$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";

<?php
/**
 * Bench helper + unit checks for breo-bd-store 2.19.0 includes/checkout.php.
 *   eval-file Breo/test-breo-checkout.php unit
 *   eval-file Breo/test-breo-checkout.php setup            (saves everything it changes, prints the test user's id)
 *   eval-file Breo/test-breo-checkout.php set <key> <val>  (a breo setting, or 'countries one|all')
 *   eval-file Breo/test-breo-checkout.php order <id>       (prints the order's email / meta / status as JSON)
 *   eval-file Breo/test-breo-checkout.php user             (prints the test user's billing email)
 *   eval-file Breo/test-breo-checkout.php cookie           (prints "name=value" logged-in + auth cookies for the test user)
 *   eval-file Breo/test-breo-checkout.php teardown         (deletes test orders/user, restores options + stock)
 * Driven by test-breo-checkout.sh. The bench is shared: teardown puts everything back.
 */
$mode = isset( $args[0] ) ? $args[0] : 'unit';
$KEEP = 'breo_test_co_saved';

$GLOBALS['pass'] = 0;
$GLOBALS['fail'] = 0;
function t( $ok, $label ) {
	$ok ? $GLOBALS['pass']++ : $GLOBALS['fail']++;
	echo ( $ok ? 'PASS ' : 'FAIL ' ), $label, "\n";
}
function breo_test_set_opt( $k, $v ) {
	$o       = (array) get_option( 'breo_bd_settings', array() );
	$o[ $k ] = $v;
	update_option( 'breo_bd_settings', $o );
}

if ( 'unit' === $mode ) {
	// Stand-in detection.
	t( breo_bd_is_no_email( 'p8801711111111@no-email.invalid' ), 'stand-in address is recognised' );
	t( breo_bd_is_no_email( 'P1@NO-EMAIL.INVALID' ), 'recognised in any letter case' );
	t( ! breo_bd_is_no_email( 'someone@gmail.com' ), 'a real address is not a stand-in' );
	t( ! breo_bd_is_no_email( '' ), 'empty is not a stand-in' );
	t( ! breo_bd_is_no_email( 'x@no-email.invalid.evil.com' ), 'look-alike domain is not a stand-in' );

	$o = new WC_Order();
	$o->set_billing_phone( '+880 1711-111111' );
	$a = breo_bd_no_email_address( $o );
	t( 'p8801711111111@no-email.invalid' === $a, 'stand-in built from the phone digits (' . $a . ')' );
	t( (bool) is_email( $a ), 'stand-in passes WooCommerce/WordPress is_email()' );
	$o2 = new WC_Order();
	t( breo_bd_is_no_email( breo_bd_no_email_address( $o2 ) ) && is_email( breo_bd_no_email_address( $o2 ) ), 'no phone: random stand-in, still valid' );

	// pre_wp_mail short-circuits stand-ins only.
	$r = apply_filters( 'pre_wp_mail', null, array( 'to' => 'p1@no-email.invalid', 'subject' => 's', 'message' => 'm' ) );
	t( false === $r, 'mail to a stand-in is stopped' );
	$r = apply_filters( 'pre_wp_mail', null, array( 'to' => array( 'Name <p1@no-email.invalid>' ), 'subject' => 's', 'message' => 'm' ) );
	t( false === $r, 'mail to "Name <stand-in>" is stopped' );
	$r = apply_filters( 'pre_wp_mail', null, array( 'to' => 'shop@example.com', 'subject' => 's', 'message' => 'm' ) );
	t( null === $r, 'mail to a real address is untouched' );
	$r = apply_filters( 'pre_wp_mail', null, array( 'to' => 'p1@no-email.invalid, shop@example.com', 'subject' => 's', 'message' => 'm' ) );
	t( null === $r, 'mixed recipients: still sent (the real one matters)' );

	// Verification bypass only for no-email orders.
	$n = new WC_Order();
	$n->update_meta_data( '_breo_no_email', 'yes' );
	t( false === apply_filters( 'woocommerce_order_email_verification_required', true, $n, 'order-received' ), 'no-email order: no email check on Order received' );
	$e = new WC_Order();
	$e->set_billing_email( 'a@b.co' );
	t( true === apply_filters( 'woocommerce_order_email_verification_required', true, $e, 'order-received' ), 'normal order: WooCommerce check kept' );
	$f = new WC_Order();
	$f->update_meta_data( '_breo_no_email', 'yes' );
	$f->set_billing_email( 'later@added.co' );
	t( true === apply_filters( 'woocommerce_order_email_verification_required', true, $f, 'order-received' ), 'email added later by staff: check kept' );

	// Field script follows the settings.
	$saved = get_option( 'breo_bd_settings' );
	breo_test_set_opt( 'checkout_email_optional', 'yes' );
	t( false !== strpos( breo_bd_co_field_script(), 'f.email.required=false' ), 'script makes email optional when on' );
	breo_test_set_opt( 'checkout_email_optional', 'no' );
	t( false === strpos( breo_bd_co_field_script(), 'f.email.required' ), 'script leaves email alone when off' );
	breo_test_set_opt( 'checkout_hide_country', 'no' );
	t( '' === breo_bd_co_field_script(), 'no script when email setting is off' );
	update_option( 'breo_bd_settings', $saved );

	// Customer profile guard.
	$uid  = wp_insert_user( array( 'user_login' => 'breo_unit_' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'unit' . wp_rand() . '@example.com', 'role' => 'customer' ) );
	$c    = new WC_Customer( $uid );
	$c->set_billing_email( 'keep@example.com' );
	$c->save();
	$c = new WC_Customer( $uid );
	$c->set_billing_email( 'p1@no-email.invalid' );
	$c->save();
	$c = new WC_Customer( $uid );
	t( 'keep@example.com' === $c->get_billing_email(), 'stand-in never replaces a saved billing email (' . $c->get_billing_email() . ')' );
	$c->set_billing_email( '' );
	$c->save();
	$c = new WC_Customer( $uid );
	$c->set_billing_email( 'p1@no-email.invalid' );
	$c->save();
	$c = new WC_Customer( $uid );
	t( '' === $c->get_billing_email(), 'customer without an email stays without one' );
	$c->set_billing_email( 'new@example.com' );
	$c->save();
	$c = new WC_Customer( $uid );
	t( 'new@example.com' === $c->get_billing_email(), 'a real new email still saves' );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $uid );

	echo "\n{$GLOBALS['pass']} passed, {$GLOBALS['fail']} failed\n";
	return;
}

if ( 'setup' === $mode ) {
	if ( ! get_option( $KEEP ) ) {
		$pid = 4859;
		$p   = wc_get_product( $pid );
		update_option( $KEEP, array(
			'breo'       => get_option( 'breo_bd_settings' ),
			'allowed'    => get_option( 'woocommerce_allowed_countries' ),
			'specific'   => get_option( 'woocommerce_specific_allowed_countries' ),
			'ship'       => get_option( 'woocommerce_ship_to_countries' ),
			'ship_spec'  => get_option( 'woocommerce_specific_ship_to_countries' ),
			'stock'      => array( $pid, $p ? $p->get_manage_stock() : false, $p ? $p->get_stock_quantity() : null, $p ? $p->get_stock_status() : '' ),
			'orders'     => array(),
			'user'       => 0,
		) );
	}
	$k = get_option( $KEEP );
	breo_test_set_opt( 'messenger', 'breobd' );
	breo_test_set_opt( 'checkout_email_optional', 'yes' );
	breo_test_set_opt( 'checkout_hide_country', 'yes' );
	breo_test_set_opt( 'checkout_chat', 'yes' );
	if ( ! $k['user'] ) {
		$uid = wp_insert_user( array( 'user_login' => 'breo_co_test', 'user_pass' => wp_generate_password(), 'user_email' => '', 'role' => 'customer', 'first_name' => 'Rahim', 'last_name' => 'Test' ) ); // like a phone (OTP) sign-up
		$k['user'] = $uid;
		update_option( $KEEP, $k );
	}
	echo $k['user'], "\n";
	return;
}

if ( 'set' === $mode ) {
	if ( 'countries' === $args[1] ) {
		if ( 'one' === $args[2] ) {
			update_option( 'woocommerce_allowed_countries', 'specific' );
			update_option( 'woocommerce_specific_allowed_countries', array( 'BD' ) );
			update_option( 'woocommerce_ship_to_countries', '' );
		} else {
			update_option( 'woocommerce_allowed_countries', 'all' );
		}
	} else {
		breo_test_set_opt( $args[1], $args[2] );
	}
	echo "ok\n";
	return;
}

if ( 'order' === $mode ) {
	$o = wc_get_order( (int) $args[1] );
	if ( ! $o ) {
		echo "{}\n";
		return;
	}
	$k             = get_option( $KEEP );
	$k['orders'][] = $o->get_id();
	update_option( $KEEP, $k );
	echo wp_json_encode( array(
		'email'    => $o->get_billing_email(),
		'meta'     => $o->get_meta( '_breo_no_email' ),
		'status'   => $o->get_status(),
		'phone'    => $o->get_billing_phone(),
		'country'  => $o->get_billing_country(),
		'customer' => $o->get_customer_id(),
		'notes'    => wp_list_pluck( wc_get_order_notes( array( 'order_id' => $o->get_id() ) ), 'content' ),
	) ), "\n";
	return;
}

if ( 'user' === $mode ) {
	$k = get_option( $KEEP );
	$c = new WC_Customer( $k['user'] );
	echo $c->get_billing_email(), "\n";
	return;
}

if ( 'cookie' === $mode ) {
	$k      = get_option( $KEEP );
	$exp    = time() + HOUR_IN_SECONDS;
	$tok    = WP_Session_Tokens::get_instance( $k['user'] )->create( $exp );
	echo LOGGED_IN_COOKIE, '=', wp_generate_auth_cookie( $k['user'], $exp, 'logged_in', $tok ), "\n";
	return;
}

if ( 'teardown' === $mode ) {
	$k = get_option( $KEEP );
	if ( ! $k ) {
		echo "nothing to restore\n";
		return;
	}
	// Orders this run created (also any stray ones by the test phone numbers).
	$ids = array_merge( (array) $k['orders'], wc_get_orders( array( 'billing_phone' => '01711111111', 'limit' => -1, 'return' => 'ids' ) ), wc_get_orders( array( 'billing_phone' => '01722222222', 'limit' => -1, 'return' => 'ids' ) ), wc_get_orders( array( 'billing_phone' => '01733333333', 'limit' => -1, 'return' => 'ids' ) ) );
	foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
		$o = wc_get_order( $id );
		if ( $o ) {
			$o->delete( true );
			echo "deleted order $id\n";
		}
	}
	if ( $k['user'] ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $k['user'] );
		echo "deleted user {$k['user']}\n";
	}
	update_option( 'breo_bd_settings', $k['breo'] );
	update_option( 'woocommerce_allowed_countries', $k['allowed'] );
	update_option( 'woocommerce_specific_allowed_countries', $k['specific'] );
	update_option( 'woocommerce_ship_to_countries', $k['ship'] );
	update_option( 'woocommerce_specific_ship_to_countries', $k['ship_spec'] );
	list( $pid, $manage, $qty, $status ) = $k['stock'];
	$p = wc_get_product( $pid );
	if ( $p ) {
		$p->set_manage_stock( $manage );
		if ( $manage ) {
			$p->set_stock_quantity( $qty );
		}
		$p->set_stock_status( $status );
		$p->save();
	}
	delete_option( $KEEP );
	echo "restored settings, countries, stock\n";
}

<?php
// Run from wp-local/site:  php -c ../php.ini ../wp-cli.phar eval-file <this file>
$GLOBALS['pass'] = 0; $GLOBALS['fail'] = 0;
function t( $name, $ok ) { if ( $ok ) { $GLOBALS['pass']++; } else { $GLOBALS['fail']++; echo "FAIL: $name\n"; } }

// Old 1.0.0 settings must not break anything.
update_option( KT_Checkout_Boost::OPT, array( 'short_form' => 1, 'phone_check' => 1, 'wa_confirm' => 1, 'wa_number' => '8801993333496' ) );

WC()->frontend_includes();
if ( null === WC()->session ) { WC()->session = new WC_Session_Handler(); WC()->session->init(); }
if ( null === WC()->customer ) { WC()->customer = new WC_Customer( 0, true ); }
if ( null === WC()->cart ) { WC()->cart = new WC_Cart(); }

function kt_fields() {
	$co = WC()->checkout();
	$r  = new ReflectionProperty( $co, 'fields' ); $r->setAccessible( true ); $r->setValue( $co, null );
	return $co->get_checkout_fields();
}

$f = kt_fields(); $b = $f['billing'];
t( 'first name kept (default)', isset( $b['billing_first_name'] ) && 'First name' === $b['billing_first_name']['label'] );
t( 'last name kept', isset( $b['billing_last_name'] ) && ! empty( $b['billing_last_name']['required'] ) );
t( 'apartment kept', isset( $b['billing_address_2'] ) );
t( 'phone label default', 'Phone' === $b['billing_phone']['label'] );
t( 'country field still present', isset( $b['billing_country'] ) );
t( 'country has hidden class', in_array( 'kt-cb-hidden', (array) $b['billing_country']['class'], true ) );
t( 'country keeps its WC classes', in_array( 'update_totals_on_change', (array) $b['billing_country']['class'], true ) );
t( 'postcode removed', ! isset( $b['billing_postcode'] ) );
t( 'email optional', empty( $b['billing_email']['required'] ) );
t( 'email label default', 'Email address' === $b['billing_email']['label'] );
t( 'shipping postcode removed', ! isset( $f['shipping']['shipping_postcode'] ) );
t( 'shipping country hidden', in_array( 'kt-cb-hidden', (array) $f['shipping']['shipping_country']['class'], true ) );

// Country value forced
t( 'default country BD', 'BD' === apply_filters( 'default_checkout_billing_country', 'US' ) );
t( 'saved non-BD value -> BD', 'BD' === apply_filters( 'woocommerce_checkout_get_value', 'IN', 'billing_country' ) );
t( 'other fields untouched', 'Rahim' === apply_filters( 'woocommerce_checkout_get_value', 'Rahim', 'billing_first_name' ) );
$d = apply_filters( 'woocommerce_checkout_posted_data', array( 'billing_country' => 'US', 'billing_phone' => '+880 1712' ) );
t( 'posted country forced BD', 'BD' === $d['billing_country'] );
t( 'posted phone untouched (no phone check any more)', '+880 1712' === $d['billing_phone'] );

// CSS
ob_start(); do_action( 'woocommerce_before_checkout_form', WC()->checkout() ); $css = ob_get_clean();
t( 'css printed with rocket guard', false !== strpos( $css, '<style data-no-optimize="1" data-no-minify="1">' ) && false !== strpos( $css, '.kt-cb-hidden{display:none' ) );

// Removed features are gone
t( 'no thank-you hook', false === has_action( 'woocommerce_thankyou', array( 'KT_Checkout_Boost', 'thankyou_box' ) ) );
t( 'no phone validation hook', ! method_exists( 'KT_Checkout_Boost', 'validate_phone' ) );

// Real checkout validation: a guest order with no email and no postcode passes
$co = WC()->checkout();
$errors = new WP_Error();
$posted = array(
	'billing_first_name' => 'Test', 'billing_last_name' => 'Buyer', 'billing_country' => 'BD',
	'billing_address_1' => 'House 1', 'billing_city' => 'Mirpur', 'billing_state' => 'BD-13',
	'billing_phone' => '01712345678', 'billing_email' => '', 'payment_method' => 'cod',
	'ship_to_different_address' => 0, 'terms' => 1, 'terms-field' => 0, 'createaccount' => 0,
);
$m = new ReflectionMethod( $co, 'validate_posted_data' ); $m->setAccessible( true );
$m->invokeArgs( $co, array( &$posted, &$errors ) );
$codes = $errors->get_error_codes();
t( 'no email error', ! in_array( 'billing_email_required', $codes, true ) );
t( 'no postcode error', ! in_array( 'billing_postcode_required', $codes, true ) && ! in_array( 'billing_postcode_validation', $codes, true ) );
t( 'no country error', ! in_array( 'billing_country_required', $codes, true ) && ! in_array( 'billing_country_validation', $codes, true ) );
if ( $codes ) { echo '  (validation codes seen: ' . implode( ', ', $codes ) . ")\n"; }

// 1.2.0: WooCommerce's password-strength meter is not printed on shop pages
update_option( KT_Checkout_Boost::OPT, array( 'hide_country' => 1, 'hide_postcode' => 1, 'email_optional' => 1 ) ); // saved by 1.1.0
t( 'pw: switch is on for settings saved before 1.2.0', 1 === (int) KT_Checkout_Boost::get( 'no_pw_meter' ) );
function kt_pw_print( $when, $also = '' ) { // $when: 'early' (wp_enqueue_scripts) or 'late' (footer popup)
	$GLOBALS['wp_scripts'] = new WP_Scripts();
	do_action( 'wp_enqueue_scripts' ); // WooCommerce registers its scripts here
	if ( 'early' === $when ) { wp_enqueue_script( 'wc-password-strength-meter' ); }
	if ( $also ) { wp_enqueue_script( $also ); }
	ob_start(); wp_print_scripts(); $h = ob_get_clean();
	if ( 'late' === $when ) { wp_enqueue_script( 'wc-password-strength-meter' ); }
	ob_start(); do_action( 'wp_print_footer_scripts' ); $f = ob_get_clean();
	return $h . $f;
}
$out = kt_pw_print( 'early' );
t( 'pw: queued early -> no /wp-admin/js/ meter', false === strpos( $out, 'wp-admin/js/password-strength-meter' ) );
t( 'pw: queued early -> no WooCommerce meter, no zxcvbn', false === strpos( $out, 'frontend/password-strength-meter' ) && false === strpos( $out, 'zxcvbn' ) );
$out = kt_pw_print( 'late' );
t( 'pw: queued late from the footer -> still not printed', false === strpos( $out, 'password-strength-meter' ) && false === strpos( $out, 'zxcvbn' ) );
t( 'pw: other scripts still print (jquery)', false !== strpos( $out, 'jquery' ) );
$out = kt_pw_print( 'early', 'user-profile' );
t( 'pw: WordPress\'s own meter still prints when a core script needs it', false !== strpos( $out, 'wp-admin/js/password-strength-meter' ) );
$GLOBALS['pagenow'] = 'wp-login.php';
$out = kt_pw_print( 'early' );
t( 'pw: wp-login.php left alone', false !== strpos( $out, 'frontend/password-strength-meter' ) );
$GLOBALS['pagenow'] = 'index.php';
update_option( KT_Checkout_Boost::OPT, array( 'hide_country' => 1, 'hide_postcode' => 1, 'email_optional' => 1, 'no_pw_meter' => 0 ) );
$out = kt_pw_print( 'early' );
t( 'pw: switch off -> stock WooCommerce (meter + zxcvbn printed)', false !== strpos( $out, 'wp-admin/js/password-strength-meter' ) && false !== strpos( $out, 'zxcvbn' ) );

// Switches off = stock WooCommerce
update_option( KT_Checkout_Boost::OPT, array( 'hide_country' => 0, 'hide_postcode' => 0, 'email_optional' => 0 ) );
$f = kt_fields(); $b = $f['billing'];
t( 'off: postcode back', isset( $b['billing_postcode'] ) );
t( 'off: email required', ! empty( $b['billing_email']['required'] ) );
t( 'off: country not hidden', ! in_array( 'kt-cb-hidden', (array) $b['billing_country']['class'], true ) );
t( 'off: default country untouched', 'US' === apply_filters( 'default_checkout_billing_country', 'US' ) );
ob_start(); do_action( 'woocommerce_before_checkout_form', WC()->checkout() ); $css = ob_get_clean();
t( 'off: no css', false === strpos( $css, 'kt-cb-hidden' ) );

// Sanitize
$s = KT_Checkout_Boost::sanitize( array( 'hide_country' => '1', 'evil' => 'x', 'wa_number' => '1' ) );
t( 'sanitize keeps only the 4 keys', array( 'hide_country', 'hide_postcode', 'email_optional', 'no_pw_meter' ) === array_keys( $s ) );
t( 'sanitize unchecked = 0', 0 === $s['hide_postcode'] && 1 === $s['hide_country'] );

delete_option( KT_Checkout_Boost::OPT );
echo "\n" . $GLOBALS['pass'] . ' passed / ' . $GLOBALS['fail'] . " failed\n";

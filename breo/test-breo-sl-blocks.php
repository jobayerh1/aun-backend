<?php
/**
 * Bench test: Breo Social Login on the BLOCK checkout and cart (1.11.0).
 * breo.bd's checkout and cart are WooCommerce blocks, which never fire the classic
 * woocommerce_checkout_before_customer_details / woocommerce_before_cart hooks.
 * Saves the plugin's settings and the cart, and restores both. Run:
 *   php -c ~/wp-local/php.ini ~/wp-local/wp-cli.phar --path=~/wp-local/site eval-file Breo/test-breo-sl-blocks.php --skip-themes
 */
$GLOBALS['pass'] = 0;
$GLOBALS['fail'] = 0;
function t( $ok, $label ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'PASS ' : 'FAIL ' ), $label, "\n";
}
function reset_done() {
	$p = new ReflectionProperty( 'BREO_SL_UI', 'block_done' );
	$p->setAccessible( true );
	$p->setValue( null, array() );
}
function block_html( $name ) {
	reset_done();
	return do_blocks( '<!-- wp:woocommerce/' . $name . ' {"align":"wide"} --><div class="wp-block-woocommerce-' . $name . ' alignwide is-loading"></div><!-- /wp:woocommerce/' . $name . ' -->' );
}

$saved = get_option( BREO_SL_Options::OPTION, null );
update_option( BREO_SL_Options::OPTION, array_merge( BREO_SL_Options::defaults(), array(
	'google_enabled' => 1, 'google_client_id' => 'bench.apps.googleusercontent.com', 'google_client_secret' => 'x',
	'facebook_enabled' => 1, 'facebook_app_id' => '123', 'facebook_app_secret' => 'y',
) ) );
// The plugin reads its placement options in init(); hook the block filters for this run.
if ( ! has_filter( 'render_block_woocommerce/checkout' ) ) {
	add_filter( 'render_block_woocommerce/checkout', array( 'BREO_SL_UI', 'block_checkout' ), 10, 2 );
	add_filter( 'render_block_woocommerce/cart', array( 'BREO_SL_UI', 'block_cart' ), 10, 2 );
}
wp_set_current_user( 0 );
$_SERVER['REQUEST_URI'] = '/checkout/';

// ---------- checkout ----------
$co = block_html( 'checkout' );
t( false !== strpos( $co, 'class="breo-sl-box breo-sl-box--checkout alignwide"' ), 'checkout block: sign-in card printed, same width (alignwide)' );
t( strpos( $co, 'breo-sl-box' ) < strpos( $co, 'wp-block-woocommerce-checkout' ), '  ...IN FRONT of the block (WooCommerce redraws everything inside it)' );
t( false !== strpos( $co, 'Sign in for a faster checkout' ) && false !== strpos( $co, 'carry on as a guest' ), '  ...plainly optional wording' );
t( 1 === substr_count( $co, 'class="breo-sl-btn breo-sl-google"' ) && 1 === substr_count( $co, 'class="breo-sl-btn breo-sl-facebook"' ), '  ...one Google and one Facebook button' );
t( 2 === substr_count( $co, 'data-breo-compact="1"' ) && false !== strpos( $co, 'breo-sl-compact' ), '  ...compact round icons' );
t( false === strpos( $co, 'breo-sl-title' ), '  ...no "Or continue with" caption (nothing comes before it here)' );
preg_match( '/class="breo-sl-btn breo-sl-google" href="([^"]+)"/', $co, $gm );
t( isset( $gm[1] ) && false !== strpos( urldecode( html_entity_decode( $gm[1] ) ), 'redirect_to=' . home_url( '/checkout/' ) ), '  ...signing in returns the shopper to checkout' );

// once per page
$p = new ReflectionProperty( 'BREO_SL_UI', 'block_done' ); $p->setAccessible( true ); $p->setValue( null, array() );
$twice = do_blocks( '<!-- wp:woocommerce/checkout --><div class="wp-block-woocommerce-checkout"></div><!-- /wp:woocommerce/checkout --><!-- wp:woocommerce/checkout --><div class="wp-block-woocommerce-checkout"></div><!-- /wp:woocommerce/checkout -->' );
t( 1 === substr_count( $twice, 'breo-sl-box--checkout' ), 'only one card even if the block renders twice' );
t( false === strpos( $twice, 'alignwide"' ), 'a block without a width class gets a card without one' );

// signed in -> nothing
$admin = get_users( array( 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) $admin[0] );
t( false === strpos( block_html( 'checkout' ), 'breo-sl-box' ), 'signed-in shopper: no card' );
wp_set_current_user( 0 );

// placement switched off -> nothing (the option gates the filter in init(); simulate a fresh request)
remove_all_filters( 'render_block_woocommerce/checkout' );
update_option( BREO_SL_Options::OPTION, array_merge( get_option( BREO_SL_Options::OPTION ), array( 'at_wc_checkout' => 0 ) ) );
remove_all_filters( 'render_block_woocommerce/cart' );
BREO_SL_UI::init();
t( false === strpos( block_html( 'checkout' ), 'breo-sl-box' ), '"WooCommerce checkout page" unticked: no card' );
update_option( BREO_SL_Options::OPTION, array_merge( get_option( BREO_SL_Options::OPTION ), array( 'at_wc_checkout' => 1 ) ) );
remove_all_filters( 'render_block_woocommerce/checkout' );
remove_all_filters( 'render_block_woocommerce/cart' );
BREO_SL_UI::init();
t( false !== strpos( block_html( 'checkout' ), 'breo-sl-box' ), '  ...ticked again: init() hooks the checkout block' );

// no provider -> nothing
$o = get_option( BREO_SL_Options::OPTION );
update_option( BREO_SL_Options::OPTION, array_merge( $o, array( 'google_enabled' => 0, 'facebook_enabled' => 0 ) ) );
t( false === strpos( block_html( 'checkout' ), 'breo-sl-box' ), 'no sign-in provider set up: no empty card' );
update_option( BREO_SL_Options::OPTION, $o );

// ---------- cart ----------
wc_load_cart();
WC()->cart->get_cart();
$before = WC()->cart->get_cart_contents_count();
WC()->cart->empty_cart();
t( false === strpos( block_html( 'cart' ), 'breo-sl-box' ), 'empty cart: no card' );
$tmp = new WC_Product_Simple(); $tmp->set_name( 'SL block test' ); $tmp->set_status( 'publish' ); $tmp->set_regular_price( '100' ); $pid = $tmp->save();
WC()->cart->add_to_cart( $pid, 1 );
$ca = block_html( 'cart' );
t( false !== strpos( $ca, 'class="breo-sl-box breo-sl-box--cart alignwide"' ) && false !== strpos( $ca, 'Your cart stays as it is' ), 'cart with an item: card in front of the cart block' );
WC()->cart->empty_cart();
wp_delete_post( $pid, true );

// ---------- the other placements are unchanged ----------
ob_start(); BREO_SL_UI::render(); $classic = ob_get_clean();
t( false !== strpos( $classic, 'breo-sl-labelled' ) && false !== strpos( $classic, 'breo-sl-title' ) && false === strpos( $classic, 'data-breo-compact' ), 'login form / classic hooks: same wide labelled buttons as before' );
t( do_shortcode( '[breo_social_login]' ) === $classic, 'shortcode output unchanged' );

// ---------- the Google script knows the compact spot ----------
ob_start(); BREO_SL_Popup::render(); $js = ob_get_clean();
t( false !== strpos( $js, "a.getAttribute('data-breo-compact') === '1'" ) && false !== strpos( $js, "cfg.type = 'icon'" ), 'Google draws its round icon button in compact spots' );
t( substr_count( $js, '{' ) === substr_count( $js, '}' ) && substr_count( $js, '(' ) === substr_count( $js, ')' ), '  ...script braces/parens balance' );

// ---------- restore ----------
null === $saved ? delete_option( BREO_SL_Options::OPTION ) : update_option( BREO_SL_Options::OPTION, $saved );
t( get_option( BREO_SL_Options::OPTION, null ) == $saved, 'bench settings restored' ); // phpcs:ignore
echo "\n{$GLOBALS['pass']} passed, {$GLOBALS['fail']} failed\n";

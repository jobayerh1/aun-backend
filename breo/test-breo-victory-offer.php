<?php
/** Bench test for breo-victory-offer. Run: cd ~/wp-local/site && php -c ../php.ini ../wp-cli.phar eval-file <this> --skip-themes */
$GLOBALS['vo_pass'] = 0; $GLOBALS['vo_fail'] = 0;
function vo_ok( $cond, $label ) {
	if ( $cond ) { $GLOBALS['vo_pass']++; echo "  ok   $label\n"; } else { $GLOBALS['vo_fail']++; echo "  FAIL $label\n"; }
}
if ( ! function_exists( 'breo_vo_active' ) ) { echo "plugin not active\n"; return; }

$GLOBALS['vo_now'] = 0;
add_filter( 'breo_vo_now', function ( $t ) { return $GLOBALS['vo_now'] ?: $t; } );
$at = function ( $local ) { $GLOBALS['vo_now'] = breo_vo_ts( $local ); };

// fixture product
$p = new WC_Product_Simple();
$p->set_name( 'VO test N6' ); $p->set_regular_price( '8290' ); $p->set_status( 'publish' );
$pid = $p->save();
vo_ok( $pid > 0, 'fixture product created' );

$check = function ( $label, $expect_price, $expect_sale ) use ( $pid ) {
	$prod = wc_get_product( $pid );
	vo_ok( (string) $prod->get_price() === $expect_price, "$label: price {$prod->get_price()} = $expect_price" );
	vo_ok( $prod->is_on_sale() === $expect_sale, "$label: is_on_sale " . var_export( $prod->is_on_sale(), true ) );
	vo_ok( (string) $prod->get_regular_price() === '8290', "$label: regular stays 8290" );
	return $prod;
};

$at( '2026-12-15 23:59:59' );
vo_ok( ! breo_vo_active(), 'inactive 1 s before start' );
$check( 'before', '8290', false );

$at( '2026-12-16 00:00:00' );
vo_ok( breo_vo_active(), 'active at 16 Dec 00:00:00 Dhaka' );
$prod = $check( 'during', '7461', true );
vo_ok( false !== strpos( $prod->get_price_html(), '<del' ), 'price html shows the struck regular price' );
vo_ok( '8290' === (string) $prod->get_regular_price( 'edit' ) && '' === (string) $prod->get_sale_price( 'edit' ), 'nothing written to the product (edit context untouched)' );

foreach ( array( 6850 => '6165', 5950 => '5355', 4750 => '4275' ) as $reg => $exp ) {
	vo_ok( breo_vo_discounted( $reg ) === $exp, "10% of $reg = $exp" );
}

// shipping: a flat-rate method priced 60 must come out free during the offer
$zone = new WC_Shipping_Zone(); $zone->set_zone_name( 'VO test zone' ); $zone->save();
$iid = $zone->add_shipping_method( 'flat_rate' );
update_option( "woocommerce_flat_rate_{$iid}_settings", array( 'title' => 'Regular Shipping', 'cost' => '60', 'tax_status' => 'none' ) );
$method = WC_Shipping_Zones::get_shipping_method( $iid );
$pkg = array( 'contents' => array( array( 'data' => wc_get_product( $pid ), 'quantity' => 1, 'line_total' => 7461 ) ), 'contents_cost' => 7461,
	'destination' => array( 'country' => 'BD', 'state' => 'BD-13', 'postcode' => '', 'city' => 'Dhaka', 'address' => '', 'address_2' => '' ) );
$rates = $method->get_rates_for_package( $pkg );
$r = reset( $rates );
vo_ok( $r && 0.0 === (float) $r->get_cost(), 'delivery cost 0 during offer (got ' . ( $r ? $r->get_cost() : 'none' ) . ')' );
vo_ok( $r && false !== strpos( $r->get_label(), 'Victory Month' ), 'delivery label mentions the offer' );

// v1.0.1: with the Breo Campaign Bar installed, this plugin prints NO note of its own (the bar owns the wording)
ob_start(); do_action( 'breo_bd_buy_after_price' ); $note = ob_get_clean();
if ( class_exists( 'Breo_Campaign_Notice_Bar' ) ) {
	vo_ok( false === strpos( $note, 'breo-vo-note' ), 'campaign bar present: offer plugin prints no note of its own' );
	$badge = Breo_Campaign_Notice_Bar::card_badge( '', wc_get_product( $pid ) );
	vo_ok( false !== strpos( wp_strip_all_tags( $badge ), '829' ), 'campaign bar card tag shows the ৳829 saving (got: ' . trim( wp_strip_all_tags( $badge ) ) . ')' );
} else {
	vo_ok( false !== strpos( $note, 'breo-vo-note' ), 'no campaign bar: offer plugin prints its fallback note' );
}

$at( '2026-12-18 23:59:59' );
vo_ok( breo_vo_active(), 'still active 18 Dec 23:59:59' );
$at( '2026-12-19 00:00:00' );
vo_ok( ! breo_vo_active(), 'ended at 19 Dec 00:00' );
$check( 'after', '8290', false );
$method2 = WC_Shipping_Zones::get_shipping_method( $iid );
$rates2 = $method2->get_rates_for_package( $pkg );
$r2 = reset( $rates2 );
vo_ok( $r2 && 60.0 === (float) $r2->get_cost(), 'delivery back to 60 after offer' );

// cache window state machine
$at( '2026-12-14 23:00:00' ); delete_option( 'breo_vo_state' ); do_action( 'init' );
vo_ok( 'before' === get_option( 'breo_vo_state' ), 'state before (14 Dec)' );
$at( '2026-12-15 00:00:01' ); do_action( 'init' );
vo_ok( 'window' === get_option( 'breo_vo_state' ), 'no-cache window opens 15 Dec 00:00' );
$at( '2026-12-19 12:00:01' ); do_action( 'init' );
vo_ok( 'after' === get_option( 'breo_vo_state' ), 'no-cache window closes 19 Dec 12:00' );

// teardown
wp_delete_post( $pid, true ); $zone->delete(); delete_option( 'breo_vo_state' );
echo "\n{$GLOBALS['vo_pass']} passed, {$GLOBALS['vo_fail']} failed\n";

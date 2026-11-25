<?php
/**
 * Kohthai Sale Page 1.0.0 — server-side checks against bench copies of the live catalogue
 * (scratchpad kt-sale-fixtures.php: SKU KTFX-<live id>, same prices / colours / stock as live).
 *   cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file <this file> --skip-themes
 * Needs kohthai-sale-page + kohthai-campaign-bar active (aun-campaign-bar off).
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
if ( ! class_exists( 'Kohthai_Sale_Page' ) ) { echo "kohthai-sale-page not active\n"; exit( 1 ); }
function fx( $live_id ) { return (int) wc_get_product_id_by_sku( 'KTFX-' . $live_id ); }
function card( $html, $id ) { // the <article> for one product, found by its permalink
	$link = preg_quote( esc_url( get_permalink( $id ) ), '#' );
	return preg_match( '#<article class="ktsale-card[^"]*"[^>]*>(?:(?!</article>).)*?href="' . $link . '"(?:(?!</article>).)*</article>#s', $html, $m ) ? $m[0] : '';
}
$plain = function ( $h ) { return preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $h ) ) ); };

$VERS = fx( 2193 ); $RETRO = fx( 2171 ); $RODEO = fx( 2130 ); $CHAIN = fx( 2107 ); $MONO = fx( 2094 ); $VELV = fx( 1853 );
$PLEAT = fx( 1836 ); $TASS = fx( 1722 ); $LUX = fx( 1707 ); $WOVEN = fx( 1625 ); $FLAP = fx( 1596 ); $HAND = fx( 1175 ); $MAG = fx( 1125 ); $STY = fx( 454 );
ok( $VERS && $CHAIN && $FLAP && $MAG && $STY, 'bench catalogue copies present' );
foreach ( array( $VERS, $WOVEN, $STY ) as $id ) { update_post_meta( $id, 'total_sales', 0 ); }

$tz = new DateTimeZone( 'Asia/Dhaka' );
$cur_saved = get_option( 'woocommerce_currency' ); update_option( 'woocommerce_currency', 'BDT' ); // as live
$cid = wc_get_coupon_id_by_code( 'KOHTHAI1111' );
$c   = new WC_Coupon( $cid ?: 0 );
$c->set_code( 'KOHTHAI1111' ); $c->set_discount_type( 'percent' ); $c->set_amount( 10 ); $c->set_status( 'publish' );
$c->set_date_expires( ( new DateTime( '+5 days', $tz ) )->getTimestamp() ); $c->save();

$start = ( new DateTime( '-1 day', $tz ) )->format( 'Y-m-d H:i' );
$end   = ( new DateTime( '+2 days', $tz ) )->format( 'Y-m-d H:i' );
$cats  = 'clutch-bag,crossbody-bag,handbag,shoulder-bag,tote-bag'; // the bench also holds AUN projectors
$sc    = '[kohthai_sale_page code="KOHTHAI1111" name="11.11" start="' . $start . '" end="' . $end . '" categories="' . $cats . '" whatsapp="+8801993333496"]';
$_SERVER['REQUEST_URI'] = '/11-11/';
$html = do_shortcode( $sc );
$txt  = $plain( $html );

echo "\n=== 1. What a customer sees ===\n";
ok( false !== strpos( $html, '<em>10% off</em> <span class="ktsale-nw">every bag</span>' ), 'headline from the coupon: 10% off every bag ("every bag" never splits)' );
ok( false !== strpos( $html, 'data-state="live"' ), 'campaign is live' );
ok( 17 === substr_count( $html, '<article class="ktsale-card' ), '17 bags: the two backorder-only bags are left out (' . substr_count( $html, '<article class="ktsale-card' ) . ')' );
ok( '' === card( $html, $FLAP ) && '' === card( $html, $MAG ), '  (no Elegant Flap, no Magnetic Flap: every colour is backorder-only)' );
ok( false !== strpos( $html, '>Versatile Soft PU Leather Shoulder Bag<' ) && false !== strpos( $html, '>Woven Pattern Shoulder Bag<' ), 'short names: "for Women" and "Trendy Ladies Bag in Bangladesh" trimmed' );
ok( 0 === preg_match( '/class="ktsale-name"><a[^>]*>[^<]*for Women/', $html ), '  no card name ends in "for Women"' );
$v = $plain( card( $html, $VERS ) );
ok( false !== strpos( $v, '1,791' ) && false !== strpos( $v, '1,990' ) && false !== strpos( $v, 'You save' ) && false !== strpos( $v, '199' ), 'Versatile: ৳1,990 → ৳1,791, you save ৳199' );
$l = $plain( card( $html, $LUX ) );
ok( false !== strpos( $l, '3,915' ) && false !== strpos( $l, '435' ), 'Luxurious tote: ৳4,350 → ৳3,915, you save ৳435' );

echo "\n=== 2. Only N left: honest, from real stock ===\n";
ok( false !== strpos( card( $html, $VERS ), 'Only 3 left' ), 'Versatile: 1+1+1 counted -> Only 3 left' );
ok( false !== strpos( card( $html, $RODEO ), 'Only 2 left' ), 'Rodeo: 1+1 -> Only 2 left' );
ok( false !== strpos( card( $html, $CHAIN ), 'Only 2 left' ), 'Chain Square (simple, 2 in stock) -> Only 2 left' );
ok( false !== strpos( card( $html, $TASS ), 'Only 2 left' ), 'Tassel: black is out, green 1 + pink 1 -> Only 2 left' );
ok( false === strpos( card( $html, $RETRO ), 'left<' ), 'Retro: sea-blue stock not counted -> no badge (cannot claim a number)' );
ok( false === strpos( card( $html, $PLEAT ), 'left<' ), 'Round Pleated: 8 in stock -> above the threshold, no badge' );
ok( 6 === substr_count( $html, 'class="ktsale-left"' ), 'six bags carry the badge in total (' . substr_count( $html, 'class="ktsale-left"' ) . ')' );

echo "\n=== 3. Colours ===\n";
ok( false !== strpos( $plain( card( $html, $PLEAT ) ), '4 colours' ) && 4 === substr_count( card( $html, $PLEAT ), '<i style="background:' ), 'Round Pleated: 4 colour dots' );
ok( false !== strpos( $plain( card( $html, $TASS ) ), '2 colours' ), 'Tassel: 2 colours (the sold-out black is not offered)' );
$h = card( $html, $HAND );
ok( false !== strpos( $plain( $h ), '2 colours' ) && false !== strpos( $h, 'Black, Flower Style Beige' ), 'Elegant handbag: only the buyable colours (Black, Flower Style Beige)' );
ok( false === strpos( card( $html, $CHAIN ), 'ktsale-dots' ), 'simple bag: no colour line' );

echo "\n=== 4. Category chips ===\n";
ok( 1 === preg_match( '/data-cat="" aria-pressed="true">All <span>17<\/span>/', $html ), '"All 17" chip, selected' );
ok( 1 === preg_match( '/data-cat="shoulder-bag" aria-pressed="false">Shoulder Bag <span>6<\/span>/', $html ), 'Shoulder Bag 6 (Magnetic Flap excluded)' );
ok( 1 === preg_match( '/data-cat="crossbody-bag" aria-pressed="false">Crossbody Bag <span>3<\/span>/', $html ), 'Crossbody Bag 3 (Elegant Flap excluded)' );
ok( false === strpos( $html, 'data-cat="ladies-bag-price-in-bangladesh"' ), 'the SEO catch-all category is never a chip' );

echo "\n=== 5. Buy now ===\n";
preg_match( '/data-h-live="([^"]*add-to-cart=' . $CHAIN . '[^"]*)"/', $html, $bm );
$buy = html_entity_decode( $bm[1] ?? '' );
ok( false !== strpos( $buy, 'kt_code=KOHTHAI1111' ) && 0 === strpos( $buy, wc_get_checkout_url() ), 'simple bag: Buy now = straight to checkout with the code' );
ok( false !== strpos( card( $html, $VERS ), '?kt_code=KOHTHAI1111' ) && false !== strpos( card( $html, $VERS ), '>Choose colour</a>' ), 'colour bag: Choose colour = product page carrying the code' );
$codes = get_option( Kohthai_Sale_Page::OPT_CODES );
ok( isset( $codes['KOHTHAI1111'] ) && $codes['KOHTHAI1111'][0] > 0, 'the code is registered for Buy-now links, with its window' );

echo "\n=== 6. Sort ===\n";
update_post_meta( $WOVEN, 'total_sales', 50 );
preg_match_all( '/<article class="ktsale-card[^"]*" data-cat="[^"]*">\s*<a class="ktsale-media" href="([^"]+)"/', do_shortcode( $sc ), $om );
ok( isset( $om[1][0] ) && esc_url( get_permalink( $WOVEN ) ) === $om[1][0], 'default: best seller first (Woven, 50 sold)' );
preg_match_all( '/<article class="ktsale-card[^"]*" data-cat="[^"]*">\s*<a class="ktsale-media" href="([^"]+)"/', do_shortcode( str_replace( ']', ' sort="price"]', $sc ) ), $pm );
ok( isset( $pm[1][0] ) && esc_url( get_permalink( $STY ) ) === $pm[1][0], 'sort="price": cheapest buyable bag first (Stylish crossbody ৳1,580; Magnetic ৳1,450 is backorder-only)' );
update_post_meta( $WOVEN, 'total_sales', 0 );

echo "\n=== 7. Before and after ===\n";
$before = do_shortcode( str_replace( array( $start, $end ), array( ( new DateTime( '+1 day', $tz ) )->format( 'Y-m-d H:i' ), ( new DateTime( '+3 days', $tz ) )->format( 'Y-m-d H:i' ) ), $sc ) );
ok( false !== strpos( $before, 'data-state="before"' ) && false !== strpos( $before, '>Starts in<' ), 'before the start: "Starts in" countdown' );
ok( 0 === preg_match( '/class="ktsale-buy"[^>]*href="[^"]*(add-to-cart|kt_code)/', $before ), '  …and the buttons do not carry the code yet' );
$after = do_shortcode( str_replace( array( $start, $end ), array( ( new DateTime( '-3 days', $tz ) )->format( 'Y-m-d H:i' ), ( new DateTime( '-1 day', $tz ) )->format( 'Y-m-d H:i' ) ), $sc ) );
ok( false !== strpos( $after, 'data-state="ended"' ) && false !== strpos( $after, 'This offer has ended' ), 'after the end: "This offer has ended"' );
do_shortcode( $sc ); // back to the live window for the sections below

echo "\n=== 8. Bangla ===\n";
foreach ( array( 'assets_done', 'script_done' ) as $f ) { $r = new ReflectionProperty( 'Kohthai_Sale_Page', $f ); $r->setAccessible( true ); $r->setValue( null, false ); } // a fresh page
$bnh = do_shortcode( str_replace( ']', ' lang="bn"]', $sc ) );
ok( false !== strpos( $bnh, 'সব ব্যাগে <em>১০% ছাড়</em>' ), 'headline in Bangla with Bangla digits' );
ok( false !== strpos( $bnh, 'এখনই কিনুন' ) && false !== strpos( $bnh, 'রং বেছে নিন' ), 'buttons in Bangla' );
ok( false !== strpos( $bnh, '>শোল্ডার ব্যাগ <span>৬</span>' ) && false !== strpos( $bnh, 'মাত্র ৩টি বাকি' ), 'chips and "Only N left" in Bangla' );
ok( false !== strpos( $bnh, 'data-bn="1"' ), 'countdown digits switch to Bangla in the browser' );

echo "\n=== 9. Admin warnings ===\n";
wp_set_current_user( 1 );
$c2 = new WC_Coupon( 'KOHTHAI1111' ); $c2->set_date_expires( ( new DateTime( '+1 day', $tz ) )->getTimestamp() ); $c2->save();
$adm = do_shortcode( $sc );
ok( false !== strpos( $adm, 'Only admins see this' ) && false !== strpos( $adm, 'before the campaign ends' ), 'coupon expiring before the campaign ends is flagged to admins' );
$c2->set_date_expires( ( new DateTime( '+5 days', $tz ) )->getTimestamp() ); $c2->set_status( 'future' ); $c2->set_date_created( time() + DAY_IN_SECONDS ); $c2->save(); // a past date would be published straight away
$sch = do_shortcode( $sc );
ok( false !== strpos( $sch, 'is not live yet' ) && false !== strpos( $plain( card( $sch, $VERS ) ), '1,791' ), 'a Scheduled coupon is flagged as not live; prices fall back to percent="10"' );
$c2->set_status( 'publish' ); $c2->set_date_created( time() - DAY_IN_SECONDS ); $c2->save();
ok( false !== strpos( do_shortcode( str_replace( 'KOHTHAI1111', 'NOSUCH99', $sc ) ), 'is not live yet' ), 'a coupon that was never created is flagged' );
wp_set_current_user( 0 );
ok( false === strpos( do_shortcode( $sc ), 'Only admins see this' ), 'visitors never see the admin box' );

echo "\n=== 10. Campaign bar supplies dates and code ===\n";
$bar_saved = get_option( Kohthai_Campaign_Notice_Bar::OPTION_KEY, null );
update_option( Kohthai_Campaign_Notice_Bar::OPTION_KEY, array_merge( Kohthai_Campaign_Notice_Bar::defaults(), array(
	'enabled' => '1', 'timezone' => 'Asia/Dhaka', 'start' => $start, 'end' => $end, 'popup_code' => 'KOHTHAI1111' ) ) );
$fromBar = do_shortcode( '[kohthai_sale_page name="11.11" categories="' . $cats . '"]' );
$w = Kohthai_Campaign_Notice_Bar::window_ts();
ok( false !== strpos( $fromBar, 'data-start="' . $w['start'] . '"' ) && false !== strpos( $fromBar, 'data-end="' . $w['end'] . '"' ), 'no start/end in the shortcode: the campaign bar\'s window is used' );
ok( false !== strpos( $fromBar, '>KOHTHAI1111<' ), 'no code in the shortcode: the popup\'s code is used' );
if ( null === $bar_saved ) { delete_option( Kohthai_Campaign_Notice_Bar::OPTION_KEY ); } else { update_option( Kohthai_Campaign_Notice_Bar::OPTION_KEY, $bar_saved ); }

echo "\n=== 11. Only registered codes, only in their window ===\n";
$u = new ReflectionMethod( 'Kohthai_Sale_Page', 'usable' ); $u->setAccessible( true );
ok( 'KOHTHAI1111' === $u->invoke( null, 'kohthai1111' ), 'the campaign code is usable now (case-insensitive)' );
ok( '' === $u->invoke( null, 'STAFF50' ), 'any other code in a link is ignored' );

echo "\n=== 12. The cart really gets the code ===\n";
wc_load_cart();
WC()->cart->empty_cart(); WC()->cart->remove_coupons();
$_REQUEST['kt_code'] = 'KOHTHAI1111';
WC()->cart->add_to_cart( $CHAIN );
unset( $_REQUEST['kt_code'] );
ok( WC()->cart->has_discount( 'kohthai1111' ), 'Buy now (simple bag): add-to-cart with ?kt_code applies the coupon' );
WC()->cart->calculate_totals();
ok( abs( (float) WC()->cart->get_discount_total() - 425 ) < 0.01, '  discount at checkout = ৳425 on the ৳4,250 Chain Square (' . WC()->cart->get_discount_total() . ')' );
WC()->cart->empty_cart(); WC()->cart->remove_coupons();
WC()->session->set( Kohthai_Sale_Page::SESSION, 'KOHTHAI1111' ); // what remember_code() stores on the product page
$var = wc_get_product( $VERS ); $kid = 0;
foreach ( $var->get_children() as $ch ) { $kid = $ch; break; }
WC()->cart->add_to_cart( $VERS, 1, $kid, wc_get_product( $kid )->get_attributes() );
ok( WC()->cart->has_discount( 'kohthai1111' ), 'Choose colour (variable bag): the code remembered on the product page is applied on add' );
WC()->cart->empty_cart(); WC()->cart->remove_coupons(); WC()->session->set( Kohthai_Sale_Page::SESSION, null );
update_option( Kohthai_Sale_Page::OPT_CODES, array( 'KOHTHAI1111' => array( time() - 3 * 86400, time() - 86400 ) ) );
$_REQUEST['kt_code'] = 'KOHTHAI1111';
WC()->cart->add_to_cart( $CHAIN );
unset( $_REQUEST['kt_code'] );
ok( ! WC()->cart->has_discount( 'kohthai1111' ), 'after the campaign the link no longer applies it' );
WC()->cart->empty_cart(); WC()->cart->remove_coupons();
do_shortcode( $sc ); // re-register the live window

echo "\n=== 13. Truthful copy + markup safety ===\n";
ok( false !== strpos( $txt, 'Cash on delivery Pay when it arrives' ) && false !== strpos( $txt, '7-day return If damaged or not as described' ), 'trust row uses the site\'s own wording (COD, conditional 7-day return)' );
ok( false !== strpos( $html, 'href="/returns_refund/"' ), '  the return line links to the policy page' );
ok( 0 === preg_match( '/no questions|free return|easy return|hassle|warranty/i', $txt . $plain( $bnh ) ), 'never "no questions asked / free / easy returns / warranty"' );
ok( false !== strpos( $html, 'kohthai-sale-page/assets/hero-bags.webp' ) && file_exists( WP_PLUGIN_DIR . '/kohthai-sale-page/assets/hero-bags.webp' ), 'hero picture ships with the plugin' );
ok( false === strpos( do_shortcode( str_replace( ']', ' image="none"]', $sc ) ), 'ktsale-art' ), 'image="none" drops it' );
$js = preg_match( '/<script[^>]*>(.*?)<\/script>/s', $html, $jm ) ? $jm[1] : '';
ok( false !== strpos( $js, 'ktsale' ) && in_array( 'ktsale', apply_filters( 'rocket_delay_js_exclusions', array() ), true ), 'script excluded from WP Rocket Delay JS (marker inside)' );
ok( substr_count( $js, 'addEventListener(' ) === substr_count( $js, 'isRocket:true' ), 'every addEventListener carries isRocket (' . substr_count( $js, 'isRocket:true' ) . ')' );
ok( substr_count( $js, '{' ) === substr_count( $js, '}' ) && substr_count( $js, '(' ) === substr_count( $js, ')' ), 'script braces and parentheses balance' );
ok( 1 === substr_count( $html . do_shortcode( $sc ), 'id="ktsale-css"' ), 'CSS printed once even with the shortcode twice' );
ok( strpos( $html, '<script' ) > strpos( $html, 'class="ktsale"' ), 'the script comes AFTER the markup it drives' );
ok( false !== has_action( 'woocommerce_variation_set_stock', array( 'Kohthai_Sale_Page', 'purge_pages' ) ), 'a stock change purges the cached page (keeps "Only N left" true)' );

file_put_contents( 'C:/Users/Jobayer Hossain/Downloads/Claude session/Kohthai/_preview/sale-page-body-en.html', $html );
file_put_contents( 'C:/Users/Jobayer Hossain/Downloads/Claude session/Kohthai/_preview/sale-page-body-bn.html', $bnh );
update_option( 'woocommerce_currency', $cur_saved );
printf( "\n%d passed, %d failed\n", $GLOBALS['g_pass'], $GLOBALS['g_fail'] );
exit( $GLOBALS['g_fail'] ? 1 : 0 );

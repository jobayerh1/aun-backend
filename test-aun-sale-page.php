<?php
/**
 * AUN Sale Page 1.0.0 — server-side checks.
 *   cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file <this file> --skip-themes
 * Creates (or reuses) bench products titled "AUN … (sale test)", a coupon AUN1111 and a page.
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
if ( ! class_exists( 'AUN_Sale_Page' ) ) { echo "aun-sale-page not active\n"; exit( 1 ); }

function cat_id( $slug ) {
	$t = get_term_by( 'slug', $slug, 'product_cat' );
	if ( $t ) { return (int) $t->term_id; }
	$r = wp_insert_term( ucwords( str_replace( '-', ' ', $slug ) ), 'product_cat', array( 'slug' => $slug ) );
	return (int) $r['term_id'];
}
function sale_prod( $name, $type, $reg, $sale, $cat ) {
	$q = get_posts( array( 'post_type' => 'product', 'title' => $name, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ) );
	if ( $q ) { return (int) $q[0]; }
	if ( 'variable' === $type ) {
		$p = new WC_Product_Variable(); $p->set_name( $name ); $p->set_status( 'publish' ); $p->set_category_ids( array( cat_id( $cat ) ) );
		$at = new WC_Product_Attribute(); $at->set_name( 'Colour' ); $at->set_options( array( 'Grey', 'White' ) ); $at->set_visible( true ); $at->set_variation( true );
		$p->set_attributes( array( $at ) ); $id = $p->save();
		foreach ( array( 'Grey', 'White' ) as $c ) { $v = new WC_Product_Variation(); $v->set_parent_id( $id ); $v->set_attributes( array( 'colour' => $c ) ); $v->set_regular_price( $reg ); $v->set_stock_status( 'instock' ); $v->save(); }
		WC_Product_Variable::sync( $id );
		return $id;
	}
	$p = new WC_Product_Simple(); $p->set_name( $name ); $p->set_status( 'publish' ); $p->set_regular_price( $reg );
	if ( $sale ) { $p->set_sale_price( $sale ); }
	$p->set_stock_status( 'instock' ); $p->set_category_ids( array( cat_id( $cat ) ) );
	return $p->save();
}
$A45  = sale_prod( 'AUN A45 Pro Full HD Home Cinema (sale test)', 'simple', '14500', '', 'home-entertainment-projector' );
$A32  = sale_prod( 'AUN A32 Pro HD Portable (sale test)', 'simple', '7590', '6990', 'portable-projector' );
$A005 = sale_prod( 'AUN A005 Short Throw (sale test)', 'variable', '9990', '', 'home-entertainment-projector' );
$OLD  = sale_prod( 'AUN X3 Projector (sale test)', 'simple', '0', '', 'portable-projector' );
ok( $A45 && $A32 && $A005 && $OLD, 'bench products ready' );

// The coupon the owner creates: 10%, expires 14 Nov, excludes sale items (worst case for the A32 Pro).
$cid = wc_get_coupon_id_by_code( 'AUN1111' );
$c   = new WC_Coupon( $cid ?: 0 );
$c->set_code( 'AUN1111' ); $c->set_discount_type( 'percent' ); $c->set_amount( 10 );
$c->set_exclude_sale_items( true ); $c->set_date_expires( '2026-11-14 23:59:59' ); $c->save();

// Window: live right now (via shortcode attributes).
$tz    = new DateTimeZone( 'Asia/Dhaka' );
$start = ( new DateTime( '-1 day', $tz ) )->format( 'Y-m-d H:i' );
$end   = ( new DateTime( '+2 days', $tz ) )->format( 'Y-m-d H:i' );
$ids   = "$A005,$A45,$A32,$OLD";
$sc    = '[aun_sale_page code="AUN1111" name="11.11" start="' . $start . '" end="' . $end . '" ids="' . $ids . '" whatsapp="01787698268"]';
$_SERVER['REQUEST_URI'] = '/11-11-sale/';
$html = do_shortcode( $sc );

echo "\n=== 1. What a customer sees ===\n";
ok( false !== strpos( $html, '10% OFF</em> all AUN projectors' ), 'headline from the coupon: 10% OFF all AUN projectors' );
ok( false !== strpos( $html, 'data-state="live"' ), 'campaign is live' );
ok( 3 === substr_count( $html, 'class="aunsale-card' ), 'three models shown: the ৳0 retired model is left out' );
ok( false === strpos( $html, 'X3' ), '  (no X3)' );
preg_match_all( '/<h3 class="aunsale-name"><a[^>]*>([^<]+)</', $html, $m );
ok( array( 'AUN A005', 'AUN A45 Pro', 'AUN A32 Pro' ) === array_map( 'trim', $m[1] ) || array( 'AUN A32 Pro', 'AUN A005', 'AUN A45 Pro' ) === array_map( 'trim', $m[1] ), 'cards show the short model name: ' . implode( ', ', $m[1] ) );
$order = array_map( 'trim', $m[1] );
ok( 'AUN A32 Pro' === $order[0] && 'AUN A45 Pro' === $order[2], 'lowest price first' );
$plain = html_entity_decode( wp_strip_all_tags( $html ) );
ok( false !== strpos( $plain, '13,050' ) && false !== strpos( $plain, '1,450' ), 'A45 Pro: ৳14,500 → ৳13,050, you save ৳1,450' );
ok( false !== strpos( $plain, '8,991' ), 'A005 (colours): from ৳8,991' );
ok( 1 === substr_count( $html, 'class="aunsale-card is-excluded"' ) && false !== strpos( $html, 'The code does not apply to this model' ), 'A32 Pro (already on sale, coupon excludes sale items): honestly marked, no fake price' );
ok( false !== strpos( $html, 'Small rooms · 100″ from 8 ft' ) && false !== strpos( $html, 'First home cinema' ), '"best for" lines from the model guide' );

echo "\n=== 2. Buy now ===\n";
preg_match( '/data-h-live="([^"]*add-to-cart=' . $A45 . '[^"]*)"/', $html, $bm );
$buy = html_entity_decode( $bm[1] ?? '' );
ok( false !== strpos( $buy, 'add-to-cart=' . $A45 ) && false !== strpos( $buy, 'aun_code=AUN1111' ) && false !== strpos( $buy, wc_get_checkout_url() ), 'simple model: Buy now = straight to checkout with the code' );
ok( 1 === preg_match( '/data-t-live="Choose colour"/', $html ) && false !== strpos( $html, '?aun_code=AUN1111' ), 'colour model: Choose colour = product page carrying the code' );
$codes = get_option( AUN_Sale_Page::OPT_CODES );
ok( isset( $codes['AUN1111'] ) && $codes['AUN1111'][0] > 0, 'the code is registered for Buy-now links, with its window' );

echo "\n=== 3. Before and after ===\n";
$before = do_shortcode( str_replace( array( $start, $end ), array( ( new DateTime( '+1 day', $tz ) )->format( 'Y-m-d H:i' ), ( new DateTime( '+3 days', $tz ) )->format( 'Y-m-d H:i' ) ), $sc ) );
ok( false !== strpos( $before, 'data-state="before"' ) && false !== strpos( $before, '>Starts in<' ), 'before the start: "Starts in" countdown' );
ok( 0 === preg_match( '/class="aunsale-buy"[^>]*href="[^"]*add-to-cart/', $before ), '  …and Buy buttons do not add with the code yet' );
$after = do_shortcode( str_replace( array( $start, $end ), array( ( new DateTime( '-3 days', $tz ) )->format( 'Y-m-d H:i' ), ( new DateTime( '-1 day', $tz ) )->format( 'Y-m-d H:i' ) ), $sc ) );
ok( false !== strpos( $after, 'data-state="ended"' ) && false !== strpos( $after, 'This offer has ended' ), 'after the end: "This offer has ended"' );
update_option( AUN_Sale_Page::OPT_CODES, array( 'AUN1111' => array( time() - 86400, time() + 86400 * 2 ) ) ); // back to live for section 5

echo "\n=== 4. Bangla ===\n";
$_SERVER['REQUEST_URI'] = '/bn/11-11-sale/';
$bnh = do_shortcode( $sc );
ok( false !== strpos( $bnh, 'সব AUN প্রজেক্টরে <em>১০% ছাড়</em>' ), 'headline in Bangla with Bangla digits' );
ok( false !== strpos( $bnh, 'এখনই কিনুন' ) && false !== strpos( $bnh, 'রং বেছে নিন' ), 'buttons in Bangla' );
$_SERVER['REQUEST_URI'] = '/11-11-sale/';

echo "\n=== 5. Admin warnings ===\n";
wp_set_current_user( 1 );
$c2 = new WC_Coupon( 'AUN1111' ); $c2->set_date_expires( ( new DateTime( '+1 day', $tz ) )->getTimestamp() ); $c2->save();
$adm = do_shortcode( $sc );
ok( false !== strpos( $adm, 'Only admins see this' ) && false !== strpos( $adm, 'before the campaign ends' ), 'coupon expiring before the campaign ends is flagged to admins' );
$nc = do_shortcode( str_replace( 'AUN1111', 'NOSUCH99', $sc ) );
ok( false !== strpos( $nc, 'does not exist yet' ), 'a coupon that was never created is flagged to admins' );
wp_set_current_user( 0 );
ok( false === strpos( do_shortcode( $sc ), 'Only admins see this' ), 'visitors never see the admin box' );
$c2->set_date_expires( '2026-11-14 23:59:59' ); $c2->save();

echo "\n=== 6. Only registered codes, only in their window ===\n";
$u = new ReflectionMethod( 'AUN_Sale_Page', 'usable' ); $u->setAccessible( true );
ok( 'AUN1111' === $u->invoke( null, 'aun1111' ), 'the campaign code is usable now (case-insensitive)' );
ok( '' === $u->invoke( null, 'STAFF50' ), 'any other code in a link is ignored' );
update_option( AUN_Sale_Page::OPT_CODES, array( 'AUN1111' => array( time() - 3 * 86400, time() - 86400 ) ) );
ok( '' === $u->invoke( null, 'AUN1111' ), 'after the campaign the link no longer applies it' );

echo "\n=== 7. Markup safety ===\n";
$js = preg_match( '/<script[^>]*>(.*?)<\/script>/s', $html, $jm ) ? $jm[1] : '';
ok( false !== strpos( $js, 'aunsale' ) && in_array( 'aunsale', apply_filters( 'rocket_delay_js_exclusions', array() ), true ), 'script is excluded from WP Rocket Delay JS (marker inside)' );
ok( false !== strpos( $js, 'isRocket:true' ), 'Copy listener cannot be parked by WP Rocket' );
ok( substr_count( $js, '{' ) === substr_count( $js, '}' ) && substr_count( $js, '(' ) === substr_count( $js, ')' ), 'script braces and parentheses balance' );
ok( 1 === substr_count( $html . do_shortcode( $sc ), 'id="aunsale-css"' ), 'CSS printed once even with the shortcode twice' );
ok( strpos( $html, '<script' ) > strpos( $html, 'class="aunsale"' ), 'the script comes AFTER the markup it drives (before it, nothing ever started)' );

file_put_contents( getenv( 'TEMP' ) . '/aunsale-preview.html', $html );
echo "\nids: A45=$A45 A32=$A32 A005=$A005\n";
printf( "\n%d passed, %d failed\n", $GLOBALS['g_pass'], $GLOBALS['g_fail'] );
exit( $GLOBALS['g_fail'] ? 1 : 0 );

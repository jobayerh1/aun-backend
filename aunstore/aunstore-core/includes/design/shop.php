<?php
/**
 * Designed shop & category pages (Flatsome + WooCommerce product archives), in the homepage's design language:
 *   · no sidebar (the store sells six projectors; Flatsome's empty "Shop Sidebar" placeholder showed to visitors);
 *   · a dark hero instead of Flatsome's plain blue title bar: breadcrumb, a real H1, a line of copy, category pills
 *     with counts, result count + sorting;
 *   · product cards: the studio picture on a dark stage that turns to the back on hover, the model name big,
 *     "Best for" + three key figures instead of the long spec list, a clean price and buttons.
 * Everything is limited to the shop and product-category/tag archives (body class .aunx-shop).
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function aunstore_is_shop_archive() {
	return function_exists( 'is_shop' ) && ( is_shop() || is_product_category() || is_product_tag() );
}

/** Copy for the catalogue hero, by category slug. */
function aunstore_shop_copy( $slug ) {
	$copy = array(
		'projectors'             => array( 'Smart projectors', 'for every room', 'Full HD and HD Android projectors with a 1-year warranty and replacement parts shipped to your door, worldwide.' ),
		'home-theater-projector' => array( 'Home theater', 'projectors', 'Big, bright pictures for movie nights, sport and gaming &mdash; Android TV and the apps you use, built in.' ),
		'office-projector'       => array( 'Office &amp; classroom', 'projectors', 'Crisp, bright pictures for meetings and lessons. Cast from a laptop or phone, or plug in with HDMI.' ),
		'mini-projector'         => array( 'Portable &amp; mini', 'projectors', 'Light enough for travel, bedrooms and the backyard &mdash; with smart apps on board.' ),
	);
	return $copy[ $slug ] ?? null;
}

// No sidebar on the catalogue (Flatsome option "category_sidebar").
add_filter( 'theme_mod_category_sidebar', function () {
	return 'none';
} );

// No short description in the catalogue grid (Flatsome option "short_description_in_grid"): the card shows
// "Best for" and three key figures instead of the long spec list.
add_filter( 'theme_mod_short_description_in_grid', function ( $v ) {
	return aunstore_is_shop_archive() ? 0 : $v;
} );

add_action( 'wp', function () {
	if ( ! aunstore_is_shop_archive() ) return;
	add_filter( 'body_class', function ( $c ) {
		$c[] = 'aunx-shop';
		return $c;
	} );
	// Our hero goes in before Flatsome's title bar; the CSS hides that bar when our hero is there.
	add_action( 'flatsome_after_header', 'aunstore_shop_hero', 5 );
	add_action( 'woocommerce_shop_loop_item_title', 'aunstore_shop_card_model', 1 );
	add_action( 'woocommerce_shop_loop_item_title', 'aunstore_shop_card_facts', 20 );
	add_filter( 'woocommerce_product_get_image', 'aunstore_shop_card_image', 10, 2 );
} );

add_action( 'wp_head', function () {
	if ( aunstore_is_shop_archive() ) {
		echo '<style id="aunx-shop-css" data-no-optimize="1" data-no-minify="1">' . aunstore_ui_base_css() . aunstore_shop_css() . "</style>\n";
	}
}, 21 );

/** The catalogue hero. */
function aunstore_shop_hero() {
	$term  = is_product_taxonomy() ? get_queried_object() : null;
	$slug  = $term && ! is_wp_error( $term ) ? $term->slug : 'shop';
	$copy  = aunstore_shop_copy( $slug );
	$title = $copy ? $copy[0] : ( $term ? esc_html( $term->name ) : 'Shop' );
	$acc   = $copy ? $copy[1] : ( $term ? '' : 'AUN projectors' );
	$sub   = $copy ? $copy[2] : ( $term && $term->description ? wp_kses_post( $term->description ) : aunstore_shop_copy( 'projectors' )[2] );

	$pills = '';
	$base  = get_term_by( 'slug', 'projectors', 'product_cat' );
	foreach ( array( 'projectors' => 'All projectors', 'home-theater-projector' => 'Home theater', 'office-projector' => 'Office &amp; classroom', 'mini-projector' => 'Portable &amp; mini' ) as $s => $label ) {
		$t = get_term_by( 'slug', $s, 'product_cat' );
		if ( ! $t || ! $t->count ) continue;
		$on     = $s === $slug || ( 'shop' === $slug && 'projectors' === $s );
		$pills .= '<a class="aunp-pillnav' . ( $on ? ' is-on' : '' ) . '" href="' . esc_url( get_term_link( $t ) ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . $label . ' <span>' . (int) $t->count . '</span></a>';
	}

	ob_start();
	if ( function_exists( 'wc_setup_loop' ) ) wc_setup_loop(); // the hero runs before WooCommerce sets up the loop
	if ( function_exists( 'woocommerce_result_count' ) ) woocommerce_result_count();
	if ( function_exists( 'woocommerce_catalog_ordering' ) ) woocommerce_catalog_ordering();
	$tools = ob_get_clean();

	$crumb = '<a href="' . esc_url( home_url( '/' ) ) . '">Home</a>';
	if ( $term && $base && $term->term_id !== $base->term_id ) $crumb .= ' <i>/</i> <a href="' . esc_url( get_term_link( $base ) ) . '">Projectors</a>';
	$crumb .= ' <i>/</i> <span>' . esc_html( $term ? $term->name : 'Shop' ) . '</span>';

	echo '<section class="aunx aunx-sec aunp-shophero"><div class="aunx-wrap">'
		. '<nav class="aunp-crumb" aria-label="Breadcrumb">' . $crumb . '</nav>'
		. '<h1>' . $title . ( $acc ? ' <em>' . $acc . '</em>' : '' ) . '</h1>'
		. '<p class="aunp-shophero-sub">' . $sub . '</p>'
		. '<div class="aunp-shophero-bar">' . ( $pills ? '<nav class="aunp-pills" aria-label="Projector types">' . $pills . '</nav>' : '' ) . '<div class="aunp-shoptools">' . $tools . '</div></div>'
		. '</div></section>';
}

/** Model name, big, above the full product name. */
function aunstore_shop_card_model() {
	global $product;
	if ( ! $product ) return;
	$h = aunstore_product_highlights( $product );
	echo '<p class="aunx-card-model">' . esc_html( $h['short'] ) . '</p>';
}

/** "Best for" and three key figures, instead of the long spec list. */
function aunstore_shop_card_facts() {
	global $product;
	if ( ! $product ) return;
	$h     = aunstore_product_highlights( $product );
	$chips = array_filter( array(
		$h['lumens'] ? $h['lumens'] . ' ANSI lm' : '',
		$h['resolution'],
		$h['max_screen'] ? 'Up to ' . $h['max_screen'] . '&Prime;' : '',
	) );
	echo ( $h['best_for'] ? '<p class="aunx-card-best"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> ' . esc_html( $h['best_for'] ) . '</p>' : '' )
		. ( $chips ? '<ul class="aunx-card-chips"><li>' . implode( '</li><li>', $chips ) . '</li></ul>' : '' );
}

/**
 * The card picture: the studio front view on a dark stage, turning to the back view on hover.
 * Only in the catalogue loop, and only for models that have studio views.
 */
function aunstore_shop_card_image( $html, $product ) {
	// only the catalogue grid itself — not the mini-cart in the header or anything after the loop
	if ( ! did_action( 'woocommerce_before_shop_loop' ) || did_action( 'woocommerce_after_shop_loop' ) ) return $html;
	return aunstore_shop_card_stage( $product ) ?: $html;
}

function aunstore_shop_card_stage( $product ) {
	$views = aunstore_device_views( (string) get_post_meta( $product->get_id(), '_aunstore_package', true ) );
	if ( empty( $views['Front'] ) ) return '';
	$alt = esc_attr( $product->get_name() );
	return '<span class="aunx-card-stage">'
		. '<img class="aunx-card-front" src="' . esc_url( $views['Front'] ) . '" alt="' . $alt . '" width="1200" height="900" decoding="async">'
		. ( ! empty( $views['Back'] ) ? '<img class="aunx-card-back" src="' . esc_url( $views['Back'] ) . '" alt="" aria-hidden="true" width="1200" height="900" loading="lazy" decoding="async">' : '' )
		. '</span>';
}

function aunstore_shop_css() {
	return <<<'CSS'
/* ── catalogue hero (replaces Flatsome's title bar) ───────────────── */
.aunp-shophero~.shop-page-title,.aunp-shophero~.page-title.shop-page-title{display:none!important}
.aunp-shophero{background:radial-gradient(760px 420px at 85% 20%,rgba(1,136,254,.24),transparent 62%),radial-gradient(700px 420px at 0% 120%,rgba(0,198,255,.12),transparent 60%),linear-gradient(180deg,#040814,#0a1224 70%,#0b1426);color:var(--txt);padding:clamp(124px,15vh,160px) 0 34px}
.aunp-crumb{font-size:13px;font-weight:600;color:#8ea3c0}
.aunp-crumb a{color:#b9cbe3}
.aunp-crumb a:hover{color:#fff}
.aunp-crumb i{font-style:normal;margin:0 6px;opacity:.5}
.aunp-crumb span{color:#fff}
.aunp-shophero h1{font-size:clamp(34px,4.6vw,58px);color:#fff;letter-spacing:-.035em;line-height:1.04;margin:16px 0 14px}
.aunp-shophero h1 em{font-style:normal;background:linear-gradient(100deg,#4da8ff,#00e0ff 55%,#a9deff);-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;color:transparent}
.aunp-shophero-sub{max-width:640px;font-size:17px;line-height:1.65;color:#b3c4db}
.aunp-shophero-bar{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-top:30px;padding-top:22px;border-top:1px solid rgba(255,255,255,.1)}
.aunp-pills{display:flex;flex-wrap:wrap;gap:8px}
.aunx .aunp-pillnav{display:inline-flex;align-items:center;gap:8px;padding:9px 15px;border-radius:999px;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.14);color:#cfe0f5;font-size:14px;font-weight:700;transition:background .2s ease,color .2s ease}
.aunx .aunp-pillnav span{display:inline-grid;place-items:center;min-width:22px;height:22px;padding:0 6px;border-radius:999px;background:rgba(255,255,255,.12);font-size:12px}
.aunx .aunp-pillnav:hover{background:rgba(255,255,255,.14);color:#fff}
.aunx .aunp-pillnav.is-on{background:#fff;border-color:#fff;color:#0b1426}
.aunx .aunp-pillnav.is-on span{background:#0b1426;color:#fff}
.aunp-shoptools{display:flex;align-items:center;gap:14px}
.aunx .aunp-shoptools .woocommerce-result-count{margin:0;font-size:13.5px;color:#8ea3c0}
.aunx .aunp-shoptools .woocommerce-ordering{margin:0}
.aunx .aunp-shoptools select{height:40px;margin:0;padding:0 36px 0 14px;border-radius:12px;border:1px solid rgba(255,255,255,.18);background-color:rgba(255,255,255,.08);color:#fff;font-size:14px;font-weight:600;box-shadow:none}
.aunx .aunp-shoptools select option{color:#0b1426}

/* ── layout: no sidebar, cards breathe ────────────────────────────── */
.aunx-shop .category-page-row{padding-top:44px;padding-bottom:30px}
.aunx-shop .category-page-row>.col.large-3,.aunx-shop .category-filtering{display:none!important}
.aunx-shop .category-page-row>.col.large-9{max-width:100%!important;flex-basis:100%!important}
.aunx-shop .products.row{row-gap:8px}

/* ── product cards ────────────────────────────────────────────────── */
.aunx-shop .product-small.col>.col-inner{display:flex;flex-direction:column;height:100%;border-radius:24px;background:#fff;border:1px solid #e3eaf3;box-shadow:0 1px 2px rgba(15,23,42,.04)!important;overflow:hidden;transition:transform .3s ease,box-shadow .3s ease,border-color .3s ease}
.aunx-shop .product-small.col>.col-inner:hover{transform:translateY(-5px);box-shadow:0 26px 52px rgba(15,35,68,.12)!important;border-color:#bfdcfb}
.aunx-shop .product-small .box{background:none!important}
.aunx-shop .product-small .box-image{border-radius:0;background:radial-gradient(circle at 50% 58%,#1d4a86 0,#10264a 42%,#0a1428 80%);overflow:hidden}
.aunx-shop .product-small .back-image,.aunx-shop .product-small .grid-tools,.aunx-shop .new-bubble-auto{display:none!important}
.aunx-shop .badge-container .badge:has(.new-bubble-auto){display:none!important}
.aunx-card-stage{position:relative;display:block;aspect-ratio:4/3;perspective:1400px}
.aunx-card-stage::before{content:"";position:absolute;left:18%;right:18%;top:78%;height:10%;border-radius:50%;background:radial-gradient(ellipse,rgba(0,0,0,.6),transparent 70%);filter:blur(7px)}
.aunx-card-stage img{position:absolute;inset:0;width:100%!important;height:100%!important;max-width:none;object-fit:contain;transform-origin:50% 84%;backface-visibility:hidden;transition:opacity .45s ease,transform .7s cubic-bezier(.2,.8,.2,1)}
.aunx-card-back{opacity:0;transform:rotateY(-30deg) translateX(9%) scale(.95)}
@media (hover:hover){
	.product-small:hover .aunx-card-front{opacity:0;transform:rotateY(30deg) translateX(-9%) scale(.95)}
	.product-small:hover .aunx-card-back{opacity:1;transform:none;transition-delay:.12s}
}
.aunx-shop .badge-container{margin:14px 0 0 14px}
.aunx-shop .badge-container .badge{width:auto;height:auto;margin:0}
.aunx-shop .badge-inner.on-sale{width:auto;height:auto;padding:6px 11px;border-radius:999px!important;background:linear-gradient(135deg,#ff4d4f,#ff7a45)!important;font-size:12.5px;font-weight:800;letter-spacing:.02em;line-height:1;box-shadow:0 8px 18px rgba(255,77,79,.35)}
.aunx-shop .product-small .box-text{display:flex;flex-direction:column;flex:1;padding:20px 22px 22px!important;text-align:left}
.aunx-shop .product-small .product-cat,.aunx-shop .product-small .box-excerpt{display:none!important}
/* the excerpt's own <p>/<ul> fall out of p.box-excerpt (a <p> can't hold them), so hide its siblings too */
.aunx-shop .box-text-products>.box-excerpt~p,.aunx-shop .box-text-products>.box-excerpt~ul{display:none!important}
.aunx-card-model{margin:0 0 2px!important;font-size:24px;font-weight:800;letter-spacing:-.02em;line-height:1.15;color:#0b1426}
.aunx-shop .product-small .name.product-title{margin:0 0 12px;font-size:13.5px;line-height:1.45;color:#5b6b82;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.aunx-shop .product-small .name.product-title a{color:inherit}
.aunx-card-best{display:flex;gap:7px;align-items:flex-start;margin:0 0 12px!important;font-size:14px;font-weight:700;line-height:1.45;color:#0166c8}
.aunx-card-best i{margin-top:3px;font-size:13px}
.aunx-card-chips{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 4px!important;padding:0!important;list-style:none!important}
.aunx-card-chips li{margin:0!important;padding:4px 9px;border-radius:999px;background:#f4f7fb;border:1px solid #e3eaf3;font-size:12px;font-weight:700;color:#334155;white-space:nowrap}
.aunx-shop .product-small .price-wrapper{margin-top:auto;padding-top:16px}
.aunx-shop .product-small .price{display:flex;align-items:baseline;gap:8px;flex-wrap:wrap;margin:0}
.aunx-shop .product-small .price ins{order:1;text-decoration:none}
.aunx-shop .product-small .price ins .amount{font-size:26px;font-weight:800;letter-spacing:-.02em;color:#0b1426}
.aunx-shop .product-small .price del{order:2;opacity:1}
.aunx-shop .product-small .price del .amount{font-size:14.5px;font-weight:600;color:#94a3b8}
.aunx-shop .product-small .price>.amount{font-size:26px;font-weight:800;color:#0b1426}
.aunx-shop .product-small .add-to-cart-button{margin-top:14px}
.aunx-shop .product-small .add-to-cart-button .button{width:100%;margin:0;padding:12px 16px;border-radius:14px;background:linear-gradient(135deg,#0188fe,#00c6ff)!important;border:0;color:#fff;font-size:14.5px;font-weight:700;letter-spacing:.01em;text-transform:none;line-height:1.2;box-shadow:0 10px 22px rgba(1,136,254,.28)}
.aunx-shop .product-small .add-to-cart-button .button:hover{box-shadow:0 14px 28px rgba(1,136,254,.4)}
.aunx-shop .product-small .aun-compare--shop{margin:10px 22px 20px!important;width:auto;border-radius:12px;border-color:#e3eaf3;background:#fff!important;color:#475569!important;font-size:13.5px!important}

/* ── phones: one big card per row ─────────────────────────────────── */
@media (max-width:849px){
	.aunp-shophero{padding:108px 0 26px}
	.aunp-shophero-bar{flex-direction:column;align-items:stretch}
	.aunp-pills{flex-wrap:nowrap;overflow-x:auto;margin:0 -24px;padding:0 24px 4px;scrollbar-width:none}
	.aunp-pills::-webkit-scrollbar{display:none}
	.aunx .aunp-pillnav{flex:0 0 auto}
	.aunp-shoptools{justify-content:space-between}
}
@media (max-width:549px){
	.aunp-pills{margin:0 -18px;padding:0 18px 4px}
	.aunx-shop .products.small-columns-2>.col{max-width:100%!important;flex-basis:100%!important}
	.aunx-card-model{font-size:22px}
}
CSS;
}

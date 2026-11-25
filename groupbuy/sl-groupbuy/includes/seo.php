<?php
/**
 * Titles, descriptions, canonical + hreflang (en / bn / x-default), Open Graph
 * and structured data — written by us because our pages bypass the theme.
 */
defined( 'ABSPATH' ) || exit;

/** [title, description, image, canonical-en, canonical-bn] for the current page. */
function slgb_meta() {
	$route = slgb_current_route();
	$site  = slgb_tt( 'site.name' );
	$desc  = slgb_tt( 'meta.home' );
	$img   = SLGB_URL . 'assets/img/og-card.png';
	$title = $site . ' — ' . slgb_tt( 'site.tag' );
	$en    = slgb_url( 'home', '', 'en' );

	if ( 'deal' === $route ) {
		$d = slgb_deal( get_queried_object_id() );
		if ( $d ) {
			$GLOBALS['slgb_ctx'] = $d;
			$title = slgb_deal_title( $d ) . ' — ' . slgb_tt( 'd.group' ) . ' ' . slgb_tk( $d['price'] ) . ' | ' . $site;
			$desc  = slgb_tt( 'meta.deal', array( 'tk' => slgb_tk( $d['price'] ), 'mkt' => slgb_tk( $d['mkt'] ), 'g' => slgb_num( $d['goal'] ), 'date' => $d['ends'] ? slgb_date( $d['ends'] ) : '—' ) );
			$img   = $d['img'] ? $d['img'] : $img;
			$en    = slgb_url( 'deal', $d['id'], 'en' );
		}
	} elseif ( in_array( $route, array( 'terms', 'refund', 'warranty', 'delivery', 'privacy' ), true ) ) {
		$p     = slgb_policy( $route );
		$title = $p['t'] . ' | ' . $site;
		$desc  = wp_strip_all_tags( $p['lead'] );
		$en    = slgb_url( $route, '', 'en' );
	} elseif ( in_array( $route, array( 'deals', 'account', 'requests', 'track', 'orders' ), true ) ) {
		$k     = array( 'deals' => 'title.deals', 'account' => 'acct.me', 'requests' => 'title.req', 'track' => 'title.track', 'orders' => 'acct.me' );
		$title = slgb_tt( $k[ $route ] ) . ' | ' . $site;
		$desc  = slgb_tt( 'requests' === $route ? 'r.p' : ( 'track' === $route ? 'trk.p' : ( 'deals' === $route ? 'all.p' : 'meta.home' ) ) );
		$en    = slgb_url( $route, '', 'en' );
	} elseif ( '404' === $route || 'order' === $route ) {
		$title = ( '404' === $route ? slgb_tt( 'nf.h' ) : slgb_tt( 'o.view' ) ) . ' | ' . $site;
		$en    = '';
	}
	return array( $title, mb_substr( $desc, 0, 300 ), $img, $en, $en ? slgb_bn_url( $en ) : '' );
}

function slgb_head_tags() {
	list( $title, $desc, $img, $en, $bn ) = slgb_meta();
	$lang  = slgb_lang();
	$route = slgb_current_route();
	$out   = '<title>' . esc_html( $title ) . '</title>' . "\n";
	$out  .= '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
	if ( in_array( $route, array( 'account', 'orders', 'order', '404' ), true ) ) {
		$out .= '<meta name="robots" content="noindex,nofollow">' . "\n";
	}
	if ( $en ) {
		$self = 'bn' === $lang ? $bn : $en;
		$out .= '<link rel="canonical" href="' . esc_url( $self ) . '">' . "\n";
		$out .= '<link rel="alternate" hreflang="en" href="' . esc_url( $en ) . '">' . "\n";
		$out .= '<link rel="alternate" hreflang="bn" href="' . esc_url( $bn ) . '">' . "\n";
		$out .= '<link rel="alternate" hreflang="x-default" href="' . esc_url( $en ) . '">' . "\n";
		$out .= '<meta property="og:url" content="' . esc_url( $self ) . '">' . "\n";
	}
	$out .= '<meta property="og:type" content="' . ( 'deal' === $route ? 'product' : 'website' ) . '">' . "\n";
	$out .= '<meta property="og:site_name" content="' . esc_attr( slgb_tt( 'site.name' ) ) . '">' . "\n";
	$out .= '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";
	$out .= '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
	$out .= '<meta property="og:image" content="' . esc_url( $img ) . '">' . "\n";
	$out .= '<meta property="og:locale" content="' . ( 'bn' === $lang ? 'bn_BD' : 'en_US' ) . '">' . "\n";
	$out .= '<meta name="twitter:card" content="summary_large_image">' . "\n";
	$out .= '<meta name="theme-color" content="#14514F">' . "\n";

	$ld = array(
		'@context' => 'https://schema.org',
		'@type'    => 'Organization',
		'name'     => 'Smart Living Bangladesh',
		'url'      => slgb_url( 'home', '', 'en' ),
		'logo'     => SLGB_URL . 'assets/img/sl-logo-dark.webp',
	);
	if ( 'deal' === $route ) {
		$d = slgb_deal( get_queried_object_id() );
		if ( $d ) {
			$ld = array(
				'@context'    => 'https://schema.org',
				'@type'       => 'Product',
				'name'        => slgb_deal_title( $d ),
				'description' => $desc,
				'image'       => $img,
				'brand'       => array( '@type' => 'Brand', 'name' => 'Smart Living Group Buy' ),
				'offers'      => array(
					'@type'           => 'Offer',
					'priceCurrency'   => 'BDT',
					'price'           => (string) round( $d['price'] ),
					'availability'    => slgb_deal_open( $d ) ? 'https://schema.org/PreOrder' : 'https://schema.org/SoldOut',
					'url'             => $en ? ( 'bn' === $lang ? $bn : $en ) : '',
					'priceValidUntil' => $d['ends'] ? gmdate( 'Y-m-d', $d['ends'] ) : null,
					'seller'          => array( '@type' => 'Organization', 'name' => 'Smart Living Bangladesh' ),
				),
			);
		}
	}
	$out .= '<script type="application/ld+json">' . wp_json_encode( $ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
	return $out;
}

/** Our canvas prints its own <title>; stop WordPress printing a second. */
add_action( 'wp', function () {
	if ( slgb_current_route() ) {
		remove_action( 'wp_head', '_wp_render_title_tag', 1 );
		remove_action( 'wp_head', 'rel_canonical' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head' );
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wp_generator' );
	}
} );

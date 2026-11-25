<?php
/**
 * URLs. English at /, Bangla at /bn/ — every page has both.
 *
 *   /  /bn/                         home
 *   /deal/{slug}/  /bn/deal/{slug}/ a deal (WooCommerce product)
 *   /requests/ /track/ /orders/ /terms/ /refund/ /warranty/ /delivery/ /privacy/  (+ /bn/…)
 *   /o/{id}/{key}/ (+ pay/)         one order from an SMS link, no sign-in needed
 *
 * Payment callbacks and AJAX stay language-neutral. Shop, cart, checkout and
 * my-account are sent to our own pages so nobody lands on a theme page.
 */
defined( 'ABSPATH' ) || exit;

add_filter( 'query_vars', function ( $v ) {
	return array_merge( $v, array( 'slgb_route', 'slgb_lang', 'slgb_oid', 'slgb_okey', 'slgb_pay', 'slgb_bare' ) );
} );

add_action( 'init', function () {
	$r = implode( '|', slgb_routes() );
	add_rewrite_rule( '^bn/?$', 'index.php?slgb_route=home&slgb_lang=bn', 'top' );
	add_rewrite_rule( '^(bn/)?(' . $r . ')/?$', 'index.php?slgb_route=$matches[2]&slgb_lang=$matches[1]', 'top' );
	add_rewrite_rule( '^(bn/)?o/([0-9]+)/([a-z0-9]+)(/pay)?/?$', 'index.php?slgb_route=order&slgb_lang=$matches[1]&slgb_oid=$matches[2]&slgb_okey=$matches[3]&slgb_pay=$matches[4]', 'top' );
	$base = trim( (string) ( ( slgb_arr( get_option( 'woocommerce_permalinks' ) ) + array( 'product_base' => 'deal' ) )['product_base'] ), '/' );
	$base = $base ? $base : 'product';
	add_rewrite_rule( '^bn/' . preg_quote( $base, '#' ) . '/([^/]+)/?$', 'index.php?product=$matches[1]&slgb_lang=bn', 'top' );
	add_rewrite_rule( '^(bn/)?' . preg_quote( $base, '#' ) . '/?$', 'index.php?slgb_route=deals&slgb_lang=$matches[1]&slgb_bare=1', 'top' );
	add_rewrite_rule( '^bn/(.+)$', 'index.php?slgb_route=404&slgb_lang=bn', 'bottom' );
}, 5 );

/** /bn/… must never be "corrected" back to the English URL. */
add_filter( 'redirect_canonical', function ( $redirect ) {
	return ( get_query_var( 'slgb_lang' ) || get_query_var( 'slgb_route' ) ) ? false : $redirect;
} );

/** Which of our pages is this request? '' when it isn't one. */
function slgb_current_route() {
	static $r = null;
	if ( null !== $r ) {
		return $r;
	}
	$q = get_query_var( 'slgb_route' );
	if ( $q ) {
		$r = $q;
	} elseif ( is_front_page() || is_home() ) {
		$r = 'home';
	} elseif ( is_singular( 'product' ) && slgb_is_deal( get_queried_object_id() ) ) {
		$r = 'deal';
	} elseif ( is_404() ) {
		$r = '404';
	} else {
		$r = '';
	}
	return $r;
}

add_action( 'template_redirect', function () {
	if ( is_admin() ) {
		return;
	}
	$lang = slgb_lang();

	// WooCommerce's own shop pages lead nowhere here.
	if ( function_exists( 'is_shop' ) && ( is_shop() || is_cart() || is_checkout() || is_product_category() || is_product_tag() ) ) {
		wp_safe_redirect( slgb_url( 'home', '', $lang, is_product_category() ? 'live' : '' ), 302 );
		exit;
	}
	if ( function_exists( 'is_account_page' ) && is_account_page() ) {
		wp_safe_redirect( slgb_url( 'account', '', $lang ), 302 );
		exit;
	}
	// A product that is not a deal (or a draft deal for visitors) is not shown.
	if ( is_singular( 'product' ) && ! slgb_is_deal( get_queried_object_id() ) ) {
		wp_safe_redirect( slgb_url( 'home', '', $lang ), 302 );
		exit;
	}

	$route = slgb_current_route();
	if ( get_query_var( 'slgb_bare' ) ) {
		wp_safe_redirect( slgb_url( 'deals', '', $lang ), 301 );
		exit;
	}
	if ( in_array( $route, array( 'account', 'orders', 'order' ), true ) ) {
		slgb_nocache();
	}
	if ( 'order' === $route && get_query_var( 'slgb_pay' ) ) {
		slgb_pay_from_link();
	}
	if ( '404' === $route || ( 'order' === $route && ! slgb_order_by_link( get_query_var( 'slgb_oid' ), get_query_var( 'slgb_okey' ) ) ) ) {
		status_header( 404 );
	}
}, 5 );

/** /o/{id}/{key}/pay/ — straight to SSLCommerz for whatever is due. */
function slgb_pay_from_link() {
	$order = slgb_order_by_link( get_query_var( 'slgb_oid' ), get_query_var( 'slgb_okey' ) );
	if ( ! $order ) {
		return;
	}
	$due = slgb_o_due( $order );
	if ( $due <= 0 ) {
		wp_safe_redirect( slgb_order_link( $order, slgb_lang() ) );
		exit;
	}
	$kind = $order->has_status( 'pending' ) ? $order->get_meta( '_slgb_mode' ) : 'bal';
	$url  = slgb_ssl_session( $order, $due, $kind );
	if ( is_wp_error( $url ) ) {
		wp_safe_redirect( add_query_arg( 'payerr', $url->get_error_code(), slgb_order_link( $order, slgb_lang() ) ) );
		exit;
	}
	wp_redirect( $url ); // phpcs:ignore -- external payment host
	exit;
}

/** Our routes render through one canvas template — no theme involved. */
add_filter( 'template_include', function ( $tpl ) {
	// '' means something already printed the page — WooCommerce's "Coming soon" mode does.
	if ( is_admin() || is_feed() || is_embed() || '' === $tpl ) {
		return $tpl;
	}
	return slgb_current_route() ? SLGB_DIR . 'templates/canvas.php' : $tpl;
}, 99 );

/** Theme styles and scripts are not loaded on our pages. */
add_action( 'wp_enqueue_scripts', 'slgb_strip_theme', 9999 );
add_action( 'wp_print_styles', 'slgb_strip_theme', 0 );
function slgb_strip_theme() {
	if ( ! slgb_current_route() ) {
		return;
	}
	global $wp_styles, $wp_scripts;
	$theme = get_theme_root_uri();
	foreach ( array( $wp_styles, $wp_scripts ) as $reg ) {
		if ( ! $reg ) {
			continue;
		}
		foreach ( (array) $reg->queue as $h ) {
			$src = isset( $reg->registered[ $h ] ) ? (string) $reg->registered[ $h ]->src : '';
			if ( ( $src && 0 === strpos( $src, $theme ) ) || 0 === strpos( $h, 'wc-' ) || 0 === strpos( $h, 'woocommerce' ) || in_array( $h, array( 'sourcebuster-js', 'global-styles', 'wp-block-library', 'classic-theme-styles', 'core-block-supports' ), true ) ) {
				$reg->dequeue( $h );
			}
		}
	}
}
add_action( 'wp_enqueue_scripts', function () {
	if ( ! slgb_current_route() ) {
		return;
	}
	wp_enqueue_style( 'slgb', SLGB_URL . 'assets/gb.css', array(), SLGB_VER );
	wp_enqueue_script( 'slgb', SLGB_URL . 'assets/gb.js', array(), SLGB_VER, true );
	wp_localize_script( 'slgb', 'SLGB', slgb_js_config() );
}, 20 );
// Block-theme global styles and the emoji script add weight we don't use.
add_action( 'wp', function () {
	if ( slgb_current_route() ) {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
		remove_action( 'wp_body_open', 'wp_global_styles_render_svg_filters' );
		remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
	}
} );

/** Everything the browser script needs; nothing user-specific (pages are cached). */
function slgb_js_config() {
	$lang = slgb_lang();
	$keys = array();
	foreach ( slgb_strings()['en'] as $k => $v ) {
		if ( preg_match( '/^(s\.|err\.|d\.|card\.|t\.|r\.|up\.|o\.|cancel\.|stage\.|live\.joined|req\.|acct\.|sim\.|sl\.|acc\.|rp\.)/', $k ) ) {
			$keys[ $k ] = slgb_t( $k, array( 'pct' => '{pct}', 'bdays' => '{bdays}' ), $lang );
		}
	}
	$dist = array();
	foreach ( slgb_districts() as $en => $bn ) {
		$dist[] = array( $en, 'bn' === $lang ? $bn : $en );
	}
	return array(
		'ajax'      => admin_url( 'admin-ajax.php' ),
		'lang'      => $lang,
		'T'         => $keys,
		'districts' => $dist,
		'urls'      => array(
			'orders'   => slgb_url( 'account', '', $lang ),
			'requests' => slgb_url( 'requests', '', $lang ),
			'home'     => slgb_url( 'home', '', $lang ),
		),
		'pickup'    => (bool) slgb_opt( 'pickup' ),
		'pickupAt'  => (string) slgb_opt( 'pickup_addr' ),
		'unpaidMin' => (int) slgb_opt( 'unpaid_minutes' ),
	);
}

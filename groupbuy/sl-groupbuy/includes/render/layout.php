<?php
/**
 * Shared pieces: header, footer, mobile tab bar, the deal card and its
 * progress bar. Markup and classes match the approved prototype one-to-one.
 */
defined( 'ABSPATH' ) || exit;

function slgb_render_route( $route ) {
	switch ( $route ) {
		case 'home':
			return slgb_page_home();
		case 'deal':
			return slgb_page_deal( get_queried_object_id() );
		case 'deals':
			return slgb_page_deals();
		case 'requests':
			return slgb_page_requests();
		case 'track':
			return slgb_page_track();
		case 'account':
			return slgb_page_account();
		case 'orders':
			return slgb_page_account( 'orders' );
		case 'order':
			return slgb_page_order_link();
		case 'terms':
		case 'refund':
		case 'warranty':
		case 'delivery':
		case 'privacy':
			return slgb_page_policy( $route );
		default:
			return slgb_page_404();
	}
}

/** URL of this same page in the other language. */
function slgb_switch_url() {
	$route = slgb_current_route();
	$other = 'bn' === slgb_lang() ? 'en' : 'bn';
	if ( 'deal' === $route ) {
		return slgb_url( 'deal', get_queried_object_id(), $other );
	}
	if ( 'order' === $route ) {
		return slgb_url( 'order', get_query_var( 'slgb_oid' ) . '/' . get_query_var( 'slgb_okey' ), $other );
	}
	if ( in_array( $route, slgb_routes(), true ) ) {
		return slgb_url( $route, '', $other );
	}
	return slgb_url( 'home', '', $other );
}

function slgb_r_header( $route ) {
	$nav = array(
		array( 'deals', slgb_url( 'deals' ), 'nav.deals' ),
		array( 'requests', slgb_url( 'requests' ), 'nav.requests' ),
		array( 'how', slgb_url( 'home', '', null, 'how' ), 'nav.how' ),
		array( 'track', slgb_url( 'track' ), 'nav.track' ),
	);
	$h  = '<header class="gb-hdr"><div class="gb-wrap gb-hdr__in">';
	$h .= '<a class="gb-logo" href="' . esc_url( slgb_url( 'home' ) ) . '" aria-label="' . esc_attr( slgb_tt( 'site.name' ) ) . '"><img src="' . esc_url( SLGB_URL . 'assets/img/sl-logo-dark.webp' ) . '" alt="Smart Living" width="380" height="100"><span class="gb-logo__gb">' . ( 'bn' === slgb_lang() ? 'গ্রুপ বাই' : 'Group Buy' ) . '</span></a>';
	$h .= '<nav class="gb-nav" aria-label="Main">';
	foreach ( $nav as $n ) {
		$on = $n[0] === $route || ( 'deals' === $n[0] && 'deal' === $route ) || false;
		$h .= '<a href="' . esc_url( $n[1] ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . esc_html( slgb_tt( $n[2] ) ) . '</a>';
	}
	$h .= '</nav><div class="gb-tools">';
	$h .= '<a class="gb-lang" href="' . esc_url( slgb_switch_url() ) . '" hreflang="' . ( 'bn' === slgb_lang() ? 'en' : 'bn' ) . '" lang="' . ( 'bn' === slgb_lang() ? 'en' : 'bn' ) . '">' . esc_html( slgb_tt( 'lang' ) ) . '</a>';
	$on = in_array( $route, array( 'account', 'orders', 'order' ), true );
	$h .= '<a class="gb-acct' . ( $on ? ' is-on' : '' ) . '" href="' . esc_url( slgb_url( 'account' ) ) . '" id="gb-acct" data-acct aria-label="' . esc_attr( slgb_tt( 'acct.me' ) ) . '"><span class="gb-acct__av" data-acct-av>' . slgb_icon( 'user' ) . '</span><span class="gb-acct__t" data-acct-t>' . esc_html( slgb_tt( 'acct.me' ) ) . '</span></a>';
	$h .= '</div></div></header>';
	return $h;
}

function slgb_r_footer() {
	$link = function ( $url, $icon, $key ) {
		return '<li><a href="' . esc_url( $url ) . '">' . slgb_icon( $icon ) . '<span>' . esc_html( slgb_tt( $key ) ) . '</span></a></li>';
	};
	$f  = '<footer class="gb-ftr" id="gb-ftr"><div class="gb-wrap">';

	// Promise strip
	$f .= '<div class="gb-ftr__trust">';
	foreach ( array( array( 'back', 1 ), array( 'lock', 2 ), array( 'truck', 3 ), array( 'building', 4 ) ) as $t ) {
		$f .= '<div class="gb-ftr__ti"><span class="gb-ftr__ic">' . slgb_icon( $t[0] ) . '</span><div><b>' . esc_html( slgb_tt( 'ftr.t' . $t[1] ) ) . '</b><small>' . esc_html( slgb_tt( 'ftr.t' . $t[1] . 'p' ) ) . '</small></div></div>';
	}
	$f .= '</div>';

	$f .= '<div class="gb-ftr__g"><div class="gb-ftr__brand">';
	$f .= '<img src="' . esc_url( SLGB_URL . 'assets/img/sl-logo-light.webp' ) . '" alt="Smart Living" width="190" height="50" class="gb-ftr__logo">';
	$f .= '<p>' . esc_html( slgb_tt( 'ftr.about' ) ) . '</p>';
	$f .= '<h4>' . esc_html( slgb_tt( 'ftr.ct' ) ) . '</h4>' . slgb_r_contact();
	$f .= '</div>';
	$f .= '<div><h4>' . esc_html( slgb_tt( 'ftr.shop' ) ) . '</h4><ul>' . $link( slgb_url( 'deals' ), 'tag', 'ftr.deals' ) . $link( add_query_arg( 'tab', 'soon', slgb_url( 'deals' ) ), 'bell', 'ftr.soon' ) . $link( slgb_url( 'requests' ), 'chat', 'ftr.req' ) . '</ul></div>';
	$f .= '<div><h4>' . esc_html( slgb_tt( 'ftr.help' ) ) . '</h4><ul>' . $link( slgb_url( 'home', '', null, 'how' ), 'help', 'ftr.how' ) . $link( slgb_url( 'track' ), 'truck', 'ftr.track' ) . $link( slgb_url( 'refund' ), 'back', 'ftr.refund' ) . $link( slgb_url( 'warranty' ), 'shield', 'ftr.warranty' ) . $link( slgb_url( 'delivery' ), 'bag', 'ftr.delivery' ) . '</ul></div>';
	$f .= '<div><h4>' . esc_html( slgb_tt( 'ftr.co' ) ) . '</h4><ul>' . $link( slgb_url( 'terms' ), 'doc', 'ftr.terms' ) . $link( slgb_url( 'privacy' ), 'lock', 'ftr.privacy' ) . $link( 'https://smartliving.com.bd/', 'building', 'ftr.about2' ) . '</ul></div>';
	$f .= '</div>';

	$pay = (string) slgb_opt( 'pay_img' );
	$f  .= '<div class="gb-ftr__b"><span>' . esc_html( slgb_tt( 'ftr.copy' ) ) . '</span>';
	if ( $pay ) {
		$f .= '<span class="gb-ftr__pay"><small>' . esc_html( slgb_tt( 'ftr.pay' ) ) . '</small><img src="' . esc_url( $pay ) . '" alt="bKash, Nagad, Rocket, Visa, Mastercard — SSLCommerz" loading="lazy"></span>';
	}
	$f .= '</div></div></footer>';
	return $f;
}

/**
 * Call / WhatsApp / Email / Facebook as buttons. The WhatsApp number and the
 * email address are never printed: the email is assembled by the script, so it
 * isn't in the page source for spam bots either.
 */
function slgb_r_contact( $cls = '' ) {
	$out  = '';
	$wa   = slgb_phone_intl( slgb_opt( 'whatsapp' ) );
	$wa   = $wa ? $wa : preg_replace( '/\D+/', '', (string) slgb_opt( 'whatsapp' ) );
	$ph   = preg_replace( '/[^\d+]/', '', (string) slgb_opt( 'phone' ) );
	$mail = (string) slgb_opt( 'email' );
	if ( $wa ) {
		$msg  = 'bn' === slgb_lang() ? 'হ্যালো, গ্রুপ বাই সম্পর্কে জানতে চাই।' : 'Hi, I have a question about Smart Living Group Buy.';
		$out .= '<a class="gb-ct gb-ct--wa" href="https://wa.me/' . esc_attr( $wa ) . '?text=' . rawurlencode( $msg ) . '" target="_blank" rel="noopener">' . slgb_icon( 'wa' ) . '<span>' . esc_html( slgb_tt( 'ftr.wa' ) ) . '</span></a>';
	}
	if ( $ph ) {
		$out .= '<a class="gb-ct" href="tel:' . esc_attr( $ph ) . '">' . slgb_icon( 'phone' ) . '<span>' . esc_html( slgb_tt( 'ftr.call' ) ) . '</span></a>';
	}
	if ( is_email( $mail ) ) {
		list( $u, $d ) = explode( '@', $mail, 2 );
		$out          .= '<a class="gb-ct" href="#" data-mu="' . esc_attr( strrev( $u ) ) . '" data-md="' . esc_attr( strrev( $d ) ) . '">' . slgb_icon( 'mail' ) . '<span>' . esc_html( slgb_tt( 'ftr.mail' ) ) . '</span></a>';
	}
	if ( slgb_opt( 'facebook' ) ) {
		$out .= '<a class="gb-ct" href="' . esc_url( slgb_opt( 'facebook' ) ) . '" target="_blank" rel="noopener">' . slgb_icon( 'fb' ) . '<span>Facebook</span></a>';
	}
	return $out ? '<div class="gb-cts ' . esc_attr( $cls ) . '">' . $out . '</div>' : '';
}

function slgb_r_tabbar( $route ) {
	$tabs = array( array( 'deals', 'grid', 'tab.deals' ), array( 'requests', 'chat', 'tab.req' ), array( 'track', 'clock', 'tab.track' ), array( 'account', 'user', 'tab.me' ) );
	$h    = '<nav class="gb-tabbar" aria-label="Main" id="gb-tabbar">';
	foreach ( $tabs as $t ) {
		$on = $t[0] === $route || ( 'deals' === $t[0] && in_array( $route, array( 'deal', 'home' ), true ) ) || ( 'account' === $t[0] && in_array( $route, array( 'orders', 'order' ), true ) );
		$h .= '<a href="' . esc_url( slgb_url( $t[0] ) ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . slgb_icon( $t[1] ) . '<span>' . esc_html( slgb_tt( $t[2] ) ) . '</span></a>';
	}
	return $h . '</nav>';
}

/* ------------------------------------------------------------ deal pieces */

function slgb_r_art( $d, $eager = false, $big = false ) {
	return slgb_art_open( $big ? $d['img'] : $d['img_sm'], $d['ill'], $d['bg'], slgb_deal_title( $d ), $eager );
}

function slgb_r_bar( $d ) {
	$won   = $d['n'] >= $d['goal'];
	$top   = end( $d['tiers'] )[0];
	$scale = $won ? $top : $d['goal'];
	$pct   = $scale > 0 ? min( 100, $d['n'] / $scale * 100 ) : 0;
	$ticks = '';
	if ( $won ) {
		foreach ( $d['tiers'] as $r ) {
			$ticks .= '<i class="gb-bar__tick" style="left:calc(' . round( $r[0] / $top * 100, 2 ) . '% - 1px)"></i>';
		}
	}
	return '<div class="gb-bar' . ( $won ? ' gb-bar--won' : '' ) . '" role="progressbar" aria-valuemin="0" aria-valuemax="' . (int) $d['goal'] . '" aria-valuenow="' . (int) $d['n'] . '"><div class="gb-bar__fill" style="width:' . round( $pct, 2 ) . '%"></div>' . $ticks . '</div>';
}

/** The card's progress block (replaced live by the script). */
function slgb_r_prog( $d ) {
	$won  = $d['n'] >= $d['goal'];
	$meta = $won ? slgb_t( 'card.won2', array( 'n' => slgb_num( $d['n'] ) ) ) : slgb_t( 'card.joined', array( 'n' => slgb_num( $d['n'] ), 'g' => slgb_num( $d['goal'] ) ) );
	return slgb_r_bar( $d ) . '<div class="gb-prog__meta"><span>' . $meta . '</span>' . ( $won || in_array( $d['state'], array( 'success', 'failed' ), true ) ? '' : '<span>' . slgb_t( 'card.more', array( 'k' => slgb_num( $d['goal'] - $d['n'] ) ) ) . '</span>' ) . '</div>';
}

function slgb_r_cardprice( $d ) {
	return '<span class="gb-price__now">' . slgb_tk( $d['price'] ) . '</span>' . ( $d['mkt'] > $d['price'] ? '<span class="gb-price__was">' . slgb_tk( $d['mkt'] ) . '</span>' : '' );
}

function slgb_left_label( $ends ) {
	$s = max( 0, $ends - time() );
	$d = floor( $s / DAY_IN_SECONDS );
	$h = floor( $s % DAY_IN_SECONDS / HOUR_IN_SECONDS );
	$m = floor( $s % HOUR_IN_SECONDS / 60 );
	return $d > 0 ? slgb_t( 'card.left', array( 'd' => slgb_num( $d ), 'h' => slgb_num( $h ) ) ) : slgb_t( 'card.lefth', array( 'h' => slgb_num( $h ), 'm' => slgb_num( $m ) ) );
}

function slgb_r_card( $d ) {
	$GLOBALS['slgb_ctx'] = $d;
	$won  = $d['n'] >= $d['goal'];
	$url  = slgb_url( 'deal', $d['id'] );
	$open = slgb_deal_open( $d );
	$soon = 'soon' === $d['state'];
	$st   = $soon ? 'soon' : ( $open ? 'live' : 'ended' );
	$h    = '<article class="gb-card gb-card--' . $st . '" data-deal="' . (int) $d['id'] . '" data-cats="' . esc_attr( implode( ' ', $d['cats'] ) ) . '" data-st="' . $st . '" data-ends="' . (int) $d['ends'] . '" data-off="' . (int) $d['off'] . '" data-n="' . (int) $d['n'] . '" data-new="' . (int) get_post_time( 'U', true, $d['id'] ) . '">';
	$h   .= '<a class="gb-card__link" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( slgb_deal_title( $d ) ) . '"></a>';
	$h   .= slgb_r_art( $d );
	if ( $d['off'] > 0 ) {
		$h .= '<span class="gb-badge gb-num">' . esc_html( slgb_t( 'card.off', array( 'p' => slgb_num( $d['off'] ) ) ) ) . '</span>';
	}
	if ( $soon ) {
		$h .= '<span class="gb-status">' . slgb_icon( 'bell' ) . esc_html( slgb_tt( 'deal.soon' ) ) . '</span>';
	} elseif ( ! $open ) {
		$h .= '<span class="gb-status' . ( $won ? ' gb-status--won' : '' ) . '">' . slgb_icon( $won ? 'check' : 'x' ) . esc_html( slgb_tt( $won ? 'card.won' : 'card.fail' ) ) . '</span>';
	} elseif ( $won ) {
		$h .= '<span class="gb-status gb-status--won">' . slgb_icon( 'check' ) . esc_html( slgb_tt( 'card.won' ) ) . '</span>';
	}
	if ( $d['sample'] ) {
		$h .= '<span class="gb-sample">' . esc_html( slgb_tt( 'card.sample' ) ) . '</span>';
	}
	$h .= '</div><div class="gb-card__body">';
	$h .= '<h3 class="gb-card__t">' . esc_html( slgb_deal_title( $d ) ) . '</h3>';
	$h .= '<div class="gb-price" data-live-price>' . slgb_r_cardprice( $d ) . '</div>';
	$h .= '<div class="gb-prog" data-live-prog>' . slgb_r_prog( $d ) . '</div>';
	$h .= '<div class="gb-card__foot">';
	if ( $soon ) {
		$h .= '<span class="gb-timer" data-watch-n="' . (int) $d['id'] . '">' . slgb_t( 'up.wait', array( 'n' => slgb_num( $d['watch'] ) ) ) . '</span>'
			. '<button class="gb-btn gb-btn--ghost gb-btn--sm" type="button" data-notify="' . (int) $d['id'] . '">' . slgb_icon( 'bell' ) . '<span>' . esc_html( slgb_tt( 'up.notify' ) ) . '</span></button>';
	} elseif ( $open ) {
		if ( $d['ends'] ) {
			$h .= '<span class="gb-timer" data-left="' . ( $d['ends'] * 1000 ) . '">' . slgb_icon( 'clock' ) . '<span>' . esc_html( wp_strip_all_tags( slgb_left_label( $d['ends'] ) ) ) . '</span></span>';
		}
		$h .= '<button class="gb-btn gb-btn--pri gb-btn--sm" type="button" data-join="' . (int) $d['id'] . '">' . esc_html( slgb_tt( 'card.join', array( 'tk' => slgb_tk( $d['pct'] >= 100 ? $d['price'] : slgb_deposit_unit( $d ) ) ) ) ) . '</button>';
	} else {
		$h .= '<span class="gb-timer">' . slgb_icon( 'clock' ) . '<span>' . esc_html( $d['ends'] ? slgb_tt( 'card.closed', array( 'd' => slgb_date( $d['ends'] ) ) ) : slgb_tt( 'deal.ended' ) ) . '</span></span>'
			. '<a class="gb-btn gb-btn--ghost gb-btn--sm" href="' . esc_url( $url ) . '">' . esc_html( slgb_tt( 'card.view' ) ) . '</a>';
	}
	$h .= '</div></div></article>';
	return $h;
}

/** Return & warranty block (deal page). */
function slgb_r_warranty( $d ) {
	$m = slgb_num( $d['w_months'] );
	switch ( $d['w_type'] ) {
		case 'brand':
			$wt = slgb_t( 'w.brand', array( 'm' => $m ) );
			$wp = slgb_t( 'w.brand.p' );
			break;
		case 'rep':
			$wt = slgb_t( 'w.rep' );
			$wp = slgb_t( 'w.rep.p' );
			break;
		default:
			$wt = slgb_t( 'w.sl', array( 'm' => $m ) );
			$wp = slgb_t( 'w.sl.p' );
	}
	if ( $d['w_place'] && in_array( $d['w_type'], array( 'sl', 'brand' ), true ) ) {
		$wp .= ' ' . esc_html( $d['w_place'] );
	}
	return '<section class="gb-dsec gb-rv"><h2>' . esc_html( slgb_tt( 'rw.h' ) ) . '</h2><div class="gb-rw">'
		. '<div class="gb-rw__i">' . slgb_icon( 'shield' ) . '<div><b>' . $wt . '</b><span>' . $wp . '</span></div></div>'
		. '<div class="gb-rw__i">' . slgb_icon( 'back' ) . '<div><b>' . slgb_t( 'rw.7t' ) . '</b><span>' . slgb_t( 'rw.7p' ) . '</span></div></div>'
		. '<div class="gb-rw__i">' . slgb_icon( 'undo' ) . '<div><b>' . slgb_t( 'rw.cmt' ) . '</b><span>' . slgb_t( 'rw.cmp' ) . '</span></div></div>'
		. '</div><p class="gb-hint" style="margin-top:12px"><a href="' . esc_url( slgb_url( 'warranty' ) ) . '">' . esc_html( slgb_tt( 'rw.more' ) ) . '</a></p></section>';
}

/** Timeline list: rows of [label key or html, state d|n|x|'', sub]. */
function slgb_r_tl( $rows ) {
	$h = '<ol class="gb-tl">';
	foreach ( $rows as $x ) {
		$cls = 'd' === $x[1] ? 'is-done' : ( 'n' === $x[1] ? 'is-now' : ( 'x' === $x[1] ? 'is-bad' : '' ) );
		$lab = preg_match( '/^[a-z0-9]+(\.[a-z0-9]+)+$/i', $x[0] ) ? slgb_t( $x[0] ) : $x[0];
		$h  .= '<li class="' . $cls . '"><span class="gb-tl__d">' . ( 'd' === $x[1] ? slgb_icon( 'check' ) : ( 'x' === $x[1] ? slgb_icon( 'x' ) : '' ) ) . '</span><div><div class="gb-tl__t">' . $lab . '</div>' . ( ! empty( $x[2] ) ? '<div class="gb-tl__s">' . $x[2] . '</div>' : '' ) . '</div></li>';
	}
	return $h . '</ol>';
}

function slgb_r_lines( $rows ) {
	$h = '<div class="gb-lines">';
	foreach ( $rows as $r ) {
		$h .= '<div' . ( ! empty( $r[2] ) ? ' class="' . esc_attr( $r[2] ) . '"' : '' ) . '><span>' . $r[0] . '</span><span>' . $r[1] . '</span></div>';
	}
	return $h . '</div>';
}

function slgb_page_404() {
	return '<section class="gb-sec"><div class="gb-wrap" style="text-align:center;max-width:560px"><p class="gb-eyebrow">404</p><h1 style="font-size:clamp(1.8rem,4vw,2.6rem);margin:8px 0 12px">' . esc_html( slgb_tt( 'nf.h' ) ) . '</h1><p class="gb-lede" style="margin:0 auto 22px">' . esc_html( slgb_tt( 'nf.p' ) ) . '</p><a class="gb-btn gb-btn--pri" href="' . esc_url( slgb_url( 'home', '', null, 'live' ) ) . '">' . esc_html( slgb_tt( 'hero.cta1' ) ) . '</a></div></section>';
}

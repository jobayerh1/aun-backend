<?php
/**
 * One deal: gallery, group price + progress + price ladder + countdown,
 * quantity and pay-how choice, recent joins, share, what happens next,
 * features/description, return & warranty.
 */
defined( 'ABSPATH' ) || exit;

/** Price / progress / countdown / ladder box (re-rendered live by the script). */
function slgb_r_dealbox( $d ) {
	$won  = $d['n'] >= $d['goal'];
	$nt   = slgb_next_tier( $d );
	$h    = '<div><span class="gb-k">' . esc_html( slgb_tt( 'd.group' ) ) . '</span><div class="gb-bigprice"><span class="gb-price__now">' . slgb_tk( $d['price'] ) . '</span>';
	if ( $d['mkt'] > $d['price'] ) {
		$h .= '<span class="gb-price__was">' . slgb_tk( $d['mkt'] ) . '</span><span class="gb-price__save">' . esc_html( slgb_tt( 'd.save', array( 'tk' => slgb_tk( $d['mkt'] - $d['price'] ) ) ) ) . '</span>';
	}
	$h .= '</div>';
	if ( $d['mkt'] > 0 ) {
		$h .= '<div class="gb-mkt">' . esc_html( slgb_tt( 'd.mkt', array( 'tk' => slgb_tk( $d['mkt'] ) ) ) ) . ( $d['mkt_src'] ? ' · ' . esc_html( slgb_tt( 'deal.mktsrc', array( 'src' => $d['mkt_src'] ) ) ) : '' ) . '</div>';
	}
	$h .= '</div><div class="gb-prog">' . slgb_r_bar( $d ) . '</div>';
	$h .= '<div class="gb-count"><div class="gb-count__n">' . ( $won ? slgb_t( 'd.wonN', array( 'n' => slgb_num( $d['n'] ) ) ) : slgb_t( 'd.joined', array( 'n' => slgb_num( $d['n'] ), 'g' => slgb_num( $d['goal'] ) ) ) . '<br><span style="font-size:.88rem;color:var(--ink-2)">' . esc_html( slgb_tt( 'd.more', array( 'k' => slgb_num( $d['goal'] - $d['n'] ) ) ) ) . '</span>' ) . '</div>';
	if ( $d['ends'] && slgb_deal_open( $d ) ) {
		$h .= '<div class="gb-clock" data-clock="' . ( $d['ends'] * 1000 ) . '">' . slgb_r_clock( $d['ends'] ) . '</div>';
	}
	$h .= '</div><div class="gb-ladder">';
	foreach ( $d['tiers'] as $i => $r ) {
		$done = $d['n'] >= $r[0];
		$next = $nt && $nt[0] === $r[0];
		$h   .= '<div class="gb-rung' . ( $done ? ' gb-rung--done' : '' ) . ( $next ? ' gb-rung--next' : '' ) . '"><span class="gb-rung__dot">' . ( $done ? slgb_icon( 'check' ) : '' ) . '</span>'
			. '<span class="gb-rung__l">' . slgb_t( 'd.rung.people', array( 'n' => slgb_num( $r[0] ) ) ) . '<small>' . esc_html( slgb_tt( 0 === $i ? 'd.rung.goal' : 'd.rung.more' ) ) . ( $next ? ' · ' . esc_html( slgb_tt( 'd.rung.next' ) ) : '' ) . '</small></span>'
			. '<span class="gb-rung__p">' . slgb_tk( $r[1] ) . '</span></div>';
	}
	return $h . '</div>';
}

function slgb_r_clock( $ends ) {
	$s     = max( 0, $ends - time() );
	$parts = array( array( floor( $s / DAY_IN_SECONDS ), 'd.days' ), array( floor( $s % DAY_IN_SECONDS / HOUR_IN_SECONDS ), 'd.hrs' ), array( floor( $s % HOUR_IN_SECONDS / 60 ), 'd.min' ), array( $s % 60, 'd.sec' ) );
	$h     = '';
	foreach ( $parts as $p ) {
		$h .= '<span>' . slgb_dg( str_pad( (string) $p[0], 2, '0', STR_PAD_LEFT ) ) . '<small>' . esc_html( slgb_tt( $p[1] ) ) . '</small></span>';
	}
	return $h;
}

function slgb_page_deal( $id ) {
	$d = slgb_deal( $id );
	if ( ! $d || ( 'publish' !== $d['status'] && ! current_user_can( 'edit_post', $id ) ) ) {
		return slgb_page_404();
	}
	$GLOBALS['slgb_ctx'] = $d;
	$title = slgb_deal_title( $d );
	$open  = slgb_deal_open( $d );
	$url   = slgb_url( 'deal', $d['id'] );
	$dep   = $d['pct'] >= 100 ? $d['price'] : slgb_deposit_unit( $d );
	$cat   = $d['cats'] ? slgb_cat_name( $d['cats'][0] ) : '';

	$h  = '<div class="gb-wrap" data-deal-page="' . (int) $d['id'] . '">';
	$h .= '<nav class="gb-crumb" aria-label="Breadcrumb"><a href="' . esc_url( slgb_url( 'home', '', null, 'live' ) ) . '">' . esc_html( slgb_tt( 'd.home' ) ) . '</a>' . ( $cat ? '<span>/</span><span>' . esc_html( $cat ) . '</span>' : '' ) . '</nav>';
	$h .= '<div class="gb-deal">';

	// Gallery
	$imgs = array_values( array_unique( array_filter( array_merge( array( $d['img'] ), $d['gallery'] ) ) ) );
	$h   .= '<div class="gb-gal">' . slgb_art_open( $imgs ? $imgs[0] : '', $d['ill'], $d['bg'], $title, true );
	if ( $d['off'] > 0 ) {
		$h .= '<span class="gb-badge gb-num">' . esc_html( slgb_tt( 'card.off', array( 'p' => slgb_num( $d['off'] ) ) ) ) . '</span>';
	}
	if ( $d['sample'] ) {
		$h .= '<span class="gb-sample">' . esc_html( slgb_tt( 'card.sample' ) ) . '</span>';
	}
	$h .= '</div>';
	if ( count( $imgs ) > 1 ) {
		$h .= '<div class="gb-thumbs">';
		foreach ( array_slice( $imgs, 0, 8 ) as $i => $src ) {
			$h .= '<button type="button" class="gb-art gb-art--img" data-img="' . esc_url( $src ) . '"' . ( 0 === $i ? ' aria-current="true"' : '' ) . ' aria-label="' . esc_attr( $title . ' ' . ( $i + 1 ) ) . '"><img src="' . esc_url( $src ) . '" alt="" loading="lazy"></button>';
		}
		$h .= '</div>';
	}
	$h .= '</div>';

	// Buy column
	$h .= '<div class="gb-buy"><h1>' . esc_html( $title ) . '</h1>';
	$h .= '<div class="gb-box" data-live-box>' . slgb_r_dealbox( $d ) . '</div>';

	if ( $open ) {
		$h .= '<div class="gb-box" data-buybox>';
		$h .= '<div class="gb-row"><span class="gb-k">' . esc_html( slgb_tt( 'd.qty' ) ) . ' <span style="font-weight:500;color:var(--ink-3)">· ' . esc_html( slgb_tt( 'd.max', array( 'n' => slgb_num( $d['max'] ) ) ) ) . '</span></span>'
			. '<span class="gb-qty"><button type="button" data-q="-1" aria-label="−">−</button><output data-qout>' . slgb_num( 1 ) . '</output><button type="button" data-q="1" aria-label="+">+</button></span></div>';
		if ( $d['allow_full'] && $d['pct'] < 100 ) {
			$h .= '<div class="gb-k">' . esc_html( slgb_tt( 'd.how' ) ) . '</div><div class="gb-opts" role="radiogroup">'
				. '<button type="button" class="gb-opt" role="radio" data-mode="dep" aria-checked="true"><span class="gb-opt__tag">' . esc_html( slgb_tt( 'd.pop' ) ) . '</span><span class="gb-opt__k">' . esc_html( slgb_tt( 'd.dep.k' ) ) . '</span><span class="gb-opt__v" data-v="dep">' . slgb_tk( $dep ) . '</span><span class="gb-opt__s">' . esc_html( slgb_tt( 'd.dep.s' ) ) . '</span></button>'
				. '<button type="button" class="gb-opt" role="radio" data-mode="full" aria-checked="false"><span class="gb-opt__k">' . esc_html( slgb_tt( 'd.full.k' ) ) . '</span><span class="gb-opt__v" data-v="full">' . slgb_tk( $d['price'] ) . '</span><span class="gb-opt__s">' . esc_html( slgb_tt( 'd.full.s' ) ) . '</span></button></div>';
		}
		$h .= '<button class="gb-btn gb-btn--pri gb-btn--block" type="button" data-join="' . (int) $d['id'] . '" data-joinlabel>' . esc_html( slgb_tt( 'd.join', array( 'tk' => slgb_tk( $dep ) ) ) ) . '</button>';
		if ( $d['ends'] ) {
			$h .= '<div class="gb-guard">' . slgb_icon( 'shield' ) . '<span data-guard>' . slgb_t( 'd.guard', array( 'g' => slgb_num( $d['goal'] ), 'date' => slgb_date( $d['ends'] ), 'tk' => slgb_tk( $dep ) ) ) . '</span></div>';
		}
		$h .= '</div>';
	} elseif ( 'soon' === $d['state'] ) {
		$h .= '<div class="gb-box"><b>' . esc_html( slgb_tt( 'deal.soon' ) ) . '</b><p class="gb-hint">' . esc_html( slgb_tt( 'deal.soon.p' ) ) . '</p><div class="gb-up__m" data-watch-n="' . (int) $d['id'] . '">' . slgb_t( 'up.wait', array( 'n' => slgb_num( $d['watch'] ) ) ) . '</div><button class="gb-btn gb-btn--pri gb-btn--block" type="button" data-notify="' . (int) $d['id'] . '">' . slgb_icon( 'bell' ) . '<span>' . esc_html( slgb_tt( 'up.notify' ) ) . '</span></button></div>';
	} else {
		$msg = 'success' === $d['state'] || ( $d['n'] >= $d['goal'] ) ? slgb_t( 'deal.ended.ok', array( 'n' => slgb_num( $d['n'] ), 'tk' => slgb_tk( $d['price'] ) ) ) : slgb_t( 'deal.ended.no' );
		$h  .= '<div class="gb-box"><b>' . esc_html( slgb_tt( 'deal.ended' ) ) . '</b><p class="gb-hint">' . $msg . '</p><a class="gb-btn gb-btn--ghost gb-btn--block" href="' . esc_url( slgb_url( 'home', '', null, 'live' ) ) . '">' . esc_html( slgb_tt( 'hero.cta1' ) ) . '</a></div>';
	}

	// Recent joins + share
	$recent = $open ? slgb_recent_joins( 4, $d['id'] ) : array();
	$enc    = rawurlencode( $url );
	$h     .= '<div class="gb-box">';
	if ( $recent ) {
		$h .= '<div class="gb-k">' . esc_html( slgb_tt( 'd.recent' ) ) . '</div><div class="gb-recent">';
		foreach ( $recent as $r ) {
			$h .= '<div class="gb-recent__i"><span class="gb-av">' . esc_html( $r['i'] ) . '</span><span>' . esc_html( $r['name'] . ' · ' . $r['city'] ) . '</span><span style="margin-left:auto">' . esc_html( wp_strip_all_tags( $r['ago'] ) ) . '</span></div>';
		}
		$h .= '</div>';
	}
	$h .= '<div class="gb-hint">' . esc_html( slgb_tt( 'd.share' ) ) . '</div>';
	$h .= '<div class="gb-share"><a href="fb-messenger://share/?link=' . $enc . '" data-share="ms">' . slgb_icon( 'ms' ) . 'Messenger</a><a href="https://wa.me/?text=' . rawurlencode( $title . ' ' . $url ) . '" target="_blank" rel="noopener">' . slgb_icon( 'wa' ) . 'WhatsApp</a><a href="https://www.facebook.com/sharer/sharer.php?u=' . $enc . '" target="_blank" rel="noopener">' . slgb_icon( 'fb' ) . 'Facebook</a><button type="button" data-copy="' . esc_attr( $url ) . '">' . slgb_icon( 'link' ) . esc_html( slgb_tt( 'd.copy' ) ) . '</button></div>';
	$h .= '</div></div></div>'; // box, buy, deal

	// What happens next
	if ( $open || 'soon' === $d['state'] ) {
		$eta = $d['eta'];
		if ( preg_match( '/^\s*(\d+)\s*[–-]\s*(\d+)/', $eta, $m ) ) {
			$eta = slgb_tt( 'deal.days', array( 'a' => slgb_num( $m[1] ), 'b' => slgb_num( $m[2] ) ) );
		}
		$h .= '<section class="gb-dsec"><h2>' . esc_html( slgb_tt( 'd.next' ) ) . '</h2>' . slgb_r_tl( array(
			array( 'd.n1t', 'n', esc_html( slgb_tt( 'd.n1s', array( 'date' => $d['ends'] ? slgb_date( $d['ends'] ) : '—' ) ) ) ),
			array( 'd.n2t', '', esc_html( slgb_tt( 'd.n2s' ) ) ),
			array( 'd.n3t', '', esc_html( slgb_tt( 'd.n3s' ) ) ),
			array( 'd.n4t', '', esc_html( slgb_tt( 'd.n4s', array( 'eta' => $eta ) ) ) ),
		) ) . '</section>';
	}

	// Features + description
	$feats = 'bn' === slgb_lang() && $d['feats_bn'] ? $d['feats_bn'] : $d['feats_en'];
	$desc  = 'bn' === slgb_lang() && $d['desc_bn'] ? wpautop( $d['desc_bn'] ) : slgb_content( get_post_field( 'post_content', $d['id'] ) );
	if ( $feats || trim( wp_strip_all_tags( $desc ) ) ) {
		$h .= '<section class="gb-dsec"><h2>' . esc_html( slgb_tt( 'd.feats' ) ) . '</h2>';
		if ( $feats ) {
			$h .= '<div class="gb-feats">';
			foreach ( $feats as $f ) {
				$h .= '<div class="gb-feat">' . slgb_icon( 'check' ) . '<span>' . esc_html( $f ) . '</span></div>';
			}
			$h .= '</div>';
		}
		if ( trim( wp_strip_all_tags( $desc ) ) ) {
			$h .= '<div class="gb-desc">' . wp_kses_post( $desc ) . '</div>';
		}
		$h .= '<p class="gb-hint" style="margin-top:14px">' . esc_html( slgb_tt( 'd.delivery', array( 'd1' => slgb_tk( $d['fee_dhaka'] ), 'd2' => slgb_tk( $d['fee_out'] ) ) ) ) . '</p></section>';
	}
	$h .= slgb_r_warranty( $d );
	$h .= '</div>';

	if ( $open ) {
		$h .= '<div class="gb-mbar"><div class="gb-mbar__p"><small>' . esc_html( slgb_tt( 'd.mbar' ) ) . '</small><b>' . slgb_tk( $d['price'] ) . '</b></div><button class="gb-btn gb-btn--pri" type="button" data-join="' . (int) $d['id'] . '" data-joinlabel>' . esc_html( slgb_tt( 'd.join', array( 'tk' => slgb_tk( $dep ) ) ) ) . '</button></div>';
	}
	return $h;
}

/**
 * The product description, rendered without the `the_content` filter: on block
 * themes WooCommerce hooks that filter to print its own product template.
 */
function slgb_content( $raw ) {
	$html = has_blocks( $raw ) ? do_blocks( $raw ) : wpautop( $raw );
	return do_shortcode( shortcode_unautop( $html ) );
}

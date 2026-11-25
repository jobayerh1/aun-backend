<?php
/**
 * Homepage: animated hero, live-join ticker, banners, categories, numbers,
 * "almost there" spotlight, live deals, price-drop simulator, illustrated how-it-works,
 * coming soon, most-wanted requests, guarantee, FAQ + contact.
 */
defined( 'ABSPATH' ) || exit;

function slgb_page_home() {
	$live = slgb_deal_ids( array( 'open', 'won' ) );
	$soon = slgb_deal_ids( array( 'soon' ), 6 );
	$feat = $live ? $live[0] : null;

	// Category chips: only categories that have a live deal.
	$cats = array();
	foreach ( $live as $d ) {
		foreach ( $d['cats'] as $c ) {
			$cats[ $c ] = isset( $cats[ $c ] ) ? $cats[ $c ] : array( 'n' => 0, 'd' => $d );
			$cats[ $c ]['n']++;
		}
	}

	$h  = '<section class="gb-hero"><div class="gb-wrap gb-hero__grid"><div>';
	$h .= '<p class="gb-eyebrow">' . esc_html( slgb_tt( 'hero.eyebrow' ) ) . '</p>';
	$h .= '<h1>' . slgb_t( 'hero.h1' ) . '</h1>';
	$h .= '<p class="gb-lede">' . slgb_t( 'hero.lede' ) . '</p>';
	$h .= '<div class="gb-cta"><a class="gb-btn gb-btn--pri" href="#live">' . esc_html( slgb_tt( 'hero.cta1' ) ) . '</a><a class="gb-btn gb-btn--ghost" href="' . esc_url( slgb_url( 'requests' ) ) . '">' . esc_html( slgb_tt( 'hero.cta2' ) ) . '</a></div>';
	$h .= '<div class="gb-promises">';
	foreach ( array( array( 'back', 'pr.1' ), array( 'lock', 'pr.2' ), array( 'card', 'pr.3' ), array( 'building', 'pr.4' ) ) as $p ) {
		$h .= '<div class="gb-promise">' . slgb_icon( $p[0] ) . '<span>' . slgb_t( $p[1] ) . '</span></div>';
	}
	$h .= '</div></div><div class="gb-hero__card">' . slgb_r_stage( $live ) . '</div></div></section>';

	$h .= slgb_r_ticker();

	$h .= '<section class="gb-sec" style="padding-top:clamp(20px,3vw,32px)"><div class="gb-wrap gb-stack" style="gap:18px">' . slgb_r_banners() . slgb_r_cats( $cats ) . slgb_r_stats( $live ) . '</div></section>';

	$h .= slgb_r_spotlight( $live );

	// Live deals
	$h .= '<section class="gb-sec" id="live"><div class="gb-wrap"><div class="gb-head"><div><p class="gb-eyebrow">' . esc_html( slgb_tt( 'live.eyebrow' ) ) . '</p><h2>' . esc_html( slgb_tt( 'live.h' ) ) . '</h2><p>' . esc_html( slgb_tt( 'live.p' ) ) . '</p></div>';
	if ( count( $cats ) > 1 ) {
		$h .= '<div class="gb-chips" role="group"><button class="gb-chip" type="button" data-cat="all" aria-pressed="true">' . esc_html( slgb_tt( 'cat.all' ) ) . '</button>';
		foreach ( $cats as $slug => $c ) {
			$h .= '<button class="gb-chip" type="button" data-cat="' . esc_attr( $slug ) . '" aria-pressed="false">' . esc_html( slgb_cat_name( $slug ) ) . '</button>';
		}
		$h .= '</div>';
	}
	$h .= '<a class="gb-btn gb-btn--ghost gb-btn--sm" href="' . esc_url( slgb_url( 'deals' ) ) . '">' . esc_html( slgb_tt( 'all.see' ) ) . '</a></div>';
	$empty = '<div class="gb-safety gb-empty"' . ( $live ? ' hidden' : '' ) . ' style="background:var(--surface);border-color:var(--line)">' . slgb_icon( 'chat' ) . '<p>' . esc_html( slgb_tt( 'live.empty' ) ) . ' <a class="gb-link" href="' . esc_url( slgb_url( 'requests' ) ) . '">' . esc_html( slgb_tt( 'live.empty.b' ) ) . '</a></p></div>';
	if ( $live ) {
		$h .= '<div class="gb-grid">';
		foreach ( $live as $d ) {
			$h .= slgb_r_card( $d );
		}
		$h .= '</div>';
	}
	$h .= $empty . '</div></section>';
	unset( $GLOBALS['slgb_ctx'] );

	$h .= slgb_r_simulator( $feat );

	// How it works — each step is a line drawing that draws itself in
	$h .= '<section class="gb-sec gb-sec--tint" id="how"><div class="gb-wrap"><div class="gb-head"><div><p class="gb-eyebrow">' . esc_html( slgb_tt( 'how.eyebrow' ) ) . '</p><h2>' . esc_html( slgb_tt( 'how.h' ) ) . '</h2></div></div><div class="gb-how">';
	for ( $i = 1; $i <= 4; $i++ ) {
		$h .= '<div class="gb-step"><div class="gb-step__art">' . slgb_step_art( $i ) . '<span class="gb-step__n">' . slgb_num( $i ) . '</span></div><h3>' . esc_html( slgb_tt( 'how.' . $i . 't' ) ) . '</h3><p>' . slgb_t( 'how.' . $i . 'p' ) . '</p></div>';
	}
	$h .= '</div><div class="gb-safety">' . slgb_icon( 'shield' ) . '<p>' . slgb_t( 'how.safe' ) . '</p></div></div></section>';

	// Coming soon — or, with nothing announced, an invitation to choose what comes next
	if ( $soon ) {
		$h .= '<section class="gb-sec" id="soon"><div class="gb-wrap"><div class="gb-head"><div><p class="gb-eyebrow">' . esc_html( slgb_tt( 'up.eyebrow' ) ) . '</p><h2>' . esc_html( slgb_tt( 'up.h' ) ) . '</h2><p>' . esc_html( slgb_tt( 'up.p' ) ) . '</p></div></div><div class="gb-ups">';
		foreach ( array_slice( $soon, 0, 2 ) as $u ) {
			$h .= '<div class="gb-up">' . slgb_r_art( $u ) . '</div><div class="gb-up__b"><a class="gb-up__t" href="' . esc_url( slgb_url( 'deal', $u['id'] ) ) . '">' . esc_html( slgb_deal_title( $u ) ) . '</a>'
				. '<div class="gb-up__m" data-watch-n="' . (int) $u['id'] . '">' . slgb_t( 'up.wait', array( 'n' => slgb_num( $u['watch'] ) ) ) . '</div>'
				. '<button class="gb-btn gb-btn--ghost gb-btn--sm" type="button" data-notify="' . (int) $u['id'] . '">' . slgb_icon( 'bell' ) . '<span>' . esc_html( slgb_tt( 'up.notify' ) ) . '</span></button></div></div>';
		}
		$h .= '<div class="gb-up gb-up--ask"><span class="gb-acc__ic">' . slgb_icon( 'chat' ) . '</span><b>' . esc_html( slgb_tt( 'up.ask.t' ) ) . '</b><p>' . esc_html( slgb_tt( 'up.ask.p' ) ) . '</p><a class="gb-btn gb-btn--pri gb-btn--sm" href="' . esc_url( slgb_url( 'requests' ) ) . '">' . esc_html( slgb_tt( 'up.ask.b' ) ) . '</a></div>';
		$h .= '</div></div></section>';
	} else {
		$top  = slgb_requests( 3 );
		$h   .= '<section class="gb-sec" id="soon"><div class="gb-wrap"><div class="gb-askband gb-rv"><div class="gb-askband__art" aria-hidden="true">' . slgb_ask_art() . '</div><div class="gb-askband__b">'
			. '<p class="gb-eyebrow">' . esc_html( slgb_tt( 'ask.eyebrow' ) ) . '</p><h2>' . esc_html( slgb_tt( 'ask.h' ) ) . '</h2><p>' . esc_html( slgb_tt( 'ask.p' ) ) . '</p>'
			. '<ol class="gb-askband__steps"><li><span>' . slgb_num( 1 ) . '</span>' . esc_html( slgb_tt( 'ask.s1' ) ) . '</li><li><span>' . slgb_num( 2 ) . '</span>' . esc_html( slgb_tt( 'ask.s2' ) ) . '</li><li><span>' . slgb_num( 3 ) . '</span>' . esc_html( slgb_tt( 'ask.s3' ) ) . '</li></ol>'
			. '<div class="gb-cta"><a class="gb-btn gb-btn--pri" href="' . esc_url( slgb_url( 'requests' ) ) . '">' . slgb_icon( 'chat' ) . esc_html( slgb_tt( 'up.ask.b' ) ) . '</a>' . ( $top ? '<a class="gb-btn gb-btn--ghost" href="' . esc_url( slgb_url( 'requests' ) ) . '">' . esc_html( slgb_tt( 'ask.see' ) ) . '</a>' : '' ) . '</div>';
		if ( $top ) {
			$h .= '<div class="gb-askband__top"><small>' . esc_html( slgb_tt( 'req.h' ) ) . '</small>';
			foreach ( $top as $r ) {
				$h .= '<a href="' . esc_url( slgb_url( 'requests' ) ) . '">' . slgb_icon( 'up' ) . '<b>' . slgb_num( $r['v'] ) . '</b> ' . esc_html( slgb_pick( $r['en'], $r['bn'] ) ) . '</a>';
			}
			$h .= '</div>';
		}
		$h .= '</div></div></div></section>';
	}

	// Requests
	$reqs = $soon ? slgb_requests( 3 ) : array();
	if ( $reqs ) {
		$h .= '<section class="gb-sec" style="padding-top:0"><div class="gb-wrap"><div class="gb-head"><div><p class="gb-eyebrow">' . esc_html( slgb_tt( 'req.eyebrow' ) ) . '</p><h2>' . esc_html( slgb_tt( 'req.h' ) ) . '</h2><p>' . esc_html( slgb_tt( 'req.p' ) ) . '</p></div>'
			. '<a class="gb-btn gb-btn--ghost gb-btn--sm" href="' . esc_url( slgb_url( 'requests' ) ) . '">' . esc_html( slgb_tt( 'req.all' ) ) . '</a></div>' . slgb_r_reqlist( $reqs ) . '</div></section>';
	}

	// Guarantee, with the refund drawing
	$h .= '<section class="gb-sec" style="padding-top:0"><div class="gb-wrap"><div class="gb-guar gb-rv"><div><p class="gb-eyebrow">' . esc_html( slgb_tt( 'guar.eyebrow' ) ) . '</p><h2>' . esc_html( slgb_tt( 'guar.h' ) ) . '</h2><p class="gb-lede">' . esc_html( slgb_tt( 'guar.p' ) ) . '</p>' . slgb_guar_art() . '</div><div class="gb-guar__list">';
	foreach ( array( array( 'back', 1 ), array( 'undo', 2 ), array( 'lock', 3 ), array( 'building', 4 ) ) as $x ) {
		$h .= '<div class="gb-guar__i">' . slgb_icon( $x[0] ) . '<b>' . esc_html( slgb_tt( 'guar.' . $x[1] . 't' ) ) . '</b><span>' . esc_html( slgb_tt( 'guar.' . $x[1] . 'p' ) ) . '</span></div>';
	}
	$h .= '</div></div></div></section>';

	// FAQ + a person to talk to (+ FAQPage structured data)
	$faq = array();
	$h  .= '<section class="gb-sec" style="padding-top:0"><div class="gb-wrap"><div class="gb-head"><div><h2>' . esc_html( slgb_tt( 'faq.h' ) ) . '</h2></div></div><div class="gb-faqgrid"><div class="gb-faq">';
	for ( $i = 1; $i <= 6; $i++ ) {
		$h    .= '<details' . ( 1 === $i ? ' open' : '' ) . '><summary>' . esc_html( slgb_tt( 'faq.' . $i . 'q' ) ) . '</summary><p>' . slgb_t( 'faq.' . $i . 'a' ) . '</p></details>';
		$faq[] = array( '@type' => 'Question', 'name' => slgb_tt( 'faq.' . $i . 'q' ), 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => slgb_tt( 'faq.' . $i . 'a' ) ) );
	}
	$h .= '</div>';
	$ct = slgb_r_contact( 'gb-cts--light' );
	if ( $ct ) {
		$h .= '<aside class="gb-ask gb-rv"><div class="gb-ask__art" aria-hidden="true"><span class="gb-bub gb-bub--a">?</span><span class="gb-bub gb-bub--b"><i></i><i></i><i></i></span></div><h3>' . esc_html( slgb_tt( 'faq.ask.h' ) ) . '</h3><p>' . esc_html( slgb_tt( 'faq.ask.p' ) ) . '</p>' . $ct . '</aside>';
	}
	$h .= '</div></div></section>';
	$h .= '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faq ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>';
	return $h;
}

/** A moving strip of real recent joins (hidden until there are a few). */
function slgb_r_ticker() {
	$items = slgb_recent_joins( 10 );
	if ( count( $items ) < 3 ) {
		return '';
	}
	$one = '';
	foreach ( $items as $x ) {
		$one .= '<a class="gb-tk" href="' . esc_url( $x['url'] ) . '"><span class="gb-av">' . esc_html( $x['i'] ) . '</span><span>' . esc_html( slgb_tt( 'tk.joined', array( 'name' => $x['name'], 'city' => $x['city'] ) ) ) . '</span><b>' . esc_html( $x['deal'] ) . '</b></a>';
	}
	return '<div class="gb-ticker" role="region" aria-label="' . esc_attr( slgb_tt( 'd.recent' ) ) . '"><div class="gb-ticker__t">' . $one . '<span aria-hidden="true" class="gb-ticker__dup">' . $one . '</span></div></div>';
}

/** "Almost there": the open deal closest to its goal, with a progress ring. */
function slgb_r_spotlight( $live ) {
	$best = null;
	foreach ( $live as $d ) {
		if ( ! slgb_deal_open( $d ) || $d['n'] >= $d['goal'] || $d['n'] < 1 ) {
			continue;
		}
		if ( ! $best || $d['n'] / $d['goal'] > $best['n'] / $best['goal'] ) {
			$best = $d;
		}
	}
	if ( ! $best ) {
		return '';
	}
	$d   = $best;
	$GLOBALS['slgb_ctx'] = $d;
	$pct = (int) floor( $d['n'] / $d['goal'] * 100 );
	$url = slgb_url( 'deal', $d['id'] );
	$avs = '';
	foreach ( array_slice( slgb_recent_joins( 6, $d['id'] ), 0, 5 ) as $r ) {
		$avs .= '<span class="gb-av">' . esc_html( $r['i'] ) . '</span>';
	}
	$h  = '<section class="gb-sec" style="padding-top:0"><div class="gb-wrap"><article class="gb-spot gb-rv">';
	$h .= '<a class="gb-spot__art" href="' . esc_url( $url ) . '" tabindex="-1" aria-hidden="true">' . slgb_r_art( $d, false, true ) . '</div>' . ( $d['off'] > 0 ? '<span class="gb-badge gb-num">' . esc_html( slgb_tt( 'card.off', array( 'p' => slgb_num( $d['off'] ) ) ) ) . '</span>' : '' ) . '<span class="gb-spot__glow"></span></a>';
	$h .= '<div class="gb-spot__b"><p class="gb-eyebrow"><span class="gb-dot"></span>' . esc_html( slgb_tt( 'spot.eyebrow' ) ) . '</p><h2><a href="' . esc_url( $url ) . '">' . esc_html( slgb_deal_title( $d ) ) . '</a></h2>';
	$h .= '<div class="gb-spot__mid"><div class="gb-ring"><svg viewBox="0 0 120 120" aria-hidden="true"><circle class="gb-ring__t" cx="60" cy="60" r="52"/><circle class="gb-ring__f" cx="60" cy="60" r="52" pathLength="100" style="stroke-dashoffset:' . ( 100 - $pct ) . '"/></svg><div class="gb-ring__c"><b>' . esc_html( slgb_num( $pct ) ) . '%</b><small>' . esc_html( slgb_tt( 'spot.goal' ) ) . '</small></div></div>';
	$h .= '<div class="gb-spot__info"><div class="gb-spot__price"><b>' . slgb_tk( $d['price'] ) . '</b>' . ( $d['mkt'] > $d['price'] ? '<s>' . slgb_tk( $d['mkt'] ) . '</s>' : '' ) . '</div><p>' . slgb_t( 'spot.more', array( 'k' => slgb_num( $d['goal'] - $d['n'] ) ) ) . '</p>' . ( $avs ? '<div class="gb-avs">' . $avs . '<small>' . esc_html( slgb_tt( 'card.joined', array( 'n' => slgb_num( $d['n'] ), 'g' => slgb_num( $d['goal'] ) ) ) ) . '</small></div>' : '' ) . '</div></div>';
	if ( $d['ends'] ) {
		$h .= '<div class="gb-clock gb-clock--lg" data-clock="' . ( $d['ends'] * 1000 ) . '">' . slgb_r_clock( $d['ends'] ) . '</div>';
	}
	$h .= '<div class="gb-cta"><button class="gb-btn gb-btn--pri" type="button" data-join="' . (int) $d['id'] . '">' . esc_html( slgb_tt( 'card.join', array( 'tk' => slgb_tk( $d['pct'] >= 100 ? $d['price'] : slgb_deposit_unit( $d ) ) ) ) ) . '</button><button class="gb-btn gb-btn--ghost" type="button" data-copy="' . esc_attr( $url ) . '">' . slgb_icon( 'link' ) . esc_html( slgb_tt( 'spot.share' ) ) . '</button></div>';
	$h .= '</div></article></div></section>';
	unset( $GLOBALS['slgb_ctx'] );
	return $h;
}

/** Drag the slider, watch the group price fall step by step (uses a real deal's steps). */
function slgb_r_simulator( $d ) {
	if ( ! $d || ! $d['tiers'] ) {
		return '';
	}
	$top   = (int) end( $d['tiers'] )[0];
	$max   = (int) max( $top + 1, ceil( $top * 1.2 / 10 ) * 10 );
	$start = (int) max( 1, round( $d['goal'] * 0.6 ) );
	$tiers = array();
	$chips = '';
	foreach ( $d['tiers'] as $i => $r ) {
		$tiers[] = array( (int) $r[0], (float) $r[1] );
		$chips  .= '<span class="gb-sim__chip" data-q="' . (int) $r[0] . '"><small>' . esc_html( slgb_tt( 0 === $i ? 'sim.goal' : 'sim.step' ) ) . '</small><b>' . slgb_t( 'd.rung.people', array( 'n' => slgb_num( $r[0] ) ) ) . '</b><i>' . slgb_tk( $r[1] ) . '</i></span>';
	}
	$dots = str_repeat( '<i></i>', 60 );
	$h  = '<section class="gb-sec" style="padding-top:0"><div class="gb-wrap"><div class="gb-sim gb-rv" data-tiers="' . esc_attr( wp_json_encode( $tiers ) ) . '" data-mkt="' . esc_attr( (string) $d['mkt'] ) . '" data-max="' . $max . '">';
	$h .= '<div class="gb-sim__copy"><p class="gb-eyebrow">' . esc_html( slgb_tt( 'sim.eyebrow' ) ) . '</p><h2>' . esc_html( slgb_tt( 'sim.h' ) ) . '</h2><p>' . esc_html( slgb_tt( 'sim.p', array( 'deal' => slgb_deal_title( $d ) ) ) ) . '</p>';
	$h .= '<label class="gb-sim__ctl"><span><b data-sim-n>' . slgb_num( $start ) . '</b> ' . esc_html( slgb_tt( 'sim.people' ) ) . '</span><input type="range" min="0" max="' . $max . '" value="' . $start . '" step="1" aria-label="' . esc_attr( slgb_tt( 'sim.people' ) ) . '"></label>';
	$h .= '<div class="gb-sim__chips">' . $chips . '</div></div>';
	$h .= '<div class="gb-sim__vis"><div class="gb-sim__price"><small data-sim-msg>' . esc_html( slgb_tt( 'd.group' ) ) . '</small><div><b data-sim-p>' . slgb_tk( $d['tiers'][0][1] ) . '</b>' . ( $d['mkt'] > 0 ? '<s>' . slgb_tk( $d['mkt'] ) . '</s>' : '' ) . '</div><span class="gb-sim__save" data-sim-save></span></div>';
	$h .= '<div class="gb-sim__dots" aria-hidden="true">' . $dots . '</div><p class="gb-sim__note" data-sim-note></p></div>';
	$h .= '</div></div></section>';
	return $h;
}

/** Four line drawings for "How it works". Every stroke draws itself in (pathLength=1). */
function slgb_step_art( $i ) {
	$art = array(
		1 => '<rect x="30" y="12" width="40" height="76" rx="9"/><path d="M44 21h12"/><circle class="g" cx="50" cy="50" r="15"/><circle class="g" cx="50" cy="50" r="8"/><path class="g" d="M45 39l3-3"/><path d="M42 78h16"/>',
		2 => '<circle cx="50" cy="40" r="9"/><path d="M34 70c2-10 8-15 16-15s14 5 16 15"/><circle cx="24" cy="47" r="7"/><path d="M11 72c1.5-8 6-12 13-12"/><circle cx="76" cy="47" r="7"/><path d="M89 72c-1.5-8-6-12-13-12"/><path d="M12 84h76"/><circle class="g" cx="78" cy="20" r="10"/><path class="g" d="M73 20l3.5 3.5L83 17"/>',
		3 => '<path d="M14 18h54a7 7 0 017 7v28a7 7 0 01-7 7H38L24 72V60h-10a7 7 0 01-7-7V25a7 7 0 017-7z"/><path d="M20 32h40M20 43h26"/><circle class="g" cx="76" cy="66" r="14"/><path class="g" d="M70 66l4 4 9-9"/>',
		4 => '<path d="M10 38h46v32H10z"/><path d="M56 48h16l12 12v10H56"/><circle cx="24" cy="74" r="7"/><circle cx="70" cy="74" r="7"/><path d="M24 38V26h22v12"/><path class="g" d="M2 50h5M0 58h7M2 66h5"/>',
	);
	$p = preg_replace( '/<(path|circle|rect)\b/', '<$1 pathLength="1"', $art[ $i ] );
	return '<svg viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

/** Refund drawing: an arrow circling back round a shield, coins returning. */
function slgb_guar_art() {
	return '<div class="gb-guar__art" aria-hidden="true"><svg viewBox="0 0 200 200" fill="none" stroke-linecap="round" stroke-linejoin="round">'
		. '<circle cx="100" cy="100" r="78" stroke="rgba(194,167,104,.16)" stroke-width="2"/>'
		. '<g class="gb-ga__spin"><path d="M100 22a78 78 0 1 1-73 50" stroke="#C2A768" stroke-width="5"/><path d="M17 58l10 15 15-8" stroke="#C2A768" stroke-width="5"/></g>'
		. '<path d="M100 56 66 69v26c0 22 14 38 34 45 20-7 34-23 34-45V69z" fill="rgba(194,167,104,.12)" stroke="#E2CE9E" stroke-width="3"/>'
		. '<text x="100" y="114" text-anchor="middle" font-size="40" font-weight="700" fill="#E2CE9E" font-family="Anek Bangla,sans-serif">৳</text>'
		. '<g class="gb-ga__coins" fill="#C2A768"><circle cx="160" cy="150" r="7"/><circle cx="40" cy="150" r="5"/><circle cx="168" cy="60" r="4"/></g>'
		. '</svg></div>';
}

function slgb_cat_name( $slug ) {
	$t = get_term_by( 'slug', $slug, 'product_cat' );
	if ( ! $t ) {
		return $slug;
	}
	$bn = get_term_meta( $t->term_id, 'slgb_name_bn', true );
	return slgb_pick( $t->name, $bn );
}

/**
 * Hero: a mini deal card that tells the group-buy story in three beats —
 *   1. people join with a small deposit (person icons fill, bar fills, "N more needed")
 *   2. the goal is reached (burst)
 *   3. everyone pays the group price (market price struck, saving shown)
 * It cycles through up to four LIVE deals (one per loop, cross-faded). With no
 * live deal it explains the idea with three everyday products, drawn — headed
 * "How group buying works", so nobody mistakes them for offers.
 * Without the script (or with reduced motion) it shows the first item, finished.
 */
function slgb_r_stage( $live ) {
	$paths = slgb_ill_paths();
	$items = array();
	foreach ( array_slice( (array) $live, 0, 4 ) as $d ) {
		$price   = (float) slgb_price_at( $d['tiers'], $d['goal'] );
		$items[] = array(
			't'    => slgb_deal_title( $d ),
			'img'  => $d['img_sm'],
			'ill'  => isset( $paths[ $d['ill'] ] ) ? $paths[ $d['ill'] ] : $paths['box'],
			'bg'   => $d['bg'],
			'g'    => max( 2, (int) $d['goal'] ),
			'p'    => slgb_tk( $price ),
			'm'    => $d['mkt'] > $price ? slgb_tk( $d['mkt'] ) : '',
			's'    => $d['mkt'] > $price ? slgb_tt( 'd.save', array( 'tk' => slgb_tk( $d['mkt'] - $price ) ) ) : '',
			'dep'  => slgb_tt( 'hs.dep', array( 'tk' => slgb_tk( $d['pct'] >= 100 ? $price : slgb_deposit_unit( $d, $price ) ) ) ),
			'url'  => slgb_url( 'deal', $d['id'] ),
		);
	}
	$live_mode = (bool) $items;
	if ( ! $live_mode ) {
		$pct = (int) slgb_opt( 'deposit_pct' );
		foreach ( array( array( 'hs.e1', 'earbuds', 3500, 2290, 100, array( '#E7F0EE', '#D3E6E1' ) ), array( 'hs.e2', 'kettle', 1800, 1190, 150, array( '#EAF0E8', '#D8E5D3' ) ), array( 'hs.e3', 'watch', 4800, 3390, 60, array( '#E6EDF2', '#D2DEE8' ) ) ) as $e ) {
			$items[] = array(
				't'   => slgb_tt( $e[0] ),
				'img' => '',
				'ill' => $paths[ $e[1] ],
				'bg'  => $e[5],
				'g'   => $e[4],
				'p'   => slgb_tk( $e[3] ),
				'm'   => slgb_tk( $e[2] ),
				's'   => slgb_tt( 'd.save', array( 'tk' => slgb_tk( $e[2] - $e[3] ) ) ),
				'dep' => slgb_tt( 'hs.dep', array( 'tk' => slgb_tk( (int) ceil( $e[3] * $pct / 100 ) ) ) ),
				'url' => '',
			);
		}
	}
	foreach ( $items as $i => $it ) {
		$items[ $i ]['lock'] = slgb_tt( 'hs.locked', array( 'g' => slgb_num( $it['g'] ) ) );
		$items[ $i ]['more'] = slgb_tt( 'card.more', array( 'k' => '{k}' ) );
		$items[ $i ]['of']   = slgb_tt( 'stage.joined', array( 'g' => slgb_num( $it['g'] ) ) );
	}
	$f      = $items[0];
	$person = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="9" r="4"/><path d="M4.5 21c.9-4 3.8-6.2 7.5-6.2s6.6 2.2 7.5 6.2z"/></svg>';
	$slots  = str_repeat( '<span class="gb-hs__p">' . $person . '</span>', 10 );
	$burst  = '';
	for ( $i = 0; $i < 12; $i++ ) {
		$burst .= '<i style="--a:' . ( $i * 30 ) . 'deg"></i>';
	}
	$art = $f['img'] ? '<img src="' . esc_url( $f['img'] ) . '" alt="">' : '<svg class="gb-ill" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $f['ill'] . '</svg>';

	$h  = '<div class="gb-hs is-done" id="gb-stage" data-items="' . esc_attr( wp_json_encode( $items ) ) . '" data-num="' . esc_attr( slgb_lang() ) . '">';
	$h .= '<div class="gb-hs__top"><span class="gb-hs__tag">' . ( $live_mode ? '<span class="gb-dot"></span>' . esc_html( slgb_tt( 'hs.live' ) ) : esc_html( slgb_tt( 'hs.how' ) ) ) . '</span>'
		. ( count( $items ) > 1 ? '<span class="gb-hs__pager" aria-hidden="true">' . str_repeat( '<i></i>', count( $items ) ) . '</span>' : '' ) . '</div>';
	$h .= '<div class="gb-hs__swap">';
	$h .= '<div class="gb-hs__deal"><div class="gb-art gb-hs__art' . ( $f['img'] ? ' gb-art--img' : '' ) . '" data-hs-art style="background:linear-gradient(145deg,' . esc_attr( $f['bg'][0] ) . ',' . esc_attr( $f['bg'][1] ) . ')">' . $art . '</div><div><b class="gb-hs__title" data-hs="t">' . esc_html( $f['t'] ) . '</b><span class="gb-hs__dep" data-hs="dep">' . esc_html( $f['dep'] ) . '</span></div></div>';
	$h .= '<div class="gb-hs__prices"><div class="gb-hs__pr gb-hs__pr--mkt"' . ( $f['m'] ? '' : ' hidden' ) . '><small>' . esc_html( slgb_tt( 'hs.mkt' ) ) . '</small><b data-hs="m">' . $f['m'] . '</b></div>'
		. '<div class="gb-hs__pr gb-hs__pr--grp"><small>' . esc_html( slgb_tt( 'd.group' ) ) . '</small><b data-hs="p">' . $f['p'] . '</b><span class="gb-hs__save" data-hs="s">' . esc_html( $f['s'] ) . '</span><span class="gb-hs__lock">' . slgb_icon( 'lock' ) . '<span data-hs="lock">' . esc_html( $f['lock'] ) . '</span></span></div></div>';
	$h .= '</div>';
	$h .= '<div class="gb-hs__people" aria-hidden="true">' . $slots . '<span class="gb-hs__plus" id="gb-hs-plus"></span></div>';
	$h .= '<div class="gb-hs__bar"><i id="gb-hs-fill" style="width:100%"></i><span class="gb-hs__burst" aria-hidden="true">' . $burst . '</span></div>';
	$h .= '<div class="gb-hs__count"><span><b id="gb-sn">' . slgb_num( $f['g'] ) . '</b> <span data-hs="of">' . esc_html( $f['of'] ) . '</span></span><span id="gb-hs-more" data-won="' . esc_attr( slgb_tt( 'card.won' ) ) . '">' . esc_html( slgb_tt( 'card.won' ) ) . '</span></div>';
	$h .= '<ol class="gb-hs__beats">';
	foreach ( array( 1, 2, 3 ) as $i ) {
		$h .= '<li data-beat="' . $i . '"' . ( 3 === $i ? ' class="on"' : '' ) . '><span>' . slgb_num( $i ) . '</span>' . esc_html( slgb_tt( 'hs.b' . $i ) ) . '</li>';
	}
	$h .= '</ol>';
	if ( $live_mode ) {
		$h .= '<a class="gb-hs__link" href="' . esc_url( $f['url'] ) . '" aria-label="' . esc_attr( $f['t'] ) . '"></a>';
	}
	return $h . '</div>';
}

/** Three campaign slides. Staff can replace any text/image/link in Settings. */
function slgb_r_banners() {
	$art = array(
		'a' => '<svg viewBox="0 0 200 200" fill="none" stroke="#E2CE9E" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M108 30H160a10 10 0 0110 10v52L94 168a12 12 0 01-17 0L32 123a12 12 0 010-17z"/><circle cx="142" cy="58" r="10"/><path d="M78 98l36 36M74 128l46-46" stroke="#C2A768"/></svg>',
		'b' => '<svg viewBox="0 0 200 200" fill="none" stroke="#7A5F24" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M40 46h120a12 12 0 0112 12v62a12 12 0 01-12 12H96l-34 26v-26H40a12 12 0 01-12-12V58a12 12 0 0112-12z"/><path d="M100 70v40M80 90h40"/></svg>',
		'c' => '<svg viewBox="0 0 200 200" fill="none" stroke="#14514F" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M100 24 40 48v46c0 38 26 66 60 76 34-10 60-38 60-76V48z"/><path d="M74 98l18 18 36-38"/></svg>',
	);
	$links = array( 'a' => slgb_url( 'home', '', null, 'live' ), 'b' => slgb_url( 'requests' ), 'c' => slgb_url( 'refund' ) );
	$set   = (array) slgb_opt( 'banners' );
	$sl    = '';
	$n     = 0;
	foreach ( array( 'a', 'b', 'c' ) as $i => $k ) {
		$o = isset( $set[ $i ] ) && is_array( $set[ $i ] ) ? $set[ $i ] : array();
		if ( isset( $o['on'] ) && '0' === (string) $o['on'] ) {
			continue;
		}
		$g    = function ( $f, $def ) use ( $o ) {
			$v = slgb_pick( isset( $o[ $f . '_en' ] ) ? $o[ $f . '_en' ] : '', isset( $o[ $f . '_bn' ] ) ? $o[ $f . '_bn' ] : '' );
			return '' !== trim( (string) $v ) ? esc_html( $v ) : $def;
		};
		$link = ! empty( $o['link'] ) ? $o['link'] : $links[ $k ];
		$img  = ! empty( $o['img'] ) ? '<img src="' . esc_url( $o['img'] ) . '" alt="" loading="lazy">' : $art[ $k ];
		$sl  .= '<div class="gb-slide gb-slide--' . $k . '"><div>' . ( 'a' === $k ? '<span class="gb-slide__kick">' . $g( 'k', esc_html( slgb_tt( 'ban.a.k' ) ) ) . '</span>' : '' )
			. '<h3>' . $g( 't', slgb_t( 'ban.' . $k . '.t' ) ) . '</h3><p>' . $g( 'p', slgb_t( 'ban.' . $k . '.p' ) ) . '</p>'
			. '<a class="gb-btn ' . ( 'a' === $k ? 'gb-btn--gold' : 'gb-btn--pri' ) . ' gb-btn--sm" href="' . esc_url( $link ) . '">' . $g( 'b', esc_html( slgb_tt( 'ban.' . $k . '.b' ) ) ) . '</a></div>'
			. '<div class="gb-slide__art' . ( ! empty( $o['img'] ) ? ' gb-slide__art--img' : '' ) . '">' . $img . '</div></div>';
		$n++;
	}
	if ( ! $n ) {
		return '';
	}
	$dots = '';
	for ( $i = 0; $i < $n; $i++ ) {
		$dots .= '<button type="button" aria-label="' . ( $i + 1 ) . '" data-ban="' . $i . '"' . ( 0 === $i ? ' aria-current="true"' : '' ) . '></button>';
	}
	return '<div class="gb-banners gb-rv" id="gb-ban" data-on="0" data-n="' . $n . '"><div class="gb-slides" id="gb-slides">' . $sl . '</div>' . ( $n > 1 ? '<div class="gb-dots2">' . $dots . '</div>' : '' ) . '</div>';
}

function slgb_r_cats( $cats ) {
	if ( count( $cats ) < 2 ) {
		return '';
	}
	$h = '<div class="gb-cats">';
	foreach ( array_slice( $cats, 0, 4, true ) as $slug => $c ) {
		$h .= '<button class="gb-cat gb-rv" type="button" data-cat="' . esc_attr( $slug ) . '" data-jump="live">' . slgb_r_art( $c['d'] ) . '</div><div><b>' . esc_html( slgb_cat_name( $slug ) ) . '</b><span>' . esc_html( slgb_tt( 'cats.n', array( 'n' => slgb_num( $c['n'] ) ) ) ) . '</span></div></button>';
	}
	return $h . '</div>';
}

/** Real numbers only — and only once they are big enough to mean something. */
function slgb_r_stats( $live ) {
	$joined = 0;
	$saved  = 0;
	foreach ( $live as $d ) {
		$joined += $d['n'];
		$saved  += max( 0, $d['mkt'] - $d['price'] ) * $d['n'];
	}
	if ( $joined < (int) slgb_opt( 'stats_min' ) ) {
		return '';
	}
	return '<div class="gb-stats gb-rv">'
		. '<div class="gb-stat"><span class="gb-stat__ic">' . slgb_icon( 'tag' ) . '</span><b data-to="' . count( $live ) . '">' . slgb_num( count( $live ) ) . '</b><span>' . esc_html( slgb_tt( 'st.deals' ) ) . '</span></div>'
		. '<div class="gb-stat"><span class="gb-stat__ic">' . slgb_icon( 'users' ) . '</span><b data-to="' . $joined . '">' . slgb_num( $joined ) . '</b><span>' . esc_html( slgb_tt( 'st.joined' ) ) . '</span></div>'
		. '<div class="gb-stat"><span class="gb-stat__ic">' . slgb_icon( 'wallet' ) . '</span><b data-to="' . (int) $saved . '" data-tk="1">' . slgb_tk( $saved ) . '</b><span>' . esc_html( slgb_tt( 'st.saved' ) ) . '</span></div>'
		. '<div class="gb-stat"><span class="gb-stat__ic">' . slgb_icon( 'back' ) . '</span><b>' . esc_html( slgb_tt( 'st.ref.v' ) ) . '</b><span>' . esc_html( slgb_tt( 'st.ref' ) ) . '</span></div></div>';
}

function slgb_r_reqlist( $list ) {
	$h   = '<div class="gb-reqs">';
	$top = max( 1, max( array_map( function ( $r ) {
		return (int) $r['v'];
	}, $list ) ) );
	foreach ( $list as $r ) {
		$pill = 'planned' === $r['st'] ? '<span class="gb-pill gb-pill--gold">' . esc_html( slgb_tt( 'req.st.planned' ) ) . '</span>'
			: ( 'live' === $r['st'] ? '<span class="gb-pill gb-pill--gold">' . esc_html( slgb_tt( 'req.st.live' ) ) . '</span>' : '<span class="gb-pill">' . esc_html( slgb_tt( 'req.st.open' ) ) . '</span>' );
		$title = esc_html( slgb_pick( $r['en'], $r['bn'] ) );
		if ( 'live' === $r['st'] && $r['deal'] ) {
			$title = '<a href="' . esc_url( slgb_url( 'deal', $r['deal'] ) ) . '">' . $title . '</a>';
		}
		$h .= '<div class="gb-req"><button class="gb-vote" type="button" data-vote="' . (int) $r['id'] . '" aria-pressed="false" aria-label="' . esc_attr( slgb_tt( 'req.want' ) ) . '">' . slgb_icon( 'up' ) . '<b>' . slgb_num( $r['v'] ) . '</b></button>'
			. '<div><div class="gb-req__t">' . $title . '</div><div class="gb-req__m">' . slgb_t( 'req.votes', array( 'n' => slgb_num( $r['v'] ) ) ) . '</div><span class="gb-req__bar"><i style="width:' . round( $r['v'] / $top * 100 ) . '%"></i></span></div>' . $pill . '</div>';
	}
	return $h . '</div>';
}

/** Requests turning into a deal: three vote bars rising, ending in a parcel. */
function slgb_ask_art() {
	return '<svg viewBox="0 0 240 200" fill="none" stroke-linecap="round" stroke-linejoin="round">'
		. '<rect x="20" y="20" width="200" height="160" rx="22" fill="#EAF2EF"/>'
		. '<g class="gb-aa__bars"><rect class="b1" x="48" y="96" width="30" height="60" rx="8" fill="#2E8A83"/><rect class="b2" x="92" y="76" width="30" height="80" rx="8" fill="#1D6B66"/><rect class="b3" x="136" y="52" width="30" height="104" rx="8" fill="#14514F"/></g>'
		. '<g stroke="#fff" stroke-width="3"><path d="M63 112v-10m-5 5l5-5 5 5"/><path d="M107 92v-10m-5 5l5-5 5 5"/><path d="M151 68v-10m-5 5l5-5 5 5"/></g>'
		. '<g class="gb-aa__box"><path d="M178 52l24-12 24 12v26l-24 12-24-12z" fill="#F6F0E1" stroke="#C2A768" stroke-width="3"/><path d="M178 52l24 12 24-12M202 64v26" stroke="#C2A768" stroke-width="3"/></g>'
		. '<path d="M40 162h160" stroke="#C9DBD6" stroke-width="3"/>'
		. '<g class="gb-aa__spark" fill="#C2A768"><circle cx="196" cy="28" r="4"/><circle cx="222" cy="38" r="3"/><circle cx="184" cy="20" r="2.5"/></g>'
		. '</svg>';
}

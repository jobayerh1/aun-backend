<?php
/**
 * My orders (phone sign-in), the single-order page from SMS links, and the
 * order timeline shared with the tracking page.
 */
defined( 'ABSPATH' ) || exit;

/** Import-journey timeline rows for one order. */
function slgb_order_tl( $order ) {
	$lang = slgb_lang();
	$dt   = function ( $k ) use ( $order ) {
		$t = (int) $order->get_meta( $k );
		return $t ? slgb_date( $t ) : '';
	};
	$full = 'full' === $order->get_meta( '_slgb_mode' );
	$rows = array( array( $full ? 'o.tl.joinfull' : slgb_t( 'o.tl.join', array( 'pct' => slgb_num( (int) $order->get_meta( '_slgb_pct' ) ) ) ), 'd', $dt( '_slgb_t_join' ) ) );
	$end  = $order->get_meta( '_slgb_end' );

	if ( $end ) {
		$first = 'fail' === $end ? 'o.tl.fail' : ( 'cancel' === $end ? 'o.tl.cancel' : 'o.release' );
		$rows[] = array( $first, 'd', $dt( 'fail' === $end ? '_slgb_t_fail' : ( 'cancel' === $end ? '_slgb_t_cancel' : '_slgb_t_release' ) ) );
		if ( $order->get_meta( '_slgb_t_refi' ) ) {
			$rows[] = array( 'o.tl.refi', 'd', $dt( '_slgb_t_refi' ) );
			$rows[] = array( 'o.tl.refd', $order->get_meta( '_slgb_t_refd' ) ? 'd' : 'n', $dt( '_slgb_t_refd' ) );
		}
		return $rows;
	}

	$d   = slgb_deal( (int) $order->get_meta( '_slgb_deal' ) );
	$log = $d ? $d['stage_log'] : array();
	$sd  = function ( $k ) use ( $log ) {
		return isset( $log[ $k ]['t'] ) ? slgb_date( $log[ $k ]['t'] ) . ( ! empty( $log[ $k ]['note'] ) ? ' · ' . esc_html( $log[ $k ]['note'] ) : '' ) : '';
	};
	$goal = (bool) $order->get_meta( '_slgb_t_goal' );
	$rows[] = array( 'o.tl.goal', $goal ? 'd' : 'n', $dt( '_slgb_t_goal' ) );
	if ( $order->get_meta( '_slgb_t_diff' ) ) {
		$rows[] = array( 'o.tl.diff', 'd', $dt( '_slgb_t_diff' ) . ' · ' . slgb_tk( (float) $order->get_meta( '_slgb_diff' ) ) );
	}
	$paid = $order->has_status( array( 'gb-paid', 'processing', 'completed' ) );
	if ( ! $full ) {
		$rows[] = array( 'o.tl.bal', $paid ? 'd' : ( $goal ? 'n' : '' ), $paid ? $dt( '_slgb_t_bal' ) : '' );
	}
	$stages = array( 'ordered' => 'o.tl.ord', 'shipped' => 'o.tl.ship', 'customs' => 'o.tl.cus', 'dhaka' => 'o.tl.dhaka' );
	$cur    = $d ? $d['stage'] : '';
	$keys   = array_keys( slgb_stages() );
	$ci     = array_search( $cur, $keys, true );
	$now    = $paid;
	foreach ( $stages as $k => $label ) {
		$ki = array_search( $k, $keys, true );
		$done = $paid && false !== $ci && $ci >= $ki;
		$st   = $done ? 'd' : ( $now ? 'n' : '' );
		if ( ! $done ) {
			$now = false;
		}
		$rows[] = array( $label, $st, $done ? $sd( $k ) : '' );
	}
	$rows[] = array( 'o.tl.del', $order->has_status( 'completed' ) ? 'd' : ( $now ? 'n' : '' ), $order->has_status( 'completed' ) && $order->get_date_completed() ? slgb_date( $order->get_date_completed()->getTimestamp() ) : '' );
	return $rows;
}

/**
 * The order's journey as a short stepper: [ [label key, icon, state d|n|x|''], ... ].
 * Normal: Joined → Goal → Paid → Ordered → On the way → Delivered.
 * Ended early: Joined → Closed/Cancelled/Released → Refund started → Refunded.
 */
function slgb_order_steps( $order ) {
	$end = $order->get_meta( '_slgb_end' );
	if ( $end ) {
		$closed = 'fail' === $end ? 'st.closed' : ( 'cancel' === $end ? 'st.cancelled' : 'st.released' );
		$refi   = (bool) $order->get_meta( '_slgb_t_refi' );
		$refd   = (bool) $order->get_meta( '_slgb_t_refd' );
		return array(
			array( 'st.joined', 'bag', 'd' ),
			array( $closed, 'x', 'x' ),
			array( 'st.refi', 'back', $refi ? ( $refd ? 'd' : 'n' ) : '' ),
			array( 'st.refd', 'check', $refd ? 'd' : '' ),
		);
	}
	$s     = $order->get_status();
	$d     = slgb_deal( (int) $order->get_meta( '_slgb_deal' ) );
	$stage = $d ? $d['stage'] : '';
	$keys  = array_keys( slgb_stages() );
	$si    = array_search( $stage, $keys, true );
	$paid  = in_array( $s, array( 'gb-paid', 'processing', 'completed' ), true );
	$level = 0;                                   // index of the step in progress
	if ( in_array( $s, array( 'pending', 'failed' ), true ) ) {
		$level = 0;
	} elseif ( 'gb-joined' === $s ) {
		$level = 1;
	} elseif ( 'gb-balance' === $s ) {
		$level = 2;
	} elseif ( 'completed' === $s ) {
		$level = 6;
	} elseif ( $paid ) {
		$level = 3;
		if ( false !== $si && $si >= array_search( 'ordered', $keys, true ) ) {
			$level = 4;
		}
		if ( false !== $si && $si >= array_search( 'shipped', $keys, true ) || slgb_tracking_id( $order ) ) {
			$level = 5;
		}
	}
	$steps = array( array( 'st.joined', 'bag' ), array( 'st.goal', 'users' ), array( 'st.paid', 'wallet' ), array( 'st.ordered', 'doc' ), array( 'st.way', 'truck' ), array( 'st.del', 'check' ) );
	foreach ( $steps as $i => $x ) {
		$steps[ $i ][2] = $i < $level ? 'd' : ( $i === $level ? 'n' : '' );
	}
	return $steps;
}

function slgb_r_steps( $steps ) {
	$done = 0;
	foreach ( $steps as $x ) {
		$done += ( 'd' === $x[2] || 'x' === $x[2] ) ? 1 : 0;
	}
	$n   = count( $steps );
	$f   = $n > 1 ? min( 1, $done / ( $n - 1 ) ) : 0; // line reaches the step in progress
	$h   = '<ol class="gb-steps" style="--n:' . $n . ';--gb-p-n:' . round( $f, 3 ) . '">';
	foreach ( $steps as $x ) {
		$cls = 'd' === $x[2] ? 'is-done' : ( 'n' === $x[2] ? 'is-now' : ( 'x' === $x[2] ? 'is-bad' : '' ) );
		$h  .= '<li class="' . $cls . '"><span class="gb-steps__i">' . slgb_icon( 'd' === $x[2] ? 'check' : $x[1] ) . '</span><span class="gb-steps__l">' . esc_html( slgb_tt( $x[0] ) ) . '</span></li>';
	}
	return $h . '</ol>';
}

/** One order card. $key = SMS link key (lets an anonymous visitor act on it). */
function slgb_r_order( $order, $key = '' ) {
	$d     = slgb_deal( (int) $order->get_meta( '_slgb_deal' ) );
	$title = $d ? slgb_deal_title( $d ) : '';
	list( $st, $pill, $cls ) = slgb_o_state( $order );
	$qty   = (int) $order->get_meta( '_slgb_qty' );
	$unit  = slgb_o_unit( $order );
	$fee   = (float) $order->get_meta( '_slgb_fee' );
	$paid  = slgb_o_paid( $order );
	$refd  = slgb_o_refunded( $order );
	$due   = slgb_o_due( $order );
	$id    = $order->get_id();
	$GLOBALS['slgb_ctx'] = array( 'pct' => (int) $order->get_meta( '_slgb_pct' ), 'bdays' => (int) $order->get_meta( '_slgb_bdays' ) );

	$h  = '<article class="gb-order gb-order--' . esc_attr( $st ) . '" id="order-' . $id . '" data-ost="' . esc_attr( $st ) . '">';
	$h .= '<div class="gb-order__h">' . ( $d ? slgb_r_art( $d ) : slgb_art_open( '', 'box', slgb_bg_for( $id ) ) ) . '</div>';
	$h .= '<div class="gb-order__ttl"><div class="gb-order__t">' . ( $d ? '<a href="' . esc_url( slgb_url( 'deal', $d['id'] ) ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ) ) . '</div>';
	$h .= '<div class="gb-order__id">GB-' . $id . ' · ' . esc_html( slgb_tt( 'trk.placed', array( 'd' => slgb_date( $order->get_date_created()->getTimestamp() ) ) ) ) . ( $qty > 1 ? ' · ' . esc_html( slgb_tt( 'o.qty' ) ) . ' ' . slgb_num( $qty ) : '' ) . '</div></div>';
	$h .= '<span class="gb-pill ' . esc_attr( $cls ) . '">' . esc_html( slgb_tt( $pill ) ) . '</span></div>';

	if ( 'unpaid' !== $st ) {
		$h .= '<div class="gb-order__steps">' . slgb_r_steps( slgb_order_steps( $order ) ) . '</div>';
	}

	// Money
	$lines = array( array( esc_html( slgb_tt( 'o.price' ) ), slgb_tk( $unit ) . ( $qty > 1 ? ' × ' . slgb_num( $qty ) : '' ) ) );
	if ( $fee > 0 ) {
		$lines[] = array( esc_html( slgb_tt( 's.del' ) ), slgb_tk( $fee ) );
	} elseif ( $order->get_meta( '_slgb_pickup' ) ) {
		$lines[] = array( esc_html( slgb_tt( 's.del' ) ), esc_html( slgb_tt( 'trk.pickup' ) ) );
	}
	if ( $paid > 0 ) {
		$lines[] = array( esc_html( slgb_tt( 'o.paid' ) ), slgb_tk( $paid ) );
	}
	if ( $refd > 0 ) {
		$lines[] = array( esc_html( slgb_tt( 'o.st.ref' ) ), '− ' . slgb_tk( $refd ) );
	}
	if ( in_array( $st, array( 'wait', 'pay', 'unpaid' ), true ) ) {
		$left    = 'unpaid' === $st ? $due : max( 0, slgb_o_total( $order ) - slgb_o_net( $order ) );
		$lines[] = array( esc_html( slgb_tt( 'unpaid' === $st ? 's.total' : 'o.left' ) ), slgb_tk( $left ), 'gb-tot' );
	}
	$side = '';
	if ( 'wait' === $st && $d ) {
		$side = '<span class="gb-k">' . esc_html( slgb_tt( 'o.prog' ) ) . '</span>' . slgb_r_bar( $d ) . '<div class="gb-prog__meta"><span>' . slgb_t( 'card.joined', array( 'n' => slgb_num( $d['n'] ), 'g' => slgb_num( $d['goal'] ) ) ) . '</span>' . ( $d['ends'] ? '<span>' . esc_html( wp_strip_all_tags( slgb_left_label( $d['ends'] ) ) ) . '</span>' : '' ) . '</div>';
	} elseif ( 'unpaid' !== $st ) {
		$side = '<details class="gb-hist"><summary>' . esc_html( slgb_tt( 'o.hist' ) ) . '</summary>' . slgb_r_tl( slgb_order_tl( $order ) ) . '</details>';
	}
	$h .= '<div class="gb-order__b"><div class="gb-stack">' . slgb_r_lines( $lines ) . '</div><div class="gb-stack">' . $side . '</div></div>';

	// What to do now
	$btn_attr = ' data-order="' . $id . '"' . ( $key ? ' data-key="' . esc_attr( $key ) . '"' : '' );
	$alert    = '';
	if ( 'wait' === $st && $d ) {
		$more  = max( 0, $d['goal'] - $d['n'] );
		$alert = '<div class="gb-alert gb-alert--ok"><p>' . ( $more ? slgb_t( 'o.wait.alert', array( 'k' => slgb_num( $more ), 'date' => $d['ends'] ? slgb_date( $d['ends'] ) : '—' ) ) : esc_html( slgb_tt( 'card.won2', array( 'n' => slgb_num( $d['n'] ) ) ) ) ) . ( 'full' === $order->get_meta( '_slgb_mode' ) ? ' ' . esc_html( slgb_tt( 'o.full.alert' ) ) : '' ) . '</p>'
			. '<div class="gb-order__acts"><button type="button" class="gb-btn gb-btn--ghost gb-btn--sm" data-copy="' . esc_attr( slgb_url( 'deal', $d['id'] ) ) . '">' . slgb_icon( 'link' ) . esc_html( slgb_tt( 'spot.share' ) ) . '</button>'
			. ( slgb_customer_can_cancel( $order ) ? '<button class="gb-btn gb-btn--ghost gb-btn--sm" type="button" data-cancel' . $btn_attr . '>' . esc_html( slgb_tt( 'o.cancel' ) ) . '</button>' : '' ) . '</div></div>';
	} elseif ( 'pay' === $st ) {
		$alert = '<div class="gb-alert"><p>' . slgb_t( 'o.pay.alert', array( 'tk' => slgb_tk( $due ), 'date' => slgb_date( (int) $order->get_meta( '_slgb_bal_due' ) ) ) ) . '</p><button class="gb-btn gb-btn--pri gb-btn--sm" type="button" data-pay' . $btn_attr . '>' . slgb_icon( 'lock' ) . esc_html( slgb_tt( 'o.paynow', array( 'tk' => slgb_tk( $due ) ) ) ) . '</button></div>';
	} elseif ( 'unpaid' === $st ) {
		$can   = $d && slgb_deal_open( $d ) && $order->has_status( 'pending' );
		$alert = '<div class="gb-alert"><p>' . esc_html( slgb_tt( 'o.unpaid.alert' ) ) . '</p>' . ( $can ? '<button class="gb-btn gb-btn--pri gb-btn--sm" type="button" data-pay' . $btn_attr . '>' . esc_html( slgb_tt( 'o.paynow', array( 'tk' => slgb_tk( $due ) ) ) ) . '</button>' : '' ) . '</div>';
	} elseif ( 'refing' === $st ) {
		$alert = '<div class="gb-alert gb-alert--ok"><p>' . slgb_t( 'o.refing.alert', array( 'tk' => slgb_tk( $refd ) ) ) . '</p></div>';
	} elseif ( 'refd' === $st ) {
		$alert = '<div class="gb-alert gb-alert--ok"><p>' . slgb_t( 'o.refd.alert', array( 'tk' => slgb_tk( slgb_o_refunded( $order, true ) ), 'date' => $order->get_meta( '_slgb_t_refd' ) ? slgb_date( (int) $order->get_meta( '_slgb_t_refd' ) ) : '' ) ) . '</p></div>';
	} elseif ( in_array( $st, array( 'ready', 'ship' ), true ) ) {
		$alert = '<div class="gb-alert gb-alert--ok"><p>' . esc_html( slgb_tt( 'o.ready.alert' ) ) . '</p><a class="gb-btn gb-btn--ghost gb-btn--sm" href="' . esc_url( add_query_arg( 'q', 'GB-' . $id, slgb_url( 'track' ) ) ) . '">' . slgb_icon( 'truck' ) . esc_html( slgb_tt( 'o.track' ) ) . '</a></div>';
	} elseif ( 'done' === $st ) {
		$alert = slgb_r_issue_block( $order, $key );
	}
	unset( $GLOBALS['slgb_ctx'] );
	return $h . $alert . '</article>';
}

/** Phone sign-in form (used on the orders page). */
function slgb_r_signin() {
	$social = slgb_social_buttons();
	return '<div class="gb-box gb-signin" data-signin style="max-width:440px"><h3 style="font-family:var(--sans);font-weight:700;font-size:1.1rem">' . esc_html( slgb_tt( 'o.signin.h' ) ) . '</h3>'
		. ( $social ? '<div class="gb-social">' . $social . '</div><div class="gb-or"><span>' . esc_html( slgb_tt( 's.or.phone' ) ) . '</span></div>' : '<p class="gb-hint">' . esc_html( slgb_tt( 's.signin.p' ) ) . '</p>' )
		. '<div data-signin-body></div></div>';
}

/** Signed in with Google / Facebook but no phone yet: confirm it once. */
function slgb_r_confirm_phone() {
	return '<div class="gb-box gb-signin" data-signin data-confirm style="max-width:480px;margin-bottom:18px"><h3 style="font-family:var(--sans);font-weight:700;font-size:1.1rem">' . esc_html( slgb_tt( 'o.confirm.h' ) ) . '</h3>'
		. '<p class="gb-hint">' . esc_html( slgb_tt( 's.confirm.p' ) ) . '</p><div data-signin-body></div></div>';
}

/** /o/{id}/{key}/ — one order, from an SMS or the payment return. */
function slgb_page_order_link() {
	$key   = (string) get_query_var( 'slgb_okey' );
	$order = slgb_order_by_link( get_query_var( 'slgb_oid' ), $key );
	if ( ! $order ) {
		return slgb_page_404();
	}
	$h  = '<section class="gb-sec"><div class="gb-wrap" style="max-width:820px">';
	$h .= '<div class="gb-head"><div><p class="gb-eyebrow">' . esc_html( slgb_tt( 'o.view' ) ) . '</p><h2>GB-' . $order->get_id() . '</h2></div><a class="gb-btn gb-btn--ghost gb-btn--sm" href="' . esc_url( slgb_url( 'account' ) ) . '">' . esc_html( slgb_tt( 'acct.me' ) ) . '</a></div>';
	$h .= slgb_r_paybanner( $order );
	$h .= '<div class="gb-orders">' . slgb_r_order( $order, $key ) . '</div></div></section>';
	return $h;
}

/** After returning from SSLCommerz: "You're in!" or "didn't go through". */
function slgb_r_paybanner( $order ) {
	if ( ! $order ) {
		return '';
	}
	if ( isset( $_GET['paid'] ) ) { // phpcs:ignore
		$d    = slgb_deal( (int) $order->get_meta( '_slgb_deal' ) );
		$need = $d ? max( 0, $d['goal'] - $d['n'] ) : 0;
		$url  = $d ? slgb_url( 'deal', $d['id'] ) : '';
		$last = slgb_o_payments( $order );
		$last = $last ? end( $last ) : null;
		return '<div class="gb-box gb-done" style="margin-bottom:18px"><div class="gb-done__ic">' . slgb_icon( 'check' ) . '</div><h3>' . esc_html( slgb_tt( 's.done' ) ) . '</h3>'
			. '<p>' . slgb_t( 's.done.p', array( 'id' => 'GB-' . $order->get_id(), 'tk' => slgb_tk( $last ? $last['amount'] : slgb_o_paid( $order ) ) ) ) . '</p>'
			. ( $need && $order->has_status( 'gb-joined' ) ? '<p class="gb-hint">' . slgb_t( 's.done.need', array( 'k' => slgb_num( $need ) ) ) . '</p>' : '' )
			. ( $url ? '<div class="gb-share" style="justify-content:center"><a href="https://wa.me/?text=' . rawurlencode( $url ) . '" target="_blank" rel="noopener">' . slgb_icon( 'wa' ) . 'WhatsApp</a><a href="https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $url ) . '" target="_blank" rel="noopener">' . slgb_icon( 'fb' ) . 'Facebook</a><button type="button" data-copy="' . esc_attr( $url ) . '">' . slgb_icon( 'link' ) . esc_html( slgb_tt( 'd.copy' ) ) . '</button></div>' : '' )
			. '</div>';
	}
	if ( isset( $_GET['payfail'] ) || isset( $_GET['payerr'] ) ) { // phpcs:ignore
		return '<div class="gb-alert" style="margin-bottom:18px"><p><b>' . esc_html( slgb_tt( 's.fail' ) ) . '</b> ' . esc_html( slgb_tt( 's.fail.p', array( 'm' => slgb_num( slgb_opt( 'unpaid_minutes' ) ) ) ) ) . '</p></div>';
	}
	return '';
}

/**
 * Delivered order: the latest problem report's status (if any) and the
 * "Report a problem" button while the 7-day cover or the warranty lasts.
 */
function slgb_r_issue_block( $order, $key = '' ) {
	$w    = slgb_issue_window( $order );
	$last = slgb_issue_latest( $order->get_id() );
	$h    = '';
	if ( $last ) {
		$state = (string) get_post_meta( $last, '_slgb_state', true );
		$reply = (string) get_post_meta( $last, '_slgb_reply', true );
		$pill  = array( 'new' => array( 'rp.st.new', 'gb-pill--gold' ), 'reviewing' => array( 'rp.st.reviewing', 'gb-pill--gold' ), 'resolved' => array( 'rp.st.resolved', '' ), 'declined' => array( 'rp.st.declined', 'gb-pill--muted' ) );
		$p     = isset( $pill[ $state ] ) ? $pill[ $state ] : $pill['new'];
		$h    .= '<div class="gb-issue"><div class="gb-issue__h">' . slgb_icon( 'help' ) . '<b>' . esc_html( slgb_tt( 'rp.yours', array( 'n' => 'R-' . $last ) ) ) . '</b><span class="gb-pill ' . $p[1] . '">' . esc_html( slgb_tt( $p[0] ) ) . '</span></div>'
			. '<p class="gb-issue__t">' . esc_html( slgb_tt( 'rp.t.' . get_post_meta( $last, '_slgb_type', true ) ) ) . ' · ' . esc_html( slgb_date( get_post_time( 'U', true, $last ) ) ) . '</p>'
			. ( $reply ? '<div class="gb-issue__reply"><small>' . esc_html( slgb_tt( 'rp.reply' ) ) . '</small>' . nl2br( esc_html( $reply ) ) . '</div>' : '<p class="gb-hint">' . esc_html( slgb_tt( 'rp.wait' ) ) . '</p>' )
			. '</div>';
	}
	$btn = '';
	if ( $w['ok'] ) {
		$btn = '<button class="gb-btn gb-btn--ghost gb-btn--sm" type="button" data-report="' . (int) $order->get_id() . '"' . ( $key ? ' data-key="' . esc_attr( $key ) . '"' : '' ) . '>' . slgb_icon( 'help' ) . esc_html( slgb_tt( 'rp.btn' ) ) . '</button>';
	}
	$note = '';
	if ( $w['ok'] || 'open' === $w['why'] ) {
		$note = $w['within7'] ? slgb_tt( 'rp.until7', array( 'd' => slgb_date( $w['until7'] ) ) ) : '';
		if ( $w['until'] > $w['until7'] ) {
			$note .= ( $note ? ' · ' : '' ) . slgb_tt( 'rp.untilw', array( 'd' => slgb_date( $w['until'], null, true ) ) );
		}
	} elseif ( 'expired' === $w['why'] ) {
		$note = slgb_tt( 'rp.expired' );
	}
	return $h . '<div class="gb-alert gb-alert--ok"><p>' . esc_html( slgb_tt( 'o.done.alert' ) ) . ( $note ? ' <span class="gb-hint">' . esc_html( $note ) . '</span>' : '' ) . '</p>' . $btn . '</div>';
}

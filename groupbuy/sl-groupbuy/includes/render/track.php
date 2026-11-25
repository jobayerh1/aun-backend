<?php
/**
 * Track page: one search box; the result shows the whole journey as a
 * stepper, then the group-buy (import) and Pathao (courier) details side by side.
 * Signed-in customers get one-tap chips for their own orders (filled by the script).
 */
defined( 'ABSPATH' ) || exit;

function slgb_page_track() {
	$q  = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore
	$h  = '<section class="gb-sec gb-trkp"><div class="gb-wrap">';
	$h .= '<div class="gb-trk__hero"><div class="gb-trk__copy"><p class="gb-eyebrow">' . esc_html( slgb_tt( 'trk.eyebrow' ) ) . '</p><h1 class="gb-h2">' . esc_html( slgb_tt( 'trk.h' ) ) . '</h1><p>' . esc_html( slgb_tt( 'trk.p' ) ) . '</p>';
	$h .= '<form class="gb-trk__form2" id="gb-trkform" novalidate><label class="gb-sr" for="gb-tq">' . esc_html( slgb_tt( 'trk.label' ) ) . '</label><div class="gb-search gb-search--lg">' . slgb_icon( 'truck' ) . '<input id="gb-tq" name="q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr( slgb_tt( 'trk.ph' ) ) . '" autocomplete="off" inputmode="text"><button class="gb-btn gb-btn--pri" type="submit">' . esc_html( slgb_tt( 'trk.btn' ) ) . '</button></div>';
	$h .= '<div class="gb-trk__mine" data-trk-mine hidden><span>' . esc_html( slgb_tt( 'trk.mine' ) ) . '</span></div>';
	$h .= '<p class="gb-hint">' . slgb_icon( 'lock' ) . ' ' . esc_html( slgb_tt( 'trk.hint' ) ) . '</p></form></div>';
	$h .= '<div class="gb-trk__art" aria-hidden="true">' . slgb_track_art() . '</div></div>';

	$h .= '<div id="gb-trkres" aria-live="polite"></div>';

	// How the two journeys work
	$h .= '<div class="gb-trk__how">';
	foreach ( array( array( 'bag', 'trk.j1', 'trk.j1p' ), array( 'truck', 'trk.j2', 'trk.j2p' ), array( 'chat', 'trk.j3', 'trk.j3p' ) ) as $x ) {
		$h .= '<div class="gb-trk__hi"><span class="gb-acc__ic">' . slgb_icon( $x[0] ) . '</span><div><b>' . esc_html( slgb_tt( $x[1] ) ) . '</b><span>' . esc_html( slgb_tt( $x[2] ) ) . '</span></div></div>';
	}
	return $h . '</div></div></section>';
}

/** A parcel moving along a road from a ship to a house. */
function slgb_track_art() {
	return '<svg viewBox="0 0 320 200" fill="none" stroke-linecap="round" stroke-linejoin="round">'
		. '<path d="M20 150h280" stroke="#DCEAE6" stroke-width="10"/>'
		. '<path class="gb-ta__dash" d="M20 150h280" stroke="#fff" stroke-width="2" stroke-dasharray="10 12"/>'
		. '<g stroke="#14514F" stroke-width="3"><path d="M24 118h52l-8 14H32z" fill="#EAF2EF"/><path d="M40 118V98h18v20M58 104h10"/></g>'
		. '<g stroke="#14514F" stroke-width="3"><path d="M250 112l26-20 26 20v26h-52z" fill="#F6F0E1"/><path d="M270 138v-14h12v14"/></g>'
		. '<g class="gb-ta__van"><g stroke="#0E2624" stroke-width="3"><path d="M0 0h46v30H0z" fill="#fff"/><path d="M46 10h16l10 10v10H46z" fill="#C2A768"/><circle cx="14" cy="34" r="6" fill="#fff"/><circle cx="58" cy="34" r="6" fill="#fff"/></g><path d="M10 12h26M10 20h18" stroke="#2E8A83" stroke-width="3"/></g>'
		. '<g class="gb-ta__pin" stroke="#C2A768" stroke-width="3"><path d="M276 54c0 14-16 28-16 28s-16-14-16-28a16 16 0 0132 0z" fill="#fff"/><circle cx="260" cy="54" r="5"/></g>'
		. '</svg>';
}

/** Result card (returned by AJAX). Personal details are masked. */
function slgb_r_track_result( $order ) {
	$d     = slgb_deal( (int) $order->get_meta( '_slgb_deal' ) );
	$title = $d ? slgb_deal_title( $d ) : '';
	list( , $pill, $cls ) = slgb_o_state( $order );
	$tid   = slgb_tracking_id( $order );
	$GLOBALS['slgb_ctx'] = array( 'pct' => (int) $order->get_meta( '_slgb_pct' ), 'bdays' => (int) $order->get_meta( '_slgb_bdays' ) );

	$courier = '';
	if ( $tid ) {
		$data = '' === (string) $order->get_meta( '_slgb_courier' ) ? slgb_pathao_data( $tid ) : null; // live status: Pathao only
		$cr   = $data ? slgb_courier_rows( $data, slgb_lang() ) : null;
		if ( $cr ) {
			$pill    = $cr[1];
			$cls     = 'gb-pill--gold';
			$courier = '<div class="gb-hint">' . esc_html( slgb_tt( 'trk.pid' ) ) . ' <b>' . esc_html( $tid ) . '</b></div>' . slgb_r_tl( $cr[0] );
		} else {
			$courier = '<div class="gb-hint">' . esc_html( slgb_tt( 'trk.pid' ) ) . ' <b>' . esc_html( $tid ) . '</b></div><p class="gb-hint">' . esc_html( slgb_tt( 'trk.nolive' ) ) . '</p>';
		}
	} else {
		$courier = '<div class="gb-trk__wait">' . slgb_icon( 'truck' ) . '<p>' . esc_html( slgb_tt( $order->get_meta( '_slgb_pickup' ) ? 'trk.pickup' : 'trk.none' ) ) . '</p></div>';
	}

	$paid  = slgb_o_paid( $order ) - slgb_o_refunded( $order );
	$total = slgb_o_total( $order );
	$name  = slgb_mask_name( $order->get_billing_first_name(), $order->get_billing_last_name() );
	$where = $order->get_meta( '_slgb_pickup' ) ? slgb_tt( 'trk.pickup' ) : $order->get_billing_state();

	$h  = '<div class="gb-trk__res">';
	$h .= '<div class="gb-res__h">' . ( $d ? slgb_r_art( $d ) . '</div>' : '' ) . '<div><div class="gb-order__id">GB-' . $order->get_id() . ' · ' . esc_html( slgb_tt( 'trk.placed', array( 'd' => slgb_date( $order->get_date_created()->getTimestamp() ) ) ) ) . '</div><div class="gb-order__t">' . esc_html( $title ) . '</div></div><span class="gb-pill ' . esc_attr( $cls ) . '">' . esc_html( slgb_tt( $pill ) ) . '</span></div>';
	$h .= '<div class="gb-order__steps">' . slgb_r_steps( slgb_order_steps( $order ) ) . '</div>';
	$h .= '<div class="gb-phases"><div class="gb-phase"><div class="gb-phase__h">' . slgb_icon( 'bag' ) . esc_html( slgb_tt( 'trk.import' ) ) . '</div>' . slgb_r_tl( slgb_order_tl( $order ) ) . '</div>';
	$h .= '<div class="gb-phase"><div class="gb-phase__h">' . slgb_icon( 'truck' ) . esc_html( slgb_tt( 'trk.courier' ) ) . '</div>' . $courier . '</div></div>';
	$h .= '<div class="gb-mini"><div><span>' . esc_html( slgb_tt( 'trk.to' ) ) . '</span>' . esc_html( $name . ' · ' . slgb_mask_phone( $order->get_billing_phone() ) . ' · ' . $where ) . '</div><div><span>' . esc_html( slgb_tt( 'trk.paidk' ) ) . '</span>' . esc_html( $paid + 0.5 >= $total ? slgb_tt( 'trk.paid', array( 'tk' => slgb_tk( $paid ) ) ) : slgb_tt( 'trk.paidpart', array( 'tk' => slgb_tk( max( 0, $paid ) ) ) ) ) . '</div></div>';
	if ( $tid ) {
		$h .= '<div style="padding:0 18px 18px"><a class="gb-btn gb-btn--ghost gb-btn--sm" href="' . esc_url( 'https://merchant.pathao.com/public-tracking?consignment_id=' . rawurlencode( $tid ) ) . '" target="_blank" rel="noopener">' . esc_html( slgb_tt( 'trk.ext' ) ) . '</a></div>';
	}
	unset( $GLOBALS['slgb_ctx'] );
	return $h . '</div>';
}

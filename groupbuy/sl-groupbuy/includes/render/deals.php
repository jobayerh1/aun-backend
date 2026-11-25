<?php
/**
 * /deals/ — every deal in one place: Live, Coming soon and Ended tabs,
 * category filter and sorting. Without the script all cards simply show.
 */
defined( 'ABSPATH' ) || exit;

function slgb_page_deals() {
	$live  = slgb_deal_ids( array( 'open', 'won' ) );
	$soon  = slgb_deal_ids( array( 'soon' ), 30 );
	$ended = slgb_deal_ids( array( 'success', 'failed' ), 30 );
	usort( $ended, function ( $a, $b ) {
		return $b['ends'] - $a['ends'];
	} );
	$all = array_merge( $live, $soon, $ended );

	$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : ''; // phpcs:ignore
	if ( ! in_array( $tab, array( 'live', 'soon', 'ended' ), true ) ) {
		$tab = $live ? 'live' : ( $soon ? 'soon' : 'ended' );
	}
	$cat = isset( $_GET['cat'] ) ? sanitize_title( wp_unslash( $_GET['cat'] ) ) : 'all'; // phpcs:ignore

	$cats = array();
	foreach ( $all as $d ) {
		foreach ( $d['cats'] as $c ) {
			$cats[ $c ] = true;
		}
	}

	$h  = '<section class="gb-sec"><div class="gb-wrap" id="gb-all" data-tab="' . esc_attr( $tab ) . '" data-cat="' . esc_attr( $cat ) . '">';
	$h .= '<div class="gb-head"><div><p class="gb-eyebrow">' . esc_html( slgb_tt( 'all.eyebrow' ) ) . '</p><h1 class="gb-h2">' . esc_html( slgb_tt( 'all.h' ) ) . '</h1><p>' . esc_html( slgb_tt( 'all.p' ) ) . '</p></div></div>';

	$h .= '<div class="gb-all__bar"><div class="gb-tabs" role="tablist">';
	foreach ( array( 'live' => array( 'all.live', count( $live ) ), 'soon' => array( 'all.soon', count( $soon ) ), 'ended' => array( 'all.ended', count( $ended ) ) ) as $k => $t ) {
		$h .= '<button type="button" role="tab" class="gb-tab" data-tab="' . $k . '" aria-selected="' . ( $k === $tab ? 'true' : 'false' ) . '">' . esc_html( slgb_tt( $t[0] ) ) . ' <span class="gb-tab__n">' . slgb_num( $t[1] ) . '</span></button>';
	}
	$h .= '</div><label class="gb-sort"><span>' . esc_html( slgb_tt( 'sort.label' ) ) . '</span><select id="gb-sort">';
	foreach ( array( 'end' => 'sort.end', 'save' => 'sort.save', 'pop' => 'sort.pop', 'new' => 'sort.new' ) as $k => $l ) {
		$h .= '<option value="' . $k . '">' . esc_html( slgb_tt( $l ) ) . '</option>';
	}
	$h .= '</select></label></div>';

	if ( count( $cats ) > 1 ) {
		$h .= '<div class="gb-chips gb-all__cats" role="group"><button class="gb-chip" type="button" data-acat="all" aria-pressed="' . ( 'all' === $cat ? 'true' : 'false' ) . '">' . esc_html( slgb_tt( 'cat.all' ) ) . '</button>';
		foreach ( array_keys( $cats ) as $slug ) {
			$h .= '<button class="gb-chip" type="button" data-acat="' . esc_attr( $slug ) . '" aria-pressed="' . ( $slug === $cat ? 'true' : 'false' ) . '">' . esc_html( slgb_cat_name( $slug ) ) . '</button>';
		}
		$h .= '</div>';
	}

	$h .= '<div class="gb-grid gb-all__grid">';
	foreach ( $all as $d ) {
		$h .= slgb_r_card( $d );
	}
	$h .= '</div>';
	unset( $GLOBALS['slgb_ctx'] );
	$h .= '<div class="gb-safety gb-all__empty" hidden style="background:var(--surface);border-color:var(--line)">' . slgb_icon( 'chat' ) . '<p>' . esc_html( slgb_tt( 'all.none' ) ) . ' <a class="gb-link" href="' . esc_url( slgb_url( 'requests' ) ) . '">' . esc_html( slgb_tt( 'live.empty.b' ) ) . '</a></p></div>';
	return $h . '</div></section>';
}

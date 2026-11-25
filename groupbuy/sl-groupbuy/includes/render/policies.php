<?php
/**
 * Terms, refund, warranty, delivery and privacy — in English and Bangla
 * (Bangladesh's Digital Commerce Guidelines require the Bangla version).
 * Shop numbers (deposit %, balance days, delivery fees) come from Settings.
 */
defined( 'ABSPATH' ) || exit;

function slgb_policies() {
	static $p = null;
	if ( null === $p ) {
		$p = json_decode( (string) file_get_contents( SLGB_DIR . 'includes/policies.json' ), true );
	}
	return $p;
}

/** One policy in the current language, with the shop's numbers filled in. */
function slgb_policy( $slug ) {
	$all  = slgb_policies();
	$lang = slgb_lang();
	$p    = isset( $all['pages'][ $slug ][ $lang ] ) ? $all['pages'][ $slug ][ $lang ] : $all['pages'][ $slug ]['en'];
	$map  = array(
		'৳80'  => slgb_tk( slgb_opt( 'fee_dhaka' ) ),
		'৳150' => slgb_tk( slgb_opt( 'fee_out' ) ),
		'৳৮০'  => slgb_tk( slgb_opt( 'fee_dhaka' ) ),
		'৳১৫০' => slgb_tk( slgb_opt( 'fee_out' ) ),
		'usually 30%'   => 'usually ' . slgb_num( slgb_opt( 'deposit_pct' ), 'en' ) . '%',
		'সাধারণত ৩০%'   => 'সাধারণত ' . slgb_num( slgb_opt( 'deposit_pct' ), 'bn' ) . '%',
		'3 days'        => slgb_num( slgb_opt( 'balance_days' ), 'en' ) . ' days',
		'৩ দিন'         => slgb_num( slgb_opt( 'balance_days' ), 'bn' ) . ' দিন',
		'info@smartliving.com.bd' => 'info@smartliving.bd',
		'{pct}'   => slgb_num( slgb_opt( 'deposit_pct' ) ),
		'{bdays}' => slgb_num( slgb_opt( 'balance_days' ) ),
	);
	$fill = function ( $s ) use ( $map ) {
		return strtr( (string) $s, $map );
	};
	$p['t']    = $fill( $p['t'] );
	$p['lead'] = $fill( $p['lead'] );
	foreach ( $p['s'] as $i => $s ) {
		$p['s'][ $i ] = array( $fill( $s[0] ), $fill( $s[1] ) );
	}
	return $p;
}

function slgb_page_policy( $slug ) {
	$all = slgb_policies();
	$L   = slgb_policy( $slug );
	$h   = '<section class="gb-sec"><div class="gb-wrap gb-pol"><nav class="gb-pol__nav" aria-label="Policies">';
	foreach ( $all['order'] as $k ) {
		$h .= '<a href="' . esc_url( slgb_url( $k ) ) . '"' . ( $k === $slug ? ' aria-current="page"' : '' ) . '>' . esc_html( slgb_policy( $k )['t'] ) . '</a>';
	}
	$h .= '</nav><article class="gb-doc"><h1>' . esc_html( $L['t'] ) . '</h1><p class="gb-doc__upd">' . esc_html( slgb_tt( 'pol.upd', array( 'd' => slgb_date( slgb_local_to_ts( slgb_opt( 'policy_date' ) . ' 12:00' ), null, true ) ) ) ) . '</p>';
	$h .= '<p class="gb-doc__lead">' . wp_kses_post( $L['lead'] ) . '</p>';
	foreach ( $L['s'] as $s ) {
		$h .= '<section><h2>' . esc_html( $s[0] ) . '</h2>' . ( '<' === substr( $s[1], 0, 1 ) ? wp_kses_post( $s[1] ) : '<p>' . wp_kses_post( $s[1] ) . '</p>' ) . '</section>';
	}
	$h .= '<p class="gb-callout">' . wp_kses_post( slgb_t( 'pol.lang' ) ) . '</p></article></div></section>';
	return $h;
}

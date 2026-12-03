<?php
/**
 * Plugin Name: Breo Victory Month Offer
 * Description: 10% off every product + free delivery, automatically from 16 Dec 2026 00:00 to 18 Dec 2026 23:59 (Asia/Dhaka). No sale prices or coupons to set by hand. Deactivate after the campaign.
 * Version: 1.0.1
 * v1.0.1: The product-page note now prints ONLY when the Breo Campaign Bar plugin is not active, so the two never
 *         show two offer notes. With the Campaign Bar on, all wording (top bar, product note, popup) lives there;
 *         this plugin only changes prices + delivery.
 * Author: Breo Bangladesh
 * Requires Plugins: woocommerce
 * Text Domain: breo-victory-offer
 */

defined( 'ABSPATH' ) || exit;

const BREO_VO_START   = '2026-12-16 00:00:00'; // Asia/Dhaka
const BREO_VO_END     = '2026-12-19 00:00:00'; // exclusive: the offer ends at 18 Dec 23:59:59
const BREO_VO_PERCENT = 10;

/** Current time (filterable so tests can travel in time). */
function breo_vo_now() {
	return (int) apply_filters( 'breo_vo_now', time() );
}

function breo_vo_ts( $local ) {
	return ( new DateTimeImmutable( $local, new DateTimeZone( 'Asia/Dhaka' ) ) )->getTimestamp();
}

/** Is the offer live right now? Admins can preview it early with ?breo_vo_preview=1 (sets a cookie for 1 hour). */
function breo_vo_active() {
	static $preview = null;
	if ( null === $preview ) {
		$preview = false;
		if ( function_exists( 'current_user_can' ) && is_user_logged_in() && current_user_can( 'manage_woocommerce' ) ) {
			if ( isset( $_GET['breo_vo_preview'] ) ) {
				$on = '1' === $_GET['breo_vo_preview'];
				if ( ! headers_sent() ) {
					setcookie( 'breo_vo_preview', $on ? '1' : '', $on ? time() + HOUR_IN_SECONDS : time() - 3600, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
				}
				$preview = $on;
			} else {
				$preview = ! empty( $_COOKIE['breo_vo_preview'] );
			}
		}
	}
	if ( $preview ) {
		return true;
	}
	$now = breo_vo_now();
	return $now >= breo_vo_ts( BREO_VO_START ) && $now < breo_vo_ts( BREO_VO_END );
}

/* ---------------------------------------------------------------- prices */

function breo_vo_discounted( $regular ) {
	return (string) round( (float) $regular * ( 100 - BREO_VO_PERCENT ) / 100 );
}

/** The 10% price, or null when the product is excluded / already cheaper. */
function breo_vo_price_for( $product ) {
	if ( ! $product instanceof WC_Product || ! breo_vo_active() ) {
		return null;
	}
	$regular = $product->get_regular_price( 'edit' );
	if ( '' === $regular || (float) $regular <= 0 ) {
		return null;
	}
	$offer = breo_vo_discounted( $regular );
	$sale  = $product->get_sale_price( 'edit' );
	if ( '' !== $sale && (float) $sale <= (float) $offer && $product->is_on_sale( 'edit' ) ) {
		return null; // an existing sale is already cheaper: leave it alone
	}
	return $offer;
}

foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_variation_get_price',
	'woocommerce_product_get_sale_price', 'woocommerce_product_variation_get_sale_price' ) as $breo_vo_hook ) {
	add_filter( $breo_vo_hook, function ( $value, $product ) {
		$offer = breo_vo_price_for( $product );
		return null === $offer ? $value : $offer;
	}, 99, 2 );
}

add_filter( 'woocommerce_product_is_on_sale', function ( $on_sale, $product ) {
	return null === breo_vo_price_for( $product ) ? $on_sale : true;
}, 99, 2 );

// Variable products cache their price ranges: give the offer its own cache key.
add_filter( 'woocommerce_get_variation_prices_hash', function ( $hash ) {
	$hash[] = breo_vo_active() ? 'breo-vo-on' : 'breo-vo-off';
	return $hash;
} );

/* ---------------------------------------------------------------- delivery */

add_filter( 'woocommerce_shipping_method_add_rate', function ( $rate ) {
	if ( breo_vo_active() && $rate instanceof WC_Shipping_Rate && (float) $rate->get_cost() > 0 ) {
		$rate->set_cost( 0 );
		$rate->set_taxes( array_map( '__return_zero', (array) $rate->get_taxes() ) );
		$rate->set_label( $rate->get_label() . ' (free, Victory Month offer)' );
	}
	return $rate;
}, 99 );

// Cart shipping rates are cached per package hash: make the hash change when the offer starts/ends.
add_filter( 'woocommerce_cart_shipping_packages', function ( $packages ) {
	foreach ( $packages as &$p ) {
		$p['breo_vo'] = breo_vo_active() ? 1 : 0;
	}
	return $packages;
} );

/* ---------------------------------------------------------------- product page note */

add_action( 'breo_bd_buy_after_price', function () {
	// The Breo Campaign Bar owns all campaign wording when it is installed; this note is only a fallback.
	if ( ! breo_vo_active() || class_exists( 'Breo_Campaign_Notice_Bar' ) ) {
		return;
	}
	echo '<p class="breo-vo-note" data-no-optimize="1" style="margin:8px 0 0;padding:8px 12px;border-radius:10px;background:#fdf0e6;color:#8a3d12;font-weight:600;font-size:.95em">'
		. esc_html__( 'Victory Month offer: 10% off + free delivery · ends 18 December', 'breo-victory-offer' ) . '</p>';
} );

/* ---------------------------------------------------------------- page cache */

// From 24 h before the start until 12 h after the end, pages are served live (no WP Rocket copy), so prices,
// delivery and the note switch exactly at midnight. Breo's traffic is small, so this costs nothing noticeable.
add_action( 'template_redirect', function () {
	$now = breo_vo_now();
	if ( $now >= breo_vo_ts( BREO_VO_START ) - DAY_IN_SECONDS && $now < breo_vo_ts( BREO_VO_END ) + 12 * HOUR_IN_SECONDS ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	}
}, 1 );

// Drop the existing cached pages once when the no-cache window opens and once when it closes.
add_action( 'init', function () {
	$now   = breo_vo_now();
	$state = $now < breo_vo_ts( BREO_VO_START ) - DAY_IN_SECONDS ? 'before'
		: ( $now < breo_vo_ts( BREO_VO_END ) + 12 * HOUR_IN_SECONDS ? 'window' : 'after' );
	if ( get_option( 'breo_vo_state' ) !== $state ) {
		update_option( 'breo_vo_state', $state, false );
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
	}
} );

register_activation_hook( __FILE__, function () {
	delete_option( 'breo_vo_state' );
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
} );

/* ---------------------------------------------------------------- admin status */

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$now = breo_vo_now();
	if ( $now >= breo_vo_ts( BREO_VO_END ) + DAY_IN_SECONDS ) {
		$msg = 'Breo Victory Month offer has ended. You can deactivate and delete the "Breo Victory Month Offer" plugin.';
	} elseif ( breo_vo_active() && $now >= breo_vo_ts( BREO_VO_START ) ) {
		$msg = 'Breo Victory Month offer is LIVE: 10% off every product + free delivery until 18 Dec 23:59.';
	} else {
		$msg = 'Breo Victory Month offer is scheduled: 10% off + free delivery from 16 Dec 00:00 to 18 Dec 23:59 (Dhaka). '
			. 'Preview it now on the site as an admin: add ?breo_vo_preview=1 to any page URL (?breo_vo_preview=0 to stop).';
	}
	echo '<div class="notice notice-info"><p>' . esc_html( $msg ) . '</p></div>';
} );

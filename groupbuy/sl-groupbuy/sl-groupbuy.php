<?php
/**
 * Plugin Name:          Smart Living Group Buy
 * Plugin URI:           https://groupbuy.smartliving.bd/
 * Description:          Goal-based group buying on WooCommerce: deals with a goal, a deadline and price steps; join with a deposit or in full; SSLCommerz payments with automatic refunds when a deal fails; phone-code sign-in; product requests with votes; order tracking (import + Pathao). English at /, Bangla at /bn/.
 * Version:              1.7.0
 * Author:               Smart Living Bangladesh
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * Text Domain:          sl-groupbuy
 * License:              GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'SLGB_VER', '1.7.0' );
define( 'SLGB_FILE', __FILE__ );
define( 'SLGB_DIR', plugin_dir_path( __FILE__ ) );
define( 'SLGB_URL', plugin_dir_url( __FILE__ ) );
define( 'SLGB_TZ', 'Asia/Dhaka' );

/* HPOS + block-editor compatibility declarations for WooCommerce. */
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
} );

/**
 * Everything waits for WooCommerce. Without it the plugin only shows an admin
 * notice, so activating it first on a bare site cannot white-screen anything.
 */
add_action( 'plugins_loaded', 'slgb_boot', 20 );
function slgb_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p><strong>Smart Living Group Buy</strong> needs WooCommerce. Install and activate WooCommerce first.</p></div>';
		} );
		return;
	}

	$files = array(
		'helpers', 'i18n', 'deal', 'orders', 'sms', 'otp', 'gateway-sslcommerz', 'cron',
		'requests', 'issues', 'tracking', 'router', 'ajax', 'seo',
		'render/layout', 'render/home', 'render/deal', 'render/deals', 'render/account', 'render/orders', 'render/requests', 'render/track', 'render/policies',
	);
	foreach ( $files as $f ) {
		require_once SLGB_DIR . 'includes/' . $f . '.php';
	}
	if ( is_admin() ) {
		foreach ( array( 'admin/product-tab', 'admin/order-box', 'admin/settings', 'admin/dashboard' ) as $f ) {
			require_once SLGB_DIR . 'includes/' . $f . '.php';
		}
	}

	// Rewrite rules changed in this version, or never flushed: flush once.
	if ( get_option( 'slgb_rewrite_ver' ) !== SLGB_VER ) {
		add_action( 'init', function () {
			flush_rewrite_rules( false );
			update_option( 'slgb_rewrite_ver', SLGB_VER );
		}, 99 );
	}
}

register_activation_hook( __FILE__, 'slgb_activate' );
function slgb_activate() {
	global $wpdb;
	$c = $wpdb->get_charset_collate();
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	// "I want this too" votes on requests, and "notify me" on coming-soon deals.
	dbDelta( "CREATE TABLE {$wpdb->prefix}slgb_votes (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		request_id bigint(20) unsigned NOT NULL,
		user_id bigint(20) unsigned NOT NULL,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY one_vote (request_id,user_id),
		KEY user_id (user_id)
	) $c;" );
	dbDelta( "CREATE TABLE {$wpdb->prefix}slgb_watch (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		product_id bigint(20) unsigned NOT NULL,
		user_id bigint(20) unsigned NOT NULL,
		phone varchar(20) NOT NULL DEFAULT '',
		created datetime NOT NULL,
		notified tinyint(1) NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY one_watch (product_id,user_id)
	) $c;" );

	// Deals live at /deal/name/ — the product permalink base on a fresh shop.
	$perm = (array) get_option( 'woocommerce_permalinks', array() );
	if ( empty( $perm['product_base'] ) || in_array( trim( $perm['product_base'], '/' ), array( 'product', 'shop' ), true ) ) {
		$perm['product_base'] = '/deal';
		update_option( 'woocommerce_permalinks', $perm );
	}

	if ( ! wp_next_scheduled( 'slgb_tick' ) ) {
		wp_schedule_event( time() + 60, 'slgb_5min', 'slgb_tick' );
	}
	update_option( 'slgb_rewrite_ver', '' ); // force a flush on next load
}

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'slgb_tick' );
	flush_rewrite_rules( false );
} );

add_filter( 'cron_schedules', function ( $s ) {
	$s['slgb_5min'] = array( 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'Every 5 minutes (Group Buy)' );
	return $s;
} );

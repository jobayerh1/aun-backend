<?php
/**
 * Plugin Name:       AUN SSLCommerz EMI Rule
 * Description:       0% EMI (we pay the charge) only when it is affordable: order at or above a minimum amount, no coupon, and only up to a set number of months. Works alongside the official SSLCommerz plugin WITHOUT editing it, so SSLCommerz updates can no longer erase the rule. Settings: WooCommerce → Settings → Payments → SSLCommerz.
 * Version:           1.0.3
 * Author:            AUN Projector Bangladesh
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 *
 * Why a separate plugin: the rule used to be pasted inside the official file
 * wc-sslcommerz-easycheckout/lib/sslcommerz-class.php and was lost when
 * SSLCommerz updated (6.3.1, Dec 2026). That plugin has no hook for its
 * payment request, but it sends it with wp_remote_post(), and every WordPress
 * request passes the core `http_request_args` filter — so the EMI fields are
 * added there, for both the redirect (hosted) and the popup checkout.
 *
 * The rule (same as the old in-file change):
 *   • total ≥ minimum AND no coupon → emi_option=1, emi_max_inst_option=N
 *     (0% EMI, longest tenure N months — 9/12 months hidden)
 *   • otherwise (coupon / campaign, or a small order) → NO EMI field at all
 *
 * ⚠️ Never send emi_option=0 (tested live 2026-12-14, store in "EMI with
 * parameters" mode): SSLCommerz then FALLS BACK to the panel's Global EMI
 * rules and shows every tenure (3/6 at 0% on us, 9/12 with interest). A request
 * with NO emi fields shows no EMI at all — so that is how "no EMI" is said.
 */

defined( 'ABSPATH' ) || exit;

final class AUN_SSLCommerz_EMI_Rule {

	/** The official plugin's gateway id → its settings live in woocommerce_sslcommerz_settings. */
	const GATEWAY = 'sslcommerz';

	public static function init() {
		add_filter( 'http_request_args', array( __CLASS__, 'add_emi_fields' ), 20, 2 );
		// Our settings sit on the SSLCommerz gateway's own settings page and are
		// saved by it (they are part of its form), so nothing new to find.
		add_filter( 'woocommerce_settings_api_form_fields_' . self::GATEWAY, array( __CLASS__, 'form_fields' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'settings_link' ) );
	}

	/** Current settings, with the old in-file values as defaults. */
	public static function settings() {
		$s      = (array) get_option( 'woocommerce_' . self::GATEWAY . '_settings', array() );
		$months = (int) ( $s['aun_emi_months'] ?? 6 );
		return array(
			'on'     => 'no' !== ( $s['aun_emi_rule'] ?? 'yes' ),
			'min'    => max( 0, (float) ( $s['aun_emi_min'] ?? 5000 ) ),
			'months' => in_array( $months, array( 3, 6, 9, 12 ), true ) ? $months : 6,
		);
	}

	public static function form_fields( $fields ) {
		$fields['aun_emi_title']  = array(
			'title'       => '0% EMI rule (AUN)',
			'type'        => 'title',
			'default'     => '',
			'description' => 'Added by the <b>AUN SSLCommerz EMI Rule</b> plugin — kept when SSLCommerz updates. 0% EMI is offered only when the order is at least the minimum amount <b>and has no coupon</b>; with a coupon (campaigns) or a smaller order, EMI is not offered.',
		);
		$fields['aun_emi_rule']   = array(
			'title'   => 'Apply the rule',
			'type'    => 'checkbox',
			'label'   => 'Control 0% EMI on every SSLCommerz payment',
			'default' => 'yes',
		);
		$fields['aun_emi_min']    = array(
			'title'             => 'Minimum order (৳)',
			'type'              => 'number',
			'default'           => '5000',
			'description'       => 'Orders below this never get 0% EMI.',
			'custom_attributes' => array( 'min' => '0', 'step' => '1' ),
		);
		$fields['aun_emi_months'] = array(
			'title'       => 'Longest 0% EMI',
			'type'        => 'select',
			'default'     => '6',
			'options'     => array( '3' => '3 months', '6' => '6 months', '9' => '9 months', '12' => '12 months' ),
			'description' => 'Longer options are hidden on the payment page, so we never pay the charge for them.',
		);
		return $fields;
	}

	public static function settings_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . self::GATEWAY ) ) . '">Settings</a>' );
		return $links;
	}

	/** Only SSLCommerz's session request (live or sandbox) is touched. */
	public static function is_session_request( $url ) {
		$host = (string) wp_parse_url( (string) $url, PHP_URL_HOST );
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		return ( 'sslcommerz.com' === $host || '.sslcommerz.com' === substr( $host, -15 ) )
			&& '/gwprocess/v4/api.php' === $path;
	}

	/** The EMI fields for one order, or null to leave the request alone. */
	public static function fields_for( $order ) {
		$s = self::settings();
		if ( ! $s['on'] || ! $order instanceof WC_Order ) {
			return null;
		}
		if ( (float) $order->get_total() >= $s['min'] && empty( $order->get_coupon_codes() ) ) {
			return array(
				'emi_option'          => 1,
				'emi_max_inst_option' => $s['months'],
				'emi_allow_only'      => 0, // card EMI offered, other methods still allowed
			);
		}
		return array(); // no EMI fields = no EMI (see the header: never emi_option=0)
	}

	public static function add_emi_fields( $args, $url ) {
		if ( ! self::is_session_request( $url ) || ! is_array( $args['body'] ?? null ) || empty( $args['body']['tran_id'] ) ) {
			return $args;
		}
		// The official plugin uses the WooCommerce order id as tran_id. Be strict:
		// only a plain number, and the amount must be that order's total — so a
		// request from anything else (e.g. the AUN Care app's "AUN123X…" ids) can
		// never be matched to the wrong order.
		$tran = (string) $args['body']['tran_id'];
		if ( ! ctype_digit( $tran ) || ! function_exists( 'wc_get_order' ) ) {
			return $args;
		}
		$order = wc_get_order( (int) $tran );
		if ( ! $order instanceof WC_Order || ! isset( $args['body']['total_amount'] )
			|| abs( (float) $args['body']['total_amount'] - (float) $order->get_total() ) > 0.009 ) {
			return $args;
		}
		$fields = self::fields_for( $order );
		if ( null === $fields ) {
			return $args;
		}
		// The rule decides; drop anything an older patched copy may have set.
		unset( $args['body']['emi_option'], $args['body']['emi_max_inst_option'], $args['body']['emi_allow_only'], $args['body']['emi_selected_inst'] );
		$args['body'] = array_merge( $args['body'], $fields );
		// Say exactly what SSLCommerz was told, and why, where staff look (order
		// notes) — so a test order answers "why no EMI?" on its own.
		$s = self::settings();
		if ( ! empty( $fields['emi_option'] ) ) {
			$why = '0% EMI offered, up to ' . $fields['emi_max_inst_option'] . ' months (no coupon, total ≥ ৳' . number_format( $s['min'] ) . ')';
		} elseif ( ! empty( $order->get_coupon_codes() ) ) {
			$why = 'EMI NOT offered — coupon used (' . implode( ', ', $order->get_coupon_codes() ) . ')';
		} else {
			$why = 'EMI NOT offered — total ৳' . number_format( (float) $order->get_total() ) . ' is below the ৳' . number_format( $s['min'] ) . ' minimum';
		}
		$sent = array();
		foreach ( $fields as $k => $v ) {
			$sent[] = $k . '=' . $v;
		}
		$order->update_meta_data( '_aun_emi_rule', $why );
		$order->save_meta_data();
		$order->add_order_note( 'AUN EMI rule: ' . $why . '. Sent to SSLCommerz: ' . ( $sent ? implode( ', ', $sent ) : 'no EMI fields (= no EMI button)' ) . '.' );
		return $args;
	}
}
AUN_SSLCommerz_EMI_Rule::init();

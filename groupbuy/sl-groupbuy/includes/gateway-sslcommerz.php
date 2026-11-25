<?php
/**
 * SSLCommerz (v4 hosted payment page) — payments, validation, refunds.
 *
 * Flow: we open a session server-side, send the customer to GatewayPageURL,
 * and SSLCommerz POSTs back to success/fail/cancel plus a server-to-server IPN.
 * Nothing is trusted from the browser: every val_id is checked with the
 * validation API (status, tran_id, amount, currency) before money is recorded.
 * Callback URLs are WooCommerce API URLs — language-neutral and never cached.
 */
defined( 'ABSPATH' ) || exit;

function slgb_ssl_fake() {
	return defined( 'SLGB_FAKE_PAY' ) && SLGB_FAKE_PAY;
}
/**
 * Store credentials. Our own Settings fields win when filled; otherwise we use
 * what the official "SSLCommerz Payment Gateway" plugin (wc-sslcommerz-easycheckout)
 * saved in `woocommerce_sslcommerz_settings` — so the owner enters them once.
 *
 * @return array id, pass, live (bool), source ('own' | 'official' | '')
 */
function slgb_ssl_creds() {
	$id   = trim( (string) slgb_opt( 'ssl_store_id' ) );
	$pass = trim( (string) slgb_opt( 'ssl_store_pass' ) );
	if ( '' !== $id && '' !== $pass ) {
		return array( 'id' => $id, 'pass' => $pass, 'live' => 'live' === slgb_opt( 'ssl_mode' ), 'source' => 'own' );
	}
	$o = get_option( 'woocommerce_sslcommerz_settings' );
	if ( is_array( $o ) && ! empty( $o['store_id'] ) && ! empty( $o['store_password'] ) ) {
		// Its "Test mode" checkbox: 'yes' = sandbox.
		return array( 'id' => trim( (string) $o['store_id'] ), 'pass' => trim( (string) $o['store_password'] ), 'live' => ! isset( $o['testmode'] ) || 'yes' !== $o['testmode'], 'source' => 'official' );
	}
	return array( 'id' => '', 'pass' => '', 'live' => false, 'source' => '' );
}
function slgb_ssl_ready() {
	return slgb_ssl_fake() || '' !== slgb_ssl_creds()['source'];
}
function slgb_ssl_base() {
	return slgb_ssl_creds()['live'] ? 'https://securepay.sslcommerz.com' : 'https://sandbox.sslcommerz.com';
}
function slgb_ssl_cb( $r ) {
	return add_query_arg( 'r', $r, WC()->api_request_url( 'slgb_ssl' ) );
}

/**
 * Open a payment session for $amount on $order. $kind: dep | full | bal.
 * @return string GatewayPageURL | WP_Error
 */
function slgb_ssl_session( $order, $amount, $kind ) {
	if ( ! slgb_ssl_ready() ) {
		return new WP_Error( 'err.pay' );
	}
	$amount = round( (float) $amount, 2 );
	if ( $amount < 10 ) {
		$amount = 10; // SSLCommerz minimum
	}
	$tran = 'GB' . $order->get_id() . '-' . $kind . '-' . strtoupper( wp_generate_password( 6, false, false ) );
	$tr   = slgb_arr( $order->get_meta( '_slgb_trans' ) );
	$tr[ $tran ] = array( 'amount' => $amount, 'kind' => $kind, 'time' => time() );
	$order->update_meta_data( '_slgb_trans', $tr );
	$order->save();

	if ( slgb_ssl_fake() ) {
		return add_query_arg( array( 'r' => 'fake', 'tran_id' => $tran ), WC()->api_request_url( 'slgb_ssl' ) );
	}

	$d    = slgb_deal( (int) $order->get_meta( '_slgb_deal' ) );
	$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
	$mail = $order->get_billing_email();
	$body = array(
		'store_id'         => slgb_ssl_creds()['id'],
		'store_passwd'     => slgb_ssl_creds()['pass'],
		'total_amount'     => number_format( $amount, 2, '.', '' ),
		'currency'         => 'BDT',
		'tran_id'          => $tran,
		'success_url'      => slgb_ssl_cb( 'success' ),
		'fail_url'         => slgb_ssl_cb( 'fail' ),
		'cancel_url'       => slgb_ssl_cb( 'cancel' ),
		'ipn_url'          => WC()->api_request_url( 'slgb_ssl_ipn' ),
		'cus_name'         => $name ? $name : 'Customer',
		'cus_email'        => is_email( $mail ) ? $mail : 'noreply@' . wp_parse_url( home_url(), PHP_URL_HOST ),
		'cus_add1'         => $order->get_billing_address_1() ? $order->get_billing_address_1() : 'Dhaka',
		'cus_city'         => $order->get_billing_state() ? $order->get_billing_state() : 'Dhaka',
		'cus_country'      => 'Bangladesh',
		'cus_phone'        => $order->get_billing_phone(),
		'shipping_method'  => 'NO',
		'num_of_item'      => (int) $order->get_meta( '_slgb_qty' ),
		'product_name'     => mb_substr( $d ? $d['title_en'] : 'Group buy', 0, 250 ),
		'product_category' => 'Group buy',
		'product_profile'  => 'physical-goods',
		'value_a'          => (string) $order->get_id(),
		'value_b'          => $kind,
		'value_c'          => (string) $order->get_meta( '_slgb_lang' ),
		'emi_option'       => 'full' === $kind && $amount >= 5000 ? 1 : 0,
	);
	$res = wp_remote_post( slgb_ssl_base() . '/gwprocess/v4/api.php', array( 'timeout' => 30, 'body' => $body ) );
	if ( is_wp_error( $res ) ) {
		slgb_log( 'SSLCommerz session error: ' . $res->get_error_message() );
		return new WP_Error( 'err.net' );
	}
	$j = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( ! is_array( $j ) || empty( $j['GatewayPageURL'] ) || ( isset( $j['status'] ) && 'SUCCESS' !== strtoupper( $j['status'] ) ) ) {
		slgb_log( 'SSLCommerz session refused', array( 'body' => wp_remote_retrieve_body( $res ) ) );
		$order->add_order_note( 'SSLCommerz refused the payment session: ' . ( isset( $j['failedreason'] ) ? $j['failedreason'] : 'no reason given' ) );
		return new WP_Error( 'err.pay' );
	}
	return $j['GatewayPageURL'];
}

/** Ask SSLCommerz whether val_id is a real, finished payment. Returns the payload or null. */
function slgb_ssl_validate( $val_id ) {
	if ( slgb_ssl_fake() ) {
		$tran = substr( $val_id, 5 );
		if ( 0 !== strpos( $val_id, 'FAKE-' ) || ! preg_match( '/^GB(\d+)-/', $tran, $m ) ) {
			return null;
		}
		$o  = wc_get_order( (int) $m[1] );
		$tr = $o ? slgb_arr( $o->get_meta( '_slgb_trans' ) ) : array();
		if ( empty( $tr[ $tran ] ) ) {
			return null;
		}
		return array( 'status' => 'VALID', 'tran_id' => $tran, 'amount' => $tr[ $tran ]['amount'], 'currency' => 'BDT', 'bank_tran_id' => 'FAKEBANK' . wp_rand( 100000, 999999 ), 'card_type' => 'BKASH-BKash', 'risk_level' => '0', 'val_id' => $val_id );
	}
	$url = add_query_arg( array(
		'val_id'       => rawurlencode( $val_id ),
		'store_id'     => rawurlencode( slgb_ssl_creds()['id'] ),
		'store_passwd' => rawurlencode( slgb_ssl_creds()['pass'] ),
		'v'            => 1,
		'format'       => 'json',
	), slgb_ssl_base() . '/validator/api/validationserverAPI.php' );
	$res = wp_remote_get( $url, array( 'timeout' => 30 ) );
	if ( is_wp_error( $res ) ) {
		return null;
	}
	$j = json_decode( wp_remote_retrieve_body( $res ), true );
	return is_array( $j ) ? $j : null;
}

/** Validate and record. Returns the order on success, null otherwise. */
function slgb_ssl_accept( $val_id, $tran_id ) {
	if ( ! preg_match( '/^GB(\d+)-(dep|full|bal)-/', (string) $tran_id, $m ) ) {
		return null;
	}
	$order = wc_get_order( (int) $m[1] );
	if ( ! $order ) {
		return null;
	}
	$tr = slgb_arr( $order->get_meta( '_slgb_trans' ) );
	if ( empty( $tr[ $tran_id ] ) ) {
		return null;
	}
	// One validation at a time per transaction (the redirect and the IPN race each other).
	$lock = 'slgb_lock_' . md5( $tran_id );
	if ( get_transient( $lock ) ) {
		sleep( 2 );
		return wc_get_order( $order->get_id() );
	}
	set_transient( $lock, 1, 60 );

	$v = slgb_ssl_validate( $val_id );
	$ok = $v
		&& in_array( isset( $v['status'] ) ? $v['status'] : '', array( 'VALID', 'VALIDATED' ), true )
		&& isset( $v['tran_id'] ) && $v['tran_id'] === $tran_id
		&& isset( $v['currency'] ) && 'BDT' === $v['currency']
		&& abs( (float) $v['amount'] - (float) $tr[ $tran_id ]['amount'] ) < 1;
	if ( ! $ok ) {
		delete_transient( $lock );
		$order->add_order_note( 'SSLCommerz validation failed for ' . $tran_id . ': ' . ( $v ? wp_json_encode( array_intersect_key( $v, array_flip( array( 'status', 'tran_id', 'amount', 'currency', 'error' ) ) ) ) : 'no response' ) );
		return null;
	}
	slgb_record_payment( $order, array(
		'kind'         => $tr[ $tran_id ]['kind'],
		'amount'       => (float) $v['amount'],
		'tran_id'      => $tran_id,
		'val_id'       => $val_id,
		'bank_tran_id' => isset( $v['bank_tran_id'] ) ? $v['bank_tran_id'] : '',
		'card_type'    => isset( $v['card_type'] ) ? $v['card_type'] : '',
	) );
	if ( isset( $v['risk_level'] ) && '1' === (string) $v['risk_level'] ) {
		$order->add_order_note( '⚠ SSLCommerz flagged this payment as risky (' . ( isset( $v['risk_title'] ) ? $v['risk_title'] : '' ) . '). Check it before shipping.' );
		slgb_alert_staff( 'SSLCommerz flagged a risky payment on order GB-' . $order->get_id() . '. Check before shipping.' );
	}
	delete_transient( $lock );
	return wc_get_order( $order->get_id() );
}

/* ------------------------------------------------------------ callbacks */

add_action( 'woocommerce_api_slgb_ssl', function () {
	slgb_nocache();
	$r    = isset( $_GET['r'] ) ? sanitize_key( $_GET['r'] ) : ''; // phpcs:ignore
	$tran = isset( $_REQUEST['tran_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['tran_id'] ) ) : ''; // phpcs:ignore

	if ( 'fake' === $r && slgb_ssl_fake() ) {
		slgb_fake_gateway_page( $tran );
		exit;
	}
	$order = preg_match( '/^GB(\d+)-/', $tran, $m ) ? wc_get_order( (int) $m[1] ) : null;
	if ( ! $order ) {
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}
	if ( 'success' === $r ) {
		$val = isset( $_POST['val_id'] ) ? sanitize_text_field( wp_unslash( $_POST['val_id'] ) ) : ( isset( $_GET['val_id'] ) ? sanitize_text_field( wp_unslash( $_GET['val_id'] ) ) : '' ); // phpcs:ignore
		$ok  = $val ? slgb_ssl_accept( $val, $tran ) : null;
		wp_safe_redirect( add_query_arg( $ok ? 'paid' : 'payfail', '1', slgb_order_link( $order ) ) );
		exit;
	}
	$order->add_order_note( 'Customer returned from SSLCommerz without paying (' . ( 'cancel' === $r ? 'cancelled' : 'failed' ) . ', ' . $tran . ').' );
	wp_safe_redirect( add_query_arg( 'payfail', '1', slgb_order_link( $order ) ) );
	exit;
} );

/** Server-to-server notification: the reliable path if the customer closes the tab. */
add_action( 'woocommerce_api_slgb_ssl_ipn', 'slgb_ssl_ipn' );
function slgb_ssl_ipn() {
	$val  = isset( $_POST['val_id'] ) ? sanitize_text_field( wp_unslash( $_POST['val_id'] ) ) : ''; // phpcs:ignore
	$tran = isset( $_POST['tran_id'] ) ? sanitize_text_field( wp_unslash( $_POST['tran_id'] ) ) : ''; // phpcs:ignore
	$st   = isset( $_POST['status'] ) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : ''; // phpcs:ignore
	if ( $val && $tran && 'VALID' === $st ) {
		slgb_ssl_accept( $val, $tran );
	}
	status_header( 200 );
	echo 'OK';
	exit;
}

/**
 * If the merchant panel's IPN points at the official plugin (/sslcommerzipn),
 * our group-buy notices land there too. That plugin reads tran_id as an order
 * number and, for a failed notice, can save an empty junk order. Take our own
 * transactions (GB{id}-dep|full|bal-…) first; everything else is left to it.
 */
add_action( 'parse_request', function ( $wp ) {
	if ( ! array_key_exists( 'sslcommerzipn', (array) $wp->query_vars ) && ! isset( $_GET['sslcommerzipn'] ) ) { // phpcs:ignore
		return;
	}
	$tran = isset( $_POST['tran_id'] ) ? (string) wp_unslash( $_POST['tran_id'] ) : ''; // phpcs:ignore
	if ( preg_match( '/^GB\d+-(dep|full|bal)-/', $tran ) ) {
		slgb_ssl_ipn();
	}
}, 1 );

/** Bench-only stand-in for the SSLCommerz page (SLGB_FAKE_PAY). */
function slgb_fake_gateway_page( $tran ) {
	$ok   = add_query_arg( array( 'r' => 'success', 'tran_id' => $tran, 'val_id' => 'FAKE-' . $tran ), WC()->api_request_url( 'slgb_ssl' ) );
	$fail = add_query_arg( array( 'r' => 'fail', 'tran_id' => $tran ), WC()->api_request_url( 'slgb_ssl' ) );
	echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Test payment</title><body style="font:16px system-ui;max-width:420px;margin:60px auto;padding:0 16px"><h1 style="font-size:20px">Test payment (no money moves)</h1><p>' . esc_html( $tran ) . '</p><p><a id="ok" href="' . esc_url( $ok ) . '" style="display:inline-block;padding:12px 18px;background:#14514F;color:#fff;border-radius:10px;text-decoration:none">Pay</a> &nbsp; <a id="fail" href="' . esc_url( $fail ) . '">Fail</a></p></body>';
}

/* ------------------------------------------------------------ refund API */

/** @return array ok, done, ref_id, trans_id, error */
function slgb_ssl_refund( $bank_tran_id, $amount, $remarks, $order_id ) {
	$trans = 'R' . $order_id . '-' . strtoupper( wp_generate_password( 8, false, false ) );
	if ( slgb_ssl_fake() ) {
		return array( 'ok' => true, 'done' => true, 'ref_id' => 'FAKEREF' . wp_rand( 1000, 9999 ), 'trans_id' => $trans );
	}
	if ( ! slgb_ssl_ready() || '' === (string) $bank_tran_id ) {
		return array( 'ok' => false, 'error' => 'SSLCommerz is not set up, or the payment has no bank transaction id' );
	}
	$url = add_query_arg( array(
		'bank_tran_id'    => rawurlencode( $bank_tran_id ),
		'refund_trans_id' => rawurlencode( $trans ),
		'refund_amount'   => number_format( (float) $amount, 2, '.', '' ),
		'refund_remarks'  => rawurlencode( mb_substr( $remarks, 0, 250 ) ),
		'refe_id'         => rawurlencode( 'GB-' . $order_id ),
		'store_id'        => rawurlencode( slgb_ssl_creds()['id'] ),
		'store_passwd'    => rawurlencode( slgb_ssl_creds()['pass'] ),
		'v'               => 1,
		'format'          => 'json',
	), slgb_ssl_base() . '/validator/api/merchantTransIDvalidationAPI.php' );
	$res = wp_remote_get( $url, array( 'timeout' => 40 ) );
	if ( is_wp_error( $res ) ) {
		return array( 'ok' => false, 'error' => $res->get_error_message() );
	}
	$j = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( ! is_array( $j ) ) {
		return array( 'ok' => false, 'error' => 'Unreadable reply: ' . mb_substr( wp_remote_retrieve_body( $res ), 0, 200 ) );
	}
	$st = isset( $j['status'] ) ? strtolower( $j['status'] ) : '';
	if ( isset( $j['APIConnect'] ) && 'DONE' === $j['APIConnect'] && in_array( $st, array( 'success', 'processing' ), true ) ) {
		return array( 'ok' => true, 'done' => false, 'ref_id' => isset( $j['refund_ref_id'] ) ? $j['refund_ref_id'] : '', 'trans_id' => $trans );
	}
	$err = isset( $j['errorReason'] ) && $j['errorReason'] ? $j['errorReason'] : ( isset( $j['APIConnect'] ) ? 'APIConnect ' . $j['APIConnect'] . ', status ' . $st : 'unknown' );
	return array( 'ok' => false, 'error' => $err );
}

/** 'refunded' | 'processing' | 'cancelled' | '' (unknown). */
function slgb_ssl_refund_status( $ref_id ) {
	if ( slgb_ssl_fake() ) {
		return 'refunded';
	}
	if ( ! $ref_id ) {
		return '';
	}
	$url = add_query_arg( array(
		'refund_ref_id' => rawurlencode( $ref_id ),
		'store_id'      => rawurlencode( slgb_ssl_creds()['id'] ),
		'store_passwd'  => rawurlencode( slgb_ssl_creds()['pass'] ),
		'format'        => 'json',
	), slgb_ssl_base() . '/validator/api/merchantTransIDvalidationAPI.php' );
	$res = wp_remote_get( $url, array( 'timeout' => 30 ) );
	if ( is_wp_error( $res ) ) {
		return '';
	}
	$j = json_decode( wp_remote_retrieve_body( $res ), true );
	return is_array( $j ) && isset( $j['status'] ) ? strtolower( $j['status'] ) : '';
}

/* ------------------------------------------------------------ WooCommerce gateway (for the admin Refund button) */

add_action( 'woocommerce_init', function () {
	if ( ! class_exists( 'WC_Payment_Gateway' ) || class_exists( 'SLGB_Gateway' ) ) {
		return;
	}
	/**
	 * Not offered at checkout (deals never go through the cart). It exists so an
	 * order shows "SSLCommerz" and staff can refund from the order screen.
	 */
	class SLGB_Gateway extends WC_Payment_Gateway {
		public function __construct() {
			$this->id                 = 'slgb_sslcommerz';
			$this->method_title       = 'SSLCommerz (Group Buy)';
			$this->method_description = 'Payments for group deals. Credentials are under Group Buy → Settings.';
			$this->title              = 'SSLCommerz';
			$this->has_fields         = false;
			$this->supports           = array( 'products', 'refunds' );
			$this->enabled            = 'yes';
		}
		public function is_available() {
			return false;
		}
		public function can_refund_order( $order ) {
			return $order && slgb_o_payments( $order );
		}
		public function process_refund( $order_id, $amount = null, $reason = '' ) {
			$order = wc_get_order( $order_id );
			if ( ! $order || ! $amount ) {
				return new WP_Error( 'slgb', 'Nothing to refund.' );
			}
			$GLOBALS['slgb_refund_from_wc'] = true;
			$done                           = slgb_refund( $order, $amount, $reason ? $reason : 'Refund by staff' );
			unset( $GLOBALS['slgb_refund_from_wc'] );
			if ( $done + 0.01 < (float) $amount ) {
				return new WP_Error( 'slgb', sprintf( 'SSLCommerz accepted ৳%s of ৳%s. See the order notes.', wc_format_decimal( $done, 0 ), wc_format_decimal( $amount, 0 ) ) );
			}
			return true;
		}
	}
} );
add_filter( 'woocommerce_payment_gateways', function ( $g ) {
	if ( class_exists( 'SLGB_Gateway' ) ) {
		$g[] = 'SLGB_Gateway';
	}
	return $g;
} );

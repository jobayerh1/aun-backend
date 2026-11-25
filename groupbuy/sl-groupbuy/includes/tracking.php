<?php
/**
 * Order tracking: the import journey (from the deal's fulfilment stage) plus
 * the courier journey (Pathao, live). Ported from the AUN / Breo live-tracking
 * engine: same meta keys, status mapping, 20-minute cache and IPv4 fix.
 */
defined( 'ABSPATH' ) || exit;

/** Fulfilment stages staff move a deal through, in order. */
function slgb_stages() {
	return array(
		'balance'    => array( 'Balance due', 'o.tl.bal' ),
		'ordered'    => array( 'Ordered from supplier', 'o.tl.ord' ),
		'shipped'    => array( 'Shipped', 'o.tl.ship' ),
		'customs'    => array( 'Customs cleared', 'o.tl.cus' ),
		'dhaka'      => array( 'Arrived in Dhaka', 'o.tl.dhaka' ),
		'delivering' => array( 'Handed to courier', 'c.acc' ),
		'completed'  => array( 'Completed', 'o.tl.del' ),
	);
}

/** Pathao consignment id from the known meta locations. */
function slgb_tracking_id( $order ) {
	foreach ( array( '_slgb_pathao', 'pathao_consignment_id', '_pathao_consignment_id', '_tracking_number', 'tracking_number' ) as $k ) {
		$v = $order->get_meta( $k );
		if ( ! empty( $v ) ) {
			return trim( (string) strtok( strtok( (string) $v, '&' ), '?' ) );
		}
	}
	$ast = $order->get_meta( '_wc_shipment_tracking_items' );
	if ( is_array( $ast ) && ! empty( $ast[0]['tracking_number'] ) ) {
		return trim( (string) $ast[0]['tracking_number'] );
	}
	return '';
}

function slgb_pathao_base() {
	$opts = get_option( 'pt_hms_settings' );
	if ( function_exists( 'pt_hms_get_token' ) && is_array( $opts ) && isset( $opts['environment'] ) ) {
		return 'staging' === $opts['environment'] ? 'https://api-hermes-staging.pathao.com' : 'https://api-hermes.pathao.com';
	}
	return 'staging' === slgb_opt( 'pathao_env' ) ? 'https://courier-api-sandbox.pathao.com' : 'https://api-hermes.pathao.com';
}

function slgb_force_ipv4( $h ) {
	curl_setopt( $h, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4 ); // phpcs:ignore
}

/** Token from the official Pathao plugin, else our own credentials (cached). */
function slgb_pathao_token() {
	if ( function_exists( 'pt_hms_get_token' ) ) {
		$t = pt_hms_get_token( true );
		if ( ! empty( $t ) ) {
			return $t;
		}
	}
	$cached = get_transient( 'slgb_pathao_token' );
	if ( $cached ) {
		return $cached;
	}
	if ( ! slgb_opt( 'pathao_id' ) || ! slgb_opt( 'pathao_secret' ) || ! slgb_opt( 'pathao_user' ) || ! slgb_opt( 'pathao_pass' ) ) {
		return '';
	}
	add_action( 'http_api_curl', 'slgb_force_ipv4' );
	$res = wp_remote_post( slgb_pathao_base() . '/aladdin/api/v1/issue-token', array(
		'timeout' => 25,
		'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
		'body'    => wp_json_encode( array(
			'client_id'     => slgb_opt( 'pathao_id' ),
			'client_secret' => slgb_opt( 'pathao_secret' ),
			'username'      => slgb_opt( 'pathao_user' ),
			'password'      => slgb_opt( 'pathao_pass' ),
			'grant_type'    => 'password',
		) ),
	) );
	remove_action( 'http_api_curl', 'slgb_force_ipv4' );
	$j = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
	if ( empty( $j['access_token'] ) ) {
		return '';
	}
	set_transient( 'slgb_pathao_token', $j['access_token'], max( 300, (int) ( isset( $j['expires_in'] ) ? $j['expires_in'] : 3600 ) - 300 ) );
	return $j['access_token'];
}

/** Live consignment data, cached 20 minutes. Null when unavailable. */
function slgb_pathao_data( $tid ) {
	$ck = 'slgb_pathao_' . md5( $tid );
	$c  = get_transient( $ck );
	if ( false !== $c ) {
		return $c;
	}
	$token = slgb_pathao_token();
	if ( '' === $token ) {
		return null;
	}
	add_action( 'http_api_curl', 'slgb_force_ipv4' );
	$res = wp_remote_get( slgb_pathao_base() . '/aladdin/api/v1/orders/' . rawurlencode( $tid ), array(
		'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json' ),
		'timeout' => 25,
	) );
	remove_action( 'http_api_curl', 'slgb_force_ipv4' );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return null;
	}
	$b = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( empty( $b['data'] ) || ( isset( $b['type'] ) && 'error' === $b['type'] ) ) {
		return null;
	}
	set_transient( $ck, $b['data'], 20 * MINUTE_IN_SECONDS );
	return $b['data'];
}

/**
 * Courier timeline rows [label key, state d|n|'', sub] from Pathao data.
 * Returns [rows, pill key] or null when there is no live data.
 */
function slgb_courier_rows( $data, $lang ) {
	$raw = trim( (string) ( isset( $data['order_status'] ) ? $data['order_status'] : 'Pending' ) );
	$key = trim( preg_replace( '/[^a-z0-9]+/', '_', strtolower( $raw ) ), '_' );
	$at  = function ( $f ) use ( $data, $lang ) {
		if ( empty( $data[ $f ] ) ) {
			return '';
		}
		$ts = strtotime( $data[ $f ] );
		return slgb_date( $ts, $lang ) . ' · ' . slgb_time( $ts, $lang );
	};
	$new = $at( 'order_created_at' );
	$upd = $at( 'order_status_updated_at' );

	$level = 1;
	if ( preg_match( '/pick/', $key ) ) { $level = 2; }
	if ( preg_match( '/transit/', $key ) ) { $level = 3; }
	if ( preg_match( '/hub|ready|out_for|delivery/', $key ) ) { $level = 4; }
	if ( preg_match( '/delivered|success|payment/', $key ) ) { $level = 5; }

	$labels = array( 'c.acc', 'c.pick', 'c.transit', 'c.out', 'c.del' );
	$pill   = 5 === $level ? 'c.del' : $labels[ $level - 1 ];
	if ( false !== strpos( $key, 'cancel' ) ) {
		return array( array( array( 'c.acc', 'd', $new ), array( 'c.cancel', 'x', $upd ) ), 'c.cancel' );
	}
	if ( false !== strpos( $key, 'return' ) ) {
		$labels[4] = 'c.return';
		$level     = 5;
		$pill      = 'c.return';
	}
	$rows = array();
	foreach ( $labels as $i => $l ) {
		$n      = $i + 1;
		$state  = $n < $level || 5 === $level ? 'd' : ( $n === $level ? 'n' : '' );
		$sub    = 1 === $n ? $new : ( $n === $level ? $upd : '' );
		$rows[] = array( $l, $state, $sub );
	}
	if ( false !== strpos( $key, 'fail' ) ) {
		$rows[ $level - 1 ] = array( 'c.fail', 'x', $upd );
		$pill               = 'c.fail';
	}
	return array( $rows, $pill );
}

/** Find an order from what a customer typed: GB-1042, 1042, or a phone number. */
function slgb_find_order( $q ) {
	$q = trim( slgb_ascii_digits( (string) $q ) );
	if ( preg_match( '/^(?:#|GB-?)?\s*(\d{1,9})$/i', $q, $m ) ) {
		$o = wc_get_order( (int) $m[1] );
		if ( $o && $o->get_meta( '_slgb_deal' ) ) {
			return $o;
		}
	}
	$phone = slgb_phone( $q );
	if ( ! $phone ) {
		return null;
	}
	$orders = wc_get_orders( array(
		'limit'         => 10,
		'billing_phone' => $phone,
		'status'        => array( 'gb-joined', 'gb-balance', 'gb-paid', 'processing', 'completed', 'gb-refunding', 'refunded' ),
		'orderby'       => 'date',
		'order'         => 'DESC',
	) );
	foreach ( $orders as $o ) {
		if ( $o->get_meta( '_slgb_deal' ) && slgb_tracking_id( $o ) ) {
			return $o;
		}
	}
	foreach ( $orders as $o ) {
		if ( $o->get_meta( '_slgb_deal' ) ) {
			return $o;
		}
	}
	return null;
}

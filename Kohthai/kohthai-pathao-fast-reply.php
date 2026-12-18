<?php
/**
 * Plugin Name: Kohthai Pathao Fast Reply (must-use)
 * Description: Answers Pathao's webhook messages in a fraction of a second, then lets WordPress do the usual work after Pathao has its answer. Without it Pathao waited 5-6 s for this site, gave up, and LiteSpeed stopped WordPress mid-way -- so picked / in-transit / delivered updates never reached the order.
 * Version: 1.1.0
 * Author: Kohthai
 *
 * INSTALL: upload this one file to wp-content/mu-plugins/ (make the folder if it is not there).
 * Must-use plugins run automatically; there is nothing to activate. To turn it off, delete the file.
 *
 * What it does, for a POST to /wp-json/ptc/v1/webhook or /wp-json/slb-ste/v1/pathao only
 * (also with a /bn/ prefix, or as ?rest_route=...):
 *   1. checks the X-Pathao-Signature header against the secrets saved on this site
 *      (official Pathao plugin "Webhook Secret" + Send to ERP's own Pathao secret);
 *   2. replies at once: 202 + the header Pathao requires when signed, 401 when not;
 *   3. keeps running after the reply and hands the very same message to WordPress
 *      (official Pathao plugin, Send to ERP, Kohthai Live Tracking) exactly as before.
 * Everything else on the site is untouched.
 */

defined( 'ABSPATH' ) || exit;

if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
	kohthai_pfr_maybe_reply();
}

function kohthai_pfr_route() {
	$uri  = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
	$path = (string) parse_url( $uri, PHP_URL_PATH );
	$path = preg_replace( '#^/bn(?=/)#', '', $path );   // TranslatePress Bengali prefix
	$path = untrailingslashit( $path );
	foreach ( array( '/ptc/v1/webhook', '/slb-ste/v1/pathao' ) as $route ) {
		if ( '/wp-json' . $route === $path ) {
			return $route;
		}
		if ( isset( $_GET['rest_route'] ) && untrailingslashit( (string) $_GET['rest_route'] ) === $route ) {
			return $route;
		}
	}
	return '';
}

function kohthai_pfr_maybe_reply() {
	$route = kohthai_pfr_route();
	if ( '' === $route ) {
		return;
	}
	$sig = (string) ( $_SERVER['HTTP_X_PATHAO_SIGNATURE'] ?? '' );
	$ok  = false;
	if ( '' !== $sig ) {
		$pt  = get_option( 'pt_hms_settings' );
		$ste = get_option( 'slb_ste_settings' );
		foreach ( array( is_array( $pt ) ? ( $pt['webhook_secret'] ?? '' ) : '', is_array( $ste ) ? ( $ste['pathao_secret'] ?? '' ) : '' ) as $secret ) {
			if ( '' !== (string) $secret && hash_equals( (string) $secret, $sig ) ) {
				$ok = true;
			}
		}
	}

	// 1.1.0: Pathao's live status messages arrive with NO User-Agent and no Referer. Wordfence's
	// "Block IPs who send POST requests with blank User-Agent and Referer" then blocks them (503) --
	// the real reason no picked / delivered update ever landed (its setup test sends a User-Agent,
	// so the test always passed). Only a message carrying the correct secret gets a name here;
	// an unsigned blank POST is still blocked by Wordfence exactly as before.
	if ( $ok && '' === trim( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) ) {
		$_SERVER['HTTP_USER_AGENT'] = 'Pathao-Webhook (signature verified by Kohthai Pathao Fast Reply)';
	}

	// From here on, nothing may stop the work when Pathao hangs up.
	ignore_user_abort( true );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 120 );
	}
	$ms   = (int) round( ( microtime( true ) - ( $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime( true ) ) ) * 1000 );
	$body = $ok ? '{"message":"accepted"}' : '{"code":"rest_forbidden","message":"Invalid signature"}';
	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}
	if ( ! headers_sent() ) {
		http_response_code( $ok ? 202 : 401 );
		header( 'Content-Type: application/json; charset=UTF-8' );
		header( 'Cache-Control: no-store' );
		header( 'X-KOHTHAI-Fast-Reply: ' . $ms . 'ms' );
		if ( $ok ) {
			header( 'X-Pathao-Merchant-Webhook-Integration-Secret: f3992ecc-59da-4cbe-a049-a13da2018d51' );
		}
		header( 'Content-Length: ' . strlen( $body ) );
		header( 'Connection: close' );
	}
	echo $body;
	if ( function_exists( 'litespeed_finish_request' ) ) {
		litespeed_finish_request();
	} elseif ( function_exists( 'fastcgi_finish_request' ) ) {
		fastcgi_finish_request();
	} else {
		@flush();
	}
	ob_start(); // anything WordPress prints from now on goes nowhere (Pathao already has its answer)

	// Once every plugin is loaded, run the message through WordPress's normal REST handling.
	add_action(
		'wp_loaded',
		function () use ( $route ) {
			try {
				$request = new WP_REST_Request( 'POST', $route );
				$server  = rest_get_server();
				$request->set_headers( $server->get_headers( wp_unslash( $_SERVER ) ) );
				$request->set_query_params( wp_unslash( $_GET ) );
				$request->set_body( (string) file_get_contents( 'php://input' ) );
				rest_do_request( $request );
			} catch ( \Throwable $e ) {
				error_log( 'kohthai-pathao-fast-reply: ' . $e->getMessage() );
			}
			while ( ob_get_level() > 0 ) {
				ob_end_clean();
			}
			exit;
		},
		0
	);
}

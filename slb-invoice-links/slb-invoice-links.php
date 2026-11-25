<?php
/**
 * Plugin Name:       SLB Invoice Links
 * Description:       Customers open their Smart Living ERP invoice on this website (yoursite/invoice/…), never on the ERP. Settings → Invoice links.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Smart Living Bangladesh
 * License:           GPL-2.0-or-later
 *
 * How it works
 * - The ERP (Settings > Invoice links) sends customers https://<this website>/invoice/<code> (and
 *   /quote/<code>) for the sales of the business location this website belongs to: in SMS, email
 *   and the QR code printed on the invoice.
 * - This plugin answers that address: it asks the ERP for the invoice server to server (with the
 *   key) and shows it here, with a Print button. The visitor's browser never contacts the ERP, so
 *   the ERP's address is not in the address bar, the page, or its source. The ERP sends the
 *   invoice already cut down to what it needs (its CSS, its logo inline).
 * - The ERP only uses this website after checking it: it calls /?slb_invoice_check=<random>, this
 *   plugin answers with an HMAC of it (proves it holds the same key) and whether it can reach the
 *   ERP. So customers never get a link this website cannot open.
 * - Saving this plugin's settings, or turning it on again, asks the ERP to run that check now
 *   ("connect"); turning it off tells the ERP to send this website's locations the ERP link again
 *   ("disconnect"), so links never point at a website that no longer shows invoices.
 * - Never cached (WP Rocket and any page cache), never indexed, never framed.
 */

defined( 'ABSPATH' ) || exit;

define( 'SLB_INV_VERSION', '1.0.0' );

/* ------------------------------------------------------------------ settings */

function slb_inv_erp() {
	return rtrim( (string) get_option( 'slb_inv_erp', '' ), '/' );
}

function slb_inv_key() {
	return (string) get_option( 'slb_inv_key', '' );
}

/** This website's host name, as the ERP has it for the business location (it ignores "www."). */
function slb_inv_site_host() {
	return strtolower( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ) );
}

/* ------------------------------------------------------------------ talking to the ERP */

/**
 * GET {erp}/api/invoice-view with the key.
 *
 * @return array{code:int, json:?array, error:string}
 */
function slb_inv_call( array $args, $timeout = 20 ) {
	$erp = slb_inv_erp();
	$key = slb_inv_key();
	if ( '' === $erp || '' === $key ) {
		return array( 'code' => 0, 'json' => null, 'error' => '' === $erp ? 'no_erp' : 'no_key' );
	}
	$r = wp_remote_get(
		$erp . '/api/invoice-view?' . http_build_query( $args ),
		array(
			'timeout'     => $timeout,
			'redirection' => 2,
			'user-agent'  => 'SLB-Invoice-Links/' . SLB_INV_VERSION . '; ' . slb_inv_site_host(),
			'headers'     => array(
				'X-API-KEY' => $key,
				'Accept'    => 'application/json',
			),
		)
	);
	if ( is_wp_error( $r ) ) {
		return array( 'code' => 0, 'json' => null, 'error' => 'unreachable' );
	}
	$json = json_decode( (string) wp_remote_retrieve_body( $r ), true );

	return array(
		'code'  => (int) wp_remote_retrieve_response_code( $r ),
		'json'  => is_array( $json ) ? $json : null,
		'error' => '',
	);
}

/** 'ok' | 'no_erp' | 'no_key' | 'unauthorized' | 'unreachable' | 'http_NNN' */
function slb_inv_ping() {
	$r = slb_inv_call( array( 'ping' => 1 ), 8 ); // inside the ERP's own 15-second check
	if ( '' !== $r['error'] ) {
		return $r['error'];
	}
	if ( 200 === $r['code'] && ! empty( $r['json']['success'] ) ) {
		return 'ok';
	}

	return 401 === $r['code'] ? 'unauthorized' : 'http_' . $r['code'];
}

/**
 * Ask the ERP to check this website now (settings saved, or the plugin turned on again).
 *
 * @return array{state:string, locations:array, error:string} state: ok | not_set | failed | no_erp | no_key | unauthorized | unreachable | http_NNN
 */
function slb_inv_connect() {
	$ping = slb_inv_ping();
	if ( 'ok' !== $ping ) {
		return array( 'state' => $ping, 'locations' => array(), 'error' => '' );
	}
	// the ERP calls this website back (/?slb_invoice_check=...) before it answers
	$r = slb_inv_call( array( 'connect' => 1, 'site' => slb_inv_site_host() ), 45 );
	$j = is_array( $r['json'] ) ? $r['json'] : array();
	$locations = array_map( 'strval', (array) ( $j['locations'] ?? array() ) );
	if ( '' === $r['error'] && 200 === $r['code'] && ! empty( $j['success'] ) ) {
		return array( 'state' => 'ok', 'locations' => $locations, 'error' => '' );
	}
	if ( isset( $j['error'] ) && 'not_set' === $j['error'] ) {
		return array( 'state' => 'not_set', 'locations' => array(), 'error' => '' );
	}

	return array( 'state' => 'failed', 'locations' => $locations, 'error' => (string) ( $j['error'] ?? ( '' !== $r['error'] ? $r['error'] : 'HTTP ' . $r['code'] ) ) );
}

register_activation_hook(
	__FILE__,
	function () {
		update_option( 'slb_inv_reconnect', 1, false ); // done on the next admin page: the plugin is active by then
	}
);

register_deactivation_hook( __FILE__, 'slb_inv_deactivated' );

function slb_inv_deactivated() {
	delete_option( 'slb_inv_reconnect' );
	if ( '' !== slb_inv_erp() && '' !== slb_inv_key() ) {
		slb_inv_call( array( 'disconnect' => 1, 'site' => slb_inv_site_host() ), 8 );
	}
}

add_action( 'admin_init', 'slb_inv_maybe_reconnect' );

function slb_inv_maybe_reconnect() {
	if ( ! get_option( 'slb_inv_reconnect' ) || ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
		return;
	}
	delete_option( 'slb_inv_reconnect' );
	if ( '' === slb_inv_erp() || '' === slb_inv_key() ) {
		return; // first install: saving the settings connects it
	}
	set_transient( 'slb_inv_notice_' . get_current_user_id(), slb_inv_connect(), 10 * MINUTE_IN_SECONDS );
}

/* ------------------------------------------------------------------ the public addresses */

add_action( 'init', 'slb_inv_boot', -1000 );

function slb_inv_boot() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}
	$method = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
	if ( 'GET' !== $method && 'HEAD' !== $method ) {
		return;
	}
	if ( isset( $_GET['slb_invoice_check'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		slb_inv_check_endpoint( (string) wp_unslash( $_GET['slb_invoice_check'] ) ); // phpcs:ignore
	}
	$m = slb_inv_match( (string) ( $_SERVER['REQUEST_URI'] ?? '' ) );
	if ( $m ) {
		slb_inv_serve( $m['token'] );
	}
}

/**
 * /invoice/<code> or /quote/<code>, also under a language prefix (/bn/invoice/... on the
 * TranslatePress site) and a WordPress installed in a folder.
 *
 * @return array{type:string, token:string}|null
 */
function slb_inv_match( $request_uri ) {
	$path = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
	$home = rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
	if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
		$path = substr( $path, strlen( $home ) );
	}
	if ( preg_match( '#^/(?:[a-z]{2}(?:[-_][A-Za-z]{2})?/)?(invoice|quote)/([A-Za-z0-9]{16,64})/?$#', $path, $m ) ) {
		return array( 'type' => $m[1], 'token' => $m[2] );
	}

	return null;
}

/** Nothing may cache these pages: they are one customer's invoice. */
function slb_inv_no_cache() {
	foreach ( array( 'DONOTCACHEPAGE', 'DONOTROCKETOPTIMIZE', 'DONOTMINIFY', 'DONOTMINIFYCSS', 'DONOTMINIFYJS', 'DONOTCDN', 'DONOTLAZYLOAD' ) as $c ) {
		if ( ! defined( $c ) ) {
			define( $c, true );
		}
	}
	do_action( 'litespeed_control_set_nocache', 'slb invoice' );
	if ( ! headers_sent() ) {
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'" );
	}
}

/** WP Rocket: never cache these addresses (used when WP Rocket rewrites its cache rules). */
add_filter(
	'rocket_cache_reject_uri',
	function ( $uris ) {
		$uris   = (array) $uris;
		$uris[] = '/(.*/)?invoice/(.*)';
		$uris[] = '/(.*/)?quote/(.*)';

		return $uris;
	}
);

/** The ERP's settings check: "do you hold our key, and can you reach us?" */
function slb_inv_check_endpoint( $nonce ) {
	slb_inv_no_cache();
	if ( ! headers_sent() ) {
		header( 'Content-Type: application/json; charset=utf-8' );
	}
	$out = array( 'slb_invoice' => 1, 'v' => SLB_INV_VERSION );
	if ( ! preg_match( '/^[A-Za-z0-9]{16,64}$/', $nonce ) ) {
		status_header( 400 );
		$out['error'] = 'bad_request';
		echo wp_json_encode( $out );
		exit;
	}
	if ( slb_inv_hits( 'checks' ) >= 30 ) {
		status_header( 429 );
		$out['error'] = 'busy';
		echo wp_json_encode( $out );
		exit;
	}
	slb_inv_hits( 'checks', true );

	$key        = slb_inv_key();
	$out['sig'] = '' !== $key ? hash_hmac( 'sha256', $nonce, $key ) : '';
	$out['erp'] = slb_inv_ping();
	update_option( 'slb_inv_last_check', array( 'time' => time(), 'erp' => $out['erp'] ), false );
	echo wp_json_encode( $out );
	exit;
}

/** Client IP for the wrong-link limit. */
function slb_inv_ip() {
	return (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
}

/**
 * A counter in a FIXED 10-minute window (a sliding one would never end while hits keep coming).
 * $add: count one more. Returns the count.
 */
function slb_inv_hits( $what, $add = false ) {
	$key = 'slb_inv_' . $what . '_' . (int) floor( time() / 600 );
	$n   = (int) get_transient( $key );
	if ( $add ) {
		set_transient( $key, ++$n, 11 * MINUTE_IN_SECONDS );
	}

	return $n;
}

function slb_inv_serve( $token ) {
	slb_inv_no_cache();

	$miss = 'miss_' . md5( slb_inv_ip() );
	if ( slb_inv_hits( $miss ) >= 60 ) { // generous: Bangladeshi mobile networks put many customers behind one IP
		slb_inv_page_message( 429, 'busy' );
	}

	$r = slb_inv_call(
		array(
			'token' => $token,
			'site'  => slb_inv_site_host(),
		)
	);
	$j = $r['json'];
	if ( 200 === $r['code'] && ! empty( $j['success'] ) && isset( $j['html'] ) && is_string( $j['html'] ) && '' !== trim( $j['html'] ) ) {
		slb_inv_page_invoice( $j );
	}
	if ( 404 === $r['code'] ) {
		slb_inv_hits( $miss, true );
		slb_inv_page_message( 404, 'not_found' );
	}
	if ( '' !== $r['error'] || 401 === $r['code'] || $r['code'] >= 500 || 0 === $r['code'] ) {
		error_log( 'SLB Invoice Links: the ERP could not be asked (' . ( '' !== $r['error'] ? $r['error'] : 'HTTP ' . $r['code'] ) . ')' ); // phpcs:ignore
	}
	slb_inv_page_message( 503, 'unavailable' );
}

/* ------------------------------------------------------------------ pages */

/** The ERP's HTML is ours, but a page on this domain never runs anything it was sent. */
function slb_inv_safe_html( $html ) {
	$html = preg_replace( '#<(script|iframe|object|embed|frame|frameset|applet|base|meta|link)\b[^>]*>.*?</\1\s*>#is', '', (string) $html );
	$html = preg_replace( '#<(script|iframe|object|embed|frame|frameset|applet|base|meta|link)\b[^>]*/?>#is', '', $html );
	// inside tags only (never the invoice's text): on...= handlers, javascript: links
	$html = preg_replace_callback(
		'#<[a-zA-Z][^>]*>#',
		function ( $t ) {
			$tag = preg_replace( '#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $t[0] );

			return preg_replace( '#\s(href|src|action|formaction|xlink:href)\s*=\s*(["\']?)\s*(?:javascript|vbscript):[^"\'>]*\2#i', ' $1="#"', $tag );
		},
		$html
	);

	return slb_inv_without_erp( $html );
}

/** Belt and braces: the ERP's address never reaches the page (the ERP already removes it). */
function slb_inv_without_erp( $text ) {
	$host = strtolower( (string) wp_parse_url( slb_inv_erp(), PHP_URL_HOST ) );
	if ( '' === $host || slb_inv_site_host() === $host ) {
		return $text;
	}
	$text = preg_replace( '#(?:https?:)?//' . preg_quote( $host, '#' ) . '(?![\w.-])[^\s"\'<>)]*#i', '', (string) $text );

	return preg_replace( '#(?<![\w.-])' . preg_quote( $host, '#' ) . '(?![\w-])#i', '', $text );
}

function slb_inv_css( $css ) {
	$css = str_ireplace( '</style', '<\/style', (string) $css );

	return slb_inv_without_erp( $css );
}

/** Shared top bar: this website's name (home link) and, on an invoice, Print. */
function slb_inv_bar( $print ) {
	$name = get_bloginfo( 'name' );
	$icon = function_exists( 'get_site_icon_url' ) ? get_site_icon_url( 64 ) : '';
	$out  = '<header class="slb-inv-bar"><a class="slb-inv-home" href="' . esc_url( home_url( '/' ) ) . '">';
	if ( $icon ) {
		$out .= '<img src="' . esc_url( $icon ) . '" alt="" width="28" height="28" data-no-lazy="1" class="skip-lazy">';
	}
	$out .= '<span>' . esc_html( $name ) . '</span></a>';
	if ( $print ) {
		$out .= '<button type="button" class="slb-inv-print" onclick="window.print()">'
			. '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V3h12v6"/><rect x="6" y="14" width="12" height="7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/></svg>'
			. 'Print / Save PDF</button>';
	}

	return $out . '</header>';
}

function slb_inv_shell_css() {
	return 'html{background:#fff!important;color-scheme:light}'
		. 'body.slb-inv-page{margin:0;padding:0 0 32px;background:#fff}'
		. '.slb-inv-bar{box-sizing:border-box;max-width:780px;margin:0 auto;padding:14px 15px;display:flex;align-items:center;justify-content:space-between;gap:12px;font:600 15px/1.3 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif}'
		. '.slb-inv-bar a.slb-inv-home,.slb-inv-bar a.slb-inv-home:hover,.slb-inv-bar a.slb-inv-home:focus{display:inline-flex;align-items:center;gap:8px;color:#1f2937;text-decoration:none;min-width:0}'
		. '.slb-inv-home span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'
		. '.slb-inv-home img{width:28px;height:28px;border-radius:6px;display:block;flex:none}'
		. '.slb-inv-print{display:inline-flex;align-items:center;gap:6px;flex:none;border:0;border-radius:8px;padding:9px 16px;background:#1f2937;color:#fff;font:600 14px/1 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;cursor:pointer}'
		. '.slb-inv-print:hover{background:#111827}.slb-inv-print:focus-visible{outline:3px solid #93c5fd;outline-offset:2px}'
		. '.slb-inv-paper{max-width:780px;margin:0 auto;border:1px solid #ccc;padding:15px;box-sizing:border-box;background:#fff}'
		. '.slb-inv-msg{max-width:520px;margin:48px auto 0;padding:28px 24px;border:1px solid #e5e7eb;border-radius:12px;text-align:center;font:400 15px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;color:#374151}'
		. '.slb-inv-msg h1{font-size:20px;line-height:1.35;margin:0 0 8px;color:#111827}.slb-inv-msg p{margin:0 0 6px}.slb-inv-msg .bn{margin-top:14px;color:#4b5563}'
		. '.slb-inv-msg a,.slb-inv-msg a:hover{display:inline-block;margin-top:18px;padding:10px 18px;border-radius:8px;background:#1f2937;color:#fff;text-decoration:none;font-weight:600}'
		. '@media print{.slb-inv-bar{display:none!important}body.slb-inv-page{padding:0}.slb-inv-paper{border:0;padding:0;max-width:none}}';
}

function slb_inv_document( $title, $head_css, $body, $status, $extra_head = '' ) {
	status_header( $status );
	if ( ! headers_sent() ) {
		header( 'Content-Type: text/html; charset=utf-8' );
	}
	$icon = function_exists( 'get_site_icon_url' ) ? get_site_icon_url( 32 ) : '';
	echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
		. '<meta name="viewport" content="width=device-width, initial-scale=1">'
		. '<meta name="robots" content="noindex, nofollow"><meta name="referrer" content="no-referrer"><meta name="color-scheme" content="light">'
		. '<title>' . esc_html( $title ) . '</title>' . $extra_head
		. ( $icon ? '<link rel="icon" href="' . esc_url( $icon ) . '">' : '' )
		. ( '' !== $head_css ? '<style id="slb-inv-receipt-css" data-no-optimize="1" data-no-minify="1">' . $head_css . '</style>' : '' )
		. '<style id="slb-inv-css" data-no-optimize="1" data-no-minify="1">' . slb_inv_shell_css() . '</style>'
		. '</head><body class="slb-inv-page">' . $body . '</body></html>';
	exit;
}

function slb_inv_page_invoice( array $j ) {
	$html = slb_inv_safe_html( $j['html'] );
	$html = preg_replace( '#<img\b(?![^>]*data-no-lazy)#i', '<img data-no-lazy="1"', $html );
	// "Invoice SLA000744 | AUN Projector Bangladesh": the tab and link previews name this website
	$no    = trim( (string) ( $j['invoice_no'] ?? '' ) );
	$title = '' !== $no
		? ( ! empty( $j['is_quote'] ) ? 'Quotation ' : 'Invoice ' ) . $no . ' | ' . get_bloginfo( 'name' )
		: trim( (string) ( $j['title'] ?? '' ) );
	$title = slb_inv_without_erp( $title );
	$icon  = function_exists( 'get_site_icon_url' ) ? get_site_icon_url( 512 ) : '';
	$og    = '<meta property="og:type" content="website"><meta property="og:title" content="' . esc_attr( $title ) . '">'
		. '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '">'
		. ( $icon ? '<meta property="og:image" content="' . esc_url( $icon ) . '">' : '' );
	slb_inv_document(
		$title,
		slb_inv_css( (string) ( $j['css'] ?? '' ) ),
		slb_inv_bar( true ) . '<main class="slb-inv-paper">' . $html . '</main>',
		200,
		$og
	);
}

function slb_inv_page_message( $status, $what ) {
	$t = array(
		'not_found'   => array(
			'We could not find this invoice',
			'Please check the link in your SMS, or contact us.',
			'ইনভয়েসটি পাওয়া যায়নি। আপনার এসএমএস-এর লিংকটি আবার দেখুন, অথবা আমাদের সাথে যোগাযোগ করুন।',
		),
		'unavailable' => array(
			'The invoice cannot be shown right now',
			'Please try again in a few minutes.',
			'এই মুহূর্তে ইনভয়েসটি দেখানো যাচ্ছে না। কয়েক মিনিট পরে আবার চেষ্টা করুন।',
		),
		'busy'        => array(
			'Too many tries',
			'Please wait a few minutes, then open the link from your SMS again.',
			'অনেকবার চেষ্টা করা হয়েছে। কয়েক মিনিট অপেক্ষা করে এসএমএস-এর লিংকটি আবার খুলুন।',
		),
	);
	$m = $t[ $what ] ?? $t['unavailable'];
	if ( 503 === $status && ! headers_sent() ) {
		header( 'Retry-After: 120' );
	}
	$body = slb_inv_bar( false ) . '<main class="slb-inv-msg"><h1>' . esc_html( $m[0] ) . '</h1><p>' . esc_html( $m[1] ) . '</p>'
		. '<p class="bn" lang="bn">' . esc_html( $m[2] ) . '</p>'
		. '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( sprintf( 'Go to %s', get_bloginfo( 'name' ) ) ) . '</a></main>';
	slb_inv_document( $m[0] . ' – ' . get_bloginfo( 'name' ), '', $body, $status );
}

/* ------------------------------------------------------------------ admin: Settings > Invoice links */

add_action(
	'admin_menu',
	function () {
		add_options_page( 'Invoice links', 'Invoice links', 'manage_options', 'slb-invoice-links', 'slb_inv_admin_page' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=slb-invoice-links' ) ) . '">Settings</a>' );

		return $links;
	}
);

add_action( 'admin_post_slb_inv_save', 'slb_inv_admin_save' );

function slb_inv_admin_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.', 403 );
	}
	check_admin_referer( 'slb_inv_save' );
	$erp = trim( (string) wp_unslash( $_POST['slb_inv_erp'] ?? '' ) );
	$key = trim( (string) wp_unslash( $_POST['slb_inv_key'] ?? '' ) );
	$msg = 'saved';
	if ( '' !== $erp ) {
		if ( ! preg_match( '#^https?://#i', $erp ) ) {
			$erp = 'https://' . $erp;
		}
		$erp = esc_url_raw( $erp, array( 'https', 'http' ) );
		$p   = wp_parse_url( $erp );
		if ( empty( $p['host'] ) ) {
			$erp = '';
			$msg = 'bad_erp';
		} else {
			$erp = $p['scheme'] . '://' . $p['host'] . ( ! empty( $p['port'] ) ? ':' . (int) $p['port'] : '' ) . rtrim( (string) ( $p['path'] ?? '' ), '/' );
		}
	}
	if ( 'bad_erp' !== $msg ) {
		update_option( 'slb_inv_erp', $erp, false );
	}
	if ( '' !== $key ) { // empty = keep the saved key
		update_option( 'slb_inv_key', preg_replace( '/[^A-Za-z0-9]/', '', $key ), false );
	}
	if ( 'bad_erp' !== $msg ) {
		set_transient( 'slb_inv_notice_' . get_current_user_id(), slb_inv_connect(), 10 * MINUTE_IN_SECONDS );
	}
	wp_safe_redirect( add_query_arg( array( 'page' => 'slb-invoice-links', 'slb_msg' => $msg ), admin_url( 'options-general.php' ) ) );
	exit;
}

/** [notice type, text] for a slb_inv_connect() result. */
function slb_inv_connect_text( array $c ) {
	$host = slb_inv_site_host();
	if ( 'ok' === $c['state'] ) {
		return array( 'success', sprintf( 'Connected. The ERP now sends the invoice links of %s to this website.', $c['locations'] ? implode( ', ', $c['locations'] ) : 'its business location' ) );
	}
	if ( 'not_set' === $c['state'] ) {
		return array( 'warning', sprintf( 'The ERP accepted the key, but no business location uses this website yet. In the ERP: Settings > Invoice links, enter %s next to this brand\'s location and press "Save and check the websites".', $host ) );
	}
	if ( 'failed' === $c['state'] ) {
		return array( 'error', 'The ERP accepted the key, but its check of this website failed: ' . $c['error'] );
	}

	return slb_inv_ping_text( $c['state'] );
}

function slb_inv_ping_text( $ping ) {
	$t = array(
		'ok'           => array( 'success', 'Connected: the ERP accepted this website\'s key.' ),
		'no_erp'       => array( 'warning', 'Enter the ERP address.' ),
		'no_key'       => array( 'warning', 'Enter the key from the ERP (Settings > Invoice links).' ),
		'unauthorized' => array( 'error', 'The ERP did not accept this key. Copy it again from the ERP (Settings > Invoice links).' ),
		'unreachable'  => array( 'error', 'Could not connect to the ERP address. Check it (for example https://portal.example.com).' ),
	);

	return $t[ $ping ] ?? array( 'error', 'The ERP answered unexpectedly (' . $ping . '). Check the ERP address.' );
}

function slb_inv_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$erp     = slb_inv_erp();
	$has_key = '' !== slb_inv_key();
	$msg     = sanitize_key( (string) ( $_GET['slb_msg'] ?? '' ) ); // phpcs:ignore
	$host    = slb_inv_site_host();
	echo '<div class="wrap"><h1>Invoice links</h1>';
	if ( 'bad_erp' === $msg ) {
		echo '<div class="notice notice-error"><p>That ERP address is not a web address. Nothing about it was saved.</p></div>';
	}
	slb_inv_print_result_notice( 'saved' === $msg ? 'Saved. ' : '' );
	echo '<p style="max-width:760px">Customers open their invoice on this website: <code>' . esc_html( home_url( '/invoice/…' ) ) . '</code>. '
		. 'The invoice comes from the ERP behind the scenes; the ERP\'s address is never shown.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'slb_inv_save' );
	echo '<input type="hidden" name="action" value="slb_inv_save"><table class="form-table" role="presentation">';
	echo '<tr><th scope="row"><label for="slb_inv_erp">ERP address</label></th><td><input type="text" inputmode="url" class="regular-text" id="slb_inv_erp" name="slb_inv_erp" value="' . esc_attr( $erp ) . '" placeholder="https://portal.example.com" autocomplete="off" spellcheck="false">'
		. '<p class="description">From the ERP: Settings &gt; Invoice links.</p></td></tr>';
	echo '<tr><th scope="row"><label for="slb_inv_key">Key</label></th><td><input type="password" class="regular-text" id="slb_inv_key" name="slb_inv_key" value="" placeholder="' . esc_attr( $has_key ? 'saved (leave empty to keep it)' : 'paste the key' ) . '" autocomplete="new-password" spellcheck="false">'
		. '<p class="description">From the same ERP page. Keep it private.</p></td></tr>';
	echo '</table>';
	submit_button( 'Save and test the connection' );
	echo '</form>';
	echo '<h2>How it connects</h2><ol style="max-width:760px">'
		. '<li>In the ERP, <strong>Settings &gt; Invoice links</strong>: this brand\'s business location has the website <code>' . esc_html( $host ) . '</code>.</li>'
		. '<li>Here: paste the ERP address and the key, then <strong>Save and test the connection</strong>. The ERP checks this website and starts using it; the ERP page shows <em>Connected</em>.</li>'
		. '<li>Turning this plugin off sends that location\'s customers the ERP link again; turning it on reconnects it.</li></ol>';
	$last = get_option( 'slb_inv_last_check' );
	if ( is_array( $last ) && ! empty( $last['time'] ) ) {
		$p = slb_inv_ping_text( (string) $last['erp'] );
		echo '<p class="description">Last check by the ERP: ' . esc_html( wp_date( 'j M Y, H:i', (int) $last['time'] ) ) . ' (' . esc_html( $p[1] ) . ')</p>';
	}
	echo '</div>';
}

/** The result of the last save / reconnect, once. */
function slb_inv_print_result_notice( $prefix = '' ) {
	$key = 'slb_inv_notice_' . get_current_user_id();
	$c   = get_transient( $key );
	if ( ! is_array( $c ) || empty( $c['state'] ) ) {
		return;
	}
	delete_transient( $key );
	$p = slb_inv_connect_text( $c );
	echo '<div class="notice notice-' . esc_attr( $p[0] ) . '"><p><strong>Invoice links:</strong> ' . esc_html( $prefix . $p[1] ) . '</p></div>';
}

add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'settings_page_slb-invoice-links' === $screen->id ) {
			return; // that page prints its own
		}
		slb_inv_print_result_notice();
		if ( ( '' === slb_inv_erp() || '' === slb_inv_key() ) && $screen && in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) ) {
			echo '<div class="notice notice-warning"><p><strong>SLB Invoice Links</strong> is not set up yet: '
				. '<a href="' . esc_url( admin_url( 'options-general.php?page=slb-invoice-links' ) ) . '">enter the ERP address and the key</a>.</p></div>';
		}
	}
);

register_uninstall_hook( __FILE__, 'slb_inv_uninstall' );

function slb_inv_uninstall() {
	delete_option( 'slb_inv_erp' );
	delete_option( 'slb_inv_key' );
	delete_option( 'slb_inv_last_check' );
	delete_option( 'slb_inv_reconnect' );
}

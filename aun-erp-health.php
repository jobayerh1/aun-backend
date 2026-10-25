<?php
/**
 * AUN — ERP connection health check (read-only).
 *
 * Upload to the WordPress root (next to wp-config.php) and open:
 *   https://aun-projector.com.bd/aun-erp-health.php?key=1b33f6db75325cf69eee5405
 *
 * Tests every link between the website / app and the ERP, using the plugins' OWN
 * stored settings and code, from this server:
 *   1. Warranty serials  (SLB ERP Sync, hourly)   /api/warranty-serials
 *   2. The hourly import log — did it run since the ERP upgrade?
 *   3. AUN Care app lookup by phone + by serial    /api/app-lookup/*
 *   4. Repair status (app + website tracker)       /api/repair-status
 *   5. Spare-parts purchase lookup                  /api/sales-lookup
 * It changes nothing: every call is a GET and nothing is saved. Phone numbers and
 * serials are masked. DELETE THIS FILE when done.
 */
const AUN_HEALTH_KEY = '1b33f6db75325cf69eee5405';

if ( ! isset( $_GET['key'] ) || ! is_string( $_GET['key'] ) || ! hash_equals( AUN_HEALTH_KEY, $_GET['key'] ) ) {
	http_response_code( 404 );
	exit( 'Not found.' );
}
define( 'DONOTCACHEPAGE', true );
require __DIR__ . '/wp-load.php';
nocache_headers();
header( 'X-Robots-Tag: noindex, nofollow' );

$PHONE = '01719151023';       // a customer with two ERP purchases (used in earlier checks)
$JOB   = '2026/0112';         // a recent real job sheet
$rows  = array();
$mask  = function ( $s ) {
	$s = preg_replace( '/(01\d)\d{6}(\d{2})/', '$1******$2', (string) $s );
	return preg_replace( '/\b([A-Z0-9]{3})[A-Z0-9]{4,}([A-Z0-9]{2})\b/', '$1•••$2', $s );
};
$add = function ( $name, $ok, $detail, $secs = null ) use ( &$rows ) {
	$rows[] = array( 'check' => $name, 'ok' => $ok, 'detail' => $detail, 'secs' => $secs );
};
$timed = function ( $fn ) {
	$t = microtime( true );
	$r = $fn();
	return array( $r, round( microtime( true ) - $t, 2 ) );
};

/* ---- ERP connection settings (shared by SLB ERP Sync and the app API) ---- */
$opts   = get_option( 'slb_sync_settings', array() );
$opts   = is_array( $opts ) ? $opts : array();
$base   = untrailingslashit( trim( (string) ( $opts['erp_base_url'] ?? '' ) ) );
$secret = trim( (string) ( $opts['erp_secret'] ?? '' ) );
$group  = (int) ( $opts['dealer_group_id'] ?? 0 );
$add( 'ERP settings (SLB ERP Sync)', '' !== $base && '' !== $secret,
	'base URL: ' . ( $base ?: '(empty)' ) . ' · secret set: ' . ( $secret ? 'yes' : 'NO' ) . ' · dealer group: ' . $group
	. ' · last sync date: ' . ( $opts['last_sync_date'] ?? '—' ) );

/* ---- 1. warranty serials ---- */
if ( $base && $secret ) {
	list( $resp, $secs ) = $timed( function () use ( $base, $secret, $group ) {
		return wp_remote_get( add_query_arg( array(
			'since' => gmdate( 'Y-m-d', time() - 14 * DAY_IN_SECONDS ), 'dealer_group_id' => $group, 'per_page' => 5,
		), $base . '/api/warranty-serials' ), array( 'timeout' => 20, 'headers' => array( 'X-Warranty-Secret' => $secret, 'Accept' => 'application/json' ) ) );
	} );
	if ( is_wp_error( $resp ) ) {
		$add( '1. Warranty serials API', false, 'transport error: ' . $resp->get_error_message(), $secs );
	} else {
		$code = wp_remote_retrieve_response_code( $resp );
		$j    = json_decode( wp_remote_retrieve_body( $resp ), true );
		$n    = is_array( $j['data'] ?? null ) ? count( $j['data'] ) : 0;
		$add( '1. Warranty serials API', 200 === $code && ! empty( $j['success'] ),
			'HTTP ' . $code . ' · success=' . var_export( $j['success'] ?? null, true ) . ' · rows in last 14 days (first page): ' . $n
			. ( isset( $j['total'] ) ? ' · total: ' . (int) $j['total'] : '' )
			. ( is_array( $j ) ? '' : ' · NOT JSON: ' . esc_html( substr( wp_remote_retrieve_body( $resp ), 0, 120 ) ) ), $secs );
	}
}

/* ---- 1b. (optional, ?serials=YYYY-MM-DD) every serial the ERP sends since that date,
       and how / when it got into the warranty list — answers "why were N skipped?" ---- */
if ( isset( $_GET['serials'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['serials'] ) && $base && $secret ) {
	global $wpdb;
	$since_q  = (string) $_GET['serials'];
	$t_ser    = $wpdb->prefix . 'slb_serials';
	$items    = array();
	$err      = '';
	for ( $off = 0, $pg = 0; $pg < 20; $pg++, $off += 500 ) {
		$resp = wp_remote_get( add_query_arg( array( 'since' => $since_q, 'dealer_group_id' => $group, 'per_page' => 500, 'offset' => $off ), $base . '/api/warranty-serials' ),
			array( 'timeout' => 30, 'headers' => array( 'X-Warranty-Secret' => $secret, 'Accept' => 'application/json' ) ) );
		if ( is_wp_error( $resp ) ) { $err = $resp->get_error_message(); break; }
		$j = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( empty( $j['success'] ) ) { $err = 'HTTP ' . wp_remote_retrieve_response_code( $resp ); break; }
		$items = array_merge( $items, (array) ( $j['data'] ?? array() ) );
		$more  = isset( $j['has_more'] ) ? (bool) $j['has_more'] : ( count( (array) ( $j['data'] ?? array() ) ) >= 500 );
		if ( ! $more ) { break; }
	}
	$today = current_time( 'Y-m-d' );
	$lines = array();
	$tally = array();
	foreach ( $items as $it ) {
		$s   = (string) ( $it['serial'] ?? '' );
		if ( '' === $s ) { continue; }
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT source, created_at, distributor_id, registered FROM $t_ser WHERE serial = %s", $s ) );
		if ( ! $row ) {
			$why = 'NOT in the warranty list';
		} elseif ( substr( (string) $row->created_at, 0, 10 ) === $today && 'erp_sync' === $row->source ) {
			$why = 'NEW — imported today';
		} elseif ( 'erp_sync' === $row->source ) {
			$why = 'already there — imported by the ERP sync on ' . substr( (string) $row->created_at, 0, 10 );
		} else {
			$why = 'already there — added by hand (' . ( $row->source ?: 'unknown' ) . ') on ' . substr( (string) $row->created_at, 0, 10 );
		}
		$key = preg_replace( '/ on \d{4}-\d{2}-\d{2}$/', '', $why );
		$tally[ $key ] = ( $tally[ $key ] ?? 0 ) + 1;
		// Which dealer the ERP sale is to (matched the way the import matches it), and —
		// for a serial already in the list — which dealer + ship date the list still holds.
		$t_dist   = $wpdb->prefix . 'slb_distributors';
		$new_dist = $wpdb->get_var( $wpdb->prepare( "SELECT name FROM $t_dist WHERE erp_customer_id = %d LIMIT 1", (int) ( $it['contact_id'] ?? 0 ) ) );
		$new_who  = $new_dist ?: ( trim( (string) ( $it['dealer_name'] ?? '' ) ) ?: 'ERP contact #' . (int) ( $it['contact_id'] ?? 0 ) );
		$old_who  = '';
		if ( $row ) {
			$old_name = $row->distributor_id ? $wpdb->get_var( $wpdb->prepare( "SELECT name FROM $t_dist WHERE id = %d", (int) $row->distributor_id ) ) : '';
			$shipped  = $wpdb->get_var( $wpdb->prepare( "SELECT shipped_date FROM $t_ser WHERE serial = %s", $s ) );
			$old_who  = "\n      list holds: dealer " . ( $old_name ?: '(none)' ) . ', shipped ' . ( $shipped ?: '?' )
				. ( $old_name && $new_dist && $old_name !== $new_dist ? '  ⚠ DIFFERENT DEALER' : ( $old_name && $old_name === $new_dist ? '  (same dealer)' : '' ) );
		}
		$lines[] = substr( $s, 0, 3 ) . '•••' . substr( $s, -2 ) . ' · ' . ( $it['invoice_no'] ?? '?' ) . ' dated ' . substr( (string) ( $it['sale_date'] ?? '?' ), 0, 10 )
			. ' · ' . ( $it['product_name'] ?? '?' ) . ' · to ' . $new_who . ' · ' . $why
			. ( $row && (int) $row->registered ? ' · WARRANTY ALREADY REGISTERED' : '' ) . $old_who;
	}
	$summary = array();
	foreach ( $tally as $k => $n ) { $summary[] = $n . ' × ' . $k; }
	$add( '1b. Serials from the ERP since ' . $since_q . ' (' . count( $items ) . ')', '' === $err,
		( $err ? 'ERROR: ' . $err . "\n" : '' ) . implode( "\n", $summary ) . "\n\n" . implode( "\n", $lines ) );
}

/* ---- 2. the hourly import log ---- */
global $wpdb;
$t_log = $wpdb->prefix . 'slb_sync_log';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_log ) ) === $t_log ) {
	$log = $wpdb->get_results( "SELECT synced_at, status, serials_new, serials_skipped, serials_total, erp_since, message FROM $t_log ORDER BY id DESC LIMIT 8" );
	$lines = array();
	foreach ( (array) $log as $l ) {
		$lines[] = $l->synced_at . ' · ' . $l->status . ' · new ' . (int) $l->serials_new . ', skipped ' . (int) $l->serials_skipped . ', total ' . (int) $l->serials_total
			. ( $l->message ? ' · ' . $mask( substr( $l->message, 0, 140 ) ) : '' );
	}
	$last_ok = $log && 'ok' === strtolower( (string) $log[0]->status );
	$add( '2. Hourly serial import (last 8 runs, newest first)', $last_ok, $lines ? implode( "\n", $lines ) : 'no runs logged' );
} else {
	$add( '2. Hourly serial import', false, 'log table not found' );
}

/* ---- 3. AUN Care app lookups ---- */
if ( class_exists( 'AUN_App_ERP' ) ) {
	list( $devs, $secs ) = $timed( function () use ( $PHONE ) { return AUN_App_ERP::lookup_phone( '880' . substr( $PHONE, 1 ) ); } );
	if ( is_wp_error( $devs ) ) {
		$add( '3a. App: devices by phone', false, $devs->get_error_code() . ': ' . $devs->get_error_message(), $secs );
		$devs = array();
	} else {
		$models = array_map( function ( $d ) { return ( $d['model'] ?? $d['product'] ?? '?' ) . ' (' . ( $d['purchase_date'] ?? $d['date'] ?? '?' ) . ')'; }, (array) $devs );
		$add( '3a. App: devices by phone', count( (array) $devs ) > 0, count( (array) $devs ) . ' device(s): ' . implode( ', ', $models ), $secs );
	}
	$serial = '';
	foreach ( (array) $devs as $d ) { if ( ! empty( $d['serial'] ) ) { $serial = (string) $d['serial']; break; } }
	if ( $serial ) {
		delete_transient( 'aun_app_erp_s_' . md5( strtoupper( $serial ) ) ); // ask the ERP, not the 10-minute cache
		list( $one, $secs ) = $timed( function () use ( $serial ) { return AUN_App_ERP::lookup_serial( $serial ); } );
		$add( '3b. App: device by serial', is_array( $one ), is_wp_error( $one ) ? $one->get_error_message() : ( is_array( $one ) ? 'found (' . $mask( $serial ) . ')' : 'not found (' . $mask( $serial ) . ')' ), $secs );
	} else {
		$add( '3b. App: device by serial', null, 'skipped — no serial came back with the phone lookup' );
	}
	if ( method_exists( 'AUN_App_ERP', 'repair_by_job_sheet' ) ) {
		list( $rep, $secs ) = $timed( function () use ( $JOB ) { return AUN_App_ERP::repair_by_job_sheet( $JOB ); } );
		$ok = ! is_wp_error( $rep ) && ! empty( $rep );
		$add( '4a. App: repair by job sheet ' . $JOB, $ok, is_wp_error( $rep ) ? $rep->get_error_message() : ( $ok ? 'found · status: ' . esc_html( (string) ( $rep['status'] ?? ( $rep[0]['status'] ?? '?' ) ) ) : 'not found' ), $secs );
	}
} else {
	$add( '3. AUN Care app API', null, 'aun-app-api plugin not active' );
}

/* ---- 4b. website repair tracker (its own REST proxy) ---- */
if ( function_exists( 'rest_do_request' ) ) {
	$req = new WP_REST_Request( 'GET', '/slb/v1/repair-status' );
	$req->set_query_params( array( 'search_by' => 'job_sheet', 'query' => $JOB ) );
	list( $res, $secs ) = $timed( function () use ( $req ) { return rest_do_request( $req ); } );
	$data = $res->get_data();
	$ok   = 200 === $res->get_status() && ! empty( $data['success'] );
	$st   = is_array( $data['data'] ?? null ) ? ( $data['data']['status'] ?? ( $data['data'][0]['status'] ?? '?' ) ) : '?';
	$add( '4b. Website repair tracker ' . $JOB, $ok, 'HTTP ' . $res->get_status() . ' · ' . ( $ok ? 'status: ' . esc_html( (string) $st ) : esc_html( (string) ( $data['message'] ?? wp_json_encode( $data ) ) ) ), $secs );
}

/* ---- 5. spare parts ---- */
if ( class_exists( 'AUN_SP_Lookup' ) ) {
	list( $r, $secs ) = $timed( function () use ( $PHONE ) { return AUN_SP_Lookup::find_all( 'mobile', $PHONE ); } );
	$m = (array) ( $r['matches'] ?? array() );
	$src = array_count_values( array_map( function ( $x ) { return $x['source'] ?? '?'; }, $m ) );
	$add( '5. Spare parts: purchases by phone', ! empty( $r['found'] ) && empty( $r['erp_unavailable'] ),
		count( $m ) . ' purchase(s) · from ' . wp_json_encode( $src ) . ( ! empty( $r['erp_unavailable'] ) ? ' · ERP UNAVAILABLE' : '' ), $secs );
}

/* ---- output ---- */
if ( isset( $_GET['format'] ) && 'json' === $_GET['format'] ) {
	header( 'Content-Type: application/json; charset=utf-8' );
	echo wp_json_encode( array( 'site' => home_url(), 'time' => current_time( 'mysql' ), 'checks' => $rows ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	exit;
}
header( 'Content-Type: text/html; charset=utf-8' );
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>ERP health</title>
<style data-no-optimize="1" data-no-minify="1">
body{font:14px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;margin:0;padding:16px;background:#f5f7fa;color:#1d2733}
.c{background:#fff;border:1px solid #dde3ea;border-radius:10px;padding:12px 16px;margin:0 0 10px;max-width:980px}
.h{font-weight:700}.ok{color:#15803d}.bad{color:#b91c1c}.skip{color:#64748b}
pre{white-space:pre-wrap;margin:6px 0 0;font:12.5px/1.5 ui-monospace,Consolas,monospace;color:#334155}
.warn{background:#fff6e5;border-color:#f3c46b}
</style></head><body>
<div class="c warn"><strong>Read-only check.</strong> Delete <code>aun-erp-health.php</code> from the server when you are done.</div>
<div class="c"><span class="h">ERP connection health</span> · <?php echo esc_html( current_time( 'mysql' ) ); ?></div>
<?php foreach ( $rows as $r ) : $cls = null === $r['ok'] ? 'skip' : ( $r['ok'] ? 'ok' : 'bad' ); ?>
<div class="c"><span class="h <?php echo $cls; ?>"><?php echo null === $r['ok'] ? '•' : ( $r['ok'] ? '✓' : '✗' ); ?> <?php echo esc_html( $r['check'] ); ?></span>
<?php if ( null !== $r['secs'] ) : ?><span class="skip"> · <?php echo esc_html( $r['secs'] ); ?> s</span><?php endif; ?>
<pre><?php echo esc_html( $r['detail'] ); ?></pre></div>
<?php endforeach; ?>
</body></html>

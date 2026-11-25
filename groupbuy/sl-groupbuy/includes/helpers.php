<?php
/**
 * Settings, formatting, icons and small shared helpers.
 */
defined( 'ABSPATH' ) || exit;

/** All settings live in one option. Defaults here are the shop-wide rules. */
function slgb_defaults() {
	return array(
		// Payments
		'ssl_mode'       => 'sandbox',
		'ssl_store_id'   => '',
		'ssl_store_pass' => '',
		// SMS (sms.net.bd / Alpha SMS)
		'sms_key'        => '',
		'sms_sender'     => '',
		// Pathao (only used when the official Pathao plugin is not active)
		'pathao_env'     => 'live',
		'pathao_id'      => '',
		'pathao_secret'  => '',
		'pathao_user'    => '',
		'pathao_pass'    => '',
		// Deal defaults
		'deposit_pct'    => 30,
		'balance_days'   => 3,
		'fee_dhaka'      => 80,
		'fee_out'        => 150,
		'pickup'         => 1,
		'pickup_addr'    => 'Smart Living office, Dhaka',
		'eta'            => '15–25',
		'forfeit'        => 'refund', // balance not paid: refund | keep
		'unpaid_minutes' => 60,
		'show_names'     => 1,
		'stats_min'      => 50,       // hide the numbers strip until this many people have joined
		// Contact
		'phone'          => '+880 9638-078888',
		'whatsapp'       => '',
		'email'          => 'groupbuy@smartliving.bd',
		'pay_img'        => '',
		'facebook'       => '',
		'messenger'      => '',
		// Banners: 3 slides; empty fields fall back to the built-in copy
		'banners'        => array(),
		'policy_date'    => '2026-10-28',
	);
}

function slgb_opt( $key = null ) {
	static $o = null;
	if ( null === $o ) {
		$o = wp_parse_args( (array) get_option( 'slgb_settings', array() ), slgb_defaults() );
	}
	if ( null === $key ) {
		return $o;
	}
	return isset( $o[ $key ] ) ? $o[ $key ] : null;
}

/* ------------------------------------------------------------ numbers */

/** Digits in the current language, with grouping (bn uses lakh grouping). */
function slgb_num( $n, $lang = null ) {
	$lang = $lang ? $lang : slgb_lang();
	$n    = (int) round( (float) $n );
	$neg  = $n < 0;
	$s    = (string) abs( $n );
	if ( 'bn' === $lang ) {
		if ( strlen( $s ) > 3 ) {
			$last = substr( $s, -3 );
			$rest = substr( $s, 0, -3 );
			$rest = preg_replace( '/\B(?=(\d{2})+(?!\d))/', ',', $rest );
			$s    = $rest . ',' . $last;
		}
		$s = slgb_dg( $s, 'bn' );
	} else {
		$s = number_format( abs( $n ) );
	}
	return ( $neg ? '−' : '' ) . $s;
}

/** Digits only, no grouping — clocks, codes, dates. */
function slgb_dg( $x, $lang = null ) {
	$lang = $lang ? $lang : slgb_lang();
	if ( 'bn' !== $lang ) {
		return (string) $x;
	}
	return strtr( (string) $x, array( '0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯' ) );
}

function slgb_tk( $n, $lang = null ) {
	return '৳' . slgb_num( $n, $lang );
}

/** SMS-safe money: GSM-7 has no ৳. */
function slgb_tk_sms( $n ) {
	return 'Tk ' . number_format( (int) round( $n ) );
}

/** "28 Oct" / "২৮ অক্টো" in Dhaka time. */
function slgb_date( $ts, $lang = null, $with_year = false ) {
	$lang = $lang ? $lang : slgb_lang();
	$m    = array(
		'en' => array( 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' ),
		'bn' => array( 'জানু', 'ফেব্রু', 'মার্চ', 'এপ্রি', 'মে', 'জুন', 'জুলা', 'আগ', 'সেপ্টে', 'অক্টো', 'নভে', 'ডিসে' ),
	);
	$d = new DateTime( '@' . (int) $ts );
	$d->setTimezone( new DateTimeZone( SLGB_TZ ) );
	$s = slgb_dg( $d->format( 'j' ), $lang ) . ' ' . $m[ 'bn' === $lang ? 'bn' : 'en' ][ (int) $d->format( 'n' ) - 1 ];
	if ( $with_year ) {
		$s .= ' ' . slgb_dg( $d->format( 'Y' ), $lang );
	}
	return $s;
}

function slgb_time( $ts, $lang = null ) {
	$d = new DateTime( '@' . (int) $ts );
	$d->setTimezone( new DateTimeZone( SLGB_TZ ) );
	return slgb_dg( $d->format( 'g:i' ), $lang ) . ' ' . $d->format( 'A' );
}

/** Dhaka "Y-m-d H:i" <-> unix timestamp, for the admin fields. */
function slgb_local_to_ts( $str ) {
	$str = trim( (string) $str );
	if ( '' === $str ) {
		return 0;
	}
	try {
		$d = new DateTime( str_replace( 'T', ' ', $str ), new DateTimeZone( SLGB_TZ ) );
		return $d->getTimestamp();
	} catch ( Exception $e ) {
		return 0;
	}
}
function slgb_ts_to_local( $ts, $fmt = 'Y-m-d\TH:i' ) {
	if ( ! $ts ) {
		return '';
	}
	$d = new DateTime( '@' . (int) $ts );
	$d->setTimezone( new DateTimeZone( SLGB_TZ ) );
	return $d->format( $fmt );
}

/* ------------------------------------------------------------ phones */

/** Any Bangladeshi mobile format -> 01XXXXXXXXX, or '' if invalid. */
function slgb_phone( $raw ) {
	$d = preg_replace( '/\D+/', '', (string) $raw );
	if ( 0 === strpos( $d, '880' ) ) {
		$d = substr( $d, 2 );
	} elseif ( 0 === strpos( $d, '88' ) && 13 === strlen( $d ) ) {
		$d = substr( $d, 2 );
	}
	return preg_match( '/^01[3-9]\d{8}$/', $d ) ? $d : '';
}
function slgb_phone_intl( $p ) {
	$p = slgb_phone( $p );
	return $p ? '88' . $p : '';
}
function slgb_mask_phone( $p ) {
	$p = slgb_phone( $p );
	return $p ? substr( $p, 0, 3 ) . '••••••' . substr( $p, -2 ) : '•••';
}
function slgb_mask_name( $first, $last = '' ) {
	$first = trim( (string) $first );
	$last  = trim( (string) $last );
	if ( '' === $first && '' !== $last ) {
		$first = $last;
		$last  = '';
	}
	return $first . ( '' !== $last ? ' ' . mb_substr( $last, 0, 1 ) . '.' : '' );
}

/* ------------------------------------------------------------ request helpers */

function slgb_client_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : ''; // phpcs:ignore
	// Behind Cloudflare the visitor IP is in CF-Connecting-IP; trust it only when the request came from Cloudflare.
	if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && slgb_is_cloudflare_ip( $ip ) ) {
		$ip = wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ); // phpcs:ignore
	}
	$ip = (string) apply_filters( 'slgb_client_ip', $ip );
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
}
function slgb_is_cloudflare_ip( $ip ) {
	if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
		return false !== strpos( (string) $ip, ':' ) && ( 0 === stripos( $ip, '2400:cb00' ) || 0 === stripos( $ip, '2606:4700' ) || 0 === stripos( $ip, '2803:f800' ) || 0 === stripos( $ip, '2405:b500' ) || 0 === stripos( $ip, '2405:8100' ) || 0 === stripos( $ip, '2a06:98c' ) || 0 === stripos( $ip, '2c0f:f248' ) );
	}
	$ranges = array( '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22' );
	$l = ip2long( $ip );
	foreach ( $ranges as $r ) {
		list( $net, $bits ) = explode( '/', $r );
		$mask = -1 << ( 32 - (int) $bits );
		if ( ( $l & $mask ) === ( ip2long( $net ) & $mask ) ) {
			return true;
		}
	}
	return false;
}

/** Simple fixed-window limiter. Returns false once $max hits are used in $window seconds. */
function slgb_rate( $key, $max, $window ) {
	$k = 'slgb_rl_' . md5( $key . '|' . floor( time() / $window ) );
	$n = (int) get_transient( $k );
	if ( $n >= $max ) {
		return false;
	}
	set_transient( $k, $n + 1, $window + 60 );
	return true;
}

/** Account, order and payment pages must never be cached by LiteSpeed / Cloudflare / WP Rocket. */
function slgb_nocache() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	do_action( 'litespeed_control_set_nocache', 'slgb private page' );
	nocache_headers();
	if ( ! headers_sent() ) {
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
	}
}

/** Purge public caches after counts change (cheap no-ops when no cache plugin is active). */
function slgb_purge( $product_id = 0 ) {
	if ( $product_id ) {
		do_action( 'litespeed_purge_post', $product_id );
		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $product_id );
		}
		clean_post_cache( $product_id );
	}
	do_action( 'litespeed_purge_url', home_url( '/' ) );
	do_action( 'litespeed_purge_url', home_url( '/bn/' ) );
	if ( function_exists( 'rocket_clean_home' ) ) {
		rocket_clean_home();
	}
}

function slgb_log( $msg, $ctx = array() ) {
	if ( function_exists( 'wc_get_logger' ) ) {
		wc_get_logger()->info( $msg . ( $ctx ? ' ' . wp_json_encode( $ctx ) : '' ), array( 'source' => 'sl-groupbuy' ) );
	}
}

/* ------------------------------------------------------------ icons & placeholder art */

function slgb_icon( $k, $cls = '' ) {
	static $ic = array(
		'check'    => '<path d="M20 6 9 17l-5-5"/>',
		'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'shield'   => '<path d="M12 2.5 4 6v6c0 4.8 3.3 8.5 8 9.5 4.7-1 8-4.7 8-9.5V6z"/><path d="M9 12l2 2 4-4"/>',
		'back'     => '<path d="M3 12a9 9 0 109-9"/><path d="M3 4v5h5"/>',
		'lock'     => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/>',
		'card'     => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
		'building' => '<path d="M3 21h18M5 21V8l7-5 7 5v13M9.5 21v-5h5v5"/>',
		'undo'     => '<path d="M9 14 4 9l5-5"/><path d="M4 9h11a5 5 0 010 10h-3"/>',
		'down'     => '<path d="M12 5v14M5 12l7 7 7-7"/>',
		'up'       => '<path d="M12 19V5M5 12l7-7 7 7"/>',
		'x'        => '<path d="M18 6 6 18M6 6l12 12"/>',
		'link'     => '<path d="M10 13a5 5 0 007 0l3-3a5 5 0 00-7-7l-1 1"/><path d="M14 11a5 5 0 00-7 0l-3 3a5 5 0 007 7l1-1"/>',
		'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
		'chat'     => '<path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-5A8 8 0 1121 12z"/>',
		'help'     => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 015 .5c0 1.5-2.5 2-2.5 3.5M12 17h.01"/>',
		'bag'      => '<path d="M5 8h14l-1 13H6z"/><path d="M9 8V6a3 3 0 016 0v2"/>',
		'bell'     => '<path d="M6 16V11a6 6 0 0112 0v5l2 2H4z"/><path d="M10 21h4"/>',
		'chev'     => '<path d="M15 18l-6-6 6-6"/>',
		'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
		'phone'    => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z"/>',
		'mail'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
		'truck'    => '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
		'wallet'   => '<path d="M4 7h14a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V6a2 2 0 012-2h11"/><path d="M16 13.5h.01"/>',
		'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4.2 4-6.5 8-6.5s7.2 2.3 8 6.5"/>',
		'users'    => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c.6-3.5 3-5.5 6-5.5s5.4 2 6 5.5"/><circle cx="17" cy="9" r="2.5"/><path d="M16.5 14.6c2.4.3 4 2 4.5 4.9"/>',
		'tag'      => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8" r="1.4"/>',
		'spark'    => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 17l.6 1.6 1.4.4-1.4.5L19 21l-.6-1.5-1.4-.5 1.4-.4z"/>',
		'doc'      => '<path d="M7 3h7l4 4v14H7z"/><path d="M14 3v4h4M10 12h5M10 16h5"/>',
		'wa'       => '<path d="M20 12a8 8 0 01-11.8 7L4 20l1.1-4A8 8 0 1120 12z"/><path d="M9 9.5c.5 2.5 2.5 4.5 5 5l1-1.5-2-1-1 .8c-1-.5-1.8-1.3-2.3-2.3l.8-1-1-2z"/>',
		'ms'       => '<path d="M12 3C7 3 3 6.7 3 11.4c0 2.6 1.3 5 3.4 6.5V21l3-1.7c.8.2 1.7.3 2.6.3 5 0 9-3.7 9-8.4S17 3 12 3z"/><path d="M7 13l3-3 2.5 2.5L17 10l-3 3-2.5-2.5z"/>',
		'fb'       => '<path d="M14 8.5V6.9c0-.8.2-1.2 1.4-1.2H17V3.1c-.3 0-1.2-.1-2.3-.1-2.4 0-4 1.4-4 4.1v1.4H8V12h2.7v9h3.2v-9h2.6l.4-3.5H14z" fill="currentColor" stroke="none"/>',
	);
	return '<svg' . ( $cls ? ' class="' . esc_attr( $cls ) . '"' : '' ) . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( isset( $ic[ $k ] ) ? $ic[ $k ] : '' ) . '</svg>';
}

/** Line-art stand-ins used when a deal has no photo yet. */
function slgb_ill_paths() {
	return array(
		'earbuds'   => '<path d="M30 18c-7 0-12 5-12 12v6c0 4 3 7 7 7h3V18z"/><path d="M28 43v16a4 4 0 008 0V22"/><path d="M70 18c7 0 12 5 12 12v6c0 4-3 7-7 7h-3V18z"/><path d="M72 43v16a4 4 0 01-8 0V22"/><rect x="30" y="66" width="40" height="22" rx="11"/><path d="M42 77h16"/>',
		'powerbank' => '<rect x="28" y="12" width="44" height="76" rx="9"/><path d="M40 12V8h20v4"/><rect x="38" y="26" width="24" height="12" rx="3"/><path d="M48 50l-6 12h8l-4 12 12-16h-8l4-8z"/><path d="M40 80h20"/>',
		'watch'     => '<path d="M38 22l3-12h18l3 12"/><path d="M38 78l3 12h18l3-12"/><rect x="30" y="22" width="40" height="56" rx="12"/><path d="M50 38v12l8 6"/><path d="M70 44h4v12h-4"/>',
		'fryer'     => '<path d="M26 34c0-12 10-22 24-22s24 10 24 22v42a10 10 0 01-10 10H36a10 10 0 01-10-10z"/><rect x="32" y="50" width="36" height="22" rx="5"/><path d="M42 61h16"/><circle cx="50" cy="32" r="5"/><path d="M38 88v4M62 88v4"/>',
		'vacuum'    => '<circle cx="50" cy="52" r="34"/><circle cx="50" cy="52" r="24"/><circle cx="50" cy="32" r="6"/><path d="M30 76l-8 8M70 76l8 8"/><path d="M40 60h20"/>',
		'kettle'    => '<path d="M30 30h40l4 50a6 6 0 01-6 6H32a6 6 0 01-6-6z"/><path d="M34 30c0-10 7-16 16-16s16 6 16 16"/><path d="M70 40c10 0 14 6 14 14s-4 14-14 14"/><path d="M30 44L16 34"/><path d="M38 58h24"/>',
		'desk'      => '<rect x="12" y="30" width="76" height="8" rx="3"/><path d="M26 38v40M74 38v40"/><path d="M18 82h16M66 82h16"/><rect x="40" y="16" width="20" height="14" rx="2"/><path d="M46 46h8"/>',
		'monitor'   => '<rect x="12" y="20" width="76" height="48" rx="5"/><path d="M18 26h64v36H18z"/><path d="M40 80h20M50 68v12"/><path d="M80 74l6 6"/>',
		'box'       => '<path d="M14 32 50 14l36 18v40L50 90 14 72z"/><path d="M14 32l36 18 36-18M50 50v40"/><path d="M32 23l36 18"/>',
	);
}

/**
 * Opens a .gb-art box (caller closes the </div>, so badges can sit inside it).
 * Uses the product photo when there is one, otherwise the line drawing.
 */
function slgb_art_open( $img_url, $ill = 'box', $bg = array( '#E7F0EE', '#D3E6E1' ), $alt = '', $eager = false ) {
	if ( $img_url ) {
		return '<div class="gb-art gb-art--img"><img src="' . esc_url( $img_url ) . '" alt="' . esc_attr( $alt ) . '"' . ( $eager ? ' fetchpriority="high"' : ' loading="lazy"' ) . ' decoding="async">';
	}
	$p = slgb_ill_paths();
	$k = isset( $p[ $ill ] ) ? $ill : 'box';
	return '<div class="gb-art" style="background:linear-gradient(145deg,' . esc_attr( $bg[0] ) . ',' . esc_attr( $bg[1] ) . ')"><svg class="gb-ill" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p[ $k ] . '</svg>';
}

/** Pick a soft background pair from a string, so placeholder art varies per deal. */
function slgb_bg_for( $seed ) {
	$pairs = array( array( '#E7F0EE', '#D3E6E1' ), array( '#F4EFE2', '#EADFC4' ), array( '#E6EDF2', '#D2DEE8' ), array( '#F3ECE6', '#E8D9CC' ), array( '#E9ECEF', '#D7DCE1' ), array( '#EAF0E8', '#D8E5D3' ) );
	return $pairs[ abs( crc32( (string) $seed ) ) % count( $pairs ) ];
}

/** A stored list, or an empty array. (`(array) ''` would be `[0 => '']`.) */
function slgb_arr( $v ) {
	return is_array( $v ) ? $v : array();
}

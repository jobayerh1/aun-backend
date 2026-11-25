<?php
/**
 * Sign-in with a phone number and a 6-digit SMS code. No passwords.
 *
 * Codes are stored hashed, live 5 minutes and allow 5 tries. Sending is
 * limited per phone (one every 30 s, 3 per 10 min, 8 per day) and per IP
 * (10 per 10 min). Bench/test only: define SLGB_OTP_TEST to accept 123456.
 *
 * Google / Facebook sign-in comes from the separate "Group Buy Social Login"
 * plugin. Those accounts confirm a phone once (slgb_link_phone), because the
 * goal, balance and refund messages all go by SMS.
 */
defined( 'ABSPATH' ) || exit;

const SLGB_OTP_WAIT = 30; // seconds between codes to the same number

function slgb_otp_key( $phone ) {
	return 'slgb_otp_' . md5( $phone . wp_salt( 'nonce' ) );
}

/** @return int seconds before another code may be sent | WP_Error */
function slgb_otp_send( $phone ) {
	$phone = slgb_phone( $phone );
	if ( ! $phone ) {
		return new WP_Error( 's.bad.phone' );
	}
	$last = (int) get_transient( 'slgb_otp_last_' . md5( $phone ) );
	if ( $last && time() - $last < SLGB_OTP_WAIT ) {
		return new WP_Error( 'err.wait', '', array( 's' => SLGB_OTP_WAIT - ( time() - $last ) ) );
	}
	$ip = slgb_client_ip();
	if ( ! slgb_rate( 'otp-ip-' . $ip, 10, 600 ) || ! slgb_rate( 'otp-ph-' . $phone, 3, 600 ) || ! slgb_rate( 'otp-day-' . $phone, 8, DAY_IN_SECONDS ) ) {
		return new WP_Error( 'err.rate' );
	}
	$test = defined( 'SLGB_OTP_TEST' ) && SLGB_OTP_TEST;
	$code = $test ? '123456' : (string) wp_rand( 100000, 999999 );
	set_transient( slgb_otp_key( $phone ), array( 'h' => wp_hash_password( $code ), 'tries' => 0, 'exp' => time() + 300 ), 300 );
	set_transient( 'slgb_otp_last_' . md5( $phone ), time(), SLGB_OTP_WAIT + 5 );
	if ( ! $test && ! slgb_sms_send( $phone, slgb_sms_text( 'otp', array( 'code' => $code ), slgb_sms_lang( 'otp', slgb_lang() ) ) ) ) {
		delete_transient( 'slgb_otp_last_' . md5( $phone ) );
		return new WP_Error( 'err.sms' );
	}
	return SLGB_OTP_WAIT;
}

/** Check a code. @return string verified 01XXXXXXXXX phone | WP_Error */
function slgb_otp_check( $phone, $code ) {
	$phone = slgb_phone( $phone );
	$code  = preg_replace( '/\D+/', '', slgb_ascii_digits( (string) $code ) );
	if ( ! $phone || 6 !== strlen( $code ) ) {
		return new WP_Error( 's.bad.code' );
	}
	$k   = slgb_otp_key( $phone );
	$rec = get_transient( $k );
	if ( ! is_array( $rec ) || $rec['exp'] < time() ) {
		return new WP_Error( 'err.code' );
	}
	if ( $rec['tries'] >= 5 ) {
		delete_transient( $k );
		return new WP_Error( 'err.code' );
	}
	if ( ! wp_check_password( $code, $rec['h'] ) ) {
		$rec['tries']++;
		set_transient( $k, $rec, max( 1, $rec['exp'] - time() ) );
		return new WP_Error( 'err.code' );
	}
	delete_transient( $k );
	return $phone;
}

/** Signed-out visitor: code -> their account (created if new). @return int user id | WP_Error */
function slgb_otp_verify( $phone, $code ) {
	$phone = slgb_otp_check( $phone, $code );
	return is_wp_error( $phone ) ? $phone : slgb_user_for_phone( $phone );
}

/** Every stored form of a number: 8801…, +8801…, 01…, 1… (other plugins and eras save it differently). */
function slgb_phone_variants( $phone ) {
	$p = slgb_phone( $phone );
	return $p ? array( $p, '88' . $p, '+88' . $p, substr( $p, 1 ) ) : array();
}

/**
 * Customer accounts that use this phone (ours, WooCommerce billing, mobile_phone).
 * Several can share one number in WooCommerce; the one with the most orders
 * comes first (newest registration breaks a tie).
 */
function slgb_users_for_phone( $phone ) {
	$v  = slgb_phone_variants( $phone );
	if ( ! $v ) {
		return array();
	}
	$mq = array( 'relation' => 'OR', array( 'key' => 'slgb_phone', 'value' => $v, 'compare' => 'IN' ), array( 'key' => 'billing_phone', 'value' => $v, 'compare' => 'IN' ), array( 'key' => 'mobile_phone', 'value' => $v, 'compare' => 'IN' ) );
	$found = get_users( array( 'meta_query' => $mq, 'number' => 10 ) ); // phpcs:ignore
	foreach ( array( '88' . $v[0], $v[0] ) as $login ) {
		$u = get_user_by( 'login', $login );
		if ( $u ) {
			$found[] = $u;
		}
	}
	$uniq = array();
	foreach ( $found as $u ) {
		$uniq[ $u->ID ] = $u;
	}
	$users = array_values( $uniq );
	usort( $users, function ( $a, $b ) {
		$oa = function_exists( 'wc_get_customer_order_count' ) ? wc_get_customer_order_count( $a->ID ) : 0;
		$ob = function_exists( 'wc_get_customer_order_count' ) ? wc_get_customer_order_count( $b->ID ) : 0;
		return $ob !== $oa ? $ob - $oa : strtotime( $b->user_registered ) - strtotime( $a->user_registered );
	} );
	return $users;
}

/** Find the account for a phone, or create one (customer role). */
function slgb_user_for_phone( $phone ) {
	$phone = slgb_phone( $phone );
	$users = slgb_users_for_phone( $phone );
	if ( $users ) {
		$u = $users[0];
		// Never sign in to a staff account with only an SMS code.
		if ( user_can( $u, 'edit_posts' ) ) {
			return new WP_Error( 'err.generic' );
		}
		update_user_meta( $u->ID, 'slgb_phone', $phone );
		return (int) $u->ID;
	}
	$id = wp_insert_user( array(
		'user_login'   => '88' . $phone,
		'user_pass'    => wp_generate_password( 32, true, true ),
		'user_email'   => '88' . $phone . '@phone.' . wp_parse_url( home_url(), PHP_URL_HOST ),
		'display_name' => slgb_mask_phone( $phone ),
		'role'         => get_role( 'customer' ) ? 'customer' : 'subscriber',
	) );
	if ( is_wp_error( $id ) ) {
		return new WP_Error( 'err.generic' );
	}
	update_user_meta( $id, 'slgb_phone', $phone );
	update_user_meta( $id, 'billing_phone', $phone );
	update_user_meta( $id, 'show_admin_bar_front', 'false' );
	return (int) $id;
}

/**
 * A signed-in customer (usually from Google / Facebook) confirmed this phone.
 *  - Nobody else has it: it becomes this account's phone.
 *  - Another customer account already has it (they joined by phone before):
 *    that older account wins. The Google/Facebook link moves onto it, so next
 *    time either way in lands in the same place, and the brand-new empty social
 *    account is removed. The customer is signed in to the older account.
 * @return int the user id now signed in | WP_Error
 */
function slgb_link_phone( $user_id, $phone ) {
	$phone = slgb_phone( $phone );
	$other = null;
	foreach ( slgb_users_for_phone( $phone ) as $u ) {
		if ( (int) $u->ID !== (int) $user_id ) {
			$other = $u;
			break;
		}
	}
	if ( ! $other ) {
		update_user_meta( $user_id, 'slgb_phone', $phone );
		update_user_meta( $user_id, 'billing_phone', $phone );
		return (int) $user_id;
	}
	if ( user_can( $other, 'edit_posts' ) ) {
		return new WP_Error( 'err.generic' );
	}
	foreach ( array( 'gb_sl_google_id', 'gb_sl_facebook_id' ) as $k ) {
		$v = get_user_meta( $user_id, $k, true );
		if ( $v && ! get_user_meta( $other->ID, $k, true ) ) {
			update_user_meta( $other->ID, $k, $v );
			delete_user_meta( $user_id, $k );
		}
	}
	update_user_meta( $other->ID, 'slgb_phone', $phone );
	$fresh = get_user_meta( $user_id, 'gb_sl_registered_via', true )
		&& ! slgb_user_orders( $user_id )
		&& strtotime( get_userdata( $user_id )->user_registered ) > time() - DAY_IN_SECONDS;
	if ( $fresh && ! user_can( $user_id, 'edit_posts' ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $user_id, $other->ID );
	}
	return (int) $other->ID;
}

/** First name to greet with: profile, then account, then the latest order. */
function slgb_user_first( $user_id ) {
	$n = trim( (string) get_user_meta( $user_id, 'billing_first_name', true ) );
	if ( '' === $n ) {
		$u = get_userdata( $user_id );
		$n = $u ? trim( (string) $u->first_name ) : '';
	}
	if ( '' === $n ) {
		foreach ( slgb_user_orders( $user_id ) as $o ) {
			$n = trim( (string) $o->get_billing_first_name() );
			if ( '' !== $n ) {
				break;
			}
		}
	}
	return $n ? preg_split( '/\s+/', $n )[0] : '';
}

function slgb_user_phone( $user_id ) {
	$p = get_user_meta( $user_id, 'slgb_phone', true );
	return $p ? slgb_phone( $p ) : '';
}

/** Sign in, and make a nonce minted later in THIS request valid on the next one. */
function slgb_sign_in( $user_id ) {
	add_action( 'set_logged_in_cookie', function ( $cookie ) {
		$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;
	} );
	wp_set_auth_cookie( $user_id, true, is_ssl() );
	wp_set_current_user( $user_id );
}

/* ------------------------------------------------------------ Group Buy Social Login integration */

/** Google / Facebook ready to show (the separate plugin is active and configured). */
function slgb_social_providers() {
	return class_exists( 'GB_SL_Options' ) ? GB_SL_Options::active_providers() : array();
}

/** Its buttons, as that plugin draws them (empty for signed-in visitors or when it is off). */
function slgb_social_buttons() {
	if ( ! slgb_social_providers() || ! class_exists( 'GB_SL_UI' ) ) {
		return '';
	}
	ob_start();
	GB_SL_UI::render();
	$html = (string) ob_get_clean();
	if ( 'bn' === slgb_lang() ) {
		// That plugin writes English labels; Google's own button already follows gb_sl_locale.
		$html = strtr( $html, array(
			'Continue with Google'   => 'গুগল দিয়ে চালিয়ে যান',
			'Continue with Facebook' => 'ফেসবুক দিয়ে চালিয়ে যান',
			'Sign in with Google'    => 'গুগল দিয়ে লগইন',
			'Sign in with Facebook'  => 'ফেসবুক দিয়ে লগইন',
		) );
	}
	return $html;
}

// After a failed sign-in it lands customers on My orders (WooCommerce's account page redirects away and would drop the message).
add_filter( 'gb_sl_default_redirect', function () {
	return slgb_url( 'account', '', 'en' );
} );
// Google's own button speaks the page's language: /bn/ pages get Bangla.
add_filter( 'gb_sl_locale', function ( $l ) {
	return 'bn' === slgb_lang() ? 'bn' : 'en';
} );

/** Phone accounts get no wp-admin and no admin bar. */
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || ! is_user_logged_in() ) {
		return;
	}
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_safe_redirect( slgb_url( 'account' ) );
		exit;
	}
} );
add_filter( 'show_admin_bar', function ( $show ) {
	return current_user_can( 'edit_posts' ) ? $show : false;
} );

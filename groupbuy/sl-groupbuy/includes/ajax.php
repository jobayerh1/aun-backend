<?php
/**
 * Browser <-> server, through admin-ajax (never page-cached, sends cookies).
 *
 * Pages are cached and identical for everyone, so they carry no nonce. On load
 * the script asks `session` for a fresh nonce and the visitor's state; after a
 * code sign-in it asks again (the nonce is tied to the user).
 */
defined( 'ABSPATH' ) || exit;

add_action( 'wp_ajax_slgb', 'slgb_ajax' );
add_action( 'wp_ajax_nopriv_slgb', 'slgb_ajax' );

function slgb_ajax() {
	nocache_headers();
	$op  = isset( $_POST['op'] ) ? sanitize_key( $_POST['op'] ) : ''; // phpcs:ignore
	$in  = function ( $k, $def = '' ) {
		return isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : $def; // phpcs:ignore
	};
	$ok  = function ( $data = array() ) {
		wp_send_json( array( 'ok' => true ) + $data );
	};
	$err = function ( $key, $vars = array(), $code = 400 ) {
		status_header( $code );
		wp_send_json( array( 'ok' => false, 'error' => slgb_tt( $key, $vars ) ) );
	};
	$e2  = function ( $we ) use ( $err ) {
		$data = $we->get_error_data();
		$vars = is_array( $data ) ? array_map( 'slgb_num', $data ) : array();
		$err( $we->get_error_code() ? $we->get_error_code() : 'err.generic', $vars );
	};

	// Read-only, public operations need no nonce.
	$public = array( 'session', 'live', 'recent', 'track' );
	if ( ! in_array( $op, $public, true ) && ! check_ajax_referer( 'slgb', 'nonce', false ) ) {
		$err( 'err.generic', array(), 403 );
	}
	$uid = get_current_user_id();

	// Anything that leads to an SMS needs a confirmed phone (Google / Facebook accounts confirm it once).
	if ( $uid && in_array( $op, array( 'join', 'watch', 'request' ), true ) && ! slgb_user_phone( $uid ) ) {
		status_header( 409 );
		wp_send_json( array( 'ok' => false, 'need' => 'phone', 'error' => slgb_tt( 'err.phone' ) ) );
	}

	switch ( $op ) {
		case 'session':
			$ok( array(
				'nonce'   => wp_create_nonce( 'slgb' ),
				'logged'  => (bool) $uid,
				'phoneOk' => $uid && slgb_user_phone( $uid ),
				'phone'   => $uid ? slgb_mask_phone( slgb_user_phone( $uid ) ) : '',
				'name'    => $uid ? slgb_user_first( $uid ) : '',
				'avatar'  => $uid ? (string) get_user_meta( $uid, 'gb_sl_avatar', true ) : '',
				'mine'    => $uid ? slgb_session_orders( $uid ) : array(),
				'addr'    => $uid ? slgb_last_address( $uid ) : null,
				'votes'   => slgb_user_votes( $uid ),
				'watches' => slgb_user_watches( $uid ),
			) );
			break;

		case 'otp_send':
			$r = slgb_otp_send( $in( 'phone' ) );
			is_wp_error( $r ) ? $e2( $r ) : $ok( array( 'wait' => $r ) );
			break;

		case 'otp_verify':
			if ( $uid ) {
				// Signed in already (Google / Facebook): this confirms the phone for that account.
				$phone = slgb_otp_check( $in( 'phone' ), $in( 'code' ) );
				$r     = is_wp_error( $phone ) ? $phone : slgb_link_phone( $uid, $phone );
			} else {
				$r = slgb_otp_verify( $in( 'phone' ), $in( 'code' ) );
			}
			if ( is_wp_error( $r ) ) {
				$e2( $r );
			}
			if ( (int) $r !== $uid ) {
				slgb_sign_in( $r ); // the nonce minted below must match this new session
			}
			$ok( array( 'nonce' => wp_create_nonce( 'slgb' ), 'addr' => slgb_last_address( $r ), 'switched' => $uid && (int) $r !== $uid ) );
			break;

		case 'profile':
			if ( ! $uid ) {
				$err( 's.signin', array(), 401 );
			}
			$name  = mb_substr( $in( 'name' ), 0, 80 );
			$email = sanitize_email( $in( 'email' ) );
			if ( '' === trim( $name ) ) {
				$err( 's.need', array( 'f' => slgb_tt( 's.name' ) ) );
			}
			if ( '' !== $email ) {
				$owner = email_exists( $email );
				if ( ! is_email( $email ) || ( $owner && (int) $owner !== $uid ) ) {
					$err( 'acc.email.bad' );
				}
				wp_update_user( array( 'ID' => $uid, 'user_email' => $email ) );
				update_user_meta( $uid, 'billing_email', $email );
			}
			$a = array(
				'name'     => $name,
				'district' => array_key_exists( $in( 'district' ), slgb_districts() ) ? $in( 'district' ) : 'Dhaka',
				'area'     => mb_substr( $in( 'area' ), 0, 80 ),
				'addr'     => mb_substr( $in( 'addr' ), 0, 200 ),
				'pickup'   => '1' === $in( 'pickup' ),
			);
			update_user_meta( $uid, 'slgb_addr', $a );
			update_user_meta( $uid, 'billing_first_name', $name );
			wp_update_user( array( 'ID' => $uid, 'display_name' => $name ) );
			$ok( array( 'msg' => slgb_tt( 'acc.saved' ) ) );
			break;

		case 'pref':
			if ( ! $uid ) {
				$err( 's.signin', array(), 401 );
			}
			$on = '1' === $in( 'on' );
			if ( 'show_name' === $in( 'key' ) ) {
				$on ? delete_user_meta( $uid, 'slgb_hide_name' ) : update_user_meta( $uid, 'slgb_hide_name', 1 );
				foreach ( array( 'en', 'bn' ) as $l ) {
					delete_transient( 'slgb_recent_0_' . $l );
				}
			} elseif ( 'offers' === $in( 'key' ) ) {
				$on ? update_user_meta( $uid, 'slgb_offers', time() ) : delete_user_meta( $uid, 'slgb_offers' );
			} else {
				$err( 'err.generic' );
			}
			$ok( array( 'msg' => slgb_tt( 'acc.saved' ) ) );
			break;

		case 'delreq':
			if ( ! $uid ) {
				$err( 's.signin', array(), 401 );
			}
			if ( ! get_user_meta( $uid, 'slgb_delete_requested', true ) ) {
				update_user_meta( $uid, 'slgb_delete_requested', time() );
				slgb_alert_staff( sprintf( "Account deletion requested by %s (user #%d).\nCheck for open orders, then delete the account in Users. Keep order/payment records as the law requires.", slgb_mask_phone( slgb_user_phone( $uid ) ), $uid ) );
			}
			$ok( array( 'msg' => slgb_tt( 'acc.del.sent' ) ) );
			break;

		case 'logout':
			wp_logout();
			$ok();
			break;

		case 'live':
			$ids = array_slice( array_map( 'absint', explode( ',', $in( 'ids' ) ) ), 0, 60 );
			$out = array();
			foreach ( $ids as $id ) {
				$d = slgb_deal( $id );
				if ( ! $d || 'publish' !== $d['status'] ) {
					continue;
				}
				$GLOBALS['slgb_ctx'] = $d;
				$out[ $id ]          = array(
					'prog'  => slgb_r_prog( $d ),
					'price' => slgb_r_cardprice( $d ),
					'box'   => slgb_r_dealbox( $d ),
					'join'  => slgb_deal_open( $d ),
					'sheet' => slgb_sheet_data( $d ),
				);
			}
			$ok( array( 'deals' => $out ) );
			break;

		case 'recent':
			$ok( array( 'items' => slgb_recent_joins( 8 ) ) );
			break;

		case 'join':
			if ( ! $uid ) {
				$err( 's.signin', array(), 401 );
			}
			if ( ! slgb_rate( 'join-' . $uid, 10, 600 ) ) {
				$err( 'err.rate' );
			}
			$d = slgb_deal( absint( $in( 'deal' ) ) );
			if ( ! $d ) {
				$err( 'err.closed' );
			}
			$a = array(
				'qty'      => absint( $in( 'qty', 1 ) ),
				'mode'     => $in( 'mode' ),
				'name'     => mb_substr( $in( 'name' ), 0, 80 ),
				'phone'    => slgb_user_phone( $uid ),
				'district' => array_key_exists( $in( 'district' ), slgb_districts() ) ? $in( 'district' ) : '',
				'area'     => mb_substr( $in( 'area' ), 0, 80 ),
				'addr'     => mb_substr( $in( 'addr' ), 0, 200 ),
				'pickup'   => '1' === $in( 'pickup' ),
				'lang'     => slgb_lang(),
			);
			foreach ( array( 'name' => 's.name', 'district' => 's.district' ) as $f => $label ) {
				if ( '' === trim( $a[ $f ] ) ) {
					$err( 's.need', array( 'f' => slgb_tt( $label ) ) );
				}
			}
			if ( ! $a['pickup'] && ( '' === trim( $a['addr'] ) || '' === trim( $a['area'] ) ) ) {
				$err( 's.need', array( 'f' => slgb_tt( 's.addr' ) ) );
			}
			$order = slgb_create_join( $d, $uid, $a );
			if ( is_wp_error( $order ) ) {
				$e2( $order );
			}
			update_user_meta( $uid, 'billing_first_name', $a['name'] );
			update_user_meta( $uid, 'slgb_addr', array_intersect_key( $a, array_flip( array( 'name', 'district', 'area', 'addr', 'pickup' ) ) ) );
			$url = slgb_ssl_session( $order, slgb_o_due( $order ), $order->get_meta( '_slgb_mode' ) );
			if ( is_wp_error( $url ) ) {
				$order->update_status( 'cancelled', 'Could not open a payment session.' );
				$e2( $url );
			}
			$ok( array( 'redirect' => $url, 'order' => 'GB-' . $order->get_id() ) );
			break;

		case 'pay':
			$order = wc_get_order( absint( $in( 'order' ) ) );
			if ( ! slgb_can_see_order( $order, $in( 'key' ) ) || slgb_o_due( $order ) <= 0 ) {
				$err( 'err.generic' );
			}
			if ( $order->has_status( 'pending' ) ) {
				$d = slgb_deal( (int) $order->get_meta( '_slgb_deal' ) );
				if ( ! slgb_deal_open( $d ) ) {
					$err( 'err.closed' );
				}
			}
			$kind = $order->has_status( 'pending' ) ? $order->get_meta( '_slgb_mode' ) : 'bal';
			$url  = slgb_ssl_session( $order, slgb_o_due( $order ), $kind );
			is_wp_error( $url ) ? $e2( $url ) : $ok( array( 'redirect' => $url ) );
			break;

		case 'report':
			$order = wc_get_order( absint( $in( 'order' ) ) );
			if ( ! $order || ! $order->get_meta( '_slgb_deal' ) || ! slgb_can_see_order( $order, $in( 'key' ) ) ) {
				$err( 'err.generic', array(), 403 );
			}
			$r = slgb_issue_create( $order, $uid, $in( 'type' ), isset( $_POST['text'] ) ? wp_unslash( $_POST['text'] ) : '', isset( $_FILES['photos'] ) ? $_FILES['photos'] : array() ); // phpcs:ignore
			is_wp_error( $r ) ? $e2( $r ) : $ok( array( 'ref' => 'R-' . $r, 'msg' => slgb_tt( 'rp.done.p', array( 'n' => 'R-' . $r ) ) ) );
			break;

		case 'cancel':
			$order = wc_get_order( absint( $in( 'order' ) ) );
			if ( ! slgb_can_see_order( $order, $in( 'key' ) ) || ! slgb_customer_cancel( $order ) ) {
				$err( 'err.cancel' );
			}
			$ok();
			break;

		case 'vote':
			if ( ! $uid ) {
				$err( 's.signin', array(), 401 );
			}
			$r = slgb_vote( absint( $in( 'id' ) ), $uid );
			$r ? $ok( array( 'on' => $r[0], 'n' => slgb_num( $r[1] ), 'label' => slgb_t( 'req.votes', array( 'n' => slgb_num( $r[1] ) ) ) ) ) : $err( 'err.generic' );
			break;

		case 'watch':
			if ( ! $uid ) {
				$err( 's.signin', array(), 401 );
			}
			$d = slgb_deal( absint( $in( 'id' ) ) );
			if ( ! $d ) {
				$err( 'err.generic' );
			}
			$n = slgb_watch( $d['id'], $uid );
			$ok( array( 'label' => slgb_t( 'up.wait', array( 'n' => slgb_num( $n ) ) ) ) );
			break;

		case 'request':
			if ( ! $uid ) {
				$err( 's.signin', array(), 401 );
			}
			$what = mb_substr( $in( 'what' ), 0, 140 );
			if ( mb_strlen( trim( $what ) ) < 3 ) {
				$err( 's.need', array( 'f' => slgb_tt( 'r.form.what' ) ) );
			}
			$r = slgb_create_request( $uid, array(
				'what'  => $what,
				'link'  => isset( $_POST['link'] ) ? esc_url_raw( wp_unslash( $_POST['link'] ) ) : '', // phpcs:ignore
				'price' => $in( 'price' ),
				'note'  => isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '', // phpcs:ignore
			) );
			is_wp_error( $r ) ? $e2( $r ) : $ok();
			break;

		case 'track':
			if ( ! slgb_rate( 'trk-' . slgb_client_ip(), 20, 300 ) ) {
				$err( 'err.rate', array(), 429 );
			}
			$order = slgb_find_order( $in( 'q' ) );
			if ( ! $order ) {
				$err( 'err.notfound', array(), 404 );
			}
			$ok( array( 'html' => slgb_r_track_result( $order ) ) );
			break;

		default:
			$err( 'err.generic' );
	}
}

/** The address the customer used last time, to prefill the form. */
function slgb_last_address( $uid ) {
	$a = get_user_meta( $uid, 'slgb_addr', true );
	return is_array( $a ) ? $a : null;
}

/** What the join sheet needs to price an order (always fresh, never from the cached page). */
function slgb_sheet_data( $d ) {
	return array(
		'id'     => $d['id'],
		'title'  => slgb_deal_title( $d ),
		'price'  => (float) $d['price'],
		'dep'    => slgb_deposit_unit( $d ),
		'pct'    => $d['pct'],
		'full'   => $d['allow_full'],
		'max'    => $d['max'],
		'left'   => $d['left'],
		'feeD'   => $d['fee_dhaka'],
		'feeO'   => $d['fee_out'],
		'goal'   => $d['goal'],
		'n'      => $d['n'],
		'ends'   => $d['ends'] * 1000,
		'endsTx' => $d['ends'] ? slgb_date( $d['ends'] ) : '',
		'img'    => $d['img_sm'],
		'ill'    => $d['ill'],
		'svg'    => isset( slgb_ill_paths()[ $d['ill'] ] ) ? slgb_ill_paths()[ $d['ill'] ] : '',
		'bg'     => $d['bg'],
		'url'    => slgb_url( 'deal', $d['id'] ),
	);
}

/** Real recent joins only. Names hidden when the shop setting says so. */
function slgb_recent_joins( $n = 8, $deal_id = 0 ) {
	$ck  = 'slgb_recent_' . $deal_id . '_' . slgb_lang();
	$c   = get_transient( $ck );
	if ( false !== $c ) {
		return $c;
	}
	$args = array(
		'limit'   => $n,
		'status'  => array( 'gb-joined', 'gb-balance', 'gb-paid' ),
		'orderby' => 'date',
		'order'   => 'DESC',
		'date_created' => '>' . ( time() - 14 * DAY_IN_SECONDS ),
	);
	$args['meta_key']   = '_slgb_deal'; // phpcs:ignore
	if ( $deal_id ) {
		$args['meta_value'] = $deal_id; // phpcs:ignore
	} else {
		$args['meta_compare'] = 'EXISTS';
	}
	$out = array();
	foreach ( wc_get_orders( $args ) as $o ) {
		$t    = (int) $o->get_meta( '_slgb_t_join' );
		$t    = $t ? $t : $o->get_date_created()->getTimestamp();
		$name = get_user_meta( $o->get_customer_id(), 'slgb_hide_name', true ) ? '' : trim( (string) $o->get_billing_first_name() );
		$name = $name ? preg_split( '/\s+/', $name )[0] : '';
		$dist = (string) $o->get_billing_state();
		$dm   = slgb_districts();
		$d    = slgb_deal( (int) $o->get_meta( '_slgb_deal' ) );
		if ( ! $d ) {
			continue;
		}
		$mins  = max( 1, (int) round( ( time() - $t ) / 60 ) );
		$out[] = array(
			'i'    => slgb_opt( 'show_names' ) && $name ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : '•',
			'name' => slgb_opt( 'show_names' ) && $name ? $name : ( 'bn' === slgb_lang() ? 'একজন' : 'Someone' ),
			'city' => 'bn' === slgb_lang() && isset( $dm[ $dist ] ) ? $dm[ $dist ] : ( $dist ? $dist : 'Bangladesh' ),
			'ago'  => $mins < 60 ? slgb_t( 'd.ago.m', array( 'n' => slgb_num( $mins ) ) ) : ( $mins < 1440 ? slgb_t( 'd.ago.h', array( 'n' => slgb_num( floor( $mins / 60 ) ) ) ) : slgb_date( $t ) ),
			'deal' => slgb_deal_title( $d ),
			'img'  => $d['img_sm'],
			'ill'  => $d['ill'],
			'bg'   => $d['bg'],
			'url'  => slgb_url( 'deal', $d['id'] ),
		);
	}
	set_transient( $ck, $out, 60 );
	return $out;
}

/** The customer's live orders, for one-tap tracking ("GB-209 · Air Fryer"). */
function slgb_session_orders( $uid ) {
	$out = array();
	foreach ( slgb_user_orders( $uid, array( 'gb-joined', 'gb-balance', 'gb-paid', 'processing', 'completed', 'gb-refunding' ) ) as $o ) {
		$d     = slgb_deal( (int) $o->get_meta( '_slgb_deal' ) );
		$out[] = array( 'GB-' . $o->get_id(), $d ? slgb_deal_title( $d ) : '' );
		if ( count( $out ) >= 5 ) {
			break;
		}
	}
	return $out;
}

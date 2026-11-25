<?php
/**
 * The clock. Every 5 minutes (WP-Cron; add a real cron hitting wp-cron.php for precision):
 *  1. close deals whose deadline passed — success, one 48 h extension, or failure
 *  2. settle each order of a closing deal (20 per run, so a big deal can't time out)
 *  3. remind, then release, unpaid balances
 *  4. expire abandoned unpaid orders
 *  5. poll SSLCommerz for refunds still processing
 *  6. text "Notify me" lists when a coming-soon deal opens
 */
defined( 'ABSPATH' ) || exit;

add_action( 'slgb_tick', 'slgb_tick' );
function slgb_tick() {
	if ( get_transient( 'slgb_tick_lock' ) ) {
		return;
	}
	set_transient( 'slgb_tick_lock', 1, 4 * MINUTE_IN_SECONDS );
	try {
		slgb_close_due_deals();
		slgb_settle_batch( 20 );
		slgb_balances();
		slgb_expire_unpaid();
		slgb_poll_refunds();
		slgb_notify_watchers();
	} finally {
		delete_transient( 'slgb_tick_lock' );
	}
}

/** Keep the schedule alive even if something unscheduled it. */
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'slgb_tick' ) ) {
		wp_schedule_event( time() + 60, 'slgb_5min', 'slgb_tick' );
	}
} );

function slgb_close_due_deals() {
	$q = new WP_Query( array(
		'post_type'      => 'product',
		'post_status'    => array( 'publish', 'private' ),
		'posts_per_page' => 20,
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'meta_query'     => array( // phpcs:ignore
			'relation' => 'AND',
			array( 'key' => '_slgb_is_deal', 'value' => 'yes' ),
			array( 'key' => '_slgb_deadline', 'value' => time(), 'compare' => '<=', 'type' => 'NUMERIC' ),
			array( 'key' => '_slgb_deadline', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC' ),
			array(
				'relation' => 'OR',
				array( 'key' => '_slgb_state', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_slgb_state', 'value' => 'open' ),
			),
		),
	) );
	foreach ( $q->posts as $id ) {
		slgb_close_deal( $id );
	}
}

/** Decide a deal's outcome. Also used by the "Close now" button. */
function slgb_close_deal( $id, $force = false ) {
	$n    = slgb_recount( $id );
	$d    = slgb_deal( $id );
	if ( ! $d || ( 'yes' === get_post_meta( $id, '_slgb_soon', true ) && ! $force ) ) {
		return;
	}
	$goal = $d['goal'];

	if ( $n >= $goal ) {
		$final = slgb_price_at( $d['tiers'], $n );
		update_post_meta( $id, '_slgb_final_price', $final );
		update_post_meta( $id, '_slgb_state', 'success' );
		update_post_meta( $id, '_slgb_closed_at', time() );
		update_post_meta( $id, '_slgb_stage', 'balance' );
		slgb_stage_log( $id, 'goal' );
		slgb_sync_price( $id, $n );
		slgb_log( "Deal $id succeeded with $n units at $final." );
		slgb_mail_staff(
			'Goal reached: ' . get_the_title( $id ),
			sprintf( "%s closed with %d units (goal %d). Final price: ৳%s each.\n\nWhat happens now, on its own:\n- Deposit payers get an SMS with a link to pay the balance within %d days (reminder 24 hours before the end).\n- Full payers are confirmed (and refunded the difference if the price dropped).\n\nWhat you do:\n1. Watch the balances come in: WooCommerce → Orders, status \"Paid – to order\".\n2. Order from the supplier, then move the deal to \"Ordered from supplier\" (Products → edit the deal → Group deal — status). Every paid customer gets an SMS at each stage.\n\nDeal: %s", get_the_title( $id ), $n, $goal, number_format( (float) $final ), max( 1, (int) $d['bdays'] ), get_edit_post_link( $id, 'raw' ) )
		);
	} elseif ( ! $force && 'yes' === get_post_meta( $id, '_slgb_auto_extend', true ) && ! get_post_meta( $id, '_slgb_extended', true ) && $n >= 0.8 * $goal ) {
		update_post_meta( $id, '_slgb_deadline', time() + 48 * HOUR_IN_SECONDS );
		update_post_meta( $id, '_slgb_extended', 1 );
		foreach ( slgb_deal_orders( $id, array( 'gb-joined' ) ) as $o ) {
			slgb_sms_order( $o, 'extended' );
		}
		slgb_log( "Deal $id at $n/$goal: extended 48 h." );
	} else {
		update_post_meta( $id, '_slgb_state', 'failed' );
		update_post_meta( $id, '_slgb_closed_at', time() );
		slgb_log( "Deal $id failed at $n/$goal." );
		slgb_mail_staff(
			'Goal missed: ' . get_the_title( $id ),
			sprintf( "%s closed with %d of %d units, below its goal.\n\nEvery payment is being refunded through SSLCommerz automatically and each customer gets an SMS. Refunds SSLCommerz rejects are flagged on the Group Buy dashboard and emailed to you.\n\nDeal: %s", get_the_title( $id ), $n, $goal, get_edit_post_link( $id, 'raw' ) )
		);
	}
	slgb_purge( $id );
	slgb_settle_batch( 20 );
}

/** Orders on deals that just closed, not yet settled. */
function slgb_settle_batch( $limit ) {
	$q = new WP_Query( array(
		'post_type'      => 'product',
		'post_status'    => 'any',
		'posts_per_page' => 50,
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'meta_query'     => array( // phpcs:ignore
			array( 'key' => '_slgb_state', 'value' => array( 'success', 'failed' ), 'compare' => 'IN' ),
			array( 'key' => '_slgb_settled_all', 'compare' => 'NOT EXISTS' ),
		),
	) );
	foreach ( $q->posts as $id ) {
		$d      = slgb_deal( $id );
		$orders = slgb_deal_orders( $id, array( 'gb-joined' ), $limit );
		foreach ( $orders as $o ) {
			if ( 'success' === $d['state'] ) {
				slgb_settle_success( $o, $d );
			} else {
				slgb_settle_fail( $o );
			}
			if ( --$limit <= 0 ) {
				return;
			}
		}
		if ( ! slgb_deal_orders( $id, array( 'gb-joined' ), 1 ) ) {
			update_post_meta( $id, '_slgb_settled_all', time() );
			slgb_recount( $id );
		}
	}
}

function slgb_deal_orders( $deal_id, $statuses, $limit = -1 ) {
	return wc_get_orders( array(
		'limit'      => $limit,
		'status'     => $statuses,
		'meta_key'   => '_slgb_deal', // phpcs:ignore
		'meta_value' => (int) $deal_id, // phpcs:ignore
		'orderby'    => 'date',
		'order'      => 'ASC',
	) );
}

/** 24 h before the balance is due: reminder. After it: release. */
function slgb_balances() {
	foreach ( wc_get_orders( array( 'limit' => 50, 'status' => array( 'gb-balance' ) ) ) as $o ) {
		$due = (int) $o->get_meta( '_slgb_bal_due' );
		if ( ! $due ) {
			continue;
		}
		if ( time() > $due ) {
			slgb_release( $o );
		} elseif ( $due - time() < DAY_IN_SECONDS ) {
			slgb_sms_order( $o, 'reminder' );
		}
	}
}

function slgb_expire_unpaid() {
	$mins = max( 15, (int) slgb_opt( 'unpaid_minutes' ) );
	$ids  = wc_get_orders( array(
		'limit'        => 50,
		'return'       => 'ids',
		'status'       => array( 'pending' ),
		'date_created' => '<' . ( time() - $mins * MINUTE_IN_SECONDS ),
		'meta_key'     => '_slgb_deal', // phpcs:ignore
		'meta_compare' => 'EXISTS',
	) );
	foreach ( $ids as $id ) {
		$o = wc_get_order( $id );
		if ( $o && ! slgb_o_payments( $o ) ) {
			$o->update_status( 'cancelled', 'Payment not completed in time.' );
		}
	}
}

function slgb_poll_refunds() {
	$ids = wc_get_orders( array(
		'limit'        => 30,
		'return'       => 'ids',
		'status'       => array( 'gb-refunding', 'gb-paid', 'gb-balance', 'refunded', 'cancelled', 'completed' ),
		'meta_key'     => '_slgb_refund_pending', // phpcs:ignore
		'meta_value'   => 1, // phpcs:ignore
	) );
	foreach ( $ids as $id ) {
		slgb_check_refunds( wc_get_order( $id ) );
	}
}

/** Ask SSLCommerz about each pending refund on one order. */
function slgb_check_refunds( $order ) {
	if ( ! $order ) {
		return;
	}
	$refunds = slgb_o_refunds( $order );
	$pending = false;
	foreach ( $refunds as $i => $r ) {
		if ( 'pending' !== $r['status'] ) {
			continue;
		}
		$st = slgb_ssl_refund_status( $r['ref_id'] );
		if ( 'refunded' === $st ) {
			$refunds[ $i ]['status']  = 'done';
			$refunds[ $i ]['done_at'] = time();
		} elseif ( 'cancelled' === $st ) {
			$refunds[ $i ]['status'] = 'failed';
			$refunds[ $i ]['error']  = 'Cancelled by SSLCommerz';
			slgb_alert_staff( sprintf( 'SSLCommerz cancelled a ৳%s refund on order GB-%d. Refund it manually.', wc_format_decimal( $r['amount'], 0 ), $order->get_id() ) );
		} else {
			$pending = true;
		}
	}
	$order->update_meta_data( '_slgb_refunds', $refunds );
	$order->update_meta_data( '_slgb_refund_pending', $pending ? 1 : 0 );
	$order->save();
	slgb_record_done_refunds( $order );
}

/** Mark orders with refunds in flight so the poller finds them. */
add_action( 'woocommerce_before_order_object_save', function ( $order ) {
	if ( ! $order->get_meta( '_slgb_deal' ) ) {
		return;
	}
	$p = 0;
	foreach ( slgb_arr( $order->get_meta( '_slgb_refunds' ) ) as $r ) {
		if ( isset( $r['status'] ) && 'pending' === $r['status'] ) {
			$p = 1;
		}
	}
	if ( (int) $order->get_meta( '_slgb_refund_pending' ) !== $p ) {
		$order->update_meta_data( '_slgb_refund_pending', $p );
	}
} );

/** Coming-soon deal switched on: text everyone who tapped "Notify me". */
function slgb_notify_watchers() {
	global $wpdb;
	$t    = $wpdb->prefix . 'slgb_watch';
	$rows = $wpdb->get_results( "SELECT DISTINCT product_id FROM {$t} WHERE notified = 0 LIMIT 10" ); // phpcs:ignore
	foreach ( (array) $rows as $r ) {
		$d = slgb_deal( (int) $r->product_id );
		if ( ! $d || ! slgb_deal_open( $d ) ) {
			continue;
		}
		$list = $wpdb->get_results( $wpdb->prepare( "SELECT id, phone FROM {$t} WHERE product_id = %d AND notified = 0 LIMIT 100", $d['id'] ) ); // phpcs:ignore
		foreach ( $list as $w ) {
			slgb_sms_send( $w->phone, slgb_sms_text( 'open', array( 'deal' => slgb_sms_deal_name( $d['id'] ), 'deallink' => slgb_url( 'deal', $d['id'], 'en' ) ) ) );
			$wpdb->update( $t, array( 'notified' => 1 ), array( 'id' => $w->id ) ); // phpcs:ignore
		}
	}
}

/** Remember when each fulfilment stage happened (shown on order + track pages). */
function slgb_stage_log( $deal_id, $stage, $note = '' ) {
	$log           = slgb_arr( get_post_meta( $deal_id, '_slgb_stage_log', true ) );
	$log[ $stage ] = array( 't' => time(), 'note' => $note );
	update_post_meta( $deal_id, '_slgb_stage_log', $log );
}

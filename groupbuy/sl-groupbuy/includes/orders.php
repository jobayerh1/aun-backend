<?php
/**
 * Orders: one WooCommerce order per join.
 *
 * The deposit and the balance are two payments on the same order, kept in
 * `_slgb_payments`. Refunds go back through SSLCommerz to each payment's own
 * bank transaction, and are recorded in `_slgb_refunds` until SSLCommerz says
 * they are done (only then is a WooCommerce refund record written).
 *
 * Status flow
 *   pending      created, first payment not finished (expires after N minutes)
 *   gb-joined    deposit or full price paid, deal still collecting
 *   gb-balance   deal succeeded, balance due within N days
 *   gb-paid      everything paid — ready to order / ship
 *   completed    delivered
 *   gb-refunding deal failed / customer cancelled / place released — money on its way back
 *   refunded     money confirmed back
 *   cancelled    never paid, or released with the deposit kept
 */
defined( 'ABSPATH' ) || exit;

/* ------------------------------------------------------------ statuses */

function slgb_status_labels() {
	return array(
		'wc-gb-joined'    => 'Joined – waiting for goal',
		'wc-gb-balance'   => 'Balance due',
		'wc-gb-paid'      => 'Paid – to order',
		'wc-gb-refunding' => 'Refund in progress',
	);
}

add_action( 'init', function () {
	foreach ( slgb_status_labels() as $k => $label ) {
		register_post_status( $k, array(
			'label'                     => $label,
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: number of orders */
			'label_count'               => _n_noop( $label . ' <span class="count">(%s)</span>', $label . ' <span class="count">(%s)</span>' ), // phpcs:ignore
		) );
	}
} );

add_filter( 'wc_order_statuses', function ( $s ) {
	$out = array();
	foreach ( $s as $k => $v ) {
		$out[ $k ] = $v;
		if ( 'wc-pending' === $k ) {
			$out = array_merge( $out, slgb_status_labels() );
		}
	}
	return $out;
} );

add_filter( 'woocommerce_order_is_paid_statuses', function ( $s ) {
	return array_merge( $s, array( 'gb-joined', 'gb-balance', 'gb-paid' ) );
} );
add_filter( 'woocommerce_valid_order_statuses_for_payment', function ( $s ) {
	return array_merge( $s, array( 'gb-balance' ) );
} );

/** GB-1042 everywhere a customer sees an order number. */
add_filter( 'woocommerce_order_number', function ( $n, $order ) {
	return $order && $order->get_meta( '_slgb_deal' ) ? 'GB-' . $order->get_id() : $n;
}, 10, 2 );

/** Any status change on a group-buy order recounts its deal. */
add_action( 'woocommerce_order_status_changed', function ( $id, $from, $to, $order ) {
	$deal = (int) $order->get_meta( '_slgb_deal' );
	if ( $deal ) {
		slgb_recount( $deal );
		slgb_purge( $deal );
	}
}, 10, 4 );

/* ------------------------------------------------------------ money on an order */

function slgb_o_payments( $order ) {
	return array_values( slgb_arr( $order->get_meta( '_slgb_payments' ) ) );
}
function slgb_o_refunds( $order ) {
	return array_values( slgb_arr( $order->get_meta( '_slgb_refunds' ) ) );
}
function slgb_o_paid( $order ) {
	$s = 0;
	foreach ( slgb_o_payments( $order ) as $p ) {
		$s += (float) $p['amount'];
	}
	return $s;
}
/** Refunds started (pending + done). */
function slgb_o_refunded( $order, $only_done = false ) {
	$s = 0;
	foreach ( slgb_o_refunds( $order ) as $r ) {
		if ( 'failed' === $r['status'] || ( $only_done && 'done' !== $r['status'] ) ) {
			continue;
		}
		$s += (float) $r['amount'];
	}
	return $s;
}
/** Net money we hold for this order. */
function slgb_o_net( $order ) {
	return slgb_o_paid( $order ) - slgb_o_refunded( $order );
}
function slgb_o_unit( $order ) {
	$f = (float) $order->get_meta( '_slgb_final_unit' );
	return $f > 0 ? $f : (float) $order->get_meta( '_slgb_unit' );
}
/** What the whole order costs (goods at the current/final price + delivery). */
function slgb_o_total( $order ) {
	return slgb_o_unit( $order ) * (int) $order->get_meta( '_slgb_qty' ) + (float) $order->get_meta( '_slgb_fee' );
}
/** What the customer has to pay right now (0 if nothing is due). */
function slgb_o_due( $order ) {
	if ( $order->has_status( 'pending' ) ) {
		return (float) $order->get_meta( '_slgb_first' );
	}
	if ( $order->has_status( 'gb-balance' ) ) {
		return max( 0, slgb_o_total( $order ) - slgb_o_net( $order ) );
	}
	return 0;
}

/* ------------------------------------------------------------ create */

/**
 * Create the order for a join. $a: qty, mode (dep|full), name, phone, district, area, addr, pickup, lang.
 * Returns WC_Order or WP_Error (message key in the error code).
 */
function slgb_create_join( $d, $user_id, $a ) {
	if ( ! slgb_deal_open( $d ) ) {
		return new WP_Error( 'err.closed' );
	}
	$qty  = max( 1, (int) $a['qty'] );
	$mode = ( 'full' === $a['mode'] && $d['allow_full'] ) || $d['pct'] >= 100 ? 'full' : 'dep';

	// Per-person limit counts everything this customer already holds in the deal.
	$held = 0;
	foreach ( slgb_user_orders( $user_id, array_merge( slgb_counting_statuses(), array( 'pending' ) ) ) as $o ) {
		if ( (int) $o->get_meta( '_slgb_deal' ) === $d['id'] ) {
			$held += (int) $o->get_meta( '_slgb_qty' );
		}
	}
	if ( $held + $qty > $d['max'] ) {
		return new WP_Error( 'err.max', '', array( 'n' => max( 0, $d['max'] - $held ) ) );
	}
	if ( $d['cap'] > 0 ) {
		$left = $d['cap'] - $d['n'] - slgb_pending_units( $d['id'] );
		if ( $qty > $left ) {
			return new WP_Error( 'err.soldout', '', array( 'n' => max( 0, $left ) ) );
		}
	}

	$product = wc_get_product( $d['id'] );
	$pickup  = ! empty( $a['pickup'] ) && $d['pickup'];
	$fee     = slgb_fee( $d, $a['district'], $pickup );
	$unit    = (float) $d['price'];
	$first   = 'full' === $mode ? $unit * $qty + $fee : slgb_deposit_unit( $d, $unit ) * $qty;

	$order = wc_create_order( array( 'customer_id' => $user_id, 'created_via' => 'sl-groupbuy' ) );
	if ( is_wp_error( $order ) ) {
		return $order;
	}
	$item_id = $order->add_product( $product, $qty, array( 'subtotal' => $unit * $qty, 'total' => $unit * $qty ) );
	if ( $item_id ) {
		$item = $order->get_item( $item_id );
		$item->set_name( $d['title_en'] );
		$item->save();
	}
	if ( $fee > 0 ) {
		$f = new WC_Order_Item_Fee();
		$f->set_name( 'Delivery' );
		$f->set_amount( $fee );
		$f->set_total( $fee );
		$f->set_tax_status( 'none' );
		$order->add_item( $f );
	}

	$addr = array(
		'first_name' => $a['name'],
		'phone'      => $a['phone'],
		'address_1'  => $pickup ? 'Office pickup' : $a['addr'],
		'city'       => $pickup ? '' : $a['area'],
		'state'      => $a['district'],
		'country'    => 'BD',
	);
	foreach ( $addr as $k => $v ) {
		if ( is_callable( array( $order, 'set_billing_' . $k ) ) ) {
			$order->{'set_billing_' . $k}( $v );
		}
		if ( 'phone' !== $k || is_callable( array( $order, 'set_shipping_phone' ) ) ) {
			$order->{'set_shipping_' . $k}( $v );
		}
	}
	$u = get_userdata( $user_id );
	if ( $u && is_email( $u->user_email ) && false === strpos( $u->user_email, '@phone.' ) ) {
		$order->set_billing_email( $u->user_email );
	}

	$order->set_payment_method( 'slgb_sslcommerz' );
	$order->set_payment_method_title( 'SSLCommerz (bKash, Nagad, Rocket, cards)' );
	$order->set_currency( 'BDT' );
	$order->update_meta_data( '_slgb_deal', $d['id'] );
	$order->update_meta_data( '_slgb_qty', $qty );
	$order->update_meta_data( '_slgb_mode', $mode );
	$order->update_meta_data( '_slgb_unit', $unit );
	$order->update_meta_data( '_slgb_pct', $d['pct'] );
	$order->update_meta_data( '_slgb_bdays', $d['bdays'] );
	$order->update_meta_data( '_slgb_fee', $fee );
	$order->update_meta_data( '_slgb_pickup', $pickup ? 1 : 0 );
	$order->update_meta_data( '_slgb_first', $first );
	$order->update_meta_data( '_slgb_lang', 'bn' === $a['lang'] ? 'bn' : 'en' );
	$order->update_meta_data( '_slgb_payments', array() );
	$order->update_meta_data( '_slgb_refunds', array() );
	$order->calculate_totals( false );
	$order->set_status( 'pending' );
	$order->save();
	$order->add_order_note( sprintf( 'Group buy join: %d × %s at ৳%s, %s. Due now ৳%s.', $qty, $d['title_en'], wc_format_decimal( $unit, 0 ), 'full' === $mode ? 'paying in full' : 'paying ' . $d['pct'] . '% deposit', wc_format_decimal( $first, 0 ) ) );
	return $order;
}

/** Units in unpaid orders from the last 30 minutes — held so a capped deal can't be oversold. */
function slgb_pending_units( $deal_id ) {
	$ids = wc_get_orders( array(
		'limit'        => -1,
		'return'       => 'ids',
		'status'       => array( 'pending' ),
		'date_created' => '>' . ( time() - 30 * MINUTE_IN_SECONDS ),
		'meta_key'     => '_slgb_deal', // phpcs:ignore
		'meta_value'   => (int) $deal_id, // phpcs:ignore
	) );
	$n = 0;
	foreach ( $ids as $id ) {
		$o  = wc_get_order( $id );
		$n += $o ? (int) $o->get_meta( '_slgb_qty' ) : 0;
	}
	return $n;
}

/** A customer's group-buy orders, newest first. */
function slgb_user_orders( $user_id, $statuses = 'any' ) {
	if ( ! $user_id ) {
		return array();
	}
	return wc_get_orders( array(
		'customer_id' => (int) $user_id,
		'limit'       => 100,
		'status'      => $statuses,
		'orderby'     => 'date',
		'order'       => 'DESC',
		'meta_key'    => '_slgb_deal', // phpcs:ignore
		'meta_compare'=> 'EXISTS',
	) );
}

/* ------------------------------------------------------------ payments */

/**
 * A validated payment arrived. $p: amount, tran_id, val_id, bank_tran_id, card_type, kind.
 * Idempotent on tran_id (the success redirect and the IPN can both arrive).
 */
function slgb_record_payment( $order, $p ) {
	foreach ( slgb_o_payments( $order ) as $old ) {
		if ( $old['tran_id'] === $p['tran_id'] ) {
			return false;
		}
	}
	$pays   = slgb_o_payments( $order );
	$pays[] = array(
		'kind'         => $p['kind'],
		'amount'       => (float) $p['amount'],
		'tran_id'      => (string) $p['tran_id'],
		'val_id'       => (string) $p['val_id'],
		'bank_tran_id' => (string) $p['bank_tran_id'],
		'card_type'    => (string) $p['card_type'],
		'time'         => time(),
	);
	$order->update_meta_data( '_slgb_payments', $pays );
	$order->set_transaction_id( (string) $p['bank_tran_id'] );
	$order->add_order_note( sprintf( 'Payment received: ৳%s via %s (tran %s, bank tran %s).', wc_format_decimal( $p['amount'], 0 ), $p['card_type'] ? $p['card_type'] : 'SSLCommerz', $p['tran_id'], $p['bank_tran_id'] ) );
	if ( ! $order->get_date_paid() ) {
		$order->set_date_paid( time() );
	}

	$d     = slgb_deal( (int) $order->get_meta( '_slgb_deal' ) );
	$first = 'pending' === $order->get_status() || 'cancelled' === $order->get_status() || 'failed' === $order->get_status();

	if ( $first ) {
		$order->update_meta_data( '_slgb_t_join', time() );
		$order->save();
		if ( $d && in_array( $d['state'], array( 'open', 'won' ), true ) && ( ! $d['ends'] || $d['ends'] > time() - 30 * MINUTE_IN_SECONDS ) ) {
			// Normal case (a payment finishing a few minutes after the deadline still counts).
			$order->update_status( 'gb-joined' );
			slgb_sms_order( $order, 'joined' );
		} elseif ( $d && 'success' === $d['state'] ) {
			$order->update_status( 'gb-joined' );
			slgb_settle_success( $order, $d );
		} else {
			// Deal already failed or gone: give it straight back.
			$order->update_status( 'gb-joined' );
			slgb_settle_fail( $order, 'late' );
		}
	} else {
		$order->save();
		if ( $order->has_status( 'gb-balance' ) && slgb_o_net( $order ) + 0.5 >= slgb_o_total( $order ) ) {
			$order->update_meta_data( '_slgb_t_bal', time() );
			$order->save();
			$order->update_status( 'gb-paid', 'Balance paid in full.' );
			slgb_sms_order( $order, 'paid' );
		}
	}
	if ( $d ) {
		slgb_recount( $d['id'] );
		slgb_purge( $d['id'] );
	}
	return true;
}

/* ------------------------------------------------------------ refunds */

/**
 * Send $amount back through SSLCommerz, newest payment first.
 * Returns the amount actually started. Partial failures are flagged for staff.
 */
function slgb_refund( $order, $amount, $reason ) {
	$amount  = round( (float) $amount, 2 );
	$started = 0;
	if ( $amount <= 0 ) {
		return 0;
	}
	$refunds = slgb_o_refunds( $order );
	foreach ( array_reverse( slgb_o_payments( $order ) ) as $p ) {
		if ( $started >= $amount ) {
			break;
		}
		$already = 0;
		foreach ( $refunds as $r ) {
			if ( $r['bank_tran_id'] === $p['bank_tran_id'] && 'failed' !== $r['status'] ) {
				$already += (float) $r['amount'];
			}
		}
		$room = round( (float) $p['amount'] - $already, 2 );
		if ( $room <= 0 ) {
			continue;
		}
		$part = min( $room, $amount - $started );
		$res  = slgb_ssl_refund( $p['bank_tran_id'], $part, $reason, $order->get_id() );
		$row  = array(
			'amount'       => $part,
			'bank_tran_id' => $p['bank_tran_id'],
			'ref_id'       => isset( $res['ref_id'] ) ? $res['ref_id'] : '',
			'trans_id'     => isset( $res['trans_id'] ) ? $res['trans_id'] : '',
			'status'       => $res['ok'] ? ( ! empty( $res['done'] ) ? 'done' : 'pending' ) : 'failed',
			'error'        => isset( $res['error'] ) ? $res['error'] : '',
			'reason'       => $reason,
			'time'         => time(),
			'done_at'      => ! empty( $res['done'] ) ? time() : 0,
			'recorded'     => empty( $GLOBALS['slgb_refund_from_wc'] ) ? 0 : 1, // WooCommerce's own refund button already wrote the record
			'card_type'    => $p['card_type'],
		);
		$refunds[] = $row;
		if ( $res['ok'] ) {
			$started += $part;
			$order->add_order_note( sprintf( 'Refund started: ৳%s to %s (bank tran %s). Reason: %s.', wc_format_decimal( $part, 0 ), $p['card_type'] ? $p['card_type'] : 'payer', $p['bank_tran_id'], $reason ) );
		} else {
			$order->add_order_note( sprintf( '⚠ Refund of ৳%s FAILED at SSLCommerz: %s — refund it manually from the SSLCommerz merchant panel, then mark it done in the Group buy box.', wc_format_decimal( $part, 0 ), $row['error'] ) );
			slgb_alert_staff( sprintf( 'Refund failed for order GB-%d (৳%s): %s', $order->get_id(), wc_format_decimal( $part, 0 ), $row['error'] ) );
		}
	}
	$order->update_meta_data( '_slgb_refunds', $refunds );
	$order->save();
	slgb_record_done_refunds( $order );
	return $started;
}

/** Write a WooCommerce refund record for each refund SSLCommerz has confirmed. */
function slgb_record_done_refunds( $order ) {
	$refunds = slgb_o_refunds( $order );
	$changed = false;
	foreach ( $refunds as $i => $r ) {
		if ( 'done' === $r['status'] && empty( $r['recorded'] ) ) {
			$room = (float) $order->get_total() - (float) $order->get_total_refunded();
			if ( $room > 0 ) {
				$GLOBALS['slgb_no_gateway_refund'] = true;
				wc_create_refund( array(
					'amount'         => min( $room, (float) $r['amount'] ),
					'reason'         => $r['reason'],
					'order_id'       => $order->get_id(),
					'refund_payment' => false,
					'restock_items'  => false,
				) );
				unset( $GLOBALS['slgb_no_gateway_refund'] );
			}
			$refunds[ $i ]['recorded'] = 1;
			$changed                   = true;
		}
	}
	if ( $changed ) {
		$order = wc_get_order( $order->get_id() ); // refund creation may have changed the status
		$order->update_meta_data( '_slgb_refunds', $refunds );
		$order->save();
		slgb_maybe_finish_refund( $order );
	}
}

/** When every refund on an ended order is done, close it as refunded and tell the customer. */
function slgb_maybe_finish_refund( $order ) {
	$end = $order->get_meta( '_slgb_end' );
	if ( ! $end ) {
		return;
	}
	foreach ( slgb_o_refunds( $order ) as $r ) {
		if ( 'pending' === $r['status'] || 'failed' === $r['status'] ) {
			return;
		}
	}
	if ( ! $order->get_meta( '_slgb_t_refd' ) ) {
		$order->update_meta_data( '_slgb_t_refd', time() );
		$order->save();
		if ( slgb_o_refunded( $order, true ) > 0 ) {
			slgb_sms_order( $order, 'refunded' );
		}
	}
	$final = slgb_o_refunded( $order, true ) > 0 ? 'refunded' : 'cancelled';
	if ( ! $order->has_status( $final ) ) {
		$order->update_status( $final, 'All group-buy refunds confirmed by SSLCommerz.' );
	}
}

/* ------------------------------------------------------------ deal outcomes per order */

/** Deal succeeded: lock the final price; collect the balance or confirm. */
function slgb_settle_success( $order, $d ) {
	if ( $order->get_meta( '_slgb_settled' ) ) {
		return;
	}
	$qty   = (int) $order->get_meta( '_slgb_qty' );
	$final = (float) ( $d['final'] > 0 ? $d['final'] : $d['price'] );
	$order->update_meta_data( '_slgb_final_unit', $final );
	$order->update_meta_data( '_slgb_t_goal', time() );
	$order->update_meta_data( '_slgb_settled', 'success' );
	foreach ( $order->get_items() as $item ) {
		$item->set_subtotal( $final * $qty );
		$item->set_total( $final * $qty );
		$item->save();
	}
	$order->calculate_totals( false );
	$order->save();

	$total = slgb_o_total( $order );
	$net   = slgb_o_net( $order );
	if ( $net > $total + 0.5 ) {
		// Paid in full at a higher step: the price dropped, give back the difference.
		$order->update_meta_data( '_slgb_t_diff', time() );
		$order->update_meta_data( '_slgb_diff', $net - $total );
		$order->save();
		slgb_refund( $order, $net - $total, 'Group price dropped to ' . wc_format_decimal( $final, 0 ) );
		$net = slgb_o_net( $order );
	}
	if ( $net + 0.5 >= $total ) {
		$order->update_status( 'gb-paid', 'Deal succeeded; already paid in full.' );
		slgb_sms_order( $order, 'won_full' );
	} else {
		$days = max( 1, (int) $order->get_meta( '_slgb_bdays' ) );
		$order->update_meta_data( '_slgb_bal_due', time() + $days * DAY_IN_SECONDS );
		$order->save();
		$order->update_status( 'gb-balance', 'Deal succeeded; balance requested.' );
		slgb_sms_order( $order, 'won_balance' );
	}
}

/** Deal failed (or a late payment on a closed deal): refund everything. */
function slgb_settle_fail( $order, $why = 'failed' ) {
	if ( $order->get_meta( '_slgb_settled' ) ) {
		return;
	}
	$order->update_meta_data( '_slgb_settled', 'failed' );
	$order->update_meta_data( '_slgb_end', 'fail' );
	$order->update_meta_data( '_slgb_t_fail', time() );
	$order->update_meta_data( '_slgb_t_refi', time() );
	$order->save();
	$order->update_status( 'gb-refunding', 'late' === $why ? 'Paid after the deal had closed; refunding.' : 'Deal closed below its goal; refunding.' );
	slgb_refund( $order, slgb_o_net( $order ), 'Group deal did not reach its goal' );
	slgb_sms_order( $order, 'failed' );
}

/** Customer cancels before the goal. */
function slgb_customer_can_cancel( $order ) {
	if ( ! $order->has_status( 'gb-joined' ) ) {
		return false;
	}
	$d = slgb_deal( (int) $order->get_meta( '_slgb_deal' ) );
	return $d && 'open' === $d['state'] && ( ! $d['ends'] || $d['ends'] > time() );
}
function slgb_customer_cancel( $order ) {
	if ( ! slgb_customer_can_cancel( $order ) ) {
		return false;
	}
	$order->update_meta_data( '_slgb_settled', 'cancelled' );
	$order->update_meta_data( '_slgb_end', 'cancel' );
	$order->update_meta_data( '_slgb_t_cancel', time() );
	$order->update_meta_data( '_slgb_t_refi', time() );
	$order->save();
	$order->update_status( 'gb-refunding', 'Customer cancelled before the goal; refunding.' );
	slgb_refund( $order, slgb_o_net( $order ), 'Customer cancelled before the goal' );
	slgb_sms_order( $order, 'cancelled' );
	return true;
}

/** Balance not paid in time: release the place; refund or keep the deposit (setting). */
function slgb_release( $order ) {
	$order->update_meta_data( '_slgb_end', 'release' );
	$order->update_meta_data( '_slgb_t_release', time() );
	$order->save();
	if ( 'keep' === slgb_opt( 'forfeit' ) ) {
		$order->update_status( 'cancelled', 'Balance not paid in time; place released, deposit kept (shop setting).' );
		slgb_sms_order( $order, 'released_kept' );
		return;
	}
	$order->update_meta_data( '_slgb_t_refi', time() );
	$order->save();
	$order->update_status( 'gb-refunding', 'Balance not paid in time; place released, deposit refunded.' );
	slgb_refund( $order, slgb_o_net( $order ), 'Balance not paid in time' );
	slgb_sms_order( $order, 'released' );
}

/* ------------------------------------------------------------ what the customer sees */

/** UI state for an order: [key, pill label key, pill class]. */
function slgb_o_state( $order ) {
	$s   = $order->get_status();
	$end = $order->get_meta( '_slgb_end' );
	if ( 'pending' === $s || 'failed' === $s ) {
		return array( 'unpaid', 'o.st.unpaid', 'gb-pill--muted' );
	}
	if ( 'gb-joined' === $s ) {
		return array( 'wait', 'o.st.wait', '' );
	}
	if ( 'gb-balance' === $s ) {
		return array( 'pay', 'o.st.pay', 'gb-pill--gold' );
	}
	if ( 'gb-paid' === $s || 'processing' === $s ) {
		$d  = slgb_deal( (int) $order->get_meta( '_slgb_deal' ) );
		$st = $d ? $d['stage'] : '';
		return in_array( $st, array( 'shipped', 'customs', 'dhaka', 'delivering' ), true ) || slgb_tracking_id( $order )
			? array( 'ship', 'o.st.ship', 'gb-pill--gold' )
			: array( 'ready', 'o.st.ready', '' );
	}
	if ( 'completed' === $s ) {
		return array( 'done', 'o.st.done', '' );
	}
	if ( 'gb-refunding' === $s ) {
		return array( 'refing', 'o.st.refing', 'gb-pill--muted' );
	}
	if ( 'refunded' === $s ) {
		return array( 'refd', 'o.st.ref', 'gb-pill--muted' );
	}
	if ( 'release' === $end ) {
		return array( 'released', 'o.st.cancel', 'gb-pill--muted' );
	}
	return array( 'cancel', 'o.st.cancel', 'gb-pill--muted' );
}

/** Signed link that opens one order without signing in (used in SMS). */
function slgb_order_link( $order, $lang = null, $pay = false ) {
	$lang = $lang ? $lang : ( $order->get_meta( '_slgb_lang' ) ? $order->get_meta( '_slgb_lang' ) : 'en' );
	$key  = substr( preg_replace( '/[^a-z0-9]/', '', strtolower( $order->get_order_key() ) ), -10 );
	return slgb_url( 'order', $order->get_id() . '/' . $key, $lang ) . ( $pay ? 'pay/' : '' );
}
function slgb_order_by_link( $id, $key ) {
	$order = wc_get_order( (int) $id );
	if ( ! $order || ! $order->get_meta( '_slgb_deal' ) ) {
		return null;
	}
	$want = substr( preg_replace( '/[^a-z0-9]/', '', strtolower( $order->get_order_key() ) ), -10 );
	return hash_equals( $want, strtolower( (string) $key ) ) ? $order : null;
}

/** Can the current visitor act on this order? (owner, or holder of the SMS link) */
function slgb_can_see_order( $order, $key = '' ) {
	if ( ! $order ) {
		return false;
	}
	if ( get_current_user_id() && (int) $order->get_customer_id() === get_current_user_id() ) {
		return true;
	}
	return $key && slgb_order_by_link( $order->get_id(), $key );
}

function slgb_alert_staff( $msg ) {
	slgb_mail_staff( 'Action needed', $msg . "\n\n" . admin_url( 'admin.php?page=slgb' ) );
	slgb_log( $msg );
}

/** Email the site admin and the support address (Settings → Contact). */
function slgb_mail_staff( $subject, $msg ) {
	$to = array_filter( array_unique( array( get_option( 'admin_email' ), is_email( slgb_opt( 'email' ) ) ? slgb_opt( 'email' ) : '' ) ) );
	foreach ( $to as $addr ) {
		wp_mail( $addr, '[Group Buy] ' . $subject, $msg );
	}
}

/**
 * WooCommerce's "Your order was refunded" email reads a deposit refund as a
 * partial refund of the full price, which confuses buyers; the SMS covers it.
 */
add_filter( 'woocommerce_email_enabled_customer_refunded_order', function ( $on, $order ) {
	return $order instanceof WC_Order && $order->get_meta( '_slgb_deal' ) ? false : $on;
}, 10, 2 );

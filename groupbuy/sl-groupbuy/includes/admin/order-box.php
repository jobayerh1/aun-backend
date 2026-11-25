<?php
/**
 * "Group buy" box on the order screen: payments, refunds (with a manual
 * "done" switch for refunds made in the SSLCommerz panel), Pathao ID.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'add_meta_boxes', function () {
	$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
	add_meta_box( 'slgb_order', 'Group buy', 'slgb_order_box', $screen, 'normal', 'high' );
	add_meta_box( 'slgb_ship', 'Shipment tracking', 'slgb_ship_box', $screen, 'side', 'high' );
} );

/** Tracking number + courier; saving texts (and emails) the customer once. */
function slgb_ship_box( $post_or_order ) {
	$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
	if ( ! $order || ! $order->get_meta( '_slgb_deal' ) ) {
		echo '<p>Not a group-buy order.</p>';
		return;
	}
	$tid  = (string) $order->get_meta( '_slgb_pathao' );
	$auto = '' === $tid ? slgb_tracking_id( $order ) : '';
	$cour = (string) $order->get_meta( '_slgb_courier' );
	$sent = (int) $order->get_meta( '_slgb_ship_sent' );
	if ( $order->get_meta( '_slgb_pickup' ) ) {
		echo '<p class="description">Office pickup order — no courier. Mark it <b>Completed</b> when the customer collects it.</p>';
	}
	if ( $sent ) {
		echo '<p style="color:#008a20">✓ Customer told on ' . esc_html( slgb_ts_to_local( $sent, 'j M, g:i A' ) ) . '</p>';
	}
	echo '<p><label for="slgb-tid"><b>Tracking number</b></label><br><input type="text" id="slgb-tid" name="slgb_pathao" value="' . esc_attr( $tid ) . '" placeholder="' . esc_attr( $auto ? $auto : 'e.g. DS281025XK4M2' ) . '" style="width:100%"></p>';
	if ( $auto ) {
		echo '<p class="description">Found <b>' . esc_html( $auto ) . '</b> from the Pathao plugin — leave empty to use it.</p>';
	}
	echo '<p><label for="slgb-cour"><b>Courier</b></label><br><select id="slgb-cour" name="slgb_courier" style="width:100%">';
	foreach ( array( '' => 'Pathao Courier (live status)', 'Steadfast' => 'Steadfast', 'RedX' => 'RedX', 'Sundarban' => 'Sundarban Courier', 'SA Paribahan' => 'SA Paribahan' ) as $v => $l ) {
		echo '<option value="' . esc_attr( $v ) . '"' . selected( $cour, $v, false ) . '>' . esc_html( $l ) . '</option>';
	}
	echo '</select></p>';
	if ( ! $sent ) {
		echo '<p><label><input type="checkbox" name="slgb_ship_notify" value="1" checked> Text the customer the tracking number' . ( $order->get_billing_email() ? ' (and email it)' : '' ) . '</label></p>';
	}
	echo '<p class="description">Click <b>Update</b> to save. The order stays <i>Paid – to order</i> while it travels; set it to <b>Completed</b> when it is delivered (or use the deal\'s <i>Completed</i> stage) — that texts "delivered" and starts the 7-day problem-report window.</p>';
	echo '<p><a href="' . esc_url( slgb_url( 'track', '', 'en' ) . '?q=GB-' . $order->get_id() ) . '" target="_blank" rel="noopener">Customer\'s tracking page ↗</a></p>';
}

function slgb_order_box( $post_or_order ) {
	$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
	if ( ! $order || ! $order->get_meta( '_slgb_deal' ) ) {
		echo '<p>Not a group-buy order.</p>';
		return;
	}
	$d = slgb_deal( (int) $order->get_meta( '_slgb_deal' ) );
	wp_nonce_field( 'slgb_order', 'slgb_order_nonce' );
	echo '<p><b>Deal:</b> ' . ( $d ? '<a href="' . esc_url( get_edit_post_link( $d['id'] ) ) . '">' . esc_html( $d['title_en'] ) . '</a> (' . esc_html( $d['state'] ) . ', ' . (int) $d['n'] . '/' . (int) $d['goal'] . ')' : '—' ) . '</p>';
	echo '<p><b>Joined with:</b> ' . esc_html( 'full' === $order->get_meta( '_slgb_mode' ) ? 'full price' : $order->get_meta( '_slgb_pct' ) . '% deposit' ) . ' · ' . (int) $order->get_meta( '_slgb_qty' ) . ' × ৳' . esc_html( number_format( slgb_o_unit( $order ) ) ) . ' · delivery ৳' . esc_html( number_format( (float) $order->get_meta( '_slgb_fee' ) ) ) . ( $order->get_meta( '_slgb_pickup' ) ? ' (office pickup)' : '' ) . ' · language ' . esc_html( strtoupper( (string) $order->get_meta( '_slgb_lang' ) ) ) . '</p>';
	echo '<p><b>Order total</b> ৳' . esc_html( number_format( slgb_o_total( $order ) ) ) . ' · <b>paid</b> ৳' . esc_html( number_format( slgb_o_paid( $order ) ) ) . ' · <b>refunded</b> ৳' . esc_html( number_format( slgb_o_refunded( $order ) ) ) . ' · <b>due now</b> ৳' . esc_html( number_format( slgb_o_due( $order ) ) );
	if ( $order->get_meta( '_slgb_bal_due' ) ) {
		echo ' · balance due by ' . esc_html( slgb_ts_to_local( (int) $order->get_meta( '_slgb_bal_due' ), 'j M, g:i A' ) );
	}
	echo '</p>';

	$pays = slgb_o_payments( $order );
	if ( $pays ) {
		echo '<table class="widefat striped"><thead><tr><th>Payment</th><th>Amount</th><th>Method</th><th>Bank tran ID</th><th>When</th></tr></thead><tbody>';
		foreach ( $pays as $p ) {
			echo '<tr><td>' . esc_html( array( 'dep' => 'Deposit', 'full' => 'Full price', 'bal' => 'Balance' )[ $p['kind'] ] ?? $p['kind'] ) . '</td><td>৳' . esc_html( number_format( $p['amount'] ) ) . '</td><td>' . esc_html( $p['card_type'] ) . '</td><td><code>' . esc_html( $p['bank_tran_id'] ) . '</code></td><td>' . esc_html( slgb_ts_to_local( $p['time'], 'j M, g:i A' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	$refs = slgb_o_refunds( $order );
	if ( $refs ) {
		echo '<h4>Refunds</h4><table class="widefat striped"><thead><tr><th>Amount</th><th>Status</th><th>SSLCommerz ref</th><th>Reason</th><th>When</th><th></th></tr></thead><tbody>';
		foreach ( $refs as $i => $r ) {
			echo '<tr><td>৳' . esc_html( number_format( $r['amount'] ) ) . '</td><td><b>' . esc_html( $r['status'] ) . '</b>' . ( $r['error'] ? '<br><small>' . esc_html( $r['error'] ) . '</small>' : '' ) . '</td><td><code>' . esc_html( $r['ref_id'] ) . '</code></td><td>' . esc_html( $r['reason'] ) . '</td><td>' . esc_html( slgb_ts_to_local( $r['time'], 'j M, g:i A' ) ) . '</td><td>';
			if ( in_array( $r['status'], array( 'pending', 'failed' ), true ) ) {
				echo '<label><input type="checkbox" name="slgb_refund_done[]" value="' . (int) $i . '"> I refunded this in the SSLCommerz panel</label>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		if ( (int) $order->get_meta( '_slgb_refund_pending' ) ) {
			echo '<p><label><input type="checkbox" name="slgb_refund_check" value="1"> Ask SSLCommerz for refund status now</label></p>';
		}
	}
	if ( slgb_o_due( $order ) > 0 ) {
		echo '<p><b>Payment link for the customer:</b> <code>' . esc_html( slgb_order_link( $order, null, true ) ) . '</code></p>';
	}
}

/** HPOS and legacy order screens both save through this hook. */
add_action( 'woocommerce_process_shop_order_meta', function ( $order_id ) {
	if ( ! isset( $_POST['slgb_order_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['slgb_order_nonce'] ) ), 'slgb_order' ) ) {
		return;
	}
	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		return;
	}
	$new_id = false;
	if ( isset( $_POST['slgb_pathao'] ) ) {
		$pid    = sanitize_text_field( wp_unslash( $_POST['slgb_pathao'] ) );
		$new_id = '' !== $pid && $pid !== (string) $order->get_meta( '_slgb_pathao' );
		$order->update_meta_data( '_slgb_pathao', $pid );
		$order->update_meta_data( '_slgb_courier', isset( $_POST['slgb_courier'] ) ? sanitize_text_field( wp_unslash( $_POST['slgb_courier'] ) ) : '' );
	}
	$notify = ! empty( $_POST['slgb_ship_notify'] );
	$done = isset( $_POST['slgb_refund_done'] ) ? array_map( 'absint', (array) $_POST['slgb_refund_done'] ) : array();
	if ( $done ) {
		$refs = slgb_o_refunds( $order );
		foreach ( $done as $i ) {
			if ( isset( $refs[ $i ] ) ) {
				$refs[ $i ]['status']  = 'done';
				$refs[ $i ]['done_at'] = time();
				$refs[ $i ]['error']   = 'Refunded manually by staff';
				$order->add_order_note( 'Refund of ৳' . number_format( $refs[ $i ]['amount'] ) . ' marked done by staff (manual SSLCommerz refund).' );
			}
		}
		$order->update_meta_data( '_slgb_refunds', $refs );
	}
	$order->save();
	if ( $done ) {
		slgb_record_done_refunds( $order );
	}
	if ( $notify && ( $new_id || slgb_tracking_id( $order ) ) ) {
		slgb_maybe_courier_sms( wc_get_order( $order_id ) );
	}
	if ( ! empty( $_POST['slgb_refund_check'] ) ) {
		slgb_check_refunds( wc_get_order( $order_id ) );
	}
}, 50 );

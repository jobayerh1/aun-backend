<?php
/**
 * Group Buy → Dashboard: every deal at a glance, money held, what needs you.
 */
defined( 'ABSPATH' ) || exit;

function slgb_dashboard_page() {
	$q = new WP_Query( array(
		'post_type'      => 'product',
		'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
		'posts_per_page' => 100,
		'fields'         => 'ids',
		'meta_query'     => array( array( 'key' => '_slgb_is_deal', 'value' => 'yes' ) ), // phpcs:ignore
	) );
	$count = function ( $status ) {
		return count( wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'status' => $status ) ) );
	};
	$needs = array(
		array( 'gb-balance', 'Waiting for balance payment' ),
		array( 'gb-paid', 'Paid in full — to order / ship' ),
		array( 'gb-refunding', 'Refunds in progress' ),
	);
	echo '<div class="wrap slgb-wrap"><h1 class="wp-heading-inline">Group Buy</h1> <a class="page-title-action" href="' . esc_url( admin_url( 'post-new.php?post_type=product&slgb_new=1' ) ) . '">Add a deal</a>';
	echo '<div class="slgb-cards">';
	foreach ( $needs as $n ) {
		echo '<a class="slgb-card" href="' . esc_url( admin_url( 'admin.php?page=wc-orders&status=wc-' . $n[0] ) ) . '"><b>' . (int) $count( array( $n[0] ) ) . '</b><span>' . esc_html( $n[1] ) . '</span></a>';
	}
	$failed = 0;
	foreach ( wc_get_orders( array( 'limit' => 50, 'status' => array( 'gb-refunding', 'refunded', 'cancelled' ), 'date_modified' => '>' . ( time() - 30 * DAY_IN_SECONDS ) ) ) as $o ) {
		foreach ( slgb_o_refunds( $o ) as $r ) {
			if ( 'failed' === $r['status'] ) {
				$failed++;
			}
		}
	}
	echo '<div class="slgb-card' . ( $failed ? ' slgb-card--bad' : '' ) . '"><b>' . (int) $failed . '</b><span>Refunds that need a manual refund</span></div></div>';

	echo '<h2>Deals</h2><table class="widefat striped slgb-table"><thead><tr><th>Deal</th><th>Progress</th><th>Price now</th><th>Deadline</th><th>Status</th><th>Money held</th><th></th></tr></thead><tbody>';
	if ( ! $q->posts ) {
		echo '<tr><td colspan="7">No deals yet. <a href="' . esc_url( admin_url( 'post-new.php?post_type=product&slgb_new=1' ) ) . '">Create the first one</a> — tick "Group deal" and fill the Group deal tab.</td></tr>';
	}
	$labels = array( 'soon' => 'Coming soon', 'open' => 'Collecting', 'won' => 'Goal reached (open)', 'success' => 'Closed — success', 'failed' => 'Closed — failed' );
	foreach ( $q->posts as $id ) {
		$d = slgb_deal( $id );
		if ( ! $d ) {
			continue;
		}
		$held = 0;
		foreach ( slgb_deal_orders( $id, array( 'gb-joined', 'gb-balance', 'gb-paid', 'processing' ) ) as $o ) {
			$held += slgb_o_net( $o );
		}
		$pct = $d['goal'] ? min( 100, round( $d['n'] / $d['goal'] * 100 ) ) : 0;
		echo '<tr><td><a href="' . esc_url( get_edit_post_link( $id ) ) . '"><b>' . esc_html( $d['title_en'] ) . '</b></a>' . ( 'publish' !== $d['status'] ? ' <em>(' . esc_html( $d['status'] ) . ')</em>' : '' ) . ( $d['sample'] ? ' <em>(sample)</em>' : '' ) . '</td>';
		echo '<td><div class="slgb-minibar"><i style="width:' . (int) $pct . '%"></i></div><small>' . (int) $d['n'] . ' / ' . (int) $d['goal'] . ' · ' . (int) $d['people'] . ' orders</small></td>';
		echo '<td>৳' . esc_html( number_format( $d['price'] ) ) . '</td><td>' . esc_html( $d['ends'] ? slgb_ts_to_local( $d['ends'], 'j M, g:i A' ) : '—' ) . '</td>';
		echo '<td>' . esc_html( isset( $labels[ $d['state'] ] ) ? $labels[ $d['state'] ] : $d['state'] ) . ( $d['stage'] && 'success' === $d['state'] ? '<br><small>Stage: ' . esc_html( slgb_stages()[ $d['stage'] ][0] ) . '</small>' : '' ) . '</td>';
		echo '<td>৳' . esc_html( number_format( $held ) ) . '</td><td><a href="' . esc_url( admin_url( 'admin.php?page=wc-orders&slgb_deal=' . $id ) ) . '">Orders</a> · <a href="' . esc_url( slgb_url( 'deal', $id, 'en' ) ) . '" target="_blank">View</a></td></tr>';
	}
	echo '</tbody></table>';

	$reqs = slgb_requests( 5 );
	echo '<h2>Most-wanted requests</h2>';
	if ( $reqs ) {
		echo '<ol>';
		foreach ( $reqs as $r ) {
			echo '<li><a href="' . esc_url( get_edit_post_link( $r['id'] ) ) . '">' . esc_html( $r['en'] ) . '</a> — ' . (int) $r['v'] . ' votes</li>';
		}
		echo '</ol>';
	}
	$pending = wp_count_posts( 'slgb_request' );
	echo '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=slgb_request&post_status=pending' ) ) . '">' . (int) ( isset( $pending->pending ) ? $pending->pending : 0 ) . ' new requests waiting for review</a></p>';

	echo '<h2>How it runs on its own</h2><ul class="slgb-auto">'
		. '<li><b>Deadline, goal reached</b> — the price locks at the best step reached; deposit holders get an SMS with a payment link and have the deal\'s balance days to pay.</li>'
		. '<li><b>Deadline, goal missed</b> — every payment is refunded through SSLCommerz to the same bKash, Nagad or card. (Optional: 48 h extension once at 80%+.)</li>'
		. '<li><b>Balance not paid</b> — reminder 24 h before; then the place is released and the deposit refunded (or kept, per Settings).</li>'
		. '<li><b>Paid in full at a higher price</b> — if the group price ends lower, the difference is refunded automatically.</li>'
		. '<li><b>You move the stage</b> (ordered → shipped → customs → in Dhaka → delivering → completed) in the deal\'s status box — paid customers get an SMS and their order + tracking pages update.</li>'
		. '</ul></div>';
}

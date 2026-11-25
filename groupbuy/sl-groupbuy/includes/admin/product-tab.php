<?php
/**
 * "Group deal" rules on the WooCommerce product screen, plus the fulfilment
 * stage box ("move to next stage & text customers").
 */
defined( 'ABSPATH' ) || exit;

add_filter( 'product_type_options', function ( $o ) {
	$o['slgb_is_deal'] = array(
		'id'            => '_slgb_is_deal',
		'wrapper_class' => 'show_if_simple',
		'label'         => 'Group deal',
		'description'   => 'Sell this product as a group-buy deal',
		'default'       => 'no',
	);
	return $o;
} );

add_filter( 'woocommerce_product_data_tabs', function ( $t ) {
	$t['slgb'] = array( 'label' => 'Group deal', 'target' => 'slgb_panel', 'class' => array( 'show_if_simple' ), 'priority' => 5 );
	return $t;
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	$screen = get_current_screen();
	if ( $screen && ( 'product' === $screen->id || false !== strpos( (string) $hook, 'slgb' ) || 'woocommerce_page_wc-orders' === $screen->id || 'shop_order' === $screen->id ) ) {
		wp_enqueue_style( 'slgb-admin', SLGB_URL . 'assets/admin.css', array(), SLGB_VER );
		wp_enqueue_script( 'slgb-admin', SLGB_URL . 'assets/admin.js', array( 'jquery' ), SLGB_VER, true );
		wp_enqueue_media();
	}
} );

add_action( 'woocommerce_product_data_panels', function () {
	global $post;
	$id = $post->ID;
	$m  = function ( $k, $def = '' ) use ( $id ) {
		$v = get_post_meta( $id, $k, true );
		return '' === $v ? $def : $v;
	};
	$tiers = slgb_tiers( $id );
	if ( ! $tiers ) {
		$tiers = array( array( '', '' ) );
	}
	$joined = (int) get_post_meta( $id, '_slgb_joined', true );
	$state  = $m( '_slgb_state', 'open' );
	echo '<div id="slgb_panel" class="panel woocommerce_options_panel slgb-panel">';
	wp_nonce_field( 'slgb_product', 'slgb_product_nonce' );

	if ( 'open' !== $state ) {
		echo '<div class="slgb-note slgb-note--' . esc_attr( $state ) . '"><b>This deal is ' . esc_html( 'success' === $state ? 'closed — goal reached' : 'closed — goal missed' ) . '.</b> ' . (int) $joined . ' joined. Rules are locked; only text, photos and the fulfilment stage should change now.</div>';
	} elseif ( $joined ) {
		echo '<div class="slgb-note"><b>' . (int) $joined . ' already joined.</b> Lowering prices or extending the deadline is fine; raising prices or the goal after people joined is not fair to them.</div>';
	}

	echo '<div class="options_group"><p class="form-field"><label>Price steps</label><span class="slgb-help">The first row is the goal: below it the deal fails and everyone is refunded. Add rows only if the price should drop further for everyone.</span></p>';
	echo '<table class="slgb-tiers"><thead><tr><th>People (units)</th><th>Price each (৳)</th><th></th></tr></thead><tbody>';
	foreach ( $tiers as $i => $r ) {
		echo '<tr><td><input type="number" min="1" name="slgb_tq[]" value="' . esc_attr( $r[0] ) . '"></td><td><input type="number" min="1" step="1" name="slgb_tp[]" value="' . esc_attr( $r[1] ? round( $r[1] ) : '' ) . '"></td><td><button type="button" class="button-link slgb-del" aria-label="Remove">×</button></td></tr>';
	}
	echo '</tbody></table><p class="form-field"><button type="button" class="button slgb-add">+ Add price step</button></p></div>';

	echo '<div class="options_group">';
	woocommerce_wp_text_input( array( 'id' => '_slgb_mkt', 'label' => 'Market price (৳)', 'type' => 'number', 'value' => $m( '_slgb_mkt' ), 'desc_tip' => true, 'description' => 'Shown struck through. Use a real price you checked.' ) );
	woocommerce_wp_text_input( array( 'id' => '_slgb_mkt_src', 'label' => 'Market price source', 'value' => $m( '_slgb_mkt_src' ), 'placeholder' => 'e.g. Daraz, 28 Oct 2026' ) );
	echo '<p class="form-field"><label for="slgb_deadline">Deadline (Bangladesh time)</label><input type="datetime-local" id="slgb_deadline" name="slgb_deadline" value="' . esc_attr( slgb_ts_to_local( (int) $m( '_slgb_deadline', 0 ) ) ) . '"></p>';
	woocommerce_wp_select( array( 'id' => '_slgb_deposit_pct', 'label' => 'Deposit', 'value' => $m( '_slgb_deposit_pct', slgb_opt( 'deposit_pct' ) ), 'options' => array( '10' => '10%', '20' => '20%', '30' => '30%', '50' => '50%', '100' => 'Full price only' ) ) );
	echo '<p class="form-field slgb-warn">Bangladesh rules cap advance payment at 10% for goods not yet in stock, unless the money is held by an approved escrow until delivery. Confirm with SSLCommerz before using more than 10%.</p>';
	woocommerce_wp_select( array( 'id' => '_slgb_balance_days', 'label' => 'Balance due within', 'value' => $m( '_slgb_balance_days', slgb_opt( 'balance_days' ) ), 'options' => array( '2' => '2 days', '3' => '3 days', '5' => '5 days', '7' => '7 days' ) ) );
	woocommerce_wp_checkbox( array( 'id' => '_slgb_allow_full', 'label' => 'Allow paying in full', 'value' => $m( '_slgb_allow_full', 'yes' ), 'description' => 'Also EMI on cards (৳5,000+)' ) );
	woocommerce_wp_text_input( array( 'id' => '_slgb_max_pp', 'label' => 'Max per person', 'type' => 'number', 'value' => $m( '_slgb_max_pp', 3 ) ) );
	woocommerce_wp_text_input( array( 'id' => '_slgb_cap', 'label' => 'Total units (0 = no limit)', 'type' => 'number', 'value' => $m( '_slgb_cap', 0 ) ) );
	woocommerce_wp_checkbox( array( 'id' => '_slgb_auto_extend', 'label' => 'Auto-extend', 'value' => $m( '_slgb_auto_extend', 'yes' ), 'description' => '48 h more, once, if at 80%+ of the goal at the deadline' ) );
	woocommerce_wp_checkbox( array( 'id' => '_slgb_soon', 'label' => 'Coming soon', 'value' => $m( '_slgb_soon', 'no' ), 'description' => 'Show it, collect "Notify me" — no joining yet. Untick to open (everyone waiting gets an SMS).' ) );
	echo '</div><div class="options_group">';
	woocommerce_wp_text_input( array( 'id' => '_slgb_eta', 'label' => 'Delivery estimate after goal', 'value' => $m( '_slgb_eta', slgb_opt( 'eta' ) ), 'description' => 'days, e.g. 15–25' ) );
	woocommerce_wp_text_input( array( 'id' => '_slgb_fee_dhaka', 'label' => 'Delivery inside Dhaka (৳)', 'type' => 'number', 'value' => $m( '_slgb_fee_dhaka' ), 'placeholder' => (string) slgb_opt( 'fee_dhaka' ) . ' (shop default)' ) );
	woocommerce_wp_text_input( array( 'id' => '_slgb_fee_out', 'label' => 'Delivery outside Dhaka (৳)', 'type' => 'number', 'value' => $m( '_slgb_fee_out' ), 'placeholder' => (string) slgb_opt( 'fee_out' ) . ' (shop default)' ) );
	woocommerce_wp_select( array( 'id' => '_slgb_w_type', 'label' => 'Warranty', 'value' => 'none' === $m( '_slgb_w_type', 'sl' ) ? 'rep' : $m( '_slgb_w_type', 'sl' ), 'options' => array( 'sl' => 'Smart Living service warranty', 'brand' => 'Brand warranty', 'rep' => '7-day replacement only (no warranty after)' ) ) );
	woocommerce_wp_text_input( array( 'id' => '_slgb_w_months', 'label' => 'Warranty months', 'type' => 'number', 'value' => $m( '_slgb_w_months', 6 ) ) );
	woocommerce_wp_text_input( array( 'id' => '_slgb_w_place', 'label' => 'Service location', 'value' => $m( '_slgb_w_place' ), 'placeholder' => 'e.g. Smart Living service point, Dhaka' ) );
	echo '</div><div class="options_group">';
	woocommerce_wp_text_input( array( 'id' => '_slgb_title_bn', 'label' => 'Title in Bangla', 'value' => $m( '_slgb_title_bn' ) ) );
	woocommerce_wp_textarea_input( array( 'id' => '_slgb_feats_en', 'label' => 'Key features (English)', 'value' => $m( '_slgb_feats_en' ), 'description' => 'One per line, 3–6 lines', 'rows' => 5 ) );
	woocommerce_wp_textarea_input( array( 'id' => '_slgb_feats_bn', 'label' => 'Key features (Bangla)', 'value' => $m( '_slgb_feats_bn' ), 'description' => 'One per line', 'rows' => 5 ) );
	woocommerce_wp_textarea_input( array( 'id' => '_slgb_desc_bn', 'label' => 'Description (Bangla)', 'value' => $m( '_slgb_desc_bn' ), 'description' => 'The English description is the normal product description above.', 'rows' => 6 ) );
	woocommerce_wp_select( array( 'id' => '_slgb_ill', 'label' => 'Drawing until photos exist', 'value' => $m( '_slgb_ill', 'box' ), 'options' => array_combine( array_keys( slgb_ill_paths() ), array_map( 'ucfirst', array_keys( slgb_ill_paths() ) ) ) ) );
	woocommerce_wp_checkbox( array( 'id' => '_slgb_sample', 'label' => 'Sample / test deal', 'value' => $m( '_slgb_sample', 'no' ), 'description' => 'Marks it "Sample deal" on the site. Never use on a real deal.' ) );
	echo '</div></div>';
} );

/** Save rules. */
add_action( 'woocommerce_process_product_meta', function ( $id ) {
	if ( ! isset( $_POST['slgb_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['slgb_product_nonce'] ) ), 'slgb_product' ) ) {
		return;
	}
	$p  = wp_unslash( $_POST ); // phpcs:ignore
	$yn = function ( $k ) use ( $p ) {
		return isset( $p[ $k ] ) && 'no' !== $p[ $k ] ? 'yes' : 'no';
	};
	$was_soon = 'yes' === get_post_meta( $id, '_slgb_soon', true );
	update_post_meta( $id, '_slgb_is_deal', $yn( '_slgb_is_deal' ) );

	$tiers = array();
	$tq    = isset( $p['slgb_tq'] ) ? (array) $p['slgb_tq'] : array();
	$tp    = isset( $p['slgb_tp'] ) ? (array) $p['slgb_tp'] : array();
	foreach ( $tq as $i => $q ) {
		$q = absint( $q );
		$v = isset( $tp[ $i ] ) ? (float) $tp[ $i ] : 0;
		if ( $q > 0 && $v > 0 ) {
			$tiers[] = array( $q, $v );
		}
	}
	usort( $tiers, function ( $a, $b ) {
		return $a[0] - $b[0];
	} );
	update_post_meta( $id, '_slgb_tiers', $tiers );

	$deadline = slgb_local_to_ts( isset( $p['slgb_deadline'] ) ? $p['slgb_deadline'] : '' );
	update_post_meta( $id, '_slgb_deadline', $deadline );
	// A failed/closed deal re-opened by moving its deadline into the future (only if nobody has been settled yet).
	if ( $deadline > time() && 'failed' === get_post_meta( $id, '_slgb_state', true ) && ! get_post_meta( $id, '_slgb_settled_all', true ) ) {
		update_post_meta( $id, '_slgb_state', 'open' );
	}

	foreach ( array( '_slgb_mkt', '_slgb_deposit_pct', '_slgb_balance_days', '_slgb_max_pp', '_slgb_cap', '_slgb_w_months' ) as $k ) {
		update_post_meta( $id, $k, isset( $p[ $k ] ) ? absint( $p[ $k ] ) : 0 );
	}
	foreach ( array( '_slgb_fee_dhaka', '_slgb_fee_out' ) as $k ) {
		update_post_meta( $id, $k, isset( $p[ $k ] ) && '' !== trim( $p[ $k ] ) ? absint( $p[ $k ] ) : '' );
	}
	foreach ( array( '_slgb_mkt_src', '_slgb_eta', '_slgb_w_place', '_slgb_title_bn' ) as $k ) {
		update_post_meta( $id, $k, isset( $p[ $k ] ) ? sanitize_text_field( $p[ $k ] ) : '' );
	}
	foreach ( array( '_slgb_feats_en', '_slgb_feats_bn', '_slgb_desc_bn' ) as $k ) {
		update_post_meta( $id, $k, isset( $p[ $k ] ) ? sanitize_textarea_field( $p[ $k ] ) : '' );
	}
	update_post_meta( $id, '_slgb_w_type', isset( $p['_slgb_w_type'] ) && in_array( $p['_slgb_w_type'], array( 'sl', 'brand', 'rep' ), true ) ? $p['_slgb_w_type'] : 'sl' );
	update_post_meta( $id, '_slgb_ill', isset( $p['_slgb_ill'] ) ? sanitize_key( $p['_slgb_ill'] ) : 'box' );
	foreach ( array( '_slgb_allow_full', '_slgb_auto_extend', '_slgb_soon', '_slgb_sample' ) as $k ) {
		update_post_meta( $id, $k, $yn( $k ) );
	}
	if ( '' === get_post_meta( $id, '_slgb_state', true ) ) {
		update_post_meta( $id, '_slgb_state', 'open' );
	}
	if ( $was_soon && 'no' === $yn( '_slgb_soon' ) ) {
		update_post_meta( $id, '_slgb_opened_at', time() ); // the cron texts the "Notify me" list
	}
	if ( 'yes' === $yn( '_slgb_is_deal' ) ) {
		// Deals are not stock items; WooCommerce stock must never block them.
		update_post_meta( $id, '_manage_stock', 'no' );
		update_post_meta( $id, '_stock_status', 'instock' );
		update_post_meta( $id, '_virtual', 'no' );
		slgb_recount( $id );
		slgb_purge( $id );
	}
}, 20 );

/* ------------------------------------------------------------ fulfilment stage box */

add_action( 'add_meta_boxes_product', function ( $post ) {
	if ( ! slgb_is_deal( $post->ID ) ) {
		return;
	}
	add_meta_box( 'slgb_stage', 'Group deal — status', 'slgb_stage_box', 'product', 'side', 'high' );
} );

function slgb_stage_box( $post ) {
	$d = slgb_deal( $post->ID );
	if ( ! $d ) {
		return;
	}
	$labels = array( 'soon' => 'Coming soon', 'open' => 'Collecting', 'won' => 'Goal reached — still open', 'success' => 'Closed — goal reached', 'failed' => 'Closed — goal missed' );
	echo '<p><b>' . esc_html( isset( $labels[ $d['state'] ] ) ? $labels[ $d['state'] ] : $d['state'] ) . '</b><br>' . (int) $d['n'] . ' of ' . (int) $d['goal'] . ' joined (' . (int) $d['people'] . ' orders) · price now ৳' . esc_html( number_format( $d['price'] ) ) . '</p>';
	echo '<div class="slgb-minibar"><i style="width:' . esc_attr( min( 100, $d['goal'] ? round( $d['n'] / $d['goal'] * 100 ) : 0 ) ) . '%"></i></div>';
	if ( $d['ends'] ) {
		echo '<p>Deadline: ' . esc_html( slgb_ts_to_local( $d['ends'], 'j M Y, g:i A' ) ) . '</p>';
	}
	if ( in_array( $d['state'], array( 'open', 'won' ), true ) ) {
		echo '<p><label><input type="checkbox" name="slgb_close_now" value="1"> Close the deal now</label><br><span class="description">Decides it on Update: goal reached → balances requested; otherwise everyone is refunded.</span></p>';
	}
	if ( 'success' === $d['state'] ) {
		$stages = slgb_stages();
		echo '<div class="slgb-stages">';
		$keys = array_keys( $stages );
		$ci   = array_search( $d['stage'], $keys, true );
		foreach ( $stages as $k => $s ) {
			$ki = array_search( $k, $keys, true );
			echo '<span class="' . ( $ki === $ci ? 'on' : ( false !== $ci && $ki < $ci ? 'done' : '' ) ) . '">' . esc_html( $s[0] ) . '</span>';
		}
		echo '</div><p><label>Move to stage<br><select name="slgb_stage"><option value="">— no change —</option>';
		foreach ( $stages as $k => $s ) {
			if ( 'balance' !== $k ) {
				echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $s[0] ) . '</option>';
			}
		}
		echo '</select></label></p><p><label>Note to customers (optional, English)<br><input type="text" class="widefat" name="slgb_stage_note" maxlength="80" placeholder="e.g. Ship left Shenzhen on 2 Nov"></label></p>';
		echo '<p><label><input type="checkbox" name="slgb_stage_sms" value="1" checked> Text paid customers about it</label></p>';
		echo '<p class="description">Paid orders move with the deal. "Completed" marks every paid order delivered.</p>';
	}
	echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=wc-orders&slgb_deal=' . $post->ID ) ) . '">See this deal\'s orders →</a></p>';
}

add_action( 'woocommerce_process_product_meta', function ( $id ) {
	if ( ! isset( $_POST['slgb_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['slgb_product_nonce'] ) ), 'slgb_product' ) ) {
		return;
	}
	if ( ! empty( $_POST['slgb_close_now'] ) ) {
		update_post_meta( $id, '_slgb_soon', 'no' );
		slgb_close_deal( $id, true );
	}
	$stage = isset( $_POST['slgb_stage'] ) ? sanitize_key( $_POST['slgb_stage'] ) : '';
	if ( $stage && array_key_exists( $stage, slgb_stages() ) && 'success' === get_post_meta( $id, '_slgb_state', true ) ) {
		$note = isset( $_POST['slgb_stage_note'] ) ? sanitize_text_field( wp_unslash( $_POST['slgb_stage_note'] ) ) : '';
		slgb_set_stage( $id, $stage, $note, ! empty( $_POST['slgb_stage_sms'] ) );
	}
}, 30 );

/** Move a closed deal to a fulfilment stage; optionally text every paid customer. */
function slgb_set_stage( $id, $stage, $note = '', $sms = true ) {
	update_post_meta( $id, '_slgb_stage', $stage );
	slgb_stage_log( $id, $stage, $note );
	$label = slgb_stages()[ $stage ][0];
	foreach ( slgb_deal_orders( $id, array( 'gb-paid', 'processing' ) ) as $o ) {
		$o->add_order_note( 'Deal stage: ' . $label . ( $note ? ' — ' . $note : '' ) );
		if ( 'completed' === $stage ) {
			$o->update_status( 'completed', 'Deal marked completed.' );
		} elseif ( $sms && 'delivering' === $stage ) {
			// With a Pathao ID: "on its way, tracking ID …"; without one yet, a plain update
			// (the tracking SMS follows when the ID is saved on the order).
			if ( ! slgb_maybe_courier_sms( $o ) ) {
				slgb_sms_order( $o, 'stage', array( 'key' => $stage, 'label' => $label, 'note' => $note ) );
			}
		} elseif ( $sms ) {
			slgb_sms_order( $o, 'stage', array( 'key' => $stage, 'label' => $label, 'note' => $note ) );
		}
	}
	slgb_purge( $id );
}

/** Filter the orders list by deal (link from the stage box / dashboard). */
add_filter( 'woocommerce_order_list_table_prepare_items_query_args', function ( $args ) {
	if ( ! empty( $_GET['slgb_deal'] ) ) { // phpcs:ignore
		$args['meta_query'][] = array( 'key' => '_slgb_deal', 'value' => absint( $_GET['slgb_deal'] ) ); // phpcs:ignore
		unset( $args['s'] );
	}
	return $args;
} );

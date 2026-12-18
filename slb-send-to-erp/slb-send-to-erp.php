<?php
/**
 * Plugin Name:       SLB Send to ERP
 * Description:       A "Send to ERP" button on WooCommerce orders: the order becomes a sale in the Smart Living ERP (customer, products, serials, coupon, delivery charge, payment). WooCommerce → Send to ERP.
 * Version:           1.4.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * WC requires at least: 6.0
 * Author:            Smart Living Bangladesh
 * License:           GPL-2.0-or-later
 *
 * How it works
 * - On an order with an allowed status (Processing by default) the "Smart Living ERP" box has a
 *   "Send to ERP" button. It opens a pop-up filled from the order, after the ERP has checked it
 *   (POST {erp}/api/web-order/preview, server to server with the key from the ERP's Settings >
 *   Website orders): the customer the ERP found by phone (or the new one it will make: names,
 *   district + division, address), each product's ERP match, the serial boxes for products that
 *   need one, delivery charge, totals, the payment. Staff correct what is needed and press
 *   "Create sale in ERP" (POST .../create). The ERP refuses anything not right, and never creates
 *   the same order twice.
 * - The invoice number is kept on the order (and in an order note), so the box then shows it.
 * - Pathao: booked before sending -> the sale gets "Pathao <consignment>" + Shipped. Booked after
 *   sending -> this plugin tells the ERP (POST .../shipping), only for sales it made.
 * - Nothing here is hardcoded for one shop: ERP address + key, the business location, order
 *   source, payment methods, cash-on-delivery gateways, statuses and the coupon note are settings,
 *   so the same plugin serves AUN, Kohthai and Breo.
 * - The ERP's address is only used server to server and shown only to shop managers.
 * - 1.2.0 Pathao "Delivered" messages: Pathao's order lookup has no amount, so the ERP's nightly
 *   Pathao sync cannot know a credit parcel (৳0) from a cash one. Pathao's "Delivered" / "Partial
 *   delivery" webhook carries collected_amount: this plugin passes it to the ERP (POST
 *   .../pathao-collected). Works beside the official Pathao plugin (its /ptc/v1/webhook, nothing
 *   changes there) or on its own address /slb-ste/v1/pathao for a site without it. Every parcel of
 *   the Pathao account comes through, website orders or not. Kept in a queue and retried hourly.
 * - 1.3.0 order status from the same messages (owner: "we update the status 1-2 weeks later because we
 *   forget"): Picked -> the Pathao number goes into Shipment Tracking (AST) + the chosen status (AUN:
 *   Shipped); Delivered -> the chosen status (AUN: Delivered). Returned / failed / partial = an order note
 *   only. Only the order that carries THAT consignment number (the official plugin's own number or the
 *   tracking number typed in AST), only forwards, never a cancelled / refunded / failed order.
 */

defined( 'ABSPATH' ) || exit;

define( 'SLB_STE_VERSION', '1.4.0' );
define( 'SLB_STE_FILE', __FILE__ );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/* ------------------------------------------------------------------ settings */

function slb_ste_defaults() {
	return array(
		'erp'            => '',
		'key'            => '',
		'location_id'    => 0,
		'source'         => 'Website',
		'online_method'  => '',
		'advance_method' => 'cash',
		'cod_gateways'   => array( 'cod' ),
		'statuses'       => array( 'processing' ),
		'note_template'  => 'Coupon(s): {codes}',
		'pathao_secret'  => '',
		'st_picked'      => '',
		'st_delivered'   => '',
		'ast_on'         => 0,
		'ast_provider'   => 'cp-pathao-courier',
		'ast_format'     => '{consignment}&phone={phone}',
	);
}

function slb_ste_settings() {
	$s = get_option( 'slb_ste_settings', array() );

	return wp_parse_args( is_array( $s ) ? $s : array(), slb_ste_defaults() );
}

function slb_ste_can() {
	return current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' );
}

/* ------------------------------------------------------------------ talking to the ERP */

/**
 * Call {erp}/api/web-order/{path}.
 *
 * @return array{code:int, json:?array, error:string}
 */
function slb_ste_call( $path, $body = null, $timeout = 30 ) {
	$s   = slb_ste_settings();
	$erp = rtrim( (string) $s['erp'], '/' );
	if ( '' === $erp || '' === $s['key'] ) {
		return array( 'code' => 0, 'json' => null, 'error' => 'Set the ERP address and key in WooCommerce → Send to ERP.' );
	}
	if ( 0 !== strpos( $erp, 'https://' ) ) {
		return array( 'code' => 0, 'json' => null, 'error' => 'The ERP address must start with https:// (the key and the order are sent encrypted only).' );
	}
	$args = array(
		'timeout'     => $timeout,
		'redirection' => 0,
		'sslverify'   => true,
		'headers'     => array( 'X-AUN-Order-Key' => $s['key'], 'Accept' => 'application/json', 'Content-Type' => 'application/json' ),
	);
	$url = $erp . '/api/web-order/' . $path;
	if ( null === $body ) {
		$r = wp_remote_get( $url, $args );
	} else {
		$args['body'] = wp_json_encode( $body );
		$r            = wp_remote_post( $url, $args );
	}
	if ( is_wp_error( $r ) ) {
		$m    = $r->get_error_message();
		$host = (string) wp_parse_url( $erp, PHP_URL_HOST );
		$why  = preg_match( '/timed? ?out|operation timed/i', $m ) ? 'it did not answer in time' : ( preg_match( '/SSL|certificate/i', $m ) ? 'its security certificate could not be checked' : 'it could not be reached' );

		return array( 'code' => 0, 'json' => null, 'timeout' => 'it did not answer in time' === $why, 'error' => 'The ERP: ' . $why . ' (' . trim( str_ireplace( array( $erp, $host ), 'the ERP', $m ) ) . ').' );
	}
	$code = (int) wp_remote_retrieve_response_code( $r );
	$json = json_decode( (string) wp_remote_retrieve_body( $r ), true );
	$err  = '';
	if ( ! is_array( $json ) ) {
		if ( $code >= 500 ) {
			$err = 'The ERP has a problem right now (HTTP ' . $code . '). Try again in a few minutes.';
		} elseif ( $code >= 300 && $code < 400 ) {
			$err = 'The ERP address sends us somewhere else (HTTP ' . $code . '). Check the ERP address in the settings (https, with or without www).';
		} else {
			$err = 'The ERP answered with something that is not a reply to this plugin (HTTP ' . $code . '). Check the ERP address.';
		}
		$json = null;
	} elseif ( 429 === $code ) {
		$err = 'Too many requests to the ERP in a minute. Wait a minute and try again.';
	} elseif ( 200 !== $code ) {
		$err = (string) ( $json['msg'] ?? ( 'HTTP ' . $code ) );
	}

	return array( 'code' => $code, 'json' => $json, 'error' => $err, 'timeout' => false );
}

/** The ERP's lists (locations + payment methods, sources, districts). Cached 1 hour; $fresh asks again. */
function slb_ste_options( $fresh = false ) {
	$o = get_transient( 'slb_ste_options' );
	if ( $fresh || ! is_array( $o ) ) {
		$r = slb_ste_call( 'options', null, 15 );
		if ( $r['error'] ) {
			return array( 'error' => $r['error'] );
		}
		$o = $r['json'];
		set_transient( 'slb_ste_options', $o, HOUR_IN_SECONDS );
	}

	return $o;
}

/* ------------------------------------------------------------------ the order, as the ERP wants it */

/** The order has its own shipping address that is not just the billing address again. */
function slb_ste_separate_shipping( WC_Order $order ) {
	if ( '' === trim( (string) $order->get_shipping_address_1() ) ) {
		return false;
	}
	$addr = function ( $t ) use ( $order ) {
		$v = '';
		foreach ( array( 'address_1', 'address_2', 'city', 'state' ) as $f ) {
			$v .= ' ' . (string) call_user_func( array( $order, 'get_' . $t . '_' . $f ) );
		}

		return strtolower( preg_replace( '/[^\p{L}\p{N}]+/u', '', $v ) );
	};

	return $addr( 'shipping' ) !== $addr( 'billing' );
}

/** Booked in bulk with Pathao: its number has not come back yet (Pathao writes "-" until its webhook brings it). */
function slb_ste_pathao_pending( WC_Order $order ) {
	$c = (string) get_post_meta( $order->get_id(), 'ptc_consignment_id', true );

	return '' === $c ? false : ( ( defined( 'PTC_EMPTY_FLAG' ) ? PTC_EMPTY_FLAG : '-' ) === $c );
}

function slb_ste_consignment( WC_Order $order ) {
	$c = (string) get_post_meta( $order->get_id(), 'ptc_consignment_id', true );
	if ( '' === $c ) {
		$c = (string) $order->get_meta( 'ptc_consignment_id' );
	}
	if ( defined( 'PTC_EMPTY_FLAG' ) && PTC_EMPTY_FLAG === $c ) {
		$c = '';
	}

	return preg_match( '/^[A-Za-z0-9\-]{5,40}$/', $c ) ? $c : '';
}

function slb_ste_is_online( WC_Order $order ) {
	$s = slb_ste_settings();

	return ! in_array( $order->get_payment_method(), (array) $s['cod_gateways'], true ) && $order->get_date_paid();
}

/**
 * The bank's transaction number of an online payment. SSLCommerz writes it in a private order note:
 * "Payment Status = VALID / Bank txnid = CZ71261261212T230770 / Your Order id = 9811 / …";
 * else a "bank_tran…" field; WooCommerce's own transaction id last. Staff can still correct it in the pop-up.
 */
function slb_ste_bank_txn( WC_Order $order ) {
	foreach ( $order->get_meta_data() as $m ) {
		$d = $m->get_data();
		if ( preg_match( '/bank_?tran/i', (string) $d['key'] ) && is_scalar( $d['value'] ) && '' !== trim( (string) $d['value'] ) ) {
			return trim( (string) $d['value'] );
		}
	}
	foreach ( wc_get_order_notes( array( 'order_id' => $order->get_id(), 'type' => 'internal', 'limit' => 30 ) ) as $n ) {
		if ( preg_match( '/Bank[\s_]*(?:txn|tran(?:saction)?)[\s_]*(?:id|no\.?|number)?\s*[:=#]\s*([A-Za-z0-9\-]{6,40})/i', wp_strip_all_tags( preg_replace( '/<br\s*\/?>|<\/p>/i', "\n", $n->content ) ), $mm ) ) {
			return $mm[1];
		}
	}

	return (string) $order->get_transaction_id();
}

function slb_ste_letters( $s ) {
	return preg_replace( '/[^a-z]/', '', strtolower( remove_accents( (string) $s ) ) );
}

/**
 * The order as the ERP's /preview and /create take it, plus what the pop-up shows about it.
 * $edit = the pop-up's changes (customer, contact_id/new, shipping_address, serials per line, sale_note,
 * advance, transaction_no).
 */
function slb_ste_payload( WC_Order $order, array $edit = array() ) {
	$s       = slb_ste_settings();
	$opt     = slb_ste_options();
	$codes   = is_array( $opt['wc_codes'] ?? null ) ? $opt['wc_codes'] : array();
	$use_shp = '' !== trim( (string) $order->get_shipping_address_1() );
	$get     = function ( $f ) use ( $order, $use_shp ) {
		$sh = $use_shp ? (string) call_user_func( array( $order, 'get_shipping_' . $f ) ) : '';

		return '' !== trim( $sh ) ? trim( $sh ) : trim( (string) call_user_func( array( $order, 'get_billing_' . $f ) ) );
	};
	$country  = $get( 'country' );
	$district = 'BD' === $country ? (string) ( $codes[ strtoupper( $get( 'state' ) ) ] ?? '' ) : '';
	$town     = $get( 'city' );
	$a2       = $get( 'address_2' );
	// the town the customer typed goes in line 2, unless it is just the district again ("Brhamanbaria")
	// …or already written in the address ("Flat 3B, Uttara" + town "Uttara")
	$written = slb_ste_letters( $get( 'address_1' ) . ' ' . $a2 );
	if ( '' !== $town && ( '' === $district || levenshtein( slb_ste_letters( $town ), slb_ste_letters( $district ) ) > 3 )
		&& ( '' === slb_ste_letters( $town ) || false === strpos( $written, slb_ste_letters( $town ) ) ) ) {
		$a2 = trim( $a2 . ( '' !== $a2 ? ', ' : '' ) . $town );
	}
	$phone = trim( (string) $order->get_billing_phone() );
	if ( '' === $phone ) {
		$phone = trim( (string) $order->get_shipping_phone() );
	}
	$customer = array(
		'mobile'         => $phone,
		'prefix'         => '',
		'first_name'     => trim( (string) $order->get_billing_first_name() ),
		'middle_name'    => '',
		'last_name'      => trim( (string) $order->get_billing_last_name() ),
		'email'          => (string) $order->get_billing_email(),
		'address_line_1' => $get( 'address_1' ),
		'address_line_2' => $a2,
		'city'           => $district,
		'zip_code'       => $get( 'postcode' ),
	);
	$customer   = array_map( 'sanitize_text_field', $customer ); // the order's text is plain text in the ERP
	$ship_lines = array_filter( array_map( 'sanitize_text_field', array( $get( 'address_1' ), $a2, trim( $district . ' ' . $get( 'postcode' ) ) ) ) );

	// coupons: the code(s) in the note, the amount as each line's discount
	$coupons = $order->get_items( 'coupon' );
	$pct     = null;
	if ( 1 === count( $coupons ) ) {
		$c = new WC_Coupon( reset( $coupons )->get_code() );
		if ( $c->get_id() && 'percent' === $c->get_discount_type() ) {
			$pct = (float) $c->get_amount();
		}
	}
	$items = array();
	foreach ( $order->get_items() as $item ) {
		/** @var WC_Order_Item_Product $item */
		$qty      = (float) $item->get_quantity();
		$product  = $item->get_product();
		$subtotal = (float) $item->get_subtotal();
		$total    = (float) $item->get_total();
		$price    = $qty > 0 ? round( $subtotal / $qty, 2 ) : 0;
		$off      = round( $subtotal - $total, 2 );
		$dtype    = 'fixed';
		$damount  = $qty > 0 ? round( $off / $qty, 4 ) : 0;
		// the coupon's % only when it gives exactly what the customer was charged (a shop rounding to
		// whole taka charges 499 for 5% of 9,990): otherwise the real amount, so ERP total = money received
		if ( $off > 0 && null !== $pct && abs( round( $subtotal * $pct / 100, 2 ) - $off ) < 0.005 ) {
			$dtype   = 'percentage';
			$damount = $pct;
		}
		$erp_id = 0;
		if ( $product ) {
			$erp_id = (int) $product->get_meta( '_aun_erp_product_id' );
			if ( ! $erp_id && $product->get_parent_id() ) {
				$erp_id = (int) get_post_meta( $product->get_parent_id(), '_aun_erp_product_id', true );
			}
		}
		$items[] = array(
			'name'            => $item->get_name(),
			'sku'             => $product ? (string) $product->get_sku() : '',
			'erp_product_id'  => $erp_id,
			'quantity'        => $qty,
			'unit_price'      => $price,
			'discount_type'   => $off > 0 ? $dtype : 'fixed',
			'discount_amount' => $off > 0 ? $damount : 0,
			'serials'         => '',
		);
	}

	// delivery: shipping + any fees (a fee has no box of its own in the ERP)
	$fees      = 0.0;
	$fee_off   = 0.0;
	$fee_list  = array();
	$fee_minus = array();
	foreach ( $order->get_fees() as $fee ) {
		$t = (float) $fee->get_total();
		if ( $t < 0 ) {
			$fee_off    -= $t;
			$fee_minus[] = $fee->get_name();
		} else {
			$fees      += $t;
			$fee_list[] = $fee->get_name();
		}
	}
	$delivery = round( (float) $order->get_shipping_total() + $fees, 2 );

	$code_list = array_map(
		function ( $c ) {
			return $c->get_code();
		},
		array_values( $coupons )
	);
	$note = $code_list ? str_replace( '{codes}', implode( ', ', $code_list ), (string) $s['note_template'] ) : '';

	$payments = array();
	$online   = slb_ste_is_online( $order );
	if ( $online && $s['online_method'] ) {
		$paid = $order->get_date_paid();
		$payments[] = array(
			'method'         => $s['online_method'],
			'amount'         => round( (float) $order->get_total(), 2 ),
			'paid_on'        => $paid ? $paid->date_i18n( 'Y-m-d H:i:s' ) : '',
			'transaction_no' => slb_ste_bank_txn( $order ),
			'note'           => '',
		);
	}

	$consignment = slb_ste_consignment( $order );
	$o           = array(
		'location_id'      => (int) $s['location_id'],
		'source'           => (string) $s['source'],
		'order_number'     => (string) $order->get_order_number(),
		'customer'         => $customer,
		// 1.3.2 owner: the sale's shipping address only when the customer gave a DIFFERENT one; empty = the
		// customer's own address (the ERP and its Send to Pathao already fall back to it)
		'shipping_address' => slb_ste_separate_shipping( $order ) ? implode( ', ', $ship_lines ) : '',
		'items'            => $items,
		'shipping_charges' => $delivery,
		'invoice_discount' => round( $fee_off, 2 ),
		'sale_note'        => $note,
		'expected_total'   => round( (float) $order->get_total(), 2 ),
		'payments'         => $payments,
		'shipping_details' => $consignment ? 'Pathao ' . $consignment : '',
		'shipping_status'  => $consignment ? slb_ste_ship_status( $order ) : '',
	);

	// the pop-up's changes
	if ( isset( $edit['customer'] ) && is_array( $edit['customer'] ) ) {
		foreach ( array( 'mobile', 'prefix', 'first_name', 'middle_name', 'last_name', 'email', 'address_line_1', 'address_line_2', 'city', 'zip_code' ) as $f ) {
			if ( isset( $edit['customer'][ $f ] ) ) {
				$o['customer'][ $f ] = sanitize_text_field( wp_unslash( (string) $edit['customer'][ $f ] ) );
			}
		}
		$o['customer']['contact_id'] = absint( $edit['customer']['contact_id'] ?? 0 );
		$o['customer']['new']        = ! empty( $edit['customer']['new'] );
	}
	if ( isset( $edit['shipping_address'] ) ) {
		$o['shipping_address'] = sanitize_textarea_field( wp_unslash( (string) $edit['shipping_address'] ) );
	}
	if ( isset( $edit['sale_note'] ) ) {
		$o['sale_note'] = sanitize_textarea_field( wp_unslash( (string) $edit['sale_note'] ) );
	}
	foreach ( (array) ( $edit['serials'] ?? array() ) as $i => $serials ) {
		if ( isset( $o['items'][ (int) $i ] ) ) {
			$o['items'][ (int) $i ]['serials'] = sanitize_textarea_field( wp_unslash( (string) $serials ) );
		}
	}
	if ( $payments && isset( $edit['transaction_no'] ) ) {
		$o['payments'][0]['transaction_no'] = sanitize_text_field( wp_unslash( (string) $edit['transaction_no'] ) );
	}
	$adv = isset( $edit['advance'] ) && is_array( $edit['advance'] ) ? $edit['advance'] : array();
	if ( ! $online && ! empty( $adv['amount'] ) && (float) $adv['amount'] > 0 ) {
		$o['payments'][] = array(
			'method'         => sanitize_key( (string) ( $adv['method'] ?? $s['advance_method'] ) ),
			'amount'         => round( (float) $adv['amount'], 2 ),
			'paid_on'        => current_time( 'mysql' ),
			'transaction_no' => sanitize_text_field( wp_unslash( (string) ( $adv['transaction_no'] ?? '' ) ) ),
			'note'           => 'Advance',
		);
	}

	$info = array(
		'order_number' => $o['order_number'],
		'online'       => (bool) $online,
		'gateway'      => $order->get_payment_method_title(),
		'paid_on'      => $online && $order->get_date_paid() ? $order->get_date_paid()->date_i18n( 'j M Y, g:i a' ) : '',
		'consignment'  => $consignment,
		'fees'         => $fee_list,
		'fees_off'     => $fee_minus,
		'pathao_bulk'  => slb_ste_pathao_pending( $order ),
		'total'        => $o['expected_total'],
		'town'         => $town,
		'state_code'   => $get( 'state' ),
	);

	return array( $o, $info );
}

/* ------------------------------------------------------------------ the order box + pop-up */

add_action(
	'add_meta_boxes',
	function () {
		if ( ! slb_ste_can() ) {
			return;
		}
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'slb-ste-box', 'Smart Living ERP', 'slb_ste_box', $screen, 'side', 'high' );
		}
	}
);

function slb_ste_box( $post_or_order ) {
	$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID ?? 0 );
	if ( ! $order ) {
		return;
	}
	$s       = slb_ste_settings();
	$invoice = (string) $order->get_meta( '_slb_ste_invoice' );
	echo '<div id="slb-ste-box-inner">';
	if ( '' !== $invoice ) {
		$when = (string) $order->get_meta( '_slb_ste_sent_at' );
		$inv_url = (string) $order->get_meta( '_slb_ste_invoice_url' );
		echo '<p class="slb-ste-done">In the ERP: <strong>' . esc_html( $invoice ) . '</strong>' . ( $when ? '<br><span class="description">' . esc_html( $when ) . '</span>' : '' )
			. ( '' !== $inv_url ? '<br><a class="button" href="' . esc_url( $inv_url ) . '" target="_blank" rel="noopener">Print invoice</a>' : '' ) . '</p>';
		foreach ( slb_ste_after_sending( $order ) as $w ) {
			echo '<p class="slb-ste-alert">' . esc_html( $w ) . '</p>';
		}
	} elseif ( '' === $s['erp'] || '' === $s['key'] || ! $s['location_id'] ) {
		echo '<p class="description">Set up first: <a href="' . esc_url( admin_url( 'admin.php?page=slb-send-to-erp' ) ) . '">WooCommerce → Send to ERP</a>.</p>';
	} elseif ( ! in_array( $order->get_status(), (array) $s['statuses'], true ) ) {
		$names = array_map( 'wc_get_order_status_name', (array) $s['statuses'] );
		echo '<p class="description">The button shows on ' . esc_html( implode( ', ', $names ) ) . ' orders.</p>';
	} else {
		$c = slb_ste_consignment( $order );
		echo '<p class="description" style="margin-top:0">' . ( $c ? 'Pathao: ' . esc_html( $c ) : ( slb_ste_pathao_pending( $order ) ? 'Booked with Pathao (bulk): its number is not back yet.' : 'Not booked with Pathao yet.' ) ) . '</p>';
		echo '<button type="button" class="button button-primary slb-ste-open" data-order="' . esc_attr( $order->get_id() ) . '">Send to ERP</button>';
	}
	echo '</div>';
}

add_action(
	'admin_enqueue_scripts',
	function () {
		if ( ! slb_ste_can() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ids    = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$ids[] = wc_get_page_screen_id( 'shop-order' );
		}
		if ( ! $screen || ! in_array( $screen->id, $ids, true ) ) {
			return;
		}
		$base = plugin_dir_url( SLB_STE_FILE ) . 'assets/';
		wp_enqueue_style( 'slb-ste', $base . 'send-to-erp.css', array(), SLB_STE_VERSION );
		wp_enqueue_script( 'slb-ste', $base . 'send-to-erp.js', array( 'jquery' ), SLB_STE_VERSION, true );
		wp_localize_script(
			'slb-ste',
			'SLB_STE',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'slb_ste' ),
				'advance'  => (string) slb_ste_settings()['advance_method'],
				'currency' => html_entity_decode( get_woocommerce_currency_symbol() ),
			)
		);
	}
);

/* ------------------------------------------------------------------ ajax: preview + create */

function slb_ste_ajax_order() {
	check_ajax_referer( 'slb_ste', 'nonce' );
	if ( ! slb_ste_can() ) {
		wp_send_json_error( array( 'msg' => 'Not allowed.' ), 403 );
	}
	$order = wc_get_order( absint( $_POST['order_id'] ?? 0 ) );
	if ( ! $order ) {
		wp_send_json_error( array( 'msg' => 'Order not found.' ), 404 );
	}
	$edit = json_decode( wp_unslash( (string) ( $_POST['edit'] ?? '' ) ), true );

	return array( $order, is_array( $edit ) ? $edit : array() );
}

add_action(
	'wp_ajax_slb_ste_preview',
	function () {
		list( $order, $edit ) = slb_ste_ajax_order();
		$opt                  = slb_ste_options();
		if ( isset( $opt['error'] ) ) {
			wp_send_json_error( array( 'msg' => $opt['error'] ) );
		}
		list( $payload, $info ) = slb_ste_payload( $order, $edit );
		$r                      = slb_ste_call( 'preview', $payload );
		if ( $r['error'] ) {
			wp_send_json_error( array( 'msg' => $r['error'] ) );
		}
		// already in the ERP (typed in by hand, sent from another screen, or created while the answer got lost): remember it
		$ex = $r['json']['existing'] ?? null;
		if ( ! empty( $ex['invoice_no'] ) && '' === (string) $order->get_meta( '_slb_ste_invoice' ) ) {
			slb_ste_mark_sent( $order, (string) $ex['invoice_no'], (int) ( $ex['id'] ?? 0 ), '' );
			$order->add_order_note( 'Already in the ERP as invoice ' . $ex['invoice_no'] . ': not sent again.', false, true );
		}
		$s   = slb_ste_settings();
		$loc = null;
		foreach ( (array) ( $opt['locations'] ?? array() ) as $l ) {
			if ( (int) $l['id'] === (int) $s['location_id'] ) {
				$loc = $l;
			}
		}
		wp_send_json_success(
			array(
				'payload' => $payload,
				'info'    => $info,
				'erp'     => $r['json'],
				'sent'    => (string) $order->get_meta( '_slb_ste_invoice' ),
				'lists'   => array(
					'districts' => array_keys( (array) ( $opt['districts'] ?? array() ) ),
					'division'  => (array) ( $opt['districts'] ?? array() ),
					'methods'   => $loc ? $loc['methods'] : array(),
				),
			)
		);
	}
);

add_action(
	'wp_ajax_slb_ste_create',
	function () {
		list( $order, $edit ) = slb_ste_ajax_order();
		$s                    = slb_ste_settings();
		if ( '' !== (string) $order->get_meta( '_slb_ste_invoice' ) ) {
			wp_send_json_error( array( 'msg' => 'Already sent: ' . $order->get_meta( '_slb_ste_invoice' ) . '.' ) );
		}
		if ( ! in_array( $order->get_status(), (array) $s['statuses'], true ) ) {
			wp_send_json_error( array( 'msg' => 'This order\'s status is not one that may be sent (settings).' ) );
		}
		list( $payload ) = slb_ste_payload( $order, $edit );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // never cut off by PHP while the ERP is still saving
		}
		$r = slb_ste_call( 'create', $payload, 60 );
		$j = $r['json'];
		if ( ! $j && ( ! empty( $r['timeout'] ) || $r['code'] >= 500 ) ) {
			// the ERP may have saved it and only the answer got lost: never guess, ask it (the pop-up checks again)
			wp_send_json_error( array( 'msg' => $r['error'] . ' It may or may not have created the sale. Press "Check again": if it was created, this order shows its invoice; it is never created twice.', 'uncertain' => true ) );
		}
		if ( $j && ! empty( $j['success'] ) ) {
			slb_ste_mark_sent( $order, (string) $j['invoice_no'], (int) $j['transaction_id'], ! empty( $payload['shipping_details'] ) ? (string) $payload['shipping_details'] : '' );
			$order->add_order_note( 'Sent to the ERP: invoice ' . $j['invoice_no'] . ( ! empty( $j['contact'] ) ? ' (' . ( ! empty( $j['new_contact'] ) ? 'new customer ' : 'customer ' ) . $j['contact'] . ')' : '' ) . '.', false, true );
			// 1.3.3: the ERP's printable invoice page, kept on the order for the box's "Print invoice" link
			$url = esc_url_raw( (string) ( $j['invoice_url'] ?? '' ) );
			$url = 0 === strpos( $url, 'https://' ) ? $url : '';
			if ( '' !== $url ) {
				$order->update_meta_data( '_slb_ste_invoice_url', $url );
				$order->save();
			}
			wp_send_json_success( array( 'invoice_no' => $j['invoice_no'], 'invoice_url' => $url, 'msg' => $j['msg'], 'warnings' => $j['warnings'] ?? array() ) );
		}
		// already in the ERP (typed in by hand, or sent from another screen): remember it
		if ( $j && ! empty( $j['existing']['invoice_no'] ) ) {
			slb_ste_mark_sent( $order, (string) $j['existing']['invoice_no'], (int) ( $j['existing']['id'] ?? 0 ), '' );
			$order->add_order_note( 'Already in the ERP as invoice ' . $j['existing']['invoice_no'] . ': not sent again.', false, true );
		}
		wp_send_json_error( array( 'msg' => $r['error'] ? $r['error'] : (string) ( $j['msg'] ?? 'The ERP did not create the sale.' ), 'problems' => $j['problems'] ?? array(), 'existing' => $j['existing'] ?? null ) );
	}
);

function slb_ste_mark_sent( WC_Order $order, $invoice, $transaction_id, $shipping_details ) {
	$order->update_meta_data( '_slb_ste_invoice', $invoice );
	$order->update_meta_data( '_slb_ste_sent_total', wc_format_decimal( $order->get_total(), 2 ) );
	$order->update_meta_data( '_slb_ste_transaction_id', $transaction_id );
	$order->update_meta_data( '_slb_ste_sent_at', current_time( 'j M Y, g:i a' ) );
	if ( '' !== $shipping_details ) {
		$order->update_meta_data( '_slb_ste_shipping_sent', $shipping_details );
	}
	$order->save();
}

/* ------------------------------------------------------------------ after sending: the ERP is not changed by itself */

/** What staff must still do in the ERP for an order already sent. */
function slb_ste_after_sending( WC_Order $order ) {
	$inv = (string) $order->get_meta( '_slb_ste_invoice' );
	$out = array();
	if ( '' === $inv ) {
		return $out;
	}
	if ( in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed' ), true ) ) {
		$out[] = 'This order is ' . wc_get_order_status_name( $order->get_status() ) . ', but ' . $inv . ' is still a sale in the ERP: cancel or return it there.';
	} elseif ( (float) $order->get_total_refunded() > 0 ) {
		$out[] = wc_price( $order->get_total_refunded() ) . ' was refunded here: record the return in the ERP (' . $inv . ').';
	}
	$sent = $order->get_meta( '_slb_ste_sent_total' );
	if ( '' !== (string) $sent && abs( (float) $sent - (float) $order->get_total() ) > 0.01 ) {
		$out[] = 'The order total changed after it was sent (' . wc_format_decimal( $sent, 2 ) . ' → ' . wc_format_decimal( $order->get_total(), 2 ) . '): change ' . $inv . ' in the ERP too.';
	}

	return array_map( 'wp_strip_all_tags', $out );
}

foreach ( array( 'woocommerce_order_status_cancelled', 'woocommerce_order_status_refunded', 'woocommerce_order_status_failed', 'woocommerce_order_partially_refunded' ) as $slb_ste_hook ) {
	add_action(
		$slb_ste_hook,
		function ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order && '' !== (string) $order->get_meta( '_slb_ste_invoice' ) ) {
				foreach ( slb_ste_after_sending( $order ) as $w ) {
					$order->add_order_note( 'ERP: ' . $w, false, false );
				}
			}
		},
		20
	);
}

/* ------------------------------------------------------------------ Pathao booked after sending */

add_action(
	'pathao_after_send_order',
	function ( $result, $payload = null, $order = null ) {
		$id = is_array( $result ) ? (string) ( $result['data']['consignment_id'] ?? '' ) : '';
		if ( $order instanceof WC_Order && '' !== $id ) {
			slb_ste_push_consignment( $order, $id );
		}
	},
	10,
	3
);

// the Pathao plugin also writes the number itself (webhook, bulk): catch that too
foreach ( array( 'added_post_meta', 'updated_post_meta' ) as $slb_ste_hook ) {
	add_action(
		$slb_ste_hook,
		function ( $meta_id, $object_id, $meta_key, $value ) {
			if ( 'ptc_consignment_id' !== $meta_key || ! is_scalar( $value ) ) {
				return;
			}
			$order = wc_get_order( $object_id );
			if ( $order ) {
				slb_ste_push_consignment( $order, (string) $value );
			}
		},
		10,
		4
	);
}

function slb_ste_push_consignment( WC_Order $order, $consignment ) {
	if ( ( defined( 'PTC_EMPTY_FLAG' ) && PTC_EMPTY_FLAG === $consignment ) || ! preg_match( '/^[A-Za-z0-9\-]{5,40}$/', $consignment ) ) {
		return;
	}
	$order = wc_get_order( $order->get_id() ); // fresh: the meta may have changed in this request
	if ( ! $order || '' === (string) $order->get_meta( '_slb_ste_invoice' ) ) {
		return;
	}
	$details = 'Pathao ' . $consignment;
	if ( $order->get_meta( '_slb_ste_shipping_sent' ) === $details ) {
		return;
	}
	$s = slb_ste_settings();
	$r = slb_ste_call(
		'shipping',
		array(
			'location_id'      => (int) $s['location_id'],
			'source'           => (string) $s['source'],
			'order_number'     => (string) $order->get_order_number(),
			'shipping_details' => $details,
			'shipping_status'  => slb_ste_ship_status( $order ),
		),
		10
	);
	if ( ! empty( $r['json']['success'] ) ) {
		$order->update_meta_data( '_slb_ste_shipping_sent', $details );
		$order->delete_meta_data( '_slb_ste_ship_tries' );
		$order->save();
		$order->add_order_note( 'ERP invoice ' . $order->get_meta( '_slb_ste_invoice' ) . ': ' . $details . ', ' . ucfirst( slb_ste_ship_status( $order ) ) . '.', false, true );
		return;
	}
	$why = $r['error'] ? $r['error'] : (string) ( $r['json']['msg'] ?? '' );
	if ( $r['json'] ) {
		// the ERP answered "no" (staff wrote other details, a sale typed in by hand…): nothing to retry
		$order->add_order_note( 'ERP: "' . $details . '" was not added to invoice ' . $order->get_meta( '_slb_ste_invoice' ) . ' (' . $why . ').', false, true );
		return;
	}
	$tries = (int) $order->get_meta( '_slb_ste_ship_tries' ) + 1;
	$order->update_meta_data( '_slb_ste_ship_tries', $tries );
	$order->save();
	if ( $tries < 4 ) {
		wp_schedule_single_event( time() + 600 * $tries, 'slb_ste_retry_shipping', array( $order->get_id(), $consignment ) );
	} else {
		$order->add_order_note( 'ERP: "' . $details . '" could not be added to invoice ' . $order->get_meta( '_slb_ste_invoice' ) . ' after 4 tries (' . $why . '). Add it there by hand.', false, true );
	}
}

add_action(
	'slb_ste_retry_shipping',
	function ( $order_id, $consignment ) {
		$order = wc_get_order( $order_id );
		if ( $order && slb_ste_consignment( $order ) === $consignment ) { // not if it was re-booked since
			slb_ste_push_consignment( $order, $consignment );
		}
	},
	10,
	2
);

/* ------------------------------------------------------------------ settings page */

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'woocommerce', 'Send to ERP', 'Send to ERP', 'manage_woocommerce', 'slb-send-to-erp', 'slb_ste_settings_page' );
	},
	60
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=slb-send-to-erp' ) ) . '">Settings</a>' );

		return $links;
	}
);

add_action(
	'admin_post_slb_ste_save',
	function () {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'slb_ste_save' );
		$s   = slb_ste_settings();
		$in  = wp_unslash( $_POST );
		$erp = esc_url_raw( trim( (string) ( $in['erp'] ?? '' ) ) );
		if ( '' !== $erp && 0 !== strpos( $erp, 'https://' ) ) {
			$erp = '';
		}
		$old_conn          = $s['erp'] . '|' . $s['key'];
		$s['erp']          = rtrim( $erp, '/' );
		$s['key']          = preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $in['key'] ?? '' ) );
		$s['location_id']  = absint( $in['location_id'] ?? 0 );
		$s['source']       = sanitize_text_field( (string) ( $in['source'] ?? '' ) );
		$s['online_method']  = sanitize_key( (string) ( $in['online_method'] ?? '' ) );
		$s['advance_method'] = sanitize_key( (string) ( $in['advance_method'] ?? '' ) );
		$s['cod_gateways'] = array_values( array_map( 'sanitize_key', (array) ( $in['cod_gateways'] ?? array() ) ) );
		$s['statuses']     = array_values( array_filter( array_map( 'sanitize_key', (array) ( $in['statuses'] ?? array() ) ) ) );
		if ( ! $s['statuses'] ) {
			$s['statuses'] = array( 'processing' );
		}
		$statuses_ok       = array_map( function ( $k ) { return substr( $k, 3 ); }, array_keys( wc_get_order_statuses() ) );
		$s['st_picked']    = in_array( (string) ( $in['st_picked'] ?? '' ), $statuses_ok, true ) ? (string) $in['st_picked'] : '';
		$s['st_delivered'] = in_array( (string) ( $in['st_delivered'] ?? '' ), $statuses_ok, true ) ? (string) $in['st_delivered'] : '';
		$s['ast_on']       = empty( $in['ast_on'] ) ? 0 : 1;
		$s['ast_provider'] = sanitize_key( (string) ( $in['ast_provider'] ?? 'cp-pathao-courier' ) );
		$fmt               = sanitize_text_field( (string) ( $in['ast_format'] ?? '' ) );
		$s['ast_format']   = false !== strpos( $fmt, '{consignment}' ) ? $fmt : '{consignment}';
		if ( ! empty( $in['pathao_new_secret'] ) ) {
			$s['pathao_secret'] = wp_generate_password( 32, false, false );
		}
		$tpl                = sanitize_text_field( (string) ( $in['note_template'] ?? '' ) );
		$s['note_template'] = false !== strpos( $tpl, '{codes}' ) ? $tpl : 'Coupon(s): {codes}';
		update_option( 'slb_ste_settings', $s, false );
		$opt = slb_ste_options( true );
		$msg = isset( $opt['error'] ) ? 'error:' . $opt['error'] : ( $old_conn !== $s['erp'] . '|' . $s['key'] ? 'connected' : 'saved' );
		set_transient( 'slb_ste_notice_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=slb-send-to-erp' ) );
		exit;
	}
);

function slb_ste_settings_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$s      = slb_ste_settings();
	$opt    = ( '' !== $s['erp'] && '' !== $s['key'] ) ? slb_ste_options( isset( $_GET['refresh'] ) ) : array( 'error' => '' );
	$ok     = ! isset( $opt['error'] );
	$notice = get_transient( 'slb_ste_notice_' . get_current_user_id() );
	delete_transient( 'slb_ste_notice_' . get_current_user_id() );
	$loc = null;
	foreach ( $ok ? (array) $opt['locations'] : array() as $l ) {
		if ( (int) $l['id'] === (int) $s['location_id'] ) {
			$loc = $l;
		}
	}
	$gateways = function_exists( 'WC' ) && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
	?>
	<div class="wrap">
		<h1>Send to ERP</h1>
		<?php if ( $notice ) : ?>
			<div class="notice <?php echo 0 === strpos( $notice, 'error:' ) ? 'notice-error' : 'notice-success'; ?> is-dismissible"><p>
				<?php echo esc_html( 0 === strpos( $notice, 'error:' ) ? 'Saved, but: ' . substr( $notice, 6 ) : ( 'connected' === $notice ? 'Saved. The ERP answered: connected.' : 'Saved.' ) ); ?>
			</p></div>
		<?php endif; ?>
		<p>Orders get a <strong>Send to ERP</strong> button (in the "Smart Living ERP" box). It checks the order with the ERP, you correct anything in the pop-up, and it creates the sale there.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="slb_ste_save">
			<?php wp_nonce_field( 'slb_ste_save' ); ?>
			<h2 class="title">Connection</h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="slb-ste-erp">ERP address</label></th>
					<td><input type="url" id="slb-ste-erp" name="erp" class="regular-text" value="<?php echo esc_attr( $s['erp'] ); ?>" placeholder="https://…" autocomplete="off"></td></tr>
				<tr><th scope="row"><label for="slb-ste-key">Key</label></th>
					<td><input type="password" id="slb-ste-key" name="key" class="regular-text" value="<?php echo esc_attr( $s['key'] ); ?>" autocomplete="off">
						<p class="description">From the ERP: Settings &rsaquo; Website orders.</p></td></tr>
				<tr><th scope="row">Status</th>
					<td><?php
					if ( '' === $s['erp'] || '' === $s['key'] ) {
						echo '<span class="description">Fill in both and save.</span>';
					} elseif ( $ok ) {
						echo '<span style="color:#008a20;font-weight:600">Connected</span>' . ( empty( $opt['user_set'] ) ? ' <span style="color:#b32d2e">— in the ERP, choose who website sales are recorded as (Settings › Website orders).</span>' : '' );
						echo ' &nbsp;<a href="' . esc_url( admin_url( 'admin.php?page=slb-send-to-erp&refresh=1' ) ) . '">Reload the ERP\'s lists</a>';
					} else {
						echo '<span style="color:#b32d2e">' . esc_html( $opt['error'] ) . '</span>';
					}
					?></td></tr>
			</table>
			<?php if ( $ok ) : ?>
			<h2 class="title">The sale in the ERP</h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="slb-ste-loc">Business location</label></th>
					<td><select id="slb-ste-loc" name="location_id">
						<option value="0">Please select</option>
						<?php foreach ( (array) $opt['locations'] as $l ) : ?>
							<option value="<?php echo esc_attr( $l['id'] ); ?>" <?php selected( (int) $s['location_id'], (int) $l['id'] ); ?>><?php echo esc_html( $l['name'] ); ?></option>
						<?php endforeach; ?>
					</select><p class="description">The sales of this website. Save after changing it to see that location's payment methods.</p></td></tr>
				<tr><th scope="row"><label for="slb-ste-src">Order source</label></th>
					<td><select id="slb-ste-src" name="source">
						<?php foreach ( (array) $opt['sources'] as $src ) : ?>
							<option value="<?php echo esc_attr( $src ); ?>" <?php selected( $s['source'], $src ); ?>><?php echo esc_html( $src ); ?></option>
						<?php endforeach; ?>
					</select><p class="description">From the ERP's Settings &rsaquo; Order sources. The order number goes in "Order Number".</p></td></tr>
				<?php if ( $loc ) : ?>
				<tr><th scope="row"><label for="slb-ste-om">Paid online: payment method</label></th>
					<td><select id="slb-ste-om" name="online_method">
						<option value="">Please select</option>
						<?php foreach ( $loc['methods'] as $m ) : ?>
							<option value="<?php echo esc_attr( $m['key'] ); ?>" <?php selected( $s['online_method'], $m['key'] ); ?>><?php echo esc_html( $m['label'] ); ?></option>
						<?php endforeach; ?>
					</select><p class="description">The full amount, dated when the customer paid, with the bank's transaction number.</p></td></tr>
				<tr><th scope="row"><label for="slb-ste-am">Advance taken: payment method</label></th>
					<td><select id="slb-ste-am" name="advance_method">
						<?php foreach ( $loc['methods'] as $m ) : ?>
							<option value="<?php echo esc_attr( $m['key'] ); ?>" <?php selected( $s['advance_method'], $m['key'] ); ?>><?php echo esc_html( $m['label'] ); ?></option>
						<?php endforeach; ?>
					</select><p class="description">Cash on delivery is sent with nothing paid. If you took an advance, type it in the pop-up; it is recorded with this method (you can change it there).</p></td></tr>
				<?php endif; ?>
				<tr><th scope="row">Cash on delivery</th>
					<td><?php foreach ( $gateways as $id => $g ) : ?>
						<label style="display:block"><input type="checkbox" name="cod_gateways[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, (array) $s['cod_gateways'], true ) ); ?>> <?php echo esc_html( $g->get_title() ? $g->get_title() : $id ); ?> <code><?php echo esc_html( $id ); ?></code></label>
					<?php endforeach; ?>
					<p class="description">Ticked = nothing paid yet. Every other method counts as paid online once WooCommerce has a payment date.</p></td></tr>
				<tr><th scope="row">Orders that get the button</th>
					<td><?php foreach ( wc_get_order_statuses() as $key => $name ) : $k = substr( $key, 3 ); ?>
						<label style="display:inline-block;margin-right:14px"><input type="checkbox" name="statuses[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, (array) $s['statuses'], true ) ); ?>> <?php echo esc_html( $name ); ?></label>
					<?php endforeach; ?></td></tr>
				<tr><th scope="row"><label for="slb-ste-note">Coupon in the sell note</label></th>
					<td><input type="text" id="slb-ste-note" name="note_template" class="regular-text" value="<?php echo esc_attr( $s['note_template'] ); ?>">
						<p class="description"><code>{codes}</code> = the coupon code(s). The discount itself goes on the product line, as you enter it by hand.</p></td></tr>
			</table>
			<?php else : ?>
				<input type="hidden" name="location_id" value="<?php echo esc_attr( $s['location_id'] ); ?>">
				<input type="hidden" name="source" value="<?php echo esc_attr( $s['source'] ); ?>">
				<input type="hidden" name="online_method" value="<?php echo esc_attr( $s['online_method'] ); ?>">
				<input type="hidden" name="advance_method" value="<?php echo esc_attr( $s['advance_method'] ); ?>">
				<input type="hidden" name="note_template" value="<?php echo esc_attr( $s['note_template'] ); ?>">
				<?php foreach ( (array) $s['cod_gateways'] as $g ) : ?><input type="hidden" name="cod_gateways[]" value="<?php echo esc_attr( $g ); ?>"><?php endforeach; ?>
				<?php foreach ( (array) $s['statuses'] as $g ) : ?><input type="hidden" name="statuses[]" value="<?php echo esc_attr( $g ); ?>"><?php endforeach; ?>
			<?php endif; ?>
			<?php slb_ste_pathao_settings_section( $s ); ?>
			<?php submit_button( 'Save' ); ?>
		</form>
	</div>
	<?php
}

register_uninstall_hook( __FILE__, 'slb_ste_uninstall' );

function slb_ste_uninstall() {
	delete_option( 'slb_ste_settings' );
	delete_transient( 'slb_ste_options' );
	delete_option( 'slb_ste_pathao_queue' );
	delete_option( 'slb_ste_pathao_status' );
	global $wpdb;
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'slb_ste_pq_' ) . '%' ) );
}

/* ------------------------------------------------------------------ 1.2.0 Pathao: what was collected */

const SLB_STE_PATHAO_EVENTS = array( 'order.delivered', 'order.partial-delivery' );

/** 1.4.0: status messages the ERP also gets (Packed -> Shipped at pick-up; returns etc. -> the ERP bell). */
const SLB_STE_PATHAO_STATUS_EVENTS = array( 'order.picked', 'order.in-transit', 'order.at-the-sorting-hub', 'order.received-at-last-mile-hub', 'order.assigned-for-delivery',
	'order.returned', 'order.paid-return', 'order.delivery-failed', 'order.exchanged' );

/** 1.4.0: the ERP sale is Packed when booked, Shipped only once Pathao has the parcel (the official plugin's last status). */
function slb_ste_ship_status( WC_Order $order ) {
	$st = strtolower( preg_replace( '/[^a-z]/i', '', (string) get_post_meta( $order->get_id(), 'ptc_status', true ) ) );
	if ( '' === $st ) {
		$st = strtolower( preg_replace( '/[^a-z]/i', '', (string) $order->get_meta( 'ptc_status' ) ) );
	}

	return in_array( $st, array( 'picked', 'intransit', 'atthesortinghub', 'receivedatlastmilehub', 'assignedfordelivery', 'delivered', 'paymentinvoice', 'partialdelivery' ), true ) ? 'shipped' : 'packed';
}

/** This site's own webhook secret (made once, shown on the settings page). */
function slb_ste_pathao_secret() {
	$s = slb_ste_settings();
	if ( '' === (string) $s['pathao_secret'] ) {
		$s['pathao_secret'] = wp_generate_password( 32, false, false );
		update_option( 'slb_ste_settings', $s, false );
	}

	return (string) $s['pathao_secret'];
}

/** The official Pathao plugin's webhook secret, when that plugin is set up here. */
function slb_ste_pathao_official_secret() {
	$o = get_option( 'pt_hms_settings', array() );

	return is_array( $o ) ? (string) ( $o['webhook_secret'] ?? '' ) : '';
}

/** Pathao signs each message with the secret typed in its panel (header X-Pathao-Signature). */
function slb_ste_pathao_signed( WP_REST_Request $request, array $secrets ) {
	$sig = (string) $request->get_header( 'X-Pathao-Signature' );
	if ( '' === $sig && isset( $_SERVER['HTTP_X_PATHAO_SIGNATURE'] ) ) {
		$sig = (string) $_SERVER['HTTP_X_PATHAO_SIGNATURE'];
	}
	foreach ( $secrets as $secret ) {
		if ( '' !== $secret && '' !== $sig && hash_equals( $secret, $sig ) ) {
			return true;
		}
	}

	return false;
}

/** Keep a Delivered / Partial delivery message for the ERP (the newest per parcel), then try to pass it on. */
function slb_ste_pathao_capture( $data ) {
	$data  = is_array( $data ) ? $data : array();
	$event = strtolower( (string) ( $data['event'] ?? '' ) );
	$cid   = strtoupper( trim( (string) ( $data['consignment_id'] ?? '' ) ) );
	if ( preg_match( '/^[A-Z0-9]{8,30}$/', $cid ) ) {
		$st         = slb_ste_pathao_status();
		$st['last'] = current_time( 'mysql' ) . ' — ' . sanitize_text_field( $event ) . ' ' . $cid;   // any message: proof the line works
		update_option( 'slb_ste_pathao_status', $st, false );
		slb_ste_pathao_order_status( $event, $cid, $data );   // 1.3.0: never allowed to stop the ERP part
	}
	if ( preg_match( '/^[A-Z0-9]{8,30}$/', $cid ) && in_array( $event, SLB_STE_PATHAO_STATUS_EVENTS, true ) ) {
		// 1.4.0: the ERP's shipping status / bell; its own row per parcel AND event (never overwrites the Delivered one)
		update_option(
			SLB_STE_PQ . $cid . '_' . preg_replace( '/[^a-z]/', '', $event ),
			array( 'consignment_id' => $cid, 'event' => $event, 'updated_at' => sanitize_text_field( (string) ( $data['updated_at'] ?? '' ) ) ),
			false
		);
		add_action( 'shutdown', 'slb_ste_pathao_flush_late', 1 );

		return true;
	}
	if ( ! in_array( $event, SLB_STE_PATHAO_EVENTS, true ) || ! preg_match( '/^[A-Z0-9]{8,30}$/', $cid ) || ! isset( $data['collected_amount'] ) || ! is_numeric( $data['collected_amount'] ) ) {
		return false;   // other events: only the order status above, nothing for the ERP
	}
	// one row per parcel (never one shared list: two messages at the same moment would overwrite each other)
	update_option(
		SLB_STE_PQ . $cid,
		array(
			'consignment_id'    => $cid,
			'collected_amount'  => (float) $data['collected_amount'],
			'event'             => $event,
			'updated_at'        => sanitize_text_field( (string) ( $data['updated_at'] ?? '' ) ),
			'merchant_order_id' => sanitize_text_field( (string) ( $data['merchant_order_id'] ?? '' ) ),
		),
		false
	);
	$st             = slb_ste_pathao_status();
	$st['received'] = current_time( 'mysql' );
	update_option( 'slb_ste_pathao_status', $st, false );
	// pass it on after Pathao has its answer (Pathao is never kept waiting for the ERP)
	add_action( 'shutdown', 'slb_ste_pathao_flush_late', 1 );

	return true;
}

const SLB_STE_PQ = 'slb_ste_pq_';

/** What waits for the ERP: [consignment => message], oldest first. Also moves a 1.2.x/1.3.0 list over. */
function slb_ste_pathao_waiting( $limit = 0 ) {
	global $wpdb;
	$old = get_option( 'slb_ste_pathao_queue', null );
	if ( is_array( $old ) ) {
		foreach ( $old as $cid => $e ) {
			if ( is_array( $e ) && preg_match( '/^[A-Z0-9]{8,30}$/', (string) $cid ) && false === get_option( SLB_STE_PQ . $cid ) ) {
				update_option( SLB_STE_PQ . $cid, $e, false );
			}
		}
		delete_option( 'slb_ste_pathao_queue' );
	}
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id" . ( $limit ? ' LIMIT ' . (int) $limit : '' ), $wpdb->esc_like( SLB_STE_PQ ) . '%' ) );
	$out   = array();
	foreach ( $names as $n ) {
		wp_cache_delete( $n, 'options' );
		$e = get_option( $n );
		if ( is_array( $e ) ) {
			$out[ substr( $n, strlen( SLB_STE_PQ ) ) ] = $e;
		}
	}

	return $out;
}

function slb_ste_pathao_waiting_count() {
	global $wpdb;

	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( SLB_STE_PQ ) . '%' ) );
}

function slb_ste_pathao_flush_late() {
	// answer Pathao first, then talk to the ERP (PHP-FPM / LiteSpeed; elsewhere the call simply waits)
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		fastcgi_finish_request();
	} elseif ( function_exists( 'litespeed_finish_request' ) ) {
		litespeed_finish_request();
	}
	slb_ste_pathao_flush();
}

function slb_ste_pathao_status() {
	$st = get_option( 'slb_ste_pathao_status', array() );

	return wp_parse_args( is_array( $st ) ? $st : array(), array( 'received' => '', 'sent' => '', 'error' => '', 'error_at' => '', 'via_official' => 0, 'last' => '' ) );
}

/** Send what is waiting to the ERP. Only what the ERP confirmed leaves the queue. */
function slb_ste_pathao_flush() {
	if ( get_transient( 'slb_ste_pathao_flushing' ) ) {
		return;
	}
	$batch = slb_ste_pathao_waiting( 100 );
	if ( ! $batch ) {
		return;
	}
	set_transient( 'slb_ste_pathao_flushing', 1, 60 );
	$r  = slb_ste_call( 'pathao-collected', array( 'events' => array_values( $batch ) ), 20 );
	$st = slb_ste_pathao_status();
	if ( '' === $r['error'] && ! empty( $r['json']['success'] ) && empty( $r['json']['error'] ) ) {
		foreach ( $batch as $cid => $e ) {
			// a newer message for the same parcel that came in meanwhile stays for the next round
			wp_cache_delete( SLB_STE_PQ . $cid, 'options' );
			if ( get_option( SLB_STE_PQ . $cid ) == $e ) {
				delete_option( SLB_STE_PQ . $cid );
			}
		}
		$st['sent']  = current_time( 'mysql' );
		$st['error'] = '';
	} else {
		$st['error']    = $r['error'] ? $r['error'] : (string) ( $r['json']['error'] ?? 'The ERP did not confirm.' );
		$st['error_at'] = current_time( 'mysql' );
	}
	update_option( 'slb_ste_pathao_status', $st, false );
	delete_transient( 'slb_ste_pathao_flushing' );
}

// retry every hour whatever is still waiting (the ERP was down, the install not done yet...)
add_action( 'slb_ste_pathao_retry', 'slb_ste_pathao_flush' );
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'slb_ste_pathao_retry' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'slb_ste_pathao_retry' );
		}
	}
);
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'slb_ste_pathao_retry' );
	}
);

// (a) beside the official Pathao plugin: read its messages first, then let it do its own work unchanged
add_filter(
	'rest_pre_dispatch',
	function ( $result, $server, $request ) {
		if ( $request instanceof WP_REST_Request && 'POST' === $request->get_method() && '/ptc/v1/webhook' === untrailingslashit( $request->get_route() )
			&& slb_ste_pathao_signed( $request, array( slb_ste_pathao_official_secret(), (string) slb_ste_settings()['pathao_secret'] ) ) ) {
			slb_ste_pathao_capture( $request->get_json_params() );
			$st = slb_ste_pathao_status();
			if ( empty( $st['via_official'] ) ) {
				$st['via_official'] = 1;
				update_option( 'slb_ste_pathao_status', $st, false );
			}
		}

		return $result;   // never changes what the official plugin does
	},
	10,
	3
);

// (b) this plugin's own address, for a site without the official plugin's webhook (Kohthai, Breo)
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'slb-ste/v1',
			'/pathao',
			array(
				'methods'             => 'POST',
				'permission_callback' => function ( $request ) {
					return slb_ste_pathao_signed( $request, array( slb_ste_pathao_secret() ) );
				},
				'callback'            => function ( WP_REST_Request $request ) {
					$data = $request->get_json_params();
					if ( 'webhook_integration' === ( $data['event'] ?? '' ) ) {
						// Pathao's check when the webhook is saved in its panel: it expects 202 and this header
						$res = new WP_REST_Response( array( 'status' => 202, 'message' => 'Successfully accepted webhook_integration' ), 202 );
					} else {
						slb_ste_pathao_capture( $data );
						if ( function_exists( 'ptc_webhook_handler' ) ) {
							// the official Pathao plugin is here too: it gets the same message, so its order statuses
							// and bulk-booking numbers keep updating exactly as when Pathao called it directly
							return ptc_webhook_handler( $request );
						}
						$res = new WP_REST_Response( array( 'status' => 202, 'message' => 'Received' ), 202 );
					}
					$res->header( 'X-Pathao-Merchant-Webhook-Integration-Secret', 'f3992ecc-59da-4cbe-a049-a13da2018d51' );

					return $res;
				},
			)
		);
	}
);

/* ------------------------------------------------------------------ 1.3.0 order status from Pathao's messages */

/** The order that carries this consignment number: the official plugin's own number, or the tracking number typed in Shipment Tracking. */
function slb_ste_pathao_find_order( $cid ) {
	$ids = wc_get_orders( array( 'limit' => 3, 'return' => 'ids', 'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ), 'meta_key' => 'ptc_consignment_id', 'meta_value' => $cid ) );
	if ( ! $ids ) {
		$ids = wc_get_orders( array( 'limit' => 3, 'return' => 'ids', 'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ),
			'meta_query' => array( array( 'key' => '_wc_shipment_tracking_items', 'value' => $cid, 'compare' => 'LIKE' ) ) ) );
		// LIKE is only a first sieve: the number must really be one of the order's tracking numbers
		$ids = array_values( array_filter( $ids, function ( $id ) use ( $cid ) { return in_array( $cid, slb_ste_pathao_order_numbers( wc_get_order( $id ) ), true ); } ) );
	}

	return 1 === count( $ids ) ? wc_get_order( $ids[0] ) : null;   // none, or more than one: nothing is touched
}

/** Every Pathao consignment number on an order (official plugin + Shipment Tracking, "DA…&phone=…" read as "DA…"). */
function slb_ste_pathao_order_numbers( $order ) {
	if ( ! $order ) {
		return array();
	}
	$out = array();
	$c   = strtoupper( trim( (string) $order->get_meta( 'ptc_consignment_id' ) ) );
	if ( preg_match( '/^[A-Z0-9]{8,30}$/', $c ) ) {
		$out[] = $c;
	}

	return array_values( array_unique( array_merge( $out, slb_ste_pathao_tracking_numbers( $order ) ) ) );
}

/** The numbers typed in Shipment Tracking (AST) only. The meta is '' on an order without tracking. */
function slb_ste_pathao_tracking_numbers( $order ) {
	$items = $order ? $order->get_meta( '_wc_shipment_tracking_items' ) : array();
	$own   = (string) slb_ste_settings()['ast_provider'];
	$out   = array();
	foreach ( is_array( $items ) ? $items : array() as $t ) {
		$p = is_array( $t ) ? strtolower( (string) ( $t['tracking_provider'] ?? '' ) . ' ' . (string) ( $t['custom_tracking_provider'] ?? '' ) ) : '';
		if ( false === strpos( $p, 'pathao' ) && ( '' === $own || false === strpos( $p, $own ) ) ) {
			continue;   // another courier's number: not Pathao's to deliver
		}
		$n = is_array( $t ) ? strtoupper( trim( (string) strtok( (string) ( $t['tracking_number'] ?? '' ), '&? ' ) ) ) : '';
		if ( preg_match( '/^[A-Z0-9]{8,30}$/', $n ) ) {
			$out[] = $n;
		}
	}

	return $out;
}

function slb_ste_pathao_order_status( $event, $cid, $data ) {
	try {
		$s     = slb_ste_settings();
		$notes = array( 'order.returned' => 'returned', 'order.delivery-failed' => 'delivery failed', 'order.partial-delivery' => 'partial delivery', 'order.paid-return' => 'paid return', 'order.exchanged' => 'exchange', 'order.on-hold' => 'on hold at Pathao', 'order.pickup-cancelled' => 'pickup cancelled' );
		if ( ! in_array( $event, array( 'order.picked', 'order.delivered' ), true ) && ! isset( $notes[ $event ] ) ) {
			return;
		}
		$order = slb_ste_pathao_find_order( $cid );
		if ( ! $order ) {
			return;   // a parcel with no website order (an ERP / dealer parcel), or not linked yet
		}
		$now  = $order->get_status();
		$done = array( 'cancelled', 'refunded', 'failed', 'trash' );
		if ( isset( $notes[ $event ] ) ) {
			$seen = (array) $order->get_meta( '_slb_ste_pathao_noted' );
			if ( in_array( $event, array( 'order.pickup-cancelled', 'order.returned', 'order.paid-return' ), true ) ) {
				// that parcel will never be delivered: it must not hold back the order's other (re-sent) parcel
				$gone = array_unique( array_merge( (array) $order->get_meta( '_slb_ste_pathao_dropped' ), array( $cid ) ) );
				$order->update_meta_data( '_slb_ste_pathao_dropped', array_values( $gone ) );
				$order->save();
			}
			if ( ! in_array( $cid . '|' . $event, $seen, true ) ) {   // once per parcel and event (Pathao may repeat)
				$order->add_order_note( 'Pathao: ' . $cid . ' ' . $notes[ $event ] . '. Check it: the status was not changed.' );
				$seen[] = $cid . '|' . $event;
				$order->update_meta_data( '_slb_ste_pathao_noted', $seen );
				$order->save();
			}
			return;
		}
		if ( 'order.picked' === $event ) {
			$to = (string) $s['st_picked'];
			if ( ! empty( $s['ast_on'] ) && function_exists( 'ast_insert_tracking_number' ) && ! in_array( $cid, slb_ste_pathao_tracking_numbers( $order ), true ) && ! in_array( $now, $done, true ) ) {
				$phone = preg_replace( '/\D/', '', (string) $order->get_billing_phone() );
				$phone = preg_match( '/(?:88)?(01[3-9]\d{8})$/', $phone, $m ) ? $m[1] : $phone;
				$num   = strtr( (string) $s['ast_format'], array( '{consignment}' => $cid, '{phone}' => $phone, '{order}' => $order->get_order_number() ) );
				if ( '' === $phone ) {
					$num = preg_replace( '/[&?]phone=(?=&|$)/', '', $num );   // no "DA…&phone=" with nothing after it
				}
				// added BEFORE the status changes, so the shipping email / SMS already carries it
				ast_insert_tracking_number( $order->get_id(), $num, (string) $s['ast_provider'], null, 0 );   // ship date: today (AST's own default)
				$order = wc_get_order( $order->get_id() );
			}
			if ( '' !== $to && in_array( $now, array( 'pending', 'processing', 'on-hold' ), true ) && $now !== $to ) {
				$order->update_status( $to, 'Pathao picked up ' . $cid . ' (message from Pathao).' );
			}
			return;
		}
		// delivered: once EVERY Pathao parcel of the order is delivered
		$to        = (string) $s['st_delivered'];
		$delivered = array_unique( array_merge( (array) $order->get_meta( '_slb_ste_pathao_delivered' ), array( $cid ) ) );
		$order->update_meta_data( '_slb_ste_pathao_delivered', array_values( $delivered ) );
		$order->save();
		$left = array_diff( slb_ste_pathao_order_numbers( $order ), $delivered, (array) $order->get_meta( '_slb_ste_pathao_dropped' ) );
		if ( '' === $to || $now === $to || in_array( $now, $done, true ) ) {
			return;
		}
		if ( $left ) {
			$order->add_order_note( 'Pathao delivered ' . $cid . '; still on the way: ' . implode( ', ', $left ) . '.' );
			return;
		}
		$order->update_status( $to, 'Pathao delivered ' . $cid . ' (message from Pathao).' );
	} catch ( \Throwable $e ) {
		error_log( 'slb-send-to-erp: Pathao status for ' . $cid . ': ' . $e->getMessage() );
	}
}

/** Settings page: how Pathao's messages reach this site, and what happened last. */
function slb_ste_pathao_settings_section( $s ) {
	// "already set up" only once a signed Pathao message has really come in through the official plugin's address
	$official = function_exists( 'ptc_webhook_handler' ) && '' !== slb_ste_pathao_official_secret() && ! empty( slb_ste_pathao_status()['via_official'] );
	$st       = slb_ste_pathao_status();
	$waiting  = slb_ste_pathao_waiting_count();
	?>
	<h2 class="title">Pathao: what was collected</h2>
	<p>Pathao's nightly check in the ERP cannot see how much cash Pathao took (a dealer's credit parcel looks the same as a paid one). Pathao's <strong>Delivered</strong> message says it, so this site passes it on to the ERP, for every parcel of this Pathao account.</p>
	<table class="form-table" role="presentation">
		<tr><th scope="row">How it reaches this site</th>
			<td><?php if ( $official ) : ?>
				<p>The official Pathao plugin here already receives Pathao's messages: <strong>nothing to set up</strong>. Each Delivered message is passed on to the ERP; the Pathao plugin works as before.</p>
			<?php else : ?>
				<p>In the Pathao merchant panel of this shop's account: <strong>Developer API › Webhook Integration</strong>, enter</p>
				<p>Callback URL: <code><?php echo esc_html( rest_url( 'slb-ste/v1/pathao' ) ); ?></code><br>
				Secret: <code><?php echo esc_html( slb_ste_pathao_secret() ); ?></code></p>
				<p>tick <strong>Delivered</strong> and <strong>Partial Delivery</strong> (on a site with the official Pathao plugin: tick all, as before), then <strong>Update Webhook</strong>.</p>
				<?php if ( function_exists( 'ptc_webhook_handler' ) ) : ?><p class="description">The official Pathao plugin is installed: every message is handed on to it too, so its order statuses keep updating as before.</p><?php endif; ?>
				<label><input type="checkbox" name="pathao_new_secret" value="1"> Make a new secret (then type it into Pathao again)</label>
			<?php endif; ?></td></tr>
		<tr><th scope="row">Order status from Pathao</th>
			<td><?php $st_opts = wc_get_order_statuses(); ?>
				<p><label>When Pathao <strong>picks up</strong> the parcel: <select name="st_picked"><option value="">Don't change</option>
					<?php foreach ( $st_opts as $k => $n ) : $k = substr( $k, 3 ); ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['st_picked'], $k ); ?>><?php echo esc_html( $n ); ?></option><?php endforeach; ?></select></label></p>
				<p><label>When Pathao <strong>delivers</strong> it: <select name="st_delivered"><option value="">Don't change</option>
					<?php foreach ( $st_opts as $k => $n ) : $k = substr( $k, 3 ); ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['st_delivered'], $k ); ?>><?php echo esc_html( $n ); ?></option><?php endforeach; ?></select></label></p>
				<?php if ( function_exists( 'ast_insert_tracking_number' ) ) : ?>
					<p><label><input type="checkbox" name="ast_on" value="1" <?php checked( ! empty( $s['ast_on'] ) ); ?>> On pick-up, add the Pathao number to <strong>Shipment Tracking</strong> (when it is not there yet)</label><br>
					provider <input type="text" name="ast_provider" value="<?php echo esc_attr( $s['ast_provider'] ); ?>" class="regular-text" style="width:200px">
					number <input type="text" name="ast_format" value="<?php echo esc_attr( $s['ast_format'] ); ?>" class="regular-text" style="width:260px">
					<span class="description"><code>{consignment}</code> <code>{phone}</code> (customer's mobile) <code>{order}</code></span></p>
				<?php else : ?>
					<input type="hidden" name="ast_on" value="<?php echo (int) $s['ast_on']; ?>"><input type="hidden" name="ast_provider" value="<?php echo esc_attr( $s['ast_provider'] ); ?>"><input type="hidden" name="ast_format" value="<?php echo esc_attr( $s['ast_format'] ); ?>">
				<?php endif; ?>
				<p class="description">Only the order that carries that Pathao number (the Pathao plugin's own number, or the tracking number typed in Shipment Tracking). Only forwards: never back, never a cancelled / refunded / failed order. An order with two parcels becomes delivered when both are. Returned, failed or partial delivery: an order note only, a person decides. The emails / SMS your site sends on a status change go out as when you change it by hand.</p></td></tr>
		<tr><th scope="row">Last</th>
			<td>Any message from Pathao: <?php echo esc_html( $st['last'] ? $st['last'] : 'none yet' ); ?><br>
				"Delivered" message: <?php echo esc_html( $st['received'] ? $st['received'] : 'none yet' ); ?><br>
				Passed to the ERP: <?php echo esc_html( $st['sent'] ? $st['sent'] : 'none yet' ); ?><?php echo $waiting ? ' &nbsp;<strong>' . (int) $waiting . ' waiting</strong> (retried every hour)' : ''; ?>
				<?php if ( $st['error'] ) : ?><br><span style="color:#b32d2e"><?php echo esc_html( $st['error_at'] . ': ' . $st['error'] ); ?></span><?php endif; ?></td></tr>
	</table>
	<?php
}

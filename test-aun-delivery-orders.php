<?php
/**
 * AUN Smart Delivery 20.4.0 — what is SAVED on an order and repeated in its e-mails.
 *
 * Run:  cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file tests/test-aun-delivery-orders.php --skip-themes
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
function section( $t ) { echo "\n$t\n"; }
if ( ! class_exists( 'AUN_Smart_Delivery' ) || ! method_exists( 'AUN_Smart_Delivery', 'save_backorder_note_to_line_item' ) ) { echo "smart delivery 20.4.0 not active\n"; exit( 1 ); }

// The plugin's own (single) instance: building a second one would register every hook twice.
global $wp_filter;
$sd = null;
foreach ( $wp_filter['woocommerce_email_after_order_table']->callbacks as $prio ) { foreach ( $prio as $cb ) { if ( is_array( $cb['function'] ) && $cb['function'][0] instanceof AUN_Smart_Delivery ) { $sd = $cb['function'][0]; } } }
$calc = new ReflectionMethod( 'AUN_Smart_Delivery', 'calculate_estimate_text' ); $calc->setAccessible( true );
$old_rules = get_option( 'aun_delivery_rules', null );
update_option( 'aun_delivery_rules', array( 'holidays' => array() ) );
$rc = new ReflectionProperty( 'AUN_Smart_Delivery', 'rules_cache' ); $rc->setAccessible( true ); $rc->setValue( $sd, null );

section( 'The estimate saved on an order names the date' );
$rule  = array( 'min_days' => 0, 'max_days' => 0, 'cutoff' => '23:59' );
$today = new DateTime( 'now', wp_timezone() );
$shop  = trim( wp_strip_all_tags( $calc->invoke( $sd, $rule ) ) );
$range = null;
$order_text = trim( wp_strip_all_tags( $calc->invokeArgs( $sd, array( $rule, true, &$range ) ) ) );
if ( '5' === $today->format( 'w' ) ) {
	ok( true, '(today is a Friday, the shop is closed: no same-day case to test today)' );
} else {
	ok( 0 === strpos( $shop, 'Today (if you order before' ), 'while shopping, same-day still reads: "' . $shop . '"' );
	ok( false === strpos( $order_text, 'Today' ) && false === strpos( $order_text, 'order before' ) && false !== strpos( $order_text, wp_date( 'F j', $today->getTimestamp() ) ), 'on the ORDER it is written as a date: "' . $order_text . '"' );
	ok( is_array( $range ) && $range['from'] === $today->format( 'Y-m-d' ) && $range['to'] === $range['from'], 'and the dates are kept on the order (' . wp_json_encode( $range ) . ')' );
}
$r2 = null;
$t2 = trim( wp_strip_all_tags( $calc->invokeArgs( $sd, array( array( 'min_days' => 2, 'max_days' => 4, 'cutoff' => '' ), true, &$r2 ) ) ) );
ok( 0 === strpos( $t2, 'between ' ) && $r2['from'] < $r2['to'], 'a 2 to 4 day rule: "' . $t2 . '"' );

section( 'Order e-mails and the order page' );
$product = new WC_Product_Simple(); $product->set_name( 'Bench Projector' ); $product->set_regular_price( '100' ); $product->set_stock_status( 'instock' ); $pid = $product->save();
$order = wc_create_order();
$line  = new WC_Order_Item_Product(); $line->set_product( wc_get_product( $pid ) ); $line->set_quantity( 1 ); $order->add_item( $line );
$ship  = new WC_Order_Item_Shipping(); $ship->set_method_title( 'Home delivery' ); $ship->set_method_id( 'flat_rate' );
$ship->add_meta_data( '_aun_delivery_estimate', 'Get it <strong>Today</strong> (if you order before 5:00 pm)', true );   // as saved before 20.4.0
$ship->add_meta_data( '_aun_package_contents', array( 'Bench Projector (x1)' ), true );
$ship->add_meta_data( '_aun_package_type', 'in_stock', true );
$order->add_item( $ship );
$order->set_date_created( '2026-11-02 10:00:00' ); $order->set_status( 'processing' ); $order->save();
$oid = $order->get_id();
$mail = function ( $plain = false ) use ( $sd, $oid ) { ob_start(); $sd->display_detailed_estimate_in_emails( wc_get_order( $oid ), false, $plain, null ); return (string) ob_get_clean(); };
$html = $mail();
ok( false !== strpos( $html, '>Arriving by<' ) && false !== strpos( $html, '>Monday, November 2<' ) && false === strpos( $html, 'Today' ) && false === strpos( $html, 'order before' ), 'an OLD order saved as "Today (if you order before 5:00 pm)" now reads "Arriving by / Monday, November 2" in its e-mails' );
ok( false !== strpos( $html, '<h2>Estimated delivery</h2>' ) && false !== strpos( $html, 'Bench Projector × 1' ) && false !== strpos( $html, 'Home delivery' ) && false === strpos( $html, '<th' ) && false === strpos( $html, 'In stock' ), '20.5.0 layout: one box, date first, "Bench Projector × 1", the method under it; no 3-column table, no parcel label for a single parcel' );
$parts = new ReflectionMethod( 'AUN_Smart_Delivery', 'estimate_parts' ); $parts->setAccessible( true );
$cases = array(
	'Get it by <strong>Saturday, November 14</strong>' => array( 'Arriving by', 'Saturday, November 14' ),
	'Get it between <strong>November 16</strong> and <strong>November 18</strong>' => array( 'Arriving between', 'November 16 – November 18' ),
	'Between December 5 and December 12' => array( 'Arriving between', 'December 5 – December 12' ),
	'Ready for pickup by <strong>Saturday, November 14</strong>' => array( 'Ready for pickup by', 'Saturday, November 14' ),
	'Ready for pickup in 3-4 weeks' => array( 'Estimated delivery', 'Ready for pickup in 3-4 weeks' ),
);
$badp = array();
foreach ( $cases as $in => $want ) { $got = $parts->invoke( $sd, $in ); if ( $got !== $want ) { $badp[] = $in . ' -> ' . wp_json_encode( $got ); } }
ok( ! $badp, 'every saved wording splits into a small label and a large date' . ( $badp ? ' | wrong: ' . implode( '; ', $badp ) : '' ) );
// a second, backordered parcel on the same order
$bp = new WC_Product_Simple(); $bp->set_name( 'Bench Backorder' ); $bp->set_regular_price( '50' ); $bpid = $bp->save();
$o2 = wc_get_order( $oid ); $bl = new WC_Order_Item_Product(); $bl->set_product( wc_get_product( $bpid ) ); $bl->set_quantity( 2 ); $o2->add_item( $bl ); $s2 = new WC_Order_Item_Shipping(); $s2->set_method_title( 'Home delivery' ); $s2->set_method_id( 'flat_rate' );
$s2->add_meta_data( '_aun_delivery_estimate', 'Between December 5 and December 12', true ); $s2->add_meta_data( '_aun_package_contents', array( 'Bench Backorder (x2)' ), true ); $s2->add_meta_data( '_aun_package_type', 'backorder', true );
$o2->add_item( $s2 ); $o2->save(); $s2id = $s2->get_id();
$two = $mail();
ok( 2 === substr_count( $two, '<table' ) && false !== strpos( $two, 'In stock' ) && false !== strpos( $two, 'On backorder · sent separately' ) && false !== strpos( $two, 'December 5 – December 12' ) && false !== strpos( $two, 'Bench Backorder × 2' ), 'two parcels: two boxes, labelled "In stock" and "On backorder · sent separately"' );
file_put_contents( __DIR__ . '/out/delivery-email-block.html', $two );
$o2 = wc_get_order( $oid ); $o2->remove_item( $s2id ); $o2->remove_item( $bl->get_id() ); $o2->save(); wp_delete_post( $bpid, true );
$txt = $mail( true );
ok( false !== strpos( $txt, 'Estimated Delivery: Get it by Monday, November 2' ) && false === strpos( $txt, 'Today' ), 'the plain-text e-mail too' );
ob_start(); $sd->display_detailed_estimate_on_order_pages( wc_get_order( $oid ) ); $page = (string) ob_get_clean();
ok( false !== strpos( $page, 'Monday, November 2' ), 'and the order page in My account' );
$seen = array();
foreach ( array( 'on-hold', 'processing', 'completed', 'cancelled', 'refunded', 'failed' ) as $st ) {
	$o = wc_get_order( $oid ); $o->set_status( $st ); $o->save();
	$seen[ $st ] = '' !== trim( $mail() ) ? 'shown' : 'hidden';
}
ok( array( 'on-hold' => 'shown', 'processing' => 'shown', 'completed' => 'shown', 'cancelled' => 'hidden', 'refunded' => 'hidden', 'failed' => 'hidden' ) === $seen, 'the estimate is left out of cancelled, refunded and failed orders: ' . wp_json_encode( $seen ) );

section( 'The backorder note on an order line' );
$o = wc_get_order( $oid ); $o->set_status( 'processing' ); $o->save();
$note = function () use ( $sd, $oid ) { $o = wc_get_order( $oid ); $items = $o->get_items(); $it = reset( $items ); ob_start(); $sd->backorder_notice_orders_emails( $it->get_id(), $it, $o, false ); return trim( wp_strip_all_tags( (string) ob_get_clean() ) ); };
$setmeta = function ( $val ) use ( $oid ) { $o = wc_get_order( $oid ); $items = $o->get_items(); $it = reset( $items ); if ( null === $val ) { $it->delete_meta_data( '_aun_backorder_note' ); } else { $it->update_meta_data( '_aun_backorder_note', $val ); } $it->save(); };
$stock = function ( $status ) use ( $pid ) { $p = wc_get_product( $pid ); $p->set_stock_status( $status ); $p->save(); };
$setmeta( 'none' ); $stock( 'onbackorder' );
ok( '' === $note(), 'bought from stock, the product sold out LATER: the order is not called a backorder (it used to be)' );
$setmeta( 'This is a backorder item. Estimated delivery time is 3-4 weeks.' ); $stock( 'instock' );
ok( false !== strpos( $note(), '3-4 weeks' ), 'bought as a backorder, the stock arrived later: the note the customer was given stays' );
$setmeta( null ); $stock( 'onbackorder' );
ok( false !== strpos( $note(), 'backorder item' ), 'an order placed before this version, still open: the note shows as before' );
$o = wc_get_order( $oid ); $o->set_status( 'completed' ); $o->save();
ok( '' === $note(), 'the same old order once completed: no live guess any more' );
$setmeta( 'This is a backorder item. Estimated delivery time is 3-4 weeks.' ); $o = wc_get_order( $oid ); $o->set_status( 'cancelled' ); $o->save();
ok( '' === $note(), 'a cancelled order shows no delivery note at all' );

section( 'Quantity counts: 1 in stock, 2 ordered' );
$p = wc_get_product( $pid ); $p->set_manage_stock( true ); $p->set_stock_quantity( 1 ); $p->set_backorders( 'notify' ); $p->set_stock_status( 'instock' ); $p->save();
$mk = function ( $qty ) use ( $sd, $pid ) { $it = new WC_Order_Item_Product(); $sd->save_backorder_note_to_line_item( $it, 'k', array( 'data' => wc_get_product( $pid ), 'quantity' => $qty ), null ); return (string) $it->get_meta( '_aun_backorder_note' ); };
ok( 'none' === $mk( 1 ), 'ordering 1 (it is in stock): no backorder note' );
ok( false !== strpos( $mk( 2 ), 'backorder item' ), 'ordering 2: marked as a backorder, with the lead time (it used to be promised normal delivery)' );
$cart_note = function ( $qty ) use ( $sd, $pid ) { return $sd->backorder_notice_cart_checkout( array(), array( 'data' => wc_get_product( $pid ), 'quantity' => $qty ) ); };
ok( array() === $cart_note( 1 ) && 1 === count( $cart_note( 2 ) ), 'the cart says the same: no note for 1, a delivery note for 2' );

// ---------------------------------------------------------------------------------------
wc_get_order( $oid )->delete( true );
wp_delete_post( $pid, true );
if ( null === $old_rules ) { delete_option( 'aun_delivery_rules' ); } else { update_option( 'aun_delivery_rules', $old_rules ); }
$rc->setValue( $sd, null );
echo "\n== delivery-orders: {$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";

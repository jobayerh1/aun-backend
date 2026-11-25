<?php
/**
 * AUN Smart Delivery 20.5.1 — the "Estimated delivery" box follows the order as it stands now.
 * Owner's report (2026-11-22): an item removed from the order after checkout still appeared in
 * the e-mail, because the box printed the product list saved at checkout.
 *
 * Run:  cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file tests/test-aun-delivery-edits.php --skip-themes
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok( $c, $l ) { if ( $c ) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
function section( $t ) { echo "\n$t\n"; }
if ( ! class_exists( 'AUN_Smart_Delivery' ) || ! method_exists( 'AUN_Smart_Delivery', 'plain_name' ) ) { echo "smart delivery 20.5.1 not active\n"; exit( 1 ); }
global $wp_filter;
$sd = null;
foreach ( $wp_filter['woocommerce_email_after_order_table']->callbacks as $prio ) { foreach ( $prio as $cb ) { if ( is_array( $cb['function'] ) && $cb['function'][0] instanceof AUN_Smart_Delivery ) { $sd = $cb['function'][0]; } } }

$made = array();
function mkp( $name, &$made ) { $p = new WC_Product_Simple(); $p->set_name( $name ); $p->set_regular_price( '100' ); $id = $p->save(); $made[] = $id; return $id; }
$proj   = mkp( 'AUN A005 Short Throw Projector - Grey', $made );
$screen = mkp( 'Gray ALR Projector Screen - 60 inch', $made );
$bag    = mkp( 'AUN Projector Storage Bag, SN03', $made );
$mail = function ( $oid, $plain = false ) use ( $sd ) { ob_start(); $sd->display_detailed_estimate_in_emails( wc_get_order( $oid ), false, $plain, null ); return (string) ob_get_clean(); };
function add_line( $order, $pid, $qty = 1 ) { $li = new WC_Order_Item_Product(); $li->set_product( wc_get_product( $pid ) ); $li->set_quantity( $qty ); $li->set_total( 100 * $qty ); $order->add_item( $li ); return $li; }
function add_ship( $order, $type, $names, $est ) {
	$s = new WC_Order_Item_Shipping(); $s->set_method_title( 'Regular Shipping' ); $s->set_method_id( 'flat_rate' );
	$s->add_meta_data( '_aun_delivery_estimate', $est, true ); $s->add_meta_data( '_aun_package_contents', $names, true ); $s->add_meta_data( '_aun_package_type', $type, true );
	$order->add_item( $s ); return $s;
}

section( 'The owner\'s case: projector + screen + bag, the screen removed on the phone' );
$o = wc_create_order();
add_line( $o, $proj ); $lscreen = add_line( $o, $screen ); add_line( $o, $bag );
add_ship( $o, 'in_stock', array( 'AUN A005 Short Throw Projector - Grey (x1)', 'Gray ALR Projector Screen - 60 inch (x1)', 'AUN Projector Storage Bag, SN03 (x1)' ), 'Get it between <strong>November 23</strong> and <strong>November 25</strong>' );
$o->set_status( 'processing' ); $o->save(); $oid = $o->get_id();
$before = $mail( $oid );
ok( false !== strpos( $before, 'Gray ALR Projector Screen - 60 inch × 1' ), 'before the change: all three items listed' );
$o = wc_get_order( $oid ); $o->remove_item( $lscreen->get_id() ); $o->save();
$after = $mail( $oid );
ok( false === strpos( $after, 'Projector Screen' ), 'after removing the screen from the order: it is GONE from the e-mail' );
ok( false !== strpos( $after, 'AUN A005 Short Throw Projector - Grey × 1' ) && false !== strpos( $after, 'AUN Projector Storage Bag, SN03 × 1' ), 'the projector and the bag are still listed' );
ok( false !== strpos( $after, 'November 23 – November 25' ), 'the delivery date is unchanged' );
ok( false === strpos( $mail( $oid, true ), 'Projector Screen' ), 'the plain-text e-mail agrees' );
ob_start(); $sd->display_detailed_estimate_on_order_pages( wc_get_order( $oid ) ); $page = (string) ob_get_clean();
ok( false === strpos( $page, 'Projector Screen' ), 'and so does the order page in My account' );

section( 'Other changes staff make on an order' );
$o = wc_get_order( $oid ); foreach ( $o->get_items() as $li ) { if ( false !== strpos( $li->get_name(), 'Storage Bag' ) ) { $li->set_quantity( 3 ); $li->save(); } } $o->save();
ok( false !== strpos( $mail( $oid ), 'AUN Projector Storage Bag, SN03 × 3' ), 'a changed quantity shows the new quantity' );
$o = wc_get_order( $oid ); add_line( $o, $screen, 2 ); $o->save();
ok( false !== strpos( $mail( $oid ), 'Gray ALR Projector Screen - 60 inch × 2' ), 'an item added by staff appears' );
$o = wc_get_order( $oid ); $o->calculate_totals(); $o->save(); $o = wc_get_order( $oid ); $bagline = null; foreach ( $o->get_items() as $li ) { if ( false !== strpos( $li->get_name(), 'Storage Bag' ) ) { $bagline = $li; } }
wc_create_refund( array( 'order_id' => $oid, 'amount' => 100, 'line_items' => array( $bagline->get_id() => array( 'qty' => 1, 'refund_total' => 100 ) ) ) );
ok( false !== strpos( $mail( $oid ), 'AUN Projector Storage Bag, SN03 × 2' ), 'a partly refunded line shows what is really being sent (3 - 1 refunded = 2)' );
wc_create_refund( array( 'order_id' => $oid, 'amount' => 200, 'line_items' => array( $bagline->get_id() => array( 'qty' => 2, 'refund_total' => 200 ) ) ) );
ok( false === strpos( $mail( $oid ), 'Storage Bag' ), 'a fully refunded line disappears' );

section( 'A split order (in stock + backorder)' );
$o2 = wc_create_order();
add_line( $o2, $proj ); $lb = add_line( $o2, $screen );
add_ship( $o2, 'in_stock', array( 'AUN A005 Short Throw Projector - Grey (x1)' ), 'Get it by <strong>Monday, November 23</strong>' );
add_ship( $o2, 'backorder', array( 'Gray ALR Projector Screen - 60 inch (x1)' ), 'Between December 5 and December 12' );
$o2->set_status( 'processing' ); $o2->save(); $oid2 = $o2->get_id();
$m = $mail( $oid2 );
ok( 2 === substr_count( $m, '<table' ) && false !== strpos( $m, 'On backorder · sent separately' ), 'two parcels, two boxes' );
ok( strpos( $m, 'Grey × 1' ) < strpos( $m, 'On backorder' ) && strpos( $m, 'Projector Screen' ) > strpos( $m, 'On backorder' ), 'each item stays in its own parcel' );
$o2 = wc_get_order( $oid2 ); $o2->remove_item( $lb->get_id() ); $o2->save();
$m2 = $mail( $oid2 );
ok( 1 === substr_count( $m2, '<table' ) && false === strpos( $m2, 'On backorder' ) && false === strpos( $m2, 'Projector Screen' ) && false === strpos( $m2, 'In stock' ), 'the backordered item removed: its box goes, the order reads as one parcel' );

// ---------------------------------------------------------------------------------------
foreach ( array( $oid, $oid2 ) as $id ) { $x = wc_get_order( $id ); if ( $x ) { foreach ( $x->get_refunds() as $r ) { $r->delete( true ); } $x->delete( true ); } }
foreach ( $made as $id ) { wp_delete_post( $id, true ); }
echo "\n== delivery-edits: {$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";

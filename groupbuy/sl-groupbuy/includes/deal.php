<?php
/**
 * A deal is a WooCommerce product with group-buy rules in its meta.
 *
 * The number that drives everything is "joined": units in orders that have
 * actually been paid (deposit or full). The price everyone pays is the best
 * price step that number reaches; the first step is the goal.
 */
defined( 'ABSPATH' ) || exit;

/** Order statuses that count towards a deal (paid at least the deposit and not cancelled). */
function slgb_counting_statuses() {
	return array( 'gb-joined', 'gb-balance', 'gb-paid', 'processing', 'completed' );
}

function slgb_is_deal( $product_id ) {
	return 'yes' === get_post_meta( (int) $product_id, '_slgb_is_deal', true );
}

/** Tiers as [[qty, price], ...] sorted by qty. Row 0 is the goal. */
function slgb_tiers( $product_id ) {
	$t   = get_post_meta( $product_id, '_slgb_tiers', true );
	$out = array();
	foreach ( (array) $t as $r ) {
		$q = isset( $r[0] ) ? (int) $r[0] : 0;
		$p = isset( $r[1] ) ? (float) $r[1] : 0;
		if ( $q > 0 && $p > 0 ) {
			$out[] = array( $q, $p );
		}
	}
	usort( $out, function ( $a, $b ) {
		return $a[0] - $b[0];
	} );
	return $out;
}

function slgb_price_at( $tiers, $n ) {
	if ( ! $tiers ) {
		return 0;
	}
	$p = $tiers[0][1];
	foreach ( $tiers as $r ) {
		if ( $n >= $r[0] ) {
			$p = $r[1];
		}
	}
	return $p;
}

/** Units joined (cached in meta; recounted whenever an order changes). */
function slgb_joined( $product_id, $fresh = false ) {
	$v = get_post_meta( $product_id, '_slgb_joined', true );
	if ( '' === $v || $fresh ) {
		$v = slgb_recount( $product_id );
	}
	return (int) $v;
}

function slgb_recount( $product_id ) {
	$ids = wc_get_orders( array(
		'limit'      => -1,
		'return'     => 'ids',
		'status'     => slgb_counting_statuses(),
		'meta_key'   => '_slgb_deal', // phpcs:ignore
		'meta_value' => (int) $product_id, // phpcs:ignore
	) );
	$n      = 0;
	$people = 0;
	foreach ( $ids as $id ) {
		$o = wc_get_order( $id );
		if ( $o ) {
			$n += (int) $o->get_meta( '_slgb_qty' );
			$people++;
		}
	}
	update_post_meta( $product_id, '_slgb_joined', $n );
	update_post_meta( $product_id, '_slgb_people', $people );
	slgb_sync_price( $product_id, $n );
	return $n;
}

/** Keep WooCommerce's own price fields meaningful (admin lists, feeds): regular = market, sale = group price now. */
function slgb_sync_price( $product_id, $n = null ) {
	$tiers = slgb_tiers( $product_id );
	if ( ! $tiers ) {
		return;
	}
	$n     = null === $n ? (int) get_post_meta( $product_id, '_slgb_joined', true ) : $n;
	$final = (float) get_post_meta( $product_id, '_slgb_final_price', true );
	$p     = $final > 0 ? $final : slgb_price_at( $tiers, $n );
	$mkt   = (float) get_post_meta( $product_id, '_slgb_mkt', true );
	update_post_meta( $product_id, '_regular_price', $mkt > $p ? $mkt : $p );
	update_post_meta( $product_id, '_sale_price', $mkt > $p ? $p : '' );
	update_post_meta( $product_id, '_price', $p );
	if ( function_exists( 'wc_delete_product_transients' ) ) {
		wc_delete_product_transients( $product_id );
	}
}

/**
 * Everything a page needs about one deal, in one array.
 * state: soon | open | won (goal reached, still open) | success | failed | closing
 */
function slgb_deal( $product_id ) {
	$product_id = (int) $product_id;
	$p          = get_post( $product_id );
	if ( ! $p || 'product' !== $p->post_type || ! slgb_is_deal( $product_id ) ) {
		return null;
	}
	$m     = function ( $k, $def = '' ) use ( $product_id ) {
		$v = get_post_meta( $product_id, $k, true );
		return '' === $v ? $def : $v;
	};
	$tiers = slgb_tiers( $product_id );
	if ( ! $tiers ) {
		$tiers = array( array( 1, (float) $m( '_slgb_mkt', 0 ) ) );
	}
	$n      = slgb_joined( $product_id );
	$goal   = (int) $tiers[0][0];
	$state  = $m( '_slgb_state', 'open' );
	$final  = (float) $m( '_slgb_final_price', 0 );
	$price  = $final > 0 ? $final : slgb_price_at( $tiers, $n );
	$mkt    = (float) $m( '_slgb_mkt', 0 );
	$ends   = (int) $m( '_slgb_deadline', 0 );
	$soon   = 'yes' === $m( '_slgb_soon', 'no' );
	$cap    = (int) $m( '_slgb_cap', 0 );
	$img_id = get_post_thumbnail_id( $product_id );

	if ( 'open' === $state && $soon ) {
		$state = 'soon';
	} elseif ( 'open' === $state && $n >= $goal ) {
		$state = 'won';
	}

	$cats = array();
	foreach ( (array) get_the_terms( $product_id, 'product_cat' ) as $t ) {
		if ( $t && ! is_wp_error( $t ) && 'uncategorized' !== $t->slug ) {
			$cats[] = $t->slug;
		}
	}

	$feats_en = array_filter( array_map( 'trim', explode( "\n", (string) $m( '_slgb_feats_en' ) ) ) );
	$feats_bn = array_filter( array_map( 'trim', explode( "\n", (string) $m( '_slgb_feats_bn' ) ) ) );

	$fd = $m( '_slgb_fee_dhaka', '' );
	$fo = $m( '_slgb_fee_out', '' );

	return array(
		'id'        => $product_id,
		'slug'      => $p->post_name,
		'status'    => $p->post_status,
		'title_en'  => get_the_title( $product_id ),
		'title_bn'  => (string) $m( '_slgb_title_bn' ),
		'tiers'     => $tiers,
		'goal'      => $goal,
		'n'         => $n,
		'people'    => (int) $m( '_slgb_people', 0 ),
		'price'     => $price,
		'final'     => $final,
		'mkt'       => $mkt,
		'mkt_src'   => (string) $m( '_slgb_mkt_src' ),
		'off'       => $mkt > 0 ? max( 0, (int) round( ( 1 - $price / $mkt ) * 100 ) ) : 0,
		'ends'      => $ends,
		'state'     => $state,
		'pct'       => max( 1, min( 100, (int) $m( '_slgb_deposit_pct', slgb_opt( 'deposit_pct' ) ) ) ),
		'bdays'     => max( 1, (int) $m( '_slgb_balance_days', slgb_opt( 'balance_days' ) ) ),
		'allow_full'=> 'no' !== $m( '_slgb_allow_full', 'yes' ),
		'max'       => max( 1, (int) $m( '_slgb_max_pp', 3 ) ),
		'cap'       => $cap,
		'left'      => $cap > 0 ? max( 0, $cap - $n ) : -1,
		'eta'       => (string) $m( '_slgb_eta', slgb_opt( 'eta' ) ),
		'fee_dhaka' => '' === $fd ? (float) slgb_opt( 'fee_dhaka' ) : (float) $fd,
		'fee_out'   => '' === $fo ? (float) slgb_opt( 'fee_out' ) : (float) $fo,
		'pickup'    => (bool) slgb_opt( 'pickup' ),
		'w_type'    => 'none' === $m( '_slgb_w_type', 'sl' ) ? 'rep' : (string) $m( '_slgb_w_type', 'sl' ), // 'none' merged into 'rep' (v1.6)
		'w_months'  => (int) $m( '_slgb_w_months', 6 ),
		'w_place'   => (string) $m( '_slgb_w_place' ),
		'feats_en'  => array_values( $feats_en ),
		'feats_bn'  => array_values( $feats_bn ),
		'desc_bn'   => (string) $m( '_slgb_desc_bn' ),
		'stage'     => (string) $m( '_slgb_stage', '' ),
		'stage_log' => (array) $m( '_slgb_stage_log', array() ),
		'cats'      => $cats,
		'img'       => $img_id ? wp_get_attachment_image_url( $img_id, 'large' ) : '',
		'img_sm'    => $img_id ? wp_get_attachment_image_url( $img_id, 'medium_large' ) : '',
		'gallery'   => array_values( array_filter( array_map( function ( $id ) {
			return wp_get_attachment_image_url( (int) $id, 'large' );
		}, array_filter( explode( ',', (string) get_post_meta( $product_id, '_product_image_gallery', true ) ) ) ) ) ),
		'ill'       => (string) $m( '_slgb_ill', 'box' ),
		'bg'        => slgb_bg_for( $p->post_name ),
		'sample'    => 'yes' === $m( '_slgb_sample', 'no' ),
		'watch'     => (int) $m( '_slgb_watchers', 0 ),
	);
}

function slgb_deal_title( $d, $lang = null ) {
	return slgb_pick( $d['title_en'], $d['title_bn'], $lang );
}

function slgb_deposit_unit( $d, $price = null ) {
	$price = null === $price ? $d['price'] : $price;
	return (int) ceil( $price * $d['pct'] / 100 );
}

function slgb_next_tier( $d ) {
	foreach ( $d['tiers'] as $r ) {
		if ( $d['n'] < $r[0] ) {
			return $r;
		}
	}
	return null;
}

/** Is it still taking orders right now? */
function slgb_deal_open( $d ) {
	return $d && 'publish' === $d['status'] && in_array( $d['state'], array( 'open', 'won' ), true ) && ( ! $d['ends'] || $d['ends'] > time() ) && 0 !== $d['left'];
}

/** Published deals, by state. */
function slgb_deal_ids( $states = array( 'open', 'won' ), $limit = 60 ) {
	$q   = new WP_Query( array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'posts_per_page' => $limit,
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'meta_query'     => array( array( 'key' => '_slgb_is_deal', 'value' => 'yes' ) ), // phpcs:ignore
		'orderby'        => 'menu_order date',
		'order'          => 'ASC',
	) );
	$out = array();
	foreach ( $q->posts as $id ) {
		$d = slgb_deal( $id );
		if ( $d && in_array( $d['state'], $states, true ) ) {
			$out[] = $d;
		}
	}
	// Live deals: ending soonest first. Others: newest first.
	usort( $out, function ( $a, $b ) {
		return ( $a['ends'] ? $a['ends'] : PHP_INT_MAX ) - ( $b['ends'] ? $b['ends'] : PHP_INT_MAX );
	} );
	return $out;
}

/** Delivery fee for a district (0 for office pickup). */
function slgb_fee( $d, $district, $pickup ) {
	if ( $pickup && $d['pickup'] ) {
		return 0;
	}
	return 'dhaka' === strtolower( trim( (string) $district ) ) ? $d['fee_dhaka'] : $d['fee_out'];
}

/** The 64 districts, English => Bangla. */
function slgb_districts() {
	return array(
		'Dhaka' => 'ঢাকা', 'Gazipur' => 'গাজীপুর', 'Narayanganj' => 'নারায়ণগঞ্জ', 'Chattogram' => 'চট্টগ্রাম', 'Sylhet' => 'সিলেট', 'Rajshahi' => 'রাজশাহী', 'Khulna' => 'খুলনা', 'Barishal' => 'বরিশাল', 'Rangpur' => 'রংপুর', 'Mymensingh' => 'ময়মনসিংহ', 'Cumilla' => 'কুমিল্লা',
		'Bagerhat' => 'বাগেরহাট', 'Bandarban' => 'বান্দরবান', 'Barguna' => 'বরগুনা', 'Bhola' => 'ভোলা', 'Bogura' => 'বগুড়া', 'Brahmanbaria' => 'ব্রাহ্মণবাড়িয়া', 'Chandpur' => 'চাঁদপুর', 'Chapainawabganj' => 'চাঁপাইনবাবগঞ্জ', 'Chuadanga' => 'চুয়াডাঙ্গা', "Cox's Bazar" => 'কক্সবাজার', 'Dinajpur' => 'দিনাজপুর', 'Faridpur' => 'ফরিদপুর', 'Feni' => 'ফেনী', 'Gaibandha' => 'গাইবান্ধা', 'Gopalganj' => 'গোপালগঞ্জ', 'Habiganj' => 'হবিগঞ্জ', 'Jamalpur' => 'জামালপুর', 'Jashore' => 'যশোর', 'Jhalokathi' => 'ঝালকাঠি', 'Jhenaidah' => 'ঝিনাইদহ', 'Joypurhat' => 'জয়পুরহাট', 'Khagrachhari' => 'খাগড়াছড়ি', 'Kishoreganj' => 'কিশোরগঞ্জ', 'Kurigram' => 'কুড়িগ্রাম', 'Kushtia' => 'কুষ্টিয়া', 'Lakshmipur' => 'লক্ষ্মীপুর', 'Lalmonirhat' => 'লালমনিরহাট', 'Madaripur' => 'মাদারীপুর', 'Magura' => 'মাগুরা', 'Manikganj' => 'মানিকগঞ্জ', 'Meherpur' => 'মেহেরপুর', 'Moulvibazar' => 'মৌলভীবাজার', 'Munshiganj' => 'মুন্সীগঞ্জ', 'Naogaon' => 'নওগাঁ', 'Narail' => 'নড়াইল', 'Narsingdi' => 'নরসিংদী', 'Natore' => 'নাটোর', 'Netrokona' => 'নেত্রকোনা', 'Nilphamari' => 'নীলফামারী', 'Noakhali' => 'নোয়াখালী', 'Pabna' => 'পাবনা', 'Panchagarh' => 'পঞ্চগড়', 'Patuakhali' => 'পটুয়াখালী', 'Pirojpur' => 'পিরোজপুর', 'Rajbari' => 'রাজবাড়ী', 'Rangamati' => 'রাঙ্গামাটি', 'Satkhira' => 'সাতক্ষীরা', 'Shariatpur' => 'শরীয়তপুর', 'Sherpur' => 'শেরপুর', 'Sirajganj' => 'সিরাজগঞ্জ', 'Sunamganj' => 'সুনামগঞ্জ', 'Tangail' => 'টাঙ্গাইল', 'Thakurgaon' => 'ঠাকুরগাঁও',
	);
}

/** Deals can't be bought through the normal WooCommerce cart. */
add_filter( 'woocommerce_is_purchasable', function ( $ok, $product ) {
	return ( $product && slgb_is_deal( $product->get_id() ) ) ? false : $ok;
}, 10, 2 );

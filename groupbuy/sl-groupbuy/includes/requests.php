<?php
/**
 * Product requests ("Ask for anything") with one vote per account, and
 * "Notify me" lists for coming-soon deals.
 *
 * A new request is saved as Pending and appears publicly only after staff
 * publish it. Its public status is the `_slgb_rstate` meta:
 * open (collecting votes) | planned (deal planned) | live (deal is live).
 */
defined( 'ABSPATH' ) || exit;

add_action( 'init', function () {
	register_post_type( 'slgb_request', array(
		'labels'        => array(
			'name'          => 'Requests',
			'singular_name' => 'Request',
			'edit_item'     => 'Edit request',
			'all_items'     => 'Requests',
		),
		'public'        => false,
		'show_ui'       => true,
		'show_in_menu'  => 'slgb',
		'supports'      => array( 'title', 'author' ),
		'capability_type' => 'post',
		'map_meta_cap'  => true,
	) );
} );

function slgb_request_votes( $id ) {
	return (int) get_post_meta( $id, '_slgb_votes', true );
}

/** Public requests, most wanted first. */
function slgb_requests( $limit = 50, $sort = 'top' ) {
	$args = array(
		'post_type'      => 'slgb_request',
		'post_status'    => 'publish',
		'posts_per_page' => $limit,
		'no_found_rows'  => true,
	);
	if ( 'top' === $sort ) {
		$args['meta_key'] = '_slgb_votes'; // phpcs:ignore
		$args['orderby']  = array( 'meta_value_num' => 'DESC', 'date' => 'DESC' );
	}
	$out = array();
	foreach ( get_posts( $args ) as $p ) {
		$out[] = array(
			'id'    => $p->ID,
			'en'    => $p->post_title,
			'bn'    => (string) get_post_meta( $p->ID, '_slgb_title_bn', true ),
			'v'     => slgb_request_votes( $p->ID ),
			'st'    => get_post_meta( $p->ID, '_slgb_rstate', true ) ? get_post_meta( $p->ID, '_slgb_rstate', true ) : 'open',
			'deal'  => (int) get_post_meta( $p->ID, '_slgb_deal_id', true ),
		);
	}
	return $out;
}

/** Toggle a vote. Returns [on, count]. */
function slgb_vote( $request_id, $user_id ) {
	global $wpdb;
	$t = $wpdb->prefix . 'slgb_votes';
	$p = get_post( $request_id );
	if ( ! $p || 'slgb_request' !== $p->post_type || 'publish' !== $p->post_status ) {
		return null;
	}
	$has = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE request_id = %d AND user_id = %d", $request_id, $user_id ) ); // phpcs:ignore
	if ( $has ) {
		$wpdb->delete( $t, array( 'id' => $has ) ); // phpcs:ignore
	} else {
		$wpdb->insert( $t, array( 'request_id' => $request_id, 'user_id' => $user_id, 'created' => current_time( 'mysql', true ) ) ); // phpcs:ignore
	}
	$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE request_id = %d", $request_id ) ); // phpcs:ignore
	update_post_meta( $request_id, '_slgb_votes', $n + (int) get_post_meta( $request_id, '_slgb_votes_base', true ) );
	return array( ! $has, slgb_request_votes( $request_id ) );
}

/** Request ids this user has voted for. */
function slgb_user_votes( $user_id ) {
	global $wpdb;
	if ( ! $user_id ) {
		return array();
	}
	return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT request_id FROM {$wpdb->prefix}slgb_votes WHERE user_id = %d", $user_id ) ) ); // phpcs:ignore
}

function slgb_create_request( $user_id, $a ) {
	if ( ! slgb_rate( 'req-' . $user_id, 5, DAY_IN_SECONDS ) ) {
		return new WP_Error( 'err.rate' );
	}
	$id = wp_insert_post( array(
		'post_type'   => 'slgb_request',
		'post_status' => 'pending',
		'post_title'  => mb_substr( $a['what'], 0, 140 ),
		'post_author' => $user_id,
	) );
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	update_post_meta( $id, '_slgb_link', esc_url_raw( $a['link'] ) );
	update_post_meta( $id, '_slgb_price', (int) preg_replace( '/\D+/', '', slgb_ascii_digits( $a['price'] ) ) );
	update_post_meta( $id, '_slgb_note', mb_substr( $a['note'], 0, 1000 ) );
	update_post_meta( $id, '_slgb_phone', slgb_user_phone( $user_id ) );
	update_post_meta( $id, '_slgb_votes', 0 );
	update_post_meta( $id, '_slgb_rstate', 'open' );
	slgb_alert_staff( 'New product request: ' . $a['what'] );
	return $id;
}

/** ০-৯ -> 0-9 */
function slgb_ascii_digits( $s ) {
	return strtr( (string) $s, array( '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9' ) );
}

/* ------------------------------------------------------------ notify me */

function slgb_watch( $product_id, $user_id ) {
	global $wpdb;
	$t = $wpdb->prefix . 'slgb_watch';
	$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} (product_id, user_id, phone, created, notified) VALUES (%d, %d, %s, %s, 0)", $product_id, $user_id, slgb_user_phone( $user_id ), current_time( 'mysql', true ) ) ); // phpcs:ignore
	$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE product_id = %d", $product_id ) ); // phpcs:ignore
	update_post_meta( $product_id, '_slgb_watchers', $n );
	return $n;
}

function slgb_user_watches( $user_id ) {
	global $wpdb;
	if ( ! $user_id ) {
		return array();
	}
	return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT product_id FROM {$wpdb->prefix}slgb_watch WHERE user_id = %d", $user_id ) ) ); // phpcs:ignore
}

/* ------------------------------------------------------------ admin columns + fields */

add_filter( 'manage_slgb_request_posts_columns', function ( $c ) {
	return array( 'cb' => $c['cb'], 'title' => 'Request', 'votes' => 'Votes', 'rstate' => 'Public status', 'who' => 'Asked by', 'date' => 'Date' );
} );
add_action( 'manage_slgb_request_posts_custom_column', function ( $col, $id ) {
	if ( 'votes' === $col ) {
		echo (int) slgb_request_votes( $id );
	} elseif ( 'rstate' === $col ) {
		$map = array( 'open' => 'Collecting votes', 'planned' => 'Deal planned', 'live' => 'Deal is live' );
		$st  = get_post_meta( $id, '_slgb_rstate', true );
		echo esc_html( 'publish' === get_post_status( $id ) ? ( isset( $map[ $st ] ) ? $map[ $st ] : 'Collecting votes' ) : 'Not public yet' );
	} elseif ( 'who' === $col ) {
		echo esc_html( slgb_mask_phone( get_post_meta( $id, '_slgb_phone', true ) ) );
	}
}, 10, 2 );
add_filter( 'manage_edit-slgb_request_sortable_columns', function ( $c ) {
	$c['votes'] = 'votes';
	return $c;
} );

add_action( 'add_meta_boxes_slgb_request', function () {
	add_meta_box( 'slgb_req', 'Request details', function ( $post ) {
		wp_nonce_field( 'slgb_req', 'slgb_req_nonce' );
		$st   = get_post_meta( $post->ID, '_slgb_rstate', true );
		$link = get_post_meta( $post->ID, '_slgb_link', true );
		echo '<p><label><b>Title in Bangla</b><br><input type="text" class="widefat" name="slgb_title_bn" value="' . esc_attr( get_post_meta( $post->ID, '_slgb_title_bn', true ) ) . '"></label></p>';
		echo '<p><b>Link:</b> ' . ( $link ? '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html( $link ) . '</a>' : '—' ) . '</p>';
		echo '<p><b>Would pay:</b> ' . ( get_post_meta( $post->ID, '_slgb_price', true ) ? '৳' . esc_html( number_format( (int) get_post_meta( $post->ID, '_slgb_price', true ) ) ) : '—' ) . '</p>';
		echo '<p><b>Note:</b> ' . esc_html( get_post_meta( $post->ID, '_slgb_note', true ) ? get_post_meta( $post->ID, '_slgb_note', true ) : '—' ) . '</p>';
		echo '<p><b>Phone:</b> ' . esc_html( get_post_meta( $post->ID, '_slgb_phone', true ) ) . '</p>';
		echo '<p><label><b>Public status</b><br><select name="slgb_rstate">';
		foreach ( array( 'open' => 'Collecting votes', 'planned' => 'Deal planned', 'live' => 'Deal is live' ) as $k => $v ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $st, $k, false ) . '>' . esc_html( $v ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p><label><b>Linked deal (product ID, optional)</b><br><input type="number" name="slgb_deal_id" value="' . esc_attr( get_post_meta( $post->ID, '_slgb_deal_id', true ) ) . '"></label></p>';
		echo '<p class="description">Publish to show it on the Requests page. Votes so far: <b>' . (int) slgb_request_votes( $post->ID ) . '</b>.</p>';
	}, 'slgb_request', 'normal', 'high' );
} );
add_action( 'save_post_slgb_request', function ( $id ) {
	if ( ! isset( $_POST['slgb_req_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['slgb_req_nonce'] ) ), 'slgb_req' ) || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	update_post_meta( $id, '_slgb_title_bn', sanitize_text_field( wp_unslash( isset( $_POST['slgb_title_bn'] ) ? $_POST['slgb_title_bn'] : '' ) ) );
	$st = isset( $_POST['slgb_rstate'] ) ? sanitize_key( $_POST['slgb_rstate'] ) : 'open';
	update_post_meta( $id, '_slgb_rstate', in_array( $st, array( 'open', 'planned', 'live' ), true ) ? $st : 'open' );
	update_post_meta( $id, '_slgb_deal_id', isset( $_POST['slgb_deal_id'] ) ? absint( $_POST['slgb_deal_id'] ) : 0 );
	if ( '' === get_post_meta( $id, '_slgb_votes', true ) ) {
		update_post_meta( $id, '_slgb_votes', 0 );
	}
} );

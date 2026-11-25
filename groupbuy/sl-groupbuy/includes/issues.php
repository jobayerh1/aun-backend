<?php
/**
 * "Report a problem" on a delivered order — the claim path the Returns &
 * Warranty policy promises.
 *
 * WHO CAN REPORT
 *   The order's owner (or the holder of its SMS link), once the order is
 *   delivered (status Completed), within 7 days of delivery — or, when the
 *   deal carries a Smart Living / brand warranty, until that warranty ends.
 *   One open report per order; a new one can be filed once it is resolved.
 *
 * PHOTOS (engine ported from AUN Spare Parts' AUN_SP_Image, proven live)
 *   - the browser shrinks big photos first (≤2048 px JPEG), so a 10 MB phone
 *     photo never hits the host's PHP upload limit (the Kohthai review bug);
 *   - every file is validated BEFORE anything is saved: real image, allowed
 *     type, ≤15 MB, 1–5 photos;
 *   - stored under uploads/slgb-reports/YYYY/MM with random names;
 *   - compressed to WebP (JPEG if the server can't write WebP) at ≤1600 px,
 *     q82, upright (EXIF), only when the result is smaller, AFTER the
 *     response has been sent (LiteSpeed/FastCGI), with a WP-Cron fallback.
 *
 * STAFF ARE TOLD three ways: a red counter in the WordPress top bar, a counter
 * on Group Buy → Problem reports, and an email with the photos.
 */
defined( 'ABSPATH' ) || exit;

const SLGB_ISSUE_MAX_PHOTOS = 5;
const SLGB_ISSUE_MAX_BYTES  = 15728640; // 15 MB per photo, after the browser shrink this is generous

function slgb_issue_types() {
	return array( 'faulty', 'damaged', 'missing', 'wrong', 'other' );
}
function slgb_issue_states() {
	return array( 'new' => 'New', 'reviewing' => 'Reviewing', 'resolved' => 'Resolved', 'declined' => 'Not covered' );
}
function slgb_issue_resolutions() {
	return array( '' => '—', 'replace' => 'Replaced', 'refund' => 'Refunded', 'repair' => 'Repaired', 'parts' => 'Missing part sent', 'other' => 'Other' );
}

add_action( 'init', function () {
	register_post_type( 'slgb_issue', array(
		'labels'          => array( 'name' => 'Problem reports', 'singular_name' => 'Problem report', 'edit_item' => 'Problem report', 'all_items' => 'Problem reports', 'search_items' => 'Search reports', 'not_found' => 'No problem reports' ),
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => 'slgb',
		'supports'        => array( 'title' ),
		'capability_type' => 'post',
		'capabilities'    => array( 'create_posts' => 'do_not_allow' ), // only customers create them
		'map_meta_cap'    => true,
	) );
} );

/* ------------------------------------------------------------ rules */

/** The open (new / reviewing) report on an order, if any. */
function slgb_issue_open( $order_id ) {
	$ids = get_posts( array(
		'post_type'      => 'slgb_issue',
		'post_status'    => 'publish',
		'posts_per_page' => 1,
		'fields'         => 'ids',
		'meta_query'     => array( // phpcs:ignore
			array( 'key' => '_slgb_order', 'value' => (int) $order_id ),
			array( 'key' => '_slgb_state', 'value' => array( 'new', 'reviewing' ), 'compare' => 'IN' ),
		),
	) );
	return $ids ? (int) $ids[0] : 0;
}

/** The most recent report on an order (any state). */
function slgb_issue_latest( $order_id ) {
	$ids = get_posts( array( 'post_type' => 'slgb_issue', 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_slgb_order', 'meta_value' => (int) $order_id ) ); // phpcs:ignore
	return $ids ? (int) $ids[0] : 0;
}

/** When the order was delivered (completion date), 0 if not delivered. */
function slgb_delivered_at( $order ) {
	if ( ! $order->has_status( 'completed' ) ) {
		return 0;
	}
	$c = $order->get_date_completed();
	if ( $c ) {
		return $c->getTimestamp();
	}
	$m = $order->get_date_modified();
	return $m ? $m->getTimestamp() : time();
}

/**
 * Can a problem be reported on this order right now?
 * @return array ok(bool), why(string key), until(int ts), within7(bool)
 */
function slgb_issue_window( $order ) {
	$at = slgb_delivered_at( $order );
	if ( ! $at ) {
		return array( 'ok' => false, 'why' => 'notdelivered', 'until' => 0, 'until7' => 0, 'within7' => false );
	}
	$until7 = $at + 7 * DAY_IN_SECONDS;
	$until  = $until7;
	$d      = slgb_deal( (int) $order->get_meta( '_slgb_deal' ) );
	if ( $d && in_array( $d['w_type'], array( 'sl', 'brand' ), true ) && $d['w_months'] > 0 ) {
		$until = max( $until, strtotime( '+' . (int) $d['w_months'] . ' months', $at ) );
	}
	if ( time() > $until ) {
		return array( 'ok' => false, 'why' => 'expired', 'until' => $until, 'until7' => $until7, 'within7' => false );
	}
	if ( slgb_issue_open( $order->get_id() ) ) {
		return array( 'ok' => false, 'why' => 'open', 'until' => $until, 'until7' => $until7, 'within7' => time() <= $until7 );
	}
	return array( 'ok' => true, 'why' => '', 'until' => $until, 'until7' => $until7, 'within7' => time() <= $until7 );
}

/* ------------------------------------------------------------ create */

/**
 * Validate everything, then save the report and its photos.
 * $files = $_FILES['photos'] (multiple). @return int report id | WP_Error
 */
function slgb_issue_create( $order, $user_id, $type, $text, $files ) {
	$w = slgb_issue_window( $order );
	if ( ! $w['ok'] ) {
		return new WP_Error( 'rp.err.' . $w['why'] );
	}
	if ( ! in_array( $type, slgb_issue_types(), true ) ) {
		return new WP_Error( 'rp.err.type' );
	}
	$text = trim( sanitize_textarea_field( $text ) );
	if ( mb_strlen( $text ) < 10 ) {
		return new WP_Error( 'rp.err.text' );
	}
	if ( ! slgb_rate( 'report-' . ( $user_id ? $user_id : $order->get_id() ), 5, DAY_IN_SECONDS ) ) {
		return new WP_Error( 'err.rate' );
	}

	// Photos: normalise the multi-file array, then validate every one BEFORE saving anything.
	$list = array();
	if ( is_array( $files ) && isset( $files['name'] ) && is_array( $files['name'] ) ) {
		foreach ( $files['name'] as $i => $n ) {
			if ( '' === (string) $n && UPLOAD_ERR_NO_FILE === (int) $files['error'][ $i ] ) {
				continue;
			}
			$list[] = array( 'name' => $n, 'type' => $files['type'][ $i ], 'tmp_name' => $files['tmp_name'][ $i ], 'error' => (int) $files['error'][ $i ], 'size' => (int) $files['size'][ $i ] );
		}
	}
	if ( 'other' !== $type && ! $list ) {
		return new WP_Error( 'rp.err.photo' );
	}
	if ( count( $list ) > SLGB_ISSUE_MAX_PHOTOS ) {
		return new WP_Error( 'rp.err.many', '', array( 'n' => SLGB_ISSUE_MAX_PHOTOS ) );
	}
	$mimes = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );
	foreach ( $list as $f ) {
		if ( in_array( $f['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) || $f['size'] > SLGB_ISSUE_MAX_BYTES ) {
			return new WP_Error( 'rp.err.big' );
		}
		if ( UPLOAD_ERR_OK !== $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) && ! defined( 'SLGB_TEST_UPLOADS' ) ) {
			return new WP_Error( 'rp.err.upload' );
		}
		$chk = wp_check_filetype_and_ext( $f['tmp_name'], $f['name'], $mimes );
		if ( empty( $chk['type'] ) || ! @getimagesize( $f['tmp_name'] ) ) {
			return new WP_Error( 'rp.err.kind' );
		}
	}

	// Save the report.
	$d   = slgb_deal( (int) $order->get_meta( '_slgb_deal' ) );
	$id  = wp_insert_post( array(
		'post_type'   => 'slgb_issue',
		'post_status' => 'publish',
		'post_title'  => 'GB-' . $order->get_id() . ' · ' . ucfirst( $type ) . ( $d ? ' · ' . $d['title_en'] : '' ),
		'post_author' => $user_id ? $user_id : 0,
	), true );
	if ( is_wp_error( $id ) ) {
		return new WP_Error( 'err.generic' );
	}
	$at   = slgb_delivered_at( $order );
	$meta = array(
		'_slgb_order'    => $order->get_id(),
		'_slgb_user'     => $user_id,
		'_slgb_type'     => $type,
		'_slgb_text'     => mb_substr( $text, 0, 2000 ),
		'_slgb_state'    => 'new',
		'_slgb_within7'  => $w['within7'] ? 1 : 0,
		'_slgb_late48'   => 'damaged' === $type && time() - $at > 2 * DAY_IN_SECONDS ? 1 : 0,
		'_slgb_lang'     => slgb_lang(),
		'_slgb_photos'   => array(),
	);
	foreach ( $meta as $k => $v ) {
		update_post_meta( $id, $k, $v );
	}

	// Move photos into place (random names, outside the media library).
	$photos = array();
	$dir    = slgb_issue_dir();
	foreach ( $list as $f ) {
		$ext  = strtolower( wp_check_filetype_and_ext( $f['tmp_name'], $f['name'], $mimes )['ext'] );
		$ext  = 'jpe' === $ext || 'jpeg' === $ext ? 'jpg' : $ext;
		$dest = trailingslashit( $dir['path'] ) . 'r' . $id . '-' . strtolower( wp_generate_password( 12, false, false ) ) . '.' . $ext;
		$ok   = defined( 'SLGB_TEST_UPLOADS' ) ? @copy( $f['tmp_name'], $dest ) : @move_uploaded_file( $f['tmp_name'], $dest );
		if ( $ok ) {
			@chmod( $dest, 0644 );
			$photos[] = array( 'rel' => $dir['sub'] . '/' . basename( $dest ), 'url' => trailingslashit( $dir['url'] ) . basename( $dest ), 'bytes' => (int) filesize( $dest ), 'done' => 0 );
		}
	}
	update_post_meta( $id, '_slgb_photos', $photos );
	if ( $list && ! $photos ) {
		wp_delete_post( $id, true );
		return new WP_Error( 'rp.err.upload' );
	}

	$order->add_order_note( sprintf( 'Customer reported a problem (%s, %d photo%s): %s — see Group Buy → Problem reports #%d.', $type, count( $photos ), 1 === count( $photos ) ? '' : 's', mb_substr( $text, 0, 200 ), $id ) );
	slgb_issue_queue( $id );
	slgb_issue_notify_staff( $id );
	slgb_sms_send( $order->get_billing_phone(), slgb_sms_text( 'report', array( 'report' => 'R-' . $id, 'order' => 'GB-' . $order->get_id() ), slgb_sms_lang( 'report', $order->get_meta( '_slgb_lang' ) ) ) );
	return $id;
}

/** uploads/slgb-reports/YYYY/MM (created with an empty index.php so it can't be listed). */
function slgb_issue_dir() {
	$up   = wp_upload_dir();
	$sub  = 'slgb-reports/' . gmdate( 'Y/m' );
	$path = trailingslashit( $up['basedir'] ) . $sub;
	if ( ! is_dir( $path ) ) {
		wp_mkdir_p( $path );
	}
	foreach ( array( trailingslashit( $up['basedir'] ) . 'slgb-reports', $path ) as $p ) {
		if ( is_dir( $p ) && ! file_exists( $p . '/index.php' ) ) {
			@file_put_contents( $p . '/index.php', "<?php // Silence.\n" );
		}
	}
	return array( 'path' => $path, 'url' => trailingslashit( $up['baseurl'] ) . $sub, 'sub' => $sub );
}

/**
 * A stored photo's file on disk. Paths are kept relative to uploads (a full
 * Windows path loses its backslashes in post meta, and a site move changes it).
 */
function slgb_issue_path( $p ) {
	if ( ! empty( $p['rel'] ) ) {
		return trailingslashit( wp_upload_dir()['basedir'] ) . ltrim( $p['rel'], '/' );
	}
	return isset( $p['path'] ) ? (string) $p['path'] : '';
}

/* ------------------------------------------------------------ compression (from AUN_SP_Image) */

/** Compress after the response: on shutdown once flushed, else a one-off cron event. */
function slgb_issue_queue( $id ) {
	if ( empty( $GLOBALS['slgb_issue_q'] ) ) {
		$GLOBALS['slgb_issue_q'] = array();
		add_action( 'shutdown', 'slgb_issue_process_queue', 99 );
	}
	$GLOBALS['slgb_issue_q'][ $id ] = true;
	if ( ! wp_next_scheduled( 'slgb_issue_compress', array( $id ) ) ) {
		wp_schedule_single_event( time() + 60, 'slgb_issue_compress', array( $id ) );
	}
}
function slgb_issue_process_queue() {
	$flushed = false;
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		@fastcgi_finish_request(); // phpcs:ignore
		$flushed = true;
	} elseif ( function_exists( 'litespeed_finish_request' ) ) {
		@litespeed_finish_request(); // phpcs:ignore
		$flushed = true;
	}
	if ( ! $flushed ) {
		return; // can't finish the response early — the cron event does it
	}
	foreach ( array_keys( (array) $GLOBALS['slgb_issue_q'] ) as $id ) {
		try {
			slgb_issue_compress( $id );
			$ts = wp_next_scheduled( 'slgb_issue_compress', array( $id ) );
			if ( $ts ) {
				wp_unschedule_event( $ts, 'slgb_issue_compress', array( $id ) );
			}
		} catch ( \Throwable $e ) {
			slgb_log( 'report photo compression error: ' . $e->getMessage() );
		}
	}
}
add_action( 'slgb_issue_compress', 'slgb_issue_compress' );

/** Compress a report's photos that are not done yet (each photo is processed once). */
function slgb_issue_compress( $id ) {
	$photos  = slgb_arr( get_post_meta( $id, '_slgb_photos', true ) );
	$changed = false;
	foreach ( $photos as $i => $p ) {
		$abs = slgb_issue_path( $p );
		if ( ! empty( $p['done'] ) || '' === $abs || ! is_file( $abs ) ) {
			continue;
		}
		$new = slgb_compress_image( $abs );
		clearstatcache( true, $new );
		if ( ! empty( $p['rel'] ) ) {
			$photos[ $i ]['rel'] = trailingslashit( dirname( $p['rel'] ) ) . basename( $new );
		} else {
			$photos[ $i ]['path'] = $new;
		}
		$photos[ $i ]['url']   = trailingslashit( dirname( $p['url'] ) ) . basename( $new );
		$photos[ $i ]['after'] = (int) filesize( $new );
		$photos[ $i ]['done']  = 1;
		$changed               = true;
	}
	if ( $changed ) {
		update_post_meta( $id, '_slgb_photos', $photos );
	}
}

function slgb_webp_ok() {
	return function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
}

/**
 * Upright, ≤1600 px, quality 82, WebP (JPEG fallback). Writes beside the original
 * first and keeps the result only when it is smaller. Returns the final path.
 */
function slgb_compress_image( $path, $max_dim = 1600, $quality = 82 ) {
	if ( ! is_file( $path ) ) {
		return $path;
	}
	$webp = slgb_webp_ok();
	$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
	$same = $webp ? 'webp' === $ext : in_array( $ext, array( 'jpg', 'jpeg' ), true );
	if ( $same && filesize( $path ) < 80 * 1024 ) {
		return $path; // already small and in the target format
	}
	$info = @getimagesize( $path );
	if ( is_array( $info ) && ! empty( $info[0] ) && ( $info[0] * $info[1] ) / 1000000 > 40 ) {
		slgb_log( 'report photo too large to compress safely, kept: ' . basename( $path ) );
		return $path; // memory guard on shared hosting
	}
	if ( function_exists( 'wp_raise_memory_limit' ) ) {
		wp_raise_memory_limit( 'image' );
	}
	$ed = wp_get_image_editor( $path );
	if ( is_wp_error( $ed ) ) {
		return $path;
	}
	if ( method_exists( $ed, 'maybe_exif_rotate' ) ) {
		$ed->maybe_exif_rotate();
	}
	$sz = $ed->get_size();
	if ( ! empty( $sz['width'] ) && ( $sz['width'] > $max_dim || $sz['height'] > $max_dim ) ) {
		$ed->resize( $max_dim, $max_dim, false );
	}
	$ed->set_quality( $quality );
	$out  = $webp ? 'webp' : 'jpg';
	$dir  = dirname( $path );
	$base = pathinfo( $path, PATHINFO_FILENAME );
	$tmp  = trailingslashit( $dir ) . wp_unique_filename( $dir, $base . '-tmp.' . $out );
	$res  = $ed->save( $tmp, $webp ? 'image/webp' : 'image/jpeg' );
	if ( is_wp_error( $res ) || empty( $res['path'] ) || ! is_file( $res['path'] ) ) {
		return $path;
	}
	$tmp = $res['path'];
	clearstatcache();
	if ( filesize( $tmp ) >= filesize( $path ) ) {
		@unlink( $tmp ); // bigger is not better
		return $path;
	}
	$final = $same ? $path : trailingslashit( $dir ) . wp_unique_filename( $dir, $base . '.' . $out );
	if ( ! @rename( $tmp, $final ) ) {
		@unlink( $tmp );
		return $path;
	}
	if ( $final !== $path && is_file( $path ) ) {
		@unlink( $path );
	}
	@chmod( $final, 0644 );
	return $final;
}

/* ------------------------------------------------------------ staff notifications */

function slgb_issue_new_count() {
	$c = get_transient( 'slgb_issue_new' );
	if ( false === $c ) {
		$c = count( get_posts( array( 'post_type' => 'slgb_issue', 'post_status' => 'publish', 'posts_per_page' => 200, 'fields' => 'ids', 'meta_key' => '_slgb_state', 'meta_value' => 'new' ) ) ); // phpcs:ignore
		set_transient( 'slgb_issue_new', $c, 10 * MINUTE_IN_SECONDS );
	}
	return (int) $c;
}
function slgb_issue_count_flush() {
	delete_transient( 'slgb_issue_new' );
}

function slgb_issue_notify_staff( $id ) {
	slgb_issue_count_flush();
	$order = wc_get_order( (int) get_post_meta( $id, '_slgb_order', true ) );
	if ( ! $order ) {
		return;
	}
	$to = array_filter( array_unique( array( get_option( 'admin_email' ), is_email( slgb_opt( 'email' ) ) ? slgb_opt( 'email' ) : '' ) ) );
	$photos = slgb_arr( get_post_meta( $id, '_slgb_photos', true ) );
	$lines  = array(
		'Order: GB-' . $order->get_id() . ' — ' . wp_strip_all_tags( implode( ', ', array_map( function ( $i ) { return $i->get_name(); }, $order->get_items() ) ) ),
		'Customer: ' . trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) . ', ' . $order->get_billing_phone(),
		'Problem: ' . ucfirst( (string) get_post_meta( $id, '_slgb_type', true ) ) . ( get_post_meta( $id, '_slgb_late48', true ) ? ' (transit damage reported after 48 hours)' : '' ) . ( get_post_meta( $id, '_slgb_within7', true ) ? ' — within the 7-day cover' : ' — warranty claim' ),
		'',
		(string) get_post_meta( $id, '_slgb_text', true ),
		'',
		'Photos:',
	);
	foreach ( $photos as $p ) {
		$lines[] = $p['url'];
	}
	$lines[] = '';
	$lines[] = 'Open the report: ' . admin_url( 'post.php?post=' . $id . '&action=edit' );
	foreach ( $to as $addr ) {
		wp_mail( $addr, sprintf( '[Group Buy] Problem reported on GB-%d (R-%d)', $order->get_id(), $id ), implode( "\n", $lines ) );
	}
}

/** Red counter in the WordPress top bar, on the site and in wp-admin. */
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$n = slgb_issue_new_count();
	$bar->add_node( array(
		'id'    => 'slgb-issues',
		'title' => '<span class="ab-icon dashicons dashicons-warning" style="top:2px"></span><span class="ab-label">Problem reports</span>' . ( $n ? ' <span class="slgb-ab-count" style="display:inline-block;min-width:18px;padding:0 6px;margin-left:4px;border-radius:9px;background:#d63638;color:#fff;font-size:11px;line-height:18px;text-align:center">' . (int) $n . '</span>' : '' ),
		'href'  => admin_url( 'edit.php?post_type=slgb_issue' ),
		'meta'  => array( 'title' => $n ? $n . ' new problem report' . ( 1 === $n ? '' : 's' ) : 'Problem reports' ),
	) );
}, 90 );

/** Counter bubble on the menu item, like WooCommerce's order count. */
add_action( 'admin_menu', function () {
	global $menu, $submenu;
	$n = slgb_issue_new_count();
	if ( ! $n ) {
		return;
	}
	$bubble = ' <span class="awaiting-mod count-' . $n . '"><span class="pending-count">' . $n . '</span></span>';
	foreach ( (array) $menu as $k => $m ) {
		if ( isset( $m[2] ) && 'slgb' === $m[2] ) {
			$menu[ $k ][0] .= $bubble; // phpcs:ignore
		}
	}
	foreach ( (array) ( isset( $submenu['slgb'] ) ? $submenu['slgb'] : array() ) as $k => $m ) {
		if ( isset( $m[2] ) && 'edit.php?post_type=slgb_issue' === $m[2] ) {
			$submenu['slgb'][ $k ][0] .= $bubble; // phpcs:ignore
		}
	}
}, 99 );

/* ------------------------------------------------------------ admin list + edit screen */

add_filter( 'manage_slgb_issue_posts_columns', function ( $c ) {
	return array( 'cb' => $c['cb'], 'title' => 'Report', 'state' => 'Status', 'cust' => 'Customer', 'photos' => 'Photos', 'date' => 'Reported' );
} );
add_action( 'manage_slgb_issue_posts_custom_column', function ( $col, $id ) {
	if ( 'state' === $col ) {
		$s  = (string) get_post_meta( $id, '_slgb_state', true );
		$c  = array( 'new' => '#d63638', 'reviewing' => '#996800', 'resolved' => '#00a32a', 'declined' => '#646970' );
		echo '<b style="color:' . esc_attr( isset( $c[ $s ] ) ? $c[ $s ] : '#646970' ) . '">' . esc_html( isset( slgb_issue_states()[ $s ] ) ? slgb_issue_states()[ $s ] : $s ) . '</b>';
		if ( get_post_meta( $id, '_slgb_late48', true ) ) {
			echo '<br><small>transit damage after 48 h</small>';
		}
	} elseif ( 'cust' === $col ) {
		$o = wc_get_order( (int) get_post_meta( $id, '_slgb_order', true ) );
		echo $o ? esc_html( trim( $o->get_billing_first_name() ) . ' · ' . $o->get_billing_phone() ) . '<br><a href="' . esc_url( $o->get_edit_order_url() ) . '">GB-' . (int) $o->get_id() . '</a>' : '—';
	} elseif ( 'photos' === $col ) {
		foreach ( array_slice( slgb_arr( get_post_meta( $id, '_slgb_photos', true ) ), 0, 3 ) as $p ) {
			echo '<img src="' . esc_url( $p['url'] ) . '" alt="" style="width:40px;height:40px;object-fit:cover;border-radius:4px;margin-right:4px">';
		}
	}
}, 10, 2 );

add_action( 'add_meta_boxes_slgb_issue', function () {
	remove_meta_box( 'submitdiv', 'slgb_issue', 'side' );
	add_meta_box( 'slgb_issue_box', 'Problem report', 'slgb_issue_box', 'slgb_issue', 'normal', 'high' );
	add_meta_box( 'slgb_issue_act', 'Decision', 'slgb_issue_act_box', 'slgb_issue', 'side', 'high' );
} );

function slgb_issue_box( $post ) {
	$id    = $post->ID;
	$order = wc_get_order( (int) get_post_meta( $id, '_slgb_order', true ) );
	$d     = $order ? slgb_deal( (int) $order->get_meta( '_slgb_deal' ) ) : null;
	$types = array( 'faulty' => 'Faulty / not working', 'damaged' => 'Damaged on arrival', 'missing' => 'Missing parts', 'wrong' => 'Wrong item / not as described', 'other' => 'Other' );
	$type  = (string) get_post_meta( $id, '_slgb_type', true );
	$at    = $order ? slgb_delivered_at( $order ) : 0;
	echo '<p><b>R-' . (int) $id . '</b> · ' . esc_html( isset( $types[ $type ] ) ? $types[ $type ] : $type ) . ' · reported ' . esc_html( get_the_date( 'j M Y, g:i A', $post ) ) . '</p>';
	if ( $order ) {
		echo '<p><b>Order:</b> <a href="' . esc_url( $order->get_edit_order_url() ) . '">GB-' . (int) $order->get_id() . '</a> · ' . esc_html( $d ? $d['title_en'] : '' ) . ' × ' . (int) $order->get_meta( '_slgb_qty' ) . '<br><b>Customer:</b> ' . esc_html( trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ) . ' · <a href="tel:' . esc_attr( $order->get_billing_phone() ) . '">' . esc_html( $order->get_billing_phone() ) . '</a> · ' . esc_html( $order->get_billing_state() ) . '<br><b>Delivered:</b> ' . esc_html( $at ? wp_date( 'j M Y', $at ) : '—' ) . ' — ' . esc_html( get_post_meta( $id, '_slgb_within7', true ) ? 'within the 7-day cover (replace or refund)' : 'after 7 days: warranty claim (' . ( $d ? $d['w_type'] . ', ' . $d['w_months'] . ' months' : '' ) . ')' ) . '</p>';
	}
	if ( get_post_meta( $id, '_slgb_late48', true ) ) {
		echo '<p style="color:#996800"><b>Note:</b> transit damage was reported more than 48 hours after delivery (the policy asks for 48 h). Your decision.</p>';
	}
	echo '<div style="background:#f6f7f7;border-left:4px solid #14514F;padding:10px 12px;white-space:pre-wrap">' . esc_html( (string) get_post_meta( $id, '_slgb_text', true ) ) . '</div>';
	$photos = slgb_arr( get_post_meta( $id, '_slgb_photos', true ) );
	if ( $photos ) {
		echo '<div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:12px">';
		foreach ( $photos as $p ) {
			echo '<a href="' . esc_url( $p['url'] ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $p['url'] ) . '" alt="" style="width:160px;height:160px;object-fit:cover;border-radius:6px;border:1px solid #dcdcde"></a>';
		}
		echo '</div><p class="description">Click a photo to open it full size.</p>';
	}
	$log = slgb_arr( get_post_meta( $id, '_slgb_log', true ) );
	if ( $log ) {
		echo '<h4>History</h4><ul>';
		foreach ( $log as $l ) {
			echo '<li>' . esc_html( wp_date( 'j M, g:i A', $l['t'] ) . ' — ' . $l['m'] ) . '</li>';
		}
		echo '</ul>';
	}
}

function slgb_issue_act_box( $post ) {
	wp_nonce_field( 'slgb_issue', 'slgb_issue_nonce' );
	$s = (string) get_post_meta( $post->ID, '_slgb_state', true );
	$r = (string) get_post_meta( $post->ID, '_slgb_resolution', true );
	echo '<p><label><b>Status</b><br><select name="slgb_state" style="width:100%">';
	foreach ( slgb_issue_states() as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $s, $k, false ) . '>' . esc_html( $l ) . '</option>';
	}
	echo '</select></label></p><p><label><b>What we did</b><br><select name="slgb_resolution" style="width:100%">';
	foreach ( slgb_issue_resolutions() as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $r, $k, false ) . '>' . esc_html( $l ) . '</option>';
	}
	echo '</select></label></p><p><label><b>Message to the customer</b> (shown in their account)<br><textarea name="slgb_reply" rows="4" style="width:100%" placeholder="e.g. We will collect it tomorrow and send a replacement.">' . esc_textarea( (string) get_post_meta( $post->ID, '_slgb_reply', true ) ) . '</textarea></label></p>';
	echo '<p><label><input type="checkbox" name="slgb_reply_sms" value="1"> Also text it to the customer</label></p>';
	echo '<p><button type="submit" class="button button-primary button-large" style="width:100%">Save</button></p>';
	echo '<p class="description">Refunds are made from the order screen (Refund → via SSLCommerz).</p>';
}

add_action( 'save_post_slgb_issue', function ( $id ) {
	if ( ! isset( $_POST['slgb_issue_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['slgb_issue_nonce'] ) ), 'slgb_issue' ) || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	$old   = (string) get_post_meta( $id, '_slgb_state', true );
	$state = isset( $_POST['slgb_state'] ) ? sanitize_key( $_POST['slgb_state'] ) : $old;
	$state = array_key_exists( $state, slgb_issue_states() ) ? $state : $old;
	$res   = isset( $_POST['slgb_resolution'] ) ? sanitize_key( $_POST['slgb_resolution'] ) : '';
	$reply = isset( $_POST['slgb_reply'] ) ? sanitize_textarea_field( wp_unslash( $_POST['slgb_reply'] ) ) : '';
	$log   = slgb_arr( get_post_meta( $id, '_slgb_log', true ) );
	if ( $state !== $old ) {
		$log[] = array( 't' => time(), 'm' => wp_get_current_user()->display_name . ': ' . slgb_issue_states()[ $state ] );
	}
	update_post_meta( $id, '_slgb_state', $state );
	update_post_meta( $id, '_slgb_resolution', array_key_exists( $res, slgb_issue_resolutions() ) ? $res : '' );
	update_post_meta( $id, '_slgb_reply', $reply );
	$order = wc_get_order( (int) get_post_meta( $id, '_slgb_order', true ) );
	if ( $reply && ! empty( $_POST['slgb_reply_sms'] ) && $order ) {
		slgb_sms_send( $order->get_billing_phone(), slgb_sms_text( 'reply', array( 'report' => 'R-' . $id, 'order' => 'GB-' . $order->get_id(), 'message' => mb_substr( $reply, 0, 300 ) ), slgb_sms_lang( 'reply', $order->get_meta( '_slgb_lang' ) ) ) );
		$log[] = array( 't' => time(), 'm' => 'Message texted to the customer' );
	}
	if ( $order && $state !== $old ) {
		$order->add_order_note( 'Problem report R-' . $id . ': ' . slgb_issue_states()[ $state ] . ( $res ? ' (' . slgb_issue_resolutions()[ $res ] . ')' : '' ) );
	}
	update_post_meta( $id, '_slgb_log', $log );
	slgb_issue_count_flush();
	if ( $order ) {
		slgb_purge();
	}
}, 10 );

/** Opening a new report marks it Reviewing, so the counter shows only untouched ones. */
add_action( 'load-post.php', function () {
	$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore
	if ( $id && 'slgb_issue' === get_post_type( $id ) && 'new' === get_post_meta( $id, '_slgb_state', true ) ) {
		update_post_meta( $id, '_slgb_state', 'reviewing' );
		$log   = slgb_arr( get_post_meta( $id, '_slgb_log', true ) );
		$log[] = array( 't' => time(), 'm' => 'Opened by ' . wp_get_current_user()->display_name );
		update_post_meta( $id, '_slgb_log', $log );
		slgb_issue_count_flush();
	}
} );

/** Deleting a report also deletes its photos. */
add_action( 'before_delete_post', function ( $id ) {
	if ( 'slgb_issue' !== get_post_type( $id ) ) {
		return;
	}
	$up = realpath( wp_upload_dir()['basedir'] );
	foreach ( slgb_arr( get_post_meta( $id, '_slgb_photos', true ) ) as $p ) {
		$abs  = slgb_issue_path( $p );
		$real = '' !== $abs ? realpath( $abs ) : false;
		if ( $real && $up && 0 === strpos( $real, $up . DIRECTORY_SEPARATOR ) ) {
			@unlink( $real );
		}
	}
	slgb_issue_count_flush();
} );

<?php
/**
 * My account (/account/, /bn/account/). /orders/ opens the same page on the Orders tab.
 *
 *  Signed out ......... sign-in card (Google / Facebook / phone code) + what the account gives you
 *  No phone yet ....... confirm the mobile number once (Google / Facebook accounts)
 *  Signed in .......... profile header, "payment due" banner, numbers, and four tabs:
 *                       Orders · Alerts (deals watched, requests voted) ·
 *                       Profile & address · Sign-in & privacy
 * The privacy tab delivers what the Privacy policy promises: hide my name from
 * "joined recently", SMS offers only if opted in, and a way to ask for deletion.
 */
defined( 'ABSPATH' ) || exit;

function slgb_page_account( $tab = '' ) {
	$uid = get_current_user_id();
	$h   = '<section class="gb-sec gb-acc"><div class="gb-wrap">';

	if ( ! $uid ) {
		$h .= '<div class="gb-acc__out"><div>' . slgb_r_signin() . '</div><div class="gb-acc__why"><p class="gb-eyebrow">' . esc_html( slgb_tt( 'acc.eyebrow' ) ) . '</p><h1 class="gb-h2">' . esc_html( slgb_tt( 'acc.why.h' ) ) . '</h1><ul>';
		foreach ( array( array( 'bag', 1 ), array( 'wallet', 2 ), array( 'back', 3 ), array( 'bell', 4 ) ) as $x ) {
			$h .= '<li><span class="gb-acc__ic">' . slgb_icon( $x[0] ) . '</span><div><b>' . esc_html( slgb_tt( 'acc.why.' . $x[1] ) ) . '</b><span>' . esc_html( slgb_tt( 'acc.why.' . $x[1] . 'p' ) ) . '</span></div></li>';
		}
		return $h . '</ul></div></div></div></section>';
	}
	if ( ! slgb_user_phone( $uid ) ) {
		// Same two-column layout as the signed-out page: form on the left, why on the right.
		$who  = slgb_user_first( $uid );
		$mail = (string) get_userdata( $uid )->user_email;
		$who  = $who ? $who : ( false === strpos( $mail, '@phone.' ) ? $mail : '' );
		$h   .= '<div class="gb-acc__out gb-acc__cf"><div class="gb-acc__cfhead"><p class="gb-eyebrow">' . esc_html( slgb_tt( 'acc.eyebrow' ) ) . '</p><h1 class="gb-h2">' . esc_html( slgb_tt( 'o.confirm.h' ) ) . '</h1><p class="gb-acc__lead">' . esc_html( slgb_tt( 's.confirm.p' ) ) . '</p></div><div class="gb-box gb-signin" data-signin data-confirm>'
			. ( $who ? '<p class="gb-acc__who">' . slgb_icon( 'user' ) . '<span>' . esc_html( slgb_tt( 'acc.as', array( 'n' => $who ) ) ) . '</span><button type="button" class="gb-link" data-logout>' . esc_html( slgb_tt( 'acc.notyou' ) ) . '</button></p>' : '' )
			. '<div data-signin-body></div></div>';
		$h   .= '<div class="gb-acc__why"><ul>';
		foreach ( array( array( 'users', 'cf.1' ), array( 'wallet', 'cf.2' ), array( 'back', 'cf.3' ), array( 'truck', 'cf.4' ) ) as $x ) {
			$h .= '<li><span class="gb-acc__ic">' . slgb_icon( $x[0] ) . '</span><div><b>' . esc_html( slgb_tt( $x[1] ) ) . '</b><span>' . esc_html( slgb_tt( $x[1] . 'p' ) ) . '</span></div></li>';
		}
		return $h . '</ul><p class="gb-hint">' . slgb_icon( 'lock' ) . ' ' . esc_html( slgb_tt( 'cf.private' ) ) . '</p></div></div></div></section>';
	}

	$u      = get_userdata( $uid );
	$first  = slgb_user_first( $uid );
	$all    = array_values( array_filter( slgb_user_orders( $uid ), function ( $o ) {
		return ! ( $o->has_status( 'cancelled' ) && ! slgb_o_paid( $o ) ); // abandoned payment attempts are noise
	} ) );
	$groups = array( 'active' => array(), 'done' => array(), 'ended' => array() );
	$due    = array();
	$held   = 0;
	$saved  = 0;
	$refund = 0;
	foreach ( $all as $o ) {
		$st = slgb_o_state( $o )[0];
		if ( in_array( $st, array( 'wait', 'pay', 'ready', 'ship', 'unpaid' ), true ) ) {
			$groups['active'][] = $o;
		} elseif ( 'done' === $st ) {
			$groups['done'][] = $o;
		} else {
			$groups['ended'][] = $o;
		}
		if ( 'pay' === $st ) {
			$due[] = $o;
		}
		if ( in_array( $st, array( 'wait', 'pay', 'ready', 'ship' ), true ) ) {
			$held += slgb_o_net( $o );
		}
		if ( in_array( $st, array( 'ready', 'ship', 'done' ), true ) ) {
			$d = slgb_deal( (int) $o->get_meta( '_slgb_deal' ) );
			if ( $d && $d['mkt'] > slgb_o_unit( $o ) ) {
				$saved += ( $d['mkt'] - slgb_o_unit( $o ) ) * (int) $o->get_meta( '_slgb_qty' );
			}
		}
		$refund += slgb_o_refunded( $o, true );
	}
	$tab = in_array( $tab, array( 'orders', 'alerts', 'profile', 'privacy' ), true ) ? $tab : 'orders';
	if ( isset( $_GET['tab'] ) && in_array( $_GET['tab'], array( 'orders', 'alerts', 'profile', 'privacy' ), true ) ) { // phpcs:ignore
		$tab = sanitize_key( $_GET['tab'] ); // phpcs:ignore
	}

	// Profile header
	$avatar = (string) get_user_meta( $uid, 'gb_sl_avatar', true );
	$h .= '<div class="gb-acc__hero"><div class="gb-acc__me"><span class="gb-acc__av">' . ( $avatar ? '<img src="' . esc_url( $avatar ) . '" alt="">' : esc_html( mb_strtoupper( mb_substr( $first ? $first : 'S', 0, 1 ) ) ) ) . '</span>'
		. '<div><p class="gb-eyebrow">' . esc_html( slgb_tt( 'acc.eyebrow' ) ) . '</p><h1>' . esc_html( $first ? slgb_tt( 'acc.hi', array( 'n' => $first ) ) : slgb_tt( 'acc.hi0' ) ) . '</h1>'
		. '<p>' . esc_html( slgb_mask_phone( slgb_user_phone( $uid ) ) ) . ' · ' . esc_html( slgb_tt( 'acc.since', array( 'd' => slgb_date( strtotime( $u->user_registered ), null, true ) ) ) ) . '</p></div></div>'
		. '<div class="gb-acc__hbtn"><a class="gb-btn gb-btn--gold gb-btn--sm" href="' . esc_url( slgb_url( 'deals' ) ) . '">' . slgb_icon( 'tag' ) . esc_html( slgb_tt( 'o.empty.b' ) ) . '</a><button class="gb-btn gb-btn--ghost gb-btn--sm" type="button" data-logout>' . esc_html( slgb_tt( 'o.signout' ) ) . '</button></div></div>';

	$h .= slgb_r_paybanner( $all ? $all[0] : null );

	foreach ( $due as $o ) {
		$GLOBALS['slgb_ctx'] = array( 'pct' => (int) $o->get_meta( '_slgb_pct' ) );
		$dd  = slgb_deal( (int) $o->get_meta( '_slgb_deal' ) );
		$h  .= '<div class="gb-due">' . slgb_icon( 'clock' ) . '<p>' . slgb_t( 'acc.due', array( 'tk' => slgb_tk( slgb_o_due( $o ) ), 'deal' => esc_html( $dd ? slgb_deal_title( $dd ) : 'GB-' . $o->get_id() ), 'date' => slgb_date( (int) $o->get_meta( '_slgb_bal_due' ) ) ) ) . '</p><button class="gb-btn gb-btn--pri gb-btn--sm" type="button" data-pay data-order="' . $o->get_id() . '">' . slgb_icon( 'lock' ) . esc_html( slgb_tt( 'o.paynow', array( 'tk' => slgb_tk( slgb_o_due( $o ) ) ) ) ) . '</button></div>';
	}
	unset( $GLOBALS['slgb_ctx'] );

	$h .= '<div class="gb-stats gb-acc__stats">'
		. '<div class="gb-stat"><span class="gb-stat__ic">' . slgb_icon( 'bag' ) . '</span><b>' . slgb_num( count( $groups['active'] ) ) . '</b><span>' . esc_html( slgb_tt( 'acc.s.active' ) ) . '</span></div>'
		. '<div class="gb-stat"><span class="gb-stat__ic">' . slgb_icon( 'wallet' ) . '</span><b>' . slgb_tk( $held ) . '</b><span>' . esc_html( slgb_tt( 'acc.s.held' ) ) . '</span></div>'
		. '<div class="gb-stat"><span class="gb-stat__ic">' . slgb_icon( 'tag' ) . '</span><b>' . slgb_tk( $saved ) . '</b><span>' . esc_html( slgb_tt( 'acc.s.saved' ) ) . '</span></div>'
		. '<div class="gb-stat"><span class="gb-stat__ic">' . slgb_icon( 'back' ) . '</span><b>' . slgb_tk( $refund ) . '</b><span>' . esc_html( slgb_tt( 'acc.s.ref' ) ) . '</span></div></div>';

	// Tabs
	$tabs = array( 'orders' => array( 'bag', 'acc.t.orders', count( $all ) ), 'alerts' => array( 'bell', 'acc.t.alerts', -1 ), 'profile' => array( 'users', 'acc.t.profile', -1 ), 'privacy' => array( 'lock', 'acc.t.privacy', -1 ) );
	$h   .= '<div class="gb-acc__tabs gb-tabs" role="tablist">';
	foreach ( $tabs as $k => $t ) {
		$h .= '<button type="button" role="tab" class="gb-tab" data-atab="' . $k . '" aria-selected="' . ( $k === $tab ? 'true' : 'false' ) . '">' . slgb_icon( $t[0] ) . '<span>' . esc_html( slgb_tt( $t[1] ) ) . '</span>' . ( $t[2] > 0 ? ' <span class="gb-tab__n">' . slgb_num( $t[2] ) . '</span>' : '' ) . '</button>';
	}
	$h .= '</div>';

	// Orders
	$h .= '<div class="gb-acc__panel" data-apanel="orders"' . ( 'orders' === $tab ? '' : ' hidden' ) . '>';
	if ( ! $all ) {
		$h .= '<div class="gb-empty2">' . slgb_icon( 'bag' ) . '<b>' . esc_html( slgb_tt( 'o.empty' ) ) . '</b><a class="gb-btn gb-btn--pri gb-btn--sm" href="' . esc_url( slgb_url( 'deals' ) ) . '">' . esc_html( slgb_tt( 'o.empty.b' ) ) . '</a></div>';
	} else {
		$h .= '<div class="gb-chips gb-acc__f" role="group">';
		foreach ( array( 'all' => array( 'acc.f.all', count( $all ) ), 'active' => array( 'acc.f.active', count( $groups['active'] ) ), 'done' => array( 'acc.f.done', count( $groups['done'] ) ), 'ended' => array( 'acc.f.ended', count( $groups['ended'] ) ) ) as $k => $f ) {
			if ( 'all' !== $k && ! $f[1] ) {
				continue;
			}
			$h .= '<button class="gb-chip" type="button" data-ofilter="' . $k . '" aria-pressed="' . ( 'all' === $k ? 'true' : 'false' ) . '">' . esc_html( slgb_tt( $f[0] ) ) . ' · ' . slgb_num( $f[1] ) . '</button>';
		}
		$h .= '</div><div class="gb-orders">';
		foreach ( array( 'active', 'done', 'ended' ) as $g ) {
			foreach ( $groups[ $g ] as $o ) {
				$h .= str_replace( '<article class="gb-order ', '<article data-og="' . $g . '" class="gb-order ', slgb_r_order( $o ) );
			}
		}
		$h .= '</div>';
	}
	$h .= '</div>';

	// Alerts: watched deals + voted requests
	$h .= '<div class="gb-acc__panel" data-apanel="alerts"' . ( 'alerts' === $tab ? '' : ' hidden' ) . '><div class="gb-acc__two"><div class="gb-box"><h3 class="gb-acc__h3">' . slgb_icon( 'bell' ) . esc_html( slgb_tt( 'acc.watch.h' ) ) . '</h3>';
	$watch = array_filter( array_map( 'slgb_deal', slgb_user_watches( $uid ) ) );
	if ( $watch ) {
		$h .= '<div class="gb-mini-list">';
		foreach ( $watch as $d ) {
			$h .= '<a class="gb-mini-i" href="' . esc_url( slgb_url( 'deal', $d['id'] ) ) . '">' . slgb_r_art( $d ) . '</div><div><b>' . esc_html( slgb_deal_title( $d ) ) . '</b><span>' . esc_html( slgb_tt( 'soon' === $d['state'] ? 'deal.soon' : ( slgb_deal_open( $d ) ? 'acc.watch.open' : 'deal.ended' ) ) ) . '</span></div></a>';
		}
		$h .= '</div>';
	} else {
		$h .= '<p class="gb-hint">' . esc_html( slgb_tt( 'acc.watch.none' ) ) . ' <a href="' . esc_url( add_query_arg( 'tab', 'soon', slgb_url( 'deals' ) ) ) . '">' . esc_html( slgb_tt( 'all.soon' ) ) . '</a></p>';
	}
	$h .= '</div><div class="gb-box"><h3 class="gb-acc__h3">' . slgb_icon( 'up' ) . esc_html( slgb_tt( 'acc.votes.h' ) ) . '</h3>';
	$voted = array_filter( slgb_requests( 60 ), function ( $r ) use ( $uid ) {
		return in_array( (int) $r['id'], slgb_user_votes( $uid ), true );
	} );
	$h .= $voted ? slgb_r_reqlist( array_values( $voted ) ) : '<p class="gb-hint">' . esc_html( slgb_tt( 'acc.votes.none' ) ) . ' <a href="' . esc_url( slgb_url( 'requests' ) ) . '">' . esc_html( slgb_tt( 'title.req' ) ) . '</a></p>';
	$h .= '</div></div></div>';

	// Profile & address
	$a     = slgb_last_address( $uid );
	$a     = is_array( $a ) ? $a : array();
	$email = (string) $u->user_email;
	$email = false !== strpos( $email, '@phone.' ) ? '' : $email;
	$opts  = '';
	foreach ( slgb_districts() as $en => $bn ) {
		$opts .= '<option value="' . esc_attr( $en ) . '"' . selected( isset( $a['district'] ) ? $a['district'] : 'Dhaka', $en, false ) . '>' . esc_html( 'bn' === slgb_lang() ? $bn : $en ) . '</option>';
	}
	$h .= '<div class="gb-acc__panel" data-apanel="profile"' . ( 'profile' === $tab ? '' : ' hidden' ) . '><form class="gb-box gb-acc__form" id="gb-profile" novalidate>'
		. '<p class="gb-hint">' . esc_html( slgb_tt( 'acc.prof.p' ) ) . '</p><div class="gb-acc__grid">'
		. '<div class="gb-field"><label for="pf-name">' . esc_html( slgb_tt( 's.name' ) ) . '</label><input id="pf-name" name="name" autocomplete="name" value="' . esc_attr( isset( $a['name'] ) ? $a['name'] : $first ) . '"></div>'
		. '<div class="gb-field"><label for="pf-email">' . esc_html( slgb_tt( 'acc.email' ) ) . '</label><input id="pf-email" name="email" type="email" autocomplete="email" value="' . esc_attr( $email ) . '" placeholder="' . esc_attr( slgb_tt( 'acc.email.p' ) ) . '"></div>'
		. '<div class="gb-field"><label for="pf-di">' . esc_html( slgb_tt( 's.district' ) ) . '</label><select id="pf-di" name="district">' . $opts . '</select></div>'
		. '<div class="gb-field"><label for="pf-ar">' . esc_html( slgb_tt( 's.area' ) ) . '</label><input id="pf-ar" name="area" value="' . esc_attr( isset( $a['area'] ) ? $a['area'] : '' ) . '"></div>'
		. '<div class="gb-field gb-acc__wide"><label for="pf-ad">' . esc_html( slgb_tt( 's.addr' ) ) . '</label><input id="pf-ad" name="addr" autocomplete="street-address" value="' . esc_attr( isset( $a['addr'] ) ? $a['addr'] : '' ) . '"></div></div>'
		. ( slgb_opt( 'pickup' ) ? '<label class="gb-check"><input type="checkbox" name="pickup" value="1"' . checked( ! empty( $a['pickup'] ), true, false ) . '><span>' . esc_html( slgb_tt( 's.pickup' ) ) . '</span></label>' : '' )
		. '<button class="gb-btn gb-btn--pri" type="submit">' . esc_html( slgb_tt( 'acc.save' ) ) . '</button></form></div>';

	// Sign-in & privacy
	$g  = get_user_meta( $uid, 'gb_sl_google_id', true );
	$fb = get_user_meta( $uid, 'gb_sl_facebook_id', true );
	$h .= '<div class="gb-acc__panel" data-apanel="privacy"' . ( 'privacy' === $tab ? '' : ' hidden' ) . '><div class="gb-acc__two">'
		. '<div class="gb-box"><h3 class="gb-acc__h3">' . slgb_icon( 'lock' ) . esc_html( slgb_tt( 'acc.signin.h' ) ) . '</h3><ul class="gb-acc__ways">'
		. '<li><span class="gb-acc__ic">' . slgb_icon( 'phone' ) . '</span><div><b>' . esc_html( slgb_tt( 's.phone' ) ) . '</b><span>' . esc_html( slgb_mask_phone( slgb_user_phone( $uid ) ) ) . '</span></div><span class="gb-pill">' . slgb_icon( 'check' ) . esc_html( slgb_tt( 'acc.verified' ) ) . '</span></li>';
	if ( slgb_social_providers() || $g || $fb ) {
		foreach ( array( 'google' => array( 'Google', $g ), 'facebook' => array( 'Facebook', $fb ) ) as $p => $x ) {
			$h .= '<li><span class="gb-acc__ic">' . ( 'facebook' === $p ? slgb_icon( 'fb' ) : '<b style="font-size:.95rem">G</b>' ) . '</span><div><b>' . $x[0] . '</b><span>' . esc_html( slgb_tt( $x[1] ? 'acc.linked' : 'acc.notlinked' ) ) . '</span></div>' . ( $x[1] ? '<span class="gb-pill">' . slgb_icon( 'check' ) . esc_html( slgb_tt( 'acc.on' ) ) . '</span>' : '' ) . '</li>';
		}
	}
	$h .= '</ul></div><div class="gb-box"><h3 class="gb-acc__h3">' . slgb_icon( 'shield' ) . esc_html( slgb_tt( 'acc.priv.h' ) ) . '</h3>'
		. '<label class="gb-switch"><input type="checkbox" data-pref="show_name"' . checked( ! get_user_meta( $uid, 'slgb_hide_name', true ), true, false ) . '><span class="gb-switch__s"></span><span><b>' . esc_html( slgb_tt( 'acc.pr.name' ) ) . '</b><small>' . esc_html( slgb_tt( 'acc.pr.name.p' ) ) . '</small></span></label>'
		. '<label class="gb-switch"><input type="checkbox" data-pref="offers"' . checked( (bool) get_user_meta( $uid, 'slgb_offers', true ), true, false ) . '><span class="gb-switch__s"></span><span><b>' . esc_html( slgb_tt( 'acc.pr.offers' ) ) . '</b><small>' . esc_html( slgb_tt( 'acc.pr.offers.p' ) ) . '</small></span></label>'
		. '<div class="gb-acc__del"><b>' . esc_html( slgb_tt( 'acc.del.h' ) ) . '</b><p class="gb-hint">' . esc_html( slgb_tt( 'acc.del.p' ) ) . '</p><button class="gb-btn gb-btn--ghost gb-btn--sm" type="button" data-delreq' . ( get_user_meta( $uid, 'slgb_delete_requested', true ) ? ' disabled>' . esc_html( slgb_tt( 'acc.del.sent' ) ) : '>' . esc_html( slgb_tt( 'acc.del.b' ) ) ) . '</button></div>'
		. '</div></div></div>';

	return $h . '</div></section>';
}

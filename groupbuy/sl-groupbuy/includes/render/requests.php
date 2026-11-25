<?php
/**
 * Requests page: most-wanted list with votes + the request form.
 */
defined( 'ABSPATH' ) || exit;

function slgb_page_requests() {
	$reqs = slgb_requests( 60 );
	$h    = '<section class="gb-sec"><div class="gb-wrap"><div class="gb-head"><div><p class="gb-eyebrow">' . esc_html( slgb_tt( 'r.eyebrow' ) ) . '</p><h1 class="gb-h2">' . esc_html( slgb_tt( 'r.h' ) ) . '</h1><p>' . esc_html( slgb_tt( 'r.p' ) ) . '</p></div></div>';
	$h   .= '<div class="gb-reqgrid"><div>' . ( $reqs ? slgb_r_reqlist( $reqs ) : '<div class="gb-safety" style="background:var(--surface);border-color:var(--line)">' . slgb_icon( 'chat' ) . '<p>' . esc_html( slgb_tt( 'r.empty' ) ) . '</p></div>' ) . '</div>';
	$h   .= '<form class="gb-box gb-stack" id="gb-reqform" novalidate>'
		. '<h3 style="font-family:var(--sans);font-weight:700;font-size:1.1rem">' . esc_html( slgb_tt( 'r.form.h' ) ) . '</h3>'
		. '<div class="gb-field"><label for="rq-what">' . esc_html( slgb_tt( 'r.form.what' ) ) . '</label><input id="rq-what" name="what" required maxlength="140" placeholder="' . esc_attr( slgb_tt( 'r.form.what.p' ) ) . '"></div>'
		. '<div class="gb-field"><label for="rq-link">' . esc_html( slgb_tt( 'r.form.link' ) ) . '</label><input id="rq-link" name="link" type="url" inputmode="url" placeholder="' . esc_attr( slgb_tt( 'r.form.link.p' ) ) . '"></div>'
		. '<div class="gb-field"><label for="rq-price">' . esc_html( slgb_tt( 'r.form.price' ) ) . '</label><input id="rq-price" name="price" inputmode="numeric" placeholder="' . esc_attr( slgb_tt( 'r.form.price.p' ) ) . '"></div>'
		. '<div class="gb-field"><label for="rq-note">' . esc_html( slgb_tt( 'r.form.note' ) ) . '</label><textarea id="rq-note" name="note" maxlength="1000" placeholder="' . esc_attr( slgb_tt( 'r.form.note.p' ) ) . '"></textarea></div>'
		. '<button class="gb-btn gb-btn--pri gb-btn--block" type="submit">' . esc_html( slgb_tt( 'r.form.send' ) ) . '</button>'
		. '<p class="gb-hint">' . esc_html( slgb_tt( 'r.form.how' ) ) . '</p></form></div>';
	return $h . '</div></section>';
}

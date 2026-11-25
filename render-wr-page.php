<?php
/**
 * Renders the new warranty-register page code the way the live site does:
 * the_content (wpautop + shortcode_unautop + do_shortcode) with the REAL
 * [aun_warranty_form] and [aun_app_callout], and stand-ins for the Flatsome
 * shortcodes that print Flatsome's own markup (copied from the live page).
 *   wp eval-file tests/render-wr-page.php <page.txt> <out.html> [bn]
 */
$src  = $args[0];
$out  = $args[1];
$lang = $args[2] ?? 'en';
add_filter( 'slb_wr_language', function () use ( $lang ) { return 'bn' === $lang ? 'bn' : 'en'; } );
// The same sample shop and model lists the form dump uses (removed again below).
global $wpdb;
$made = array();
foreach ( array( 'AUN A30C Pro', 'AUN A45 Pro', 'AUN U002 Pro' ) as $m ) {
    if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}slb_products WHERE name = %s", $m ) ) ) {
        $wpdb->insert( "{$wpdb->prefix}slb_products", array( 'name' => $m ) ); $made[] = array( 'slb_products', (int) $wpdb->insert_id );
    }
}
foreach ( array( array( 'Computer Village', 'IDB Bhaban, Dhaka' ), array( 'Tech Plus', 'Multiplan Center, Dhaka' ) ) as $d ) {
    if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}slb_distributors WHERE name = %s", $d[0] ) ) ) {
        $wpdb->insert( "{$wpdb->prefix}slb_distributors", array( 'name' => $d[0], 'address' => $d[1] ) ); $made[] = array( 'slb_distributors', (int) $wpdb->insert_id );
    }
}
register_shutdown_function( function () use ( $made ) {
    global $wpdb;
    foreach ( $made as $x ) { $wpdb->delete( $wpdb->prefix . $x[0], array( 'id' => $x[1] ) ); }
} );
$GLOBALS['fs_n'] = 1000;
function fs_id() { return ++$GLOBALS['fs_n']; }
function fs_fix( $c ) { return strtr( (string) $c, array( '<p>[' => '[', ']</p>' => ']', ']<br />' => ']' ) ); }
function fs_pad( $sel, $a, $key, $prop ) {
    $base = $a[ $key . '__sm' ] ?? ( $a[ $key ] ?? '' );
    $lg   = $a[ $key ] ?? '';
    $css  = '';
    if ( '' !== $base ) { $css .= "$sel { $prop: $base; }\n"; }
    if ( '' !== $lg ) { $css .= "@media (min-width:550px) { $sel { $prop: $lg; } }\n"; }
    return $css;
}
add_shortcode( 'section', function ( $a, $c ) {
    $a  = (array) $a; $id = 'section_' . fs_id();
    $p  = $a['padding'] ?? '30px'; $ps = $a['padding__sm'] ?? $p;
    $bg = isset( $a['bg_color'] ) ? "background-color: {$a['bg_color']};" : '';
    $cls = isset( $a['class'] ) ? ' ' . $a['class'] : '';
    return "<section class=\"section$cls\" id=\"$id\"><div class=\"section-bg fill\"></div><div class=\"section-content relative\">"
        . do_shortcode( fs_fix( $c ) ) . "</div><style>#$id { padding-top: $ps; padding-bottom: $ps; $bg }\n@media (min-width:550px) { #$id { padding-top: $p; padding-bottom: $p; } }</style></section>";
} );
add_shortcode( 'ux_text', function ( $a, $c ) {
    $a = (array) $a; $id = 'text-' . fs_id();
    $al = isset( $a['text_align'] ) ? "<style>#$id { text-align: {$a['text_align']}; }</style>" : '';
    return "<div id=\"$id\" class=\"text\">" . do_shortcode( fs_fix( $c ) ) . $al . '</div>';
} );
add_shortcode( 'gap', function ( $a ) {
    $a = (array) $a; $id = 'gap-' . fs_id();
    return "<div id=\"$id\" class=\"gap-element clearfix\" style=\"display:block; height:auto;\"><style>" . fs_pad( "#$id", $a, 'height', 'padding-top' ) . '</style></div>';
} );
foreach ( array( 'row', 'row_inner' ) as $tag ) {
    add_shortcode( $tag, function ( $a, $c ) {
        $a = (array) $a; $id = 'row-' . fs_id();
        $cls = 'row';
        if ( ! empty( $a['style'] ) ) { $cls .= ' row-' . $a['style']; }
        if ( ! empty( $a['v_align'] ) ) { $cls .= ' align-' . $a['v_align']; }
        if ( ! empty( $a['class'] ) ) { $cls .= ' ' . $a['class']; }
        return "<div class=\"$cls\" id=\"$id\">" . do_shortcode( fs_fix( $c ) ) . '</div>';
    } );
}
foreach ( array( 'col', 'col_inner' ) as $tag ) {
    add_shortcode( $tag, function ( $a, $c ) {
        $a = (array) $a; $id = 'col-' . fs_id();
        $s = $a['span'] ?? '12'; $sm = $a['span__sm'] ?? '12';
        $cls = "col medium-$s small-$sm large-$s" . ( ! empty( $a['class'] ) ? ' ' . $a['class'] : '' );
        $in  = 'col-inner' . ( ! empty( $a['align'] ) ? ' text-' . $a['align'] : '' );
        $st  = isset( $a['bg_color'] ) ? " style=\"background-color:{$a['bg_color']};\"" : '';
        $css = isset( $a['padding'] ) ? '<style>' . fs_pad( "#$id > .col-inner", $a, 'padding', 'padding' ) . '</style>' : '';
        return "<div id=\"$id\" class=\"$cls\"><div class=\"$in\"$st>" . do_shortcode( fs_fix( $c ) ) . "</div>$css</div>";
    } );
}
add_shortcode( 'ux_html', function ( $a, $c ) { return do_shortcode( fs_fix( $c ) ); } );
add_shortcode( 'divider', function ( $a ) {
    $a = (array) $a;
    return '<div class="is-divider divider clearfix" style="max-width:' . ( $a['width'] ?? '30px' ) . ';background-color:' . ( $a['color'] ?? '' ) . ';"></div>';
} );
$page = file_get_contents( $src );
$html = apply_filters( 'the_content', $page );
file_put_contents( $out, $html );
echo 'rendered ' . strlen( $html ) . " bytes; form: " . ( false !== strpos( $html, 'class="slb-wr"' ) ? 'yes' : 'NO' )
    . '; callout: ' . ( false !== strpos( $html, 'aun-cta' ) ? 'yes' : 'NO' )
    . '; leftover shortcodes: ' . preg_match_all( '/\[(\/?)(section|row|col|ux_|gap|aun_)/', $html ) . "\n";

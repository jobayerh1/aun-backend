<?php
/**
 * Writes the real [aun_warranty_form] HTML and its footer script for the browser check.
 * Run:  WR_LANG=bn php -c php.ini wp-cli.phar --path=site eval-file tests/dump-wr-form.php --skip-themes
 */
$lang = getenv( 'WR_LANG' ) === 'bn' ? 'bn' : 'en';
add_filter( 'slb_wr_language', function () use ( $lang ) { return $lang; } );
global $wpdb;
// A realistic shop and model list for the selects.
$made = [];
foreach ( [ 'AUN A30C Pro', 'AUN A45 Pro', 'AUN U002 Pro' ] as $m ) {
	if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}slb_products WHERE name = %s", $m ) ) ) {
		$wpdb->insert( "{$wpdb->prefix}slb_products", [ 'name' => $m ] ); $made[] = [ 'slb_products', (int) $wpdb->insert_id ];
	}
}
foreach ( [ [ 'Computer Village', 'IDB Bhaban, Dhaka' ], [ 'Tech Plus', 'Multiplan Center, Dhaka' ] ] as $d ) {
	if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}slb_distributors WHERE name = %s", $d[0] ) ) ) {
		$wpdb->insert( "{$wpdb->prefix}slb_distributors", [ 'name' => $d[0], 'address' => $d[1] ] ); $made[] = [ 'slb_distributors', (int) $wpdb->insert_id ];
	}
}
$html = do_shortcode( '[aun_warranty_form]' );
ob_start(); do_action( 'wp_footer' ); $foot = ob_get_clean();
preg_match( '#<script[^>]*>\s*/\* slb-wr-form.*?</script>#s', $foot, $m );
foreach ( $made as $x ) { $wpdb->delete( $wpdb->prefix . $x[0], [ 'id' => $x[1] ] ); }
$dir = __DIR__ . '/out';
file_put_contents( "$dir/wr-form-$lang.html", $html );
file_put_contents( "$dir/wr-script.html", $m[0] ?? '' );
echo "form " . strlen( $html ) . " bytes, script " . strlen( $m[0] ?? '' ) . " bytes\n";

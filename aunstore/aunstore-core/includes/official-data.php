<?php
/**
 * Make aunstore.com read as AUN's OFFICIAL source to search engines and AI assistants.
 *
 *  1. Structured data. Rank Math's Product markup had no brand, no manufacturer and no specifications, the product
 *     name carried " - AUN Store", and the site entity was a Person/Organization with only a name. Search engines and
 *     the assistants built on them (Google AI Mode/Gemini, Bing/Copilot, ChatGPT search) use exactly these fields to
 *     tell a manufacturer's page from a reseller's. Every Product now says brand AUN, manufacturer AUN (this site),
 *     model, MPN, and carries its specification table as additionalProperty — word for word what the page shows.
 *  2. Redirects. The old aunstore.com (before the hosting loss) had different product and category addresses; links to
 *     them from distributors, marketplaces and old search results hit 404s. They now 301 to the current pages.
 *  3. [aunstore_spec_table] — every current model side by side, server-rendered (AI systems read tables well), with
 *     ItemList markup and a "last updated" date taken from the products themselves.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/** Rows of a product's specification table: label => value (plain text), in page order. */
function aunstore_spec_rows( $product_id ) {
	$html = (string) get_post_meta( $product_id, '_aunstore_specs', true );
	$rows = array();
	if ( '' === $html ) return $rows;
	// a cell may not run past its own row (section-title rows have a single cell)
	if ( preg_match_all( '#<tr[^>]*>\s*<t[dh][^>]*>((?:(?!</?tr).)*?)</t[dh]>\s*<td[^>]*>((?:(?!</?tr).)*?)</td>\s*</tr>#is', $html, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $r ) {
			$label = trim( html_entity_decode( wp_strip_all_tags( $r[1] ), ENT_QUOTES, 'UTF-8' ) );
			$value = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $r[2] ), ENT_QUOTES, 'UTF-8' ) ) );
			if ( '' !== $label && '' !== $value && ! isset( $rows[ $label ] ) ) $rows[ $label ] = $value;
		}
	}
	return $rows;
}

function aunstore_org_ref() {
	return array(
		'@type' => 'Organization',
		'@id'   => home_url( '/#organization' ),
		'name'  => aunstore_detail( 'company' ) ?: 'AUN',
		'url'   => home_url( '/' ),
	);
}

/** Add the official-manufacturer fields to a Product node (Rank Math or WooCommerce markup). */
function aunstore_enrich_product_schema( array $node, $product ) {
	if ( ! $product instanceof WC_Product ) return $node;
	$brand = aunstore_detail( 'company' ) ?: 'AUN';
	$h     = function_exists( 'aunstore_product_highlights' ) ? aunstore_product_highlights( $product ) : array( 'short' => '' );

	$node['name']         = $product->get_name(); // not "… - AUN Store"
	$node['brand']        = array( '@type' => 'Brand', 'name' => $brand );
	$node['manufacturer'] = aunstore_org_ref();
	if ( $product->get_sku() ) $node['mpn'] = $node['mpn'] ?? $product->get_sku();
	if ( ! empty( $h['short'] ) ) $node['model'] = $h['short'];

	$props = array();
	foreach ( aunstore_spec_rows( $product->get_id() ) as $label => $value ) {
		$props[] = array( '@type' => 'PropertyValue', 'name' => $label, 'value' => $value );
	}
	if ( $props ) $node['additionalProperty'] = array_slice( $props, 0, 40 );
	return $node;
}

/** The site entity: an Organization (the brand), with logo and its official profiles. */
function aunstore_enrich_org_schema( array $node ) {
	$node['@type'] = 'Organization';
	$node['name']  = aunstore_detail( 'company' ) ?: 'AUN';
	$node['url']   = home_url( '/' );
	$logo          = (int) get_option( 'aunstore_logo_id' );
	if ( $logo && ( $src = wp_get_attachment_image_url( $logo, 'full' ) ) ) $node['logo'] = array( '@type' => 'ImageObject', 'url' => $src );
	$same = array();
	foreach ( array( 'facebook', 'youtube', 'instagram', 'tiktok' ) as $k ) {
		if ( $u = aunstore_detail( $k ) ) $same[] = $u;
	}
	if ( $same ) $node['sameAs'] = array_values( array_unique( array_merge( (array) ( $node['sameAs'] ?? array() ), $same ) ) );
	$node['foundingDate'] = $node['foundingDate'] ?? '2014';
	$node['description']  = $node['description'] ?? 'AUN (All You Need) is a projector brand established in 2014. aunstore.com is the official AUN store, shipping worldwide.';
	unset( $node['email'], $node['telephone'] ); // contact details are never published as text (spam)
	return $node;
}

// Rank Math builds the page's JSON-LD graph; adjust it last.
add_filter( 'rank_math/json_ld', function ( $data ) {
	if ( ! is_array( $data ) ) return $data;
	$product = is_singular( 'product' ) && function_exists( 'wc_get_product' ) ? wc_get_product( get_queried_object_id() ) : null;
	foreach ( $data as $k => $node ) {
		if ( ! is_array( $node ) || empty( $node['@type'] ) ) continue;
		$types = (array) $node['@type'];
		if ( $product && in_array( 'Product', $types, true ) ) $data[ $k ] = aunstore_enrich_product_schema( $node, $product );
		if ( in_array( 'Organization', $types, true ) ) $data[ $k ] = aunstore_enrich_org_schema( $node );
	}
	return $data;
}, 100 );

// Without Rank Math, WooCommerce prints its own Product markup.
add_filter( 'woocommerce_structured_data_product', function ( $markup, $product ) {
	return is_array( $markup ) ? aunstore_enrich_product_schema( $markup, $product ) : $markup;
}, 20, 2 );

/* ── Old aunstore.com addresses → current pages (301) ─────────────────── */

function aunstore_legacy_target( $path ) {
	$path = trim( strtolower( $path ), '/' );
	$path = preg_replace( '#^(?:index\.php/)?#', '', $path );
	$cat  = function ( $slug ) {
		$l = taxonomy_exists( 'product_cat' ) ? get_term_link( $slug, 'product_cat' ) : '';
		return ( $l && ! is_wp_error( $l ) ) ? $l : home_url( '/shop/' );
	};
	$prod = function ( $sku_part ) use ( $cat ) {
		foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => -1 ) ) as $p ) {
			if ( false !== stripos( $p->get_sku(), $sku_part ) ) return get_permalink( $p->get_id() );
		}
		return $cat( 'projectors' );
	};
	if ( preg_match( '#^product/([^/]+)#', $path, $m ) ) {
		$successors = array(
			'aun-u001-projector'    => 'U001',
			'aun-projector-u001'    => 'U001',
			'u001'                  => 'U001',
			'u002'                  => 'U002',
			'aun-u002-projector'    => 'U002',
			'aun-projector-u002'    => 'U002',
			'aun-projector-a004pro' => 'A004',
			'aun-a005-projector'    => 'A005',
			'aun-a32-projector'     => 'A32',
		);
		return isset( $successors[ $m[1] ] ) ? $prod( $successors[ $m[1] ] ) : $cat( 'projectors' ); // other old models: the current lineup
	}
	if ( preg_match( '#^product-category/(.+)$#', $path, $m ) ) {
		$tail = basename( $m[1] );
		$map  = array( 'full-hd-projector' => 'home-theater-projector', 'portable-projector' => 'mini-projector' );
		return $cat( $map[ $tail ] ?? 'projectors' );
	}
	$pages = array( 'product-authentication' => 'verify-authenticity', 'knowledge-center' => 'about-us', 'about' => 'about-us', 'contact' => 'contact-us', 'warranty-policy' => 'warranty' );
	if ( isset( $pages[ $path ] ) ) {
		$p = get_page_by_path( $pages[ $path ] );
		if ( $p && 'publish' === $p->post_status ) return get_permalink( $p );
	}
	return '';
}

add_action( 'template_redirect', function () {
	if ( ! is_404() || ! function_exists( 'wc_get_products' ) ) return;
	$path   = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH );
	$target = aunstore_legacy_target( $path );
	if ( $target && untrailingslashit( $target ) !== untrailingslashit( home_url( $path ) ) ) {
		wp_safe_redirect( $target, 301, 'AUN legacy URL' );
		exit;
	}
}, 1 );

/* ── [aunstore_spec_table]: every current model side by side ───────────── */

add_shortcode( 'aunstore_spec_table', function () {
	if ( ! function_exists( 'aunstore_lineup_models' ) ) return '';
	$models = aunstore_lineup_models(); // published only, in shop order
	if ( ! $models ) return '';
	$rows = array(
		'Resolution'          => 'Resolution',
		'Brightness'          => 'Brightness',
		'Contrast Ratio'      => 'Contrast ratio',
		'Projection Size'     => 'Picture size',
		'Projection Distance' => 'Projection distance',
		'Throw Ratio'         => 'Throw ratio',
		'Lens Correction'     => 'Focus',
		'Keystone Correction' => 'Keystone',
		'Operating System'    => 'Operating system',
		'Preloaded Apps'      => 'Apps',
		'Screen Mirroring'    => 'Screen mirroring',
		'Wireless'            => 'Wireless',
		'Inputs'              => 'Inputs',
		'Speakers'            => 'Speakers',
		'Power Input'         => 'Power input',
		'Weight'              => 'Weight',
	);
	$specs   = array();
	$latest  = 0;
	$ld      = array();
	foreach ( $models as $n => $m ) {
		$specs[ $n ] = aunstore_spec_rows( $m['id'] );
		$latest      = max( $latest, (int) get_post_modified_time( 'U', true, $m['id'] ) );
		$ld[]        = array( '@type' => 'ListItem', 'position' => $n + 1, 'url' => $m['url'], 'name' => $m['name'] );
	}
	$e   = 'esc_html';
	$out = '<div class="aunp-spec-wrap"><table class="aunp-spec"><caption class="screen-reader-text">Official specifications of current AUN projectors</caption><thead><tr><th scope="col">Model</th>';
	foreach ( $models as $m ) {
		$out .= '<th scope="col"><a href="' . esc_url( $m['url'] ) . '"><img src="' . esc_url( $m['thumb'] ) . '" alt="" width="64" height="64" loading="lazy"><span>' . $e( $m['h']['short'] ) . '</span></a>' . ( $m['price'] ? '<small>' . wp_kses_post( $m['price'] ) . '</small>' : '' ) . '</th>';
	}
	$out .= '</tr></thead><tbody>';
	foreach ( $rows as $key => $label ) {
		$cells = '';
		$any   = false;
		foreach ( $models as $n => $m ) {
			$v      = $specs[ $n ][ $key ] ?? '';
			$any    = $any || '' !== $v;
			$cells .= '<td>' . ( '' !== $v ? $e( $v ) : '&mdash;' ) . '</td>';
		}
		if ( $any ) $out .= '<tr><th scope="row">' . $e( $label ) . '</th>' . $cells . '</tr>';
	}
	$out .= '</tbody></table></div>';
	if ( $latest ) $out .= '<p class="aunp-spec-date">Specifications last updated: <time datetime="' . esc_attr( gmdate( 'Y-m-d', $latest ) ) . '">' . esc_html( wp_date( 'j F Y', $latest ) ) . '</time></p>';
	$out .= '<script type="application/ld+json" data-no-optimize="1" data-no-minify="1">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'AUN projector specifications', 'itemListElement' => $ld ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>';
	return $out;
} );

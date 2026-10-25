<?php
/**
 * The homepage banner, driven by the live catalogue.
 *
 * Every published projector can bring up to three slides: a real photo of a picture it projected, and the word the
 * headline ends on ("Get lost in the world of <word>"). Set them on the product's edit screen → "Homepage banner".
 * The slides follow the shop order; the card under each one shows that model's live name, figures, price and link.
 * A model that is unpublished, trashed or discontinued drops out of the banner by itself.
 * Products never edited there use the defaults below (the photos the site launched with).
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const AUNSTORE_HERO_META = '_aunstore_hero';

/** Headline words → [ tab label, icon ]. Any other word works too (label = the word, a play icon). */
function aunstore_hero_words() {
	return array(
		'cinema' => array( 'Movies', 'fa-film' ),
		'gaming' => array( 'Gaming', 'fa-gamepad' ),
		'sport'  => array( 'Sport', 'fa-futbol' ),
		'nature' => array( 'Nature', 'fa-leaf' ),
		'travel' => array( 'Travel', 'fa-plane' ),
		'music'  => array( 'Music', 'fa-music' ),
		'family' => array( 'Family', 'fa-people-roof' ),
		'kids'   => array( 'Kids', 'fa-child' ),
		'art'    => array( 'Art', 'fa-palette' ),
	);
}

/** Launch defaults by package key: [ original (BD) photo id, word ]. */
function aunstore_hero_defaults() {
	return array(
		'u001-pro' => array( array( 7957, 'cinema' ) ),
		'u002-pro' => array( array( 7948, 'nature' ), array( 7946, 'gaming' ) ),
	);
}

function aunstore_attachment_by_src( $src ) {
	$q = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => 1, 'meta_key' => '_aunstore_src_id', 'meta_value' => (string) $src ) );
	return $q ? (int) $q[0] : 0;
}

/** The banner rows a product brings: [ [ attachment id, word ], … ] — its own setting, else the launch default. */
function aunstore_product_hero_rows( $product_id ) {
	if ( metadata_exists( 'post', $product_id, AUNSTORE_HERO_META ) ) {
		$rows = get_post_meta( $product_id, AUNSTORE_HERO_META, true );
		return is_array( $rows ) ? array_values( $rows ) : array();
	}
	$key = (string) get_post_meta( $product_id, '_aunstore_package', true );
	$out = array();
	foreach ( aunstore_hero_defaults()[ $key ] ?? array() as $d ) {
		if ( $id = aunstore_attachment_by_src( $d[0] ) ) $out[] = array( $id, $d[1] );
	}
	return $out;
}

/**
 * Banner slides from the catalogue, in shop order: [ id, label, icon, word, by, model ].
 * Only published models — unless nothing is published yet (before launch), then every model, unlinked.
 *
 * @param array $all aunstore_lineup_models( true )
 */
function aunstore_hero_slides( $all, $max = 4 ) {
	$live   = array_values( array_filter( $all, function ( $m ) { return $m['live']; } ) );
	$words  = aunstore_hero_words();
	$slides = array();
	foreach ( $live ?: $all as $m ) {
		foreach ( aunstore_product_hero_rows( $m['id'] ) as $r ) {
			if ( count( $slides ) >= $max ) break 2;
			$id   = (int) ( $r[0] ?? 0 );
			$word = strtolower( trim( sanitize_text_field( (string) ( $r[1] ?? '' ) ) ) ) ?: 'cinema';
			if ( ! $id || ! wp_attachment_is_image( $id ) ) continue;
			$def      = $words[ $word ] ?? array( ucfirst( $word ), 'fa-play' );
			$slides[] = array( 'id' => $id, 'label' => $def[0], 'icon' => $def[1], 'word' => $word, 'by' => $m['h']['short'], 'model' => $m );
		}
	}
	return $slides;
}

/* ── Product edit screen: "Homepage banner" ─────────────────────────── */

add_action( 'add_meta_boxes_product', function () {
	add_meta_box( 'aunstore-hero', 'Homepage banner', 'aunstore_hero_metabox', 'product', 'side', 'default' );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && 'product' === get_post_type() ) wp_enqueue_media();
} );

function aunstore_hero_metabox( $post ) {
	wp_nonce_field( 'aunstore_hero', 'aunstore_hero_nonce' );
	$rows = aunstore_product_hero_rows( $post->ID );
	$rows = array_pad( array_slice( $rows, 0, 3 ), 3, array( 0, '' ) );
	echo '<p style="margin-top:0">Show this projector in the homepage banner with a <b>real photo of a picture it projected</b>. Leave all three empty to keep it out. Unpublished products never show.</p>';
	echo '<datalist id="aunstore-hero-words">';
	foreach ( array_keys( aunstore_hero_words() ) as $w ) echo '<option value="' . esc_attr( $w ) . '">';
	echo '</datalist>';
	foreach ( $rows as $i => $r ) {
		$id  = (int) ( $r[0] ?? 0 );
		$src = $id ? wp_get_attachment_image_url( $id, 'medium' ) : '';
		echo '<div class="aunstore-hero-row" style="margin:0 0 12px;padding:10px;border:1px solid #dcdcde;border-radius:6px">'
			. '<img src="' . esc_url( $src ) . '" alt="" style="display:' . ( $src ? 'block' : 'none' ) . ';width:100%;height:auto;margin-bottom:8px;border-radius:4px">'
			. '<input type="hidden" name="aunstore_hero[' . $i . '][0]" value="' . ( $id ?: '' ) . '">'
			. '<button type="button" class="button aunstore-hero-pick">' . ( $id ? 'Change photo' : 'Choose photo' ) . '</button> '
			. '<button type="button" class="button-link aunstore-hero-clear" style="color:#b32d2e;' . ( $id ? '' : 'display:none' ) . '">Remove</button>'
			. '<label style="display:block;margin-top:8px">Headline word <input type="text" list="aunstore-hero-words" name="aunstore_hero[' . $i . '][1]" value="' . esc_attr( $r[1] ?? '' ) . '" placeholder="cinema" style="width:100%"></label>'
			. '</div>';
	}
	echo '<p class="description">"Get lost in the world of <i>word</i>". The card under the photo shows this product’s live name, figures, price and link.</p>';
	?>
	<script>
	(function () {
		document.querySelectorAll('#aunstore-hero .aunstore-hero-row').forEach(function (row) {
			var input = row.querySelector('input[type=hidden]'), img = row.querySelector('img'), pick = row.querySelector('.aunstore-hero-pick'), clear = row.querySelector('.aunstore-hero-clear'), frame;
			pick.addEventListener('click', function () {
				if (!window.wp || !wp.media) return;
				frame = frame || wp.media({ title: 'Banner photo', library: { type: 'image' }, multiple: false, button: { text: 'Use this photo' } });
				frame.off('select').on('select', function () {
					var a = frame.state().get('selection').first().toJSON();
					input.value = a.id;
					img.src = (a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url);
					img.style.display = 'block'; clear.style.display = ''; pick.textContent = 'Change photo';
				});
				frame.open();
			});
			clear.addEventListener('click', function () { input.value = ''; img.style.display = 'none'; clear.style.display = 'none'; pick.textContent = 'Choose photo'; });
		});
	})();
	</script>
	<?php
}

add_action( 'save_post_product', function ( $post_id ) {
	if ( ! isset( $_POST['aunstore_hero_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aunstore_hero_nonce'] ) ), 'aunstore_hero' ) ) return;
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) return;
	$rows = array();
	foreach ( (array) wp_unslash( $_POST['aunstore_hero'] ?? array() ) as $r ) {
		$id = absint( $r[0] ?? 0 );
		if ( $id && wp_attachment_is_image( $id ) ) $rows[] = array( $id, strtolower( trim( sanitize_text_field( (string) ( $r[1] ?? '' ) ) ) ) ?: 'cinema' );
	}
	update_post_meta( $post_id, AUNSTORE_HERO_META, $rows ); // saved even when empty: "not in the banner"
} );

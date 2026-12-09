<?php
/**
 * Shared facts and links for everything this plugin renders.
 *
 * ONE SWITCH. Settings → AUN Care App → "The app is live on Google Play".
 * While it is off, the site behaves exactly as before (download from our own
 * site). Turning it on, on launch day, moves EVERYTHING at once:
 *   - /get-aun-care-app/ (and /bn/…) redirects to the Google Play listing, so
 *     every old link, the footer QR code and old app versions' Update button
 *     all land on Play without editing them one by one;
 *   - the app page's buttons, steps and FAQ switch to their Google Play copy;
 *   - the install bar's "Get" opens Google Play directly;
 *   - the app's structured data (what Google and AI assistants read) points
 *     its download URL at Google Play.
 *
 * LANGUAGE. Everything this plugin prints is written in both English and
 * Bangla here, and picked by the visitor's language. TranslatePress then has
 * nothing to translate — its stored translations are per English sentence, so
 * any wording change used to silently drop the Bangla and show English on /bn/.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const AUN_CARE_PACKAGE = 'bd.com.aunprojector.aun_app';

/** 'bn' on TranslatePress's /bn/ pages, else 'en'. */
function aun_care_lang() {
	$forced = (string) apply_filters( 'aun_care_language', '' );
	if ( in_array( $forced, array( 'en', 'bn' ), true ) ) {
		return $forced;
	}
	$loc = ( ! empty( $GLOBALS['TRP_LANGUAGE'] ) && is_string( $GLOBALS['TRP_LANGUAGE'] ) ) ? $GLOBALS['TRP_LANGUAGE'] : '';
	if ( '' === $loc && function_exists( 'determine_locale' ) ) {
		$loc = (string) determine_locale();
	}
	return 0 === strpos( strtolower( $loc ), 'bn' ) ? 'bn' : 'en';
}

/** The visitor's language version of a string. Both arguments are trusted HTML from this plugin. */
function aun_care_t( $en, $bn ) {
	return 'bn' === aun_care_lang() ? $bn : $en;
}

/** Bangla digits for Bangla pages: "7.0" → "৭.০". */
function aun_care_num( $s ) {
	if ( 'bn' !== aun_care_lang() ) return (string) $s;
	return strtr( (string) $s, array( '0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯' ) );
}

/** Is the switch on? */
function aun_care_is_live() {
	return (bool) aun_care_promo_opt( 'play_live' );
}

/**
 * The Google Play listing.
 *
 * @param string $placement Where the tap came from ("app_page_hero", "install_bar"…).
 *                          Passed as Google Play's install referrer, so Play Console →
 *                          Acquisition reports show which button on the site brought
 *                          each install. Nothing personal is in it.
 */
function aun_care_play_url( $placement = '' ) {
	$url = (string) aun_care_promo_opt( 'play_url' );
	if ( ! preg_match( '~^https://play\.google\.com/store/apps/details\?~', $url ) ) {
		$url = 'https://play.google.com/store/apps/details?id=' . AUN_CARE_PACKAGE;
	}
	if ( '' !== $placement ) {
		$ref  = 'utm_source=aun-projector.com.bd&utm_medium=website&utm_campaign=' . sanitize_key( $placement );
		$url .= '&referrer=' . rawurlencode( $ref );
	}
	return $url;
}

/** The app's own page on this site, in the visitor's language (TranslatePress adds /bn/). */
function aun_care_page_url() {
	return home_url( '/aun-care-app/' );
}

/** Where an install button goes: Google Play once live, else our own download. */
function aun_care_install_url( $placement = '' ) {
	return aun_care_is_live() ? aun_care_play_url( $placement ) : home_url( '/get-aun-care-app/' );
}

/* =====================================================================
   /get-aun-care-app/ → Google Play once live
   ===================================================================== */

/** The download path, with or without a language segment (/bn/get-aun-care-app/). */
function aun_care_is_download_path() {
	$path = (string) parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
	$seg  = array_values( array_filter( explode( '/', $path ), 'strlen' ) );
	if ( ! $seg || 'get-aun-care-app' !== end( $seg ) ) return false;
	if ( 1 === count( $seg ) ) return true;
	return 2 === count( $seg ) && (bool) preg_match( '~^[a-z]{2,3}([_-][a-z]{2,4})?$~i', $seg[0] );
}

/*
 * Priority 0, ahead of the APK downloader mu-plugin (init, 10), so once live
 * the APK is never streamed to a visitor.
 *
 * Since 1.7.1 there is NO way round it (owner decision 2026-12-08: everyone
 * moves to Google Play, no offline APK). The old ?file=1 support link is gone;
 * delete the APK file and the downloader mu-plugin from the server after launch.
 *
 * 302, not 301: browsers keep a 301 forever, and this must be reversible by
 * unticking the switch.
 */
add_action( 'init', function () {
	if ( ! aun_care_is_live() || ! aun_care_is_download_path() ) return;
	nocache_headers();
	wp_redirect( aun_care_play_url( 'download_link' ), 302, 'AUN Care' );
	exit;
}, 0 );

/* =====================================================================
   Phone remote — which models
   ===================================================================== */

/**
 * The models the phone remote was tested on (2026-12-06), with their product
 * pages. The pairing method comes from the AUN App API plugin when it is
 * active (Settings there win), so the website can never promise a remote the
 * app does not give.
 *
 *   ble       — the projector's own Bluetooth menu finds the phone
 *   classic   — paired through the projector's Bluetooth Speaker app
 *   google_tv — Google TV: the app hands over to Google's own phone remote
 */
function aun_care_remote_models() {
	$rows = array(
		array( 'model' => 'A32 Pro',  'key' => 'a32 pro',  'pid' => 5852, 'method' => 'ble' ),
		array( 'model' => 'U002 Pro', 'key' => 'u002 pro', 'pid' => 8730, 'method' => 'ble' ),
		array( 'model' => 'A005',     'key' => 'a005',     'pid' => 6688, 'method' => 'classic' ),
		array( 'model' => 'A004 Pro', 'key' => 'a004 pro', 'pid' => 5232, 'method' => 'classic' ),
		array( 'model' => 'A45 Pro',  'key' => 'a45 pro',  'pid' => 8522, 'method' => 'google_tv' ),
		array( 'model' => 'U001 Pro', 'key' => 'u001 pro', 'pid' => 8560, 'method' => 'google_tv' ),
		array( 'model' => 'U001',     'key' => 'u001',     'pid' => 5021, 'method' => 'google_tv' ),
	);
	foreach ( $rows as &$r ) {
		$m = aun_care_remote_method( $r['pid'], 'AUN ' . $r['model'], $r['method'] );
		$r['method'] = $m;
		$r['url']    = ( $r['pid'] && 'publish' === get_post_status( $r['pid'] ) ) ? get_permalink( $r['pid'] ) : '';
	}
	unset( $r );
	return array_values( array_filter( $rows, function ( $r ) { return 'none' !== $r['method'] && '' !== $r['method']; } ) );
}

/**
 * ble | classic | google_tv | none | '' for a product.
 *
 * @param int    $pid      Product id.
 * @param string $title    Product title (for the API plugin's model match).
 * @param string $fallback Used when the API plugin is not active.
 */
function aun_care_remote_method( $pid, $title, $fallback = '' ) {
	if ( class_exists( 'AUN_App_Remote' ) && method_exists( 'AUN_App_Remote', 'for_product' ) ) {
		$row = AUN_App_Remote::for_product( (int) $pid, (string) $title );
		return is_array( $row ) && ! empty( $row['method'] ) ? (string) $row['method'] : 'none';
	}
	if ( '' !== $fallback ) return $fallback;
	foreach ( array( 5852 => 'ble', 8730 => 'ble', 6688 => 'classic', 5232 => 'classic', 8522 => 'google_tv', 8560 => 'google_tv', 5021 => 'google_tv' ) as $id => $m ) {
		if ( (int) $pid === $id ) return $m;
	}
	return '';
}

/** Model names joined for a sentence: "A32 Pro, U002 Pro, A005 and A004 Pro". */
function aun_care_join_models( array $names ) {
	$names = array_values( $names );
	if ( count( $names ) < 2 ) return implode( '', $names );
	$last = array_pop( $names );
	return implode( ', ', $names ) . aun_care_t( ' and ', ' ও ' ) . $last;
}

/* =====================================================================
   Structured data — what Google and AI assistants read about the app
   ===================================================================== */

/** The app's facts as schema.org, shared by the page's JSON-LD and /llms.txt. */
function aun_care_app_entity() {
	$page     = 'https://aun-projector.com.bd/aun-care-app/';
	$live     = aun_care_is_live();
	$remote   = array();
	$googletv = array();
	foreach ( aun_care_remote_models() as $r ) {
		if ( 'google_tv' === $r['method'] ) $googletv[] = 'AUN ' . $r['model'];
		else $remote[] = 'AUN ' . $r['model'];
	}
	$features = array(
		'Register a projector by scanning the barcode on the box',
		'Check warranty status and exactly how many days are left',
		'Use your phone as the projector remote over Bluetooth' . ( $remote ? ' (' . implode( ', ', $remote ) . ')' : '' ) . ': direction pad, OK, back, home, volume, menu, input, focus, a touchpad pointer for apps like Netflix, and typing on the projector',
		'Request genuine spare parts, free under warranty',
		'Approve a quote and pay online or by cash on delivery',
		'Track each spare part to your door',
		'Book a repair and follow it from received to returned',
		'Open a support ticket with photo attachments',
		'Firmware, manuals and how-to videos for your exact model, with new-firmware notifications',
		'Dust filter cleaning reminders',
		'Projector Planner for screen size and throw distance',
		'Help me choose: a projector recommendation with reasons',
		'AR preview of the picture size on your own wall',
		'Bangla first, with an English option',
	);
	$shots = array();
	foreach ( aun_care_screens( 'en' ) as $s ) $shots[] = $s['src'];

	$e = array(
		'@type'               => 'MobileApplication',
		'@id'                 => $page . '#app',
		'name'                => 'AUN Care Bangladesh',
		'alternateName'       => 'AUN Care',
		'applicationCategory' => 'UtilitiesApplication',
		'operatingSystem'     => 'Android 7.0 and up',
		'url'                 => $page,
		'downloadUrl'         => $live ? aun_care_play_url() : 'https://aun-projector.com.bd/get-aun-care-app/',
		'installUrl'          => $live ? aun_care_play_url() : 'https://aun-projector.com.bd/get-aun-care-app/',
		'inLanguage'          => array( 'bn', 'en' ),
		'isAccessibleForFree' => true,
		'description'         => 'The free after-sales Android app for AUN projector owners in Bangladesh, from AUN Projector Bangladesh (Smart Living Bangladesh). Check your warranty, use your phone as the projector remote, request genuine spare parts, book and track repairs, open support tickets, and get firmware, manuals and guides for your exact model. Bangla and English.',
		'featureList'         => $features,
		'screenshot'          => $shots,
		'offers'              => array( '@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'BDT' ),
		'publisher'           => array( '@id' => 'https://aun-projector.com.bd/#organization' ),
		'author'              => array( '@id' => 'https://aun-projector.com.bd/#organization' ),
		'countriesSupported'  => 'BD',
		'permissions'         => 'Internet, Camera, Notifications, Nearby devices (Bluetooth, only for the phone remote)',
	);
	if ( $live ) {
		$e['sameAs'] = array( aun_care_play_url() );
	}
	return apply_filters( 'aun_care_app_entity', $e );
}

/**
 * Rank Math builds the page's JSON-LD; this replaces the app entity in it
 * (or adds one) on the app page only. Fields an editor added in Rank Math's
 * schema builder that this plugin does not set are kept.
 */
add_filter( 'rank_math/json_ld', function ( $data ) {
	if ( ! is_array( $data ) || ! is_page( 'aun-care-app' ) ) return $data;
	$ours  = aun_care_app_entity();
	$found = false;
	foreach ( $data as $k => $node ) {
		if ( ! is_array( $node ) ) continue;
		$type = $node['@type'] ?? '';
		$type = is_array( $type ) ? $type : array( $type );
		if ( array_intersect( $type, array( 'MobileApplication', 'SoftwareApplication' ) ) ) {
			// Never carry over a rating we cannot back with real Play reviews.
			unset( $node['aggregateRating'], $node['review'] );
			$data[ $k ] = array_merge( $node, $ours );
			$found      = true;
		}
	}
	if ( ! $found ) {
		$data['aunCareApp'] = $ours;
	}
	return $data;
}, 99 );

/* =====================================================================
   /llms.txt — a plain summary for AI assistants
   ===================================================================== */

/*
 * llms.txt is a proposed convention (llmstxt.org): a Markdown file at the site
 * root that tells language models what the site is and where the important
 * pages are. It costs nothing, and it states plainly the one fact no other
 * projector seller in Bangladesh can: an after-sales app with a phone remote.
 *
 * Served before WordPress routes the request, as text/plain. WP Rocket does
 * not cache it (it only caches HTML pages), and it is rebuilt from live data
 * at most once every 12 hours.
 */
add_action( 'init', function () {
	$path = (string) parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
	if ( '/llms.txt' !== $path ) return;
	if ( ! aun_care_promo_opt( 'llms_txt' ) ) return;
	$body = get_transient( 'aun_care_llms_txt' );
	if ( ! is_string( $body ) || '' === $body ) {
		$body = aun_care_llms_txt();
		set_transient( 'aun_care_llms_txt', $body, 12 * HOUR_IN_SECONDS );
	}
	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	header( 'Cache-Control: public, max-age=3600' );
	echo $body; // plain text, built below from trusted data
	exit;
}, 1 );

/* Forget the cached file whenever something it lists changes. */
function aun_care_llms_flush() { delete_transient( 'aun_care_llms_txt' ); }
add_action( 'update_option_' . AUN_CARE_OPT, 'aun_care_llms_flush' );
add_action( 'save_post_product', 'aun_care_llms_flush' );
add_action( 'save_post_page', 'aun_care_llms_flush' );

function aun_care_llms_txt() {
	$site = 'https://aun-projector.com.bd';
	$live = aun_care_is_live();

	$remote = array();
	$gtv    = array();
	foreach ( aun_care_remote_models() as $r ) {
		$line = '- AUN ' . $r['model'] . ( $r['url'] ? ' — ' . $r['url'] : '' );
		if ( 'google_tv' === $r['method'] ) $gtv[] = $line;
		else $remote[] = $line;
	}

	// Projectors currently sold, straight from WooCommerce.
	$products = array();
	if ( function_exists( 'wc_get_products' ) ) {
		$items = wc_get_products( array(
			'status'   => 'publish',
			'limit'    => 60,
			'orderby'  => 'date',
			'order'    => 'DESC',
			'category' => array( 'projector', 'projectors' ),
		) );
		if ( ! $items ) {
			// The category slug differs: fall back to anything titled like a projector.
			$items = array_filter( wc_get_products( array( 'status' => 'publish', 'limit' => 120, 'orderby' => 'date', 'order' => 'DESC' ) ), function ( $p ) {
				return false !== stripos( $p->get_name(), 'projector' ) && false === stripos( $p->get_name(), 'bag' ) && false === stripos( $p->get_name(), 'screen' );
			} );
		}
		foreach ( $items as $p ) {
			if ( 'hidden' === $p->get_catalog_visibility() ) continue;
			$products[] = '- ' . wp_strip_all_tags( $p->get_name() ) . ': ' . get_permalink( $p->get_id() )
				. ( $p->is_in_stock() ? '' : ' (out of stock)' );
		}
	}

	$get = $live
		? "Get it on Google Play: " . aun_care_play_url() . "\n"
		: "Download: {$site}/aun-care-app/ (direct Android download from our own site; the Google Play listing is under review)\n";

	$out  = "# AUN Projector Bangladesh\n\n";
	$out .= "> AUN Projector Bangladesh sells and services AUN smart projectors (Full HD, Android and Android TV) in Bangladesh, under Smart Living Bangladesh, Mirpur, Dhaka. Every AUN projector is backed by our own free after-sales app, AUN Care, which also turns the customer's phone into the projector's remote.\n\n";
	$out .= "Website: {$site}/ (English) and {$site}/bn/ (Bangla). Prices are in Bangladeshi Taka (BDT). Delivery across Bangladesh, cash on delivery available. Global AUN store: https://aunstore.com/\n\n";

	$out .= "## AUN Care app\n\n";
	$out .= "AUN Care Bangladesh (package " . AUN_CARE_PACKAGE . ") is a free Android app (Android 7.0+, Bangla and English, no ads, no subscription) for everything after the sale:\n\n";
	$out .= "- Warranty: scan the barcode on the box once; the app shows whether the projector is covered and how many days are left.\n";
	$out .= "- Phone remote: the phone becomes the projector's remote over Bluetooth — direction pad, OK, back, home, volume, menu, input, focus, a touchpad pointer for apps like Netflix and Prime Video, and typing on the projector. Needs a phone with Android 8 or newer and Bluetooth. Useful when the remote is lost or its battery is flat.\n";
	$out .= "- Spare parts: request genuine parts (free under warranty), approve the price, pay online or cash on delivery, track each part to the door.\n";
	$out .= "- Repairs: book a repair and follow it from received, to repaired, to on its way back, with courier tracking.\n";
	$out .= "- Support: in-app tickets with photos, answered by AUN's own team in one thread.\n";
	$out .= "- For your exact model: firmware, manuals and how-to videos, with new-firmware notifications and dust-filter cleaning reminders.\n";
	$out .= "- Before buying: Projector Planner (screen size and throw distance), Help me choose (a recommendation with reasons) and an AR preview of the picture on your own wall.\n\n";
	$out .= $get;
	$out .= "App page: {$site}/aun-care-app/\n\n";

	if ( $remote ) {
		$out .= "### Projectors the phone remote works with\n\n" . implode( "\n", $remote ) . "\n\n";
	}
	if ( $gtv ) {
		$out .= "Google TV models (the app guides the customer to Google's own phone remote instead):\n\n" . implode( "\n", $gtv ) . "\n\n";
	}

	$out .= "## After-sales service\n\n";
	$out .= "- Warranty registration: {$site}/warranty-register/\n";
	$out .= "- Warranty policy: {$site}/warranty-policy/\n";
	$out .= "- Spare parts: {$site}/spare-parts/\n";
	$out .= "- Send a projector for repair: {$site}/send-projector/\n";
	$out .= "- Repair status: {$site}/repair-status/\n";
	$out .= "- Help center (setup guides and videos per model): {$site}/help/\n";
	$out .= "- Contact: {$site}/contact-us/\n\n";

	$out .= "## Choosing a projector\n\n";
	$out .= "- Projector finder: {$site}/projector-finder/\n";
	$out .= "- Compare projectors: {$site}/projector-compare/\n";
	$out .= "- Brightness explained: {$site}/projector-brightness-explained/\n\n";

	if ( $products ) {
		$out .= "## Projectors on sale\n\n" . implode( "\n", $products ) . "\n\n";
	}

	$out .= "## Policies\n\n";
	$out .= "- App privacy policy: {$site}/app-privacy-policy/\n";
	$out .= "- Delete an app account: {$site}/delete-account/\n";
	$out .= "- Terms and conditions: {$site}/terms-and-conditions/\n";
	return apply_filters( 'aun_care_llms_txt', $out );
}

/* =====================================================================
   Asset URLs with a version (1.7.2)
   ===================================================================== */

/**
 * URL of a file in assets/, with ?ver= so a new plugin version is a new
 * address. Cloudflare and browsers keep images for 120 days on this site, and
 * 1.7.1's new screenshots were invisible behind the August copies (found
 * 2026-12-08: cf-cache-status HIT, Age 101 days). Never print an asset URL
 * without this.
 */
function aun_care_asset( $file ) {
	return plugin_dir_url( __FILE__ ) . 'assets/' . ltrim( $file, '/' ) . '?ver=' . rawurlencode( AUN_CARE_PROMO_VER );
}

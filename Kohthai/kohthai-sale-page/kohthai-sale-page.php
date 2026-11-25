<?php
/**
 * Plugin Name: Kohthai Sale Page
 * Description: [kohthai_sale_page] — a campaign landing page (e.g. 11.11): live countdown, every bag at its campaign price, one-tap "Buy now" / "Choose colour" that adds the coupon for the customer, delivery facts, how it works and FAQ. English or বাংলা.
 * Version: 1.0.0
 * Author: Kohthai
 *
 * Ported from AUN Sale Page 1.0.1 (same engine: real-coupon prices, registered codes,
 * state flips for cached pages) and redrawn for Kohthai: chocolate + gold, bag
 * categories as filter chips, colour dots, honest "Only N left" from real stock.
 *
 * WHY A PAGE AND NOT JUST A COUPON
 *   A coupon hides the saving until checkout: on /shop/ the customer still sees the
 *   full price and has to remember the code. This page shows the price AFTER the code
 *   on every bag, counts down to the end, and its buttons put the code on for them.
 *
 * WHERE THE NUMBERS COME FROM
 *   - Dates: the Kohthai Campaign Bar's campaign (start / end), or start="" end="".
 *   - Discount: the REAL WooCommerce coupon, checked per bag with the coupon's own
 *     rules, so the page never promises a price the checkout will not give. If the
 *     coupon does not exist yet (or is still Scheduled), percent="10" is used and
 *     admins see a warning on the page.
 *   - Stock: only bags that can be bought now. "Only N left" appears only when every
 *     in-stock colour has a counted stock and they add up to N or fewer.
 *
 * USAGE (one page, e.g. /11-11/):
 *   [kohthai_sale_page code="KOHTHAI1111" name="11.11" whatsapp="+8801993333496"]
 *   Optional: lang="bn" · sort="price" · exclude="123,456" · ids="…" · categories="…"
 *             image="none" (no hero picture) or image="<attachment id or URL>"
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Kohthai_Sale_Page {
	const VERSION   = '1.0.0';
	const OPT_CODES = 'kohthai_sale_page_codes'; // code => array( start, end ): the codes a Buy-now link may apply
	const OPT_PAGES = 'kohthai_sale_page_pages'; // page ids carrying the shortcode, for cache purges
	const SESSION   = 'kt_sale_code';
	const ARG       = 'kt_code';
	const CATCH_ALL = 'ladies-bag-price-in-bangladesh,uncategorized'; // SEO / default categories: never a filter chip

	private static $assets_done = false;
	private static $script_done = false;

	public static function init() {
		add_shortcode( 'kohthai_sale_page', array( __CLASS__, 'render' ) );
		// Buy now = add to cart + apply the code (see apply_code()).
		add_action( 'template_redirect', array( __CLASS__, 'remember_code' ), 5 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'apply_code' ), 20 );
		add_action( 'wp_loaded', array( __CLASS__, 'clean_url' ), 30 );
		// Prices and "Only N left" follow the products: drop the page's cached copy when one changes.
		foreach ( array( 'woocommerce_update_product', 'woocommerce_coupon_options_save', 'woocommerce_product_set_stock',
			'woocommerce_variation_set_stock', 'woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status' ) as $h ) {
			add_action( $h, array( __CLASS__, 'purge_pages' ) );
		}
	}

	/* ------------------------------------------------------------------ config */

	private static function campaign_window() {
		if ( class_exists( 'Kohthai_Campaign_Notice_Bar' ) ) {
			$o = Kohthai_Campaign_Notice_Bar::get_options();
			if ( '1' === $o['enabled'] ) {
				return Kohthai_Campaign_Notice_Bar::window_ts();
			}
		}
		return array( 'start' => 0, 'end' => 0 );
	}

	private static function ts( $s ) {
		$s = trim( (string) $s );
		if ( '' === $s ) { return 0; }
		try {
			$d = new DateTime( $s, new DateTimeZone( 'Asia/Dhaka' ) );
			return $d->getTimestamp();
		} catch ( Exception $e ) {
			return 0;
		}
	}

	private static function bn_digits( $s ) {
		return str_replace( range( 0, 9 ), array( '০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯' ), (string) $s );
	}

	private static function t( $bn ) {
		return $bn ? array(
			'pill'      => '{name} অফার',
			'h1'        => 'সব ব্যাগে <em>{pct}% ছাড়</em>',
			'h1_flat'   => 'সব ব্যাগে <em>বিশেষ দাম</em>',
			'dates'     => 'শুধু {dates}',
			'starts'    => 'শুরু হতে বাকি',
			'ends'      => 'শেষ হতে বাকি',
			'ended'     => 'এই অফার শেষ হয়ে গেছে',
			'd' => 'দিন', 'h' => 'ঘণ্টা', 'm' => 'মিনিট', 's' => 'সেকেন্ড',
			'code_l'    => 'আপনার কুপন',
			'copy'      => 'কপি', 'copied' => 'কপি হয়েছে',
			'auto'      => '<b>এখনই কিনুন</b> বা <b>রং বেছে নিন</b> চাপলে কোডটি নিজে থেকেই লেগে যাবে — কিছু টাইপ করতে হবে না।',
			'price_l'   => '{name} দাম',
			'save'      => 'সাশ্রয় {amount}',
			'buy'       => 'এখনই কিনুন',
			'choose'    => 'রং বেছে নিন',
			'soon'      => '{start} থেকে',
			'view'      => 'ব্যাগটি দেখুন',
			'not_inc'   => 'এই ব্যাগে কুপন প্রযোজ্য নয়',
			'left'      => 'মাত্র {n}টি বাকি',
			'colours'   => '{n}টি রং',
			'grid_h'    => 'আপনার ব্যাগ বেছে নিন',
			'grid_sub'  => 'নিচের সব দামে কুপনের ছাড় ধরা আছে।',
			'all'       => 'সব',
			'trust'     => array(
				array( 'cash', 'ক্যাশ অন ডেলিভারি', 'হাতে পেয়ে টাকা দিন' ),
				array( 'return', '৭ দিনের রিটার্ন', 'ক্ষতিগ্রস্ত বা বর্ণনার সাথে না মিললে' ),
				array( 'box', 'ঢাকা থেকে পাঠানো হয়', 'প্রি-অর্ডার নয়' ),
				array( 'truck', 'ঢাকার ভেতরে ১–২ দিন', 'ঢাকার বাইরে ২–৪ দিন' ),
			),
			'how_h'     => 'কীভাবে ছাড় পাবেন',
			'how'       => array(
				array( 'ব্যাগ বেছে নিন', 'ওপরের তালিকা থেকে পছন্দের ব্যাগটি বেছে নিন।' ),
				array( 'এখনই কিনুন চাপুন', 'কুপন {code} নিজে থেকেই লেগে যাবে। অন্যভাবে কিনলে চেকআউটে কোডটি লিখুন।' ),
				array( 'অর্ডার করুন', 'চেকআউটে {pct}% ছাড় দেখে নিন। ব্যাগ হাতে পেয়ে টাকা দিন।' ),
			),
			'faq_h'     => 'সাধারণ প্রশ্ন',
			'faq'       => array(
				array( 'অফার কখন শেষ হবে?', '{end_text}। এর পরে কোডটি আর কাজ করবে না।' ),
				array( 'কুপন কোড কোথায় দেব?', '<b>এখনই কিনুন</b> বা <b>রং বেছে নিন</b> চাপলে কোডটি নিজে থেকেই লাগে। অন্যভাবে কার্টে যোগ করলে চেকআউটে <b>{code}</b> লিখুন।' ),
				array( 'কোন কোন ব্যাগে ছাড়?', 'এই পেজের সব ব্যাগে। কোনো ব্যাগে কুপন প্রযোজ্য না হলে কার্ডেই তা লেখা থাকবে।' ),
				array( 'ডেলিভারি কতদিনে?', 'ঢাকার ভেতরে ১–২ দিন, ঢাকার বাইরে ২–৪ দিন। সারা বাংলাদেশে ক্যাশ অন ডেলিভারি।' ),
			),
			'help'      => 'আরও প্রশ্ন? WhatsApp-এ লিখুন: <a href="https://wa.me/{wa}">{wa_show}</a>',
		) : array(
			'pill'      => 'The {name} sale',
			'h1'        => '<em>{pct}% off</em> <span class="ktsale-nw">every bag</span>',
			'h1_flat'   => '<em>Special prices</em> on every bag',
			'dates'     => '{dates} only',
			'starts'    => 'Starts in',
			'ends'      => 'Ends in',
			'ended'     => 'This offer has ended',
			'd' => 'days', 'h' => 'hours', 'm' => 'min', 's' => 'sec',
			'code_l'    => 'Your code',
			'copy'      => 'Copy', 'copied' => 'Copied',
			'auto'      => 'Tap <b>Buy now</b> or <b>Choose colour</b> and the code goes on by itself. Nothing to type.',
			'price_l'   => '{name} price',
			'save'      => 'You save {amount}',
			'buy'       => 'Buy now',
			'choose'    => 'Choose colour',
			'soon'      => 'From {start}',
			'view'      => 'View bag',
			'not_inc'   => 'The code does not apply to this bag',
			'left'      => 'Only {n} left',
			'colours'   => '{n} colours',
			'grid_h'    => 'Pick your bag',
			'grid_sub'  => 'Every price below already includes the code.',
			'all'       => 'All',
			'trust'     => array(
				array( 'cash', 'Cash on delivery', 'Pay when it arrives' ),
				array( 'return', '7-day return', 'If damaged or not as described' ),
				array( 'box', 'Ships from Dhaka', 'Not a pre-order' ),
				array( 'truck', 'Inside Dhaka 1–2 days', 'Outside Dhaka 2–4 days' ),
			),
			'how_h'     => 'How it works',
			'how'       => array(
				array( 'Pick a bag', 'Choose from the bags above.' ),
				array( 'Tap Buy now', 'The code {code} goes on by itself. Shopping another way? Type it at checkout.' ),
				array( 'Check out', 'Your {pct}% discount shows at checkout. Pay cash when your bag arrives.' ),
			),
			'faq_h'     => 'Questions',
			'faq'       => array(
				array( 'When does the offer end?', '{end_text}. After that the code stops working.' ),
				array( 'Where do I enter the code?', '<b>Buy now</b> and <b>Choose colour</b> put it on for you. If you add a bag to the cart another way, enter <b>{code}</b> at checkout.' ),
				array( 'Which bags are included?', 'Every bag on this page. If the code does not apply to one of them, its card says so.' ),
				array( 'How long does delivery take?', 'Inside Dhaka 1–2 days, outside Dhaka 2–4 days. Cash on delivery is available across Bangladesh.' ),
			),
			'help'      => 'More questions? WhatsApp us: <a href="https://wa.me/{wa}">{wa_show}</a>',
		);
	}

	/** "Versatile Soft PU Leather Shoulder Bag for Women" -> "Versatile Soft PU Leather Shoulder Bag". */
	private static function short_name( $name ) {
		$n = preg_replace( '/^(.*?\bBag)\b.+$/i', '$1', trim( $name ) ); // "… Shoulder Bag Trendy Ladies Bag in Bangladesh"
		$n = preg_replace( '/\s+for\s+wom[ae]n$/i', '', $n );
		return '' !== trim( $n ) ? trim( $n ) : $name;
	}

	private static function chip_label( $term, $bn ) {
		$m = array( 'clutch-bag' => 'ক্লাচ', 'crossbody-bag' => 'ক্রসবডি', 'handbag' => 'হ্যান্ডব্যাগ', 'shoulder-bag' => 'শোল্ডার ব্যাগ', 'tote-bag' => 'টোট ব্যাগ' );
		if ( $bn && isset( $m[ $term->slug ] ) ) { return $m[ $term->slug ]; }
		return $term->name;
	}

	/** A dot colour for a colour name ("flower-style-beige" -> beige). Unknown names get none. */
	private static function swatch( $name ) {
		$k = sanitize_title( $name );
		$map = array(
			'tea-green' => '#8fae8b', 'sea-blue' => '#2f6f7a', 'navy' => '#1f2d4d', 'black' => '#1d1b1a', 'white' => '#f6f2ea',
			'coffee' => '#4b2e1e', 'brown' => '#6b4226', 'khaki' => '#b49a6a', 'beige' => '#dcc9a8', 'cream' => '#efe6d2',
			'camel' => '#b88a5a', 'apricot' => '#eab08a', 'wine' => '#6d1a2a', 'burgundy' => '#6d1a2a', 'red' => '#a3202b',
			'pink' => '#e7a6b5', 'purple' => '#6b4a8a', 'blue' => '#2b4f8a', 'green' => '#5d7b57', 'silver' => '#c9ccd1',
			'gold' => '#c9a24a', 'grey' => '#8a8a8a', 'gray' => '#8a8a8a', 'orange' => '#d9772b', 'yellow' => '#e6c23a',
		);
		if ( isset( $map[ $k ] ) ) { return $map[ $k ]; }
		foreach ( $map as $word => $hex ) {
			if ( preg_match( '/(^|-)' . preg_quote( $word, '/' ) . '(-|$)/', $k ) ) { return $hex; }
		}
		return '';
	}

	/* ------------------------------------------------------------------ products + coupon */

	private static function products( $a ) {
		$args = array( 'status' => 'publish', 'limit' => 80, 'stock_status' => 'instock', 'return' => 'objects' );
		if ( '' !== trim( $a['ids'] ) ) {
			$args['include'] = array_map( 'absint', explode( ',', $a['ids'] ) );
		} elseif ( '' !== trim( $a['categories'] ) ) {
			$args['category'] = array_filter( array_map( 'trim', explode( ',', $a['categories'] ) ) );
		}
		$skip = array_map( 'absint', array_filter( explode( ',', (string) $a['exclude'] ) ) );
		$out  = array();
		foreach ( (array) wc_get_products( $args ) as $p ) {
			if ( in_array( $p->get_id(), $skip, true ) ) { continue; }
			if ( ! $p->is_purchasable() || (float) $p->get_price() <= 0 ) { continue; }
			$out[ $p->get_id() ] = $p;
		}
		if ( 'price' === $a['sort'] ) {
			uasort( $out, function ( $x, $y ) { return (float) $x->get_price() <=> (float) $y->get_price(); } );
		} else { // best sellers first, then cheaper first
			uasort( $out, function ( $x, $y ) {
				return array( (int) $y->get_total_sales(), (float) $x->get_price() ) <=> array( (int) $x->get_total_sales(), (float) $y->get_price() );
			} );
		}
		return $out;
	}

	/**
	 * What can be bought now: the in-stock colours (name => dot colour) and how many are
	 * left in total — null when any of them is not counted (stock not managed).
	 * Backorders are not "in stock" here: a colour at 0 that only takes backorders is left out.
	 */
	private static function availability( $p ) {
		$colours = array();
		$left    = 0;
		$counted = true;
		$items   = $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $p->get_children() ) ) : array( $p );
		foreach ( $items as $it ) {
			if ( 'instock' !== $it->get_stock_status() || ! $it->is_purchasable() ) { continue; }
			if ( $it->managing_stock() ) {
				$q = (int) $it->get_stock_quantity();
				if ( $q <= 0 ) { continue; }
				$left += $q;
			} else {
				$counted = false;
			}
			if ( $it->is_type( 'variation' ) ) {
				foreach ( $it->get_attributes() as $key => $val ) {
					if ( '' === $val || ! preg_match( '/colou?r/i', $key ) ) { continue; }
					$label = $val;
					if ( taxonomy_exists( $key ) ) {
						$t = get_term_by( 'slug', $val, $key );
						if ( $t ) { $label = $t->name; }
					}
					$colours[ $label ] = self::swatch( $label );
				}
			}
		}
		return array( $colours, $counted ? $left : null );
	}

	/** What the code really takes off this product: array( new_price, saving ) or null when it does not apply. */
	private static function campaign_price( $p, $coupon, $pct ) {
		$price = (float) wc_get_price_to_display( $p );
		if ( $coupon ) {
			if ( ! $coupon->is_valid_for_product( $p ) ) { return null; }
			$type = $coupon->get_discount_type();
			if ( 'percent' === $type ) {
				$off = $price * (float) $coupon->get_amount() / 100;
			} elseif ( 'fixed_product' === $type ) {
				$off = min( $price, (float) $coupon->get_amount() );
			} else {
				return null; // a cart-wide fixed amount has no per-product price
			}
		} else {
			$off = $price * $pct / 100;
		}
		$off = round( $off, wc_get_price_decimals() );
		return array( $price - $off, $off );
	}

	private static function primary_cat( $p, $skip ) {
		foreach ( $p->get_category_ids() as $cid ) {
			$t = get_term( $cid, 'product_cat' );
			if ( $t && ! is_wp_error( $t ) && ! in_array( $t->slug, $skip, true ) ) { return $t; }
		}
		return null;
	}

	private static function hero_src( $image ) {
		$image = trim( (string) $image );
		if ( 'none' === $image ) { return ''; }
		if ( ctype_digit( $image ) ) {
			$u = wp_get_attachment_image_url( (int) $image, 'large' );
			return $u ? $u : '';
		}
		if ( '' !== $image ) { return $image; }
		return file_exists( __DIR__ . '/assets/hero-bags.webp' ) ? plugins_url( 'assets/hero-bags.webp', __FILE__ ) . '?v=' . self::VERSION : '';
	}

	private static function icon( $k ) {
		$p = array(
			'cash'   => '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.6"/><path d="M6 9.5v5M18 9.5v5"/>',
			'return' => '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>',
			'box'    => '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
			'truck'  => '<path d="M2 6h11v10H2zM13 10h4l3 3v3h-7z"/><circle cx="6" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
		);
		return '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p[ $k ] . '</svg>';
	}

	/* ------------------------------------------------------------------ render */

	public static function render( $atts ) {
		if ( ! function_exists( 'wc_get_products' ) ) { return ''; }
		$a = shortcode_atts( array(
			'code' => '', 'name' => '', 'percent' => '10', 'start' => '', 'end' => '', 'lang' => 'en',
			'categories' => '', 'ids' => '', 'exclude' => '', 'sort' => 'popular', 'low' => '3',
			'image' => '', 'whatsapp' => '', 'returns' => '/returns_refund/',
		), $atts, 'kohthai_sale_page' );

		$bn   = 'bn' === strtolower( trim( (string) $a['lang'] ) );
		$T    = self::t( $bn );
		$code = strtoupper( trim( (string) $a['code'] ) );
		if ( '' === $code && class_exists( 'Kohthai_Campaign_Notice_Bar' ) ) {
			$code = strtoupper( trim( (string) ( Kohthai_Campaign_Notice_Bar::get_options()['popup_code'] ?? '' ) ) );
		}
		$w = self::campaign_window();
		if ( '' !== $a['start'] ) { $w['start'] = self::ts( $a['start'] ); }
		if ( '' !== $a['end'] )   { $w['end']   = self::ts( $a['end'] ); }

		$coupon = null;
		$warn   = array();
		if ( '' !== $code ) {
			$c = new WC_Coupon( $code );
			// A Scheduled (future) or draft coupon cannot be used yet, even if WooCommerce loads it.
			if ( $c->get_id() && 'publish' === get_post_status( $c->get_id() ) ) {
				$coupon = $c;
				$exp = $c->get_date_expires();
				if ( $exp && $w['end'] && $exp->getTimestamp() < $w['end'] ) {
					$warn[] = 'Coupon ' . esc_html( $code ) . ' expires on ' . wp_date( 'j M Y, g:i a', $exp->getTimestamp() ) . ' — before the campaign ends. Set its expiry date to the day AFTER the last sale day.';
				}
			} else {
				$warn[] = 'Coupon <b>' . esc_html( $code ) . '</b> is not live yet (WooCommerce → Marketing → Coupons; a <i>Scheduled</i> coupon counts as not live). Until it is, prices here use ' . (int) $a['percent'] . '% but checkout gives no discount.';
			}
		} else {
			$warn[] = 'No coupon code: add code="…" to the shortcode, or set it in Kohthai Campaign Bar → Campaign Popup Banner.';
		}
		if ( ! $w['start'] && ! $w['end'] ) {
			$warn[] = 'No campaign dates: switch the Kohthai Campaign Bar campaign on with a start and end, or add start="2026-11-11 00:00" end="2026-11-13 23:59".';
		}
		$pct  = $coupon && 'percent' === $coupon->get_discount_type() ? (float) $coupon->get_amount() : (float) $a['percent'];
		$name = trim( (string) $a['name'] ) ?: ( $bn ? 'বিশেষ' : 'special' );

		// Remember which code a Buy-now link may apply, and where this page lives.
		if ( '' !== $code ) {
			$codes = (array) get_option( self::OPT_CODES, array() );
			$want  = array( (int) $w['start'], (int) $w['end'] );
			if ( ( $codes[ $code ] ?? null ) !== $want ) {
				$codes[ $code ] = $want;
				update_option( self::OPT_CODES, $codes, false );
			}
		}
		if ( is_singular() ) {
			$pages = (array) get_option( self::OPT_PAGES, array() );
			if ( ! in_array( get_the_ID(), $pages, true ) ) {
				$pages[] = get_the_ID();
				update_option( self::OPT_PAGES, array_slice( array_values( array_unique( $pages ) ), -10 ), false );
			}
		}

		$now   = time();
		$state = ( $w['start'] && $now < $w['start'] ) ? 'before' : ( ( $w['end'] && $now >= $w['end'] ) ? 'ended' : 'live' );
		$fmt   = function ( $ts, $f ) use ( $bn ) { $s = wp_date( $f, $ts, new DateTimeZone( 'Asia/Dhaka' ) ); return $bn ? self::bn_digits( self::bn_month( $s ) ) : $s; };
		$dates = '';
		if ( $w['start'] && $w['end'] ) {
			$same  = wp_date( 'nY', $w['start'] ) === wp_date( 'nY', $w['end'] - 1 );
			$dates = $same ? $fmt( $w['start'], 'j' ) . ' – ' . $fmt( $w['end'] - 1, 'j F' ) : $fmt( $w['start'], 'j F' ) . ' – ' . $fmt( $w['end'] - 1, 'j F' );
		}
		// The end as people say it: a midnight end ("00:00" the next day) reads 11:59 pm of the last day.
		$end_show = ( $w['end'] && '0000' === wp_date( 'Hi', $w['end'], new DateTimeZone( 'Asia/Dhaka' ) ) ) ? $w['end'] - 60 : $w['end'];
		$end_text = $w['end'] ? ( $bn ? $fmt( $end_show, 'j F, g:i a' ) . ' (বাংলাদেশ সময়)' : 'At ' . $fmt( $end_show, 'g:i a \o\n l, j F' ) . ' (Bangladesh time)' ) : '';
		$start_s  = $w['start'] ? $fmt( $w['start'], 'j M' ) : '';
		$pct_s    = $bn ? self::bn_digits( (int) $pct ) : (int) $pct;
		$rep      = array( '{name}' => esc_html( $name ), '{pct}' => esc_html( $pct_s ), '{code}' => '<b>' . esc_html( $code ) . '</b>',
			'{dates}' => esc_html( $dates ), '{end_text}' => esc_html( $end_text ), '{start}' => esc_html( $start_s ) );
		$s = function ( $key ) use ( $T, $rep ) { return strtr( $T[ $key ], $rep ); };

		$skip_cats = array_map( 'trim', explode( ',', self::CATCH_ALL ) );
		$products  = self::products( $a );
		$chips     = array();
		foreach ( $products as $p ) {
			$t = self::primary_cat( $p, $skip_cats );
			if ( $t ) {
				if ( ! isset( $chips[ $t->slug ] ) ) { $chips[ $t->slug ] = array( self::chip_label( $t, $bn ), 0 ); }
				$chips[ $t->slug ][1]++;
			}
		}
		$hero     = self::hero_src( $a['image'] );
		$checkout = wc_get_checkout_url();
		$low      = max( 0, (int) $a['low'] );
		ob_start();
		echo self::assets();
		?>
<div class="ktsale" data-start="<?php echo (int) $w['start']; ?>" data-end="<?php echo (int) $w['end']; ?>" data-state="<?php echo esc_attr( $state ); ?>" data-bn="<?php echo $bn ? 1 : 0; ?>">
<?php if ( $warn && current_user_can( 'manage_woocommerce' ) ) : ?>
	<div class="ktsale-admin"><strong>Only admins see this:</strong><ul><li><?php echo implode( '</li><li>', array_map( 'wp_kses_post', $warn ) ); ?></li></ul></div>
<?php endif; ?>
	<section class="ktsale-hero<?php echo $hero ? ' has-art' : ''; ?>">
		<div class="ktsale-hero-main">
			<span class="ktsale-pill"><i></i><?php echo $s( 'pill' ); ?><i></i></span>
			<h1 class="ktsale-h1"><?php echo $s( $pct > 0 ? 'h1' : 'h1_flat' ); ?></h1>
			<?php if ( $dates ) : ?><p class="ktsale-dates"><?php echo $s( 'dates' ); ?></p><?php endif; ?>
			<?php if ( $w['end'] ) : ?>
			<div class="ktsale-cd">
				<span class="ktsale-cd-l" data-l-before="<?php echo esc_attr( $T['starts'] ); ?>" data-l-live="<?php echo esc_attr( $T['ends'] ); ?>"><?php echo esc_html( 'before' === $state ? $T['starts'] : $T['ends'] ); ?></span>
				<div class="ktsale-cd-boxes">
					<?php foreach ( array( 'd', 'h', 'm', 's' ) as $u ) : ?><span class="ktsale-cd-box"><b data-u="<?php echo $u; ?>">00</b><i><?php echo esc_html( $T[ $u ] ); ?></i></span><?php endforeach; ?>
				</div>
				<p class="ktsale-ended-msg"><?php echo esc_html( $T['ended'] ); ?></p>
			</div>
			<?php endif; ?>
			<?php if ( $code ) : ?>
			<div class="ktsale-ticket">
				<span class="ktsale-ticket-l"><?php echo esc_html( $T['code_l'] ); ?></span>
				<span class="ktsale-ticket-row"><b class="ktsale-code"><?php echo esc_html( $code ); ?></b>
					<button type="button" class="ktsale-copy" data-code="<?php echo esc_attr( $code ); ?>" data-t-copy="<?php echo esc_attr( $T['copy'] ); ?>" data-t-copied="<?php echo esc_attr( $T['copied'] ); ?>"><?php echo esc_html( $T['copy'] ); ?></button></span>
				<span class="ktsale-ticket-note"><?php echo wp_kses_post( $T['auto'] ); ?></span>
			</div>
			<?php endif; ?>
		</div>
		<?php if ( $hero ) : ?>
		<div class="ktsale-art"><img src="<?php echo esc_url( $hero ); ?>" alt="" width="1080" height="680" decoding="async" fetchpriority="high" class="skip-lazy no-lazyload" data-no-lazy="1"></div>
		<?php endif; ?>
	</section>

	<ul class="ktsale-trust">
	<?php foreach ( $T['trust'] as $tr ) :
		$inner = '<span class="ktsale-trust-i">' . self::icon( $tr[0] ) . '</span><span><b>' . esc_html( $tr[1] ) . '</b> <small>' . esc_html( $tr[2] ) . '</small></span>';
		?>
		<li><?php echo ( 'return' === $tr[0] && $a['returns'] ) ? '<a class="ktsale-trust-in" href="' . esc_url( $a['returns'] ) . '">' . $inner . '</a>' : '<span class="ktsale-trust-in">' . $inner . '</span>'; // phpcs:ignore ?></li>
	<?php endforeach; ?>
	</ul>

	<section class="ktsale-grid-wrap">
		<h2 class="ktsale-h2"><?php echo esc_html( $T['grid_h'] ); ?></h2>
		<p class="ktsale-sub"><?php echo esc_html( $T['grid_sub'] ); ?></p>
		<?php if ( count( $chips ) > 1 ) : ?>
		<div class="ktsale-chips" role="group">
			<button type="button" class="ktsale-chip is-on" data-cat="" aria-pressed="true"><?php echo esc_html( $T['all'] ); ?> <span><?php echo esc_html( $bn ? self::bn_digits( count( $products ) ) : count( $products ) ); ?></span></button>
			<?php foreach ( $chips as $slug => $c ) : ?>
			<button type="button" class="ktsale-chip" data-cat="<?php echo esc_attr( $slug ); ?>" aria-pressed="false"><?php echo esc_html( $c[0] ); ?> <span><?php echo esc_html( $bn ? self::bn_digits( $c[1] ) : $c[1] ); ?></span></button>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
		<div class="ktsale-grid">
		<?php foreach ( $products as $p ) :
			$cp    = self::campaign_price( $p, $coupon, $pct );
			$link  = get_permalink( $p->get_id() );
			$var   = $p->is_type( 'variable' );
			$live  = $var ? add_query_arg( self::ARG, rawurlencode( $code ), $link ) : add_query_arg( array( 'add-to-cart' => $p->get_id(), self::ARG => rawurlencode( $code ) ), $checkout );
			$cat   = self::primary_cat( $p, $skip_cats );
			list( $colours, $left ) = self::availability( $p );
			$img   = $p->get_image( 'woocommerce_thumbnail', array( 'class' => 'ktsale-img', 'loading' => 'lazy', 'alt' => esc_attr( $p->get_name() ) ) );
			$range = $var && (float) $p->get_variation_price( 'min', true ) !== (float) $p->get_variation_price( 'max', true );
			?>
			<article class="ktsale-card<?php echo $cp ? '' : ' is-excluded'; ?>" data-cat="<?php echo esc_attr( $cat ? $cat->slug : '' ); ?>">
				<a class="ktsale-media" href="<?php echo esc_url( $link ); ?>"><?php echo $img; // phpcs:ignore ?>
					<?php if ( $cp && $pct > 0 ) : ?><span class="ktsale-badge">−<?php echo esc_html( $pct_s ); ?>%</span><?php endif; ?>
					<?php if ( null !== $left && $left > 0 && $left <= $low ) : ?><span class="ktsale-left"><?php echo esc_html( strtr( $T['left'], array( '{n}' => $bn ? self::bn_digits( $left ) : $left ) ) ); ?></span><?php endif; ?>
				</a>
				<div class="ktsale-body">
					<?php if ( $cat ) : ?><span class="ktsale-cat"><?php echo esc_html( self::chip_label( $cat, $bn ) ); ?></span><?php endif; ?>
					<h3 class="ktsale-name"><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( self::short_name( $p->get_name() ) ); ?></a></h3>
					<?php if ( count( $colours ) > 1 ) : ?>
					<span class="ktsale-dots" title="<?php echo esc_attr( implode( ', ', array_keys( $colours ) ) ); ?>">
						<?php foreach ( array_slice( $colours, 0, 5, true ) as $cn => $hex ) : if ( $hex ) : ?><i style="background:<?php echo esc_attr( $hex ); ?>"></i><?php endif; endforeach; ?>
						<em><?php echo esc_html( strtr( $T['colours'], array( '{n}' => $bn ? self::bn_digits( count( $colours ) ) : count( $colours ) ) ) ); ?></em>
					</span>
					<?php endif; ?>
					<div class="ktsale-price">
						<?php if ( $cp ) : ?>
							<span class="ktsale-now" title="<?php echo esc_attr( strtr( $T['price_l'], array( '{name}' => $name ) ) ); ?>"><?php echo wc_price( $cp[0] ); ?><?php echo $range ? '<small>+</small>' : ''; ?></span>
							<del><?php echo wc_price( (float) wc_get_price_to_display( $p ) ); ?></del>
							<span class="ktsale-save"><?php echo wp_kses_post( strtr( $T['save'], array( '{amount}' => wc_price( $cp[1] ) ) ) ); ?></span>
						<?php else : ?>
							<span class="ktsale-now"><?php echo wc_price( (float) wc_get_price_to_display( $p ) ); ?></span>
							<span class="ktsale-note"><?php echo esc_html( $T['not_inc'] ); ?></span>
						<?php endif; ?>
					</div>
					<a class="ktsale-buy" rel="nofollow" href="<?php echo esc_url( 'live' === $state && $cp ? $live : $link ); ?>"
					   data-h-live="<?php echo esc_url( $cp ? $live : $link ); ?>" data-h-other="<?php echo esc_url( $link ); ?>"
					   data-t-live="<?php echo esc_attr( $cp ? ( $var ? $T['choose'] : $T['buy'] ) : $T['view'] ); ?>" data-t-before="<?php echo esc_attr( strtr( $T['soon'], $rep ) ); ?>" data-t-ended="<?php echo esc_attr( $T['view'] ); ?>"><?php
						echo esc_html( 'live' === $state ? ( $cp ? ( $var ? $T['choose'] : $T['buy'] ) : $T['view'] ) : ( 'before' === $state ? strtr( $T['soon'], $rep ) : $T['view'] ) ); ?></a>
				</div>
			</article>
		<?php endforeach; ?>
		</div>
	</section>

	<section class="ktsale-how">
		<h2 class="ktsale-h2"><?php echo esc_html( $T['how_h'] ); ?></h2>
		<ol class="ktsale-steps">
		<?php foreach ( $T['how'] as $i => $st ) : ?>
			<li><span class="ktsale-step-n"><?php echo esc_html( $bn ? self::bn_digits( $i + 1 ) : $i + 1 ); ?></span><b><?php echo esc_html( $st[0] ); ?></b><span><?php echo wp_kses_post( strtr( $st[1], $rep ) ); ?></span></li>
		<?php endforeach; ?>
		</ol>
	</section>

	<section class="ktsale-faq">
		<h2 class="ktsale-h2"><?php echo esc_html( $T['faq_h'] ); ?></h2>
		<?php foreach ( $T['faq'] as $i => $f ) : if ( 0 === $i && ! $end_text ) { continue; } ?>
			<details<?php echo 0 === $i ? ' open' : ''; ?>><summary><?php echo esc_html( $f[0] ); ?></summary><p><?php echo wp_kses_post( strtr( $f[1], $rep ) ); ?></p></details>
		<?php endforeach; ?>
		<?php if ( $a['whatsapp'] ) : $wa = preg_replace( '/\D+/', '', $a['whatsapp'] ); ?>
			<p class="ktsale-help"><?php echo wp_kses_post( strtr( $T['help'], array( '{wa}' => $wa, '{wa_show}' => esc_html( $a['whatsapp'] ) ) ) ); ?></p>
		<?php endif; ?>
	</section>
</div>
		<?php
		// The script goes AFTER the markup: printed before it, it ran while the section
		// did not exist yet, so the countdown never started (found in AUN 1.0.0).
		echo self::script();
		return ob_get_clean();
	}

	private static function bn_month( $s ) {
		return strtr( $s, array( 'January' => 'জানুয়ারি', 'February' => 'ফেব্রুয়ারি', 'March' => 'মার্চ', 'April' => 'এপ্রিল', 'May' => 'মে', 'June' => 'জুন',
			'July' => 'জুলাই', 'August' => 'আগস্ট', 'September' => 'সেপ্টেম্বর', 'October' => 'অক্টোবর', 'November' => 'নভেম্বর', 'December' => 'ডিসেম্বর',
			'Jan' => 'জানু', 'Feb' => 'ফেব্রু', 'Mar' => 'মার্চ', 'Apr' => 'এপ্রিল', 'Jun' => 'জুন', 'Jul' => 'জুলাই', 'Aug' => 'আগস্ট', 'Sep' => 'সেপ্ট', 'Oct' => 'অক্টো', 'Nov' => 'নভে', 'Dec' => 'ডিসে',
			'am' => 'এএম', 'pm' => 'পিএম' ) );
	}

	/* ------------------------------------------------------------------ Buy now applies the code */

	/** A registered sale-page code, inside its campaign window. */
	private static function usable( $code ) {
		$code = strtoupper( trim( (string) $code ) );
		$all  = (array) get_option( self::OPT_CODES, array() );
		if ( '' === $code || ! isset( $all[ $code ] ) ) { return ''; }
		list( $start, $end ) = $all[ $code ];
		$now = time();
		if ( ( $start && $now < $start ) || ( $end && $now >= $end ) ) { return ''; }
		return $code;
	}

	/** Product page reached from a "Choose colour" button: remember the code for this visit. */
	public static function remember_code() {
		if ( empty( $_GET[ self::ARG ] ) || ! function_exists( 'WC' ) || ! WC()->session ) { return; }
		$code = self::usable( wp_unslash( $_GET[ self::ARG ] ) );
		if ( '' === $code ) { return; }
		if ( ! WC()->session->has_session() ) { WC()->session->set_customer_session_cookie( true ); }
		WC()->session->set( self::SESSION, $code );
	}

	public static function apply_code() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) { return; }
		$code = isset( $_REQUEST[ self::ARG ] ) ? self::usable( wp_unslash( $_REQUEST[ self::ARG ] ) ) : '';
		if ( '' === $code && WC()->session ) { $code = self::usable( WC()->session->get( self::SESSION ) ); }
		if ( '' === $code || WC()->cart->has_discount( wc_format_coupon_code( $code ) ) ) { return; }
		WC()->cart->apply_coupon( $code ); // WooCommerce shows its own "Coupon code applied" notice
	}

	/** After a Buy-now add, drop ?add-to-cart from the address so a refresh can't add a second one. */
	public static function clean_url() {
		if ( wp_doing_ajax() || empty( $_GET['add-to-cart'] ) || empty( $_GET[ self::ARG ] ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { return; }
		wp_safe_redirect( remove_query_arg( array( 'add-to-cart', self::ARG, 'quantity' ) ) );
		exit;
	}

	public static function purge_pages() {
		if ( ! function_exists( 'rocket_clean_post' ) ) { return; }
		foreach ( (array) get_option( self::OPT_PAGES, array() ) as $id ) { rocket_clean_post( (int) $id ); }
	}

	/* ------------------------------------------------------------------ CSS + JS (once per page) */

	private static function assets() {
		if ( self::$assets_done ) { return ''; }
		self::$assets_done = true;
		return <<<'HTML'
<style id="ktsale-css" data-no-optimize="1" data-no-minify="1">
.ktsale{--choc:#654321;--deep:#3a2412;--tan:#a08565;--sun:#FFBC00;--gold:#f0cf7a;--cream:#faf6f0;--sand:#f3ece3;--ink:#3b2d22;--mut:#75695c;--line:#ebe2d6;--ok:#2f6b42;
 --serif:'Playfair Display',Georgia,'Times New Roman',serif;color:var(--ink);box-sizing:border-box;max-width:1080px;margin:0 auto;padding:30px 15px 56px}
/* On a full-width page template the block lines up with Flatsome's 1080px header and footer; inside a column it just fills it. */
.col .ktsale,.container .ktsale,.row .ktsale{max-width:none;padding:0;margin:0 0 40px}
.ktsale *{box-sizing:border-box}
.ktsale[data-bn="1"]{--serif:'Hind Siliguri','Noto Sans Bengali','Nirmala UI',sans-serif}
.ktsale-admin{background:#fff8e1;border:1px solid #f3c46b;border-left:5px solid #d97706;border-radius:10px;padding:12px 16px;margin:0 0 18px;font-size:14px;color:#78350f}
.ktsale-admin ul{margin:6px 0 0 18px}

/* hero */
.ktsale-hero{position:relative;display:grid;grid-template-columns:1fr;gap:10px 26px;align-items:center;padding:44px 48px;border-radius:26px;overflow:hidden;color:#fff;
 background:radial-gradient(80% 110% at 72% 38%,#7a4f2b 0%,#56361b 38%,#352010 72%,#24150a 100%);box-shadow:0 30px 70px -36px rgba(40,22,6,.85)}
.ktsale-hero.has-art{grid-template-columns:minmax(0,1.02fr) minmax(0,.98fr)}
.ktsale-hero:before{content:"";position:absolute;inset:14px;border:1px solid rgba(240,207,122,.28);border-radius:18px;pointer-events:none}
.ktsale-hero:after{content:"";position:absolute;inset:0;background:repeating-linear-gradient(115deg,rgba(255,255,255,.025) 0 2px,transparent 2px 7px);pointer-events:none}
.ktsale-hero>*{position:relative;z-index:1}
.ktsale-hero-main{min-width:0}
.ktsale-pill{display:inline-flex;align-items:center;gap:12px;color:var(--sun);font-weight:700;font-size:14px;letter-spacing:.28em;text-transform:uppercase}
.ktsale-pill i{display:block;width:34px;height:1px;background:linear-gradient(90deg,transparent,var(--sun))}
.ktsale-pill i:last-child{transform:scaleX(-1)}
.ktsale[data-bn="1"] .ktsale-pill{letter-spacing:.04em;font-size:17px}
.ktsale .ktsale-h1{margin:12px 0 6px;color:#fff;font-family:var(--serif);font-size:clamp(36px,5.4vw,62px);line-height:1.05;font-weight:700;letter-spacing:-.01em}
.ktsale-nw{white-space:nowrap}
.ktsale-h1 em{font-style:normal;background:linear-gradient(180deg,#fff3cf 8%,#f3cf6c 48%,#d6a039 95%);-webkit-background-clip:text;background-clip:text;color:transparent}
.ktsale[data-bn="1"] .ktsale-h1{line-height:1.25;font-weight:700}
.ktsale-dates{margin:0 0 18px;color:#ecdcc5;font-size:17px;font-weight:600;letter-spacing:.02em}
.ktsale-cd-l{display:block;font-size:12.5px;letter-spacing:.14em;text-transform:uppercase;color:#d8c2a3;font-weight:700;margin-bottom:8px}
.ktsale-cd-boxes{display:flex;gap:10px}
.ktsale-cd-box{display:flex;flex-direction:column;align-items:center;min-width:70px;padding:10px 8px 8px;border-radius:14px;background:rgba(255,255,255,.06);border:1px solid rgba(240,207,122,.35)}
.ktsale-cd-box b{font-size:30px;line-height:1.1;font-weight:700;font-variant-numeric:tabular-nums;color:#fff}
.ktsale-cd-box i{font-style:normal;font-size:12px;color:#d8c2a3;margin-top:2px}
.ktsale-ended-msg{display:none;margin:0;font-size:18px;font-weight:700;color:var(--sun)}
.ktsale[data-state=ended] .ktsale-cd-boxes,.ktsale[data-state=ended] .ktsale-cd-l{display:none}
.ktsale[data-state=ended] .ktsale-ended-msg{display:block}
.ktsale[data-state=ended] .ktsale-ticket,.ktsale[data-state=ended] .ktsale-badge,.ktsale[data-state=ended] .ktsale-price del,.ktsale[data-state=ended] .ktsale-save{display:none}
.ktsale-ticket{display:flex;flex-direction:column;gap:8px;max-width:420px;margin-top:22px;padding:16px 18px;border:2px dashed rgba(240,207,122,.75);border-radius:16px;background:rgba(20,11,4,.35)}
.ktsale-ticket-l{font-size:11.5px;letter-spacing:.14em;text-transform:uppercase;color:#d8c2a3;font-weight:700}
.ktsale-ticket-row{display:flex;align-items:center;gap:12px;justify-content:space-between}
.ktsale-code{font-size:28px;font-weight:800;letter-spacing:.1em;color:var(--sun)}
.ktsale .ktsale-copy{margin:0;min-height:40px;padding:0 18px;border:0;border-radius:10px;background:var(--sun);color:var(--deep);font-weight:800;font-size:14px;line-height:1;text-transform:none;letter-spacing:0;cursor:pointer}
.ktsale .ktsale-copy:hover{background:#ffcb3d}
.ktsale .ktsale-copy.is-done{background:var(--ok);color:#fff}
.ktsale-ticket-note{font-size:13px;color:#ecdcc5;line-height:1.45}
.ktsale-ticket-note b{color:#fff}
.ktsale-art{align-self:end;margin:0 -18px -26px 0}
.ktsale-art img{display:block;width:100%;height:auto;filter:drop-shadow(0 26px 30px rgba(0,0,0,.35))}

/* trust row */
.ktsale-trust{list-style:none;margin:18px 0 0;padding:0;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
.ktsale-trust li{margin:0;padding:0}
.ktsale-trust-in{display:flex;align-items:center;gap:12px;height:100%;padding:14px 16px;border:1px solid var(--line);border-radius:14px;background:var(--cream);color:var(--ink);text-decoration:none}
a.ktsale-trust-in:hover{border-color:#d9c6ad}
.ktsale-trust-i{flex:0 0 auto;display:flex;color:var(--choc)}
.ktsale-trust b{display:block;font-size:14.5px;line-height:1.25;color:var(--ink)}
.ktsale-trust small{display:block;font-size:12.5px;line-height:1.35;color:var(--mut);margin-top:2px}

/* grid */
.ktsale-grid-wrap{margin-top:46px}
.ktsale .ktsale-h2{margin:0 0 4px;font-family:var(--serif);font-size:clamp(24px,3.2vw,34px);font-weight:700;color:var(--deep);text-align:center}
.ktsale-sub{margin:0 0 18px;text-align:center;color:var(--mut)}
.ktsale-chips{display:flex;flex-wrap:wrap;justify-content:center;gap:8px;margin:0 0 22px}
.ktsale .ktsale-chip{margin:0;min-height:38px;padding:0 16px;border:1px solid #dccbb5;border-radius:999px;background:#fff;color:var(--ink);font-size:14px;font-weight:600;line-height:1;text-transform:none;letter-spacing:0;cursor:pointer}
.ktsale .ktsale-chip span{color:var(--mut);font-weight:500;margin-left:2px}
.ktsale .ktsale-chip.is-on{background:var(--choc);border-color:var(--choc);color:#fff}
.ktsale .ktsale-chip.is-on span{color:#e9d9c3}
.ktsale-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:18px}
.ktsale-card{position:relative;display:flex;flex-direction:column;background:#fff;border:1px solid var(--line);border-radius:18px;overflow:hidden;transition:box-shadow .2s,transform .2s}
.ktsale-card:hover{box-shadow:0 20px 40px -22px rgba(101,67,33,.45);transform:translateY(-2px)}
.ktsale-card[hidden]{display:none}
.ktsale-media{position:relative;display:block;aspect-ratio:1/1;background:#f6f0e8;padding:12px}
.ktsale-media img{width:100%;height:100%;object-fit:contain;display:block;mix-blend-mode:multiply}
.ktsale-badge{position:absolute;top:10px;left:10px;padding:5px 10px;border-radius:999px;background:var(--choc);color:#fff;font-weight:800;font-size:13px;letter-spacing:.02em}
.ktsale-left{position:absolute;top:10px;right:10px;padding:5px 10px;border-radius:999px;background:#fff;color:#a4262c;font-weight:700;font-size:12px;box-shadow:0 2px 8px rgba(60,30,10,.12)}
.ktsale-body{display:flex;flex-direction:column;gap:6px;padding:14px 16px 16px;flex:1}
.ktsale-cat{font-size:11px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:var(--mut)}
.ktsale[data-bn="1"] .ktsale-cat{letter-spacing:.02em;font-size:12.5px;text-transform:none}
.ktsale .ktsale-name{margin:0;font-size:15.5px;font-weight:700;line-height:1.3}
.ktsale-name a{color:var(--ink);text-decoration:none}
.ktsale-dots{display:flex;align-items:center;gap:5px}
.ktsale-dots i{display:block;width:14px;height:14px;border-radius:50%;box-shadow:inset 0 0 0 1px rgba(0,0,0,.14)}
.ktsale-dots em{font-style:normal;font-size:12.5px;color:var(--mut);margin-left:4px}
.ktsale-price{display:flex;flex-wrap:wrap;align-items:baseline;gap:2px 8px;margin-top:2px}
.ktsale-now{font-size:21px;font-weight:800;color:var(--choc)}
.ktsale-now small{font-size:14px;margin-left:1px}
.ktsale-price del{color:#9a8e80;font-size:14px}
.ktsale-save{flex-basis:100%;font-size:12.5px;font-weight:700;color:var(--ok)}
.ktsale-note{flex-basis:100%;font-size:12.5px;color:var(--mut)}
.ktsale .ktsale-buy{display:flex;align-items:center;justify-content:center;min-height:44px;margin-top:auto;border-radius:12px;background:linear-gradient(135deg,#654321,#7a5634);color:#fff;font-weight:800;font-size:14.5px;text-decoration:none;box-shadow:0 10px 22px -14px rgba(101,67,33,.9)}
.ktsale-price+.ktsale-buy{margin-top:10px}
.ktsale .ktsale-buy:hover{color:#fff;filter:brightness(1.08)}
.ktsale[data-state=before] .ktsale-buy,.ktsale[data-state=ended] .ktsale-buy,.ktsale-card.is-excluded .ktsale-buy{background:var(--sand);color:var(--ink);box-shadow:none}

/* how + faq */
.ktsale-how,.ktsale-faq{margin-top:48px}
.ktsale-steps{list-style:none;margin:18px 0 0;padding:0;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}
.ktsale-steps li{display:flex;flex-direction:column;gap:6px;padding:20px;border:1px solid var(--line);border-radius:16px;background:var(--cream);margin:0}
.ktsale-step-n{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:50%;background:var(--choc);color:#fff;font-weight:800}
.ktsale-steps b{font-size:16.5px;color:var(--deep)}
.ktsale-steps span:last-child{color:var(--mut);font-size:14.5px;line-height:1.5}
.ktsale-faq details{border:1px solid var(--line);border-radius:14px;padding:14px 18px;margin:10px auto 0;max-width:820px;background:#fff}
.ktsale-faq summary{cursor:pointer;font-weight:700;font-size:16px;color:var(--deep)}
.ktsale-faq p{margin:10px 0 0;color:#5b4d40;line-height:1.6}
.ktsale-help{text-align:center;margin-top:16px;color:var(--mut)}
.ktsale-help a{color:var(--choc);font-weight:700}

@media (max-width:900px){.ktsale-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.ktsale-trust{grid-template-columns:repeat(2,minmax(0,1fr))}.ktsale-steps{grid-template-columns:1fr}}
@media (max-width:700px){
 .ktsale{padding:14px 12px 40px}
 .ktsale-hero,.ktsale-hero.has-art{grid-template-columns:1fr;padding:22px 20px 24px;border-radius:20px;text-align:center}
 .ktsale-hero:before{inset:8px;border-radius:14px}
 .ktsale-art{order:-1;margin:-6px auto -4px;max-width:420px}
 .ktsale-pill{font-size:12.5px;letter-spacing:.22em}
 .ktsale-cd-boxes{justify-content:center}.ktsale-cd-box{min-width:0;flex:1;max-width:80px}.ktsale-cd-box b{font-size:24px}
 .ktsale-ticket{margin:18px auto 0;text-align:left}
 .ktsale-code{font-size:23px}
 .ktsale-trust{gap:8px}.ktsale-trust-in{padding:11px 12px;gap:9px}.ktsale-trust b{font-size:13.5px}.ktsale-trust small{font-size:12px}
 .ktsale-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
 .ktsale-chips{flex-wrap:nowrap;justify-content:flex-start;overflow-x:auto;margin:0 -12px 16px;padding:0 12px 4px;scrollbar-width:none}
 .ktsale-chips::-webkit-scrollbar{display:none}
 .ktsale .ktsale-chip{flex:0 0 auto}
 .ktsale-media{padding:8px}
 .ktsale-body{padding:10px 11px 12px;gap:5px}
 .ktsale .ktsale-name{font-size:13.5px}
 .ktsale-now{font-size:18px}.ktsale-price del{font-size:12.5px}.ktsale-save{font-size:11.5px}
 .ktsale-dots i{width:12px;height:12px}.ktsale-dots em{font-size:11.5px}
 .ktsale .ktsale-buy{min-height:40px;font-size:13.5px;border-radius:10px}
 .ktsale-badge{top:7px;left:7px;padding:3px 8px;font-size:11.5px}.ktsale-left{top:7px;right:7px;padding:3px 8px;font-size:11px}
}
</style>
HTML;
	}

	private static function script() {
		if ( self::$script_done ) { return ''; }
		self::$script_done = true;
		return <<<'HTML'
<script data-no-optimize="1" data-no-minify="1" data-cfasync="false">
(function(){
  /* ktsale: countdown + state flips + copy + category chips. Listeners carry isRocket so
     WP Rocket's Delay JS cannot park them until the first tap. */
  function on(el,t,f){ el.addEventListener(t,f,{isRocket:true}); }
  var BN=['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
  function init(root){
    if(root.getAttribute('data-ready')) return; root.setAttribute('data-ready','1');
    var start=+root.getAttribute('data-start')||0, end=+root.getAttribute('data-end')||0, bn=root.getAttribute('data-bn')==='1';
    var lab=root.querySelector('.ktsale-cd-l'), boxes=root.querySelectorAll('.ktsale-cd-box b');
    function d(n){ var s=(n<10?'0':'')+n; return bn?s.replace(/[0-9]/g,function(x){return BN[+x];}):s; }
    function tick(){
      var now=Date.now()/1000, st=(start&&now<start)?'before':((end&&now>=end)?'ended':'live');
      if(root.getAttribute('data-state')!==st){
        root.setAttribute('data-state',st);
        root.querySelectorAll('.ktsale-buy').forEach(function(a){
          a.href = st==='live' ? a.getAttribute('data-h-live') : a.getAttribute('data-h-other');
          a.textContent = a.getAttribute('data-t-'+st) || a.textContent;
        });
      }
      if(lab){ lab.textContent = lab.getAttribute(st==='before'?'data-l-before':'data-l-live'); }
      var target = st==='before'?start:end, left=Math.max(0,Math.floor(target-now));
      if(boxes.length===4){
        boxes[0].textContent=d(Math.floor(left/86400)); boxes[1].textContent=d(Math.floor(left%86400/3600));
        boxes[2].textContent=d(Math.floor(left%3600/60)); boxes[3].textContent=d(left%60);
      }
      if(st!=='ended') setTimeout(tick,1000);
    }
    tick();
    root.querySelectorAll('.ktsale-copy').forEach(function(b){
      on(b,'click',function(e){
        if(e&&e.stopPropagation) e.stopPropagation();
        var code=b.getAttribute('data-code'), done=false;
        function ok(){ if(done) return; done=true; b.textContent=b.getAttribute('data-t-copied'); b.classList.add('is-done'); setTimeout(function(){ b.textContent=b.getAttribute('data-t-copy'); b.classList.remove('is-done'); },2500); }
        function legacy(){ var t=document.createElement('textarea'); t.value=code; t.style.cssText='position:fixed;opacity:0'; document.body.appendChild(t); t.select(); try{ document.execCommand('copy'); }catch(x){} document.body.removeChild(t); ok(); }
        if(navigator.clipboard&&window.isSecureContext){ var g=setTimeout(legacy,800); navigator.clipboard.writeText(code).then(function(){ clearTimeout(g); ok(); },function(){ clearTimeout(g); legacy(); }); } else { legacy(); }
      });
    });
    var chips=root.querySelectorAll('.ktsale-chip'), cards=root.querySelectorAll('.ktsale-card');
    chips.forEach(function(c){
      on(c,'click',function(e){
        if(e&&e.stopPropagation) e.stopPropagation();
        var cat=c.getAttribute('data-cat');
        chips.forEach(function(x){ var me=x===c; x.classList.toggle('is-on',me); x.setAttribute('aria-pressed',me?'true':'false'); });
        cards.forEach(function(k){ k.hidden = !!cat && k.getAttribute('data-cat')!==cat; });
      });
    });
  }
  function run(){ document.querySelectorAll('.ktsale').forEach(init); }
  run();
  /* also once the page has finished parsing, for a second copy further down */
  if(document.readyState==='loading'){ document.addEventListener('DOMContentLoaded', run, {isRocket:true}); }
})();
</script>
HTML;
	}
}
Kohthai_Sale_Page::init();

/* WP Rocket: the countdown must run with the page, not after the first tap; and keep the
   state attributes (data-state=…) and [hidden] cards out of Remove Unused CSS. */
add_filter( 'rocket_delay_js_exclusions', function ( $ex ) { $ex[] = 'ktsale'; return $ex; } );
add_filter( 'rocket_excluded_inline_js_content', function ( $ex ) { $ex[] = 'ktsale'; return $ex; } );
add_filter( 'rocket_rucss_safelist', function ( $s ) { $s[] = '.ktsale'; return (array) $s; } );

<?php
/**
 * Plugin Name: AUN Sale Page
 * Description: [aun_sale_page] — a campaign landing page (e.g. 11.11): live countdown, every projector at its campaign price, one-tap "Buy now" that adds the coupon for the customer, how it works and FAQ. English + বাংলা.
 * Version: 1.0.1
 * Author: Smart Living Bangladesh
 *
 * WHY A PAGE AND NOT JUST A COUPON
 *   A coupon hides the saving until checkout: on the product page the customer still
 *   sees the full price. This page shows the price AFTER the code on every model,
 *   counts down to the end, and its "Buy now" puts the product in the cart with the
 *   code already applied — nothing to remember, nothing to type.
 *
 * WHERE THE NUMBERS COME FROM
 *   - Dates: the AUN Campaign Bar's global campaign (start / end), or start="" end="".
 *   - Discount: the REAL WooCommerce coupon. Each product is checked with the coupon's
 *     own rules (excluded products, "exclude sale items", expiry), so the page can
 *     never promise a price the checkout will not give. If the coupon does not exist
 *     yet, percent="10" is used and admins see a warning on the page.
 *
 * USAGE (one page, e.g. /11-11-sale/):
 *   [aun_sale_page code="AUN1111" name="11.11"]
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class AUN_Sale_Page {
	const OPT_CODES = 'aun_sale_page_codes'; // code => array( start, end ) — the codes a Buy-now link may apply
	const OPT_PAGES = 'aun_sale_page_pages'; // page ids carrying the shortcode, for cache purges
	const SESSION   = 'aun_sale_code';

	private static $assets_done = false;
	private static $script_done = false;

	public static function init() {
		add_shortcode( 'aun_sale_page', array( __CLASS__, 'render' ) );
		// Buy now = add to cart + apply the code (see apply_code()).
		add_action( 'template_redirect', array( __CLASS__, 'remember_code' ), 5 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'apply_code' ), 20 );
		add_action( 'wp_loaded', array( __CLASS__, 'clean_url' ), 30 );
		// Prices on the page follow the products: drop its cached copy when one changes.
		add_action( 'woocommerce_update_product', array( __CLASS__, 'purge_pages' ) );
		add_action( 'woocommerce_coupon_options_save', array( __CLASS__, 'purge_pages' ) );
	}

	/* ------------------------------------------------------------------ config */

	private static function campaign_window() {
		if ( class_exists( 'AUN_Campaign_Notice_Bar' ) ) {
			$o = AUN_Campaign_Notice_Bar::get_options();
			if ( '1' === $o['enabled'] ) {
				return AUN_Campaign_Notice_Bar::window_ts();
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

	public static function is_bn() {
		if ( class_exists( 'AUN_Campaign_Notice_Bar' ) ) {
			return AUN_Campaign_Notice_Bar::is_bn();
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		return (bool) preg_match( '#^/bn(/|$|\?)#i', $uri ) || 0 === stripos( get_locale(), 'bn' );
	}

	private static function bn_digits( $s ) {
		return str_replace( range( 0, 9 ), array( '০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯' ), (string) $s );
	}

	private static function t( $bn ) {
		return $bn ? array(
			'pill'      => '{name} অফার',
			'h1'        => 'সব AUN প্রজেক্টরে <em>{pct}% ছাড়</em>',
			'h1_flat'   => 'সব AUN প্রজেক্টরে <em>বিশেষ ছাড়</em>',
			'dates'     => 'শুধু {dates}',
			'starts'    => 'শুরু হতে বাকি',
			'ends'      => 'শেষ হতে বাকি',
			'ended'     => 'এই অফার শেষ হয়ে গেছে',
			'd' => 'দিন', 'h' => 'ঘণ্টা', 'm' => 'মিনিট', 's' => 'সেকেন্ড',
			'code_l'    => 'কুপন কোড',
			'copy'      => 'কপি', 'copied' => 'কপি হয়েছে',
			'auto'      => '<b>এখনই কিনুন</b> চাপলে কোডটি আমরাই লাগিয়ে দেব — কিছু টাইপ করতে হবে না।',
			'price_l'   => '{name} দাম',
			'save'      => 'সাশ্রয় {amount}',
			'buy'       => 'এখনই কিনুন',
			'choose'    => 'রং বেছে নিন',
			'soon'      => '{start} থেকে',
			'view'      => 'দেখুন',
			'details'   => 'বিস্তারিত',
			'not_inc'   => 'এই মডেলে কুপন প্রযোজ্য নয়',
			'grid_h'    => 'আপনার প্রজেক্টর বেছে নিন',
			'grid_sub'  => 'কম দাম থেকে বেশি — সব দামে কুপনের ছাড় ধরা আছে।',
			'finder'    => 'কোনটা নেবেন বুঝতে পারছেন না? <a href="{url}">প্রজেক্টর ফাইন্ডার</a> আপনার রুমের মাপ অনুযায়ী মিলিয়ে দেবে।',
			'how_h'     => 'কীভাবে ছাড় পাবেন',
			'how'       => array(
				array( 'বেছে নিন', 'ওপরের তালিকা থেকে আপনার প্রজেক্টর বেছে নিন।' ),
				array( 'এখনই কিনুন চাপুন', 'কুপন {code} নিজে থেকেই লেগে যাবে। অন্যভাবে কিনলে চেকআউটে কোডটি দিন।' ),
				array( 'অর্ডার সম্পন্ন করুন', 'চেকআউটে দেখে নিন — {pct}% ছাড় সেখানে দেখাবে।' ),
			),
			'faq_h'     => 'সাধারণ প্রশ্ন',
			'faq'       => array(
				array( 'অফার কখন শেষ হবে?', '{end_text}। এর পরে কোডটি আর কাজ করবে না।' ),
				array( 'কুপন কোড কোথায় দেব?', '<b>এখনই কিনুন</b> চাপলে কোডটি নিজে থেকেই লাগে। অন্যভাবে কার্টে পণ্য যোগ করলে চেকআউটে <b>{code}</b> দিন।' ),
				array( 'কোন কোন প্রজেক্টরে ছাড়?', 'এই পেজে যে মডেলগুলো আছে, সবগুলোতে। কোনো মডেলে কুপন প্রযোজ্য না হলে কার্ডেই তা লেখা থাকবে।' ),
			),
			'help'      => 'আরও প্রশ্ন? আমাদের WhatsApp-এ লিখুন: <a href="https://wa.me/{wa}">{wa_show}</a>',
		) : array(
			'pill'      => '{name} SALE',
			'h1'        => '<em>{pct}% OFF</em> all AUN projectors',
			'h1_flat'   => '<em>Special prices</em> on all AUN projectors',
			'dates'     => '{dates} only',
			'starts'    => 'Starts in',
			'ends'      => 'Ends in',
			'ended'     => 'This offer has ended',
			'd' => 'days', 'h' => 'hours', 'm' => 'min', 's' => 'sec',
			'code_l'    => 'Coupon code',
			'copy'      => 'Copy', 'copied' => 'Copied',
			'auto'      => 'Tap <b>Buy now</b> and we add the code for you — nothing to type.',
			'price_l'   => '{name} price',
			'save'      => 'You save {amount}',
			'buy'       => 'Buy now',
			'choose'    => 'Choose colour',
			'soon'      => 'From {start}',
			'view'      => 'View',
			'details'   => 'Details',
			'not_inc'   => 'The code does not apply to this model',
			'grid_h'    => 'Pick your projector',
			'grid_sub'  => 'Lowest price first — every price already includes the code.',
			'finder'    => 'Not sure which one? The <a href="{url}">Projector Finder</a> matches one to your room size.',
			'how_h'     => 'How to get your discount',
			'how'       => array(
				array( 'Pick', 'Choose your projector from the list above.' ),
				array( 'Tap Buy now', 'The code {code} is applied for you. Shopping another way? Enter it at checkout.' ),
				array( 'Check out', 'Your {pct}% discount shows at checkout before you pay.' ),
			),
			'faq_h'     => 'Questions',
			'faq'       => array(
				array( 'When does the offer end?', '{end_text}. After that the code stops working.' ),
				array( 'Where do I enter the code?', '<b>Buy now</b> applies it for you. If you add a projector to the cart another way, enter <b>{code}</b> at checkout.' ),
				array( 'Which projectors are included?', 'Every model on this page. If the code does not apply to one of them, its card says so.' ),
			),
			'help'      => 'More questions? WhatsApp us: <a href="https://wa.me/{wa}">{wa_show}</a>',
		);
	}

	/** One honest line per current model — the same advice as the 7 Nov model guide. */
	private static function best_for( $name, $bn ) {
		$m = array(
			'A32 Pro'  => array( 'Portable · movie nights in a dark room', 'পোর্টেবল · অন্ধকার ঘরে মুভি নাইট' ),
			'A005'     => array( 'Small rooms · 100″ from 8 ft', 'ছোট রুম · ৮ ফুটে ১০০ ইঞ্চি' ),
			'A004 Pro' => array( 'Full HD on a budget', 'বাজেটে Full HD' ),
			'A45 Pro'  => array( 'First home cinema · Genuine Android TV', 'প্রথম হোম সিনেমা · Genuine Android TV' ),
			'U002 Pro' => array( 'Sealed dust-proof engine · TOF auto focus', 'সিলড ডাস্ট-প্রুফ ইঞ্জিন · TOF অটো ফোকাস' ),
			'U001 Pro' => array( 'Giant screen · up to 300″, our brightest', 'বিশাল পর্দা · ৩০০ ইঞ্চি পর্যন্ত, সবচেয়ে উজ্জ্বল' ),
		);
		foreach ( $m as $model => $txt ) {
			// "A005" must not match "A005 Pro"
			if ( preg_match( '/\bAUN\s+' . preg_quote( $model, '/' ) . '(?!\s*Pro)\b/i', $name ) || ( false !== strpos( $model, 'Pro' ) && preg_match( '/\b' . preg_quote( $model, '/' ) . '\b/i', $name ) ) ) {
				return $bn ? $txt[1] : $txt[0];
			}
		}
		return '';
	}

	/** "AUN U002 Pro Full HD Dustproof …" -> "U002 Pro". */
	private static function model( $name ) {
		if ( preg_match( '/\bAUN\s+([A-Z]{1,6}\d{1,4}[A-Z]?(?:\s+(?:Pro|Plus|Max|Young))?)\b/', $name, $m ) ) {
			return $m[1];
		}
		return $name;
	}

	/* ------------------------------------------------------------------ products + coupon */

	private static function products( $a ) {
		$args = array( 'status' => 'publish', 'limit' => 60, 'stock_status' => 'instock', 'return' => 'objects' );
		if ( '' !== trim( $a['ids'] ) ) {
			$args['include'] = array_map( 'absint', explode( ',', $a['ids'] ) );
		} else {
			$args['category'] = array_filter( array_map( 'trim', explode( ',', $a['categories'] ) ) );
		}
		$out = array();
		foreach ( (array) wc_get_products( $args ) as $p ) {
			if ( ! $p->is_purchasable() || (float) $p->get_price() <= 0 ) { continue; }   // retired models show ৳0
			if ( taxonomy_exists( 'product_discontinued' ) && has_term( 'dp-discontinued', 'product_discontinued', $p->get_id() ) ) { continue; }
			$out[ $p->get_id() ] = $p;
		}
		uasort( $out, function ( $x, $y ) { return (float) $x->get_price() <=> (float) $y->get_price(); } );
		return $out;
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

	/* ------------------------------------------------------------------ render */

	public static function render( $atts ) {
		if ( ! function_exists( 'wc_get_products' ) ) { return ''; }
		$a = shortcode_atts( array(
			'code' => '', 'name' => '', 'percent' => '10', 'start' => '', 'end' => '',
			'categories' => 'home-entertainment-projector,professional-projector,portable-projector',
			'ids' => '', 'finder' => '/projector-finder/', 'whatsapp' => '',
		), $atts, 'aun_sale_page' );

		$bn   = self::is_bn();
		$T    = self::t( $bn );
		$code = strtoupper( trim( (string) $a['code'] ) );
		if ( '' === $code && class_exists( 'AUN_Campaign_Notice_Bar' ) ) {
			$code = strtoupper( trim( (string) ( AUN_Campaign_Notice_Bar::get_options()['popup_code'] ?? '' ) ) );
		}
		$w = self::campaign_window();
		if ( '' !== $a['start'] ) { $w['start'] = self::ts( $a['start'] ); }
		if ( '' !== $a['end'] )   { $w['end']   = self::ts( $a['end'] ); }

		$coupon = null;
		$warn   = array();
		if ( '' !== $code ) {
			$c = new WC_Coupon( $code );
			if ( $c->get_id() ) {
				$coupon = $c;
				$exp = $c->get_date_expires();
				if ( $exp && $w['end'] && $exp->getTimestamp() < $w['end'] ) {
					$warn[] = 'Coupon ' . $code . ' expires on ' . wp_date( 'j M Y, g:i a', $exp->getTimestamp() ) . ' — before the campaign ends.';
				}
			} else {
				$warn[] = 'Coupon <b>' . esc_html( $code ) . '</b> does not exist yet (WooCommerce → Marketing → Coupons). Until it does, prices here use ' . (int) $a['percent'] . '% but checkout gives no discount.';
			}
		} else {
			$warn[] = 'No coupon code: add code="…" to the shortcode, or set it in AUN Campaign Bar → Popup banner.';
		}
		if ( ! $w['start'] && ! $w['end'] ) {
			$warn[] = 'No campaign dates: switch the AUN Campaign Bar campaign on with a start and end date, or add start="2026-11-11 00:00" end="2026-11-13 23:59".';
		}
		$pct  = $coupon && 'percent' === $coupon->get_discount_type() ? (float) $coupon->get_amount() : (float) $a['percent'];
		$name = trim( (string) $a['name'] ) ?: ( $bn ? 'বিশেষ' : 'Special' );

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
		// The end as people say it: "23:59" reads 11:59 pm; a midnight end ("00:00" the
		// next day) reads 11:59 pm of the last day, never "12:00 am Saturday".
		$end_show = ( $w['end'] && '0000' === wp_date( 'Hi', $w['end'], new DateTimeZone( 'Asia/Dhaka' ) ) ) ? $w['end'] - 60 : $w['end'];
		$end_text = $w['end'] ? ( $bn ? $fmt( $end_show, 'j F, g:i a' ) . ' (বাংলাদেশ সময়)' : 'At ' . $fmt( $end_show, 'g:i a \o\n l, j F' ) . ' (Bangladesh time)' ) : '';
		$start_s  = $w['start'] ? $fmt( $w['start'], 'j M' ) : '';
		$rep      = array( '{name}' => esc_html( $name ), '{pct}' => esc_html( $bn ? self::bn_digits( (int) $pct ) : (int) $pct ), '{code}' => '<b>' . esc_html( $code ) . '</b>',
			'{dates}' => esc_html( $dates ), '{end_text}' => esc_html( $end_text ), '{start}' => esc_html( $start_s ), '{url}' => esc_url( $a['finder'] ) );
		$s = function ( $key ) use ( $T, $rep ) { return strtr( $T[ $key ], $rep ); };

		$checkout = wc_get_checkout_url();
		ob_start();
		echo self::assets();
		?>
<div class="aunsale" data-start="<?php echo (int) $w['start']; ?>" data-end="<?php echo (int) $w['end']; ?>" data-state="<?php echo esc_attr( $state ); ?>" data-bn="<?php echo $bn ? 1 : 0; ?>">
<?php if ( $warn && current_user_can( 'manage_woocommerce' ) ) : ?>
	<div class="aunsale-admin"><strong>Only admins see this:</strong><ul><li><?php echo implode( '</li><li>', array_map( 'wp_kses_post', $warn ) ); ?></li></ul></div>
<?php endif; ?>
	<section class="aunsale-hero">
		<div class="aunsale-hero-main">
			<span class="aunsale-pill">🎁 <?php echo $s( 'pill' ); ?></span>
			<h1 class="aunsale-h1"><?php echo $s( $pct > 0 ? 'h1' : 'h1_flat' ); ?></h1>
			<?php if ( $dates ) : ?><p class="aunsale-dates"><?php echo $s( 'dates' ); ?></p><?php endif; ?>
			<?php if ( $w['end'] ) : ?>
			<div class="aunsale-cd">
				<span class="aunsale-cd-l" data-l-before="<?php echo esc_attr( $T['starts'] ); ?>" data-l-live="<?php echo esc_attr( $T['ends'] ); ?>"><?php echo esc_html( 'before' === $state ? $T['starts'] : $T['ends'] ); ?></span>
				<div class="aunsale-cd-boxes">
					<?php foreach ( array( 'd', 'h', 'm', 's' ) as $u ) : ?><span class="aunsale-cd-box"><b data-u="<?php echo $u; ?>">00</b><i><?php echo esc_html( $T[ $u ] ); ?></i></span><?php endforeach; ?>
				</div>
				<p class="aunsale-ended-msg"><?php echo esc_html( $T['ended'] ); ?></p>
			</div>
			<?php endif; ?>
		</div>
		<?php if ( $code ) : ?>
		<div class="aunsale-ticket">
			<span class="aunsale-ticket-l"><?php echo esc_html( $T['code_l'] ); ?></span>
			<span class="aunsale-ticket-row"><b class="aunsale-code"><?php echo esc_html( $code ); ?></b>
				<button type="button" class="aunsale-copy" data-code="<?php echo esc_attr( $code ); ?>" data-t-copy="<?php echo esc_attr( $T['copy'] ); ?>" data-t-copied="<?php echo esc_attr( $T['copied'] ); ?>"><?php echo esc_html( $T['copy'] ); ?></button></span>
			<span class="aunsale-ticket-note"><?php echo wp_kses_post( $T['auto'] ); ?></span>
		</div>
		<?php endif; ?>
	</section>

	<section class="aunsale-grid-wrap">
		<h2 class="aunsale-h2"><?php echo esc_html( $T['grid_h'] ); ?></h2>
		<p class="aunsale-sub"><?php echo esc_html( $T['grid_sub'] ); ?></p>
		<div class="aunsale-grid">
		<?php foreach ( self::products( $a ) as $p ) :
			$cp    = self::campaign_price( $p, $coupon, $pct );
			$link  = get_permalink( $p->get_id() );
			$var   = $p->is_type( 'variable' );
			$live  = $var ? add_query_arg( 'aun_code', rawurlencode( $code ), $link ) : add_query_arg( array( 'add-to-cart' => $p->get_id(), 'aun_code' => rawurlencode( $code ) ), $checkout );
			$best  = self::best_for( $p->get_name(), $bn );
			$img   = $p->get_image( 'woocommerce_thumbnail', array( 'class' => 'aunsale-img', 'loading' => 'lazy', 'alt' => esc_attr( $p->get_name() ) ) );
			?>
			<article class="aunsale-card<?php echo $cp ? '' : ' is-excluded'; ?>">
				<?php if ( $cp && $pct > 0 ) : ?><span class="aunsale-badge">−<?php echo esc_html( $bn ? self::bn_digits( (int) $pct ) : (int) $pct ); ?>%</span><?php endif; ?>
				<a class="aunsale-media" href="<?php echo esc_url( $link ); ?>"><?php echo $img; // phpcs:ignore ?></a>
				<div class="aunsale-body">
					<?php if ( $best ) : ?><span class="aunsale-best"><?php echo esc_html( $best ); ?></span><?php endif; ?>
					<h3 class="aunsale-name"><a href="<?php echo esc_url( $link ); ?>">AUN <?php echo esc_html( self::model( $p->get_name() ) ); ?></a></h3>
					<div class="aunsale-price">
						<?php if ( $cp ) : ?>
							<del><?php echo wc_price( (float) wc_get_price_to_display( $p ) ); ?></del>
							<span class="aunsale-now" title="<?php echo esc_attr( strtr( $T['price_l'], array( '{name}' => $name ) ) ); ?>"><?php echo wc_price( $cp[0] ); ?><?php echo $var ? '<small>+</small>' : ''; ?></span>
							<span class="aunsale-save"><?php echo wp_kses_post( strtr( $T['save'], array( '{amount}' => wc_price( $cp[1] ) ) ) ); ?></span>
						<?php else : ?>
							<span class="aunsale-now"><?php echo wc_price( (float) wc_get_price_to_display( $p ) ); ?></span>
							<span class="aunsale-note"><?php echo esc_html( $T['not_inc'] ); ?></span>
						<?php endif; ?>
					</div>
					<div class="aunsale-actions">
						<a class="aunsale-buy" rel="nofollow" href="<?php echo esc_url( 'live' === $state && $cp ? $live : $link ); ?>"
						   data-h-live="<?php echo esc_url( $cp ? $live : $link ); ?>" data-h-other="<?php echo esc_url( $link ); ?>"
						   data-t-live="<?php echo esc_attr( $var ? $T['choose'] : $T['buy'] ); ?>" data-t-before="<?php echo esc_attr( strtr( $T['soon'], $rep ) ); ?>" data-t-ended="<?php echo esc_attr( $T['view'] ); ?>"><?php
							echo esc_html( 'live' === $state ? ( $var ? $T['choose'] : $T['buy'] ) : ( 'before' === $state ? strtr( $T['soon'], $rep ) : $T['view'] ) ); ?></a>
						<a class="aunsale-more" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $T['details'] ); ?></a>
					</div>
				</div>
			</article>
		<?php endforeach; ?>
		</div>
		<?php if ( $a['finder'] ) : ?><p class="aunsale-finder"><?php echo wp_kses_post( $s( 'finder' ) ); ?></p><?php endif; ?>
	</section>

	<section class="aunsale-how">
		<h2 class="aunsale-h2"><?php echo esc_html( $T['how_h'] ); ?></h2>
		<ol class="aunsale-steps">
		<?php foreach ( $T['how'] as $i => $st ) : ?>
			<li><span class="aunsale-step-n"><?php echo esc_html( $bn ? self::bn_digits( $i + 1 ) : $i + 1 ); ?></span><b><?php echo esc_html( $st[0] ); ?></b><span><?php echo wp_kses_post( strtr( $st[1], $rep ) ); ?></span></li>
		<?php endforeach; ?>
		</ol>
	</section>

	<section class="aunsale-faq">
		<h2 class="aunsale-h2"><?php echo esc_html( $T['faq_h'] ); ?></h2>
		<?php foreach ( $T['faq'] as $i => $f ) : if ( 0 === $i && ! $end_text ) { continue; } ?>
			<details<?php echo 0 === $i ? ' open' : ''; ?>><summary><?php echo esc_html( $f[0] ); ?></summary><p><?php echo wp_kses_post( strtr( $f[1], $rep ) ); ?></p></details>
		<?php endforeach; ?>
		<?php if ( $a['whatsapp'] ) : $wa = preg_replace( '/\D+/', '', $a['whatsapp'] ); ?>
			<p class="aunsale-help"><?php echo wp_kses_post( strtr( $T['help'], array( '{wa}' => $wa, '{wa_show}' => esc_html( $a['whatsapp'] ) ) ) ); ?></p>
		<?php endif; ?>
	</section>
</div>
		<?php
		// The script goes AFTER the markup: printed before it, it ran while the section
		// did not exist yet, so the countdown never started and the buttons never
		// switched to "Buy now" when the sale opened.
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
		if ( empty( $_GET['aun_code'] ) || ! function_exists( 'WC' ) || ! WC()->session ) { return; }
		$code = self::usable( wp_unslash( $_GET['aun_code'] ) );
		if ( '' === $code ) { return; }
		if ( ! WC()->session->has_session() ) { WC()->session->set_customer_session_cookie( true ); }
		WC()->session->set( self::SESSION, $code );
	}

	public static function apply_code() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) { return; }
		$code = isset( $_REQUEST['aun_code'] ) ? self::usable( wp_unslash( $_REQUEST['aun_code'] ) ) : '';
		if ( '' === $code && WC()->session ) { $code = self::usable( WC()->session->get( self::SESSION ) ); }
		if ( '' === $code || WC()->cart->has_discount( wc_format_coupon_code( $code ) ) ) { return; }
		WC()->cart->apply_coupon( $code ); // WooCommerce shows its own "Coupon code applied" notice
	}

	/** After a Buy-now add, drop ?add-to-cart from the address so a refresh can't add a second one. */
	public static function clean_url() {
		if ( wp_doing_ajax() || empty( $_GET['add-to-cart'] ) || empty( $_GET['aun_code'] ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { return; }
		wp_safe_redirect( remove_query_arg( array( 'add-to-cart', 'aun_code', 'quantity' ) ) );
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
<style id="aunsale-css" data-no-optimize="1" data-no-minify="1">
.aunsale{--b:#0188fe;--c:#00c6ff;--g:#ffd34d;--g2:#ffad00;--ink:#0f172a;--mut:#64748b;--line:#e2e8f0;color:var(--ink);box-sizing:border-box;max-width:1080px;margin:0 auto;padding:30px 15px 50px}
/* On a full-width page template the block lines itself up with the header and footer (Flatsome's 1080px container);
   inside a column or container it just fills it. */
.col .aunsale,.container .aunsale,.row .aunsale{max-width:none;padding:0;margin:0 0 40px}
.aunsale *{box-sizing:border-box}
.aunsale-admin{background:#fff8e1;border:1px solid #f3c46b;border-left:5px solid #d97706;border-radius:10px;padding:12px 16px;margin:0 0 18px;font-size:14px;color:#78350f}
.aunsale-admin ul{margin:6px 0 0 18px}
.aunsale-hero{position:relative;display:flex;gap:28px;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:40px 44px;border-radius:24px;overflow:hidden;color:#fff;
 background:radial-gradient(85% 120% at 30% 20%,#12366a 0%,#0a1d3d 50%,#050d1d 100%);box-shadow:0 24px 60px -30px rgba(2,12,27,.7)}
.aunsale-hero:before{content:"";position:absolute;inset:-60%;background:repeating-conic-gradient(from 0deg at 30% 40%,rgba(255,211,77,.06) 0deg 5deg,transparent 5deg 15deg);pointer-events:none}
.aunsale-hero>*{position:relative}
.aunsale-hero-main{flex:1 1 420px;min-width:0}
.aunsale-pill{display:inline-block;padding:7px 18px;border-radius:12px;background:linear-gradient(90deg,var(--g),#ffbc00);color:#071633;font-weight:800;font-size:15px;letter-spacing:.06em}
.aunsale .aunsale-h1{margin:14px 0 6px;color:#fff;font-size:clamp(30px,4.6vw,52px);line-height:1.08;font-weight:800;letter-spacing:-.01em}
.aunsale-h1 em{font-style:normal;background:linear-gradient(180deg,#fffbe6,#ffd34d 55%,#ffad00);-webkit-background-clip:text;background-clip:text;color:transparent}
.aunsale-dates{margin:0 0 18px;color:#cfe0f5;font-size:17px;font-weight:600}
.aunsale-cd-l{display:block;font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:#9fc3ec;font-weight:700;margin-bottom:8px}
.aunsale-cd-boxes{display:flex;gap:10px}
.aunsale-cd-box{display:flex;flex-direction:column;align-items:center;min-width:72px;padding:10px 8px;border-radius:14px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.14)}
.aunsale-cd-box b{font-size:30px;line-height:1.1;font-weight:800;font-variant-numeric:tabular-nums;color:#fff}
.aunsale-cd-box i{font-style:normal;font-size:12px;color:#9fc3ec;margin-top:2px}
.aunsale-ended-msg{display:none;margin:0;font-size:18px;font-weight:700;color:#ffd34d}
.aunsale[data-state=ended] .aunsale-cd-boxes,.aunsale[data-state=ended] .aunsale-cd-l{display:none}
.aunsale[data-state=ended] .aunsale-ended-msg{display:block}
.aunsale[data-state=ended] .aunsale-ticket,.aunsale[data-state=ended] .aunsale-badge,.aunsale[data-state=ended] .aunsale-price del,.aunsale[data-state=ended] .aunsale-save{display:none}
.aunsale-ticket{flex:0 1 330px;display:flex;flex-direction:column;gap:8px;padding:18px 20px;border:2px dashed rgba(255,211,77,.8);border-radius:18px;background:rgba(7,19,40,.55)}
.aunsale-ticket-l{font-size:12px;letter-spacing:.1em;text-transform:uppercase;color:#cfe0f5;font-weight:700}
.aunsale-ticket-row{display:flex;align-items:center;gap:12px;justify-content:space-between}
.aunsale-code{font-size:30px;font-weight:800;letter-spacing:.08em;color:var(--g)}
.aunsale .aunsale-copy{margin:0;min-height:40px;padding:0 18px;border:0;border-radius:10px;background:var(--b);color:#fff;font-weight:700;font-size:14px;line-height:1;text-transform:none;letter-spacing:0;cursor:pointer}
.aunsale .aunsale-copy.is-done{background:#16a34a}
.aunsale-ticket-note{font-size:13px;color:#cfe0f5;line-height:1.45}
.aunsale-ticket-note b{color:#fff}
.aunsale-grid-wrap{margin-top:40px}
.aunsale .aunsale-h2{margin:0 0 4px;font-size:clamp(22px,3vw,30px);font-weight:800;color:var(--ink);text-align:center}
.aunsale-sub{margin:0 0 22px;text-align:center;color:var(--mut)}
.aunsale-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:20px}
.aunsale-card{position:relative;display:flex;flex-direction:column;background:#fff;border:1px solid var(--line);border-radius:18px;overflow:hidden;box-shadow:0 2px 6px rgba(15,23,42,.04);transition:box-shadow .2s,transform .2s}
.aunsale-card:hover{box-shadow:0 18px 40px -18px rgba(1,136,254,.35);transform:translateY(-2px)}
.aunsale-badge{position:absolute;top:12px;left:12px;z-index:2;padding:6px 12px;border-radius:999px;background:linear-gradient(90deg,#ef4444,#dc2626);color:#fff;font-weight:800;font-size:14px;box-shadow:0 6px 14px -6px rgba(220,38,38,.7)}
.aunsale-media{display:block;background:linear-gradient(180deg,#f6f8fb,#eef3f9);padding:18px;aspect-ratio:4/3}
.aunsale-media img{width:100%;height:100%;object-fit:contain;display:block}
.aunsale-body{display:flex;flex-direction:column;gap:8px;padding:16px 18px 18px;flex:1}
.aunsale-best{align-self:flex-start;padding:4px 10px;border-radius:999px;background:#eef6ff;color:#0369c9;font-size:12.5px;font-weight:700}
.aunsale .aunsale-name{margin:0;font-size:20px;font-weight:800;line-height:1.2}
.aunsale-name a{color:var(--ink);text-decoration:none}
.aunsale-price{display:flex;flex-wrap:wrap;align-items:baseline;gap:4px 10px;margin-top:2px}
.aunsale-price del{color:#94a3b8;font-size:15px}
.aunsale-now{font-size:26px;font-weight:800;color:var(--b)}
.aunsale-now small{font-size:16px;margin-left:2px}
.aunsale-save{flex-basis:100%;font-size:13.5px;font-weight:700;color:#15803d}
.aunsale-note{flex-basis:100%;font-size:13px;color:var(--mut)}
.aunsale-actions{display:flex;align-items:center;gap:14px;margin-top:auto;padding-top:8px}
.aunsale .aunsale-buy{flex:1;display:flex;align-items:center;justify-content:center;min-height:46px;border-radius:12px;background:linear-gradient(135deg,var(--b),var(--c));color:#fff;font-weight:800;font-size:15.5px;text-decoration:none;box-shadow:0 10px 22px -12px rgba(1,136,254,.8)}
.aunsale .aunsale-buy:hover{color:#fff;filter:brightness(1.05)}
.aunsale[data-state=before] .aunsale-buy,.aunsale[data-state=ended] .aunsale-buy,.aunsale-card.is-excluded .aunsale-buy{background:#e9eef5;color:#334155;box-shadow:none}
.aunsale-more{font-weight:700;font-size:14px;color:var(--b);text-decoration:none;white-space:nowrap}
.aunsale-finder{margin:18px 0 0;text-align:center;color:var(--mut)}
.aunsale-how,.aunsale-faq{margin-top:44px}
.aunsale-steps{list-style:none;margin:18px 0 0;padding:0;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
.aunsale-steps li{display:flex;flex-direction:column;gap:6px;padding:20px;border:1px solid var(--line);border-radius:16px;background:#f8fafc;margin:0}
.aunsale-step-n{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:50%;background:var(--b);color:#fff;font-weight:800}
.aunsale-steps b{font-size:17px}
.aunsale-steps span:last-child{color:var(--mut);font-size:14.5px;line-height:1.5}
.aunsale-faq details{border:1px solid var(--line);border-radius:14px;padding:14px 18px;margin:10px auto 0;max-width:820px;background:#fff}
.aunsale-faq summary{cursor:pointer;font-weight:700;font-size:16px}
.aunsale-faq p{margin:10px 0 0;color:#475569;line-height:1.6}
.aunsale-help{text-align:center;margin-top:16px;color:var(--mut)}
@media (max-width:900px){.aunsale-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.aunsale-steps{grid-template-columns:1fr}}
@media (max-width:560px){.aunsale{padding:16px 15px 40px}.aunsale-hero{padding:26px 20px;border-radius:18px}.aunsale-grid{grid-template-columns:1fr;gap:14px}.aunsale-cd-box{min-width:0;flex:1}.aunsale-ticket{flex-basis:100%}
/* phones: photo beside the details, so six models are not six screens of scrolling */
.aunsale-card{flex-direction:row}.aunsale-media{flex:0 0 38%;aspect-ratio:auto;padding:10px;display:flex;align-items:center}
.aunsale-body{padding:12px 12px 14px 6px;gap:6px}.aunsale .aunsale-name{font-size:17px}.aunsale-now{font-size:21px}.aunsale-price del{font-size:13px}
.aunsale-best{font-size:11.5px}.aunsale-save{font-size:12.5px}.aunsale-actions{flex-wrap:wrap;gap:6px 12px}.aunsale .aunsale-buy{flex:1 1 100%;min-height:42px;font-size:14.5px}
.aunsale-badge{top:8px;left:8px;padding:4px 9px;font-size:12px}}
</style>
HTML;
	}

	private static function script() {
		if ( self::$script_done ) { return ''; }
		self::$script_done = true;
		return <<<'HTML'
<script data-no-optimize="1" data-no-minify="1" data-cfasync="false">
(function(){
  /* aunsale: countdown + state flips + copy. Listeners carry isRocket so WP Rocket's
     Delay JS cannot park them until the first tap (see reference_wp_rocket_listener_hijack). */
  function on(el,t,f){ el.addEventListener(t,f,{isRocket:true}); }
  var BN=['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
  function init(root){
    if(root.getAttribute('data-ready')) return; root.setAttribute('data-ready','1');
    var start=+root.getAttribute('data-start')||0, end=+root.getAttribute('data-end')||0, bn=root.getAttribute('data-bn')==='1';
    var lab=root.querySelector('.aunsale-cd-l'), boxes=root.querySelectorAll('.aunsale-cd-box b');
    function d(n){ var s=(n<10?'0':'')+n; return bn?s.replace(/[0-9]/g,function(x){return BN[+x];}):s; }
    function tick(){
      var now=Date.now()/1000, st=(start&&now<start)?'before':((end&&now>=end)?'ended':'live');
      if(root.getAttribute('data-state')!==st){
        root.setAttribute('data-state',st);
        root.querySelectorAll('.aunsale-buy').forEach(function(a){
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
    root.querySelectorAll('.aunsale-copy').forEach(function(b){
      on(b,'click',function(e){
        if(e&&e.stopPropagation) e.stopPropagation();
        var code=b.getAttribute('data-code'), done=false;
        function ok(){ if(done) return; done=true; b.textContent=b.getAttribute('data-t-copied'); b.classList.add('is-done'); setTimeout(function(){ b.textContent=b.getAttribute('data-t-copy'); b.classList.remove('is-done'); },2500); }
        function legacy(){ var t=document.createElement('textarea'); t.value=code; t.style.cssText='position:fixed;opacity:0'; document.body.appendChild(t); t.select(); try{ document.execCommand('copy'); }catch(x){} document.body.removeChild(t); ok(); }
        if(navigator.clipboard&&window.isSecureContext){ var g=setTimeout(legacy,800); navigator.clipboard.writeText(code).then(function(){ clearTimeout(g); ok(); },function(){ clearTimeout(g); legacy(); }); } else { legacy(); }
      });
    });
  }
  function run(){ document.querySelectorAll('.aunsale').forEach(init); }
  run();
  /* also once the page has finished parsing, for a second copy further down */
  if(document.readyState==='loading'){ document.addEventListener('DOMContentLoaded', run, {isRocket:true}); }
})();
</script>
HTML;
	}
}
AUN_Sale_Page::init();

/* WP Rocket: the countdown must run with the page, not after the first tap; and keep the
   state classes (data-state=…) out of Remove Unused CSS. */
add_filter( 'rocket_delay_js_exclusions', function ( $ex ) { $ex[] = 'aunsale'; return $ex; } );
add_filter( 'rocket_excluded_inline_js_content', function ( $ex ) { $ex[] = 'aunsale'; return $ex; } );
add_filter( 'rocket_rucss_safelist', function ( $s ) { $s[] = '.aunsale'; return (array) $s; } );

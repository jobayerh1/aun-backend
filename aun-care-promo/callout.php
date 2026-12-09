<?php
/**
 * [aun_app_callout] — a compact AUN Care app callout for existing pages.
 *
 * Seven variants with DELIBERATELY DIFFERENT copy. Repeating one identical block
 * across 15 pages is treated as boilerplate and largely discounted by search
 * engines, so each variant speaks to the page it sits on and carries its own
 * keywords. Every variant links to /aun-care-app/ (never straight to the APK or
 * the store): that page needs the internal links to rank, and it carries the
 * install button itself.
 *
 * Bilingual since 1.7.0: each string is written in English and Bangla here.
 * Before, /bn/ pages mostly showed these boxes in English, because TranslatePress
 * had translations for only some of them.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/** The copy for one variant, in the visitor's language. */
function aun_app_callout_copy() {
	$bt = array();
	foreach ( aun_care_remote_models() as $r ) {
		if ( 'google_tv' !== $r['method'] ) $bt[] = 'AUN ' . $r['model'];
	}
	$bt_models = $bt ? aun_care_join_models( $bt ) : aun_care_t( 'supported models', 'সাপোর্টেড মডেল' );

	return array(

		'repair' => array(
			'icon'   => 'fa-solid fa-screwdriver-wrench',
			'head'   => aun_care_t( 'Track your repair from your phone', 'ফোন থেকেই রিপেয়ার ট্র্যাক করুন' ),
			'body'   => aun_care_t(
				'The free <strong>AUN Care</strong> app shows your repair moving from received, to repaired, to on its way back &mdash; with courier tracking and a notification at each step, so you never have to call and ask where it is.',
				'ফ্রি <strong>AUN Care</strong> অ্যাপে দেখুন আপনার রিপেয়ার কোন ধাপে আছে &mdash; রিসিভ হওয়া, রিপেয়ার শেষ, ফেরত আসার পথে &mdash; কুরিয়ার ট্র্যাকিং আর প্রতিটি ধাপে নোটিফিকেশনসহ। কোথায় আছে জানতে আর ফোন করতে হবে না।'
			),
			'cta'    => aun_care_t( 'Get the AUN Care app', 'AUN Care অ্যাপটি ডাউনলোড করুন' ),
			'inline' => aun_care_t( 'You can also follow this repair step by step, with a notification at each stage, in the free %s.', 'প্রতিটি ধাপে নোটিফিকেশনসহ এই রিপেয়ার ধাপে ধাপে ফলো করতে পারবেন ফ্রি %s-এও।' ),
		),

		'parts' => array(
			'icon'   => 'fa-solid fa-microchip',
			'head'   => aun_care_t( 'Order and track spare parts in the app', 'অ্যাপেই স্পেয়ার পার্টস অর্ডার ও ট্র্যাক করুন' ),
			'body'   => aun_care_t(
				'Request a part, get the price, approve it, then follow each item to your door &mdash; all inside <strong>AUN Care</strong>. Parts covered by warranty stay free, and nothing is ordered until you approve the cost.',
				'পার্টসের রিকোয়েস্ট দিন, দাম জেনে কনফার্ম করুন, তারপর প্রতিটি পার্টস আপনার দরজা পর্যন্ত ট্র্যাক করুন &mdash; সবই <strong>AUN Care</strong>-এ। ওয়ারেন্টির আওতায় থাকা পার্টস সম্পূর্ণ ফ্রি, আর আপনি দাম কনফার্ম না করা পর্যন্ত কিছুই অর্ডার হয় না।'
			),
			'cta'    => aun_care_t( 'Get the AUN Care app', 'AUN Care অ্যাপটি ডাউনলোড করুন' ),
			'inline' => aun_care_t( 'You can also request parts, approve the price and track each item to your door in the free %s.', 'পার্টসের রিকোয়েস্ট দেওয়া, দাম কনফার্ম করা আর প্রতিটি পার্টস দরজা পর্যন্ত ট্র্যাক করা যায় ফ্রি %s-এও।' ),
		),

		'warranty' => array(
			'icon'   => 'fa-solid fa-shield-halved',
			'head'   => aun_care_t( 'Your warranty, always in your pocket', 'আপনার ওয়ারেন্টি, সবসময় আপনার পকেটে' ),
			'body'   => aun_care_t(
				'Scan the barcode on the box once and the free <strong>AUN Care</strong> app shows whether you are still covered and exactly how many days are left &mdash; no hunting for the invoice a year later.',
				'বক্সের বারকোড একবার স্ক্যান করলেই ফ্রি <strong>AUN Care</strong> অ্যাপ দেখাবে ওয়ারেন্টি আছে কি না এবং ঠিক কত দিন বাকি &mdash; এক বছর পর ইনভয়েস খোঁজার ঝামেলা নেই।'
			),
			'cta'    => aun_care_t( 'Get the AUN Care app', 'AUN Care অ্যাপটি ডাউনলোড করুন' ),
			'inline' => aun_care_t( 'You can also check your warranty and days remaining any time in the free %s.', 'ওয়ারেন্টি ও বাকি দিন যেকোনো সময় দেখতে পারবেন ফ্রি %s-এও।' ),
		),

		'support' => array(
			'icon'   => 'fa-solid fa-headset',
			'head'   => aun_care_t( 'Ask us inside the app', 'অ্যাপেই আমাদের জিজ্ঞেস করুন' ),
			'body'   => aun_care_t(
				'Open a support ticket in <strong>AUN Care</strong>, attach a photo of the problem, and get an answer from our own team in one thread &mdash; no phone calls, and nothing gets forgotten.',
				'<strong>AUN Care</strong>-এ সাপোর্ট টিকেট খুলুন, সমস্যার ছবি যুক্ত করুন, আর একই থ্রেডে আমাদের নিজস্ব টিমের উত্তর পান &mdash; ফোন করার দরকার নেই, কিছু ভুলে যাওয়ার ভয়ও নেই।'
			),
			'cta'    => aun_care_t( 'Get the AUN Care app', 'AUN Care অ্যাপটি ডাউনলোড করুন' ),
			'inline' => aun_care_t( 'You can also ask us inside the free %s and keep the whole conversation in one thread.', 'ফ্রি %s-এও আমাদের জিজ্ঞেস করতে পারেন &mdash; পুরো কথোপকথন থাকবে একই থ্রেডে।' ),
		),

		'choose' => array(
			'icon'   => 'fa-solid fa-ruler-combined',
			'head'   => aun_care_t( 'Not sure what fits your room?', 'আপনার রুমে কোনটা মানাবে, নিশ্চিত নন?' ),
			'body'   => aun_care_t(
				'You do not need to own a projector yet. <strong>AUN Care</strong>&rsquo;s Projector Planner shows what screen size fits your room and how far back the projector must sit. Answer five questions in &ldquo;Help me choose&rdquo; for a recommendation with reasons &mdash; or preview the picture on your own wall in AR.',
				'প্রজেক্টর কেনার আগেও অ্যাপটি কাজে লাগবে। <strong>AUN Care</strong>-এর Projector Planner দেখাবে আপনার রুমে কোন স্ক্রিন সাইজ মানাবে এবং প্রজেক্টর কত দূরে বসাতে হবে। &ldquo;Help me choose&rdquo;-এ পাঁচটি প্রশ্নের উত্তর দিয়ে কারণসহ পরামর্শ নিন &mdash; অথবা AR-এ নিজের দেয়ালেই ছবির প্রিভিউ দেখুন।'
			),
			'cta'    => aun_care_t( 'Try it in the app', 'অ্যাপে চেষ্টা করে দেখুন' ),
			'inline' => aun_care_t( 'Planning on your phone? The free %s shows what screen size fits your room, and previews the picture on your own wall in AR.', 'ফোনেই প্ল্যান করছেন? ফ্রি %s দেখাবে আপনার রুমে কোন স্ক্রিন সাইজ মানাবে, আর AR-এ নিজের দেয়ালেই ছবির প্রিভিউ দেখাবে।' ),
		),

		'owner' => array(
			'icon'   => 'fa-brands fa-android',
			'head'   => aun_care_t( 'After you buy, we are still here', 'কেনার পরেও আমরা পাশে আছি' ),
			'body'   => aun_care_t(
				'Every AUN projector is backed by the free <strong>AUN Care</strong> app &mdash; register your warranty by scanning the box, order genuine spare parts, book a repair and follow it, get firmware, manuals and guides made for your exact model, and on supported models use your phone as the remote.',
				'প্রতিটি AUN প্রজেক্টরের সাথে আছে ফ্রি <strong>AUN Care</strong> অ্যাপ &mdash; বক্স স্ক্যান করে ওয়ারেন্টি রেজিস্টার করুন, অরিজিনাল স্পেয়ার পার্টস অর্ডার করুন, রিপেয়ার বুক করে ট্র্যাক করুন, আপনার মডেলের ফার্মওয়্যার, ম্যানুয়াল ও গাইড পান, আর সাপোর্টেড মডেলে ফোনকেই রিমোট হিসেবে ব্যবহার করুন।'
			),
			'cta'    => aun_care_t( 'See what the app does', 'অ্যাপে কী কী আছে দেখুন' ),
			'inline' => aun_care_t( 'Every AUN projector is backed by the free %s &mdash; warranty, spare parts, repairs and guides for your exact model.', 'প্রতিটি AUN প্রজেক্টরের সাথে আছে ফ্রি %s &mdash; ওয়ারেন্টি, স্পেয়ার পার্টস, রিপেয়ার আর আপনার মডেলের গাইড।' ),
		),

		'remote' => array(
			'icon'   => 'fa-solid fa-mobile-screen',
			'head'   => aun_care_t( 'Remote lost? Use your phone', 'রিমোট হারিয়েছেন? ফোনই রিমোট' ),
			'body'   => sprintf( aun_care_t(
				'On the %s, the free <strong>AUN Care</strong> app turns your phone into the remote over Bluetooth &mdash; direction pad, volume, menu, input, a touchpad, and typing on the projector.',
				'%s-এ ফ্রি <strong>AUN Care</strong> অ্যাপ ব্লুটুথে আপনার ফোনকেই রিমোট বানিয়ে দেয় &mdash; দিক নির্দেশের বোতাম, ভলিউম, মেনু, ইনপুট, টাচপ্যাড আর প্রজেক্টরে লেখার সুবিধা।'
			), esc_html( $bt_models ) ),
			'cta'    => aun_care_t( 'See the phone remote', 'ফোন রিমোট দেখুন' ),
			'anchor' => '#phone-remote',
			'inline' => aun_care_t( 'Lost the remote? On supported models, the free %s turns your phone into the remote over Bluetooth.', 'রিমোট হারিয়েছেন? সাপোর্টেড মডেলে ফ্রি %s ব্লুটুথে আপনার ফোনকেই রিমোট বানিয়ে দেয়।' ),
		),
	);
}

/**
 * On a single product page: one extra sentence about the phone remote, for the
 * models that have it. Returns '' everywhere else.
 */
function aun_app_callout_product_remote() {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) return '';
	$pid    = (int) get_queried_object_id();
	$method = aun_care_remote_method( $pid, get_the_title( $pid ) );
	$link   = esc_url( aun_care_page_url() . '#phone-remote' );
	if ( in_array( $method, array( 'ble', 'classic' ), true ) ) {
		return ' ' . aun_care_t(
			'On this projector it also <a href="' . $link . '">turns your phone into the remote</a>.',
			'এই প্রজেক্টরে অ্যাপটি <a href="' . $link . '">আপনার ফোনকেই রিমোট বানিয়ে দেয়</a>।'
		);
	}
	if ( 'google_tv' === $method ) {
		return ' ' . aun_care_t(
			'Lost the remote? It shows you how to use <a href="' . $link . '">Google&rsquo;s own phone remote</a> with this Google TV projector.',
			'রিমোট হারিয়েছেন? এই Google TV প্রজেক্টরে <a href="' . $link . '">Google-এর নিজস্ব ফোন রিমোট</a> কীভাবে চালাবেন, অ্যাপ দেখিয়ে দেবে।'
		);
	}
	return '';
}

/**
 * [aun_app_callout type="repair" theme="light" style="box"]
 *
 *  type   repair | parts | warranty | support | choose | owner | remote
 *  theme  light (default, for white/#f6f8fb sections) | dark (for rgb(9,15,28) bands)
 *  style  box (default) | inline
 *
 * `inline` renders ONE sentence with a link, no card. Use it wherever the app is a
 * useful aside rather than the answer to the page — category and product pages.
 * A boxed promo repeated on every page becomes banner-blind wallpaper and competes
 * with the page's own call to action; a sentence in the flow reads as help.
 *
 * On a product page, type="owner" style="inline" adds a sentence about the phone
 * remote when that model has one.
 */
function aun_app_callout_shortcode( $atts ) {
	$a = shortcode_atts( array(
		'type'  => 'owner',
		'theme' => 'light',
		'style' => 'box',
	), $atts, 'aun_app_callout' );

	$copy = aun_app_callout_copy();
	$k    = isset( $copy[ $a['type'] ] ) ? $a['type'] : 'owner';
	$c    = $copy[ $k ];
	$dark = ( 'dark' === $a['theme'] );

	wp_enqueue_style( 'aun-app-callout' );

	$url = aun_care_page_url() . ( $c['anchor'] ?? '' );

	if ( 'inline' === $a['style'] ) {
		$link  = '<a href="' . esc_url( $url ) . '">' . aun_care_t( 'AUN Care app', 'AUN Care অ্যাপ' ) . '</a>';
		$extra = ( 'owner' === $k ) ? aun_app_callout_product_remote() : '';
		return '<p class="aun-cta-line' . ( $dark ? ' aun-cta-line--dark' : '' ) . '">'
			. '<i class="' . esc_attr( 'remote' === $k ? 'fa-solid fa-mobile-screen' : 'fa-brands fa-android' ) . '" aria-hidden="true"></i> '
			. sprintf( $c['inline'], $link ) . $extra
			. '</p>';
	}

	ob_start();
	?>
<div class="aun-cta<?php echo $dark ? ' aun-cta--dark' : ''; ?>">
  <div class="aun-cta-ic"><i class="<?php echo esc_attr( $c['icon'] ); ?>"></i></div>
  <div class="aun-cta-tx">
    <h3><?php echo $c['head']; // trusted plugin copy ?></h3>
    <p><?php echo $c['body']; // trusted plugin copy ?></p>
  </div>
  <div class="aun-cta-go">
    <a href="<?php echo esc_url( $url ); ?>"><i class="fa-solid fa-circle-down"></i> <?php echo $c['cta']; // trusted plugin copy ?></a>
  </div>
</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'aun_app_callout', 'aun_app_callout_shortcode' );

function aun_app_callout_register() {
	wp_register_style(
		'aun-app-callout',
		plugin_dir_url( __FILE__ ) . 'assets/callout.css',
		array(),
		AUN_CARE_PROMO_VER
	);
}
add_action( 'wp_enqueue_scripts', 'aun_app_callout_register' );

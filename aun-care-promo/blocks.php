<?php
/**
 * Blocks for the AUN Care app page (/aun-care-app/), the homepage teaser and
 * the footer — the parts whose wording depends on whether the app is on
 * Google Play yet, or that mention the phone remote.
 *
 *  [aun_app_get context="hero|cta"]      the main install button
 *  [aun_app_text key="hero|home_teaser"] the intro sentences that list what the app does
 *  [aun_app_screens]                     swipeable real-app screenshots
 *  [aun_app_remote]                      "Your phone is the remote" spotlight
 *  [aun_app_step1]                       the "1. Download / Install" step card
 *  [aun_app_faq]                         the FAQ, with FAQPage structured data
 *  [aun_app_footer]                      the footer's app badge + QR code
 *
 * Every string exists in English and Bangla right here (see core.php).
 * All styles live in assets/blocks.css; the only script is the screenshot
 * strip's arrow buttons.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function aun_care_blocks_assets() {
	wp_enqueue_style( 'aun-care-blocks' );
}

add_action( 'wp_enqueue_scripts', function () {
	wp_register_style( 'aun-care-blocks', plugin_dir_url( __FILE__ ) . 'assets/blocks.css', array(), AUN_CARE_PROMO_VER );
} );

/* =====================================================================
   [aun_app_get]
   ===================================================================== */

function aun_app_get_shortcode( $atts ) {
	$a = shortcode_atts( array( 'context' => 'hero' ), $atts, 'aun_app_get' );
	aun_care_blocks_assets();
	$ctx = sanitize_key( $a['context'] );

	if ( aun_care_is_live() ) {
		$html = '<a class="aun-get-play" href="' . esc_url( aun_care_play_url( 'app_page_' . $ctx ) ) . '" target="_blank" rel="noopener">'
			. '<i class="fa-brands fa-google-play" aria-hidden="true"></i>'
			. '<span><small>' . aun_care_t( 'Get it on', 'এখনই ইনস্টল করুন' ) . '</small><b>Google Play</b></span></a>';
		if ( 'hero' === $ctx ) {
			$html .= '<p class="aun-get-note">'
				. aun_care_t(
					'Installed AUN Care from our website before? <a href="#aun-faq-reinstall">Move it to Google Play once</a> to get the phone remote and in-app repair quotes — your projectors come back when you sign in.',
					'আগে আমাদের ওয়েবসাইট থেকে AUN Care ইনস্টল করেছিলেন? ফোন রিমোট ও অ্যাপে রিপেয়ারের খরচ অনুমোদনের সুবিধা পেতে <a href="#aun-faq-reinstall">একবার Google Play-তে সরিয়ে নিন</a> — সাইন ইন করলেই আপনার প্রজেক্টরগুলো ফিরে আসবে।'
				) . '</p>';
		}
		return '<div class="aun-get">' . $html . '</div>';
	}

	$label = ( 'cta' === $ctx )
		? aun_care_t( 'Download AUN Care Free', 'AUN Care অ্যাপটি ফ্রিতে ডাউনলোড করুন' )
		: aun_care_t( 'Download the App', 'অ্যাপটি ডাউনলোড করুন' );
	return '<div class="aun-get"><a class="aun-get-dl" href="' . esc_url( aun_care_install_url() ) . '" rel="nofollow">'
		. '<i class="fa-solid fa-circle-down" aria-hidden="true"></i> ' . $label . '</a></div>';
}
add_shortcode( 'aun_app_get', 'aun_app_get_shortcode' );

/* =====================================================================
   [aun_app_text]
   ===================================================================== */

function aun_app_text_shortcode( $atts ) {
	$a = shortcode_atts( array( 'key' => 'hero' ), $atts, 'aun_app_text' );
	switch ( $a['key'] ) {
		case 'home_teaser':
			return aun_care_t(
				'<strong style="color:#fff;">AUN Care</strong> keeps everything that happens after you buy in one place &mdash; warranty, spare parts, repairs and support. It even turns your phone into the remote.',
				'কেনার পরের সবকিছু <strong style="color:#fff;">AUN Care</strong> রাখে এক জায়গায় &mdash; ওয়ারেন্টি, স্পেয়ার পার্টস, রিপেয়ার আর সাপোর্ট। এমনকি আপনার ফোনকেই বানিয়ে দেয় প্রজেক্টরের রিমোট।'
			);
		case 'hero':
		default:
			return aun_care_t(
				'Most brands sell you a box. <strong style="color:#fff;">AUN Care</strong> is the free Android app that keeps your projector working for years &mdash; check your warranty, order genuine spare parts, book a repair and follow every step, and even use your phone as the remote. Bangla first, English when you want it.',
				'বেশিরভাগ ব্র্যান্ড আপনার কাছে শুধুই একটি প্রোডাক্ট বিক্রি করে। <strong style="color:#fff;">AUN Care</strong> হলো এমন একটি ফ্রি অ্যান্ড্রয়েড অ্যাপ যা আপনার প্রজেক্টরকে বছরের পর বছর সচল রাখতে সাহায্য করবে &mdash; ওয়ারেন্টি চেক করা, অরিজিনাল স্পেয়ার পার্টস অর্ডার করা, রিপেয়ার বুকিং দিয়ে প্রতিটি ধাপ ট্র্যাক করা, এমনকি ফোনকেই রিমোট হিসেবে ব্যবহার করা। প্রথমে বাংলা, সুবিধামতো ইংরেজি।'
			);
	}
}
add_shortcode( 'aun_app_text', 'aun_app_text_shortcode' );

/* =====================================================================
   [aun_app_screens]
   ===================================================================== */

/** The Google Play screenshots, shipped as WebP in assets/screens/ (Bangla: assets/screens/bn/,
 *  captured from the Bangla app, same file names). */
function aun_care_screens( $lang = null ) {
	$lang = $lang ?: aun_care_lang();
	$bn   = ( 'bn' === $lang );
	$list = array(
		array( '01-everything-after-you-buy', 'AUN Care app home screen: everything after you buy, in one place', 'AUN Care অ্যাপের হোম স্ক্রিন: কেনার পরের সবকিছু এক জায়গায়' ),
		array( '02-your-phone-is-the-remote', 'Phone remote in the AUN Care app: direction pad, volume, menu, input and focus', 'AUN Care অ্যাপের ফোন রিমোট: দিক নির্দেশের বোতাম, ভলিউম, মেনু, ইনপুট ও ফোকাস' ),
		array( '03-your-warranty', 'My Devices: warranty status and days left for each projector', 'মাই ডিভাইস: প্রতিটি প্রজেক্টরের ওয়ারেন্টি ও বাকি দিন' ),
		array( '04-parts-and-repairs', 'Spare parts and repairs tracked step by step', 'স্পেয়ার পার্টস ও রিপেয়ারের প্রতিটি ধাপ ট্র্যাকিং' ),
		array( '05-ask-in-the-app', 'Support tickets with photos, answered in the app', 'ছবিসহ সাপোর্ট টিকেট, উত্তর অ্যাপেই' ),
		array( '06-for-your-exact-model', 'Firmware, manuals and videos for your exact model', 'আপনার মডেলের ফার্মওয়্যার, ম্যানুয়াল ও ভিডিও' ),
		array( '07-see-what-screen-size', 'Projector Planner: what screen size fits your room', 'প্রজেক্টর প্ল্যানার: আপনার রুমে কোন স্ক্রিন সাইজ মানাবে' ),
		array( '08-most-brands-sell-a-box', 'Most brands sell you a box. AUN stays after the sale.', 'অন্যরা শুধু বক্স বিক্রি করে। AUN বিক্রির পরেও পাশে থাকে।' ),
	);
	$out = array();
	foreach ( $list as $s ) {
		$out[] = array(
			'src' => aun_care_asset( 'screens/' . ( $bn ? 'bn/' : '' ) . $s[0] . '.webp' ),
			'alt' => $bn ? $s[2] : $s[1],
		);
	}
	return $out;
}

function aun_app_screens_shortcode() {
	aun_care_blocks_assets();
	$items = '';
	foreach ( aun_care_screens() as $i => $s ) {
		$items .= '<li><img src="' . esc_url( $s['src'] ) . '" alt="' . esc_attr( $s['alt'] ) . '" width="600" height="1067"'
			. ( $i > 1 ? ' loading="lazy"' : '' ) . ' decoding="async"></li>';
	}
	$prev = esc_attr( aun_care_t( 'Previous screenshots', 'আগের স্ক্রিনশট' ) );
	$next = esc_attr( aun_care_t( 'Next screenshots', 'পরের স্ক্রিনশট' ) );
	ob_start();
	?>
<div class="aun-shots" data-aun-shots>
  <ul class="aun-shots-track" tabindex="0" aria-label="<?php echo esc_attr( aun_care_t( 'AUN Care app screenshots', 'AUN Care অ্যাপের স্ক্রিনশট' ) ); ?>"><?php echo $items; // built above, escaped ?></ul>
  <button type="button" class="aun-shots-nav aun-shots-prev" aria-label="<?php echo $prev; ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></button>
  <button type="button" class="aun-shots-nav aun-shots-next" aria-label="<?php echo $next; ?>"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
</div>
<script data-no-optimize="1" data-no-minify="1" data-no-defer="1">
/* aun-care-shots — arrow buttons for the screenshot strip (swipe and scroll work without this). */
(function(){
  /* isRocket: WP Rocket's delay-JS parks ordinary click listeners until the first interaction. */
  function on(el,t,fn){ el.addEventListener(t,fn,{isRocket:true}); }
  document.querySelectorAll('[data-aun-shots]').forEach(function(box){
    if (box.dataset.ready) return; box.dataset.ready = '1';
    var track = box.querySelector('.aun-shots-track');
    function step(dir){ track.scrollBy({ left: dir * Math.max(200, track.clientWidth * 0.9), behavior: 'smooth' }); }
    function sync(){
      var max = track.scrollWidth - track.clientWidth - 4;
      box.classList.toggle('at-start', track.scrollLeft <= 4);
      box.classList.toggle('at-end', track.scrollLeft >= max);
    }
    on(box.querySelector('.aun-shots-prev'), 'click', function(e){ e.stopPropagation(); step(-1); });
    on(box.querySelector('.aun-shots-next'), 'click', function(e){ e.stopPropagation(); step(1); });
    track.addEventListener('scroll', sync, { passive: true });
    window.addEventListener('resize', sync);
    sync();
  });
})();
</script>
	<?php
	return ob_get_clean();
}
add_shortcode( 'aun_app_screens', 'aun_app_screens_shortcode' );

/* =====================================================================
   [aun_app_remote]
   ===================================================================== */

function aun_app_remote_shortcode() {
	aun_care_blocks_assets();
	$bt  = array();
	$gtv = array();
	foreach ( aun_care_remote_models() as $r ) {
		$chip = $r['url']
			? '<a href="' . esc_url( $r['url'] ) . '">AUN ' . esc_html( $r['model'] ) . '</a>'
			: '<span>AUN ' . esc_html( $r['model'] ) . '</span>';
		if ( 'google_tv' === $r['method'] ) $gtv[] = 'AUN ' . esc_html( $r['model'] );
		else $bt[] = $chip;
	}
	$img = aun_care_asset( 'bn' === aun_care_lang() ? 'bn/remote.webp' : 'remote.webp' );

	$points = array(
		aun_care_t( 'Direction pad, OK, back, home, volume and mute', 'দিক নির্দেশের বোতাম, OK, ব্যাক, হোম, ভলিউম ও মিউট' ),
		aun_care_t( 'Menu, input and focus keys made for your model', 'আপনার মডেলের জন্য তৈরি মেনু, ইনপুট ও ফোকাস বোতাম' ),
		aun_care_t( 'A touchpad pointer for Netflix, Prime Video and other apps the arrows can&rsquo;t move in', 'Netflix, Prime Video-সহ যেসব অ্যাপে তীর বোতাম কাজ করে না, সেখানে টাচপ্যাড পয়েন্টার' ),
		aun_care_t( 'Type on the projector with your phone&rsquo;s keyboard &mdash; searches, Wi-Fi passwords', 'ফোনের কিবোর্ড দিয়ে প্রজেক্টরে লিখুন &mdash; সার্চ, Wi-Fi পাসওয়ার্ড' ),
	);
	ob_start();
	?>
<div class="aun-remote" id="phone-remote">
  <div class="aun-remote-tx">
    <span class="aun-remote-pill"><i class="fa-solid fa-mobile-screen" aria-hidden="true"></i> <?php echo aun_care_t( 'Phone remote', 'ফোন রিমোট' ); ?></span>
    <h2><?php echo aun_care_t( 'Remote lost? <span>Your phone is the remote.</span>', 'রিমোট হারিয়েছেন? <span>আপনার ফোনই এখন রিমোট।</span>' ); ?></h2>
    <p class="aun-remote-lead"><?php echo aun_care_t(
		'Open your projector in AUN Care and tap <strong>Remote</strong>. Your phone pairs with the projector over Bluetooth and does what the remote does &mdash; no extra remote to buy, no batteries to hunt for.',
		'AUN Care-এ আপনার প্রজেক্টরটি খুলে <strong>রিমোট</strong>-এ ট্যাপ করুন। ফোনটি ব্লুটুথে প্রজেক্টরের সাথে পেয়ার হয়ে রিমোটের কাজই করবে &mdash; নতুন রিমোট কেনা বা ব্যাটারি খোঁজার ঝামেলা নেই।'
	); ?></p>
    <ul class="aun-remote-list">
      <?php foreach ( $points as $p ) : ?>
      <li><i class="fa-solid fa-circle-check" aria-hidden="true"></i> <?php echo $p; // trusted plugin copy ?></li>
      <?php endforeach; ?>
    </ul>
    <?php if ( $bt ) : ?>
    <p class="aun-remote-models"><b><?php echo aun_care_t( 'Works with', 'যেসব মডেলে চলে' ); ?></b> <?php echo implode( ' ', $bt ); // escaped above ?></p>
    <?php endif; ?>
    <p class="aun-remote-fine"><?php
		echo aun_care_t( 'Needs a phone with Android 8 or newer and Bluetooth.', 'ফোনে অ্যান্ড্রয়েড ৮ বা নতুন ভার্সন এবং ব্লুটুথ লাগবে।' );
		if ( $gtv ) {
			echo ' ' . sprintf(
				aun_care_t( 'Google TV models (%s) already work with Google&rsquo;s own phone remote &mdash; the app shows you how to connect it.', 'Google TV মডেলগুলো (%s) Google-এর নিজস্ব ফোন রিমোটেই চলে &mdash; কীভাবে কানেক্ট করবেন, অ্যাপ দেখিয়ে দেবে।' ),
				aun_care_join_models( $gtv )
			);
		}
	?></p>
  </div>
  <div class="aun-remote-ph" aria-hidden="true">
    <div class="aun-remote-phone"><img src="<?php echo esc_url( $img ); ?>" alt="" width="720" height="1616" loading="lazy" decoding="async"></div>
  </div>
</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'aun_app_remote', 'aun_app_remote_shortcode' );

/* =====================================================================
   [aun_app_step1] — the first "How to get started" card
   ===================================================================== */

function aun_app_step1_shortcode() {
	$card = '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:24px;box-shadow:0 2px 6px rgba(15,23,42,0.04);height:100%%;">'
		. '<div style="width:48px;height:48px;margin:0 auto 12px;border-radius:14px;background:rgba(1,136,254,0.10);color:#0188fe;display:flex;align-items:center;justify-content:center;font-size:20px;"><i class="%s"></i></div>'
		. '<h3 style="font-size:16px;margin:0 0 6px;color:#0f172a;">%s</h3>'
		. '<p style="font-size:14px;color:#64748b;margin:0;line-height:1.6;">%s</p></div>';
	$link = '<a href="%s" style="color:#0188fe;font-weight:700;"%s>%s</a>';

	if ( aun_care_is_live() ) {
		$a = sprintf( $link, esc_url( aun_care_play_url( 'app_page_step1' ) ), ' target="_blank" rel="noopener"', 'Google Play' );
		return sprintf( $card, 'fa-brands fa-google-play',
			aun_care_t( '1. Install From Google Play', '১. Google Play থেকে ইনস্টল করুন' ),
			aun_care_t( "Open AUN Care on $a and tap <strong>Install</strong>. Google Play keeps it up to date for you.", "$a-এ AUN Care খুলে <strong>Install</strong>-এ ট্যাপ করুন। এরপর Google Play নিজেই অ্যাপটি আপডেট রাখবে।" )
		);
	}
	$a = sprintf( $link, esc_url( aun_care_install_url() ), ' rel="nofollow"', aun_care_t( 'Download the App', 'অ্যাপটি ডাউনলোড করুন' ) );
	return sprintf( $card, 'fa-solid fa-download',
		aun_care_t( '1. Download &amp; Install', '১. ডাউনলোড ও ইনস্টল করুন' ),
		aun_care_t( "Tap $a, open the file, and allow the install when Android asks. It takes a few seconds.", "$a-এ ট্যাপ করুন, ফাইলটি ওপেন করুন এবং অ্যান্ড্রয়েড পারমিশন চাইলে ইনস্টল করুন। এতে মাত্র কয়েক সেকেন্ড সময় লাগবে।" )
	);
}
add_shortcode( 'aun_app_step1', 'aun_app_step1_shortcode' );

/* =====================================================================
   [aun_app_faq]
   ===================================================================== */

/** Question/answer pairs in the visitor's language. Answers are trusted HTML. */
function aun_care_faq_items() {
	$live = aun_care_is_live();
	$l    = function ( $url, $en, $bn ) { return '<a href="' . esc_url( $url ) . '">' . aun_care_t( $en, $bn ) . '</a>'; };

	// Which projectors the phone remote works with, from the live model list.
	$ble = $classic = $gtv = array();
	foreach ( aun_care_remote_models() as $r ) {
		$name = $r['url'] ? '<a href="' . esc_url( $r['url'] ) . '">AUN ' . esc_html( $r['model'] ) . '</a>' : 'AUN ' . esc_html( $r['model'] );
		if ( 'ble' === $r['method'] ) $ble[] = $name;
		elseif ( 'classic' === $r['method'] ) $classic[] = $name;
		elseif ( 'google_tv' === $r['method'] ) $gtv[] = 'AUN ' . esc_html( $r['model'] );
	}
	$remote = '';
	if ( $ble ) {
		$remote .= sprintf( aun_care_t( 'The %s pair straight from the projector&rsquo;s own Bluetooth menu. ', '%s প্রজেক্টরের নিজস্ব ব্লুটুথ মেনু থেকেই পেয়ার হয়। ' ), aun_care_join_models( $ble ) );
	}
	if ( $classic ) {
		$remote .= sprintf( aun_care_t( 'The %s pair through the projector&rsquo;s Bluetooth Speaker app. ', '%s পেয়ার হয় প্রজেক্টরের Bluetooth Speaker অ্যাপ দিয়ে। ' ), aun_care_join_models( $classic ) );
	}
	$remote .= aun_care_t(
		'The app shows every step. You get the direction pad, OK, back, home, volume, mute, menu and input, focus keys where your model has them, a touchpad pointer and typing on the projector. It needs Android 8 or newer with Bluetooth.',
		'প্রতিটি ধাপ অ্যাপই দেখিয়ে দেবে। পাবেন দিক নির্দেশের বোতাম, OK, ব্যাক, হোম, ভলিউম, মিউট, মেনু ও ইনপুট, মডেলে থাকলে ফোকাস বোতাম, টাচপ্যাড পয়েন্টার এবং প্রজেক্টরে লেখার সুবিধা। এর জন্য অ্যান্ড্রয়েড ৮ বা নতুন ভার্সন ও ব্লুটুথ লাগবে।'
	);
	if ( $gtv ) {
		$remote .= ' ' . sprintf( aun_care_t( 'The Google TV models (%s) already work with Google&rsquo;s own phone remote, and the app shows you how to connect it.', 'Google TV মডেলগুলো (%s) Google-এর নিজস্ব ফোন রিমোটেই চলে, আর কীভাবে কানেক্ট করবেন তা অ্যাপ দেখিয়ে দেবে।' ), aun_care_join_models( $gtv ) );
	}

	$items = array();

	$items[] = array( 'id' => 'free',
		'q' => aun_care_t( 'Is the AUN Care app free?', 'AUN Care অ্যাপটি কি সম্পূর্ণ ফ্রি?' ),
		'a' => aun_care_t(
			'Yes, completely free. There are no ads, no subscription and no in-app purchase to unlock features. You only ever pay for spare parts or an out-of-warranty repair, and only after you approve the price.',
			'হ্যাঁ, একদম ফ্রি। অ্যাপে কোনো বিজ্ঞাপন, সাবস্ক্রিপশন ফি বা কোনো ফিচার আনলক করার জন্য অতিরিক্ত কোনো চার্জ নেই। কেবল ওয়ারেন্টির বাইরের রিপেয়ারিং বা স্পেয়ার পার্টসের জন্য আপনাকে পেমেন্ট করতে হবে — তা-ও দাম দেখে আপনি কনফার্ম করার পর।'
		) );

	$items[] = array( 'id' => 'phones',
		'q' => aun_care_t( 'Which phones does it work on?', 'অ্যাপটি কোন কোন ফোনে চলবে?' ),
		'a' => aun_care_t(
			'Any Android phone running <strong>Android 7.0 or newer</strong>, which covers virtually every phone in use in Bangladesh today. The phone remote needs Android 8 or newer with Bluetooth. There is no iPhone version yet.',
			'<strong>অ্যান্ড্রয়েড ৭.০ বা তার পরবর্তী ভার্সন</strong> চালিত যেকোনো অ্যান্ড্রয়েড ফোনে ব্যবহার করতে পারবেন, যা বর্তমানে বাংলাদেশের প্রায় সব ফোনেই সাপোর্টেড। ফোন রিমোটের জন্য লাগবে অ্যান্ড্রয়েড ৮ বা নতুন ভার্সন এবং ব্লুটুথ। অ্যাপটির কোনো আইফোন (iOS) ভার্সন এখনও উপলব্ধ নয়।'
		) );

	$items[] = array( 'id' => 'remote',
		'q' => aun_care_t( 'Which projectors can my phone control?', 'কোন কোন প্রজেক্টর ফোন দিয়ে চালানো যাবে?' ),
		'a' => $remote );

	if ( $live ) {
		$play = '<a href="' . esc_url( aun_care_play_url( 'app_page_faq' ) ) . '" target="_blank" rel="noopener">Google Play</a>';
		$items[] = array( 'id' => 'play',
			'q' => aun_care_t( 'Is the app on Google Play?', 'অ্যাপটি কি Google Play-তে আছে?' ),
			'a' => aun_care_t( "Yes. Install AUN Care from $play &mdash; Google Play keeps it up to date automatically.", "হ্যাঁ। $play থেকে AUN Care ইনস্টল করুন &mdash; Google Play নিজেই অ্যাপটি আপডেট রাখবে।" ) );
		$items[] = array( 'id' => 'reinstall',
			'q' => aun_care_t( 'I installed the app from your website before. How do I move to Google Play?', 'আগে ওয়েবসাইট থেকে অ্যাপটি ইনস্টল করেছিলাম। এখন Google Play-তে যাব কীভাবে?' ),
			'a' => aun_care_t(
				'The new version &mdash; with the phone remote and repair quotes you can approve and pay in the app &mdash; is on Google Play only. Google Play cannot update a copy that was installed from a website (it only offers <strong>Uninstall</strong>), so move once: <strong>1.</strong> uninstall the old AUN Care, <strong>2.</strong> install AUN Care Bangladesh from Google Play, <strong>3.</strong> sign in with the same mobile number. Your projectors, warranty, repairs, parts orders and support tickets are kept on our server, so they are all still there. After that Google Play updates the app for you.',
				'ফোন রিমোট ও অ্যাপেই রিপেয়ারের খরচ অনুমোদন ও পেমেন্টের সুবিধাসহ নতুন ভার্সনটি শুধু Google Play-তে পাওয়া যাবে। ওয়েবসাইট থেকে ইনস্টল করা অ্যাপ Google Play আপডেট করতে পারে না (সেখানে শুধু <strong>Uninstall</strong> দেখায়), তাই একবার সরিয়ে নিন: <strong>১.</strong> পুরোনো AUN Care আনইনস্টল করুন, <strong>২.</strong> Google Play থেকে AUN Care Bangladesh ইনস্টল করুন, <strong>৩.</strong> একই মোবাইল নম্বর দিয়ে সাইন ইন করুন। আপনার প্রজেক্টর, ওয়ারেন্টি, রিপেয়ার, পার্টস অর্ডার ও সাপোর্ট টিকেট আমাদের সার্ভারে থাকে, তাই সবই আগের মতোই থাকবে। এরপর Google Play নিজেই অ্যাপ আপডেট করবে।'
			) );
	} else {
		$items[] = array( 'id' => 'play',
			'q' => aun_care_t( 'Is the app on Google Play?', 'অ্যাপটি কি Google Play-তে আছে?' ),
			'a' => aun_care_t(
				'Very soon &mdash; our Google Play listing is in Google&rsquo;s final review. Until it is published you can download the app safely from our own website, and the app tells you whenever a new version is ready.',
				'খুব শীঘ্রই &mdash; আমাদের Google Play লিস্টিং এখন গুগলের চূড়ান্ত রিভিউতে আছে। প্রকাশ না হওয়া পর্যন্ত আমাদের নিজস্ব ওয়েবসাইট থেকে নিরাপদে অ্যাপটি ডাউনলোড করতে পারেন, আর নতুন ভার্সন এলে অ্যাপই আপনাকে জানিয়ে দেবে।'
			) );
		$items[] = array( 'id' => 'unknown-source',
			'q' => aun_care_t( 'Android warns me about installing from an unknown source. Is that normal?', 'থার্ড পার্টি বা অজানা সোর্স (Unknown Source) থেকে ইনস্টল করার সময় অ্যান্ড্রয়েড সতর্কবার্তা দেখায়, এটি কি স্বাভাবিক?' ),
			'a' => aun_care_t(
				'Yes, that warning appears for any app installed outside the Play Store, and it is expected here. Tap <strong>Allow</strong> or <strong>Install anyway</strong> to continue. The file is served from our own domain, aun-projector.com.bd.',
				'হ্যাঁ, প্লে স্টোরের বাইরে থেকে যেকোনো অ্যাপ ইনস্টল করার সময় এই সতর্কবার্তাটি আসা একদম স্বাভাবিক। ইনস্টল করতে <strong>Allow</strong> বা <strong>Install anyway</strong>-তে ট্যাপ করুন। এপিকে (APK) ফাইলটি আমাদের নিজস্ব অফিশিয়াল ডোমেইন aun-projector.com.bd থেকেই দেওয়া হচ্ছে।'
			) );
	}

	$items[] = array( 'id' => 'need-projector',
		'q' => aun_care_t( 'Do I need an AUN projector to use the app?', 'অ্যাপটি ব্যবহার করতে কি AUN ব্র্যান্ডের প্রজেক্টর থাকা বাধ্যতামূলক?' ),
		'a' => aun_care_t(
			'No. Anyone can use the Projector Planner to work out what screen size suits their room, answer five questions in &ldquo;Help me choose&rdquo; for a recommendation, or preview the picture on their wall in AR. Registering a projector unlocks the warranty, parts, repair and phone-remote features.',
			'না, বাধ্যতামূলক নয়। যেকোনো গ্রাহক &lsquo;Projector Planner&rsquo; ব্যবহার করে তার রুমের জন্য সঠিক স্ক্রিন সাইজ হিসাব করতে পারবেন, &lsquo;Help me choose&rsquo; অপশনে ৫টি প্রশ্নের উত্তর দিয়ে সেরা প্রজেক্টরের পরামর্শ নিতে পারবেন কিংবা AR ফিচারের মাধ্যমে দেয়ালে ছবি কেমন দেখাবে তার প্রিভিউ দেখতে পারবেন। আর প্রজেক্টর রেজিস্টার করলে ওয়ারেন্টি, পার্টস, রিপেয়ার ও ফোন রিমোটের সুবিধাগুলো চালু হবে।'
		) );

	$items[] = array( 'id' => 'bangla',
		'q' => aun_care_t( 'Is the app in Bangla?', 'অ্যাপটিতে কি বাংলা ভাষা রয়েছে?' ),
		'a' => aun_care_t(
			'Yes &mdash; Bangla first, with an English toggle in settings. It was built for Bangladeshi customers, not translated as an afterthought.',
			'হ্যাঁ &mdash; এখানে প্রধান ভাষা হিসেবে বাংলা রাখা হয়েছে, তবে সেটিংসে গিয়ে যেকোনো সময় ইংরেজিতে পরিবর্তন করার সুযোগ রয়েছে। বাংলাদেশি ব্যবহারকারীদের স্বাচ্ছন্দ্যের কথা ভেবেই এটি তৈরি করা হয়েছে।'
		) );

	$items[] = array( 'id' => 'warranty',
		'q' => aun_care_t( 'How do I check my warranty in the app?', 'অ্যাপের মাধ্যমে কীভাবে ওয়ারেন্টি চেক করব?' ),
		'a' => aun_care_t(
			'Add your projector by scanning the barcode on the box, then open My Devices. You will see whether you are covered and exactly how many days remain. If you bought directly from us, your purchase is often linked automatically using your phone number. You can also ',
			'বক্সের বারকোড স্ক্যান করে প্রজেক্টরটি যোগ করুন, তারপর &lsquo;My Devices&rsquo; অপশন ওপেন করুন। সেখানেই দেখে নিতে পারবেন ওয়ারেন্টি আছে কি না এবং ঠিক কত দিন বাকি রয়েছে। আমাদের থেকে সরাসরি কেনা হয়ে থাকলে ফোন নম্বর দিয়েই আপনার ক্রয়ের তথ্য স্বয়ংক্রিয়ভাবে লিংক হয়ে যাবে। আপনি চাইলে '
		) . $l( home_url( '/warranty-register/' ), 'register your warranty on the website', 'ওয়েবসাইটের মাধ্যমেও ওয়ারেন্টি রেজিস্টার করতে পারেন' ) . '.' );

	$items[] = array( 'id' => 'data',
		'q' => aun_care_t( 'What data does the app collect?', 'অ্যাপটি আপনার কী কী তথ্য (Data) সংগ্রহ করে?' ),
		'a' => aun_care_t(
			'Your phone number to sign in, plus whatever you choose to add &mdash; name, email, your projector serial and any service requests. The app asks for only four permissions: internet, camera (to scan the barcode and attach photos), notifications, and <strong>Nearby devices</strong> &mdash; Bluetooth, asked only when you open the phone remote. It never asks for your location. Full details are in our ',
			'সাইন ইন করার জন্য শুধু আপনার ফোন নম্বর, এবং আপনি নিজের ইচ্ছায় যা যুক্ত করেন &mdash; যেমন আপনার নাম, ইমেইল, প্রজেক্টরের সিরিয়াল নম্বর ও সার্ভিস রিকোয়েস্টের তথ্য। অ্যাপটিতে মাত্র চারটি পারমিশন প্রয়োজন হয়: ইন্টারনেট, ক্যামেরা (বারকোড স্ক্যান করা ও ছবি যুক্ত করার জন্য), নোটিফিকেশন এবং <strong>আশেপাশের ডিভাইস (Nearby devices)</strong> &mdash; অর্থাৎ ব্লুটুথ, যা শুধু ফোন রিমোট খুললেই চাওয়া হয়। এটি কখনোই আপনার লোকেশনের পারমিশন চাইবে না। বিস্তারিত তথ্য দেখতে পারেন আমাদের '
		) . $l( home_url( '/app-privacy-policy/' ), 'app privacy policy', 'অ্যাপ প্রাইভেসি পলিসিতে' ) . '.' );

	$items[] = array( 'id' => 'delete',
		'q' => aun_care_t( 'Can I delete my account and data?', 'আমি কি আমার অ্যাকাউন্ট ও সমস্ত তথ্য মুছে ফেলতে পারব?' ),
		'a' => aun_care_t( 'Yes. Go to Settings &rarr; Delete my account inside the app, or use the ', 'হ্যাঁ পারবেন। অ্যাপের Settings &rarr; Delete my account অপশনে যান, অথবা ব্যবহার করুন আমাদের ' )
			. $l( home_url( '/delete-account/' ), 'account deletion page', 'অ্যাকাউন্ট ডিলিট পেজ' )
			. aun_care_t( '. You will see exactly what is removed before you confirm.', '। কনফার্ম করার আগেই আপনি দেখতে পাবেন আপনার কোন কোন তথ্য মুছে ফেলা হচ্ছে।' ) );

	$items[] = array( 'id' => 'phone-us',
		'q' => aun_care_t( 'Do I still need to phone or WhatsApp you?', 'যোগাযোগের জন্য কি এখনও ফোন বা হোয়াটসঅ্যাপ করার প্রয়োজন আছে?' ),
		'a' => aun_care_t(
			'Not for the everyday things &mdash; warranty checks, parts, repairs and support tickets all work inside the app, and you can see the status any time without asking. You are always welcome to ',
			'নিত্যদিনের সাধারণ সেবার জন্য একদমই প্রয়োজন নেই &mdash; ওয়ারেন্টি চেক, স্পেয়ার পার্টস অর্ডার, রিপেয়ারিং সার্ভিস এবং সাপোর্ট টিকেট সংক্রান্ত সব কাজ অ্যাপের ভেতরেই করা যায় এবং যেকোনো সময় লাইভ স্ট্যাটাস দেখা যায়। তবে সরাসরি কথা বলতে চাইলে আপনাকে সবসময় স্বাগতম &mdash; '
		) . $l( home_url( '/contact-us/' ), 'call or message us', 'কল বা মেসেজ করুন' )
			. aun_care_t( ' if you would rather talk to a person.', '।' ) );

	return $items;
}

function aun_app_faq_shortcode( $atts ) {
	$a = shortcode_atts( array( 'heading' => 'yes', 'schema' => 'yes' ), $atts, 'aun_app_faq' );
	aun_care_blocks_assets();
	$items = aun_care_faq_items();

	ob_start();
	if ( 'yes' === $a['heading'] ) : ?>
<h2 class="aun-faq-h"><?php echo aun_care_t( 'Frequently Asked Questions &mdash; AUN Care App', 'সাধারণ কিছু প্রশ্ন ও উত্তর (FAQ) &mdash; AUN Care অ্যাপ' ); ?></h2>
<div class="aun-faq-rule"></div>
	<?php endif; ?>
<div class="aun-faq aun-faq--app">
<?php foreach ( $items as $i => $it ) : ?>
<details id="aun-faq-<?php echo esc_attr( $it['id'] ); ?>"<?php echo 0 === $i ? ' open' : ''; ?>>
<summary><span><?php echo $it['q']; // trusted plugin copy ?></span><i class="fa-solid fa-chevron-down aun-chev" aria-hidden="true"></i></summary>
<div class="aun-faq-a"><?php echo $it['a']; // trusted plugin copy ?></div>
</details>
<?php endforeach; ?>
</div>
<script data-no-optimize="1" data-no-minify="1" data-no-defer="1">
/* aun-care-faq — open the answer a #aun-faq-… link points to. */
(function(){
  function openHash(){ var h = location.hash; if (h.indexOf('#aun-faq-') !== 0) return; var d = document.getElementById(h.slice(1)); if (d) { d.open = true; } }
  window.addEventListener('hashchange', openHash); openHash();
})();
</script>
	<?php
	if ( 'yes' === $a['schema'] ) {
		$main = array();
		foreach ( $items as $it ) {
			$main[] = array(
				'@type'          => 'Question',
				'name'           => html_entity_decode( wp_strip_all_tags( $it['q'] ), ENT_QUOTES, 'UTF-8' ),
				'acceptedAnswer' => array( '@type' => 'Answer', 'text' => html_entity_decode( wp_strip_all_tags( $it['a'] ), ENT_QUOTES, 'UTF-8' ) ),
			);
		}
		$ld = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'inLanguage' => 'bn' === aun_care_lang() ? 'bn' : 'en',
			'mainEntity' => $main,
		);
		echo '<script type="application/ld+json" data-no-optimize="1">' . wp_json_encode( $ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>';
	}
	return ob_get_clean();
}
add_shortcode( 'aun_app_faq', 'aun_app_faq_shortcode' );

/* =====================================================================
   [aun_app_footer] — footer badge + QR (replaces the hand-written block)
   ===================================================================== */

function aun_app_footer_shortcode() {
	aun_care_blocks_assets();
	$live = aun_care_is_live();
	// The QR code points at /get-aun-care-app/, which redirects to Google Play once live.
	$qr = @file_get_contents( plugin_dir_path( __FILE__ ) . 'assets/footer-qr.svg' );
	ob_start();
	?>
<div class="aun-appfb">
  <p class="lead"><?php echo aun_care_t( 'Get the AUN Care App', 'AUN Care অ্যাপটি নিন' ); ?></p>
  <p class="sub"><?php echo aun_care_t( 'Warranty, repairs, spare parts &mdash; and your phone as the remote.', 'ওয়ারেন্টি, রিপেয়ার, স্পেয়ার পার্টস &mdash; আর ফোনই হবে রিমোট।' ); ?></p>
  <?php if ( $live ) : ?>
  <a class="aun-appfb-badge" href="<?php echo esc_url( aun_care_play_url( 'footer' ) ); ?>" target="_blank" rel="noopener" aria-label="<?php echo esc_attr( aun_care_t( 'Get AUN Care on Google Play', 'Google Play থেকে AUN Care নিন' ) ); ?>">
    <span class="robot"><i class="fa-brands fa-google-play"></i></span>
    <span class="tx"><span class="t1"><?php echo aun_care_t( 'Get it on', 'এখনই ইনস্টল করুন' ); ?></span><span class="t2">Google Play</span></span>
  </a>
  <?php else : ?>
  <a class="aun-appfb-badge" href="<?php echo esc_url( aun_care_page_url() ); ?>" aria-label="<?php echo esc_attr( aun_care_t( 'AUN Care Android app — learn more and download', 'AUN Care অ্যান্ড্রয়েড অ্যাপ — বিস্তারিত ও ডাউনলোড' ) ); ?>">
    <span class="robot"><i class="fa-brands fa-android"></i></span>
    <span class="tx"><span class="t1"><?php echo aun_care_t( 'Get the', 'ডাউনলোড করুন' ); ?></span><span class="t2"><?php echo aun_care_t( 'Android App', 'অ্যান্ড্রয়েড অ্যাপ' ); ?></span></span>
  </a>
  <?php endif; ?>
  <?php if ( $qr ) : ?>
  <div class="aun-appfb-qr">
    <?php echo $qr; // our own static file ?>
    <div class="cap"><b><?php echo aun_care_t( 'Scan to install', 'ইনস্টল করতে স্ক্যান করুন' ); ?></b><?php echo aun_care_t( 'Point your phone camera<br>at the code', 'আপনার ফোনের ক্যামেরা<br>কোডের দিকে ধরুন' ); ?></div>
  </div>
  <?php endif; ?>
  <p class="aun-appfb-meta"><i class="fa-solid fa-circle-check"></i> <?php echo aun_care_t( 'Free · Android 7.0+ · বাংলা &amp; English', 'সম্পূর্ণ ফ্রি · অ্যান্ড্রয়েড ৭.০+ · বাংলা ও ইংলিশ' ); ?></p>
</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'aun_app_footer', 'aun_app_footer_shortcode' );

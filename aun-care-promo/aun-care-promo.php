<?php
/**
 * Plugin Name: AUN Care App — Promo & Callouts
 * Description: Settings at Settings -> AUN Care App. Puts the AUN Care app on the website, in English and Bangla. [aun_care_promo] runs the promo as a live, responsive HTML animation (not a video). [aun_app_callout type="…" style="box|inline"] drops a page-appropriate app mention into any existing page. App page blocks ([aun_app_get], [aun_app_remote], [aun_app_faq] …), a one-tick Google Play launch switch, the app's structured data, /llms.txt, and a slim, dismissible Android-only install bar.
 * Version: 1.8.2
 * Author: AUN Projector Bangladesh
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'AUN_CARE_PROMO_VER', '1.8.2' );

require_once plugin_dir_path( __FILE__ ) . 'settings.php';
require_once plugin_dir_path( __FILE__ ) . 'core.php';
require_once plugin_dir_path( __FILE__ ) . 'switch.php';
require_once plugin_dir_path( __FILE__ ) . 'blocks.php';
require_once plugin_dir_path( __FILE__ ) . 'callout.php';
require_once plugin_dir_path( __FILE__ ) . 'banner.php';

/**
 * A promo app-screen image in the visitor's language. assets/bn/ holds the same 14 pieces
 * captured from the Bangla app (same widths, so promo.js measures them the same way).
 * The splash screen has no words and is shared.
 */
function aun_care_promo_pic( $lang, $file ) {
	return aun_care_asset( ( 'bn' === $lang ? 'bn/' : '' ) . $file );
}

/**
 * [aun_care_promo]
 *
 *  ratio   auto | 1:1 | 9:16 | 16:9    default auto
 *          auto = 16:9 on desktop, 1:1 on tablet, 9:16 on phone.
 *  mood    night | day | auto          default night
 *          auto = follows the visitor's OS light/dark setting.
 *  lang    en | bn | auto              default auto (site locale)
 *  max     max width in px for 16:9    default 1040
 *  caption yes | no                    default no  (the small line under the frame)
 */
function aun_care_promo_shortcode( $atts ) {
	$a = shortcode_atts( array(
		'ratio'   => 'auto',
		'mood'    => 'night',
		'lang'    => 'auto',
		'max'     => '1040',
		'caption' => 'no',
	), $atts, 'aun_care_promo' );

	wp_enqueue_style( 'aun-care-promo' );
	wp_enqueue_script( 'aun-care-promo' );


	$lang = $a['lang'];
	if ( 'auto' === $lang ) {
		$lang = ( 0 === strpos( get_locale(), 'bn' ) ) ? 'bn' : 'en';
	}
	$lang = in_array( $lang, array( 'en', 'bn' ), true ) ? $lang : 'en';

	$ratio = in_array( $a['ratio'], array( 'auto', '1:1', '9:16', '16:9' ), true ) ? $a['ratio'] : 'auto';
	$mood  = in_array( $a['mood'], array( 'night', 'day', 'auto' ), true ) ? $a['mood'] : 'night';
	$max   = (int) $a['max'];
	if ( $max < 320 || $max > 1920 ) $max = 1040;

	// data-ar is set to a real value immediately so there is no layout shift before JS runs.
	$initial_ar = ( 'auto' === $ratio ) ? '16:9' : $ratio;

	ob_start();
	?>
<div class="aun-promo-wrap" style="--aun-promo-max:<?php echo esc_attr( $max ); ?>px">
  <?php
  /* data-no-translation / data-no-dynamic-translation: TranslatePress must keep out. The captions
     are written by promo.js already in the right language; on /bn/ TranslatePress's live
     translator was rewriting them as they appeared and, for logged-in admins (whose pages
     WP Rocket doesn't delay), they never showed at all. */
  ?>
  <div class="aun-promo-stage" data-no-translation data-no-dynamic-translation
       data-ar="<?php echo esc_attr( $initial_ar ); ?>"
       data-ar-mode="<?php echo esc_attr( $ratio ); ?>"
       data-mood="<?php echo esc_attr( $mood ); ?>"
       data-lang="<?php echo esc_attr( $lang ); ?>"
       role="img"
       aria-label="<?php echo esc_attr( aun_care_t( 'A short animation showing the AUN Care app: live repair and parts tracking, warranty, model guides, the phone remote and in-app support.', 'AUN Care অ্যাপের একটি ছোট অ্যানিমেশন: রিপেয়ার ও পার্টস ট্র্যাকিং, ওয়ারেন্টি, মডেলের গাইড, ফোন রিমোট আর অ্যাপের ভেতরে সাপোর্ট।' ) ); ?>">

    <div class="aun-promo-beam"></div>
    <div class="aun-promo-spill"></div>
    <div class="aun-promo-motes"></div>

    <div class="aun-promo-phone">
      <div class="aun-promo-btn-pwr"></div><div class="aun-promo-btn-vol"></div>
      <div class="aun-promo-screen">

        <div class="aun-promo-view" data-view="splash">
          <div class="aun-promo-full"><img src="<?php echo esc_url( aun_care_asset( 'splash.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async"></div>
          <div class="aun-promo-spin"></div>
        </div>

        <div class="aun-promo-view" data-view="home">
          <div class="aun-promo-port"><div class="aun-promo-track"><img src="<?php echo esc_url( aun_care_promo_pic( $lang, 'home.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async"></div></div>
          <img class="aun-promo-chrome-top" src="<?php echo esc_url( aun_care_promo_pic( $lang, 'home-top.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async">
          <img class="aun-promo-chrome-nav" src="<?php echo esc_url( aun_care_promo_pic( $lang, 'home-nav.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async">
        </div>

        <div class="aun-promo-view" data-view="devices">
          <div class="aun-promo-port"><div class="aun-promo-track fit"><img src="<?php echo esc_url( aun_care_promo_pic( $lang, 'devices.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async"></div></div>
          <img class="aun-promo-chrome-top" src="<?php echo esc_url( aun_care_promo_pic( $lang, 'devices-top.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async">
          <img class="aun-promo-chrome-nav" src="<?php echo esc_url( aun_care_promo_pic( $lang, 'devices-nav.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async">
        </div>

        <div class="aun-promo-view" data-view="detail">
          <div class="aun-promo-port">
            <div class="aun-promo-track fit">
              <img src="<?php echo esc_url( aun_care_promo_pic( $lang, 'detail-firmware.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async">
              <img class="aun-promo-layer2" src="<?php echo esc_url( aun_care_promo_pic( $lang, 'detail-help.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async">
              <?php // The Bangla detail screen sits a little higher, so its tabs and button do too. ?>
              <div class="aun-promo-tap" data-t="help"<?php echo 'bn' === $lang ? ' style="left:65.9%;top:34.3%"' : ''; ?>></div>
              <div class="aun-promo-tap" data-t="remote" style="left:50%;top:<?php echo 'bn' === $lang ? '26.6' : '29.8'; ?>%"></div>
            </div>
          </div>
          <img class="aun-promo-chrome-top" src="<?php echo esc_url( aun_care_promo_pic( $lang, 'detail-top.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async">
        </div>

        <div class="aun-promo-view" data-view="remote">
          <div class="aun-promo-full">
            <img src="<?php echo esc_url( aun_care_promo_pic( $lang, 'remote.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async">
            <img class="aun-promo-pad" src="<?php echo esc_url( aun_care_promo_pic( $lang, 'remote-pad.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async">
          </div>
          <div class="aun-promo-rtap" data-t="1" style="left:82.5%;top:40.5%"></div>
          <div class="aun-promo-rtap" data-t="2" style="left:77.8%;top:91.7%"></div>
          <div class="aun-promo-rtap" data-t="3" style="left:77.8%;top:9.6%"></div>
          <div class="aun-promo-finger"></div>
        </div>

        <div class="aun-promo-view" data-view="support">
          <div class="aun-promo-port"><div class="aun-promo-track"><img src="<?php echo esc_url( aun_care_promo_pic( $lang, 'support.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async"></div></div>
          <img class="aun-promo-chrome-top" src="<?php echo esc_url( aun_care_promo_pic( $lang, 'support-top.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async">
          <img class="aun-promo-chrome-nav" src="<?php echo esc_url( aun_care_promo_pic( $lang, 'support-nav.webp' ) ); ?>" alt="" data-no-lazy="1" loading="lazy" decoding="async">
        </div>

        <div class="aun-promo-gloss"></div>
        <div class="aun-promo-camera"></div>
      </div>
    </div>

    <div class="aun-promo-caption">
      <p data-c="0"></p><p data-c="1"></p><p data-c="2"></p><p data-c="3"></p>
      <p data-c="4"></p><p data-c="7"></p><p data-c="5"></p><p data-c="6"></p>
    </div>

    <div class="aun-promo-grain"></div>
    <div class="aun-promo-vig"></div>
  </div>

  <?php if ( 'yes' === $a['caption'] ) : ?>
  <p class="aun-promo-note"><?php echo aun_care_t( 'A 24-second loop built from real app screens.', 'আসল অ্যাপের স্ক্রিন দিয়ে তৈরি ২৪ সেকেন্ডের একটি লুপ।' ); ?></p>
  <?php endif; ?>
</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'aun_care_promo', 'aun_care_promo_shortcode' );

/** Register assets. Registered always, enqueued only by the shortcode. */
function aun_care_promo_register() {
	wp_register_style(
		'aun-care-promo',
		plugin_dir_url( __FILE__ ) . 'assets/promo.css',
		array(),
		AUN_CARE_PROMO_VER
	);
	wp_register_script(
		'aun-care-promo',
		plugin_dir_url( __FILE__ ) . 'assets/promo.js',
		array(),
		AUN_CARE_PROMO_VER,
		true
	);
}
add_action( 'wp_enqueue_scripts', 'aun_care_promo_register' );

/**
 * WP Rocket / optimiser guards.
 * The animation measures real element heights on load; deferring or lazy-rendering
 * it produces a mis-sized scroll port, so keep this file out of JS optimisation.
 */
add_filter( 'rocket_exclude_defer_js', function ( $excluded ) {
	$excluded[] = 'aun-care-promo/assets/promo.js';
	return $excluded;
} );
add_filter( 'rocket_exclude_js', function ( $excluded ) {
	$excluded[] = 'aun-care-promo/assets/promo.js';
	return $excluded;
} );
add_filter( 'rocket_delay_js_exclusions', function ( $excluded ) {
	$excluded[] = 'aun-care-promo/assets/promo';
	// Inline scripts, matched by the marker comment inside each one.
	$excluded[] = 'aun-care-appbar';
	$excluded[] = 'aun-care-shots';
	$excluded[] = 'aun-care-faq';
	return $excluded;
} );

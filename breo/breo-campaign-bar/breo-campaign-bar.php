<?php
/**
 * Plugin Name: Breo Campaign Bar
 * Description: Campaign notices for the Breo Bangladesh store, in Breo's own design: a scheduled announcement bar above the header, an offer note in the product buy panel, "Save ৳X" tags on product cards for anything on sale, and a campaign popup banner. Everything places itself; shortcodes are available too.
 * Version: 1.0.1
 * Author: Breo Bangladesh
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 *
 * v1.0.1: At the campaign's start and end, WooCommerce's scheduled sale prices are applied BEFORE the cache is
 *         cleared, so a sale set with Sale price dates (11.11) shows its new prices on the minute, never a cached
 *         page with the old ones. Set the campaign's Starts/Ends to the same moments as the sale.
 * v1.0.0: Ported from AUN Campaign Notice Bar 1.10.0 (the engine is the same, so fixes travel both ways):
 *         campaign window enforced in the browser and by cache purges at both boundaries, {countdown},
 *         dismissible notice keyed to the campaign, automatic sale detection with {discount_amount} /
 *         {sale_end_date}, stock-aware, campaign-vs-sale priority, templates, and the popup banner with
 *         its WP Rocket "Delay JavaScript" fixes. Breo-specific:
 *         • Places itself. The bar is printed at the top of the page (wp_body_open, above Breo's header,
 *           on Breo pages and on the cart/checkout pages the theme draws), and the product note sits under
 *           the price in Breo's buy panel (breo_bd_buy_after_price). [breo_campaign_notice] and
 *           [breo_campaign_product_notice] still work for anywhere else.
 *         • Breo design: cream bar over the black header, ink text, pill countdown, calm product note,
 *           ink "Save ৳X" tag on cards (Breo has no theme sale badge), popup in Breo Sans with ink pill
 *           buttons. The full-screen first sections shrink by the bar's height, so nothing is pushed below
 *           the fold.
 *         • Off on install: nothing shows until a campaign is switched on.
 *         • Flatsome-only parts removed (top-bar collapse, lightbox warning, badge injection). The বাংলা
 *           engine stays so the file keeps AUN's shape, but its admin fields only appear when the site
 *           actually has Bangla (TranslatePress or a bn_ locale).
 */

if (!defined('ABSPATH')) { exit; }

class Breo_Campaign_Notice_Bar {
    const OPTION_KEY = 'breo_campaign_notice_bar_options';
    const SALE_CACHE = 'breo_cb_any_sale_cache';

    /** Per-request memos. Both answers are asked for more than once per page. */
    private static $sale_memo = null;
    private static $will_show = null;

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'admin_menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);

        add_shortcode('breo_campaign_notice', [__CLASS__, 'shortcode_top']);
        add_shortcode('breo_campaign_product_notice', [__CLASS__, 'shortcode_product']);

        // Breo places everything itself: the bar above the header, the note under the price,
        // and the "Save ৳X" tag on product cards. The styles go in the <head>, so nothing is
        // ever drawn unstyled first.
        add_action('wp_head', [__CLASS__, 'render_custom_css'], 20);
        add_action('wp_body_open', [__CLASS__, 'auto_top_bar'], 5);
        add_action('breo_bd_buy_after_price', [__CLASS__, 'auto_product_notice'], 5);
        add_filter('breo_bd_card_badge', [__CLASS__, 'card_badge'], 10, 2);
        add_filter('woocommerce_sale_flash', [__CLASS__, 'custom_smart_sale_bubble'], 99, 3);

        // The "any sale active" answer is cached — refresh it whenever a product changes.
        add_action('save_post_product', [__CLASS__, 'flush_sale_cache']);
        add_action('woocommerce_update_product', [__CLASS__, 'flush_sale_cache']);

        // Campaign boundaries: reschedule + purge whenever the schedule is edited,
        // purge again at the moment the campaign opens and closes.
        add_action('update_option_' . self::OPTION_KEY, [__CLASS__, 'on_options_saved'], 10, 0);
        add_action('breo_cb_boundary', [__CLASS__, 'purge_caches']);
        add_action('init', [__CLASS__, 'catch_up_boundary'], 99);
    }

    /* ------------------------------------------------------------- Placement (Breo) */

    /** So the bar is printed once, however many times wp_body_open fires. */
    private static $bar_printed = false;

    /**
     * The announcement bar, at the very top of the page, above Breo's sticky header.
     * Breo draws its own header (on its own pages and, through a template-part swap, on
     * the cart and checkout pages the theme still renders), and every one of those
     * pages calls wp_body_open() first, so this one hook covers the whole site.
     */
    public static function auto_top_bar() {
        if (self::$bar_printed || is_admin() || is_feed() || is_embed()) return;
        $opts = self::get_options();
        if ($opts['top_auto'] !== '1') return;
        self::$bar_printed = true;
        echo self::top_bar_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped / kses'd parts
    }

    /**
     * The bar around the notice. Collapses with it: a scheduled campaign is printed hidden
     * and the timer reveals bar and notice together on the minute. The bar's height is
     * handed to Breo's CSS as --breo-cb-h, so the full-screen first sections shrink by
     * exactly that much instead of being pushed below the fold. Measured right after the
     * bar, while the page is still being read, so the sections below are laid out once.
     */
    public static function top_bar_html() {
        $inner = self::shortcode_top();
        if ($inner === '') return '';

        $source = self::$top_source !== '' ? self::$top_source : 'campaign';
        // A campaign that has not opened yet is pre-rendered hidden (see shortcode_top()).
        $hidden = (strpos($inner, ' hidden>') !== false && strpos($inner, 'class="breo-cb-top"') !== false);

        $out  = '<div id="breo-cb-bar" class="breo-cb-bar is-' . esc_attr(str_replace('_', '-', $source)) . '" role="region" aria-label="'
              . esc_attr(self::is_bn() ? 'অফার' : 'Offer') . '"' . ($hidden ? ' hidden' : '') . '>'
              . '<div class="breo-cb-bar__in">' . $inner . '</div></div>';
        $out .= '<script data-no-optimize="1" data-no-minify="1" data-cfasync="false">(function(){'
              . '/* breo-cb-top: hands the bar height to the layout */'
              . 'var bar=document.getElementById("breo-cb-bar"),de=document.documentElement;if(!bar)return;'
              . 'function fit(){de.style.setProperty("--breo-cb-h",(bar.hidden?0:bar.offsetHeight)+"px");}'
              . 'window.breoCbFit=fit;fit();'
              . 'window.addEventListener("resize",fit,{passive:true,isRocket:true});'
              . 'window.addEventListener("load",fit,{isRocket:true});'
              . '})();</script>' . "\n";
        return $out;
    }

    /** The note under the price in Breo's buy panel. */
    public static function auto_product_notice($product = null) {
        $opts = self::get_options();
        if ($opts['product_auto'] !== '1') return;
        echo self::render_product_notice(false, 'auto'); // phpcs:ignore WordPress.Security.EscapeOutput -- kses'd in render
    }

    /**
     * Is the top notice VISIBLE right now, this second? (Kept from AUN, where it decided
     * whether to collapse the theme's top bar in the <head>. Breo has no theme bar to
     * collapse, but the answer is still useful to anything asking.)
     */
    public static function top_is_showing() {
        if (self::$will_show !== null) {
            return self::$will_show;
        }
        return self::$will_show = self::compute_is_showing();
    }

    private static function compute_is_showing() {
        $opts = self::get_options();

        if ($opts['smart_sale_enabled'] === '1') {
            $product = self::current_product();
            if (function_exists('is_product') && is_product() && self::is_product_on_scheduled_sale($product)
                && trim((string) self::pick($opts, 'smart_sale_top_message')) !== '') {
                return true;
            }
            if (self::any_scheduled_sale_active() && trim((string) self::pick($opts, 'smart_sale_global_top_message')) !== '') {
                return true;
            }
        }

        if ($opts['enabled'] !== '1' || trim((string) self::pick($opts, 'message')) === '') {
            return false;
        }

        // The campaign's own window is the last word: nothing is on screen before
        // it opens or after it closes.
        return self::is_active();
    }

    /**
     * The product this page is about. The bar is printed at the top of the page, before
     * WooCommerce has set up the global $product (that happens in the loop), and until then
     * WordPress leaves the product's SLUG in that global, as a string. So on a product page
     * ask for the queried product directly; anywhere else (a shortcode inside a loop) the
     * global is the right answer.
     */
    private static function current_product() {
        $g = isset($GLOBALS['product']) ? $GLOBALS['product'] : null;
        if ($g instanceof WC_Product) return $g;
        if (function_exists('is_product') && is_product() && function_exists('wc_get_product')) {
            $p = wc_get_product(get_queried_object_id());
            if ($p instanceof WC_Product) return $p;
        }
        return null;
    }

    /* ------------------------------------------------------------- Schedule -> cache */

    /**
     * The campaign window as UTC timestamps. 0 means "open ended on that side".
     * Single source of truth: is_active(), the boundary cron and the browser-side
     * timer all read this, so they can never disagree about when the campaign runs.
     */
    public static function window_ts() {
        $opts = self::get_options();
        $tz_name = $opts['timezone'] ?: 'Asia/Dhaka';
        try { $tz = new DateTimeZone($tz_name); }
        catch (Exception $e) { $tz = new DateTimeZone('Asia/Dhaka'); }

        $out = ['start' => 0, 'end' => 0];
        foreach (['start', 'end'] as $k) {
            if (empty($opts[$k])) continue;
            $d = DateTime::createFromFormat('Y-m-d H:i', $opts[$k], $tz);
            if ($d instanceof DateTime) { $out[$k] = $d->getTimestamp(); }
        }
        return $out;
    }

    public static function on_options_saved() {
        self::reschedule_boundaries();
        self::purge_caches();
    }

    /**
     * One single event per boundary. The two carry different arguments on purpose:
     * wp_schedule_single_event() silently refuses a second identical event within
     * 10 minutes of the first, which would otherwise drop the "end" purge for any
     * campaign shorter than that.
     */
    public static function reschedule_boundaries() {
        wp_clear_scheduled_hook('breo_cb_boundary', ['start']);
        wp_clear_scheduled_hook('breo_cb_boundary', ['end']);

        $w   = self::window_ts();
        $now = time();
        foreach (['start', 'end'] as $which) {
            if ($w[$which] && $w[$which] > $now) {
                wp_schedule_single_event($w[$which], 'breo_cb_boundary', [$which]);
            }
        }
        // Remember what we scheduled, so a missed cron can still be detected.
        // Autoloaded on purpose: catch_up_boundary() reads it on every request, and a
        // non-autoloaded option would mean an extra database query site-wide.
        update_option('breo_cb_boundaries', ['start' => $w['start'], 'end' => $w['end'], 'done' => 0], true);
    }

    /**
     * Self-healing fallback. WP-Cron is triggered by page loads, but WP Rocket
     * serves a cached page and exits before WordPress boots — so on a well-cached
     * site the boundary event can fire late, or not at all until someone visits an
     * uncached URL. This runs on any request that DID boot WordPress and purges if
     * a boundary has quietly passed.
     */
    public static function catch_up_boundary() {
        if (wp_doing_cron()) return;

        $state = get_option('breo_cb_boundaries');
        if (!is_array($state)) return;

        $now  = time();
        $done = (int) ($state['done'] ?? 0);

        // The LATEST boundary that has passed but not yet been acted on — not the
        // first. If a whole campaign ran while cron was asleep, both its start and
        // its end are in the past, and purging once settles the page; taking the
        // first would purge again on the very next request for no benefit.
        $latest = 0;
        foreach (['start', 'end'] as $which) {
            $ts = (int) ($state[$which] ?? 0);
            if ($ts && $ts <= $now && $ts > $done && $ts > $latest) {
                $latest = $ts;
            }
        }
        if (!$latest) return;

        // Claim the boundary BEFORE purging: rocket_clean_domain() is slow, and two
        // simultaneous requests would otherwise both decide it was theirs to do.
        $state['done'] = $latest;
        update_option('breo_cb_boundaries', $state, true);
        self::purge_caches();
    }

    /**
     * Drop the page cache so the notice appears / disappears server-side too.
     * The browser-side timer already handles the visible flip instantly; this is
     * what makes the cached HTML itself correct, which matters for visitors with
     * JavaScript off and for whatever Google crawls.
     */
    public static function purge_caches() {
        // Prices first, then the cache. A sale scheduled in WooCommerce (Sale price dates) is switched
        // by a background job that only runs when someone visits; a page rebuilt between the boundary
        // and that job would go back into WP Rocket's cache with the OLD prices. Applying the scheduled
        // prices here means the campaign's start and end flip the prices and the pages together.
        if (function_exists('wc_scheduled_sales')) {
            wc_scheduled_sales();
        }
        self::flush_sale_cache();

        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();                 // WP Rocket: whole site
        }
        if (function_exists('rocket_clean_minify')) {
            rocket_clean_minify();
        }
        // Other layers, each a no-op when the plugin is not installed.
        if (function_exists('w3tc_flush_all'))       { w3tc_flush_all(); }
        if (function_exists('wp_cache_clear_cache')) { wp_cache_clear_cache(); }
        do_action('litespeed_purge_all');

        // For anything else the site gains later (Cloudflare, a CDN plugin, …).
        do_action('breo_cb_cache_purged');
    }

    public static function defaults() {
        return array_merge(Breo_CB_Popup::defaults(), [
            // Off on install: nothing appears on the store until a campaign is switched on.
            'enabled'                       => '0',
            'message'                       => '<strong>5% off your first order</strong> with code <strong>WELCOME5</strong> at checkout.',
            'message_bn'                    => '',
            'product_message'               => 'First order? Take <strong>5% off</strong> with code <strong>WELCOME5</strong> at checkout.',
            'product_message_bn'            => '',
            'start'                         => '',
            'end'                           => '',
            'timezone'                      => 'Asia/Dhaka',
            'top_auto'                      => '1',   // print the bar above Breo's header by itself
            'product_auto'                  => '1',   // print the note under the price by itself
            'notice_priority'               => 'campaign', // campaign | sale
            'allow_dismiss'                 => '1',   // let visitors close the notice
            'dismiss_days'                  => '3',   // ...and stay closed this long

            // Automatic sale detection (WooCommerce sale price with an end date).
            'smart_sale_enabled'            => '1',
            'smart_sale_message'            => '<strong>On sale:</strong> you save <strong>{discount_amount}</strong>. Ends on {sale_end_date}.',
            'smart_sale_message_bn'         => '',
            'smart_sale_top_message'        => '<strong>Sale on now</strong> &middot; save <strong>{discount_amount}</strong> on this massager.',
            'smart_sale_top_message_bn'     => '',
            'smart_sale_global_top_message' => '<strong>Sale on now</strong> &middot; selected Breo massagers are reduced. <a href="/shop/">Shop the sale</a>',
            'smart_sale_global_top_message_bn' => '',
        ]);
    }

    /* ------------------------------------------------------------- Campaign templates */

    /**
     * Pre-installed campaign templates. Each fills a set of message fields (EN + BN);
     * the admin picks one from the dropdown, clicks Apply, edits (e.g. the landing
     * page URL or the coupon code), then saves.
     */
    public static function templates() {
        /*
         * Written for Breo: calm, no shouting, no inline colours (the bar and the note
         * style <strong>, links and the countdown themselves). Only Muslim and national
         * occasions, plus neutral gifting moments.
         *
         * COUNTDOWN TEMPLATES: the sentence holding {countdown} opens with a trigger word
         * the stripper looks for ("Only" / "Hurry" / "Ends in") and closes with a full
         * stop, so it is removed cleanly when there is no end date.
         */
        return [
            'welcome' => [
                'label'  => 'First order: 5% off with a code',
                'fields' => [
                    'message'         => '<strong>5% off your first order</strong> with code <strong>WELCOME5</strong> at checkout.',
                    'product_message' => 'First order? Take <strong>5% off</strong> with code <strong>WELCOME5</strong> at checkout.',
                ],
            ],
            'flash' => [
                'label'  => 'Sale on a product (detected automatically from WooCommerce)',
                'fields' => [
                    'smart_sale_top_message'        => '<strong>Sale on now</strong> &middot; save <strong>{discount_amount}</strong> on this massager.',
                    'smart_sale_global_top_message' => '<strong>Sale on now</strong> &middot; selected Breo massagers are reduced. <a href="/shop/">Shop the sale</a>',
                    'smart_sale_message'            => '<strong>On sale:</strong> you save <strong>{discount_amount}</strong>. Ends on {sale_end_date}.',
                ],
            ],
            'eid' => [
                'label'  => 'Eid: the gift of rest',
                'fields' => [
                    'message'         => '<strong>Eid Mubarak</strong>. Give the people you love a little rest, up to <strong>15% off</strong>. <a href="/shop/">See the Eid offers</a>',
                    'product_message' => '<strong>Eid offer</strong> on this massager. Order now for delivery before Eid.',
                ],
            ],
            'gift' => [
                'label'  => 'Gifting moment (Mother\'s Day, Father\'s Day, birthdays)',
                'fields' => [
                    'message'         => '<strong>The gift of rest</strong>. Breo massagers, gift-ready and delivered across Bangladesh. <a href="/shop/">Find a gift</a>',
                    'product_message' => 'A thoughtful gift: <strong>official warranty</strong>, delivered to their door anywhere in Bangladesh.',
                ],
            ],
            'countdown' => [
                'label'  => 'Countdown: live timer to the End date',
                'fields' => [
                    'message'         => 'Use code <strong>SAVE10</strong> at checkout. Only {countdown} left. <a href="/shop/">Shop now</a>',
                    'product_message' => 'This offer ends in {countdown}. Order now to be sure of it.',
                ],
            ],
            'lastchance' => [
                'label'  => 'Final hours: swap this in near the end',
                'fields' => [
                    'message'         => '<strong>Final hours</strong>. Only {countdown} left at these prices. <a href="/shop/">Shop now</a>',
                    'product_message' => 'Last chance at this price: only {countdown} left.',
                ],
            ],
            'flash_countdown' => [
                'label'  => 'Sale + countdown (uses the WooCommerce sale end)',
                'fields' => [
                    'smart_sale_top_message' => '<strong>Sale on now</strong> &middot; save <strong>{discount_amount}</strong>. Only {countdown} left.',
                    'smart_sale_message'     => '<strong>On sale:</strong> you save <strong>{discount_amount}</strong>. Hurry, only {countdown} left.',
                ],
            ],
            'delivery' => [
                'label'  => 'Free delivery week',
                'fields' => [
                    'message'         => '<strong>Free delivery</strong> across Bangladesh this week, no code needed.',
                    'product_message' => 'Order this week for <strong>free delivery</strong> anywhere in Bangladesh.',
                ],
            ],
            'mega' => [
                'label'  => 'Mega sale (11.11 and similar)',
                'fields' => [
                    'message'         => '<strong>11.11 sale</strong>. Our best prices of the year on Breo massagers. <a href="/shop/">Shop the sale</a>',
                    'product_message' => '<strong>11.11 price</strong> on this massager, while stock lasts.',
                ],
            ],
        ];
    }

    public static function get_options() {
        $opts = get_option(self::OPTION_KEY, []);
        if (!is_array($opts)) { $opts = []; }
        return array_merge(self::defaults(), $opts);
    }

    public static function register_settings() {
        register_setting('breo_campaign_notice_bar', self::OPTION_KEY, [
            'type' => 'array',
            'sanitize_callback' => [__CLASS__, 'sanitize_options'],
            'default' => self::defaults(),
        ]);
    }

    /**
     * Whitelist + sanitise.
     *
     * ⚠️ This runs on EVERY update_option() for our key, not only on a settings-page
     * save — WordPress calls it through the sanitize_option_{$key} filter. So a
     * missing field must mean "leave it alone", never "blank it": otherwise any
     * programmatic partial update would silently wipe the campaign messages and the
     * schedule. Checkboxes are the exception (an unticked box sends nothing at all),
     * so they are only read as "off" when the settings form itself was submitted,
     * which the hidden `_form` marker tells us.
     */
    public static function sanitize_options($input) {
        $out = self::get_options();
        if (!is_array($input)) { return $out; }

        $from_form = !empty($input['_form']);

        // Checkboxes: absent means off, but only on a real form submission.
        foreach (['enabled', 'smart_sale_enabled', 'allow_dismiss', 'top_auto', 'product_auto', 'popup_enabled', 'popup_countdown', 'popup_exit'] as $key) {
            if (isset($input[$key])) {
                $out[$key] = ($input[$key] === '1') ? '1' : '0';
            } elseif ($from_form) {
                $out[$key] = '0';
            }
        }

        if (isset($input['timezone'])) {
            $tz = sanitize_text_field($input['timezone']);
            // Only accept a zone PHP actually knows, so a typo cannot silently shift
            // every campaign by hours via the fallback in window_ts().
            $out['timezone'] = in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Asia/Dhaka';
        }

        foreach (['start', 'end'] as $key) {
            if (isset($input[$key])) {
                $out[$key] = self::sanitize_dt($input[$key]);
            }
        }

        if (isset($input['notice_priority'])) {
            $out['notice_priority'] = ($input['notice_priority'] === 'sale') ? 'sale' : 'campaign';
        }

        if (isset($input['dismiss_days'])) {
            // intval, not absint: -5 should clamp to the minimum, not become 5 days.
            $out['dismiss_days'] = (string) max(1, min(90, intval($input['dismiss_days'])));
        }

        // All message fields (EN + BN) share the same sanitizer.
        foreach (self::message_keys() as $key) {
            if (isset($input[$key])) {
                $out[$key] = wp_kses_post($input[$key]);
            }
        }

        // The popup banner's own fields (same rule: absent means leave alone).
        $out = Breo_CB_Popup::sanitize($input, $out);

        return $out;
    }

    /** Every message option (English + its _bn twin). */
    private static function message_keys() {
        return [
            'message', 'message_bn',
            'product_message', 'product_message_bn',
            'smart_sale_message', 'smart_sale_message_bn',
            'smart_sale_top_message', 'smart_sale_top_message_bn',
            'smart_sale_global_top_message', 'smart_sale_global_top_message_bn',
        ];
    }

    private static function sanitize_dt($value) {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') return '';
        $value = str_replace('T', ' ', $value);
        $value = preg_replace('/[^0-9:\- ]/', '', $value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
            return '';
        }
        return $value;
    }

    /* ------------------------------------------------------------- Language (TranslatePress /bn/) */

    /** True when the visitor is browsing the Bangla site (/bn/ URLs via TranslatePress). */
    /**
     * Is the visitor reading the site in Bangla right now?
     *
     * This follows TranslatePress rather than guessing: whatever language the
     * visitor picked in the switcher is the language these notices speak. The
     * checks run most-authoritative first, so switching to Bangla on ANY page —
     * including the front page, which has no /bn/ prefix in some configurations —
     * is picked up correctly.
     *
     * Cache-safe: TranslatePress serves each language on its own URL, and WP Rocket
     * caches per URL, so the English and Bangla pages are separate cache entries.
     */
    public static function is_bn() {
        // 1. TranslatePress's own resolved language for this request (e.g. "bn_BD").
        if (isset($GLOBALS['TRP_LANGUAGE']) && is_string($GLOBALS['TRP_LANGUAGE']) && $GLOBALS['TRP_LANGUAGE'] !== '') {
            return stripos($GLOBALS['TRP_LANGUAGE'], 'bn') === 0;
        }

        // 2. Ask TranslatePress directly if the global has not been populated yet
        //    (it is set late on some requests, e.g. inside REST or AJAX).
        if (class_exists('TRP_Translate_Press')) {
            $trp = TRP_Translate_Press::get_trp_instance();
            if ($trp) {
                $settings = $trp->get_component('settings');
                if ($settings && method_exists($settings, 'get_settings')) {
                    $s = $settings->get_settings();
                    if (!empty($s['url-slugs']) && is_array($s['url-slugs'])) {
                        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
                        foreach ($s['url-slugs'] as $locale => $slug) {
                            if ($slug === '' || stripos($locale, 'bn') !== 0) continue;
                            if (preg_match('#^/' . preg_quote($slug, '#') . '(/|$|\?)#i', $uri)) {
                                return true;
                            }
                        }
                    }
                }
            }
        }

        // 3. The /bn/ URL prefix, the default TranslatePress slug for Bangla.
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        if (preg_match('#^/bn(/|$|\?)#i', $uri)) {
            return true;
        }

        // 4. No TranslatePress at all: fall back to the site locale.
        return stripos(get_locale(), 'bn') === 0;
    }

    /** Bangla numerals, so a countdown reads naturally on the /bn/ site. */
    private static function bn_digits($text) {
        return str_replace(
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'],
            (string) $text
        );
    }

    /**
     * Pick the right language version of a message: Bangla on /bn/ when a Bangla
     * text is set, otherwise English. $used_bn reports which one was chosen.
     */
    private static function pick($opts, $key, &$used_bn = null) {
        $used_bn = false;
        if (self::is_bn()) {
            $bn = trim((string) ($opts[$key . '_bn'] ?? ''));
            if ($bn !== '') {
                $used_bn = true;
                return $bn;
            }
        }
        return trim((string) ($opts[$key] ?? ''));
    }

    /* ------------------------------------------------------------- Admin */

    /**
     * What is actually happening right now — the question you open this page to
     * answer. Returns a key, a headline, and the next thing that will change.
     */
    public static function campaign_state() {
        $opts = self::get_options();
        $w    = self::window_ts();
        $now  = time();

        if ($opts['enabled'] !== '1') {
            return ['key' => 'off', 'label' => 'Switched off', 'at' => 0,
                    'detail' => 'The global campaign notice is disabled, so nothing shows.'];
        }
        if (trim((string) $opts['message']) === '') {
            return ['key' => 'off', 'label' => 'No message set', 'at' => 0,
                    'detail' => 'The campaign is on, but the message box is empty, so nothing renders.'];
        }
        if ($w['start'] && $now < $w['start']) {
            return ['key' => 'scheduled', 'label' => 'Scheduled', 'at' => $w['start'],
                    'detail' => 'Starts in ' . human_time_diff($now, $w['start']) . '.'];
        }
        if ($w['end'] && $now >= $w['end']) {
            return ['key' => 'ended', 'label' => 'Ended', 'at' => $w['end'],
                    'detail' => 'Finished ' . human_time_diff($w['end'], $now) . ' ago — visitors see nothing.'];
        }
        if ($w['end']) {
            return ['key' => 'live', 'label' => 'Live now', 'at' => $w['end'],
                    'detail' => 'Ends in ' . human_time_diff($now, $w['end']) . '.'];
        }
        return ['key' => 'live', 'label' => 'Live now', 'at' => 0,
                'detail' => 'No end date set — this runs until you switch it off.'];
    }

    /** The coloured "what visitors see right now" card at the top of the settings page. */
    private static function status_card() {
        $opts  = self::get_options();
        $state = self::campaign_state();
        $tz    = $opts['timezone'] ?: 'Asia/Dhaka';

        $skin = [
            'live'      => ['#1a7f37', '#f0fdf4', '#bbf7d0', '🟢'],
            'scheduled' => ['#9a6700', '#fffbeb', '#fde68a', '🕒'],
            'ended'     => ['#b42318', '#fef2f2', '#fecaca', '🔴'],
            'off'       => ['#57606a', '#f6f8fa', '#d0d7de', '⚪'],
        ];
        list($fg, $bg, $border, $dot) = $skin[$state['key']];

        // What would actually render on a normal page right now? A running sale
        // outranks the campaign, and that surprises people.
        $override = '';
        if ($state['key'] === 'live' && $opts['smart_sale_enabled'] === '1' && self::any_scheduled_sale_active()) {
            $override = ($opts['notice_priority'] === 'sale')
                ? 'A scheduled product sale is also running, and with the current priority the '
                  . '<strong>Global Sale</strong> message <strong>replaces this campaign everywhere</strong> '
                  . 'except the discounted product&rsquo;s own page. Switch the priority below if that is not what you want.'
                : 'A scheduled product sale is also running. This campaign takes priority, so the '
                  . '<strong>Global Sale</strong> message is held back until the campaign ends. The discounted '
                  . 'product&rsquo;s own page still shows its specific sale notice.';
        }

        echo '<div style="background:' . esc_attr($bg) . ';border:1px solid ' . esc_attr($border) . ';'
           . 'border-left:5px solid ' . esc_attr($fg) . ';border-radius:6px;padding:14px 18px;margin:16px 0;max-width:900px;">';

        echo '<div style="display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;">';
        echo '<span style="font-size:17px;">' . $dot . '</span>';
        echo '<strong style="font-size:16px;color:' . esc_attr($fg) . ';">' . esc_html($state['label']) . '</strong>';
        echo '<span style="color:#444;">' . esc_html($state['detail']) . '</span>';
        echo '</div>';

        if ($state['at']) {
            echo '<p style="margin:8px 0 0;color:#646970;font-size:12px;">'
               . esc_html(wp_date('l, j F Y \a\t g:i a', $state['at'], new DateTimeZone($tz)))
               . ' &middot; ' . esc_html($tz) . '</p>';
        }

        if ($state['key'] === 'ended') {
            echo '<p style="margin:10px 0 0;color:' . esc_attr($fg) . ';">'
               . '<strong>This campaign is over.</strong> Clear the end date to run it again, '
               . 'set a new one, or untick <em>Run the campaign</em> to tidy up.</p>';
        }
        if ($override !== '') {
            echo '<p style="margin:10px 0 0;color:#9a6700;">⚠️ ' . wp_kses_post($override) . '</p>';
        }
        if (in_array($state['key'], ['live', 'scheduled'], true)) {
            echo '<p style="margin:10px 0 0;color:#444;">🪧 ' . esc_html(Breo_CB_Popup::status_line($opts)) . '</p>';
        }

        echo '</div>';
    }

    public static function admin_menu() {
        add_options_page(
            'Breo Campaign Bar',
            'Breo Campaign Bar',
            'manage_options',
            'breo-campaign-notice-bar',
            [__CLASS__, 'settings_page']
        );
    }

    /**
     * Does this site have a Bangla version at all? The engine keeps AUN's বাংলা support (so
     * the two files stay the same shape and fixes travel between them), but on an English-only
     * site the Bangla boxes would only be clutter, so the admin page shows them only here.
     */
    public static function bn_available() {
        return class_exists('TRP_Translate_Press') || stripos(get_locale(), 'bn') === 0;
    }

    /** A message textarea (+ its Bangla twin on a Bangla site), rendered as one settings row. */
    private static function field_pair($opts, $key, $rows, $desc) {
        $name = self::OPTION_KEY;

        echo '<textarea id="breo-cb-' . esc_attr($key) . '" name="' . esc_attr($name) . '[' . esc_attr($key) . ']" rows="' . (int) $rows . '" class="large-text">' . esc_textarea($opts[$key]) . '</textarea>';
        if ($desc !== '') {
            echo '<p class="description">' . $desc . '</p>';
        }
        if (!self::bn_available()) {
            return; // absent from the form = left as it is by sanitize_options()
        }

        $bn_val = (string) $opts[$key . '_bn'];
        $has_bn = trim($bn_val) !== '';
        // Collapsed unless it already has text: a field with content is never hidden.
        echo '<div class="breo-cb-bnwrap" style="margin-top:8px;">';
        echo '<button type="button" class="button-link breo-cb-bntoggle" aria-expanded="' . ($has_bn ? 'true' : 'false') . '"'
           . ' data-target="breo-cb-' . esc_attr($key) . '_bn_box"'
           . ' style="text-decoration:none;font-weight:600;color:#1c1c1c;display:inline-flex;align-items:center;gap:6px;">'
           . '<span class="breo-cb-caret" style="display:inline-block;transition:transform .15s ease;' . ($has_bn ? 'transform:rotate(90deg);' : '') . '">&#9656;</span>'
           . 'বাংলা version'
           . '<span style="font-weight:normal;color:#646970;">'
           . ($has_bn ? '&nbsp;&#10003; set' : '&nbsp;&mdash; not set, English will be reused')
           . '</span>'
           . '</button>';
        echo '<div id="breo-cb-' . esc_attr($key) . '_bn_box" class="breo-cb-bnbox"' . ($has_bn ? '' : ' hidden') . ' style="margin-top:6px;">';
        echo '<p class="description" style="margin:0 0 4px;">Shown when the visitor reads the site in বাংলা. Leave empty to reuse the English text.</p>';
        echo '<textarea id="breo-cb-' . esc_attr($key) . '_bn" name="' . esc_attr($name) . '[' . esc_attr($key) . '_bn]" rows="' . (int) $rows . '" class="large-text">' . esc_textarea($bn_val) . '</textarea>';
        echo '</div></div>';
    }

    /** A section heading inside the settings table. */
    private static function section($emoji, $title, $intro) {
        echo '<tr><th colspan="2" style="padding:34px 0 0;">'
           . '<h2 style="margin:0;font-size:1.25em;color:#1c1c1c;">' . $emoji . ' ' . esc_html($title) . '</h2>'
           . '<p style="font-weight:normal;margin:6px 0 0;color:#646970;max-width:820px;">' . $intro . '</p>'
           . '</th></tr>';
    }

    public static function settings_page() {
        if (!current_user_can('manage_options')) return;
        $opts = self::get_options();
        $tz_list = [
            'Asia/Dhaka', 'Asia/Kolkata', 'Asia/Karachi', 'Asia/Bangkok', 'Asia/Singapore', 'UTC',
        ];
        $templates = self::templates();
        $n = function ($k) { return esc_attr(self::OPTION_KEY . '[' . $k . ']'); };
        ?>
        <div class="wrap breo-cb-admin">
            <h1>Breo Campaign Bar</h1>
            <p style="max-width:820px;">Offers and campaigns on the store, in Breo&rsquo;s own design: a bar above the header, a note under
               the price on product pages, a &ldquo;Save &#2547;X&rdquo; tag on product cards when something is on sale, and an optional
               popup banner. Everything places itself.</p>

            <?php self::status_card(); ?>

            <div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #1c1c1c;border-radius:4px;padding:14px 18px;margin:16px 0;max-width:900px;">
                <h2 style="margin:0 0 6px;font-size:1.15em;">📋 Ready-made campaigns</h2>
                <p style="margin:0 0 10px;color:#555;">Pick one and click <strong>Fill in</strong>: it writes the matching message boxes below. Then change the code or the link if you need to, and <strong>Save Changes</strong>.</p>
                <select id="breo-cb-template" style="min-width:340px;">
                    <option value="">Choose a campaign</option>
                    <?php foreach ($templates as $tkey => $t): ?>
                        <option value="<?php echo esc_attr($tkey); ?>"><?php echo esc_html($t['label']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="button button-primary" id="breo-cb-apply">Fill in</button>
                <span id="breo-cb-applied" style="display:none;color:#1a7f37;font-weight:600;margin-left:8px;">✓ Filled in. Check below, then Save Changes.</span>
            </div>

            <form method="post" action="options.php">
                <?php settings_fields('breo_campaign_notice_bar'); ?>
                <?php /* Tells sanitize_options() that unticked checkboxes really mean "off". */ ?>
                <input type="hidden" name="<?php echo esc_attr(self::OPTION_KEY); ?>[_form]" value="1" />

                <table class="form-table" role="presentation">

                    <?php self::section('📣', 'Campaign', 'Your scheduled offer: Eid, 11.11, a coupon week. It shows in the bar above the header on every page, and as a note under the price on product pages.'); ?>

                    <tr>
                        <th scope="row">Run the campaign</th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo $n('enabled'); ?>" value="1" <?php checked($opts['enabled'], '1'); ?> />
                                Show the campaign on the store
                            </label>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">Bar message</th>
                        <td>
                            <?php self::field_pair($opts, 'message', 3,
                                'One short line. <code>&lt;strong&gt;</code> and links are styled for you, so there is no need for colours.<br>'
                                . '<strong>Live timer:</strong> <code>{countdown}</code> counts down to the <strong>End date</strong> below '
                                . '(e.g. <code>2d 04:11:09</code>) and keeps counting correctly on a cached page. With no end date, the tag '
                                . 'and its sentence are removed automatically.'); ?>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">Product page note</th>
                        <td>
                            <?php self::field_pair($opts, 'product_message', 2, 'Under the price in the buy panel, on products that are not on their own sale. <code>{countdown}</code> works here too. Hidden automatically on products that are out of stock.'); ?>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">Timezone</th>
                        <td>
                            <select name="<?php echo $n('timezone'); ?>">
                                <?php foreach ($tz_list as $tz): ?>
                                    <option value="<?php echo esc_attr($tz); ?>" <?php selected($opts['timezone'], $tz); ?>><?php echo esc_html($tz); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">Starts</th>
                        <td>
                            <input type="datetime-local" name="<?php echo $n('start'); ?>" value="<?php echo esc_attr(self::to_dt_local($opts['start'])); ?>" />
                            <span class="description">&nbsp;Empty = from now.</span>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">Ends</th>
                        <td>
                            <input type="datetime-local" name="<?php echo $n('end'); ?>" value="<?php echo esc_attr(self::to_dt_local($opts['end'])); ?>" />
                            <span class="description">&nbsp;Empty = until you switch it off.</span>
                            <p class="description">✅ <strong>Starts and ends on the minute.</strong> The timing runs in the visitor&rsquo;s browser,
                               so WP Rocket&rsquo;s cache cannot delay it, and the cache is cleared automatically at the start and the end
                               (and whenever you save this page).</p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">Let visitors close it</th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo $n('allow_dismiss'); ?>" value="1" <?php checked($opts['allow_dismiss'], '1'); ?> />
                                Show a small &times; on the bar
                            </label>
                            <p style="margin:6px 0 0;">
                                Stay hidden for
                                <input type="number" min="1" max="90" class="small-text" name="<?php echo $n('dismiss_days'); ?>" value="<?php echo esc_attr((int) $opts['dismiss_days']); ?>" />
                                days after they close it.
                            </p>
                            <p class="description">Only for that visitor, in that browser, and only for <strong>this</strong> campaign: change the
                               message or the dates and everyone sees the new one straight away.</p>
                        </td>
                    </tr>

                    <?php self::section('🏷️', 'Automatic sale notices', 'Put a sale price on a product in WooCommerce and this notices it by itself: the exact saving goes into the messages below, and the product gets a <strong>&ldquo;Save &#2547;X&rdquo; tag</strong> on its card in the shop, on the homepage and under &ldquo;You may also like&rdquo;. The bar messages need a sale <strong>end date</strong> (WooCommerce &rarr; product &rarr; Sale price dates); the tag shows for any sale. Products that are out of stock are skipped.'); ?>

                    <tr>
                        <th scope="row">Sale notices</th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo $n('smart_sale_enabled'); ?>" value="1" <?php checked($opts['smart_sale_enabled'], '1'); ?> />
                                Detect sales, show the saving, and tag the product cards
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Bar, on the sale product</th>
                        <td>
                            <?php self::field_pair($opts, 'smart_sale_top_message', 2, 'Replaces the bar <strong>only</strong> on the page of the product that is on sale.'); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Bar, everywhere else</th>
                        <td>
                            <?php self::field_pair($opts, 'smart_sale_global_top_message', 2, 'While at least one product is on a sale with an end date. A sale without an end date does not trigger it: there is no deadline to mention.'); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Note on the sale product</th>
                        <td>
                            <?php self::field_pair($opts, 'smart_sale_message', 3,
                                '<code>{discount_amount}</code> = the exact saving (e.g. &#2547;1,500) &middot; '
                                . '<code>{sale_end_date}</code> = the WooCommerce sale end date &middot; '
                                . '<code>{countdown}</code> = a live timer to that same moment.'); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">When both are running</th>
                        <td>
                            <?php $np = $opts['notice_priority']; ?>
                            <select name="<?php echo $n('notice_priority'); ?>" style="min-width:340px;">
                                <option value="campaign" <?php selected($np, 'campaign'); ?>>Show the campaign (recommended)</option>
                                <option value="sale"     <?php selected($np, 'sale'); ?>>Show the sale message</option>
                            </select>
                            <p class="description">Which one gets the bar when the campaign <em>and</em> a product sale are both live. A product
                               on sale always shows its own notice on its own page; this only decides the other pages.</p>
                        </td>
                    </tr>

                    <?php self::section('📍', 'Where it shows', 'Breo places everything itself. Untick a box if you would rather place that part by hand with its shortcode.'); ?>

                    <tr>
                        <th scope="row">Bar above the header</th>
                        <td>
                            <label><input type="checkbox" name="<?php echo $n('top_auto'); ?>" value="1" <?php checked($opts['top_auto'], '1'); ?> />
                                On every page, above Breo&rsquo;s header</label>
                            <p class="description">Or place it yourself with <code>[breo_campaign_notice]</code>. The full-screen first section of a page
                               shrinks by the bar&rsquo;s height, so nothing is pushed off the first screen.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Note on product pages</th>
                        <td>
                            <label><input type="checkbox" name="<?php echo $n('product_auto'); ?>" value="1" <?php checked($opts['product_auto'], '1'); ?> />
                                Under the price, in the buy panel</label>
                            <p class="description">Or place it yourself with <code>[breo_campaign_product_notice]</code>.</p>
                        </td>
                    </tr>

                    <?php Breo_CB_Popup::settings_rows($opts); ?>
                </table>

                <?php submit_button('Save Changes'); ?>
            </form>

            <hr />
            <h2>How it looks</h2>
            <p class="description">Saved settings, in the store&rsquo;s own styles. Sale previews use a made-up &#2547;2,500 saving.</p>
            <?php echo '<style>' . self::front_css() . '.breo-cb-admin .breo-cb-bar{position:static;font-family:inherit}.breo-cb-pv{margin:14px 0 22px;max-width:900px}.breo-cb-pv h3{margin:0 0 8px;font-size:13px;color:#646970;font-weight:600;text-transform:uppercase;letter-spacing:.04em}</style>'; // phpcs:ignore ?>
            <div class="breo-cb-pv"><h3>Bar &middot; campaign</h3><div class="breo-cb-bar is-campaign"><div class="breo-cb-bar__in"><?php echo self::render_top_notice(true, 'global'); // phpcs:ignore ?></div></div></div>
            <div class="breo-cb-pv"><h3>Bar &middot; on the sale product</h3><div class="breo-cb-bar is-sale-specific"><div class="breo-cb-bar__in"><?php echo self::render_top_notice(true, 'sale'); // phpcs:ignore ?></div></div></div>
            <div class="breo-cb-pv"><h3>Bar &middot; sale, everywhere else</h3><div class="breo-cb-bar is-sale-global"><div class="breo-cb-bar__in"><?php echo self::render_top_notice(true, 'global_sale'); // phpcs:ignore ?></div></div></div>
            <div style="display:flex;gap:24px;flex-wrap:wrap;max-width:900px;">
                <div class="breo-cb-pv" style="flex:1;min-width:280px;"><h3>Product note &middot; campaign</h3><?php echo self::render_product_notice(true, 'global'); // phpcs:ignore ?></div>
                <div class="breo-cb-pv" style="flex:1;min-width:280px;"><h3>Product note &middot; sale</h3><?php echo self::render_product_notice(true, 'sale'); // phpcs:ignore ?></div>
                <div class="breo-cb-pv" style="flex:0 0 auto;"><h3>Card tag</h3><div style="position:relative;width:180px;height:120px;border-radius:16px;background:#f7f2eb;"><span class="breo-cb-save"><span class="breo-cb-save__dot" aria-hidden="true"></span>Save &#2547;2,500</span></div></div>
            </div>
        </div>
        <script>
        (function(){
            var TPL = <?php echo wp_json_encode(array_map(function ($t) { return $t['fields']; }, $templates)); ?>;
            var sel = document.getElementById('breo-cb-template');
            var btn = document.getElementById('breo-cb-apply');
            var ok  = document.getElementById('breo-cb-applied');
            if (!sel || !btn) return;
            btn.addEventListener('click', function(){
                var key = sel.value;
                if (!key || !TPL[key]) { alert('Choose a campaign first.'); return; }
                var fields = TPL[key], touched = [];
                for (var f in fields) {
                    var el = document.getElementById('breo-cb-' + f);
                    if (el && el.value.trim() !== '' && el.value !== fields[f]) { touched.push(f); }
                }
                if (touched.length && !confirm('This replaces the text in ' + touched.length + ' message box(es). Continue?')) { return; }
                for (var f2 in fields) {
                    var el2 = document.getElementById('breo-cb-' + f2);
                    if (el2) { el2.value = fields[f2]; }
                }
                if (ok) { ok.style.display = 'inline'; setTimeout(function(){ ok.style.display = 'none'; }, 6000); }
            });
        })();
        (function(){
            document.querySelectorAll('.breo-cb-bntoggle').forEach(function(btn){
                btn.addEventListener('click', function(){
                    var box = document.getElementById(btn.getAttribute('data-target'));
                    if (!box) return;
                    box.hidden = !box.hidden;
                    var c = btn.querySelector('.breo-cb-caret');
                    if (c) { c.style.transform = box.hidden ? 'none' : 'rotate(90deg)'; }
                    btn.setAttribute('aria-expanded', box.hidden ? 'false' : 'true');
                });
            });
        })();
        </script>
        <?php
    }

    private static function to_dt_local($stored) {
        if (!is_string($stored) || $stored === '') return '';
        return str_replace(' ', 'T', $stored);
    }

    /* ------------------------------------------------------------- Schedule + product checks */

    private static function is_active() {
        $opts = self::get_options();
        if ($opts['enabled'] !== '1') return false;

        // Reads window_ts() rather than re-parsing the dates, so the server, the
        // boundary cron and the browser timer can never disagree by a minute.
        $w   = self::window_ts();
        $now = time();

        if ($w['start'] && $now < $w['start']) return false;
        if ($w['end']   && $now >= $w['end'])  return false;

        return true;
    }

    /**
     * Can this product be promoted at all? A discount notice on a product the
     * customer cannot buy (out of stock, or marked discontinued by the
     * WooCommerce Discontinued Products plugin) is misleading — skip those.
     */
    private static function is_promotable($product) {
        if (!$product || !is_a($product, 'WC_Product')) return false;
        if (!$product->is_in_stock()) return false;
        $pid = $product->get_id();
        if (taxonomy_exists('product_discontinued') && has_term('dp-discontinued', 'product_discontinued', $pid)) {
            return false;
        }
        return true;
    }

    /**
     * How much money this product actually saves the customer.
     *
     * Variable products were computed as (min regular price − min sale price),
     * which mixes figures from DIFFERENT variations: the cheapest regular price
     * and the cheapest sale price need not belong to the same one. That could
     * inflate the saving, understate it, or go negative — and this number is
     * printed to customers as "Save ৳X", so a wrong one is a trust problem.
     * Every on-sale variation is now measured on its own and the best genuine
     * saving is used.
     */
    private static function saving_for($product) {
        if (!$product || !is_a($product, 'WC_Product')) return 0.0;

        if ($product->is_type('variable')) {
            $best = 0.0;
            foreach ($product->get_children() as $vid) {
                $v = wc_get_product($vid);
                if (!$v || !$v->is_on_sale()) continue;
                $diff = (float) $v->get_regular_price() - (float) $v->get_price();
                if ($diff > $best) { $best = $diff; }
            }
            return $best;
        }

        return (float) $product->get_regular_price() - (float) $product->get_price();
    }

    private static function is_product_on_scheduled_sale($product) {
        if (!$product || !is_a($product, 'WC_Product') || !$product->is_on_sale()) {
            return false;
        }
        if (!self::is_promotable($product)) {
            return false;
        }
        if ($product->get_date_on_sale_to()) {
            return true;
        }
        if ($product->is_type('variable')) {
            $variations = $product->get_children();
            foreach ($variations as $variation_id) {
                $variation = wc_get_product($variation_id);
                if ($variation && $variation->is_on_sale() && $variation->get_date_on_sale_to()) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Is ANY promotable product on an active scheduled sale right now?
     * Cached for 10 minutes (this used to run a meta query on every page load)
     * and verified with is_on_sale() so a future-scheduled sale no longer
     * triggers the "Flash Sale Active!" banner early.
     */
    private static function any_scheduled_sale_active() {
        // Per-request memo: wp_head asks (top_is_showing) and so does the shortcode.
        if (self::$sale_memo !== null) {
            return self::$sale_memo;
        }

        // An AUTOLOADED option, not a transient. A transient with an expiry is not
        // autoloaded, so reading it cost two extra queries on every cache-miss page
        // just to answer a question that is usually "no".
        $cache = get_option(self::SALE_CACHE);
        if (is_array($cache) && isset($cache['v'], $cache['exp']) && (int) $cache['exp'] > time()) {
            return self::$sale_memo = (bool) $cache['v'];
        }

        $active = false;
        if (function_exists('wc_get_products')) {
            $ids = wc_get_products([
                'status'       => 'publish',
                'limit'        => 10,
                'return'       => 'ids',
                'stock_status' => 'instock',
                'meta_query'   => [
                    [
                        'key'     => '_sale_price_dates_to',
                        'value'   => time(),
                        'compare' => '>=',
                        'type'    => 'NUMERIC',
                    ],
                ],
            ]);
            foreach ((array) $ids as $pid) {
                $p = wc_get_product($pid);
                if ($p && $p->is_on_sale() && self::is_promotable($p)) {
                    $active = true;
                    break;
                }
            }
        }

        update_option(self::SALE_CACHE, ['v' => $active ? 1 : 0, 'exp' => time() + 10 * MINUTE_IN_SECONDS], true);
        return self::$sale_memo = $active;
    }

    public static function flush_sale_cache() {
        self::$sale_memo = null;
        self::$will_show = null;
        delete_option(self::SALE_CACHE);
        delete_transient('breo_cb_any_sale');   // left over from before 1.8.1
    }

    /* ------------------------------------------------------------- Sale bubble + CSS */

    /**
     * "Save ৳1,500" on a product's card (shop grid, homepage, "You may also like").
     * Breo's cards have no theme sale badge, so this shows for ANY live sale, not only
     * scheduled ones: it states a fact (the saving), it does not create urgency.
     * Printed by breo-bd-store through the breo_bd_card_badge filter.
     */
    public static function card_badge($html, $product = null) {
        $label = self::save_label($product);
        if ($label === '') return $html;
        return '<span class="breo-cb-save"><span class="breo-cb-save__dot" aria-hidden="true"></span>' . esc_html($label) . '</span>';
    }

    /** "Save ৳1,500", or '' when there is nothing honest to say. */
    private static function save_label($product) {
        $opts = self::get_options();
        if ($opts['smart_sale_enabled'] !== '1') return '';
        if (!$product || !is_a($product, 'WC_Product') || !$product->is_on_sale()) return '';
        if (!self::is_promotable($product)) return '';
        $saved = self::saving_for($product);
        if ($saved <= 0 || !function_exists('wc_price')) return '';
        $amount = html_entity_decode(wp_strip_all_tags(wc_price($saved)), ENT_QUOTES, 'UTF-8');
        $amount = trim(str_replace("\xC2\xA0", '', $amount));   // "৳ 1,500" -> "৳1,500"
        return (self::is_bn() ? 'সাশ্রয় ' : 'Save ') . $amount;
    }

    /**
     * The few pages the theme still draws (search results) use WooCommerce's sale flash.
     * Same tag there; on a product that cannot be bought, no sale badge at all.
     */
    public static function custom_smart_sale_bubble($html, $post, $product) {
        $opts = self::get_options();
        if ($opts['smart_sale_enabled'] !== '1') return $html;
        if ($product && is_a($product, 'WC_Product') && $product->is_on_sale() && !self::is_promotable($product)) {
            return '';
        }
        $label = self::save_label($product);
        if ($label === '') return $html;
        return '<span class="onsale breo-cb-save is-flash"><span class="breo-cb-save__dot" aria-hidden="true"></span>' . esc_html($label) . '</span>';
    }

    /** Breo's look for the bar, the product note and the card tag. Uses breo.css tokens, with fallbacks. */
    public static function front_css() {
        return <<<'CSS'
.breo-cb-bar[hidden],.breo-cb-top[hidden],.breo-cb-bar-empty{display:none!important}
.breo-cb-bar{position:relative;z-index:1001;background:var(--b-cream,#f7f2eb);color:var(--b-ink,#1c1c1c);font-family:var(--b-font,inherit);font-size:13.5px;line-height:1.45;letter-spacing:.005em;border-bottom:1px solid rgba(28,28,28,.07);-webkit-font-smoothing:antialiased}
.breo-cb-bar.is-sale-specific,.breo-cb-bar.is-sale-global{background:var(--b-warm,#f5e2cb)}
.breo-cb-bar__in{max-width:1240px;margin:0 auto;padding:9px 52px;text-align:center}
.breo-cb-bar.is-sale-specific .breo-cb-bar__in::before,.breo-cb-bar.is-sale-global .breo-cb-bar__in::before{content:"";display:inline-block;width:7px;height:7px;margin-right:9px;border-radius:50%;background:var(--accent,#e8692c);vertical-align:.08em}
.breo-cb-bar strong,.breo-cb-bar b{font-weight:650;color:inherit}
.breo-cb-bar a{color:inherit;font-weight:600;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:3px;white-space:nowrap}
.breo-cb-bar a::after{content:"\2009\2192";display:inline-block;text-decoration:none;transition:transform .2s ease}
.breo-cb-bar a:hover{text-decoration-thickness:2px}
.breo-cb-bar a:hover::after{transform:translateX(2px)}
.breo-cb-top{display:inline;max-width:100%}
.breo-cb-msg{min-width:0}
.breo-cb-cd{display:inline-block;margin:0 .15em;padding:1px 9px;border-radius:999px;background:var(--b-ink,#1c1c1c);color:#fff;font-size:.92em;font-weight:600;line-height:1.5;font-variant-numeric:tabular-nums;font-feature-settings:"tnum";white-space:nowrap;vertical-align:.04em}
.breo-cb-bar .breo-cb-x{all:unset;box-sizing:border-box;position:absolute;top:50%;right:12px;width:30px;height:30px;margin-top:-15px;display:grid;place-items:center;border-radius:50%;color:var(--b-muted,#6f6a63);font-size:19px;line-height:1;cursor:pointer;transition:background .15s ease,color .15s ease}
.breo-cb-bar .breo-cb-x:hover{background:rgba(28,28,28,.07);color:var(--b-ink,#1c1c1c)}
.breo-cb-bar .breo-cb-x:focus-visible{outline:2px solid var(--b-ink,#1c1c1c);outline-offset:1px}
html.breo-nav-open .breo-cb-bar{display:none}
body.breo-bd{--b-screen:calc(100svh - var(--b-hdr-h,60px) - var(--b-top,0px) - var(--breo-cb-h,0px))}
@media (max-width:700px){.breo-cb-bar{font-size:12.5px}.breo-cb-bar__in{padding:8px 44px 8px 16px;text-align:left}.breo-cb-bar .breo-cb-x{right:8px}}
.breo-cb-note{display:flex;align-items:flex-start;gap:12px;margin:-.25rem 0 1.25rem;padding:12px 16px 12px 12px;border-radius:14px;background:var(--b-cream,#f7f2eb);color:var(--b-text,#262626);font-family:var(--b-font,inherit);font-size:.93rem;line-height:1.55}
.breo-cb-note.is-sale{background:var(--b-warm,#f5e2cb)}
.breo-cb-note__ic{flex:none;display:grid;place-items:center;width:30px;height:30px;border-radius:50%;background:#fff;color:var(--accent,#e8692c)}
.breo-cb-note__ic svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}
.breo-cb-note__t{flex:1;min-width:0;padding-top:4px}
.breo-cb-note strong,.breo-cb-note b{font-weight:650;color:var(--b-ink,#1c1c1c)}
.breo-cb-note a{color:var(--b-ink,#1c1c1c);font-weight:600;text-decoration:underline;text-underline-offset:3px;white-space:nowrap}
.breo-ptile__img,.breo-pcard__img{position:relative}
.breo-cb-save{position:absolute;top:10px;left:10px;z-index:2;display:inline-flex;align-items:center;gap:6px;padding:5px 11px 5px 9px;border-radius:999px;background:var(--b-ink,#1c1c1c);color:#fff;font-family:var(--b-font,inherit);font-size:12px;font-weight:600;line-height:1.25;letter-spacing:.01em;white-space:nowrap;box-shadow:0 6px 16px rgba(28,28,28,.18);pointer-events:none}
.breo-cb-save.is-flash{min-width:0;min-height:0;margin:0;border:0}
.breo-cb-save__dot{width:6px;height:6px;border-radius:50%;background:var(--accent,#e8692c);animation:breoCbPulse 2.4s ease-out infinite}
@keyframes breoCbPulse{0%{box-shadow:0 0 0 0 rgba(232,105,44,.55)}100%{box-shadow:0 0 0 7px rgba(232,105,44,0)}}
@media (prefers-reduced-motion:reduce){.breo-cb-save__dot{animation:none}.breo-cb-bar a::after{transition:none}}
CSS;
    }

    /** In the <head>, so the bar, the note and the tags are styled from the first paint. */
    public static function render_custom_css() {
        if (is_admin()) return;
        $opts = self::get_options();
        if ($opts['enabled'] !== '1' && $opts['smart_sale_enabled'] !== '1') return;
        echo '<style id="breo-cb-css" data-no-optimize="1" data-no-minify="1">' . self::front_css() . '</style>' . "\n"; // phpcs:ignore
    }

    /* ------------------------------------------------------------- Shortcodes */

    /** Which branch produced the last top notice: sale_specific | sale_global | campaign | '' */
    private static $top_source = '';

    /** Counter giving each notice on the page its own id for the timer to find. */
    private static $top_seq = 0;

    public static function shortcode_top($atts = [], $content = null) {
        self::$top_source = '';
        $html = self::render_top_notice(false, 'auto');

        // PRE-RENDER: the campaign has not opened yet, but this page may well be
        // sitting in WP Rocket's cache when it does. Emit the message hidden so the
        // browser can reveal it exactly on time instead of waiting for a cache
        // rebuild. Only when nothing else claimed the bar.
        $prerender = false;
        if ($html === '' && self::$top_source === '') {
            $opts = self::get_options();
            $w    = self::window_ts();
            if ($opts['enabled'] === '1' && $w['start'] && time() < $w['start']) {
                $msg = self::pick($opts, 'message');
                if ($msg !== '') {
                    $html      = wp_kses_post($msg);
                    $prerender = true;
                    self::$top_source = 'campaign';
                }
            }
        }

        // When this renders nothing, nothing is emitted at all (and top_bar_html()
        // prints no bar).
        return self::wrap_top($html, $prerender);
    }


    /**
     * Wrap the campaign notice so the browser can flip it on the exact minute.
     *
     * WHY THIS EXISTS: the notice used to appear and disappear whenever WP Rocket
     * happened to rebuild the page, which could be hours late. The schedule is now
     * enforced in the browser from data attributes, so caching stops mattering for
     * the visible result. The cron purge (see purge_caches) still corrects the
     * cached HTML itself for no-JS visitors and crawlers.
     *
     * Sale-driven notices are returned untouched — those depend on product data,
     * not on a clock, and already have their own invalidation.
     */
    private static function wrap_top($html, $prerender = false) {
        if ($html === '') return '';
        if (self::$top_source !== 'campaign') return $html;

        $opts = self::get_options();
        $w    = self::window_ts();

        $dismissible = ($opts['allow_dismiss'] === '1');
        $timed       = ($w['start'] || $w['end']);

        // An open-ended campaign that also cannot be dismissed has nothing for the
        // browser to do, so it stays plain markup — no wrapper, no script.
        if (!$timed && !$dismissible) {
            return $html;
        }

        $out = '';
        $id  = 'breo-cb-' . (++self::$top_seq);

        // The dismissal is remembered against a signature of THIS campaign, so
        // editing the message or the dates makes it a new campaign and everyone
        // sees it again. Closing one offer must not silently mute the next.
        $sig = substr(md5($w['start'] . '|' . $w['end'] . '|' . $html), 0, 12);

        $close = '';
        if ($dismissible) {
            $close = '<button type="button" class="breo-cb-x" aria-label="'
                   . esc_attr(self::is_bn() ? 'বন্ধ করুন' : 'Dismiss this notice')
                   . '">&times;</button>';
        }

        $out .= sprintf(
            '<span id="%s" class="breo-cb-top" data-start="%d" data-end="%d" data-sig="%s" data-mute="%d"%s>'
            . '<span class="breo-cb-msg">%s</span>%s</span>',
            esc_attr($id),
            $w['start'],
            $w['end'],
            esc_attr($sig),
            $dismissible ? (int) $opts['dismiss_days'] : 0,
            $prerender ? ' hidden' : '',
            $html,
            $close
        );

        $out .= self::top_script($id);
        return $out;
    }

    /**
     * The inline timer. Deliberately synchronous and placed straight after the
     * element: it settles visibility during parse, before first paint, so an
     * out-of-window notice never flashes and the top bar never shifts the page
     * (layout shift at the very top of the document is the worst kind).
     */
    private static function top_script($id) {
        ob_start();
        ?>
<script data-no-optimize="1" data-no-minify="1" data-cfasync="false">
(function(){
  /* Looked up by id, never by walking back from this script tag: the widget's
     content passes through wpautop, which can slip a <p> or <br> in between and
     would silently break a sibling walk. */
  var el = document.getElementById(<?php echo wp_json_encode($id); ?>);
  /* The class test is also WP Rocket's marker: 'breo-cb-top' must appear INSIDE this script
     for rocket_delay_js_exclusions to match it. Without it the script was held back until the
     visitor's first tap or scroll, so the countdown stood still and a closed notice came back. */
  if(!el || (' ' + el.className + ' ').indexOf(' breo-cb-top ') < 0) return;

  var start = parseInt(el.getAttribute('data-start')||'0',10),
      end   = parseInt(el.getAttribute('data-end')||'0',10),
      sig   = el.getAttribute('data-sig')||'',
      mute  = parseInt(el.getAttribute('data-mute')||'0',10);

  /* ---- Dismissal ------------------------------------------------------
     Remembered against this campaign's signature, so closing one offer never
     mutes the next: change the message or the dates and it is a new key. */
  var MUTE_KEY = 'breoCbMute:' + sig;
  function isMuted(){
    if(!mute) return false;
    try{
      var until = parseInt(localStorage.getItem(MUTE_KEY)||'0',10);
      return until && Date.now() < until;
    }catch(e){ return false; }
  }
  function remember(){
    try{ localStorage.setItem(MUTE_KEY, String(Date.now() + mute*86400000)); }catch(e){}
  }

  /* ---- Countdown ------------------------------------------------------
     Mirrors countdown_text() in PHP. Driven from an absolute deadline, so a
     cached page still counts down correctly. */
  var BN = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
  function pad(n){ return n < 10 ? '0'+n : ''+n; }
  function bn(t){ return t.replace(/[0-9]/g, function(d){ return BN[+d]; }); }

  function countdownText(until, isBn){
    var left = Math.max(0, until - Math.floor(Date.now()/1000)),
        d    = Math.floor(left/86400),
        txt  = pad(Math.floor((left%86400)/3600)) + ':' +
               pad(Math.floor((left%3600)/60)) + ':' + pad(left%60);
    if(d > 0){ txt = d + (isBn ? ' দিন ' : 'd ') + txt; }
    return isBn ? bn(txt) : txt;
  }

  var clocks = el.querySelectorAll('.breo-cb-cd'), cdTimer;
  function tickClocks(){
    if(!clocks.length) return;
    var anyLeft = false;
    for(var i=0;i<clocks.length;i++){
      var until = parseInt(clocks[i].getAttribute('data-until')||'0',10);
      if(!until) continue;
      clocks[i].textContent = countdownText(until, clocks[i].getAttribute('data-lang') === 'bn');
      if(until > Math.floor(Date.now()/1000)) anyLeft = true;
    }
    clearTimeout(cdTimer);
    /* Stop ticking once every clock has run out — and when the tab is hidden,
       so a backgrounded tab is not woken every second for nothing. */
    if(anyLeft && !el.hidden && document.visibilityState === 'visible'){
      cdTimer = setTimeout(tickClocks, 1000);
    }
  }
  document.addEventListener('visibilitychange', function(){
    if(document.visibilityState === 'visible'){ tick(); }
  });

  /* ---- Breo's bar ------------------------------------------------------
     The notice lives inside #breo-cb-bar (top_bar_html). Bar and notice show and
     hide together, and the bar's height is handed to the layout (breoCbFit) so the
     full-screen first section shrinks with it. With the shortcode placed by hand
     there is no bar, and this does nothing. */
  var bar = el.closest ? el.closest('.breo-cb-bar') : null;
  function syncBar(){
    if(!bar) return;
    bar.hidden = el.hidden;
    if(window.breoCbFit){ window.breoCbFit(); }
  }

  var timer;
  function tick(){
    var now = Date.now()/1000;
    var inWindow = (!start || now >= start) && (!end || now < end);
    el.hidden = !inWindow || isMuted();
    syncBar();
    tickClocks();

    /* Re-check at the next boundary, so a tab left open across the start or end
       time updates itself without a reload. Only worth arming inside a day. */
    var next = 0;
    if(start && now < start)   next = start - now;
    else if(end && now < end)  next = end - now;
    clearTimeout(timer);
    if(next > 0 && next < 86400){
      timer = setTimeout(tick, next*1000 + 500);
    }
  }

  var x = el.querySelector('.breo-cb-x');
  if(x){
    /* isRocket: see the popup script. Without it WP Rocket parks this listener until
       its delayed scripts load, so the first tap on the x did nothing. */
    x.addEventListener('click', function(e){
      if(e && e.stopPropagation){ e.stopPropagation(); }
      remember();
      el.hidden = true;
      clearTimeout(cdTimer);
      syncBar();
    }, { isRocket: true });
  }

  tick();
})();
</script>
        <?php
        return ob_get_clean();
    }

    public static function shortcode_product($atts = [], $content = null) {
        return self::render_product_notice(false, 'auto');
    }

    /* ------------------------------------------------------------- Render logic */

    /** Replace {sale_end_date}; when there is no end date, drop that sentence / soften the wording (EN + BN aware). */
    private static function fill_sale_tags($msg, $saved_amt_html, $end_date_formatted, $used_bn, $end_ts = 0) {
        $msg = str_replace('{discount_amount}', $saved_amt_html, $msg);
        if ($end_date_formatted) {
            $msg = str_replace('{sale_end_date}', $end_date_formatted, $msg);
        } else {
            $msg = preg_replace('/[^.!?।]*(?:Ends on|Valid until|অফার শেষ)[^.!?।]*\{sale_end_date\}[^.!?।]*[.!?।]/iu', '', $msg);
            $msg = str_replace('{sale_end_date}', $used_bn ? 'শীঘ্রই' : 'soon', $msg);
        }
        return self::inject_countdown($msg, $end_ts, $used_bn);
    }

    /**
     * {countdown} -> a live, ticking "time left" element.
     *
     * The element carries the deadline as an absolute UTC timestamp and the browser
     * recomputes it, so a page sitting in WP Rocket's cache still shows the right
     * number. The server still renders a value so that visitors without JavaScript,
     * and crawlers, see something sensible rather than a blank.
     */
    private static function inject_countdown($msg, $end_ts, $used_bn = false) {
        if (strpos($msg, '{countdown}') === false) {
            return $msg;
        }

        // No deadline to count to: drop the whole "ends in …" clause rather than
        // leaving a dangling sentence, the same way {sale_end_date} does.
        if (!$end_ts || $end_ts <= time()) {
            $msg = preg_replace('/[^.!?।]*(?:Ends in|Only|Hurry|শেষ হতে|বাকি আছে)[^.!?।]*\{countdown\}[^.!?।]*[.!?।]/iu', '', $msg);
            return str_replace('{countdown}', '', $msg);
        }

        $el = '<span class="breo-cb-cd" data-until="' . (int) $end_ts . '" data-lang="' . ($used_bn ? 'bn' : 'en') . '">'
            . esc_html(self::countdown_text($end_ts, $used_bn))
            . '</span>';

        return str_replace('{countdown}', $el, $msg);
    }

    /**
     * "2d 04:11:09", or Bangla "২ দিন ০৪:১১:০৯".
     * The JavaScript in top_script() reproduces this exactly — keep them in step.
     */
    private static function countdown_text($end_ts, $bn = false) {
        $left = max(0, (int) $end_ts - time());
        $d    = (int) floor($left / DAY_IN_SECONDS);
        $clock = sprintf(
            '%02d:%02d:%02d',
            (int) floor(($left % DAY_IN_SECONDS) / HOUR_IN_SECONDS),
            (int) floor(($left % HOUR_IN_SECONDS) / MINUTE_IN_SECONDS),
            (int) ($left % MINUTE_IN_SECONDS)
        );

        $txt = $d > 0 ? $d . ($bn ? ' দিন ' : 'd ') . $clock : $clock;
        return $bn ? self::bn_digits($txt) : $txt;
    }

    private static function render_top_notice($force = false, $preview_type = 'auto') {
        $opts = self::get_options();
        $product = self::current_product();

        $show_sale_specific = false;
        $show_sale_global = false;
        $show_global = false;
        $saved_amt_html = '';
        $end_date_formatted = '';
        $end_ts = 0;

        if ($force) {
            if ($preview_type === 'sale') {
                $end_ts = time() + 3 * DAY_IN_SECONDS;
                $show_sale_specific = ($opts['smart_sale_enabled'] === '1');
                $saved_amt_html = function_exists('wc_price') ? wc_price(2500) : '৳2,500';
                $end_date_formatted = wp_date('j M Y', $end_ts);
            } elseif ($preview_type === 'global_sale') {
                $show_sale_global = ($opts['smart_sale_enabled'] === '1');
            } else {
                $show_global = ($opts['enabled'] === '1');
            }
        } else {
            // Context Aware Checks: Is this a product page AND is the product on a scheduled sale?
            if ($opts['smart_sale_enabled'] === '1' && function_exists('is_product') && is_product() && self::is_product_on_scheduled_sale($product)) {
                $show_sale_specific = true;

                $saved = self::saving_for($product);
                $saved_amt_html = wc_price($saved);

                $end_ts = 0;
                if ($product->get_date_on_sale_to()) {
                    $end_ts = $product->get_date_on_sale_to()->getTimestamp();
                } elseif ($product->is_type('variable')) {
                    foreach ($product->get_children() as $variation_id) {
                        $variation = wc_get_product($variation_id);
                        if ($variation && $variation->is_on_sale() && $variation->get_date_on_sale_to()) {
                            $end_ts = $variation->get_date_on_sale_to()->getTimestamp();
                            break;
                        }
                    }
                }
                $end_date_formatted = $end_ts ? wp_date('j M Y', $end_ts) : '';

            } else {
                /*
                 * Neither is page-specific, so this is the real decision: a campaign
                 * you deliberately scheduled versus the automatic "some product is on
                 * sale" magnet.
                 *
                 * Default is campaign-first. Previously the magnet won, which meant a
                 * single discounted accessory silently replaced a site-wide campaign
                 * on every page — the deliberate message losing to the automatic one.
                 * The magnet is a fallback that fills the bar when you have nothing
                 * else to say, not an override.
                 *
                 * Either side is skipped when its message box is empty, so an unfilled
                 * field never blanks the bar while the other option had something.
                 */
                $campaign_ok = self::is_active()
                    && trim((string) self::pick($opts, 'message')) !== '';

                $magnet_ok = $opts['smart_sale_enabled'] === '1'
                    && self::any_scheduled_sale_active()
                    && trim((string) self::pick($opts, 'smart_sale_global_top_message')) !== '';

                if ($opts['notice_priority'] === 'sale') {
                    if ($magnet_ok)        { $show_sale_global = true; }
                    elseif ($campaign_ok)  { $show_global = true; }
                } else {
                    if ($campaign_ok)      { $show_global = true; }
                    elseif ($magnet_ok)    { $show_sale_global = true; }
                }
            }
        }

        if (!$show_sale_specific && !$show_sale_global && !$show_global) {
            return $force ? '<em>Notice is disabled or inactive.</em>' : '';
        }

        if ($show_sale_specific) {
            $used_bn = false;
            $msg = $force ? trim((string)$opts['smart_sale_top_message']) : self::pick($opts, 'smart_sale_top_message', $used_bn);
            if (empty($msg)) return $force ? '<em>No Smart Sale Top Bar message set.</em>' : '';
            $msg = self::fill_sale_tags($msg, $saved_amt_html, $end_date_formatted, $used_bn, $end_ts);
            if (trim(wp_strip_all_tags($msg)) === '') return '';
            self::$top_source = 'sale_specific';
            return wp_kses_post($msg);

        } elseif ($show_sale_global) {
            $msg = $force ? trim((string)$opts['smart_sale_global_top_message']) : self::pick($opts, 'smart_sale_global_top_message');
            if (empty($msg)) return $force ? '<em>No Global Sale Alert message set.</em>' : '';
            self::$top_source = 'sale_global';
            return wp_kses_post($msg);

        } elseif ($show_global) {
            $used_bn = false;
            $msg = $force ? trim((string)$opts['message']) : self::pick($opts, 'message', $used_bn);
            if (empty($msg)) return $force ? '<em>No message set.</em>' : '';
            self::$top_source = 'campaign';
            $w = self::window_ts();
            $msg = self::inject_countdown(wp_kses_post($msg), $force ? time() + 2 * DAY_IN_SECONDS : $w['end'], $used_bn);
            // A message that was only a countdown sentence is empty once the sentence goes.
            if (trim(wp_strip_all_tags($msg)) === '') { self::$top_source = ''; return ''; }
            return $msg;
        }

        return '';
    }

    private static function render_product_notice($force = false, $preview_type = 'auto') {
        $opts = self::get_options();
        $product = self::current_product();

        $show_sale = false;
        $show_global = false;
        $saved_amt_html = '';
        $end_date_formatted = '';
        $end_ts = 0;

        if ($force) {
            if ($preview_type === 'sale') {
                $end_ts = time() + 3 * DAY_IN_SECONDS;
                $show_sale = ($opts['smart_sale_enabled'] === '1');
                $saved_amt_html = function_exists('wc_price') ? wc_price(2500) : '৳2,500';
                $end_date_formatted = wp_date('j M Y', $end_ts);
            } else {
                $show_global = ($opts['enabled'] === '1');
            }
        } else {
            // Never show a discount/campaign notice on a product the customer can't buy.
            if (function_exists('is_product') && is_product() && $product && is_a($product, 'WC_Product') && !self::is_promotable($product)) {
                return '';
            }

            if ($opts['smart_sale_enabled'] === '1' && self::is_product_on_scheduled_sale($product)) {
                $show_sale = true;

                $saved = self::saving_for($product);
                $saved_amt_html = wc_price($saved);

                $end_ts = 0;
                if ($product->get_date_on_sale_to()) {
                    $end_ts = $product->get_date_on_sale_to()->getTimestamp();
                } elseif ($product->is_type('variable')) {
                    foreach ($product->get_children() as $variation_id) {
                        $variation = wc_get_product($variation_id);
                        if ($variation && $variation->is_on_sale() && $variation->get_date_on_sale_to()) {
                            $end_ts = $variation->get_date_on_sale_to()->getTimestamp();
                            break;
                        }
                    }
                }
                $end_date_formatted = $end_ts ? wp_date('j M Y', $end_ts) : '';

            } elseif (self::is_active()) {
                $show_global = true;
            }
        }

        if (!$show_sale && !$show_global) {
            return $force ? '<em>Notice is disabled or inactive.</em>' : '';
        }

        $message = '';

        if ($show_sale) {
            $used_bn = false;
            $msg = $force ? trim((string)$opts['smart_sale_message']) : self::pick($opts, 'smart_sale_message', $used_bn);
            if (empty($msg)) return $force ? '<em>No Smart Sale message set.</em>' : '';

            $message = self::fill_sale_tags($msg, $saved_amt_html, $end_date_formatted, $used_bn, $end_ts);

        } elseif ($show_global) {
            $used_bn = false;
            $message = $force ? trim((string)$opts['product_message']) : self::pick($opts, 'product_message', $used_bn);
            if (empty($message)) return $force ? '<em>No global product message set.</em>' : '';

            // {countdown} works here too, counting to the campaign's own end date —
            // otherwise a template using the tag would print it raw on product pages.
            $w       = self::window_ts();
            $message = self::inject_countdown($message, $force ? time() + 2 * DAY_IN_SECONDS : $w['end'], $used_bn);

        }

        if (trim(wp_strip_all_tags($message)) === '') {
            return $force ? '<em>Nothing left to show once the countdown is removed.</em>' : '';
        }

        // Breo's note: a soft card under the price, a small icon in the product's accent colour.
        $svg  = ($show_sale)
            ? '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.4"/></svg>'
            : '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/></svg>';
        $html = '<div class="breo-cb-note ' . ($show_sale ? 'is-sale' : 'is-campaign') . '">'
              . '<span class="breo-cb-note__ic">' . $svg . '</span>'
              . '<div class="breo-cb-note__t">' . do_shortcode(wp_kses_post($message)) . '</div>'
              . '</div>';

        return $html;
    }
}

/* =====================================================================================
 * CAMPAIGN POPUP BANNER (1.10.0)
 *
 * A banner that opens over the page while the global campaign is live. It shares the
 * campaign's switch and its start/end time (window_ts()), so there is one schedule to
 * manage, not two.
 *
 * Every "should it show?" decision that depends on the VISITOR is made in the browser,
 * never on the server: WP Rocket serves one cached copy of each page to everybody, so a
 * server-side "this person already saw it" would be baked into the cache for the next
 * visitor. The server only decides things that are the same for everyone on a URL (is
 * this the checkout, is this the Bangla page, is the popup switched on).
 *
 * The browser then behaves like the popups on the big shops:
 *   - waits: N seconds, or X% scrolled, or the mouse heading for the tabs (computers)
 *   - never interrupts: not while typing, not over another open window (cart drawer,
 *     image zoom, language prompt, Google sign-in), not in a background tab, and not
 *     before the image has fully loaded, so it never appears half-drawn
 *   - never nags: once per visit; N days of quiet after a close; never again for this
 *     campaign once they tap it, copy the code or place an order
 *   - never on cart / checkout / account / order pages, nor on the page it links to
 * ===================================================================================== */
class Breo_CB_Popup {
    const STATS       = 'breo_cb_popup_stats';
    const PREVIEW_ARG = 'breo_cb_popup_preview';
    const BP          = 800;   // phones + small tablets below this (Breo's layout switches here)

    private static $printed = false;

    public static function init() {
        add_action('wp_footer', [__CLASS__, 'render'], 50);
        add_action('wp_ajax_breo_cb_pop_stat', [__CLASS__, 'ajax_stat']);
        add_action('wp_ajax_nopriv_breo_cb_pop_stat', [__CLASS__, 'ajax_stat']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'admin_assets']);
    }

    public static function defaults() {
        return [
            'popup_enabled'    => '0',   // off until an image is chosen and it is switched on
            'popup_image'      => 0,
            'popup_image_m'    => 0,     // optional taller artwork for phones
            'popup_image_bn'   => 0,
            'popup_image_m_bn' => 0,
            'popup_link'       => '',
            'popup_code'       => '',
            'popup_button'     => 'Shop now',
            'popup_button_bn'  => 'এখনই কিনুন',
            'popup_countdown'  => '1',
            'popup_width'      => '560',
            'popup_delay'      => '8',
            'popup_scroll'     => '40',
            'popup_exit'       => '1',
            'popup_pageview'   => '1',
            'popup_snooze'     => '3',
            'popup_devices'    => 'all', // all | desktop | mobile
            'popup_exclude'    => '',
        ];
    }

    /* ------------------------------------------------------------------ settings */

    /** Called from Breo_Campaign_Notice_Bar::sanitize_options(). Absent = leave alone. */
    public static function sanitize($input, $out) {
        foreach (['popup_image', 'popup_image_m', 'popup_image_bn', 'popup_image_m_bn'] as $k) {
            if (isset($input[$k])) {
                $id = absint($input[$k]);
                $out[$k] = ($id && wp_attachment_is_image($id)) ? $id : 0;
            }
        }
        if (isset($input['popup_link'])) {
            $out['popup_link'] = self::clean_link($input['popup_link']);
        }
        if (isset($input['popup_code'])) {
            // Coupon codes have no spaces; a stray one would make the copied code fail.
            $out['popup_code'] = substr(preg_replace('/\s+/', '', sanitize_text_field($input['popup_code'])), 0, 40);
        }
        foreach (['popup_button', 'popup_button_bn'] as $k) {
            if (isset($input[$k])) {
                $out[$k] = self::cut(sanitize_text_field($input[$k]), 60);
            }
        }
        $ints = [
            'popup_width'    => [320, 900],
            'popup_delay'    => [0, 300],
            'popup_scroll'   => [0, 100],
            'popup_pageview' => [1, 5],
            'popup_snooze'   => [1, 90],
        ];
        foreach ($ints as $k => $range) {
            if (isset($input[$k])) {
                $out[$k] = (string) max($range[0], min($range[1], intval($input[$k])));
            }
        }
        if (isset($input['popup_devices'])) {
            $out['popup_devices'] = in_array($input['popup_devices'], ['all', 'desktop', 'mobile'], true) ? $input['popup_devices'] : 'all';
        }
        if (isset($input['popup_exclude'])) {
            $lines = [];
            foreach (preg_split('/\r\n|\r|\n/', (string) $input['popup_exclude']) as $line) {
                $line = trim(sanitize_text_field($line));
                if ($line === '') continue;
                // A pasted full address becomes its path, which is what gets matched.
                if (strpos($line, '://') !== false) {
                    $p = wp_parse_url($line, PHP_URL_PATH);
                    $line = is_string($p) && $p !== '' ? $p : '';
                }
                if ($line !== '') $lines[] = $line;
            }
            $out['popup_exclude'] = implode("\n", array_slice(array_unique($lines), 0, 30));
        }
        return $out;
    }

    private static function cut($s, $n) {
        return function_exists('mb_substr') ? mb_substr($s, 0, $n) : substr($s, 0, $n);
    }

    /** A path on this site ("/shop/") stays relative; anything else must be http(s). */
    private static function clean_link($v) {
        $v = trim((string) $v);
        if ($v === '') return '';
        if ($v[0] === '/' && (!isset($v[1]) || $v[1] !== '/')) {
            $clean = esc_url_raw(home_url($v));
            return $clean !== '' ? wp_make_link_relative($clean) : '';
        }
        return esc_url_raw($v, ['http', 'https']);
    }

    /**
     * Identity of THIS campaign's popup. Closing or using one campaign must never
     * silence the next, so any change to the dates, artwork, link or code is a new
     * signature — and everyone sees the new one.
     */
    public static function signature($opts) {
        $w = Breo_Campaign_Notice_Bar::window_ts();
        return substr(md5(implode('|', [
            $w['start'], $w['end'],
            (int) $opts['popup_image'], (int) $opts['popup_image_m'],
            (int) $opts['popup_image_bn'], (int) $opts['popup_image_m_bn'],
            (string) $opts['popup_link'], (string) $opts['popup_code'],
        ])), 0, 12);
    }

    /* ------------------------------------------------------------------ server-side gate */

    public static function is_preview() {
        return isset($_GET[self::PREVIEW_ARG]) && current_user_can('manage_options');
    }

    /** Pages where a popup would get in the way. Same answer for every visitor on the URL. */
    public static function excluded_here($opts) {
        if (function_exists('is_cart') && (is_cart() || is_checkout() || is_account_page())) return true;
        if (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url()) return true;
        if (is_feed() || is_embed() || is_customize_preview()) return true;
        // Page builders' editing canvases.
        if (isset($_GET['uxb_iframe']) || isset($_GET['elementor-preview'])) return true;

        $path = strtolower((string) wp_parse_url(isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH));
        foreach (preg_split('/\n/', (string) $opts['popup_exclude']) as $frag) {
            $frag = strtolower(trim($frag));
            if ($frag !== '' && strpos($path, $frag) !== false) return true;
        }
        return false;
    }

    /**
     * The artwork for this visitor's language and screen. Language beats device: on
     * the Bangla site a Bangla main image is a better phone fallback than an English
     * phone image.
     */
    private static function image_for($opts, $bn, $phone) {
        if ($phone) {
            $order = $bn ? ['popup_image_m_bn', 'popup_image_bn', 'popup_image_m', 'popup_image'] : ['popup_image_m', 'popup_image'];
        } else {
            $order = $bn ? ['popup_image_bn', 'popup_image'] : ['popup_image'];
        }
        foreach ($order as $k) {
            $id = (int) $opts[$k];
            if ($id && wp_attachment_is_image($id)) return $id;
        }
        return 0;
    }

    /* ------------------------------------------------------------------ front end */

    public static function render() {
        if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) return;
        if (self::$printed) return;
        self::$printed = true;

        // An order just went through: never offer this campaign to them again.
        if (function_exists('is_order_received_page') && is_order_received_page()) {
            self::mark_converted();
            return;
        }

        $preview = self::is_preview();
        $opts    = Breo_Campaign_Notice_Bar::get_options();
        $w       = Breo_Campaign_Notice_Bar::window_ts();

        if (!$preview) {
            if ($opts['popup_enabled'] !== '1' || $opts['enabled'] !== '1') return;
            // Ended: print nothing. Not yet started: print it, and the browser opens it
            // only once the start time has passed — the page may sit in WP Rocket's cache
            // across that moment.
            if ($w['end'] && time() >= $w['end']) return;
            if (self::excluded_here($opts)) return;
        }

        $bn  = Breo_Campaign_Notice_Bar::is_bn();
        $id  = self::image_for($opts, $bn, false);
        $idm = self::image_for($opts, $bn, true);
        if (!$id) return;

        echo self::style();
        echo self::markup($opts, $w, $bn, $id, $idm, $preview);
        echo self::script();
    }

    private static function mark_converted() {
        $opts = Breo_Campaign_Notice_Bar::get_options();
        if ($opts['popup_enabled'] !== '1' || $opts['enabled'] !== '1') return;
        echo '<script data-no-optimize="1" data-no-minify="1" data-cfasync="false">/* breo-cb-pop */'
           . 'try{localStorage.setItem(' . wp_json_encode('breoCbPopDone:' . self::signature($opts)) . ',"1");}catch(e){}</script>' . "\n";
    }

    private static function strings($bn) {
        return $bn ? [
            'label'    => 'বিশেষ অফার',
            'close'    => 'বন্ধ করুন',
            'ends'     => 'অফার শেষ হতে বাকি',
            'codeL'    => 'আপনার কোড',
            'copy'     => 'কপি',
            'copied'   => 'কপি হয়েছে',
            'hint'     => 'চেকআউটে এই কোডটি ব্যবহার করুন',
            'hintDone' => 'কপি হয়েছে — চেকআউটে পেস্ট করুন',
            'copyFail' => 'কোডটি কপি করতে চেপে ধরুন',
            'preview'  => 'প্রিভিউ — শুধু আপনি দেখছেন',
        ] : [
            'label'    => 'Special offer',
            'close'    => 'Close',
            'ends'     => 'Offer ends in',
            'codeL'    => 'Your code',
            'copy'     => 'Copy',
            'copied'   => 'Copied',
            'hint'     => 'Use this code at checkout',
            'hintDone' => 'Copied — paste it at checkout',
            'copyFail' => 'Press and hold the code to copy it',
            'preview'  => 'Preview — only you can see this',
        ];
    }

    /** width / height of an attachment, for fitting the card to short screens. */
    private static function ratio($id) {
        $src = wp_get_attachment_image_src($id, 'full');
        return ($src && $src[1] > 0 && $src[2] > 0) ? round($src[1] / $src[2], 4) : 0;
    }

    private static function markup($opts, $w, $bn, $id, $idm, $preview) {
        $t      = self::strings($bn);
        $sig    = self::signature($opts);
        $width  = (int) $opts['popup_width'];
        $link   = (string) $opts['popup_link'];
        $code   = (string) $opts['popup_code'];
        $button = trim((string) ($bn && trim((string) $opts['popup_button_bn']) !== '' ? $opts['popup_button_bn'] : $opts['popup_button']));
        $cd     = $opts['popup_countdown'] === '1' && $w['end'] && $w['end'] > time();

        $cfg = [
            'start'   => (int) $w['start'],
            'end'     => (int) $w['end'],
            'sig'     => $sig,
            'delay'   => (int) $opts['popup_delay'],
            'scroll'  => (int) $opts['popup_scroll'],
            'exit'    => $opts['popup_exit'] === '1' ? 1 : 0,
            'pv'      => (int) $opts['popup_pageview'],
            'snooze'  => (int) $opts['popup_snooze'],
            'dev'     => $opts['popup_devices'],
            'bp'      => self::BP,
            'w'       => $width,
            'ar'      => self::ratio($id),
            'arM'     => self::ratio($idm),
            'link'    => $link,
            'bn'      => $bn ? 1 : 0,
            'preview' => $preview ? 1 : 0,
            'ajax'    => admin_url('admin-ajax.php'),
            't'       => ['copy' => $t['copy'], 'copied' => $t['copied'], 'hint' => $t['hint'], 'hintDone' => $t['hintDone'], 'copyFail' => $t['copyFail']],
        ];

        // ---- the picture: real URLs held back in data-* until the browser decides to load
        $src    = wp_get_attachment_image_src($id, 'full');
        $srcset = (string) wp_get_attachment_image_srcset($id, 'full');
        $alt    = trim((string) get_post_meta($id, '_wp_attachment_image_alt', true));
        if ($alt === '') { $alt = $t['label']; }

        $pic = '<picture>';
        if ($idm && $idm !== $id) {
            $m    = wp_get_attachment_image_src($idm, 'full');
            $mset = (string) wp_get_attachment_image_srcset($idm, 'full');
            $pic .= '<source media="(max-width: ' . self::BP . 'px)" data-srcset="' . esc_attr($mset !== '' ? $mset : $m[0]) . '" sizes="100vw"'
                  . ' width="' . (int) $m[1] . '" height="' . (int) $m[2] . '">';
        }
        $pic .= '<img class="breo-pop__img skip-lazy no-lazyload" data-no-lazy="1" decoding="async" alt="' . esc_attr($alt) . '"'
              . ' width="' . (int) $src[1] . '" height="' . (int) $src[2] . '"'
              . ' data-src="' . esc_url($src[0]) . '"'
              . ($srcset !== '' ? ' data-srcset="' . esc_attr($srcset) . '" data-sizes="(max-width: ' . self::BP . 'px) 100vw, ' . $width . 'px"' : '')
              . '></picture>';

        $media = $link !== ''
            ? '<a class="breo-pop__media" href="' . esc_url($link) . '" data-breo-pop-go>' . $pic . '</a>'
            : '<div class="breo-pop__media">' . $pic . '</div>';

        // ---- the strip under the banner
        $foot = '';
        if ($cd) {
            $foot .= '<div class="breo-pop__cd"><span class="breo-pop__dot" aria-hidden="true"></span>'
                   . esc_html($t['ends']) . ' <b>&nbsp;</b></div>';
        }
        if ($code !== '') {
            $foot .= '<div class="breo-pop__code">'
                   . '<span class="breo-pop__code-txt"><span class="breo-pop__code-l">' . esc_html($t['codeL']) . '</span>'
                   . '<span class="breo-pop__code-v">' . esc_html($code) . '</span></span>'
                   . '<button type="button" class="breo-pop__copy" data-code="' . esc_attr($code) . '">'
                   . '<svg class="breo-pop__ic-copy" viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2.5"/><path d="M5 15V6.5A2.5 2.5 0 0 1 7.5 4H15"/></svg>'
                   . '<svg class="breo-pop__ic-ok" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>'
                   . '<span class="breo-pop__copy-t">' . esc_html($t['copy']) . '</span></button>'
                   . '</div>'
                   . '<p class="breo-pop__hint" aria-live="polite">' . esc_html($t['hint']) . '</p>';
        }
        if ($link !== '' && $button !== '') {
            $foot .= '<a class="breo-pop__cta" href="' . esc_url($link) . '" data-breo-pop-go>' . esc_html($button)
                   . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>';
        }

        $html  = '<div id="breo-cb-pop" class="breo-pop' . ($foot === '' ? ' breo-pop--bare' : '') . '" hidden'
               . ' data-cfg="' . esc_attr(wp_json_encode($cfg)) . '" style="--breo-pop-w:' . $width . 'px">';
        $html .= '<div class="breo-pop__bg" data-breo-pop-close></div>';
        $html .= '<div class="breo-pop__card" role="dialog" aria-modal="true" aria-label="' . esc_attr($t['label']) . '" tabindex="-1">';
        $html .= '<span class="breo-pop__grab" aria-hidden="true"></span>';
        if ($preview) {
            $html .= '<span class="breo-pop__tag">' . esc_html($t['preview']) . '</span>';
        }
        $html .= '<button type="button" class="breo-pop__x" data-breo-pop-close aria-label="' . esc_attr($t['close']) . '">'
               . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>';
        $html .= $media;
        if ($foot !== '') {
            $html .= '<div class="breo-pop__foot">' . $foot . '</div>';
        }
        $html .= '</div></div>' . "\n";
        return $html;
    }

    private static function style() {
        return <<<'CSS'
<style id="breo-cb-pop-css" data-no-optimize="1" data-no-minify="1">
.breo-pop[hidden]{display:none!important}
.breo-pop{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:24px;-webkit-tap-highlight-color:transparent;font-family:var(--b-font,inherit);color:var(--b-ink,#1c1c1c);-webkit-font-smoothing:antialiased}
.breo-pop *{box-sizing:border-box}
.breo-pop__bg{position:absolute;inset:0;background:rgba(20,18,16,.58);-webkit-backdrop-filter:blur(6px);backdrop-filter:blur(6px);opacity:0;transition:opacity .35s ease}
.breo-pop__card{position:relative;width:100%;max-width:var(--breo-pop-w,560px);max-height:calc(100vh - 48px);max-height:calc(100dvh - 48px);overflow:auto;overscroll-behavior:contain;background:#fff;border-radius:24px;box-shadow:0 40px 90px -30px rgba(20,18,16,.55);opacity:0;transform:translateY(16px) scale(.97);transition:transform .45s cubic-bezier(.2,.9,.3,1),opacity .28s ease;outline:none;scrollbar-width:none}
.breo-pop__card::-webkit-scrollbar{display:none}
.breo-pop.is-open .breo-pop__bg{opacity:1}
.breo-pop.is-open .breo-pop__card{opacity:1;transform:none}
.breo-pop__media{display:block;margin:0 auto;line-height:0;border-radius:24px 24px 0 0;overflow:hidden;background:var(--b-cream,#f7f2eb)}
.breo-pop--bare .breo-pop__media{border-radius:24px}
.breo-pop__media img{display:block;width:100%;height:auto;max-width:100%;margin:0}
a.breo-pop__media img{transition:transform .6s cubic-bezier(.2,.8,.2,1)}
a.breo-pop__media:hover img{transform:scale(1.015)}
.breo-pop .breo-pop__x{position:absolute;top:14px;right:14px;z-index:3;width:38px;height:38px;min-height:0;margin:0;padding:0;border:0;border-radius:50%;background:rgba(255,255,255,.92);color:var(--b-ink,#1c1c1c);display:flex;align-items:center;justify-content:center;cursor:pointer;box-shadow:0 4px 14px rgba(20,18,16,.22);transition:transform .2s ease,background .15s ease;line-height:1;text-transform:none;letter-spacing:0}
.breo-pop .breo-pop__x:hover{background:#fff;transform:rotate(90deg)}
.breo-pop__x svg{width:15px;height:15px;fill:none;stroke:currentColor;stroke-width:2.4;stroke-linecap:round}
.breo-pop__foot{display:flex;flex-direction:column;gap:12px;padding:20px 22px 22px;line-height:1.4}
.breo-pop__cd{align-self:center;display:inline-flex;align-items:center;gap:7px;padding:6px 14px 6px 12px;border-radius:999px;background:var(--b-cream,#f7f2eb);color:var(--b-muted,#6f6a63);font-size:13px;font-weight:500}
.breo-pop__cd b{font-variant-numeric:tabular-nums;font-feature-settings:"tnum";color:var(--b-ink,#1c1c1c);font-weight:650;letter-spacing:.02em}
.breo-pop__dot{width:7px;height:7px;border-radius:50%;background:var(--accent,#e8692c);animation:breoPopPulse 2s ease-out infinite;margin-right:2px}
@keyframes breoPopPulse{0%{box-shadow:0 0 0 0 rgba(232,105,44,.5)}100%{box-shadow:0 0 0 8px rgba(232,105,44,0)}}
.breo-pop__code{display:flex;align-items:center;gap:12px;padding:8px 8px 8px 18px;border:1.5px dashed #d8cfc3;border-radius:16px;background:var(--b-cream,#f7f2eb)}
.breo-pop__code-txt{display:flex;flex-direction:column;min-width:0;flex:1}
.breo-pop__code-l{font-size:11px;font-weight:600;letter-spacing:.09em;text-transform:uppercase;color:var(--b-muted,#6f6a63);line-height:1.3}
.breo-pop__code-v{font-size:21px;font-weight:650;letter-spacing:.08em;color:var(--b-ink,#1c1c1c);line-height:1.25;overflow-wrap:anywhere;-webkit-user-select:all;user-select:all}
.breo-pop .breo-pop__copy{flex:0 0 auto;display:inline-flex;align-items:center;gap:7px;min-height:44px;margin:0;padding:0 18px;border:0;border-radius:999px;background:#fff;color:var(--b-ink,#1c1c1c);font-family:inherit;font-size:14px;font-weight:600;line-height:1;letter-spacing:0;text-transform:none;cursor:pointer;box-shadow:inset 0 0 0 1px rgba(28,28,28,.14);transition:background .15s ease,box-shadow .15s ease,transform .1s ease}
.breo-pop .breo-pop__copy:hover{box-shadow:inset 0 0 0 1px var(--b-ink,#1c1c1c)}
.breo-pop .breo-pop__copy:active{transform:scale(.96)}
.breo-pop__copy svg{width:17px;height:17px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.breo-pop.is-copied .breo-pop__copy{background:var(--b-ink,#1c1c1c);color:#fff;box-shadow:none}
.breo-pop__ic-ok,.breo-pop.is-copied .breo-pop__ic-copy{display:none}
.breo-pop.is-copied .breo-pop__ic-ok{display:block;stroke-width:2.6}
.breo-pop__hint{margin:-4px 0 0;padding:0;text-align:center;font-size:12.5px;color:var(--b-muted,#6f6a63)}
.breo-pop.is-copied .breo-pop__hint{color:var(--b-ink,#1c1c1c);font-weight:600}
.breo-pop .breo-pop__cta{display:flex;align-items:center;justify-content:center;gap:8px;min-height:52px;margin:0;padding:0 24px;border-radius:999px;background:var(--b-ink,#1c1c1c);color:#fff;font-size:15.5px;font-weight:600;letter-spacing:.01em;text-decoration:none;transition:transform .15s ease,background .15s ease}
.breo-pop .breo-pop__cta:hover{color:#fff;background:#000;transform:translateY(-1px)}
.breo-pop__cta svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round;transition:transform .15s ease}
.breo-pop__cta:hover svg{transform:translateX(3px)}
.breo-pop a:focus-visible,.breo-pop button:focus-visible{outline:2px solid var(--b-ink,#1c1c1c);outline-offset:3px}
.breo-pop__tag{position:absolute;top:16px;left:16px;z-index:3;padding:5px 11px;border-radius:999px;background:var(--b-ink,#1c1c1c);color:#fff;font-size:11.5px;font-weight:600;letter-spacing:.02em;pointer-events:none}
.breo-pop__grab{display:none}
html.breo-pop-lock{overflow:hidden!important;scrollbar-gutter:stable;overscroll-behavior:none}
@media (max-width:800px){
.breo-pop{align-items:flex-end;padding:0}
.breo-pop__card{max-width:100%!important;border-radius:24px 24px 0 0;max-height:calc(100vh - 12px);max-height:calc(100dvh - 12px);opacity:1;transform:translateY(105%);transition:transform .45s cubic-bezier(.2,.9,.25,1);padding-bottom:env(safe-area-inset-bottom)}
.breo-pop__media,.breo-pop--bare .breo-pop__media{border-radius:24px 24px 0 0}
.breo-pop__grab{display:block;position:absolute;top:9px;left:50%;z-index:3;width:40px;height:5px;margin-left:-20px;border-radius:3px;background:rgba(255,255,255,.92);box-shadow:0 1px 5px rgba(0,0,0,.25)}
.breo-pop .breo-pop__x{top:16px;right:12px}
.breo-pop__foot{padding:16px 16px 18px}
}
@media (prefers-reduced-motion:reduce){.breo-pop__bg,.breo-pop__card,.breo-pop__media img,.breo-pop__x{transition:none!important}.breo-pop__dot{animation:none}}
</style>
CSS;
    }

    private static function script() {
        return <<<'JS'
<script data-no-optimize="1" data-no-minify="1" data-cfasync="false">
(function(){
  /* breo-cb-pop: everything here decides for THIS visitor, in their browser. The page
     itself is the same cached copy for everyone. */
  var root = document.getElementById('breo-cb-pop');
  if(!root || root.getAttribute('data-ready')) return;
  root.setAttribute('data-ready', '1');
  var C;
  try{ C = JSON.parse(root.getAttribute('data-cfg') || '{}'); }catch(e){ return; }
  var T = C.t || {};
  /* fixed positioning must not be trapped inside a transformed theme wrapper */
  if(root.parentNode !== document.body && document.body){ document.body.appendChild(root); }

  var card  = root.querySelector('.breo-pop__card'),
      media = root.querySelector('.breo-pop__media'),
      foot  = root.querySelector('.breo-pop__foot'),
      img   = root.querySelector('.breo-pop__img');
  function NOW(){ return Date.now(); }
  var t0 = NOW();

  /* WP Rocket's "Delay JavaScript execution" REPLACES addEventListener: until its
     delayed scripts have loaded (which waits for the visitor's first tap or key), any
     listener for a click, key, touch or mouse event is parked instead of attached.
     The popup's close button, Esc, Copy, swipe and exit intent then did nothing until
     a second later — longer on a slow phone. Rocket attaches a listener at once when
     its options carry isRocket:true; browsers ignore the unknown key, so this is
     harmless anywhere else. */
  function on(el, type, fn, opts){ opts = opts || {}; opts.isRocket = true; el.addEventListener(type, fn, opts); }
  function off(el, type, fn, opts){ opts = opts || {}; opts.isRocket = true; el.removeEventListener(type, fn, opts); }
  /* Rocket also holds back the page's first click and replays it later. Our own
     controls keep their clicks to themselves, so a link opens at once and nothing
     runs twice. */
  function own(e){ if(e && e.stopPropagation){ e.stopPropagation(); } }

  function get(k){ try{ return window.localStorage.getItem(k); }catch(e){ return null; } }
  function put(k, v){ try{ window.localStorage.setItem(k, v); }catch(e){} }
  var K_DONE = 'breoCbPopDone:' + C.sig, K_SNOOZE = 'breoCbPopSnooze:' + C.sig, K_SESS = 'breoCbPopSess';

  function mm(q){ return !!(window.matchMedia && window.matchMedia(q).matches); }
  function isPhone(){ return mm('(max-width: ' + C.bp + 'px)'); }
  function reduced(){ return mm('(prefers-reduced-motion: reduce)'); }

  /* A visit = activity with no gap over 30 minutes, shared by all of this visitor's tabs. */
  function session(){
    var s = null;
    try{ s = JSON.parse(get(K_SESS) || 'null'); }catch(e){}
    if(!s || typeof s !== 'object' || !s.last || NOW() - s.last > 1800000){ s = { pv: 0, seen: {} }; }
    if(!s.seen || typeof s.seen !== 'object'){ s.seen = {}; }
    return s;
  }
  function saveSession(s){ s.last = NOW(); put(K_SESS, JSON.stringify(s)); }

  var sent = {};
  function stat(ev){
    if(C.preview || sent[ev]) return;
    sent[ev] = 1;
    try{
      if(C.ajax && navigator.sendBeacon){
        var fd = new FormData();
        fd.append('action', 'breo_cb_pop_stat'); fd.append('ev', ev); fd.append('sig', C.sig);
        navigator.sendBeacon(C.ajax, fd);
      }
    }catch(e){}
    try{ if(window.dataLayer && window.dataLayer.push){ window.dataLayer.push({ event: 'breo_campaign_popup', popup_action: ev, popup_campaign: C.sig }); } }catch(e){}
  }

  function inWindow(){ var s = NOW() / 1000; return (!C.start || s >= C.start) && (!C.end || s < C.end); }
  function norm(p){ p = (p || '/').replace(/^\/bn(?=\/|$)/i, '').replace(/\/+$/, '').toLowerCase(); return p || '/'; }
  /* Advertising a page to someone who is already on it is noise. */
  function onLandingPage(){
    if(!C.link) return false;
    var a = document.createElement('a'); a.href = C.link;
    if(a.hostname && a.hostname !== location.hostname) return false;
    var p = a.pathname.charAt(0) === '/' ? a.pathname : '/' + a.pathname;
    return norm(p) === norm(location.pathname);
  }

  function eligible(){
    if(C.preview) return true;
    if(!inWindow()) return false;
    if(C.dev === 'desktop' && isPhone()) return false;
    if(C.dev === 'mobile' && !isPhone()) return false;
    if(get(K_DONE)) return false;
    var until = parseInt(get(K_SNOOZE) || '0', 10);
    if(until && NOW() < until) return false;
    if(session().seen[C.sig]) return false;
    if(onLandingPage()) return false;
    return true;
  }

  /* ---- the image: fetched quietly after the page has loaded; the popup only ever
     opens on a fully loaded banner, never a half-drawn one ---- */
  var imgState = 0, imgWait = [];          /* 0 idle, 1 loading, 2 ready, 3 failed */
  function settle(ok){
    if(imgState > 1) return;
    imgState = ok ? 2 : 3;
    var q = imgWait; imgWait = [];
    for(var i = 0; i < q.length; i++){ q[i](ok); }
  }
  function loadImage(){
    if(imgState) return;
    if(!img){ imgState = 2; return; }
    imgState = 1;
    var pic = img.parentNode;
    if(pic && pic.tagName === 'PICTURE'){
      var ss = pic.getElementsByTagName('source');
      for(var i = 0; i < ss.length; i++){ var v = ss[i].getAttribute('data-srcset'); if(v){ ss[i].setAttribute('srcset', v); } }
    }
    var sz = img.getAttribute('data-sizes'), set = img.getAttribute('data-srcset');
    if(sz){ img.setAttribute('sizes', sz); }
    if(set){ img.setAttribute('srcset', set); }
    img.onload  = function(){ settle(true); };
    img.onerror = function(){ settle(false); };
    img.setAttribute('src', img.getAttribute('data-src'));
    if(img.complete && img.naturalWidth){ settle(true); }
    setTimeout(function(){ settle(!!(img.complete && img.naturalWidth)); }, 20000);
  }
  function whenImage(cb){
    if(imgState > 1){ cb(imgState === 2); return; }
    imgWait.push(cb);
    loadImage();
  }

  /* ---- waiting for the right moment ---- */
  var fired = false, retries = 0, delayT = 0, opened = false;

  function typing(){
    var a = document.activeElement;
    if(!a || a === document.body || root.contains(a)) return false;
    if(a.isContentEditable) return true;
    if(a.tagName === 'TEXTAREA' || a.tagName === 'SELECT') return true;
    if(a.tagName === 'INPUT'){
      return ['button','submit','reset','checkbox','radio','image','range','color','file','hidden'].indexOf((a.type || 'text').toLowerCase()) < 0;
    }
    return false;
  }
  /* Breo's photo viewer and film player, the phone menu, Google sign-in (One Tap),
     a TranslatePress prompt, or any other open dialog. */
  function otherWindowOpen(){
    if(document.documentElement.classList.contains('breo-nav-open')) return true;
    var list = document.querySelectorAll('.breo-lb.is-open, .breo-vp.is-open, .mfp-wrap, .pswp--open, #trp_ald_modal_container, #credential_picker_container, #credential_picker_iframe, [aria-modal="true"]');
    for(var i = 0; i < list.length; i++){
      var el = list[i];
      if(el === root || root.contains(el)) continue;
      if(el.getClientRects().length && window.getComputedStyle(el).visibility !== 'hidden'){ return true; }
    }
    return false;
  }
  function busy(){ return !C.preview && (typing() || otherWindowOpen()); }

  function trigger(){
    if(fired) return;
    fired = true;
    clearTimeout(delayT);
    off(window, 'scroll', onScroll, { passive: true });
    off(document, 'mouseout', onLeave);
    attempt();
  }
  function attempt(){
    if(opened) return;
    if(document.visibilityState === 'hidden'){
      var again = function(){
        if(document.visibilityState !== 'visible') return;
        off(document, 'visibilitychange', again);
        setTimeout(attempt, 1200);   /* let them settle back in first */
      };
      on(document, 'visibilitychange', again);
      return;
    }
    if(busy()){
      if(++retries <= 40){ setTimeout(attempt, 3000); }   /* keep waiting, up to 2 minutes */
      return;
    }
    whenImage(function(ok){
      if(!ok || !eligible()) return;
      if(busy()){ if(++retries <= 40){ setTimeout(attempt, 3000); } return; }
      open();
    });
  }
  function onScroll(){
    var de = document.documentElement,
        max = Math.max(de.scrollHeight, document.body ? document.body.scrollHeight : 0) - window.innerHeight;
    if(max < 200) return;
    if((window.pageYOffset || de.scrollTop || 0) / max * 100 >= C.scroll && NOW() - t0 >= 2500){ trigger(); }
  }
  /* Computers: the pointer leaving through the top of the window, towards the tabs,
     the address bar or the close button. */
  function onLeave(e){
    if(e.relatedTarget || e.toElement) return;
    if(e.clientY > 10 || NOW() - t0 < 3000) return;
    trigger();
  }

  /* ---- open / close ---- */
  var lastFocus = null, cdT = 0;

  function fit(){
    var phone = isPhone(), ar = phone ? (C.arM || C.ar) : C.ar;
    card.style.maxWidth = '';
    if(media){ media.style.maxWidth = ''; }
    if(!ar || !media) return;
    var footH = foot ? foot.offsetHeight : 0,
        room  = window.innerHeight - (phone ? 16 : 48) - footH,
        w     = Math.floor(room * ar);
    /* On a short screen the banner shrinks to fit rather than being cut off. */
    if(phone){
      if(w < window.innerWidth){ media.style.maxWidth = Math.max(220, w) + 'px'; }
    } else {
      card.style.maxWidth = Math.max(340, Math.min(C.w, window.innerWidth - 48, w)) + 'px';
    }
  }
  function lock(on){
    var de = document.documentElement;
    if(on){ de.classList.add('breo-pop-lock'); } else { de.classList.remove('breo-pop-lock'); }
  }
  function focusables(){
    var list = card.querySelectorAll('a[href], button:not([disabled])'), out = [];
    for(var i = 0; i < list.length; i++){ if(list[i].getClientRects().length){ out.push(list[i]); } }
    return out;
  }
  function onKey(e){
    if(e.key === 'Escape' || e.key === 'Esc' || e.keyCode === 27){ e.preventDefault(); own(e); close('closed'); return; }
    if(e.key !== 'Tab' && e.keyCode !== 9) return;
    own(e);
    var f = focusables();
    if(!f.length){ e.preventDefault(); card.focus(); return; }
    var first = f[0], last = f[f.length - 1], a = document.activeElement;
    if(e.shiftKey && (a === first || a === card || !card.contains(a))){ e.preventDefault(); last.focus(); }
    else if(!e.shiftKey && (a === last || !card.contains(a))){ e.preventDefault(); first.focus(); }
  }
  function open(){
    if(opened) return;
    opened = true;
    if(!C.preview){ var s = session(); s.seen[C.sig] = 1; saveSession(s); }
    lastFocus = document.activeElement;
    lock(true);
    root.hidden = false;
    fit();
    root.getBoundingClientRect();          /* commit the closed state, so the entrance animates */
    root.classList.add('is-open');
    setTimeout(function(){ try{ card.focus({ preventScroll: true }); }catch(e){ card.focus(); } }, 60);
    on(document, 'keydown', onKey, { capture: true });
    on(window, 'resize', fit);
    tick();
    stat('view');
  }
  function close(why){
    if(!opened) return;
    opened = false;
    if(!C.preview && why === 'closed'){
      put(K_SNOOZE, String(NOW() + C.snooze * 86400000));
      stat('close');
    }
    root.classList.remove('is-open');
    off(document, 'keydown', onKey, { capture: true });
    off(window, 'resize', fit);
    clearTimeout(cdT);
    setTimeout(function(){
      root.hidden = true;
      lock(false);
      card.style.transform = '';
      if(lastFocus && lastFocus.focus && document.documentElement.contains(lastFocus)){
        try{ lastFocus.focus({ preventScroll: true }); }catch(e){}
      }
    }, reduced() ? 0 : 340);
  }

  /* ---- countdown: from an absolute deadline, so a cached page is still right ---- */
  var BN = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'], cdEl = root.querySelector('.breo-pop__cd b');
  function pad(n){ return n < 10 ? '0' + n : '' + n; }
  function clock(left){
    var d = Math.floor(left / 86400),
        txt = pad(Math.floor(left % 86400 / 3600)) + ':' + pad(Math.floor(left % 3600 / 60)) + ':' + pad(left % 60);
    if(d > 0){ txt = d + (C.bn ? ' দিন ' : 'd ') + txt; }
    return C.bn ? txt.replace(/[0-9]/g, function(x){ return BN[+x]; }) : txt;
  }
  function tick(){
    clearTimeout(cdT);
    if(!cdEl || !C.end) return;
    var left = Math.max(0, C.end - Math.floor(NOW() / 1000));
    cdEl.textContent = clock(left);
    if(left <= 0 && !C.preview){ close('expired'); return; }
    if(opened && left > 0){ cdT = setTimeout(tick, 1000); }
  }

  /* ---- copy the code ---- */
  var copyBtn = root.querySelector('.breo-pop__copy'),
      copyTxt = root.querySelector('.breo-pop__copy-t'),
      hint    = root.querySelector('.breo-pop__hint'), copyT = 0;
  function legacyCopy(text){
    var ta = document.createElement('textarea');
    ta.value = text; ta.setAttribute('readonly', '');
    ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0;pointer-events:none;';
    card.appendChild(ta); ta.select();
    var ok = false;
    try{ ok = document.execCommand('copy'); }catch(e){}
    card.removeChild(ta);
    try{ copyBtn.focus({ preventScroll: true }); }catch(e){}
    return ok;
  }
  function copied(ok){
    clearTimeout(copyT);
    if(ok){
      root.classList.add('is-copied');
      if(copyTxt){ copyTxt.textContent = T.copied; }
      if(hint){ hint.textContent = T.hintDone; }
      if(!C.preview){ put(K_DONE, '1'); }   /* they have what they came for */
      stat('copy');
      copyT = setTimeout(function(){
        root.classList.remove('is-copied');
        if(copyTxt){ copyTxt.textContent = T.copy; }
      }, 2600);
    } else {
      if(hint){ hint.textContent = T.copyFail; }
      var v = root.querySelector('.breo-pop__code-v');
      if(v && window.getSelection && document.createRange){
        var r = document.createRange(); r.selectNodeContents(v);
        var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(r);
      }
    }
  }
  if(copyBtn){
    var copying = false;
    on(copyBtn, 'click', function(e){
      own(e);
      if(copying) return;                  /* one tap, one copy */
      copying = true;
      setTimeout(function(){ copying = false; }, 1000);
      var code = copyBtn.getAttribute('data-code') || '', done = false;
      function finish(ok){ if(done) return; done = true; copied(ok); }
      if(navigator.clipboard && window.isSecureContext){
        /* The clipboard API can sit unanswered (an unfocused document, a permission
           prompt that never shows). A tap must always visibly do something, so fall
           back to the old copy route if it has not answered in time. */
        var guard = setTimeout(function(){ finish(legacyCopy(code)); }, 800);
        navigator.clipboard.writeText(code).then(
          function(){ clearTimeout(guard); finish(true); },
          function(){ clearTimeout(guard); finish(legacyCopy(code)); }
        );
      } else {
        finish(legacyCopy(code));
      }
    });
  }

  /* ---- tapping through counts as "used": never offer this campaign again ---- */
  var go = root.querySelectorAll('[data-breo-pop-go]');
  for(var g = 0; g < go.length; g++){
    on(go[g], 'click', function(e){ own(e); if(!C.preview){ put(K_DONE, '1'); } stat('click'); });
  }
  var closers = root.querySelectorAll('[data-breo-pop-close]');
  for(var c = 0; c < closers.length; c++){
    on(closers[c], 'click', function(e){ e.preventDefault(); own(e); close('closed'); });
  }

  /* ---- phones: swipe the sheet down to dismiss ---- */
  var sy = null, dy = 0;
  on(card, 'touchstart', function(e){
    if(!isPhone() || card.scrollTop > 0 || e.touches.length !== 1){ sy = null; return; }
    sy = e.touches[0].clientY; dy = 0;
  }, { passive: true });
  on(card, 'touchmove', function(e){
    if(sy === null) return;
    dy = e.touches[0].clientY - sy;
    if(dy > 0){ card.style.transition = 'none'; card.style.transform = 'translateY(' + dy + 'px)'; }
  }, { passive: true });
  on(card, 'touchend', function(){
    if(sy === null) return;
    sy = null;
    card.style.transition = '';
    card.style.transform = '';
    if(dy > 90){ close('closed'); }
    dy = 0;
  }, { passive: true });

  /* ---- go ---- */
  if(!C.preview){
    var s0 = session();
    s0.pv = (s0.pv || 0) + 1;
    saveSession(s0);
    if(s0.pv < C.pv) return;               /* "start from their 2nd page" */
  }
  if(!eligible()) return;

  function warm(){
    if(imgState) return;
    if(window.requestIdleCallback){ window.requestIdleCallback(loadImage, { timeout: 4000 }); }
    else { setTimeout(loadImage, 1500); }
  }
  /* Rocket also reports document.readyState as "loading" until its own scripts are
     in, so a fallback timer makes sure the banner is fetched either way. */
  if(document.readyState === 'complete'){ warm(); } else { on(window, 'load', warm, { once: true }); }
  setTimeout(warm, 4000);

  if(C.preview){ setTimeout(trigger, 500); return; }
  delayT = setTimeout(trigger, Math.max(0, C.delay) * 1000);
  if(C.scroll > 0){ on(window, 'scroll', onScroll, { passive: true }); }
  if(C.exit && mm('(hover: hover) and (pointer: fine)')){ on(document, 'mouseout', onLeave); }
})();
</script>
JS;
    }

    /* ------------------------------------------------------------------ stats */

    /** One beacon per event per page view. Counts are approximate by nature. */
    public static function ajax_stat() {
        $ev  = isset($_POST['ev']) ? sanitize_key(wp_unslash($_POST['ev'])) : '';
        $sig = isset($_POST['sig']) ? sanitize_key(wp_unslash($_POST['sig'])) : '';
        if (!in_array($ev, ['view', 'click', 'copy', 'close'], true) || $sig === '') {
            wp_send_json_error(null, 400);
        }
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
        if ($ua === '' || preg_match('/bot|crawl|spider|slurp|headless|lighthouse/i', $ua)) {
            wp_send_json_success();
        }
        $opts = Breo_Campaign_Notice_Bar::get_options();
        // Only the campaign that is on screen now: a stale tab or a made-up signature
        // cannot grow the option.
        if ($opts['popup_enabled'] !== '1' || !hash_equals(self::signature($opts), $sig)) {
            wp_send_json_success();
        }
        $all = get_option(self::STATS, []);
        if (!is_array($all)) { $all = []; }
        if (!isset($all[$sig]) || !is_array($all[$sig])) {
            $all[$sig] = ['view' => 0, 'click' => 0, 'copy' => 0, 'close' => 0, 'since' => time()];
        }
        $all[$sig][$ev] = (int) ($all[$sig][$ev] ?? 0) + 1;
        if (count($all) > 6) {
            uasort($all, function ($a, $b) { return (int) ($b['since'] ?? 0) - (int) ($a['since'] ?? 0); });
            $all = array_slice($all, 0, 6, true);
        }
        update_option(self::STATS, $all, false);
        wp_send_json_success();
    }

    public static function stats_for($sig) {
        $all = get_option(self::STATS, []);
        return (is_array($all) && isset($all[$sig]) && is_array($all[$sig])) ? $all[$sig] : null;
    }

    /* ------------------------------------------------------------------ admin */

    public static function admin_assets($hook) {
        if ($hook === 'settings_page_breo-campaign-notice-bar') {
            wp_enqueue_media();
        }
    }

    /** One line for the status card at the top of the settings page. */
    public static function status_line($opts) {
        if ($opts['popup_enabled'] !== '1') {
            return 'Popup banner: off.';
        }
        if (!(int) $opts['popup_image']) {
            return 'Popup banner: switched on, but no banner image is chosen yet, so nothing shows.';
        }
        $when = ['after ' . (int) $opts['popup_delay'] . ' seconds'];
        if ((int) $opts['popup_scroll'] > 0) { $when[] = 'at ' . (int) $opts['popup_scroll'] . '% scrolled'; }
        if ($opts['popup_exit'] === '1')     { $when[] = 'when leaving (computers)'; }
        return 'Popup banner: on. Opens ' . implode(', or ', $when) . ', whichever comes first.';
    }

    private static function media_field($opts, $key, $label, $desc) {
        $name = Breo_Campaign_Notice_Bar::OPTION_KEY . '[' . $key . ']';
        $id   = (int) $opts[$key];
        $src  = $id ? wp_get_attachment_image_src($id, 'medium') : false;
        $full = $id ? wp_get_attachment_image_src($id, 'full') : false;
        echo '<div class="breo-pop-media" style="display:flex;gap:14px;align-items:flex-start;margin:0 0 14px;">';
        echo '<div style="width:96px;height:96px;flex:0 0 96px;border:1px dashed #c3c4c7;border-radius:8px;background:#f6f7f7 center/contain no-repeat;overflow:hidden;display:flex;align-items:center;justify-content:center;">'
           . '<img alt="" style="max-width:100%;max-height:100%;' . ($src ? '' : 'display:none;') . '" ' . ($src ? 'src="' . esc_url($src[0]) . '"' : '') . '>'
           . '<span class="breo-pop-none" style="color:#a7aaad;font-size:12px;' . ($src ? 'display:none;' : '') . '">none</span></div>';
        echo '<div><strong>' . $label . '</strong>'
           . ' <span class="breo-pop-dims" style="color:#646970;">' . ($full ? esc_html((int) $full[1] . ' × ' . (int) $full[2] . ' px') : '') . '</span><br>'
           . '<input type="hidden" name="' . esc_attr($name) . '" value="' . $id . '">'
           . '<span style="display:flex;align-items:center;gap:12px;margin-top:6px;">'
           . '<button type="button" class="button breo-pop-choose">Choose image</button>'
           . '<button type="button" class="button-link breo-pop-remove" style="color:#b32d2e;' . ($id ? '' : 'display:none;') . '">Remove</button>'
           . '</span>'
           . '<p class="description" style="margin-top:6px;">' . $desc . '</p></div>';
        echo '</div>';
    }

    /** The popup's rows inside the settings form table. */
    public static function settings_rows($opts) {
        $n   = function ($k) { return esc_attr(Breo_Campaign_Notice_Bar::OPTION_KEY . '[' . $k . ']'); };
        $sig = self::signature($opts);
        $st  = self::stats_for($sig);
        $has_bn = (int) $opts['popup_image_bn'] || (int) $opts['popup_image_m_bn'];
        ?>
        <tr><th colspan="2" style="padding:34px 0 0;">
            <h2 style="margin:0;font-size:1.25em;color:#1c1c1c;">🪧 Popup banner</h2>
            <p style="font-weight:normal;margin:6px 0 0;color:#646970;max-width:820px;">A banner that opens over the page while the
               <strong>global campaign above is live</strong> &mdash; it uses the same switch and the same start and end time, so
               there is nothing extra to schedule. It waits for the right moment, appears at most once per visit, and leaves
               people alone once they have closed it or used it.</p>
        </th></tr>

        <tr>
            <th scope="row">Popup banner</th>
            <td>
                <label><input type="checkbox" name="<?php echo $n('popup_enabled'); ?>" value="1" <?php checked($opts['popup_enabled'], '1'); ?> />
                    Show the popup while the campaign is live</label>
                <?php if ($st): ?>
                    <?php $v = max(1, (int) $st['view']); ?>
                    <p style="margin:8px 0 0;padding:8px 12px;background:#f7f2eb;border-radius:6px;display:inline-block;">
                        📊 <strong>This campaign so far:</strong>
                        <?php echo esc_html(number_format_i18n((int) $st['view'])); ?> shown &middot;
                        <?php echo esc_html(number_format_i18n((int) $st['click'])); ?> tapped through
                        (<?php echo esc_html(number_format_i18n(100 * (int) $st['click'] / $v, 1)); ?>%) &middot;
                        <?php echo esc_html(number_format_i18n((int) $st['copy'])); ?> copied the code &middot;
                        <?php echo esc_html(number_format_i18n((int) $st['close'])); ?> closed it
                    </p>
                <?php endif; ?>
            </td>
        </tr>

        <tr>
            <th scope="row">Banner image</th>
            <td>
                <?php self::media_field($opts, 'popup_image', 'Main image', 'Square works best, e.g. 1080 &times; 1080. Used on computers, and on phones too unless you add a phone image.'); ?>
                <?php self::media_field($opts, 'popup_image_m', 'Phone image <span style="font-weight:normal;color:#646970;">(optional)</span>', 'A taller version for phones, e.g. 1080 &times; 1350 (4:5). Leave empty to reuse the main image.'); ?>
                <details <?php echo $has_bn ? 'open' : ''; ?> style="margin-top:4px;">
                    <summary style="cursor:pointer;font-weight:600;color:#1c1c1c;">বাংলা images
                        <span style="font-weight:normal;color:#646970;"><?php echo $has_bn ? '&#10003; set' : '&mdash; not set, the images above will be reused'; ?></span></summary>
                    <div style="margin-top:12px;">
                        <?php self::media_field($opts, 'popup_image_bn', 'Main image (বাংলা)', 'Shown when the visitor reads the site in বাংলা.'); ?>
                        <?php self::media_field($opts, 'popup_image_m_bn', 'Phone image (বাংলা)', 'Optional.'); ?>
                    </div>
                </details>
            </td>
        </tr>

        <tr>
            <th scope="row">Tapping it opens</th>
            <td>
                <input type="text" class="regular-text" name="<?php echo $n('popup_link'); ?>" value="<?php echo esc_attr($opts['popup_link']); ?>" placeholder="/shop/" />
                <p class="description">A page on your site, e.g. <code>/shop/</code> or a product, or a full address. Leave empty and the banner is a picture only.
                   (The popup never shows on the page it links to.)</p>
            </td>
        </tr>

        <tr>
            <th scope="row">Coupon code</th>
            <td>
                <input type="text" class="regular-text" name="<?php echo $n('popup_code'); ?>" value="<?php echo esc_attr($opts['popup_code']); ?>" placeholder="WELCOME5" style="font-weight:700;letter-spacing:.05em;" />
                <p class="description">Shown under the banner with a one-tap <strong>Copy</strong> button. Leave empty to hide it.</p>
            </td>
        </tr>

        <tr>
            <th scope="row">Button</th>
            <td>
                <input type="text" name="<?php echo $n('popup_button'); ?>" value="<?php echo esc_attr($opts['popup_button']); ?>" placeholder="Shop now" style="width:200px;" />
                <span style="margin:0 6px 0 12px;color:#1c1c1c;font-weight:600;">বাংলা</span>
                <input type="text" name="<?php echo $n('popup_button_bn'); ?>" value="<?php echo esc_attr($opts['popup_button_bn']); ?>" placeholder="এখনই কিনুন" style="width:200px;" />
                <p class="description">Goes to the link above. Leave the text empty for no button; the banner itself stays tappable.</p>
            </td>
        </tr>

        <tr>
            <th scope="row">Countdown</th>
            <td>
                <label><input type="checkbox" name="<?php echo $n('popup_countdown'); ?>" value="1" <?php checked($opts['popup_countdown'], '1'); ?> />
                    Show &ldquo;Offer ends in 2d 04:11:09&rdquo;, counting to the campaign&rsquo;s <strong>End date</strong></label>
                <p class="description">Hidden automatically when the campaign has no end date. Bangla numerals on the বাংলা site.</p>
            </td>
        </tr>

        <tr>
            <th scope="row">When it opens</th>
            <td style="line-height:2.3;">
                After <input type="number" min="0" max="300" class="small-text" name="<?php echo $n('popup_delay'); ?>" value="<?php echo esc_attr((int) $opts['popup_delay']); ?>" /> seconds on the page,<br>
                or sooner once they scroll <input type="number" min="0" max="100" class="small-text" name="<?php echo $n('popup_scroll'); ?>" value="<?php echo esc_attr((int) $opts['popup_scroll']); ?>" />% of the way down <span style="color:#646970;">(0 = off)</span>,<br>
                <label><input type="checkbox" name="<?php echo $n('popup_exit'); ?>" value="1" <?php checked($opts['popup_exit'], '1'); ?> />
                    or when the mouse heads for the tabs to leave <span style="color:#646970;">(computers only)</span></label><br>
                Starting from their
                <select name="<?php echo $n('popup_pageview'); ?>">
                    <?php foreach ([1 => 'first', 2 => 'second', 3 => 'third', 4 => 'fourth', 5 => 'fifth'] as $pv => $word): ?>
                        <option value="<?php echo (int) $pv; ?>" <?php selected((int) $opts['popup_pageview'], $pv); ?>><?php echo esc_html($word); ?></option>
                    <?php endforeach; ?>
                </select> page of a visit.
                <p class="description" style="line-height:1.5;">Whichever comes first. It also waits politely: never while someone is typing in a form, never on top
                   of another open window (the photo viewer, a product film, the phone menu, Google sign-in), never in a background tab, and
                   only once the image has fully loaded &mdash; so it never appears half-drawn.</p>
            </td>
        </tr>

        <tr>
            <th scope="row">How often</th>
            <td>
                After they close it, keep it away for
                <input type="number" min="1" max="90" class="small-text" name="<?php echo $n('popup_snooze'); ?>" value="<?php echo esc_attr((int) $opts['popup_snooze']); ?>" /> days.
                <ul style="margin:8px 0 0 18px;list-style:disc;color:#646970;">
                    <li>At most once per visit.</li>
                    <li>Never again for this campaign once they tap the banner or button, copy the code, or place an order.</li>
                    <li>Never on the cart, checkout, My Account or order pages &mdash; nothing gets in the way of a purchase.</li>
                    <li>Change the image, link, code or dates and it counts as a new campaign, so everyone sees the new one.</li>
                </ul>
            </td>
        </tr>

        <tr>
            <th scope="row">Show on</th>
            <td>
                <select name="<?php echo $n('popup_devices'); ?>">
                    <option value="all" <?php selected($opts['popup_devices'], 'all'); ?>>Phones and computers</option>
                    <option value="desktop" <?php selected($opts['popup_devices'], 'desktop'); ?>>Computers only</option>
                    <option value="mobile" <?php selected($opts['popup_devices'], 'mobile'); ?>>Phones and tablets only</option>
                </select>
            </td>
        </tr>

        <tr>
            <th scope="row">Width on computers</th>
            <td>
                <input type="number" min="320" max="900" class="small-text" name="<?php echo $n('popup_width'); ?>" value="<?php echo esc_attr((int) $opts['popup_width']); ?>" /> px
                <p class="description">On phones it slides up from the bottom, full width, and can be swiped away. On short screens it shrinks to fit, so the banner is never cut off.</p>
            </td>
        </tr>

        <tr>
            <th scope="row">Never on pages containing</th>
            <td>
                <textarea name="<?php echo $n('popup_exclude'); ?>" rows="3" class="large-text code" style="max-width:420px;" placeholder="/track-order/&#10;/warranty-policy/"><?php echo esc_textarea($opts['popup_exclude']); ?></textarea>
                <p class="description">One per line. Any page whose address contains it is skipped &mdash; the বাংলা <code>/bn/</code> pages too.</p>
            </td>
        </tr>

        <tr>
            <th scope="row">Preview</th>
            <td>
                <a class="button" target="_blank" rel="noopener" href="<?php echo esc_url(add_query_arg(self::PREVIEW_ARG, '1', home_url('/'))); ?>">👁 Preview on the site</a>
                <p class="description">Opens your homepage with the popup showing straight away &mdash; only for you, as a logged-in admin. The
                   preview ignores the schedule and the &ldquo;once per visit&rdquo; rules. <strong>Save Changes first</strong> to see your latest edits.</p>
            </td>
        </tr>

        <script>
        (function(){
            /* This runs in the middle of the page, but WordPress loads the media library
               (wp.media) in the footer, after it. So look for it when the button is
               pressed, not now — checking now found nothing and left the button dead. */
            document.querySelectorAll('.breo-pop-media').forEach(function(box){
                var input = box.querySelector('input[type=hidden]'), img = box.querySelector('img'),
                    none = box.querySelector('.breo-pop-none'), dims = box.querySelector('.breo-pop-dims'),
                    choose = box.querySelector('.breo-pop-choose'), remove = box.querySelector('.breo-pop-remove'), frame;
                choose.addEventListener('click', function(e){
                    e.preventDefault();
                    if(!window.wp || !wp.media){ alert('The media library is still loading. Please try again in a moment.'); return; }
                    if(!frame){
                        frame = wp.media({ title: 'Choose the popup banner', library: { type: 'image' }, button: { text: 'Use this image' }, multiple: false });
                        frame.on('select', function(){
                            var a = frame.state().get('selection').first().toJSON();
                            var s = (a.sizes && (a.sizes.medium || a.sizes.thumbnail)) || a;
                            input.value = a.id;
                            img.src = s.url; img.style.display = ''; none.style.display = 'none';
                            remove.style.display = '';
                            dims.textContent = (a.width && a.height) ? a.width + ' × ' + a.height + ' px' : '';
                        });
                    }
                    frame.open();
                });
                remove.addEventListener('click', function(e){
                    e.preventDefault();
                    input.value = '0';
                    img.removeAttribute('src'); img.style.display = 'none'; none.style.display = '';
                    remove.style.display = 'none'; dims.textContent = '';
                });
            });
        })();
        </script>
        <?php
    }
}

Breo_Campaign_Notice_Bar::init();
Breo_CB_Popup::init();

/**
 * The boundary timer must not be deferred or delayed: it runs during parse so the
 * notice settles before first paint. If WP Rocket holds it back the bar flashes in
 * and then vanishes, which looks worse than being late.
 */
add_filter('rocket_delay_js_exclusions', function ($excluded) {
    $excluded[] = 'breo-cb-top';
    $excluded[] = 'breo-cb-pop';   // the popup's timer must start with the page, not on first tap
    return $excluded;
});
add_filter('rocket_excluded_inline_js_content', function ($excluded) {
    $excluded[] = 'breo-cb-top';
    $excluded[] = 'breo-cb-pop';
    return $excluded;
});
/* Remove Unused CSS would see .is-open / .breo-pop-lock as unused: they only exist once the
   popup opens. Keep the popup's stylesheet whole. */
add_filter('rocket_rucss_inline_content_exclusions', function ($excluded) {
    $excluded[] = '.breo-pop';
    return (array) $excluded;
});
add_filter('rocket_rucss_safelist', function ($safelist) {
    $safelist[] = '.breo-pop';
    $safelist[] = '.breo-pop-lock';
    return (array) $safelist;
});

register_activation_hook(__FILE__, function () {
    Breo_Campaign_Notice_Bar::reschedule_boundaries();
    Breo_Campaign_Notice_Bar::purge_caches();
});

register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('breo_cb_boundary', ['start']);
    wp_clear_scheduled_hook('breo_cb_boundary', ['end']);
    Breo_Campaign_Notice_Bar::purge_caches();
});

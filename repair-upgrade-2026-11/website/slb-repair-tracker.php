<?php
/**
 * Plugin Name: AUN Repair Tracker
 * Description: Repair status for customers: one search box (job sheet, mobile or serial number), a clear progress view, and a secure connection to the ERP.
 * Version: 2.7.0
 * Author: Smart Living Bangladesh
 *
 * v2.6.1 (2026-11-28) — audit: the hourly clean-up deleted an unpaid order by its AGE alone, but
 *           "Pay online" (page or app) REUSES the job sheet's unpaid order, so a customer who
 *           pressed Pay again on a 2-hour-old order could lose it while paying at the gateway
 *           (the money then has no order to land on). Every Pay now stamps the order
 *           (_slb_rt_touched); the clean-up leaves an order stamped in the last 2 hours alone.
 * v2.6.0 (2026-11-24) — the AUN Care app pays repairs through THIS plugin. The app (aun-app-api
 *           1.117.0) shows the quotation and its owner pays an approved one in the app; the order,
 *           its checks, the report to the ERP, the muted SMS and the clean-up are this plugin's,
 *           exactly as for "Pay online" on the page (SLB_Repair_Tracker::app(): app_pay_info(),
 *           app_pay(), app_image()). Nothing on the page changes; "Pay online" now shares its
 *           address check and order step with the app (pay_address(), pay_start()).
 * v2.0.0 (2026-11) — rebuilt.
 *   SEARCH    One box. It works out whether the customer typed a job sheet number
 *             (2026/0112, 2026-112, 20260112, 112), a mobile number (any spelling, Bangla
 *             digits too) or a serial number. The old "Search by" list and the optional
 *             serial box are gone.
 *   PRIVACY   Job sheet numbers run in sequence, and until now the number alone showed the
 *             customer's name, serial, order number and photos (a mobile number alone did
 *             too). Now a number shows the STATUS; the private part opens for the owner:
 *             the last 4 digits of their mobile number (remembered on their phone), an SMS
 *             code when they search by mobile, or the SMS link that carries the serial.
 *             Settings > Repair Tracker can switch this back to "anyone with the number".
 *   BRAIN     Plain-language status, a 5-step progress bar, expected date, every repair of
 *             a mobile number (not only the last), phone numbers hidden inside notes.
 *   FIXES     The "ERP is down" breaker never worked when it mattered (it was set only when
 *             there was no saved copy, and read only when there was one). ERP errors (500,
 *             401, a web page instead of data) were shown to customers as answers. Search
 *             types the form never offered were passed straight to the ERP. The visitor's
 *             IP was taken from a header anyone can send. The photo address would fetch any
 *             image from the ERP's upload folder; it now needs a signature.
 *   SPEED     Photos were the full-size originals pulled through WordPress on every view;
 *             now small saved thumbnails. The SMS link (?job=) is served from the page
 *             cache. "Not found" answers are remembered briefly.
 *   v2.7.0  Audit of the repair money flow (owner, 29 Nov 2026): "approved but we could not source the
 *           parts / Delivered / Unrepairable: what happens to the WooCommerce order?" Before, nothing:
 *           a paid repair order stayed "Processing" for ever. Now the hourly job asks the ERP about
 *           every paid repair order still Processing: the job sheet complete with nothing due back ->
 *           the order is marked COMPLETED (quietly: the customer hears from the ERP); money due back
 *           (repair not done, paid too much, a free repair) -> the order is flagged "Refund Tk X due"
 *           (a note, the Repair job column, a notice for the team). Complete in a status that reads "not
 *           repaired" (Unrepairable, Returned Without Repair...) with nothing due back: never completed,
 *           held "Check: repaired?" (staff probably forgot "Repair not done"). Money is NEVER refunded by itself:
 *           the team presses Refund in WooCommerce, which the ERP records (as before).
 *           The customer's page shows the ERP's new "Repair not done" (why, and the refund), and, when
 *           they declined a newer quotation, that the earlier approval still stands.
 *   v2.1.0  "Parts we replaced": the parts added on the job sheet in the ERP (needs the ERP file).
 *   v2.2.0  A part that has a picture in the ERP (its variation's own, else the product's) shows
 *           that picture in place of the icon. Not clickable. No picture: the icon, as before.
 *   v2.5.2  Owner test: "Pay online" read as if paying online were required. The approved card now
 *           asks "How would you like to pay?" with two choices: "Pay when you receive it" (cash
 *           on delivery: nothing to do now, chosen by default) and "Pay online now" (opens the
 *           delivery address and the payment). Before approving: "No payment now...". The
 *           "for 01712-345678, type 5678" example on EVERY 4-digit box (the private-details box
 *           and the confirm page too), and a tap anywhere on such a box goes to the digits. The
 *           ERP's new "Repair in Progress" status (a repair with no spare parts) in plain words.
 *   v2.5.1  Audit: an order being paid is never deleted under the customer (a replaced one is
 *           CANCELLED, which a late gateway payment can still complete, and deleted 30 minutes
 *           later); an "on-hold" order (the gateway is checking it) is never touched and blocks a
 *           second payment ("being checked"); money counts only when WooCommerce says so (paid
 *           status / date paid), not for a transaction id alone; a refund never re-opens "Pay";
 *           a customer who paid and then declined a new quotation sees "we will refund";
 *           coming Back from the payment page re-loads the page (no stuck "Opening…" button).
 *   v2.5.0  Online payment of an approved quotation (owner: "pay anytime once approved; closes once
 *           Delivered; the job sheet number as the order's reference; the customer can change the
 *           delivery address"). The owner (verified as for answering) presses "Pay online", checks
 *           or changes where the projector goes, and is sent to WooCommerce's payment page for ONE
 *           order (line "Projector repair - job sheet 2026/0121", meta _slb_rt_job). The amount
 *           is decided here, never by the browser: the latest approved quotation minus what this
 *           site's own orders already took (so the button never comes back while the ERP catches
 *           up). Before the money moves the ERP is asked again (still approved, the job sheet not
 *           complete, the same amount); otherwise the pay page refuses with an error notice and no
 *           payment methods (never by changing the order's status: WooCommerce then calls the
 *           order paid). Cash on delivery / bank / cheque are never offered; the Store API pay
 *           route is closed for these orders. An unpaid order never stays: deleted 10 minutes
 *           after the gateway says failed/cancelled, after 2 hours if abandoned, and at once when
 *           replaced or when another order of the job sheet is paid. A payment (and a refund made
 *           in WooCommerce) is reported to the ERP (POST /api/repair-payment, once per key; a
 *           failure is queued and retried hourly). Shop-wide SMS plugins are kept quiet for these
 *           orders: the customer hears from the ERP. The thank-you page leads back to the repair.
 *   v2.4.0  After the customer answers, the quotation is no longer a second list: approved, it
 *           becomes the "Parts and service" card itself (prices kept, a light total, "Approved"),
 *           and the plain parts list is not shown again; declined / closed, a short card whose
 *           lines open on "See the quotation". New ERP status "Parts to Be Ordered" (the parts
 *           are ordered from the factory once a week) explained in English and Bangla.
 *           A visitor with the job number only (the ?j= link of the status SMS) confirms it is
 *           their repair INSIDE the quotation card: one step, the last 4 digits of their mobile
 *           with an example; a tap anywhere on the card goes to the boxes; once confirmed the
 *           page goes straight to the price with Approve ready (the boxes at the bottom of the
 *           page are not shown a second time).
 *   v2.3.0  Repair quotations. When the service team sends a quotation from the ERP, its owner
 *           sees it here (parts, prices, total, the technician's note) and approves or
 *           declines it, with a confirm step and an optional reason. Only a visitor who proved
 *           it is theirs (the SMS link with the serial, the last 4 digits or the SMS code) can
 *           answer; a stranger only learns that a quotation is waiting. The answer goes to the
 *           ERP server to server (POST /api/repair-quote, the same key), which re-checks job
 *           number + serial and that the quotation is the latest one, then moves the status on.
 *           The page shows the date to answer by; with no answer the ERP reminds by SMS and then
 *           closes it ("Closed: no answer"). "Parts we replaced" is hidden while a quotation is waiting or was declined. Plain
 *           words for "Repair declined" / "Not authorized" (they read as "repair under way").
 *           Needs the ERP files of Nov 2026 (without them nothing changes on this page).
 *   No FontAwesome icons (the site's icon font is a subset): icons are drawn in the page.
 */

if (!defined('ABSPATH')) { exit; }

class SLB_Repair_Tracker {

    const VERSION      = '2.7.0';
    // Online payment (2.5.0): our WooCommerce orders, their hidden product, the ERP reports not yet delivered.
    const PAY_VIA      = 'slb-repair-tracker';
    const PAY_PRODUCT  = 'slb_rt_pay_product';
    const PAY_QUEUE    = 'slb_rt_pay_queue';
    const PAY_HOURS    = 2;   // an order left unpaid this long is deleted
    const OTP_SMS      = '[otp] is your AUN code to see your repair status. Valid [min] min. Do not share it.';
    const STALE_PREFIX = 'slb_erp_stale_';
    const OPT          = 'slb_repair_opts';

    private string $erp_url;
    private string $quote_url;
    private string $pay_url;
    private array $pay_checked = [];
    private static int $muting = 0;           // nesting depth: a status change inside "Pay online" must not end its window
    private static array $mute_phones = [];
    private static array $mute_orders = [];    // the orders whose status change opened a window (closed by the same order)
    private string $media_url;
    private string $api_key;
    private static bool $printed = false;
    private static ?SLB_Repair_Tracker $instance = null;   // for the AUN Care app's server code (app())

    public function __construct() {
        self::$instance = $this;
        // The key belongs in wp-config.php:  define( 'SLB_ERP_API_KEY', '...' );
        $this->erp_url   = defined('SLB_ERP_REPAIR_URL') ? SLB_ERP_REPAIR_URL : 'https://portal.smartliving.com.bd/api/repair-status';
        $this->quote_url = defined('SLB_ERP_QUOTE_URL') ? SLB_ERP_QUOTE_URL : (string) preg_replace('#/api/repair-status/?$#', '/api/repair-quote', $this->erp_url);
        $this->pay_url   = defined('SLB_ERP_PAY_URL') ? SLB_ERP_PAY_URL : (string) preg_replace('#/api/repair-status/?$#', '/api/repair-payment', $this->erp_url);
        $this->media_url = defined('SLB_ERP_MEDIA_URL') ? SLB_ERP_MEDIA_URL : 'https://portal.smartliving.com.bd/uploads/media/';
        $this->api_key   = defined('SLB_ERP_API_KEY') ? SLB_ERP_API_KEY : '';
        if ('' === $this->api_key && class_exists('AUN_App_ERP') && method_exists('AUN_App_ERP', 'repair_api_key')) {
            $this->api_key = (string) AUN_App_ERP::repair_api_key();
        }

        add_action('rest_api_init', [$this, 'register_routes']);
        add_shortcode('slb_repair_tracker', [$this, 'shortcode']);
        add_action('wp_footer', [$this, 'footer_script'], 30);
        add_action('admin_menu', [$this, 'admin_menu']);
        $this->pay_hooks();

        // WP Rocket: the page is the same whatever job number the SMS link carries, so serve
        // it from the cache (it was rebuilt by PHP for every SMS tap: ~1.0s instead of ~0.5s).
        add_filter('rocket_cache_ignored_parameters', function ($p) {
            foreach (['job', 'j', 'sn'] as $k) { $p[$k] = 1; }
            return $p;
        });
        // ...and never hold this script back until the first tap: the SMS link searches by itself.
        $keep = function ($list) { $list = (array) $list; $list[] = 'slb-repair-tracker'; return $list; };
        add_filter('rocket_delay_js_exclusions', $keep);
        add_filter('rocket_excluded_inline_js_content', $keep);
        add_filter('rocket_rucss_inline_content_exclusions', function ($list) { $list = (array) $list; $list[] = '.slb-rt'; return $list; });
    }

    /* ------------------------------------------------------------------ settings */

    public static function opts(): array {
        $o = get_option(self::OPT, []);
        $o = is_array($o) ? $o : [];
        return [
            'privacy'  => (isset($o['privacy']) && 'open' === $o['privacy']) ? 'open' : 'owner',
            'whatsapp' => preg_replace('/\D+/', '', (string) ($o['whatsapp'] ?? '8801787698268')),
            'phone'    => (string) ($o['phone'] ?? '+880 9638-078888'),
            // An SMS without the code in it is useless: fall back to the built-in wording.
            'otp_sms'  => (isset($o['otp_sms']) && false !== strpos((string) $o['otp_sms'], '[otp]')) ? trim((string) $o['otp_sms']) : self::OTP_SMS,
            'pay'      => (isset($o['pay']) && 'off' === $o['pay']) ? 'off' : 'on',
        ];
    }

    public function admin_menu() {
        add_options_page('Repair Tracker', 'Repair Tracker', 'manage_options', 'slb-repair-tracker', [$this, 'settings_page']);
    }

    public function settings_page() {
        if (!current_user_can('manage_options')) { return; }
        if (isset($_POST['slb_rt_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['slb_rt_nonce'])), 'slb_rt_save')) {
            update_option(self::OPT, [
                'privacy'  => (isset($_POST['privacy']) && 'open' === $_POST['privacy']) ? 'open' : 'owner',
                'whatsapp' => preg_replace('/\D+/', '', (string) wp_unslash($_POST['whatsapp'] ?? '')),
                'phone'    => sanitize_text_field(wp_unslash($_POST['phone'] ?? '')),
                'otp_sms'  => sanitize_text_field(wp_unslash($_POST['otp_sms'] ?? '')),
                'pay'      => (isset($_POST['pay']) && 'off' === $_POST['pay']) ? 'off' : 'on',
            ]);
            $typed = (string) wp_unslash($_POST['otp_sms'] ?? '');
            echo ('' !== trim($typed) && false === strpos($typed, '[otp]'))
                ? '<div class="notice notice-warning"><p>Saved, but the SMS text had no <code>[otp]</code> in it, so the built-in wording is used.</p></div>'
                : '<div class="notice notice-success"><p>Saved.</p></div>';
        }
        $o   = self::opts();
        $erp = (int) get_option('slb_repair_erp_v', 0);
        ?>
        <div class="wrap">
            <h1>Repair Tracker <small style="font-size:13px;color:#646970">v<?php echo esc_html(self::VERSION); ?></small></h1>
            <form method="post" style="max-width:760px">
                <?php wp_nonce_field('slb_rt_save', 'slb_rt_nonce'); ?>
                <table class="form-table" role="presentation">
                    <tr><th scope="row">Who sees a repair's private details</th><td>
                        <p><label><input type="radio" name="privacy" value="owner" <?php checked($o['privacy'], 'owner'); ?>> <strong>Only the customer</strong> (recommended)</label></p>
                        <p class="description" style="margin:0 0 10px 24px">A job sheet or serial number shows the status, progress and updates. Name, order number, full serial, cost and photos open after the last 4 digits of the customer's mobile number (once per phone), or an SMS code when they search by mobile number.</p>
                        <p><label><input type="radio" name="privacy" value="open" <?php checked($o['privacy'], 'open'); ?>> Anyone who has the number</label></p>
                        <p class="description" style="margin:0 0 0 24px">As before version 2. Job sheet numbers run in sequence, so every customer's details can be read by counting upwards.</p>
                    </td></tr>
                    <tr><th scope="row">Online payment</th><td>
                        <p><label><input type="radio" name="pay" value="on" <?php checked($o['pay'], 'on'); ?>> <strong>On</strong>: an approved quotation can be paid online (WooCommerce)</label></p>
                        <p><label><input type="radio" name="pay" value="off" <?php checked($o['pay'], 'off'); ?>> Off</label></p>
                        <p class="description" style="margin:0 0 0 24px">Orders are named "Projector repair - job sheet ...". Cash on delivery is never offered; unpaid orders are deleted by themselves. <?php echo function_exists('wc_create_order') ? '' : '<strong style="color:#b32d2e">WooCommerce is not active.</strong>'; ?></p>
                    </td></tr>
                    <tr><th scope="row"><label for="slb_rt_wa">WhatsApp number</label></th><td><input id="slb_rt_wa" name="whatsapp" class="regular-text" value="<?php echo esc_attr($o['whatsapp']); ?>"><p class="description">Digits with country code, e.g. 8801787698268. Shown as "Ask about this repair".</p></td></tr>
                    <tr><th scope="row"><label for="slb_rt_ph">Phone number</label></th><td><input id="slb_rt_ph" name="phone" class="regular-text" value="<?php echo esc_attr($o['phone']); ?>"></td></tr>
                    <tr><th scope="row"><label for="slb_rt_sms">Code SMS text</label></th><td>
                        <textarea id="slb_rt_sms" name="otp_sms" rows="3" class="large-text" maxlength="300"><?php echo esc_textarea($o['otp_sms']); ?></textarea>
                        <p class="description">Sent when a customer searches by mobile number. <code>[otp]</code> = the 4-digit code (required), <code>[min]</code> = minutes it stays valid. Keep it in English letters and under about 120 characters so it stays one SMS.<br>
                        A last line, <code>@<?php echo esc_html((string) wp_parse_url(home_url(), PHP_URL_HOST)); ?> #code</code>, is added by itself: it is what lets the phone fill the code in. Empty the box and save to get the built-in wording back.</p>
                    </td></tr>
                </table>
                <?php submit_button(); ?>
            </form>
            <h2>Connection</h2>
            <ul style="list-style:disc;margin-left:20px">
                <li>ERP key: <?php echo '' !== $this->api_key ? '<strong style="color:#008a20">set</strong>' : '<strong style="color:#b32d2e">missing</strong> (add SLB_ERP_API_KEY to wp-config.php)'; ?></li>
                <li>ERP repair file: <?php
                    if ($erp >= 2) { echo '<strong style="color:#008a20">updated</strong> ("last 4 digits" check and "all repairs of a number" are on)'; }
                    elseif (1 === $erp) { echo '<strong style="color:#996800">old version</strong>. The tracker works, but the "last 4 digits" check and "all repairs of a number" need the new <code>RepairStatusApiController.php</code> on the ERP.'; }
                    else { echo 'not checked yet (run one search on the repair status page)'; }
                ?></li>
                <li>SMS codes: <?php echo $this->otp_available() ? '<strong style="color:#008a20">available</strong> (from the AUN App API plugin)' : '<strong style="color:#996800">not available</strong>: a mobile-number search shows the status only'; ?></li>
            </ul>
        </div>
        <?php
    }

    /* ------------------------------------------------------------------ routes */

    public function register_routes() {
        register_rest_route('slb/v1', '/repair/find', [
            'methods' => 'POST', 'callback' => [$this, 'rest_find'], 'permission_callback' => '__return_true',
        ]);
        register_rest_route('slb/v1', '/repair/quote', [
            'methods' => 'POST', 'callback' => [$this, 'rest_quote'], 'permission_callback' => '__return_true',
        ]);
        register_rest_route('slb/v1', '/repair/pay', [
            'methods' => 'POST', 'callback' => [$this, 'rest_pay'], 'permission_callback' => '__return_true',
        ]);
        register_rest_route('slb/v1', '/repair-image', [
            'methods' => 'GET', 'callback' => [$this, 'rest_image'], 'permission_callback' => '__return_true',
        ]);
        // Pages cached before 2.0 still carry the old script, which calls this.
        register_rest_route('slb/v1', '/repair-status', [
            'methods' => 'GET', 'callback' => [$this, 'rest_legacy'], 'permission_callback' => '__return_true',
        ]);
    }

    /* ------------------------------------------------------------------ small tools */

    /** The visitor's address. A forwarded-IP header is believed only from a real proxy. */
    private function client_ip(): string {
        if (function_exists('aun_sp_client_ip')) { return (string) aun_sp_client_ip(); }
        if (class_exists('AUN_App_OTP') && method_exists('AUN_App_OTP', 'client_ip')) { return (string) AUN_App_OTP::client_ip(); }
        $ip = isset($_SERVER['REMOTE_ADDR']) ? trim((string) $_SERVER['REMOTE_ADDR']) : '';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
    }

    /** True while this visitor is within $limit uses of $what per $seconds (and counts this one). */
    private function allow(string $what, int $limit, int $seconds, string $who = ''): bool {
        $who = '' !== $who ? $who : $this->client_ip();
        $key = 'slb_rt_' . md5($what . '|' . $who . '|' . floor(time() / $seconds));
        $n   = (int) get_transient($key);
        if ($n >= $limit) { return false; }
        set_transient($key, $n + 1, $seconds + 5);
        return true;
    }

    private static function digits(string $s): string {
        return strtr($s, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }

    private static function bn(string $s): string {
        return strtr($s, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }

    /** 01XXXXXXXXX from any spelling of a Bangladeshi mobile number, or ''. */
    public static function local_phone(string $raw): string {
        $d = preg_replace('/\D+/', '', self::digits($raw));
        if (0 === strpos($d, '880')) { $d = substr($d, 2); }
        elseif (10 === strlen($d) && '1' === $d[0]) { $d = '0' . $d; }
        return preg_match('/^01[3-9]\d{8}$/', $d) ? $d : '';
    }

    private static function same_phone(string $a, string $b): bool {
        $a = substr(preg_replace('/\D+/', '', $a), -10);
        $b = substr(preg_replace('/\D+/', '', $b), -10);
        return 10 === strlen($a) && $a === $b;
    }

    /**
     * What did the customer type?
     * @return array{type:string,value:string,alt?:string}  type: job | phone | serial | ''
     */
    public static function detect(string $raw): array {
        $q = trim(self::digits($raw));
        $q = preg_replace('/^(job\s*sheet|job|js|no\.?|#)\s*[:#.]*\s*/i', '', $q);
        if ('' === $q) { return ['type' => '', 'value' => '']; }
        $compact = preg_replace('/[\s\-.]+/', '', $q);

        if ('' !== self::local_phone($q) && preg_match('/^\+?[\d\s\-().]+$/', $q)) {
            return ['type' => 'phone', 'value' => self::local_phone($q)];
        }
        // 2026/0112, 2026-112, 2026 112
        if (preg_match('/^(20\d{2})\s*[\/\\\\\-_.\s]\s*(\d{1,6})$/', $q, $m)) {
            return ['type' => 'job', 'value' => $m[1] . '/' . str_pad($m[2], 4, '0', STR_PAD_LEFT)];
        }
        // 20260112
        if (preg_match('/^(20\d{2})(\d{4})$/', $compact, $m)) {
            return ['type' => 'job', 'value' => $m[1] . '/' . $m[2]];
        }
        // 112: this year's, or last year's when this year has none.
        if (preg_match('/^\d{1,4}$/', $compact)) {
            $y = (int) current_time('Y');
            $n = str_pad($compact, 4, '0', STR_PAD_LEFT);
            return ['type' => 'job', 'value' => $y . '/' . $n, 'alt' => ($y - 1) . '/' . $n];
        }
        // A serial: the 12 digits from the box, or an older lettered one.
        if (preg_match('/^[A-Za-z0-9]{6,30}$/', $compact) && preg_match('/\d/', $compact)) {
            return ['type' => 'serial', 'value' => strtoupper($compact)];
        }
        return ['type' => '', 'value' => ''];
    }

    /* ------------------------------------------------------------------ tokens ("remembered on this phone") */

    private function sign(string $payload): string {
        $b = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
        return $b . '.' . substr(hash_hmac('sha256', $payload, wp_salt('auth') . '|slb-repair'), 0, 32);
    }

    /** @return array{0:string,1:string}|null  [kind j|p, value] of a live token */
    private function read_token(string $token): ?array {
        if (!preg_match('/^([A-Za-z0-9_\-]{4,120})\.([a-f0-9]{32})$/', $token, $m)) { return null; }
        $payload = (string) base64_decode(strtr($m[1], '-_', '+/'));
        if (!hash_equals(substr(hash_hmac('sha256', $payload, wp_salt('auth') . '|slb-repair'), 0, 32), $m[2])) { return null; }
        $p = explode('|', $payload);
        if (3 !== count($p) || (int) $p[2] < time() || !in_array($p[0], ['j', 'p'], true)) { return null; }
        return [$p[0], $p[1]];
    }

    private function job_token(string $job): string { return $this->sign('j|' . $job . '|' . (time() + 60 * DAY_IN_SECONDS)); }
    private function phone_token(string $local): string { return $this->sign('p|' . $local . '|' . (time() + 30 * DAY_IN_SECONDS)); }

    /* ------------------------------------------------------------------ the ERP */

    /**
     * One ERP question, remembered for 2 minutes. While the ERP is failing, nobody waits
     * for it: the last good answer to the same question is used (marked stale), or "down".
     * @return array{ok:bool,code?:string,data?:array,jobs?:array,v?:int,stale?:bool}
     */
    private function erp(array $params, bool $fresh = false): array {
        ksort($params);
        $hash  = md5((string) wp_json_encode($params));
        // The generation changes when a customer answers a quotation: every remembered answer is old then.
        $key   = 'slb_erp_' . $hash . '_' . (int) get_option('slb_erp_gen', 0);
        $stale = self::STALE_PREFIX . $hash;

        $hit = $fresh ? null : get_transient($key);
        if (is_array($hit) && isset($hit['ok'])) { return $hit; }

        $fallback = function () use ($stale) {
            $old = get_transient($stale);
            if (is_array($old) && !empty($old['ok'])) { $old['stale'] = true; return $old; }
            return ['ok' => false, 'code' => 'down'];
        };
        if (get_transient('slb_erp_down')) { return $fallback(); }

        $url = add_query_arg(array_map('rawurlencode', $params), $this->erp_url);
        $attempts = 0; $started = microtime(true); $problem = '';
        do {
            $attempts++;
            $res = wp_remote_get($url, ['headers' => ['X-API-KEY' => $this->api_key, 'Accept' => 'application/json'], 'timeout' => 6]);
            if (is_wp_error($res)) { $problem = $res->get_error_message(); if ($attempts < 2) { usleep(250000); } continue; }
            $problem = '';
            break;
        } while ($attempts < 2);

        $code = '' === $problem ? (int) wp_remote_retrieve_response_code($res) : 0;
        $data = '' === $problem ? json_decode((string) wp_remote_retrieve_body($res), true) : null;

        // Only "here it is" (200) and "no such job" (404) are answers. Anything else is the
        // ERP being unwell: a 500, a refused key, a web page instead of data.
        if ('' === $problem && !is_array($data)) { $problem = 'not JSON (HTTP ' . $code . ')'; }
        if ('' === $problem && ($code >= 500 || 401 === $code || 403 === $code || 429 === $code)) { $problem = 'HTTP ' . $code . ' ' . (string) ($data['message'] ?? ''); }
        if ('' !== $problem) {
            error_log(sprintf('SLB Repair Tracker: ERP problem after %d attempt(s) in %dms: %s', $attempts, (int) ((microtime(true) - $started) * 1000), $problem));
            set_transient('slb_erp_down', 1, 30);
            return $fallback();
        }

        if (200 !== $code || empty($data['success']) || empty($data['data']) || !is_array($data['data'])) {
            $out = ['ok' => false, 'code' => 'not_found'];
            set_transient($key, $out, 45);
            return $out;
        }

        $v = (int) ($data['api_version'] ?? 1);
        if ((int) get_option('slb_repair_erp_v', 0) !== $v) { update_option('slb_repair_erp_v', $v, false); }
        $out = ['ok' => true, 'data' => $data['data'], 'jobs' => (isset($data['jobs']) && is_array($data['jobs'])) ? $data['jobs'] : null, 'v' => $v];
        set_transient($key, $out, 2 * MINUTE_IN_SECONDS);
        set_transient($stale, $out, DAY_IN_SECONDS);
        return $out;
    }

    /** A mobile number's repairs. An ERP without the v2 file needs the number spelled its way. */
    private function erp_phone(string $local): array {
        $r = $this->erp(['search_by' => 'mobile', 'query' => $local, 'all' => '1']);
        if (!empty($r['ok']) || 'down' === ($r['code'] ?? '') || (int) get_option('slb_repair_erp_v', 0) >= 2) { return $r; }
        foreach (['88' . $local, '+88' . $local] as $alt) {
            $r2 = $this->erp(['search_by' => 'mobile', 'query' => $alt, 'all' => '1']);
            if (!empty($r2['ok']) || 'down' === ($r2['code'] ?? '')) { return $r2; }
        }
        return $r;
    }

    /* ------------------------------------------------------------------ SMS code */

    private function otp_available(): bool {
        return class_exists('AUN_App_OTP') && function_exists('aun_app_api_otp_settings');
    }

    private function otp_send(string $local): array {
        $tpl = function ($v) {
            $v = is_array($v) ? $v : [];
            // The last line is the format phone browsers look for (Chrome on Android, Safari
            // on iPhone): with it the code is offered, or filled in, without typing.
            $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
            $v['sms_template'] = self::opts()['otp_sms'] . "\n\n@" . $host . ' #[otp]';
            $v['otp_length']   = 4;
            return $v;
        };
        $opt = defined('AUN_APP_OTP_OPTION') ? AUN_APP_OTP_OPTION : '';
        if ('' !== $opt) { add_filter('option_' . $opt, $tpl, 99); add_filter('default_option_' . $opt, $tpl, 99); }
        $r = AUN_App_OTP::request('88' . $local, '', 'repair');
        if ('' !== $opt) { remove_filter('option_' . $opt, $tpl, 99); remove_filter('default_option_' . $opt, $tpl, 99); }
        return is_array($r) ? $r : ['ok' => false, 'code' => 'failed'];
    }

    /* ------------------------------------------------------------------ what a status means */

    /** @return array{0:int,1:string,2:string,3:string} stage 1-6, tone go|wait|stop|done, English, Bangla */
    private static function status_info(string $name, bool $completed): array {
        $k = strtolower(trim(preg_replace('/\s+/', ' ', str_replace(['–', '—'], '-', $name))));
        $map = [
            'received - inspection pending'       => [1, 'go',   'We have your projector. It is in the queue for inspection.', 'আপনার প্রজেক্টর আমরা পেয়েছি। এটি পরীক্ষার অপেক্ষায় আছে।'],
            'initial testing in progress'         => [2, 'go',   'Our engineer is testing it to find the fault.', 'আমাদের ইঞ্জিনিয়ার সমস্যা খুঁজে বের করতে এটি পরীক্ষা করছেন।'],
            'issue identified - parts diagnosis'  => [2, 'go',   'We found the fault and are working out which parts it needs.', 'সমস্যা ধরা পড়েছে। কোন পার্টস লাগবে তা আমরা ঠিক করছি।'],
            'parts to be ordered'                 => [3, 'wait', 'The part is not in our stock. We will order it from the factory with our next parts order.', 'পার্টসটি আমাদের স্টকে নেই। আমাদের পরবর্তী পার্টস অর্ডারের সাথে ফ্যাক্টরি থেকে আনানো হবে।'],
            'parts requested from factory'        => [3, 'wait', 'We have ordered the part from the factory.', 'ফ্যাক্টরিতে পার্টসের অর্ডার দেওয়া হয়েছে।'],
            'parts awaiting dispatch'             => [3, 'wait', 'The factory is getting the part ready to ship.', 'ফ্যাক্টরি পার্টসটি পাঠানোর জন্য প্রস্তুত করছে।'],
            'parts in transit'                    => [3, 'wait', 'The part is on its way to us.', 'পার্টসটি আমাদের কাছে আসার পথে আছে।'],
            'parts issue - reorder required'      => [3, 'wait', 'The part that arrived was not right, so we ordered it again. This adds some time.', 'যে পার্টস এসেছে সেটি ঠিক ছিল না, তাই আবার অর্ডার করা হয়েছে। এতে কিছুটা বাড়তি সময় লাগবে।'],
            'repair deferred - awaiting parts'    => [3, 'wait', 'The repair is on hold until the part arrives.', 'পার্টস না আসা পর্যন্ত মেরামত অপেক্ষায় আছে।'],
            'repair in progress'                  => [4, 'go',   'Our engineer is repairing your projector.', 'আমাদের ইঞ্জিনিয়ার আপনার প্রজেক্টর মেরামত করছেন।'],
            'parts received - repair in progress' => [4, 'go',   'The part has arrived and the repair is under way.', 'পার্টস এসে গেছে, মেরামতের কাজ চলছে।'],
            'repaired'                            => [4, 'go',   'Your projector is repaired and is going through final checks.', 'আপনার প্রজেক্টর মেরামত হয়েছে, এখন শেষ পরীক্ষা চলছে।'],
            'service only - no repair required'   => [4, 'go',   'It only needed servicing, no parts. Final checks come next.', 'শুধু সার্ভিসিং দরকার ছিল, কোনো পার্টস লাগেনি। এরপর শেষ পরীক্ষা।'],
            'ready for delivery / collection'     => [5, 'go',   'It is ready. We will courier it to you, or you can collect it.', 'এটি প্রস্তুত। আমরা কুরিয়ারে পাঠিয়ে দেব, অথবা আপনি এসে নিয়ে যেতে পারেন।'],
            'delivered / collected'               => [6, 'done', 'It has been returned to you. This repair is complete.', 'প্রজেক্টরটি আপনাকে ফেরত দেওয়া হয়েছে। এই মেরামত সম্পন্ন।'],
            'unrepairable - parts not available'  => [4, 'stop', 'We could not repair it because the part is not available. We will contact you about what happens next.', 'পার্টস না পাওয়ায় এটি মেরামত করা যায়নি। পরবর্তী করণীয় নিয়ে আমরা আপনার সঙ্গে যোগাযোগ করব।'],
            'quotation sent - awaiting approval'  => [2, 'wait', 'We have sent you the cost of the repair. Please approve or decline it.', 'আমরা আপনাকে মেরামতের খরচ পাঠিয়েছি। অনুগ্রহ করে অনুমোদন দিন বা বাতিল করুন।'],
            'repair declined - returned without repair' => [4, 'stop', 'The repair was declined, so we are returning your projector without repair.', 'মেরামত বাতিল করা হয়েছে, তাই আপনার প্রজেক্টর মেরামত ছাড়াই ফেরত দেওয়া হচ্ছে।'],
            'repair not authorized - customer unresponsive' => [2, 'stop', 'We could not get your approval for the repair cost. Please contact us.', 'মেরামতের খরচের জন্য আপনার অনুমোদন পাওয়া যায়নি। অনুগ্রহ করে আমাদের সাথে যোগাযোগ করুন।'],
        ];
        if (isset($map[$k])) { return $map[$k]; }
        // A status added in the ERP later: place it by its words.
        if ($completed || preg_match('/deliver|collect|returned|handed/', $k)) { return [6, 'done', 'This repair is complete.', 'এই মেরামত সম্পন্ন।']; }
        if (preg_match('/unrepair|cancel|reject|declin|not authori/', $k)) { return [4, 'stop', 'This repair could not go ahead. We will contact you about what happens next.', 'এই মেরামত এগোনো যায়নি। পরবর্তী করণীয় নিয়ে আমরা যোগাযোগ করব।']; }
        if (false !== strpos($k, 'ready')) { return [5, 'go', 'It is ready for you.', 'এটি আপনার জন্য প্রস্তুত।']; }
        if (preg_match('/quot|approv|estimate/', $k)) { return [2, 'wait', 'We are waiting for your answer to the repair cost.', 'মেরামতের খরচ নিয়ে আমরা আপনার উত্তরের অপেক্ষায় আছি।']; }
        if (false !== strpos($k, 'part')) { return [3, 'wait', 'We are waiting for a part.', 'আমরা পার্টসের অপেক্ষায় আছি।']; }
        if (false !== strpos($k, 'repair')) { return [4, 'go', 'The repair is under way.', 'মেরামতের কাজ চলছে।']; }
        if (preg_match('/test|diagnos|inspect|issue/', $k)) { return [2, 'go', 'We are checking your projector.', 'আমরা আপনার প্রজেক্টর পরীক্ষা করছি।']; }
        return [1, 'go', 'We have your projector.', 'আপনার প্রজেক্টর আমাদের কাছে আছে।'];
    }

    /** The ERP names its statuses in English; on the Bangla page the known ones are shown in Bangla. */
    private static function status_name(string $name, string $lang): string {
        if ('bn' !== $lang) { return $name; }
        $k = strtolower(trim(preg_replace('/\s+/', ' ', str_replace(['–', '—'], '-', $name))));
        $bn = [
            'received - inspection pending'       => 'গ্রহণ করা হয়েছে – পরীক্ষার অপেক্ষায়',
            'initial testing in progress'         => 'প্রাথমিক পরীক্ষা চলছে',
            'issue identified - parts diagnosis'  => 'সমস্যা শনাক্ত – পার্টস নির্ণয়',
            'parts to be ordered'                 => 'পার্টস অর্ডার করা হবে',
            'parts requested from factory'        => 'ফ্যাক্টরিতে পার্টসের অর্ডার দেওয়া হয়েছে',
            'parts awaiting dispatch'             => 'পার্টস পাঠানোর অপেক্ষায়',
            'parts in transit'                    => 'পার্টস আসার পথে',
            'parts issue - reorder required'      => 'পার্টসে সমস্যা – আবার অর্ডার',
            'repair deferred - awaiting parts'    => 'মেরামত স্থগিত – পার্টসের অপেক্ষায়',
            'repair in progress'                  => 'মেরামত চলছে',
            'parts received - repair in progress' => 'পার্টস এসেছে – মেরামত চলছে',
            'repaired'                            => 'মেরামত সম্পন্ন',
            'service only - no repair required'   => 'শুধু সার্ভিসিং – মেরামত লাগেনি',
            'ready for delivery / collection'     => 'ডেলিভারি / সংগ্রহের জন্য প্রস্তুত',
            'delivered / collected'               => 'ডেলিভারি / সংগ্রহ সম্পন্ন',
            'unrepairable - parts not available'  => 'মেরামত সম্ভব নয় – পার্টস নেই',
            'quotation sent - awaiting approval'  => 'কোটেশন পাঠানো হয়েছে – অনুমোদনের অপেক্ষায়',
            'repair declined - returned without repair' => 'মেরামত বাতিল – মেরামত ছাড়া ফেরত',
            'repair not authorized - customer unresponsive' => 'মেরামতের অনুমোদন পাওয়া যায়নি',
        ];
        return $bn[$k] ?? $name;
    }

    /** "2026-08-21 20:31:02" -> "21 Aug 2026, 8:31 pm" (the ERP's own clock: no timezone shifting). */
    private static function pretty_date(string $raw, string $lang, bool $time = true): string {
        $raw = trim($raw);
        if ('' === $raw || 0 === strpos($raw, '0000')) { return ''; }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/', $raw, $m)) { return $raw; }
        $en = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $bn = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
        $mi = max(0, min(11, (int) $m[2] - 1));
        $has_time = $time && isset($m[4]) && !('00' === $m[4] && '00' === $m[5]);
        $h = isset($m[4]) ? (int) $m[4] : 0;
        $h12 = 0 === $h % 12 ? 12 : $h % 12;
        if ('bn' === $lang) {
            $part = $h < 4 ? 'রাত' : ($h < 12 ? 'সকাল' : ($h < 15 ? 'দুপুর' : ($h < 18 ? 'বিকাল' : ($h < 20 ? 'সন্ধ্যা' : 'রাত'))));
            return self::bn((string) (int) $m[3]) . ' ' . $bn[$mi] . ' ' . self::bn($m[1]) . ($has_time ? ', ' . $part . ' ' . self::bn($h12 . ':' . $m[5]) : '');
        }
        return (int) $m[3] . ' ' . $en[$mi] . ' ' . $m[1] . ($has_time ? ', ' . $h12 . ':' . $m[5] . ($h < 12 ? ' am' : ' pm') : '');
    }

    /** Phone numbers and emails typed into a note are not for a stranger's eyes. */
    private static function hide_contacts(string $note): string {
        $note = preg_replace_callback('/(?<![\dA-Za-z])(\+?8{0,2}0?1[3-9](?:[\s\-]?\d){8})(?![\dA-Za-z])/', function ($m) {
            $d = preg_replace('/\D+/', '', $m[1]);
            return substr($d, 0, strlen($d) - 8) . '•••••' . substr($d, -3);
        }, $note);
        return (string) preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '•••@•••', (string) $note);
    }

    private function image_url(string $file, int $w, string $dir = ''): string {
        // $dir 'img' = the ERP's product-picture folder; '' = job sheet / variation media.
        $sig = substr(hash_hmac('sha256', ('img' === $dir ? 'img/' : '') . $file, wp_salt('auth') . '|slb-repair-img'), 0, 24);
        $q   = ['f' => rawurlencode($file), 'w' => $w, 'sig' => $sig];
        if ('img' === $dir) { $q['d'] = 'img'; }
        return add_query_arg($q, rest_url('slb/v1/repair-image'));
    }

    /** A part's picture from the ERP as a small signed thumbnail address, or ''. */
    private function part_image(string $url): string {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $file = rawurldecode(basename($path));
        if ('' === $file || !preg_match('/\.(jpe?g|png|webp|gif)$/i', $file)) { return ''; }
        if (false !== strpos($path, '/uploads/img/')) { return $this->image_url($file, 120, 'img'); }
        if (false !== strpos($path, '/uploads/media/')) { return $this->image_url($file, 120); }
        return '';
    }

    /** The ERP's record as the browser gets it. $full = this visitor proved it is theirs. */
    private function shape(array $d, bool $full, string $lang): array {
        $done   = !empty($d['status_completed']);
        $info   = self::status_info((string) ($d['status'] ?? ''), $done);
        $serial = (string) ($d['serial_number'] ?? '');
        $log    = [];
        foreach ((array) ($d['activities'] ?? []) as $a) {
            $status = trim((string) ($a['status'] ?? ''));
            if ('' === $status && preg_match('/"(.+)"/u', (string) ($a['action'] ?? ''), $m)) { $status = $m[1]; }
            if ('' === $status) { $status = trim((string) ($a['action'] ?? '')); }
            $note = trim((string) ($a['note'] ?? ''));
            $log[] = [
                'at'     => self::pretty_date((string) ($a['date'] ?? ''), $lang),
                'status' => self::status_name($status, $lang),
                'by'     => trim((string) ($a['by'] ?? '')),
                'note'   => $full ? $note : self::hide_contacts($note),
            ];
        }
        $cost = (float) ($d['estimated_cost'] ?? 0);
        $out = [
            'view'      => $full ? 'full' : 'public',
            'no'        => (string) ($d['job_sheet_no'] ?? ''),
            'status'    => self::status_name((string) ($d['status'] ?? ''), $lang),
            'color'     => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($d['status_color'] ?? '')) ? (string) $d['status_color'] : '',
            'stage'     => $done ? 6 : $info[0],
            'tone'      => $done ? 'done' : $info[1],
            'explain'   => 'bn' === $lang ? $info[3] : $info[2],
            'model'     => (string) ($d['device_model'] ?? ''),
            'serial'    => $full ? $serial : (strlen($serial) > 4 ? '••••' . substr($serial, -4) : ('' !== $serial ? '••••' : '')),
            'received'  => self::pretty_date((string) ($d['created_at'] ?? ''), $lang),
            'due'       => $done ? '' : self::pretty_date((string) ($d['delivery_date'] ?? ''), $lang, false),
            'warranty'  => trim((string) ($d['warranty'] ?? '')),
            'accessories' => trim((string) ($d['accessories_received'] ?? '')),
            'problems'  => array_values(array_filter(array_map('strval', (array) ($d['problem_reported'] ?? [])), 'strlen')),
            'log'       => $log,
        ];
        // The parts added on the job sheet in the ERP ("Add parts").
        $out['parts'] = [];
        foreach ((array) ($d['parts_used'] ?? []) as $part) {
            $name = trim((string) ($part['name'] ?? ''));
            $qty  = (float) ($part['quantity'] ?? 0);
            if ('' === $name || $qty <= 0) { continue; }
            $q = rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');
            // The ERP's "Add parts" list also holds service lines ("Service Charge - Free").
            $kind = preg_match('/\b(service|servicing|charges?|labou?r|fees?|repairing)\b/i', $name) ? 'service' : 'part';
            $out['parts'][] = ['name' => $name, 'qty' => 'bn' === $lang ? self::bn($q) : $q, 'kind' => $kind,
                // A service charge keeps its own icon even when the ERP product has a picture.
                'img' => 'service' === $kind ? '' : $this->part_image((string) ($part['image'] ?? ''))];
        }
        // The repair quotation: the owner gets it to answer; a stranger only learns that one waits.
        $q     = (isset($d['quote']) && is_array($d['quote'])) ? $d['quote'] : null;
        $state = $q && in_array($q['state'] ?? '', ['waiting', 'approved', 'declined', 'cancelled'], true) ? (string) $q['state'] : '';
        if ('' !== $state && $full) {
            $lines = [];
            foreach ((array) ($q['lines'] ?? []) as $l) {
                $name = trim((string) ($l['name'] ?? ''));
                if ('' === $name) { continue; }
                $qs   = rtrim(rtrim(number_format((float) ($l['qty'] ?? 0), 2, '.', ''), '0'), '.');
                $kind = preg_match('/\b(service|servicing|charges?|labou?r|fees?|repairing)\b/i', $name) ? 'service' : 'part';
                $lines[] = ['name' => $name, 'qty' => 'bn' === $lang ? self::bn($qs) : $qs, 'each' => self::money((float) ($l['unit_price'] ?? 0), $lang),
                    'total' => self::money((float) ($l['total'] ?? 0), $lang), 'covered' => !empty($l['covered']), 'kind' => $kind,
                    'img' => 'service' === $kind ? '' : $this->part_image((string) ($l['image'] ?? ''))];
            }
            $out['quote'] = ['id' => (int) ($q['id'] ?? 0), 'state' => $state, 'lines' => $lines, 'total' => self::money((float) ($q['total'] ?? 0), $lang),
                'note' => trim((string) ($q['note'] ?? '')), 'sent' => self::pretty_date((string) ($q['sent_at'] ?? ''), $lang),
                'decided' => self::pretty_date((string) ($q['decided_at'] ?? ''), $lang),
                'by' => self::pretty_date((string) ($q['deadline'] ?? ''), $lang, false), 'via' => (string) ($q['via'] ?? '')];
            $out['quote']['payon'] = $this->pay_on();
            // a newer quotation the customer declined: their earlier approval (this one) still stands
            $nw = (isset($q['declined_newer']) && is_array($q['declined_newer'])) ? $q['declined_newer'] : null;
            if ($nw && 'approved' === $state) {
                $out['quote']['newer'] = ['no' => (int) ($nw['no'] ?? 0), 'total' => self::money((float) ($nw['total'] ?? 0), $lang),
                    'when' => self::pretty_date((string) ($nw['decided_at'] ?? ''), $lang)];
            }
            // the approved repair could not be done (ERP "Repair not done")
            if ('cancelled' === $state) {
                $nd = (isset($q['not_done']) && is_array($q['not_done'])) ? $q['not_done'] : [];
                $out['quote']['nd'] = ['why' => in_array($nd['reason'] ?? '', ['parts', 'unrepairable', 'customer'], true) ? (string) $nd['reason'] : 'other',
                    'note' => trim((string) ($nd['note'] ?? '')), 'when' => self::pretty_date((string) ($nd['at'] ?? ''), $lang)];
            }
            if ('approved' === $state && $this->pay_on()) { $out['quote']['pay'] = $this->pay_view($d, $lang); }
            if (in_array($state, ['declined', 'cancelled'], true) && $this->pay_on()) {
                $pv = $this->pay_view($d, $lang);
                // the payments made, and what the ERP says is due back (shown even if this site's orders are gone)
                if ($pv['rows'] || '' !== $pv['refund']) { $out['quote']['pay'] = ['open' => false, 'reason' => 'declined', 'rows' => $pv['rows'], 'refund' => $pv['refund']]; }
            }
        } elseif ('waiting' === $state) {
            $out['quote'] = ['waiting' => true];
        }
        if ($full) {
            $out['name']  = (string) ($d['customer_name'] ?? '');
            $out['order'] = trim((string) ($d['order_number'] ?? ''));
            $out['cost']  = $cost > 0 ? ('৳ ' . ('bn' === $lang ? self::bn(number_format($cost)) : number_format($cost))) : '';
            $out['photos'] = [];
            foreach ((array) ($d['documents'] ?? []) as $url) {
                $file = basename((string) wp_parse_url((string) $url, PHP_URL_PATH));
                if (preg_match('/\.(jpe?g|png|webp|gif)$/i', $file)) {
                    $out['photos'][] = ['t' => $this->image_url($file, 360), 'f' => $this->image_url($file, 1600)];
                }
            }
        }
        return $out;
    }

    /** 2350.5 -> "৳ 2,350.50", 2000 -> "৳ 2,000" (Bangla digits on the Bangla page). */
    private static function money(float $n, string $lang): string {
        $n = round($n, 2);
        $s = number_format($n, floor($n) == $n ? 0 : 2);
        return '৳ ' . ('bn' === $lang ? self::bn($s) : $s);
    }

    private static function msg(string $code, string $lang): string {
        $m = [
            'invalid'      => ['Enter your job sheet number (like 2026/0112), your mobile number, or the serial number from the box.', 'আপনার জব শিট নম্বর (যেমন 2026/0112), মোবাইল নম্বর অথবা বক্সের সিরিয়াল নম্বর লিখুন।'],
            'not_found'    => ['We could not find a repair with that number.', 'এই নম্বরে কোনো মেরামত পাওয়া যায়নি।'],
            'rate'         => ['Too many searches. Please wait a minute and try again.', 'অনেকবার খোঁজা হয়েছে। এক মিনিট পর আবার চেষ্টা করুন।'],
            'down'         => ['Our repair system is not answering right now. Please try again in a few minutes.', 'আমাদের রিপেয়ার সিস্টেম এই মুহূর্তে সাড়া দিচ্ছে না। কয়েক মিনিট পর আবার চেষ্টা করুন।'],
            'otp_wrong'    => ['That code is not right. Please check the SMS and try again.', 'কোডটি সঠিক নয়। SMS দেখে আবার চেষ্টা করুন।'],
            'otp_expired'  => ['That code has expired. Please ask for a new one.', 'কোডটির মেয়াদ শেষ। নতুন কোড নিন।'],
            'otp_locked'   => ['Too many wrong codes. Please ask for a new one.', 'অনেকবার ভুল কোড দেওয়া হয়েছে। নতুন কোড নিন।'],
            'otp_limit'    => ['Too many codes were sent to this number today. Please use your job sheet number instead.', 'আজ এই নম্বরে অনেকগুলো কোড পাঠানো হয়েছে। জব শিট নম্বর দিয়ে খুঁজুন।'],
            'otp_failed'   => ['We could not send the SMS. Please try again, or use your job sheet number.', 'SMS পাঠানো যায়নি। আবার চেষ্টা করুন, অথবা জব শিট নম্বর দিয়ে খুঁজুন।'],
            'last4_wrong'  => ['Those digits do not match the mobile number on this repair.', 'এই সংখ্যাগুলো এই মেরামতের মোবাইল নম্বরের সঙ্গে মিলছে না।'],
            'last4_locked' => ['Too many wrong tries. Please try again in an hour, or search with your mobile number.', 'অনেকবার ভুল হয়েছে। এক ঘণ্টা পর চেষ্টা করুন, অথবা মোবাইল নম্বর দিয়ে খুঁজুন।'],
            'verify'       => ['Please confirm this is your repair first: open the link in our SMS, or search with your mobile number.', 'আগে নিশ্চিত করুন এটি আপনার মেরামত: আমাদের SMS-এর লিংকটি খুলুন, অথবা মোবাইল নম্বর দিয়ে খুঁজুন।'],
            'quote_failed' => ['We could not save your answer. Please try again, or call us.', 'আপনার উত্তর সংরক্ষণ করা যায়নি। আবার চেষ্টা করুন, অথবা আমাদের কল করুন।'],
            'quote_ok'     => ['Thank you! Your approval is saved. We are going ahead with the repair.', 'ধন্যবাদ! আপনার অনুমোদন সংরক্ষণ হয়েছে। আমরা মেরামতের কাজ এগিয়ে নিচ্ছি।'],
            'quote_no'     => ['Your answer is saved. Our team will contact you about your projector.', 'আপনার উত্তর সংরক্ষণ হয়েছে। আপনার প্রজেক্টরের বিষয়ে আমাদের টিম যোগাযোগ করবে।'],
            'quote_replaced' => ['We have just updated this quotation. Please look at the new one below.', 'আমরা এইমাত্র কোটেশনটি হালনাগাদ করেছি। অনুগ্রহ করে নিচের নতুনটি দেখুন।'],
            'quote_already'  => ['This quotation was already answered.', 'এই কোটেশনের উত্তর আগেই দেওয়া হয়েছে।'],
            'quote_closed'   => ['This repair is already complete, so the quotation can no longer be answered. Please contact us.', 'এই মেরামত ইতিমধ্যে সম্পন্ন, তাই এই কোটেশনের উত্তর আর দেওয়া যাবে না। অনুগ্রহ করে আমাদের সাথে যোগাযোগ করুন।'],
            'pay_off'      => ['Online payment is not available for this repair right now. You can pay when you collect your projector.', 'এই মেরামতের জন্য এই মুহূর্তে অনলাইন পেমেন্ট নেই। প্রজেক্টর নেওয়ার সময় পেমেন্ট করতে পারবেন।'],
            'pay_closed'   => ['This repair is already complete, so it can no longer be paid online. Please contact us.', 'এই মেরামত ইতিমধ্যে সম্পন্ন, তাই এখন আর অনলাইনে পেমেন্ট করা যাবে না। অনুগ্রহ করে আমাদের সাথে যোগাযোগ করুন।'],
            'pay_paid'     => ['This repair is already paid. Thank you!', 'এই মেরামতের পেমেন্ট আগেই হয়ে গেছে। ধন্যবাদ!'],
            'pay_checking' => ['Your payment is being checked. Please wait before paying again.', 'আপনার পেমেন্ট যাচাই করা হচ্ছে। আবার পেমেন্ট করার আগে অপেক্ষা করুন।'],
            'pay_address'  => ['Please enter your name, a valid mobile number, the full address and the district.', 'অনুগ্রহ করে নাম, সঠিক মোবাইল নম্বর, পূর্ণ ঠিকানা ও জেলা লিখুন।'],
            'pay_busy'     => ['Your payment is already being prepared. Please wait a few seconds and try again.', 'আপনার পেমেন্ট প্রস্তুত হচ্ছে। কয়েক সেকেন্ড পর আবার চেষ্টা করুন।'],
            'pay_failed'   => ['We could not open the payment page. Please try again, or call us.', 'পেমেন্ট পেজ খোলা যায়নি। আবার চেষ্টা করুন, অথবা আমাদের কল করুন।'],
            'pay_changed'  => ['The amount for this repair has changed. Please start the payment again from your repair page.', 'এই মেরামতের খরচ বদলে গেছে। অনুগ্রহ করে আপনার মেরামতের পেজ থেকে আবার পেমেন্ট শুরু করুন।'],
            'pay_down'     => ['We cannot check this payment right now. Please try again in a few minutes.', 'এই মুহূর্তে পেমেন্টটি যাচাই করা যাচ্ছে না। কয়েক মিনিট পর আবার চেষ্টা করুন।'],
        ];
        return isset($m[$code]) ? $m[$code]['bn' === $lang ? 1 : 0] : '';
    }

    private function fail(string $code, string $lang, array $extra = [], int $http = 200): WP_REST_Response {
        $res = new WP_REST_Response(array_merge(['ok' => false, 'code' => $code, 'message' => self::msg($code, $lang)], $extra), $http);
        $res->header('Cache-Control', 'no-store, private');
        return $res;
    }

    private function good(array $body): WP_REST_Response {
        $res = new WP_REST_Response(array_merge(['ok' => true], $body), 200);
        $res->header('Cache-Control', 'no-store, private');
        return $res;
    }

    /* ------------------------------------------------------------------ the search */

    public function rest_find(WP_REST_Request $request) {
        $p    = (array) $request->get_json_params();
        $lang = (isset($p['lang']) && 'bn' === $p['lang']) ? 'bn' : 'en';

        if (!$this->allow('find', 12, 60) || !$this->allow('find-h', 80, HOUR_IN_SECONDS) || !$this->allow('find-d', 250, DAY_IN_SECONDS)) {
            return $this->fail('rate', $lang, [], 429);
        }

        $found = self::detect(substr((string) ($p['q'] ?? ''), 0, 60));
        if ('' === $found['type']) { return $this->fail('invalid', $lang); }

        // What this visitor can already prove (remembered on their phone).
        $jobs_ok = []; $phones_ok = [];
        foreach (array_slice((array) ($p['tok'] ?? []), 0, 10) as $t) {
            $r = is_string($t) ? $this->read_token($t) : null;
            if ($r) { if ('j' === $r[0]) { $jobs_ok[] = $r[1]; } else { $phones_ok[] = $r[1]; } }
        }
        $open = 'open' === self::opts()['privacy'];

        if ('phone' === $found['type']) {
            return $this->find_by_phone($found['value'], $p, $lang, $open, $phones_ok);
        }

        // A job sheet number or a serial number.
        if ('job' === $found['type']) {
            $r = $this->erp(['search_by' => 'job_sheet', 'query' => $found['value']]);
            if (empty($r['ok']) && 'not_found' === ($r['code'] ?? '') && !empty($found['alt'])) {
                $r = $this->erp(['search_by' => 'job_sheet', 'query' => $found['alt']]);
            }
        } else {
            $r = $this->erp(['search_by' => 'serial', 'query' => $found['value']]);
        }
        if (empty($r['ok'])) { return $this->fail('down' === ($r['code'] ?? '') ? 'down' : 'not_found', $lang, ['kind' => $found['type']]); }

        $d      = $r['data'];
        $job    = (string) ($d['job_sheet_no'] ?? '');
        $mobile = (string) ($d['customer_mobile'] ?? '');
        $can4   = strlen(preg_replace('/\D+/', '', $mobile)) >= 8;   // the v2 ERP file sends it
        $token  = '';
        $full   = $open;

        if (!$full && in_array($job, $jobs_ok, true)) { $full = true; }
        if (!$full && $can4) {
            foreach ($phones_ok as $ph) { if (self::same_phone($ph, $mobile)) { $full = true; break; } }
        }
        // The SMS link carries the serial as well as the job number: two things only the owner has.
        $sn = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', self::digits((string) ($p['sn'] ?? ''))));
        if (!$full && 'job' === $found['type'] && strlen($sn) >= 6 && $sn === strtoupper((string) ($d['serial_number'] ?? ''))) {
            $full = true; $token = $this->job_token($job);
        }
        $last4 = preg_replace('/\D+/', '', self::digits((string) ($p['last4'] ?? '')));
        if (!$full && '' !== $last4) {
            if (!$can4 || 4 !== strlen($last4)) { return $this->fail('last4_wrong', $lang); }
            $tries = 'slb_rt_l4_' . md5($job);
            $n     = (int) get_transient($tries);
            if ($n >= 5 || !$this->allow('l4', 20, HOUR_IN_SECONDS)) { return $this->fail('last4_locked', $lang); }
            if (hash_equals(substr(preg_replace('/\D+/', '', $mobile), -4), $last4)) {
                $full = true; $token = $this->job_token($job);
            } else {
                set_transient($tries, $n + 1, HOUR_IN_SECONDS);
                return $this->fail('last4_wrong', $lang, ['left' => max(0, 4 - $n)]);
            }
        }

        $gate = ['last4' => $can4, 'otp' => $this->otp_available()];
        if (!$full) {
            // Somebody reading one job after another is not a customer: after a few
            // different jobs from one address, a number alone shows nothing more.
            $seen_key = 'slb_rt_seen_' . md5($this->client_ip() . '|' . current_time('Y-m-d'));
            $seen     = get_transient($seen_key);
            $seen     = is_array($seen) ? $seen : [];
            $mark     = md5($job);
            if (!in_array($mark, $seen, true)) {
                if (count($seen) >= 6) { return $this->good(['kind' => $found['type'], 'confirm' => true, 'no' => $job, 'gate' => $gate]); }
                $seen[] = $mark;
                set_transient($seen_key, $seen, DAY_IN_SECONDS);
            }
        }

        $body = ['kind' => $found['type'], 'job' => $this->shape($d, $full, $lang), 'stale' => !empty($r['stale'])];
        if (!$full) { $body['gate'] = $gate; }
        if ('' !== $token) { $body['token'] = $token; }
        return $this->good($body);
    }

    /* ------------------------------------------------------------------ online payment (WooCommerce) */

    private function pay_on(): bool {
        return 'on' === self::opts()['pay'] && function_exists('wc_create_order') && function_exists('wc_get_order') && '' !== $this->api_key;
    }

    private function pay_hooks(): void {
        add_action('before_woocommerce_init', function () {
            if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
            }
        });
        add_action('woocommerce_order_status_changed', [$this, 'pay_status_changed'], 10, 4);
        add_action('woocommerce_order_refunded', [$this, 'pay_refunded'], 10, 2);
        // paid = "processing", whatever another plugin prefers (only the repair moves it on)
        add_filter('woocommerce_payment_complete_order_status', [$this, 'pay_processing'], 99, 3);
        add_filter('woocommerce_available_payment_gateways', [$this, 'pay_gateways'], 99);
        add_action('before_woocommerce_pay', [$this, 'pay_page_box']);
        add_action('woocommerce_before_pay_action', [$this, 'pay_before_action']);
        add_filter('rest_pre_dispatch', [$this, 'pay_store_api_guard'], 10, 3);
        add_action('woocommerce_thankyou', [$this, 'pay_thankyou'], 5);
        add_filter('woocommerce_thankyou_order_received_text', [$this, 'pay_thankyou_text'], 10, 2);
        // the customer hears from the ERP: shop-wide SMS plugins and WooCommerce's emails stay quiet
        add_action('woocommerce_order_status_changed', [$this, 'pay_mute_start'], -PHP_INT_MAX, 4);
        add_action('woocommerce_order_status_changed', [$this, 'pay_mute_end'], PHP_INT_MAX, 4);
        foreach (['customer_processing_order', 'customer_completed_order', 'customer_on_hold_order', 'customer_invoice', 'customer_refunded_order', 'customer_failed_order'] as $e) {
            add_filter('woocommerce_email_enabled_' . $e, [$this, 'pay_mute_email'], 99, 2);
        }
        add_action('slb_rt_pay_cron', [$this, 'pay_cron']);
        add_action('slb_rt_pay_drop', [$this, 'pay_drop'], 10, 1);
        add_action('init', function () {
            if (function_exists('wc_get_order') && !wp_next_scheduled('slb_rt_pay_cron')) { wp_schedule_event(time() + 300, 'hourly', 'slb_rt_pay_cron'); }
        });
        if (is_admin()) {
            add_action('admin_notices', [$this, 'pay_due_notice']);
            add_filter('manage_edit-shop_order_columns', [$this, 'pay_column']);
            add_action('manage_shop_order_posts_custom_column', [$this, 'pay_column_value'], 10, 2);
            add_filter('manage_woocommerce_page_wc-orders_columns', [$this, 'pay_column']);
            add_action('manage_woocommerce_page_wc-orders_custom_column', [$this, 'pay_column_value'], 10, 2);
        }
    }

    public static function pay_is_ours($order): bool {
        return ($order instanceof WC_Order) && self::PAY_VIA === $order->get_created_via() && '' !== (string) $order->get_meta('_slb_rt_job');
    }

    /**
     * MIGHT money have arrived? (a later status may hide it; a transaction id may be set by a
     * gateway early). The guard against deleting / cancelling: never touch an order this is true of.
     */
    public static function pay_has_been_paid($order): bool {
        if (!($order instanceof WC_Order)) { return false; }
        return self::pay_money_in($order) || '' !== trim((string) $order->get_transaction_id()) || $order->has_status('on-hold');
    }

    /** Money DID arrive (WooCommerce's paid status, or the date it was paid): what is counted and shown. */
    public static function pay_money_in($order): bool {
        return ($order instanceof WC_Order) && ($order->is_paid() || (bool) $order->get_date_paid());
    }

    /** Cancel (never delete at once) an unpaid order: a payment finishing at the gateway still lands on it. */
    private function pay_retire($o, string $why): void {
        if (self::pay_is_ours($o) && !self::pay_has_been_paid($o) && $o->has_status(['pending', 'failed'])) { $o->update_status('cancelled', $why); }
    }

    /**
     * This site's orders for a job sheet (any status but trash), oldest first. Read from the order
     * meta table WooCommerce uses (HPOS wc_orders_meta, or postmeta): wc_get_orders() IGNORES a
     * meta_query on the classic posts storage and would answer with the newest orders of the shop.
     */
    private function pay_orders(string $job): array {
        global $wpdb;
        if ('' === $job || !function_exists('wc_get_order')) { return []; }
        $hpos = class_exists('\Automattic\WooCommerce\Utilities\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        $ids  = $hpos
            ? $wpdb->get_col($wpdb->prepare("SELECT order_id FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key = '_slb_rt_job' AND meta_value = %s", $job))
            : $wpdb->get_col($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_slb_rt_job' AND meta_value = %s", $job));
        $out = [];
        foreach (array_unique(array_map('intval', (array) $ids)) as $id) {
            $o = wc_get_order($id);
            if (self::pay_is_ours($o) && 'trash' !== $o->get_status()) { $out[$id] = $o; }
        }
        ksort($out);
        return array_values($out);
    }

    /** Money received online for a job sheet (gross: a refund is the team's decision, it never re-opens "Pay"). */
    private function pay_net(string $job): float {
        $n = 0.0;
        foreach ($this->pay_orders($job) as $o) {
            if (self::pay_money_in($o)) { $n += (float) $o->get_total(); }
        }
        return round($n, 2);
    }

    /** An order the gateway put on hold (checking it): no second payment meanwhile. */
    private function pay_checking(string $job): bool {
        foreach ($this->pay_orders($job) as $o) {
            if ($o->has_status('on-hold') && !self::pay_money_in($o)) { return true; }
        }
        return false;
    }

    /**
     * Can this job sheet be paid online now, and how much? From the ERP's (fresh) answer: the
     * latest quotation approved, the job sheet not complete; the amount = its total minus what this
     * site's own orders took (never waits for the ERP to record a payment).
     */
    private function pay_state(array $d): array {
        $q   = (isset($d['quote']) && is_array($d['quote'])) ? $d['quote'] : null;
        $job = (string) ($d['job_sheet_no'] ?? '');
        if (!$this->pay_on() || !$q || !array_key_exists('pay', $q) || '' === $job) {
            return ['open' => false, 'reason' => 'off', 'balance' => 0.0, 'paid' => 0.0, 'total' => 0.0, 'quote' => 0, 'quote_no' => 0];
        }
        $paid     = $this->pay_net($job);
        $total    = round((float) ($q['total'] ?? 0), 2);
        $approved = 'approved' === ($q['state'] ?? '');
        $balance  = $approved ? round(max(0, $total - $paid), 2) : 0.0;
        $reason   = !$approved ? 'not_approved' : (!empty($d['status_completed']) ? 'complete' : ($balance <= 0 ? ($total <= 0 ? 'nothing' : 'paid') : ($this->pay_checking($job) ? 'checking' : '')));
        return ['open' => '' === $reason, 'reason' => $reason, 'balance' => $balance, 'paid' => $paid, 'total' => $total,
            'quote' => (int) ($q['id'] ?? 0), 'quote_no' => (int) ($q['no'] ?? 0)];
    }

    /** The payment part of an approved quotation, for its owner's page. */
    private function pay_view(array $d, string $lang): array {
        $st   = $this->pay_state($d);
        $job  = (string) ($d['job_sheet_no'] ?? '');
        $rows = [];
        $addr = [];
        foreach ($this->pay_orders($job) as $o) {
            if (!self::pay_money_in($o)) { continue; }
            $when   = $o->get_date_paid() ?: $o->get_date_created();
            $rows[] = ['what' => 'paid', 'amount' => self::money((float) $o->get_total(), $lang), 'no' => (string) $o->get_order_number(),
                'at' => $when ? self::pretty_date($when->date('Y-m-d H:i:s'), $lang) : ''];
            foreach ($o->get_refunds() as $rf) {
                $rw     = $rf->get_date_created();
                $rows[] = ['what' => 'refunded', 'amount' => self::money(abs((float) $rf->get_amount()), $lang), 'no' => '', 'at' => $rw ? self::pretty_date($rw->date('Y-m-d H:i:s'), $lang) : ''];
            }
            $a = json_decode((string) $o->get_meta('_slb_rt_address'), true);
            if (is_array($a)) { $addr = $a; }
        }
        if (!$addr) {
            // the ERP's own record of the customer: their name, mobile and address (owner only)
            $addr = ['name' => (string) ($d['customer_name'] ?? ''), 'phone' => self::local_phone((string) ($d['customer_mobile'] ?? '')),
                'line' => (string) ($d['customer_address'] ?? ''), 'city' => (string) ($d['customer_city'] ?? '')];
        }
        // money the ERP says we owe back (paid more than approved, or paid and then declined)
        $due = (float) ((isset($d['quote']['pay']) && is_array($d['quote']['pay'])) ? ($d['quote']['pay']['refund_due'] ?? 0) : 0);
        return ['open' => $st['open'], 'reason' => $st['reason'], 'balance' => self::money($st['balance'], $lang),
            'paid' => $st['paid'] > 0 ? self::money($st['paid'], $lang) : '', 'rows' => $rows, 'refund' => $due > 0 ? self::money($due, $lang) : '',
            'addr' => array_map('strval', array_intersect_key($addr + ['name' => '', 'phone' => '', 'line' => '', 'city' => ''], ['name' => 1, 'phone' => 1, 'line' => 1, 'city' => 1]))];
    }

    /** "Pay online": the owner's delivery address, then ONE order for what is left to pay. */
    public function rest_pay(WP_REST_Request $request) {
        $p    = (array) $request->get_json_params();
        $lang = (isset($p['lang']) && 'bn' === $p['lang']) ? 'bn' : 'en';
        if (!$this->allow('pay', 15, HOUR_IN_SECONDS)) { return $this->fail('rate', $lang, [], 429); }
        if (!$this->pay_on()) { return $this->fail('pay_off', $lang); }
        $found = self::detect(substr((string) ($p['q'] ?? ''), 0, 60));
        if ('job' !== $found['type']) { return $this->fail('invalid', $lang); }

        // Now, not from the 2-minute memory (and never an old copy while the ERP is down).
        $r = $this->erp(['search_by' => 'job_sheet', 'query' => $found['value']], true);
        if (empty($r['ok']) || !empty($r['stale'])) { return $this->fail('not_found' === ($r['code'] ?? '') ? 'not_found' : 'down', $lang); }
        $d = $r['data'];
        if (!$this->owner_of($d, $p)) { return $this->fail('verify', $lang); }

        $addr = self::pay_address((isset($p['address']) && is_array($p['address'])) ? $p['address'] : []);
        if (!$addr) { return $this->fail('pay_address', $lang); }
        // where the thank-you page leads back to: this site's own page only
        $back = esc_url_raw((string) ($p['back'] ?? ''));
        if ('' === $back || (string) wp_parse_url($back, PHP_URL_HOST) !== (string) wp_parse_url(home_url(), PHP_URL_HOST)) { $back = home_url('/repair-status/'); }

        $res = $this->pay_start($d, $addr, $back);
        if (empty($res['ok'])) { return $this->fail($res['code'], $lang); }
        return $this->good(['pay_url' => $res['order']->get_checkout_payment_url()]);
    }

    /** The delivery address of a payment, cleaned; null when a box is missing or the mobile number is not one. */
    private static function pay_address(array $a): ?array {
        $len   = function ($v) { return function_exists('mb_strlen') ? mb_strlen($v) : strlen($v); };
        $clean = function ($v, $max) {
            $v = is_scalar($v) ? trim((string) preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $v))) : '';
            return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
        };
        $addr = ['name' => $clean($a['name'] ?? '', 100), 'phone' => self::local_phone((string) ($a['phone'] ?? '')), 'line' => $clean($a['line'] ?? '', 300), 'city' => $clean($a['city'] ?? '', 60)];
        if ($len($addr['name']) < 2 || '' === $addr['phone'] || $len($addr['line']) < 6 || $len($addr['city']) < 2) { return null; }
        return $addr;
    }

    /**
     * One "Pay online" (the page's and the app's): one at a time per job sheet, the state checked
     * on the ERP's fresh answer, then the order. @return array{ok:bool, code?:string, order?:WC_Order, state?:array}
     */
    private function pay_start(array $d, array $addr, string $back): array {
        $job  = (string) ($d['job_sheet_no'] ?? '');
        $lock = 'slb_rt_paylock_' . md5($job);
        if (!add_option($lock, time(), '', 'no')) {
            if ((int) get_option($lock) > time() - 30) { return ['ok' => false, 'code' => 'pay_busy']; }
            update_option($lock, time(), false);
        }
        try {
            $st = $this->pay_state($d);
            if (!$st['open']) { return ['ok' => false, 'code' => ['complete' => 'pay_closed', 'paid' => 'pay_paid', 'checking' => 'pay_checking'][$st['reason']] ?? 'pay_off']; }
            $order = $this->pay_order($d, $st, $addr, $back);
            if (!$order) { return ['ok' => false, 'code' => 'pay_failed']; }
            return ['ok' => true, 'order' => $order, 'state' => $st];
        } finally {
            delete_option($lock);
        }
    }

    /* ------------------------------------------------------------------ the AUN Care app (aun-app-api) */

    /**
     * The running tracker, for the AUN Care app's server code. The app shows a repair's quotation
     * and takes its payment through THIS plugin, so there is one order, one set of checks and one
     * report to the ERP for both.
     *
     * ⚠️ These methods skip the page's owner proof (SMS link / last 4 digits / code): the app proves
     * the owner itself (its own SMS-code login, and the job sheet must be one that account can see).
     * Never call them from anything a visitor can reach without that.
     */
    public static function app(): ?SLB_Repair_Tracker {
        return self::$instance;
    }

    /** The ERP's answer for a job sheet, when the job sheet number AND its serial belong together. */
    private function app_job(string $job, string $serial, bool $fresh): array {
        $r = $this->erp(['search_by' => 'job_sheet', 'query' => $job], $fresh);
        if (empty($r['ok'])) { return ['ok' => false, 'code' => 'not_found' === ($r['code'] ?? '') ? 'not_found' : 'down']; }
        if ($fresh && !empty($r['stale'])) { return ['ok' => false, 'code' => 'down']; }
        $d = (array) $r['data'];
        $sn = self::plain_serial((string) ($d['serial_number'] ?? ''));
        if ((string) ($d['job_sheet_no'] ?? '') !== $job || '' === $sn || !hash_equals($sn, self::plain_serial($serial))) {
            return ['ok' => false, 'code' => 'not_found'];
        }
        return ['ok' => true, 'data' => $d, 'stale' => !empty($r['stale'])];
    }

    /**
     * Paying this repair, for the app: the same figures as the owner's page ("Pay online" counts
     * this site's own orders at once, never waits for the ERP to record them), as numbers.
     * @return array|null null when the ERP cannot answer or the job sheet + serial do not belong together
     */
    public function app_pay_info(string $job, string $serial): ?array {
        $r = $this->app_job($job, $serial, false);
        if (empty($r['ok'])) { return null; }
        $d    = $r['data'];
        $st   = $this->pay_state($d);
        $rows = [];
        $addr = [];
        foreach ($this->pay_orders($job) as $o) {
            if (!self::pay_money_in($o)) { continue; }
            $when   = $o->get_date_paid() ?: $o->get_date_created();
            $rows[] = ['what' => 'paid', 'amount' => round((float) $o->get_total(), 2), 'no' => (string) $o->get_order_number(), 'at' => $when ? $when->date('Y-m-d H:i:s') : ''];
            foreach ($o->get_refunds() as $rf) {
                $rw     = $rf->get_date_created();
                $rows[] = ['what' => 'refunded', 'amount' => round(abs((float) $rf->get_amount()), 2), 'no' => '', 'at' => $rw ? $rw->date('Y-m-d H:i:s') : ''];
            }
            $a = json_decode((string) $o->get_meta('_slb_rt_address'), true);
            if (is_array($a)) { $addr = $a; }
        }
        if (!$addr) {
            $addr = ['name' => (string) ($d['customer_name'] ?? ''), 'phone' => self::local_phone((string) ($d['customer_mobile'] ?? '')),
                'line' => (string) ($d['customer_address'] ?? ''), 'city' => (string) ($d['customer_city'] ?? '')];
        }
        $due = (float) ((isset($d['quote']['pay']) && is_array($d['quote']['pay'])) ? ($d['quote']['pay']['refund_due'] ?? 0) : 0);
        return [
            // an old copy while the ERP is down: shown, but nothing is offered on it
            'online' => $this->pay_on(), 'open' => $st['open'] && empty($r['stale']), 'reason' => $st['reason'], 'stale' => !empty($r['stale']),
            'total' => $st['total'], 'paid' => $st['paid'], 'balance' => $st['balance'], 'quote' => $st['quote'],
            'refund_due' => round(max(0, $due), 2), 'rows' => $rows,
            'address' => array_map('strval', array_intersect_key($addr + ['name' => '', 'phone' => '', 'line' => '', 'city' => ''], ['name' => 1, 'phone' => 1, 'line' => 1, 'city' => 1])),
        ];
    }

    /**
     * "Pay online" for the app: the same order as the page's button (one per job sheet, reused
     * while the quotation and the amount stand), the same checks, on the ERP's fresh answer.
     * @return array{ok:bool, code?:string, order?:WC_Order, balance?:float}
     *   codes: pay_off | not_found | down | pay_address | pay_busy | pay_closed | pay_paid | pay_checking | pay_failed
     */
    public function app_pay(string $job, string $serial, array $address, string $lang = 'en'): array {
        if (!$this->pay_on()) { return ['ok' => false, 'code' => 'pay_off']; }
        $addr = self::pay_address($address);
        if (!$addr) { return ['ok' => false, 'code' => 'pay_address']; }
        $r = $this->app_job($job, $serial, true);
        if (empty($r['ok'])) { return $r; }
        // the thank-you page's way back (shown only when the app's own gateway page is not used)
        $res = $this->pay_start($r['data'], $addr, home_url(('bn' === $lang ? '/bn' : '') . '/repair-status/'));
        if (empty($res['ok'])) { return $res; }
        return ['ok' => true, 'order' => $res['order'], 'balance' => (float) $res['state']['balance']];
    }

    /** A quotation line's picture from the ERP as the page's small signed thumbnail on this site, or ''. */
    public function app_image(string $url): string {
        return $this->part_image($url);
    }

    /**
     * The payment order for a job sheet: an unpaid one for the same quotation and amount is
     * reused (its address refreshed); any other unpaid one is deleted first, so no stale pay link
     * stays payable. A paid order is never touched.
     */
    private function pay_order(array $d, array $st, array $addr, string $back) {
        $job = (string) ($d['job_sheet_no'] ?? '');
        try {
            $this->mute_on($addr['phone'], (string) ($d['customer_mobile'] ?? ''));
            $order = null;
            foreach ($this->pay_orders($job) as $o) {
                if (self::pay_has_been_paid($o)) { continue; }
                if (!$order && $o->has_status('pending') && (int) $o->get_meta('_slb_rt_quote') === $st['quote'] && abs((float) $o->get_total() - $st['balance']) < 0.01) { $order = $o; continue; }
                $this->pay_retire($o, 'Replaced by a newer payment of this repair (the amount or quotation changed).');
            }
            if (!$order) {
                $order = wc_create_order(['status' => 'pending', 'created_via' => self::PAY_VIA]);
                if (is_wp_error($order) || !$order) { $this->mute_off(); return null; }
                $item = new WC_Order_Item_Product();
                $item->set_product_id($this->pay_product());   // a real product: gateway plugins expect one
                $item->set_name('Projector repair - job sheet ' . $job);
                $item->set_quantity(1);
                $item->set_subtotal($st['balance']);
                $item->set_total($st['balance']);
                $item->add_meta_data('Job sheet', $job, true);
                $order->add_item($item);
                $order->set_created_via(self::PAY_VIA);
                $order->update_meta_data('_slb_rt_job', $job);
                $order->update_meta_data('_slb_rt_serial', (string) ($d['serial_number'] ?? ''));
                $order->update_meta_data('_slb_rt_quote', $st['quote']);
                $order->update_meta_data('_slb_rt_quote_no', $st['quote_no']);
                $order->calculate_totals(false);   // no tax on an approved figure
                $order->add_order_note('Repair job sheet ' . $job . ': online payment of quotation #' . $st['quote_no'] . '.');
            }
            $sp   = strpos($addr['name'], ' ');
            $wcad = ['first_name' => false === $sp ? $addr['name'] : substr($addr['name'], 0, $sp), 'last_name' => false === $sp ? '' : trim(substr($addr['name'], $sp)),
                'address_1' => $addr['line'], 'city' => $addr['city'], 'country' => 'BD', 'phone' => $addr['phone']];
            $order->set_address($wcad, 'billing');
            $order->set_address($wcad, 'shipping');
            $order->update_meta_data('_slb_rt_address', (string) wp_json_encode($addr));
            $order->update_meta_data('_slb_rt_back', $back);
            // Pressed Pay now: the hourly clean-up must not delete it under a customer still paying.
            $order->update_meta_data('_slb_rt_touched', time());
            $order->save();
            $this->mute_off();
            return $order;
        } catch (\Throwable $e) {
            // another plugin failing inside WooCommerce's order hooks must not take the page down
            $this->mute_off();
            error_log('SLB Repair Tracker: payment order for ' . $job . ' failed: ' . $e->getMessage());
            return null;
        }
    }

    /** One hidden, private, stock-free product behind every repair payment line. */
    private function pay_product(): int {
        $id = (int) get_option(self::PAY_PRODUCT, 0);
        $p  = $id ? wc_get_product($id) : null;
        if ($p && 'trash' !== $p->get_status()) { return $id; }
        $product = new WC_Product_Simple();
        $product->set_name('AUN repair payment');
        $product->set_status('private');
        $product->set_catalog_visibility('hidden');
        $product->set_manage_stock(false);
        $product->set_regular_price(0);
        $product->set_description('Used by the Repair Tracker plugin for online repair payments. Not for sale - do not delete.');
        $id = (int) $product->save();
        update_option(self::PAY_PRODUCT, $id, false);
        return $id;
    }

    /**
     * Just before money moves: is this order still right? (the latest quotation approved, the job
     * sheet not complete, the same quotation and amount). The ERP is asked again; while it cannot
     * answer, an order made in the last 30 minutes (checked when it was made) may still be paid.
     * @return array{ok:bool,why:string}
     */
    private function pay_check($order): array {
        $id = (int) $order->get_id();
        if (isset($this->pay_checked[$id])) { return $this->pay_checked[$id]; }
        $job = (string) $order->get_meta('_slb_rt_job');
        $r   = $this->erp(['search_by' => 'job_sheet', 'query' => $job], true);
        if (empty($r['ok']) || !empty($r['stale'])) {
            $made = $order->get_date_created();
            $ok   = $made && $made->getTimestamp() > time() - 30 * MINUTE_IN_SECONDS && 'not_found' !== ($r['code'] ?? '');
            return $this->pay_checked[$id] = ['ok' => $ok, 'why' => $ok ? '' : 'pay_down'];
        }
        $d  = $r['data'];
        $st = $this->pay_state($d);
        $why = '';
        if ((string) ($d['job_sheet_no'] ?? '') !== $job || self::plain_serial((string) ($d['serial_number'] ?? '')) !== self::plain_serial((string) $order->get_meta('_slb_rt_serial'))) { $why = 'pay_off'; }
        elseif (!$st['open']) { $why = ['complete' => 'pay_closed', 'paid' => 'pay_paid'][$st['reason']] ?? 'pay_off'; }
        elseif ((int) $order->get_meta('_slb_rt_quote') !== $st['quote'] || abs((float) $order->get_total() - $st['balance']) >= 0.01) { $why = 'pay_changed'; }
        return $this->pay_checked[$id] = ['ok' => '' === $why, 'why' => $why];
    }

    /** The order on the pay page being shown or submitted, or null. */
    private function pay_page_order() {
        $id = isset($GLOBALS['wp']->query_vars['order-pay']) ? absint($GLOBALS['wp']->query_vars['order-pay']) : 0;
        $o  = $id && function_exists('wc_get_order') ? wc_get_order($id) : null;
        return self::pay_is_ours($o) ? $o : null;
    }

    private static function pay_lang($order): string {
        return false !== strpos((string) $order->get_meta('_slb_rt_back'), '/bn/') ? 'bn' : 'en';
    }

    /** Online methods only; none at all when the order may not be paid any more. */
    public function pay_gateways($gateways) {
        if (is_admin() || empty($gateways)) { return $gateways; }
        $order = $this->pay_page_order();
        if (!$order) { return $gateways; }
        foreach (['cod', 'bacs', 'cheque'] as $offline) { unset($gateways[$offline]); }
        return $this->pay_check($order)['ok'] ? $gateways : [];
    }

    /** Top of the pay page: what this is for, where it goes; or why it cannot be paid now. */
    public function pay_page_box() {
        $order = $this->pay_page_order();
        if (!$order) { return; }
        $lang = self::pay_lang($order);
        $job  = (string) $order->get_meta('_slb_rt_job');
        $back = add_query_arg('j', $job, (string) $order->get_meta('_slb_rt_back') ?: home_url('/repair-status/'));
        $c    = $this->pay_check($order);
        if (!$c['ok']) {
            wc_print_notice(esc_html(self::msg($c['why'], $lang)) . ' <a href="' . esc_url($back) . '">' . esc_html('bn' === $lang ? 'আপনার মেরামতের পেজে যান' : 'Go to your repair page') . '</a>', 'error');
            return;
        }
        $a  = json_decode((string) $order->get_meta('_slb_rt_address'), true);
        $a  = is_array($a) ? $a : [];
        $to = implode(', ', array_filter([(string) ($a['line'] ?? ''), (string) ($a['city'] ?? '')], 'strlen'));
        echo '<div class="slb-rt-paybox" style="margin:0 0 18px;padding:14px 16px;border:1px solid #bfdbfe;border-radius:12px;background:#eff6ff;color:#1e3a8a;font-size:15px;line-height:1.5">'
            . '<strong>' . esc_html(('bn' === $lang ? 'প্রজেক্টর মেরামত - জব শিট ' : 'Projector repair - job sheet ') . $job) . '</strong><br>'
            . esc_html('bn' === $lang ? 'পাঠানো হবে: ' : 'We will send it to: ') . esc_html(trim((string) ($a['name'] ?? '') . ', ' . (string) ($a['phone'] ?? ''), ', ')) . '<br>' . esc_html($to)
            . ' <a href="' . esc_url($back) . '" style="font-weight:700">' . esc_html('bn' === $lang ? 'বদলান' : 'Change') . '</a></div>';
    }

    /** Pressing "Pay": an error notice stops it (WooCommerce takes no payment with one pending). */
    public function pay_before_action($order) {
        if (!self::pay_is_ours($order)) { return; }
        $c = $this->pay_check($order);
        if (!$c['ok']) { wc_add_notice(self::msg($c['why'], self::pay_lang($order)), 'error'); }
    }

    /** The Store API can pay an existing order too: not ours (the pay page is the only way). */
    public function pay_store_api_guard($result, $server, $request) {
        if (null !== $result || !($request instanceof WP_REST_Request) || !function_exists('wc_get_order')) { return $result; }
        if (!preg_match('#^/wc/store(/v\d+)?/checkout/(\d+)$#', (string) $request->get_route(), $m)) { return $result; }
        if (self::pay_is_ours(wc_get_order((int) $m[2]))) {
            return new WP_Error('slb_rt_pay_page', 'Please pay this repair on its payment page.', ['status' => 403]);
        }
        return $result;
    }

    public function pay_processing($status, $order_id, $order = null) {
        $order = $order instanceof WC_Order ? $order : wc_get_order($order_id);
        return self::pay_is_ours($order) ? 'processing' : $status;
    }

    public function pay_status_changed($order_id, $from, $to, $order = null) {
        $order = $order instanceof WC_Order ? $order : wc_get_order($order_id);
        if (!self::pay_is_ours($order)) { return; }
        if (in_array($to, ['processing', 'completed'], true) && self::pay_has_been_paid($order)) {
            if ($order->get_meta('_slb_rt_paid_seen')) { return; }   // once, however many status hops
            $order->update_meta_data('_slb_rt_paid_seen', 1);
            $order->save_meta_data();
            // the job sheet's other unpaid orders must not stay payable
            foreach ($this->pay_orders((string) $order->get_meta('_slb_rt_job')) as $o) {
                if ($o->get_id() !== $order->get_id()) { $this->pay_retire($o, 'Another payment of this repair was completed.'); }
            }
            $this->pay_report($order, 'paid');
            update_option('slb_erp_gen', (int) get_option('slb_erp_gen', 0) + 1, false);
        } elseif (in_array($to, ['failed', 'cancelled'], true) && !self::pay_has_been_paid($order)) {
            // not now: the gateway may still be using it in this request
            // (30 minutes: a customer may still be finishing at the gateway; a payment still lands on a cancelled order)
            if (!wp_next_scheduled('slb_rt_pay_drop', [(int) $order_id])) { wp_schedule_single_event(time() + 30 * MINUTE_IN_SECONDS, 'slb_rt_pay_drop', [(int) $order_id]); }
        }
    }

    /** Delete an unpaid order of ours (a paid one is money: never). */
    public function pay_drop($order_id) {
        $o = function_exists('wc_get_order') ? wc_get_order((int) $order_id) : null;
        if (self::pay_is_ours($o) && !self::pay_has_been_paid($o) && $o->has_status(['pending', 'failed', 'cancelled'])) { $o->delete(true); }
    }

    public function pay_refunded($order_id, $refund_id) {
        $order = wc_get_order($order_id);
        if (!self::pay_is_ours($order)) { return; }
        $refund = wc_get_order($refund_id);
        $amount = $refund ? abs((float) $refund->get_amount()) : 0.0;
        if ($amount > 0) {
            $this->pay_report($order, 'refunded', (int) $refund_id, $amount);
            update_option('slb_erp_gen', (int) get_option('slb_erp_gen', 0) + 1, false);
        }
    }

    /** Tell the ERP (once per key); if it cannot hear now, the hourly cron tries again. */
    private function pay_report($order, string $event, int $refund_id = 0, float $amount = 0.0): void {
        $key  = 'paid' === $event ? 'order:' . $order->get_id() : 'refund:' . $refund_id;
        $addr = json_decode((string) $order->get_meta('_slb_rt_address'), true);
        $body = [
            'job_sheet_no' => (string) $order->get_meta('_slb_rt_job'), 'serial' => (string) $order->get_meta('_slb_rt_serial'),
            'event' => $event, 'key' => $key, 'amount' => 'paid' === $event ? round((float) $order->get_total(), 2) : round($amount, 2),
            'order_id' => (string) $order->get_id(), 'order_no' => (string) $order->get_order_number(), 'method' => (string) $order->get_payment_method_title(),
            'txn' => (string) $order->get_transaction_id(), 'quote_id' => (int) $order->get_meta('_slb_rt_quote'), 'address' => is_array($addr) ? $addr : [],
        ];
        if ('retry' !== $this->pay_send($body)) { return; }
        $q = get_option(self::PAY_QUEUE, []);
        $q = is_array($q) ? $q : [];
        $q[$key] = ['body' => $body, 'since' => time(), 'tries' => 1];
        update_option(self::PAY_QUEUE, $q, false);
    }

    /** @return string ok (recorded / already recorded) | drop (refused for good) | retry */
    private function pay_send(array $body): string {
        $res = wp_remote_post($this->pay_url, ['headers' => ['X-API-KEY' => $this->api_key, 'Accept' => 'application/json'], 'body' => $body, 'timeout' => 12]);
        if (is_wp_error($res)) { error_log('SLB Repair Tracker: payment report not delivered (' . $body['key'] . '): ' . $res->get_error_message()); return 'retry'; }
        $code = (int) wp_remote_retrieve_response_code($res);
        $data = json_decode((string) wp_remote_retrieve_body($res), true);
        if (200 === $code && is_array($data) && !empty($data['success'])) { return 'ok'; }
        if (404 === $code || 422 === $code) { error_log('SLB Repair Tracker: payment report REFUSED by the ERP (' . $body['key'] . ', job ' . $body['job_sheet_no'] . '): HTTP ' . $code); return 'drop'; }
        error_log('SLB Repair Tracker: payment report failed (' . $body['key'] . '): HTTP ' . $code);
        return 'retry';
    }

    /** Hourly: the ERP reports still owed; unpaid orders left behind. */
    public function pay_cron() {
        $q = get_option(self::PAY_QUEUE, []);
        if (is_array($q) && $q) {
            foreach ($q as $key => $item) {
                $got = $this->pay_send((array) ($item['body'] ?? []));
                if ('retry' === $got && (int) ($item['since'] ?? 0) > time() - 30 * DAY_IN_SECONDS) { $q[$key]['tries'] = (int) ($item['tries'] ?? 0) + 1; continue; }
                unset($q[$key]);
            }
            update_option(self::PAY_QUEUE, $q, false);
        }
        if (!function_exists('wc_get_orders')) { return; }
        $this->pay_sync();
        $old = wc_get_orders(['limit' => 100, 'type' => 'shop_order', 'status' => ['pending', 'failed', 'cancelled'],
            'date_created' => '<' . (time() - self::PAY_HOURS * HOUR_IN_SECONDS)]);
        foreach ((array) $old as $o) {
            // an old order Pay was pressed on again (it is reused) may be at the gateway right now
            if ((int) $o->get_meta('_slb_rt_touched') > time() - self::PAY_HOURS * HOUR_IN_SECONDS) { continue; }
            if (self::pay_is_ours($o) && !self::pay_has_been_paid($o)) { $o->delete(true); }
        }
    }

    /**
     * Paid repair orders follow the ERP (hourly, from pay_cron). For each job sheet with a paid order
     * still "Processing": nothing due back and the job sheet complete (Delivered, Unrepairable...) ->
     * the order is COMPLETED (muted like every status change of ours); money due back (repair not done,
     * paid too much, declined, a free repair) -> flagged "_slb_rt_due" + one note per amount, shown in
     * the Repair job column and a notice. Never refunds anything itself: refunding is the team's
     * decision (pressing Refund in WooCommerce, which reports it to the ERP as before).
     * @return array{completed:int, flagged:int, asked:int}
     */
    public function pay_sync(): array {
        $done = ['completed' => 0, 'flagged' => 0, 'held' => 0, 'asked' => 0];
        if (!$this->pay_on() || !function_exists('wc_get_orders')) { return $done; }
        $jobs = [];
        foreach ((array) wc_get_orders(['limit' => 300, 'type' => 'shop_order', 'status' => ['processing'], 'orderby' => 'date', 'order' => 'ASC']) as $o) {
            if (self::pay_is_ours($o) && self::pay_money_in($o)) { $jobs[(string) $o->get_meta('_slb_rt_job')][] = $o; }
        }
        foreach ($jobs as $job => $orders) {
            if ($done['asked'] >= 40) { break; }   // a slow ERP never holds the cron: the rest next hour
            $done['asked']++;
            $r = $this->erp(['search_by' => 'job_sheet', 'query' => $job], true);
            if (empty($r['ok']) || !empty($r['stale'])) { continue; }   // the ERP is not answering: next hour
            $d = $r['data'];
            if ((string) ($d['job_sheet_no'] ?? '') !== $job || self::plain_serial((string) ($d['serial_number'] ?? '')) !== self::plain_serial((string) $orders[0]->get_meta('_slb_rt_serial'))) { continue; }
            $pay = (isset($d['quote']['pay']) && is_array($d['quote']['pay'])) ? $d['quote']['pay'] : null;
            if (!$pay) { continue; }   // an ERP without the Nov 2026 files: nothing to go by
            $due  = round(max(0, (float) ($pay['refund_due'] ?? 0)), 2);
            $what = ['not_done' => 'the repair was not done', 'replaced' => 'the repair became free', 'not_approved' => 'the quotation was declined'][(string) ($pay['reason'] ?? '')] ?? 'more was paid than the approved cost';
            foreach ($orders as $o) {
                if ($due > 0) {
                    if ($o->get_meta('_slb_rt_check')) { $o->delete_meta_data('_slb_rt_check'); $o->save(); }
                    if (abs((float) $o->get_meta('_slb_rt_due') - $due) >= 0.01) {
                        $o->update_meta_data('_slb_rt_due', $due);
                        $o->save();
                        $o->add_order_note(sprintf('Repair job %s: Tk %s is due back to the customer (%s, says the ERP). Refund it with the Refund button: the ERP records it by itself.', $job, number_format($due, 2), $what));
                        $done['flagged']++;
                    }
                    continue;
                }
                if ($o->get_meta('_slb_rt_due')) { $o->delete_meta_data('_slb_rt_due'); $o->save(); }
                // complete in a status that reads "not repaired" (Unrepairable, Returned Without Repair...) but
                // nothing due back: staff probably closed it without "Repair not done". Never completed:
                // held for a person to look at (the paid money may have to go back).
                $sname = (string) ($d['status'] ?? '');
                if (!empty($d['status_completed']) && 'approved' === (string) ($d['quote']['state'] ?? '') && preg_match('/unrepair|not\s*repair|without\s*repair|not\s*available|unavailable|cancel|declin|not\s*authori|unresponsive|not\s*possible/i', $sname)) {
                    if ($sname !== (string) $o->get_meta('_slb_rt_check')) {
                        $o->update_meta_data('_slb_rt_check', $sname);
                        $o->save();
                        $o->add_order_note(sprintf('Repair job %s is complete in the ERP as "%s", but the ERP has no refund due: if the repair was NOT done, press "Repair not done" on the job sheet in the ERP (the refund due then shows here). If it was done, complete this order yourself.', $job, $sname));
                        $done['held']++;
                    }
                    continue;
                }
                if ($o->get_meta('_slb_rt_check')) { $o->delete_meta_data('_slb_rt_check'); $o->save(); }
                if (!empty($d['status_completed'])) {
                    // quiet: an SMS plugin listening for "completed" runs before the status-change mute starts
                    $this->mute_on((string) $o->get_billing_phone());
                    try {
                        $o->update_status('completed', sprintf('Repair job %s is complete in the ERP ("%s"): completed by the Repair Tracker.', $job, (string) ($d['status'] ?? '')));
                    } finally {
                        $this->mute_off();
                    }
                    $done['completed']++;
                }
            }
        }
        update_option('slb_rt_pay_sync', ['at' => time()] + $done, false);
        return $done;
    }

    /** Paid repair orders with money due back (for the notice). */
    private function pay_due_orders(): array {
        global $wpdb;
        $out = [];
        if (!function_exists('wc_get_order')) { return $out; }
        // the meta table itself (wc_get_orders ignores a meta query on the classic posts storage)
        $hpos = class_exists('\Automattic\WooCommerce\Utilities\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        $ids  = $hpos
            ? $wpdb->get_col("SELECT order_id FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key IN ('_slb_rt_due', '_slb_rt_check') AND meta_value <> '' LIMIT 100")
            : $wpdb->get_col("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_slb_rt_due', '_slb_rt_check') AND meta_value <> '' LIMIT 100");
        foreach (array_unique(array_map('intval', (array) $ids)) as $id) {
            $o = wc_get_order($id);
            if (self::pay_is_ours($o) && !$o->has_status(['refunded', 'trash']) && ((float) $o->get_meta('_slb_rt_due') > 0 || ($o->has_status('processing') && '' !== (string) $o->get_meta('_slb_rt_check')))) { $out[] = $o; }
        }
        return $out;
    }

    /** A notice for the team on the dashboard and the orders screen: refunds the ERP says are due. */
    public function pay_due_notice() {
        if (!current_user_can('manage_woocommerce')) { return; }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || !in_array($screen->id, ['dashboard', 'edit-shop_order', 'woocommerce_page_wc-orders'], true)) { return; }
        $all = $this->pay_due_orders();
        if (!$all) { return; }
        $link = function ($o, $tail) { return '<a href="' . esc_url($o->get_edit_order_url()) . '">#' . esc_html((string) $o->get_order_number()) . '</a> (job ' . esc_html((string) $o->get_meta('_slb_rt_job')) . ', ' . $tail . ')'; };
        $due = array_values(array_filter($all, function ($o) { return (float) $o->get_meta('_slb_rt_due') > 0; }));
        $chk = array_values(array_filter($all, function ($o) { return (float) $o->get_meta('_slb_rt_due') <= 0; }));
        if ($due) {
            $links = array_map(function ($o) use ($link) { return $link($o, 'Tk ' . esc_html(number_format((float) $o->get_meta('_slb_rt_due'), 2))); }, array_slice($due, 0, 8));
            echo '<div class="notice notice-warning"><p><strong>Repair payments to refund:</strong> the ERP says money is due back to ' . count($due) . ' customer' . (1 === count($due) ? '' : 's') . ' (repair not done, paid too much, or declined): ' . implode(', ', $links) . '. Open the order and press Refund; the ERP records it by itself.</p></div>';
        }
        if ($chk) {
            $links = array_map(function ($o) use ($link) { return $link($o, 'ERP: "' . esc_html((string) $o->get_meta('_slb_rt_check')) . '"'); }, array_slice($chk, 0, 8));
            echo '<div class="notice notice-warning"><p><strong>Paid repairs to check:</strong> closed in the ERP as not repaired, but no refund is recorded: ' . implode(', ', $links) . '. If the repair was not done, press "Repair not done" on the job sheet in the ERP; if it was done, complete the order yourself.</p></div>';
        }
    }

    /* the customer hears from the ERP only (shop-wide SMS plugins / WooCommerce emails stay quiet) */

    public function pay_mute_start($order_id, $from, $to, $order = null) {
        $order = $order instanceof WC_Order ? $order : wc_get_order($order_id);
        if (self::pay_is_ours($order)) { self::$mute_orders[] = (int) $order_id; $this->mute_on((string) $order->get_billing_phone()); }
    }

    public function pay_mute_end($order_id, $from, $to, $order = null) {
        if (self::$mute_orders && end(self::$mute_orders) === (int) $order_id) { array_pop(self::$mute_orders); $this->mute_off(); }
    }

    private function mute_on(string ...$phones): void {
        if (0 === self::$muting) { self::$mute_phones = []; }
        foreach ($phones as $ph) {
            $l10 = substr((string) preg_replace('/\D+/', '', $ph), -10);
            if (10 === strlen($l10)) { self::$mute_phones[] = $l10; }
        }
        self::$mute_phones = array_values(array_unique(self::$mute_phones));
        if (0 === self::$muting++) {
            // the LAST word: a plugin filtering after us must not undo the block
            add_filter('pre_http_request', [$this, 'mute_block'], PHP_INT_MAX, 3);
        }
    }

    private function mute_off(): void {
        if (self::$muting <= 0) { return; }
        if (0 === --self::$muting) { remove_filter('pre_http_request', [$this, 'mute_block'], PHP_INT_MAX); }
    }

    /** Inside the window: an outbound SMS (a known gateway, or the customer's number in a message). */
    public function mute_block($pre, $args, $url) {
        if (self::$muting <= 0) { return $pre; }
        $host = strtolower((string) wp_parse_url((string) $url, PHP_URL_HOST));
        if ($host === strtolower((string) wp_parse_url($this->erp_url, PHP_URL_HOST))) { return $pre; }   // our own ERP report
        $known = false;
        foreach (['sms.net.bd', 'bulksmsbd.net', 'sms.greenweb.com.bd', 'api.mimsms.com', 'smsplus.sslwireless.com', 'sms.sslwireless.com', 'api.twilio.com', 'api.infobip.com', 'rest.nexmo.com', 'api.vonage.com'] as $h) {
            if ($host === $h || substr($host, -strlen('.' . $h)) === '.' . $h) { $known = true; break; }
        }
        if (!$known) {
            $body = $args['body'] ?? '';
            if (is_array($body)) { $flat = ''; foreach ($body as $k => $v) { $flat .= ' ' . $k . '=' . (is_scalar($v) ? $v : wp_json_encode($v)); } $body = $flat; }
            $hay = strtolower((string) $url . ' ' . substr(is_string($body) ? $body : '', 0, 4000));
            $flat = str_replace(['%2b', '+', '-', ' '], '', $hay);
            $has  = false;
            foreach (self::$mute_phones as $ph) { if (false !== strpos($flat, $ph)) { $has = true; break; } }
            if (!$has || !preg_match('~(sms|/messages|message=|"message"|msg=|"msg"|text=|"text"|body=|"body"|content=|"content")~', $hay)) { return $pre; }
        }
        return new WP_Error('slb_rt_muted', 'Blocked by the Repair Tracker: this customer hears about repair payments from the ERP.');
    }

    public function pay_mute_email($enabled, $object = null) {
        return ($object instanceof WC_Order && self::pay_is_ours($object)) ? false : $enabled;
    }

    /** The thank-you page: back to the repair. */
    public function pay_thankyou($order_id) {
        $o = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
        if (!self::pay_is_ours($o)) { return; }
        $lang = self::pay_lang($o);
        $back = add_query_arg('j', (string) $o->get_meta('_slb_rt_job'), (string) $o->get_meta('_slb_rt_back') ?: home_url('/repair-status/'));
        echo '<p style="margin:0 0 20px"><a class="button" href="' . esc_url($back) . '">' . esc_html('bn' === $lang ? 'আপনার মেরামতের অবস্থা দেখুন' : 'Back to your repair status') . '</a></p>';
    }

    public function pay_thankyou_text($text, $order = null) {
        if (!self::pay_is_ours($order)) { return $text; }
        $job = (string) $order->get_meta('_slb_rt_job');
        if (!self::pay_has_been_paid($order)) { return $text; }
        return 'bn' === self::pay_lang($order)
            ? 'ধন্যবাদ! জব শিট ' . esc_html($job) . '-এর মেরামতের পেমেন্ট আমরা পেয়েছি।'
            : 'Thank you! We have received your payment for repair job sheet ' . esc_html($job) . '.';
    }

    public function pay_column($columns) {
        $out = [];
        foreach ((array) $columns as $k => $v) { $out[$k] = $v; if ('order_status' === $k) { $out['slb_rt_job'] = 'Repair job'; } }
        if (!isset($out['slb_rt_job'])) { $out['slb_rt_job'] = 'Repair job'; }
        return $out;
    }

    public function pay_column_value($column, $order_or_id) {
        if ('slb_rt_job' !== $column) { return; }
        $o = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order($order_or_id);
        if (!self::pay_is_ours($o)) { echo '<span style="color:#c3c4c7">—</span>'; return; }
        echo '<strong>' . esc_html((string) $o->get_meta('_slb_rt_job')) . '</strong>';
        $due = (float) $o->get_meta('_slb_rt_due');
        if ($due > 0) { echo '<br><span style="color:#b32d2e;font-weight:600">Refund Tk ' . esc_html(number_format($due, 2)) . ' due</span>'; }
        elseif ($o->has_status('processing') && '' !== (string) $o->get_meta('_slb_rt_check')) { echo '<br><span style="color:#b26200;font-weight:600">Check: repaired?</span>'; }
    }

    /* ------------------------------------------------------------------ the customer's answer to a quotation */

    public function rest_quote(WP_REST_Request $request) {
        $p    = (array) $request->get_json_params();
        $lang = (isset($p['lang']) && 'bn' === $p['lang']) ? 'bn' : 'en';
        if (!$this->allow('quote', 10, HOUR_IN_SECONDS)) { return $this->fail('rate', $lang, [], 429); }

        $found    = self::detect(substr((string) ($p['q'] ?? ''), 0, 60));
        $decision = in_array(($p['decision'] ?? ''), ['approve', 'decline'], true) ? (string) $p['decision'] : '';
        $qid      = (int) ($p['quote'] ?? 0);
        if ('job' !== $found['type'] || '' === $decision || $qid <= 0) { return $this->fail('invalid', $lang); }

        // Now, not from the 2-minute memory (and never an old copy while the ERP is down).
        $r = $this->erp(['search_by' => 'job_sheet', 'query' => $found['value']], true);
        if (empty($r['ok']) || !empty($r['stale'])) { return $this->fail('not_found' === ($r['code'] ?? '') ? 'not_found' : 'down', $lang); }
        $d = $r['data'];
        if (!$this->owner_of($d, $p)) { return $this->fail('verify', $lang); }

        $res = $this->erp_quote([
            'job_sheet_no' => (string) ($d['job_sheet_no'] ?? ''), 'serial' => (string) ($d['serial_number'] ?? ''), 'quote_id' => $qid, 'decision' => $decision,
            'reason' => function_exists('mb_substr') ? mb_substr(trim((string) ($p['reason'] ?? '')), 0, 300) : substr(trim((string) ($p['reason'] ?? '')), 0, 300),
            'channel' => 'website', 'client_ip' => $this->client_ip(),
        ]);
        if (!in_array($res, ['ok', 'replaced', 'already', 'closed'], true)) { return $this->fail('quote_failed', $lang); }

        update_option('slb_erp_gen', (int) get_option('slb_erp_gen', 0) + 1, false);   // every remembered answer is old now
        $r2     = $this->erp(['search_by' => 'job_sheet', 'query' => (string) ($d['job_sheet_no'] ?? '')], true);
        $notice = 'ok' === $res ? self::msg('approve' === $decision ? 'quote_ok' : 'quote_no', $lang)
            : self::msg(['replaced' => 'quote_replaced', 'closed' => 'quote_closed'][$res] ?? 'quote_already', $lang);
        return $this->good(['kind' => 'job', 'job' => $this->shape(!empty($r2['ok']) ? $r2['data'] : $d, true, $lang), 'notice' => $notice, 'result' => $res]);
    }

    /** The visitor proved the repair is theirs: the SMS link's serial, or a token remembered on this phone. */
    private function owner_of(array $d, array $p): bool {
        $serial = self::plain_serial((string) ($d['serial_number'] ?? ''));
        $sn     = self::plain_serial((string) ($p['sn'] ?? ''));
        if (strlen($sn) >= 6 && strlen($serial) >= 6 && hash_equals($serial, $sn)) { return true; }
        foreach (array_slice((array) ($p['tok'] ?? []), 0, 10) as $t) {
            $tk = is_string($t) ? $this->read_token($t) : null;
            if (!$tk) { continue; }
            if ('j' === $tk[0] && $tk[1] === (string) ($d['job_sheet_no'] ?? '')) { return true; }
            if ('p' === $tk[0] && self::same_phone($tk[1], (string) ($d['customer_mobile'] ?? ''))) { return true; }
        }
        return false;
    }

    private static function plain_serial(string $s): string {
        $s = strtoupper(self::digits(trim($s)));
        $s = (string) preg_replace('/^(S\s*\/?\s*N|SERIAL(\s*(NO|NUMBER))?)\s*[:#.\-]?\s*/', '', $s);
        return (string) preg_replace('/[^A-Z0-9]+/', '', $s);
    }

    /** Hand the answer to the ERP. @return string ok | replaced | already | no_quote | not_found | down */
    private function erp_quote(array $body): string {
        $res = wp_remote_post($this->quote_url, ['headers' => ['X-API-KEY' => $this->api_key, 'Accept' => 'application/json'], 'body' => $body, 'timeout' => 12]);
        if (is_wp_error($res)) { error_log('SLB Repair Tracker: quotation answer not delivered: ' . $res->get_error_message()); return 'down'; }
        $code = (int) wp_remote_retrieve_response_code($res);
        $data = json_decode((string) wp_remote_retrieve_body($res), true);
        if (!is_array($data)) { error_log('SLB Repair Tracker: quotation answer: not JSON (HTTP ' . $code . ')'); return 'down'; }
        if (200 === $code && !empty($data['success'])) { return 'ok'; }
        if (409 === $code) { return in_array($data['code'] ?? '', ['replaced', 'already', 'no_quote', 'closed'], true) ? (string) $data['code'] : 'already'; }
        if (404 === $code) { return 'not_found'; }
        error_log('SLB Repair Tracker: quotation answer refused: HTTP ' . $code . ' ' . (string) ($data['code'] ?? ''));
        return 'down';
    }

    private function find_by_phone(string $local, array $p, string $lang, bool $open, array $phones_ok) {
        $r = $this->erp_phone($local);
        if (empty($r['ok'])) { return $this->fail('down' === ($r['code'] ?? '') ? 'down' : 'not_found', $lang, ['kind' => 'phone']); }

        $token    = '';
        $verified = $open || in_array($local, $phones_ok, true);

        if (!$verified && $this->otp_available()) {
            $otp = preg_replace('/\D+/', '', self::digits((string) ($p['otp'] ?? '')));
            $cfg = aun_app_api_otp_settings();
            if ('' !== $otp) {
                $v = AUN_App_OTP::verify('88' . $local, $otp, 'repair');
                if (empty($v['ok'])) {
                    $map = ['mismatch' => 'otp_wrong', 'expired' => 'otp_expired', 'no_otp' => 'otp_expired', 'locked' => 'otp_locked'];
                    return $this->fail($map[$v['code'] ?? ''] ?? 'otp_wrong', $lang);
                }
                $verified = true; $token = $this->phone_token($local);
            } else {
                // A code goes only to a number that HAS a repair (checked above): no SMS to strangers.
                if (!$this->allow('otp', 8, HOUR_IN_SECONDS)) { return $this->fail('otp_limit', $lang); }
                $s = $this->otp_send($local);
                if (!empty($s['ok']) || 'resend_wait' === ($s['code'] ?? '')) {
                    $extra = ['phone' => $local, 'length' => !empty($s['dev_otp']) ? strlen((string) $s['dev_otp']) : 4, 'resend_wait' => (int) ($s['resend_wait'] ?? ($cfg['resend_wait'] ?? 30))];
                    if (!empty($s['dev_otp'])) { $extra['dev_otp'] = (string) $s['dev_otp']; }   // test sites only
                    return $this->fail('otp_sent', $lang, $extra);
                }
                return $this->fail('rate_limited' === ($s['code'] ?? '') ? 'otp_limit' : 'otp_failed', $lang);
            }
        }

        $d    = $r['data'];
        $jobs = [];
        foreach ((array) ($r['jobs'] ?? []) as $j) {
            $jd = !empty($j['status_completed']);
            $jobs[] = [
                'no' => (string) ($j['job_sheet_no'] ?? ''), 'status' => self::status_name((string) ($j['status'] ?? ''), $lang), 'model' => (string) ($j['device_model'] ?? ''),
                'done' => $jd, 'received' => self::pretty_date((string) ($j['created_at'] ?? ''), $lang, false),
            ];
        }
        // The customer picked another of their repairs from the list.
        $want = self::detect((string) ($p['job'] ?? ''));
        if ($verified && 'job' === $want['type'] && $want['value'] !== (string) ($d['job_sheet_no'] ?? '') && in_array($want['value'], array_column($jobs, 'no'), true)) {
            $one = $this->erp(['search_by' => 'job_sheet', 'query' => $want['value']]);
            if (!empty($one['ok']) && self::same_phone((string) ($one['data']['customer_mobile'] ?? ''), $local)) { $d = $one['data']; $r['stale'] = !empty($one['stale']); }
        }

        $body = ['kind' => 'phone', 'job' => $this->shape($d, $verified, $lang), 'stale' => !empty($r['stale'])];
        if ($verified && count($jobs) > 1) { $body['jobs'] = $jobs; }
        if (!$verified) { $body['gate'] = ['last4' => false, 'otp' => false]; }
        if ('' !== $token) { $body['token'] = $token; }
        return $this->good($body);
    }

    /** The pre-2.0 address, for pages cached with the old script: status only, nothing private. */
    public function rest_legacy(WP_REST_Request $request) {
        if (!$this->allow('find', 12, 60)) { return new WP_REST_Response(['success' => false, 'message' => self::msg('rate', 'en')], 429); }
        $by    = (string) $request->get_param('search_by');
        $found = self::detect((string) $request->get_param('query'));
        $open  = 'open' === self::opts()['privacy'];
        if ('job_sheet' !== $by || 'job' !== $found['type']) {
            return new WP_REST_Response(['success' => false, 'message' => 'Please reload this page, then search again.'], 200);
        }
        $r = $this->erp(['search_by' => 'job_sheet', 'query' => $found['value']]);
        if (empty($r['ok'])) { return new WP_REST_Response(['success' => false, 'message' => self::msg('down' === ($r['code'] ?? '') ? 'down' : 'not_found', 'en')], 200); }
        $j   = $this->shape($r['data'], $open, 'en');   // English: the old script's own wording
        $act = [];
        foreach ($j['log'] as $l) { $act[] = ['date' => $l['at'], 'action' => $l['status'], 'by' => $l['by'], 'note' => $l['note']]; }
        return new WP_REST_Response(['success' => true, 'stale' => !empty($r['stale']), 'data' => [
            'customer_name' => $j['name'] ?? '', 'job_sheet_no' => $j['no'], 'status' => $j['status'], 'serial_number' => $j['serial'],
            'device_model' => $j['model'], 'problem_reported' => $j['problems'], 'estimated_cost' => '', 'created_at' => $r['data']['created_at'] ?? '',
            'accessories_received' => $j['accessories'], 'warranty' => $j['warranty'], 'order_number' => $j['order'] ?? '', 'documents' => [], 'activities' => $act,
        ]], 200);
    }

    /* ------------------------------------------------------------------ photos */

    /**
     * A repair photo, small. Only a file name this plugin itself handed out (signed) is
     * fetched; the picture is shrunk once and kept, so the ERP is asked once per photo.
     */
    public function rest_image(WP_REST_Request $request) {
        $file = basename((string) $request->get_param('f'));
        $w    = (int) $request->get_param('w');
        $w    = in_array($w, [120, 360, 1600], true) ? $w : 360;
        $img  = 'img' === (string) $request->get_param('d');   // the ERP's product-picture folder
        $sig  = (string) $request->get_param('sig');
        $want = substr(hash_hmac('sha256', ($img ? 'img/' : '') . $file, wp_salt('auth') . '|slb-repair-img'), 0, 24);
        if ('' === $file || !hash_equals($want, $sig) || !preg_match('/\.(jpe?g|png|webp|gif)$/i', $file)) {
            return new WP_Error('forbidden', 'Not available', ['status' => 403]);
        }
        $up   = wp_upload_dir();
        $dir  = trailingslashit($up['basedir']) . 'slb-repair-cache';
        $path = $dir . '/' . md5(($img ? 'img/' : '') . $file) . '-' . $w . '.jpg';

        if (!is_file($path)) {
            if (!$this->allow('img', 60, 60)) { return new WP_Error('busy', 'Please try again', ['status' => 429]); }
            if (!wp_mkdir_p($dir)) { return new WP_Error('storage', 'Not available', ['status' => 500]); }
            if (!is_file($dir . '/index.html')) { @file_put_contents($dir . '/index.html', ''); }
            $from = $img ? preg_replace('#/media/?$#', '/img/', $this->media_url) : $this->media_url;
            $res = wp_remote_get($from . rawurlencode($file), ['timeout' => 12, 'limit_response_size' => 25 * MB_IN_BYTES]);
            $type = is_wp_error($res) ? '' : strtolower(trim(explode(';', (string) wp_remote_retrieve_header($res, 'content-type'))[0]));
            if (is_wp_error($res) || 200 !== (int) wp_remote_retrieve_response_code($res) || !in_array($type, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
                return new WP_Error('not_found', 'Image not found', ['status' => 404]);
            }
            $tmp = $dir . '/tmp-' . wp_generate_password(12, false) . '.img';
            file_put_contents($tmp, wp_remote_retrieve_body($res));
            $made = false;
            $ed   = wp_get_image_editor($tmp);
            if (!is_wp_error($ed)) {
                if (method_exists($ed, 'maybe_exif_rotate')) { $ed->maybe_exif_rotate(); }   // phone photos
                $size = $ed->get_size();
                if (!empty($size['width']) && $size['width'] > $w) { $ed->resize($w, $w * 3, false); }
                $ed->set_quality(1600 === $w ? 82 : 76);
                $saved = $ed->save($path, 'image/jpeg');
                $made  = !is_wp_error($saved) && is_file($path);
                if (!$made && !is_wp_error($saved) && !empty($saved['path']) && is_file($saved['path'])) { $made = @rename($saved['path'], $path); }
            }
            if (!$made) { @copy($tmp, $path); }   // could not shrink it: keep the original
            @unlink($tmp);
            if (1 === wp_rand(1, 40)) { $this->prune_images($dir); }
            if (!is_file($path)) { return new WP_Error('not_found', 'Image not found', ['status' => 404]); }
        }

        $etag = '"' . md5(($img ? 'img/' : '') . $file . $w . filemtime($path)) . '"';
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=2592000, immutable');
        header('ETag: ' . $etag);
        if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === $etag) { status_header(304); exit; }
        $info = @getimagesize($path);
        header('Content-Type: ' . (!empty($info['mime']) ? $info['mime'] : 'image/jpeg'));
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    private function prune_images(string $dir): void {
        foreach ((array) glob($dir . '/*.{jpg,img}', GLOB_BRACE) as $f) {
            if (is_file($f) && filemtime($f) < time() - 120 * DAY_IN_SECONDS) { @unlink($f); }
        }
    }

    /* ------------------------------------------------------------------ the page */

    private static function lang(): string {
        $loc = (!empty($GLOBALS['TRP_LANGUAGE']) && is_string($GLOBALS['TRP_LANGUAGE'])) ? $GLOBALS['TRP_LANGUAGE'] : (function_exists('determine_locale') ? (string) determine_locale() : '');
        $lang = 0 === strpos(strtolower($loc), 'bn') ? 'bn' : 'en';
        return (string) apply_filters('slb_repair_language', $lang);
    }

    /** Every sentence the script shows: [English, Bangla]. */
    private static function strings(): array {
        return [
            'label'      => ['Job sheet, mobile or serial number', 'জব শিট, মোবাইল বা সিরিয়াল নম্বর'],
            'ph'         => ['e.g. 2026/0112 or 017XXXXXXXX', 'যেমন 2026/0112 বা 017XXXXXXXX'],
            'go'         => ['Check status', 'স্ট্যাটাস দেখুন'],
            'help'       => ['Your job sheet number is in the SMS we sent you and on your receipt. Your mobile number or the 12-digit serial from the box works too.', 'জব শিট নম্বরটি আমাদের পাঠানো SMS এবং রসিদে আছে। মোবাইল নম্বর বা বক্সের ১২ সংখ্যার সিরিয়াল নম্বর দিয়েও খোঁজা যায়।'],
            'is_job'     => ['Job sheet number', 'জব শিট নম্বর'],
            'is_phone'   => ['Mobile number', 'মোবাইল নম্বর'],
            'is_serial'  => ['Serial number', 'সিরিয়াল নম্বর'],
            'again'      => ['Check {no} again', '{no} আবার দেখুন'],
            'loading'    => ['Checking your repair…', 'আপনার মেরামতের তথ্য দেখা হচ্ছে…'],
            'net'        => ['We could not connect. Please check your internet and try again.', 'সংযোগ করা যায়নি। ইন্টারনেট দেখে আবার চেষ্টা করুন।'],
            'retry'      => ['Try again', 'আবার চেষ্টা করুন'],
            'stale'      => ['Our repair system is briefly unavailable, so this is the last information we have. Please check again shortly.', 'আমাদের রিপেয়ার সিস্টেম সাময়িকভাবে বন্ধ, তাই এটি আমাদের কাছে থাকা সর্বশেষ তথ্য। একটু পরে আবার দেখুন।'],
            'job'        => ['Job sheet', 'জব শিট'],
            's1'         => ['Received', 'গ্রহণ'],
            's2'         => ['Checking', 'পরীক্ষা'],
            's3'         => ['Parts', 'পার্টস'],
            's4'         => ['Repair', 'মেরামত'],
            's5'         => ['Ready', 'প্রস্তুত'],
            'model'      => ['Model', 'মডেল'],
            'received'   => ['Received on', 'গ্রহণের তারিখ'],
            'due'        => ['Expected by', 'সম্ভাব্য তারিখ'],
            'warranty'   => ['Warranty', 'ওয়ারেন্টি'],
            'cost'       => ['Estimated cost', 'আনুমানিক খরচ'],
            'serial'     => ['Serial number', 'সিরিয়াল নম্বর'],
            'problems'   => ['Problem you reported', 'আপনার জানানো সমস্যা'],
            'accessories' => ['Accessories we received', 'যে এক্সেসরিজ আমরা পেয়েছি'],
            'parts'      => ['Parts we replaced', 'যে পার্টস বদলানো হয়েছে'],
            'parts_svc'  => ['Parts and service', 'পার্টস ও সার্ভিস'],
            'parts_svc_p' => ['What this repair included.', 'এই মেরামতে যা যা করা হয়েছে।'],
            'parts_p'    => ['Fitted in your projector during this repair.', 'এই মেরামতে আপনার প্রজেক্টরে লাগানো হয়েছে।'],
            'updates'    => ['Updates', 'আপডেট'],
            'latest'     => ['Latest', 'সর্বশেষ'],
            'by'         => ['by {name}', '{name}'],
            'no_updates' => ['No updates yet. We will add one as soon as work starts.', 'এখনো কোনো আপডেট নেই। কাজ শুরু হলেই আমরা জানাব।'],
            'more'       => ['Show more', 'আরও দেখুন'],
            'less'       => ['Show less', 'কম দেখুন'],
            'track'      => ['Track this parcel on Pathao', 'Pathao-তে পার্সেলটি ট্র্যাক করুন'],
            'yours'      => ['Your details', 'আপনার তথ্য'],
            'name'       => ['Name', 'নাম'],
            'order'      => ['Order number', 'অর্ডার নম্বর'],
            'photos'     => ['Photos', 'ছবি'],
            'photo_alt'  => ['Photo of your projector at our service centre', 'সার্ভিস সেন্টারে আপনার প্রজেক্টরের ছবি'],
            'close'      => ['Close', 'বন্ধ করুন'],
            'prev'       => ['Previous photo', 'আগের ছবি'],
            'next'       => ['Next photo', 'পরের ছবি'],
            'gate_h'     => ['Is this your projector?', 'এটি কি আপনার প্রজেক্টর?'],
            'gate_p'     => ['Photos, cost and your details are private. Enter the last 4 digits of the mobile number you gave us to see them.', 'ছবি, খরচ ও আপনার তথ্য গোপন রাখা হয়। দেখতে হলে আমাদের দেওয়া মোবাইল নম্বরের শেষ ৪টি সংখ্যা লিখুন।'],
            'gate_once'  => ['You only do this once on this phone.', 'এই ফোনে এটি একবারই করতে হবে।'],
            'gate_alt'   => ['To see photos, cost and your details, search with your mobile number instead.', 'ছবি, খরচ ও আপনার তথ্য দেখতে মোবাইল নম্বর দিয়ে খুঁজুন।'],
            'gate_left'  => ['{n} tries left.', 'আর {n} বার চেষ্টা করা যাবে।'],
            'confirm_h'  => ['Please confirm it is your repair', 'এটি আপনার মেরামত কি না নিশ্চিত করুন'],
            'confirm_p'  => ['Enter the last 4 digits of the mobile number you gave us to see job sheet {no}.', 'জব শিট {no} দেখতে আমাদের দেওয়া মোবাইল নম্বরের শেষ ৪টি সংখ্যা লিখুন।'],
            'otp_h'      => ['Enter the code we sent you', 'আমাদের পাঠানো কোডটি লিখুন'],
            'otp_p'      => ['We sent a {n}-digit code by SMS to {phone}. It keeps your repair details private.', '{phone} নম্বরে SMS-এ {n} সংখ্যার একটি কোড পাঠানো হয়েছে। এতে আপনার মেরামতের তথ্য গোপন থাকে।'],
            'otp_wait'   => ['Send a new code in {s} s', '{s} সেকেন্ড পর নতুন কোড পাঠানো যাবে'],
            'otp_resend' => ['Send a new code', 'নতুন কোড পাঠান'],
            'otp_other'  => ['Use a different number', 'অন্য নম্বর ব্যবহার করুন'],
            'digit'      => ['Digit {n}', 'সংখ্যা {n}'],
            'yours_n'    => ['Your repairs', 'আপনার মেরামতসমূহ'],
            'done'       => ['Completed', 'সম্পন্ন'],
            'nf_h'       => ['We could not find that repair', 'মেরামতটি খুঁজে পাওয়া যায়নি'],
            'nf_1'       => ['Check the job sheet number in your SMS or on your receipt. It looks like 2026/0112.', 'SMS বা রসিদে থাকা জব শিট নম্বরটি মিলিয়ে দেখুন। এটি দেখতে 2026/0112-এর মতো।'],
            'nf_2'       => ['Or enter the mobile number you gave us with the projector.', 'অথবা প্রজেক্টর জমা দেওয়ার সময় দেওয়া মোবাইল নম্বরটি লিখুন।'],
            'nf_3'       => ['Sent it in the last day or two? It appears here once we receive it.', 'গত এক-দুই দিনের মধ্যে পাঠিয়েছেন? আমরা হাতে পেলেই এটি এখানে দেখা যাবে।'],
            'ask'        => ['Question about this repair?', 'এই মেরামত নিয়ে কোনো প্রশ্ন আছে?'],
            'wa'         => ['WhatsApp us', 'WhatsApp করুন'],
            'call'       => ['Call', 'কল করুন'],
            'wa_text'    => ['Hello, I have a question about my repair, job sheet {no}.', 'হ্যালো, আমার মেরামত নিয়ে একটি প্রশ্ন আছে, জব শিট {no}।'],
            'q_h'        => ['Repair quotation', 'মেরামতের কোটেশন'],
            'q_wait'     => ['Waiting for your answer', 'আপনার উত্তরের অপেক্ষায়'],
            'q_ok'       => ['Approved', 'অনুমোদিত'],
            'q_no'       => ['Declined', 'বাতিল'],
            'q_lead'     => ['Please check the cost below and tell us whether we should go ahead with the repair.', 'নিচের খরচটি দেখে জানান আমরা মেরামত শুরু করব কি না।'],
            'q_ok_p'     => ['You approved this on {when}. We are going ahead with the repair.', '{when} আপনি এটি অনুমোদন করেছেন। আমরা মেরামতের কাজ এগিয়ে নিচ্ছি।'],
            'q_no_p'     => ['You declined this on {when}. Our team will contact you about your projector.', '{when} আপনি এটি বাতিল করেছেন। আপনার প্রজেক্টরের বিষয়ে আমাদের টিম যোগাযোগ করবে।'],
            'q_public'   => ['A repair quotation is waiting for your approval. Confirm that this is your repair to see the cost and answer it.', 'একটি মেরামতের কোটেশন আপনার অনুমোদনের অপেক্ষায় আছে। খরচ দেখতে ও উত্তর দিতে নিশ্চিত করুন এটি আপনার মেরামত।'],
            'q_total'    => ['Total', 'মোট'],
            'q_covered'  => ['Covered by warranty', 'ওয়ারেন্টির আওতায়'],
            'q_free'     => ['Free', 'ফ্রি'],
            'q_note'     => ['From our technician', 'আমাদের টেকনিশিয়ানের কথা'],
            'q_approve'  => ['Approve and start the repair', 'অনুমোদন দিন, মেরামত শুরু হোক'],
            'q_decline'  => ['Decline', 'বাতিল করুন'],
            'q_sure'     => ['Approve the repair for {total}?', '{total} খরচে মেরামতের অনুমোদন দেবেন?'],
            'q_sure_p'   => ['We will start the repair as soon as you confirm.', 'আপনি নিশ্চিত করলেই আমরা মেরামত শুরু করব।'],
            'q_yes'      => ['Yes, approve', 'হ্যাঁ, অনুমোদন দিচ্ছি'],
            'q_cancel'   => ['Go back', 'ফিরে যান'],
            'q_why'      => ['Why are you declining? (optional)', 'কেন বাতিল করছেন? (ঐচ্ছিক)'],
            'q_why_ph'   => ['e.g. too expensive, I will decide later', 'যেমন: খরচ বেশি, পরে সিদ্ধান্ত নেব'],
            'q_decline_go' => ['Decline the repair', 'মেরামত বাতিল করুন'],
            'q_saving'   => ['Saving your answer…', 'আপনার উত্তর সংরক্ষণ হচ্ছে…'],
            'q_ask'      => ['Questions about the cost? WhatsApp or call us before you answer.', 'খরচ নিয়ে প্রশ্ন আছে? উত্তর দেওয়ার আগে আমাদের WhatsApp বা কল করুন।'],
            'q_by'       => ['Please answer by {date}.', 'অনুগ্রহ করে {date}-এর মধ্যে উত্তর দিন।'],
            'q_closed'   => ['Closed: no answer', 'বন্ধ: উত্তর পাওয়া যায়নি'],
            'q_see'      => ['See the quotation ({total})', 'কোটেশন দেখুন ({total})'],
            'q_nd'       => ['Repair not done', 'মেরামত করা হয়নি'],
            'nd_parts'   => ['We could not repair your projector: the spare parts are not available.', 'আপনার প্রজেক্টরটি মেরামত করা সম্ভব হয়নি: প্রয়োজনীয় স্পেয়ার পার্টস পাওয়া যাচ্ছে না।'],
            'nd_unrepairable' => ['We could not repair your projector: it cannot be repaired.', 'আপনার প্রজেক্টরটি মেরামত করা সম্ভব হয়নি: এটি আর মেরামতযোগ্য নয়।'],
            'nd_customer' => ['As you asked, we did not go ahead with the repair.', 'আপনার অনুরোধে মেরামতের কাজ করা হয়নি।'],
            'nd_other'   => ['We could not repair your projector.', 'আপনার প্রজেক্টরটি মেরামত করা সম্ভব হয়নি।'],
            'nd_next'    => ['Our team will contact you about returning your projector.', 'আপনার প্রজেক্টর ফেরত দেওয়ার বিষয়ে আমাদের টিম যোগাযোগ করবে।'],
            'q_newer'    => ['You declined the newer quotation #{no} ({total}) on {when}, so your earlier approval below still stands.', '{when} আপনি নতুন কোটেশন #{no} ({total}) বাতিল করেছেন, তাই নিচের আগের অনুমোদনটিই বহাল থাকছে।'],
            'qg_h'       => ['Your repair cost is ready.', 'আপনার মেরামতের খরচ প্রস্তুত।'],
            'pay_h'      => ['Pay online now', 'এখনই অনলাইনে পেমেন্ট করুন'],
            'pay_rest_h' => ['Pay the rest online', 'বাকি টাকা অনলাইনে দিন'],
            'pay_p'      => ['Securely, by card or mobile banking. You can also pay when you collect your projector.', 'কার্ড বা মোবাইল ব্যাংকিংয়ে, নিরাপদে। চাইলে প্রজেক্টর নেওয়ার সময়ও পেমেন্ট করতে পারেন।'],
            'pay_btn'    => ['Pay {amount} online', '{amount} অনলাইনে পেমেন্ট করুন'],
            'pay_addr_h' => ['Where should we send your projector after the repair?', 'মেরামতের পর প্রজেক্টরটি কোথায় পাঠাব?'],
            'pay_name'   => ['Name', 'নাম'],
            'pay_phone'  => ['Mobile number', 'মোবাইল নম্বর'],
            'pay_line'   => ['Full address (house, road, area)', 'পূর্ণ ঠিকানা (বাসা, রোড, এলাকা)'],
            'pay_city'   => ['District / city', 'জেলা / শহর'],
            'pay_next'   => ['Continue to payment ({amount})', 'পেমেন্টে যান ({amount})'],
            'pay_safe'   => ['You pay on the secure payment page. Nothing is charged until you confirm there.', 'নিরাপদ পেমেন্ট পেজে পেমেন্ট করবেন। সেখানে নিশ্চিত না করা পর্যন্ত কোনো টাকা কাটা হবে না।'],
            'pay_wait'   => ['Opening the payment page…', 'পেমেন্ট পেজ খোলা হচ্ছে…'],
            'pay_fill'   => ['Please fill in every box (a valid mobile number).', 'অনুগ্রহ করে সবগুলো ঘর পূরণ করুন (সঠিক মোবাইল নম্বরসহ)।'],
            'pay_row'    => ['Paid online {amount} · {date} · order #{no}', 'অনলাইনে পরিশোধ {amount} · {date} · অর্ডার #{no}'],
            'pay_ref'    => ['Refunded {amount} · {date}', 'ফেরত দেওয়া হয়েছে {amount} · {date}'],
            'pay_done'   => ['Paid in full. Thank you!', 'সম্পূর্ণ পরিশোধিত। ধন্যবাদ!'],
            'pay_refund' => ['We will refund {amount} to you.', 'আমরা আপনাকে {amount} ফেরত দেব।'],
            'pay_how'    => ['How would you like to pay?', 'আপনি কীভাবে পেমেন্ট করতে চান?'],
            'pay_how_rest' => ['How would you like to pay the rest ({amount})?', 'বাকি {amount} কীভাবে পেমেন্ট করতে চান?'],
            'pay_cod_t'  => ['Pay when you receive it', 'হাতে পাওয়ার পর পেমেন্ট'],
            'pay_cod_p'  => ['Cash on delivery: pay {amount} to the courier, or at our service centre. Nothing to do now.', 'ক্যাশ অন ডেলিভারি: কুরিয়ারকে বা আমাদের সার্ভিস সেন্টারে {amount} দিন। এখন কিছু করতে হবে না।'],
            'pay_on_t'   => ['Pay online now', 'এখনই অনলাইনে পেমেন্ট'],
            'pay_on_p'   => ['Card or mobile banking (bKash, Nagad and more), securely.', 'কার্ড বা মোবাইল ব্যাংকিং (বিকাশ, নগদ ইত্যাদি), নিরাপদে।'],
            'q_paynote'  => ['No payment now. After you approve, you can pay online or pay when you receive it (cash on delivery).', 'এখন কোনো পেমেন্ট নয়। অনুমোদনের পর অনলাইনে, অথবা হাতে পাওয়ার পর (ক্যাশ অন ডেলিভারি) পেমেন্ট করতে পারবেন।'],
            'pay_check'  => ['Your payment is being checked. It shows here once it is confirmed.', 'আপনার পেমেন্ট যাচাই করা হচ্ছে। নিশ্চিত হলে এখানে দেখা যাবে।'],
            'qg_p'       => ['To see the price and approve or decline, first confirm that this is your projector.', 'খরচ দেখতে এবং অনুমোদন বা বাতিল করতে, আগে নিশ্চিত করুন এটি আপনার প্রজেক্টর।'],
            'qg_step'    => ['Enter the last 4 digits of your mobile number', 'আপনার মোবাইল নম্বরের শেষ ৪টি সংখ্যা লিখুন'],
            'qg_num'     => ['The number you gave us with the projector.', 'প্রজেক্টর জমা দেওয়ার সময় যে নম্বর দিয়েছিলেন।'],
            'qg_eg'      => ['Example: for 01712‑34{d}, type {d}', 'উদাহরণ: নম্বর ০১৭১২‑৩৪{d} হলে লিখুন {d}'],
            'qg_d'       => ['5678', '৫৬৭৮'],
            'qg_help'    => ['Changed your number?', 'নম্বর বদলে গেছে?'],
            'qg_nomob'   => ['We do not have a mobile number for this repair. Please WhatsApp or call us to get the cost.', 'এই মেরামতের সাথে কোনো মোবাইল নম্বর নেই। খরচ জানতে আমাদের WhatsApp বা কল করুন।'],
            'q_exp_p'    => ['We did not hear from you by {when}, so the repair did not go ahead. Our team will contact you about returning your projector.', '{when}-এর মধ্যে আপনার উত্তর পাইনি, তাই মেরামত করা হয়নি। আপনার প্রজেক্টর ফেরত দেওয়ার বিষয়ে আমাদের টিম যোগাযোগ করবে।'],
        ];
    }

    public function shortcode() {
        $GLOBALS['slb_rt_used'] = true;
        $lang = self::lang();
        $o    = self::opts();
        $t    = [];
        foreach (self::strings() as $k => $pair) { $t[$k] = $pair['bn' === $lang ? 1 : 0]; }
        $id = function_exists('wp_unique_id') ? wp_unique_id('slb-rt-') : 'slb-rt-1';

        ob_start();
        if (!self::$printed) { self::$printed = true; echo self::css(); }
        ?>
        <div class="slb-rt lang-<?php echo esc_attr($lang); ?>" data-no-translation data-lang="<?php echo esc_attr($lang); ?>"
             data-api="<?php echo esc_url(rest_url('slb/v1/repair/find')); ?>" data-qapi="<?php echo esc_url(rest_url('slb/v1/repair/quote')); ?>" data-papi="<?php echo esc_url(rest_url('slb/v1/repair/pay')); ?>"
             data-wa="<?php echo esc_attr($o['whatsapp']); ?>" data-phone="<?php echo esc_attr($o['phone']); ?>"
             data-i18n="<?php echo esc_attr((string) wp_json_encode($t)); ?>">
            <form class="slb-rt-card slb-rt-search" novalidate>
                <label class="slb-rt-lbl" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($t['label']); ?></label>
                <div class="slb-rt-row">
                    <input id="<?php echo esc_attr($id); ?>" class="slb-rt-q" type="text" inputmode="text" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="40" placeholder="<?php echo esc_attr($t['ph']); ?>">
                    <button type="submit" class="slb-rt-btn slb-rt-go"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg><span><?php echo esc_html($t['go']); ?></span></button>
                </div>
                <p class="slb-rt-hint" aria-live="polite"><span class="slb-rt-kind" hidden></span><span class="slb-rt-help"><?php echo esc_html($t['help']); ?></span></p>
                <p class="slb-rt-msg" role="alert" hidden></p>
                <button type="button" class="slb-rt-again" hidden></button>
            </form>
            <div class="slb-rt-out" aria-live="polite"></div>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function css(): string {
        $css = <<<'EOD'
.slb-rt{--b:#0188fe;--bd:#0166c8;--ink:#0f172a;--mut:#64748b;--line:#e2e8f0;--bg:#f6f8fb;--ok:#16a34a;--warn:#b45309;--err:#b3261e;color:var(--ink);font-size:15px;line-height:1.5;text-align:left}
.slb-rt *{box-sizing:border-box}
.slb-rt [hidden]{display:none!important}
.slb-rt svg{fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.slb-rt .slb-rt-card{margin:0 0 16px;padding:22px;background:#fff;border:1px solid var(--line);border-radius:16px;box-shadow:0 2px 6px rgba(15,23,42,.04)}
.slb-rt .slb-rt-lbl{display:block;margin:0 0 8px;font-size:14px;font-weight:700;color:var(--ink);text-transform:none;letter-spacing:normal}
.slb-rt .slb-rt-row{display:flex;gap:8px;align-items:stretch}
.slb-rt .slb-rt-q{flex:1;min-width:0;height:52px;margin:0;padding:0 16px;border:1.5px solid var(--line);border-radius:12px;background:#fff;box-shadow:none;font:inherit;font-size:17px;font-weight:700;letter-spacing:.5px;line-height:50px;color:var(--ink)}
.slb-rt .slb-rt-q::placeholder{font-weight:500;letter-spacing:0;color:#94a3b8;font-size:15px}
.slb-rt .slb-rt-q:focus{outline:none;border-color:var(--b);box-shadow:0 0 0 3px rgba(1,136,254,.15)}
.slb-rt .slb-rt-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:52px;margin:0;padding:0 22px;border:1px solid var(--b);border-radius:12px;background:var(--b);box-shadow:none;color:#fff;font:inherit;font-size:16px;font-weight:700;line-height:1.2;letter-spacing:normal;text-transform:none;white-space:nowrap;cursor:pointer;transition:background-color .15s}
.slb-rt .slb-rt-btn svg{width:18px;height:18px;stroke-width:2.4}
.slb-rt .slb-rt-btn:hover{background:#0070d6;border-color:#0070d6;color:#fff;box-shadow:none}
.slb-rt .slb-rt-btn:disabled{background:#99c9fb;border-color:#99c9fb;cursor:wait}
.slb-rt .slb-rt-btn.is-ghost{background:#fff;color:var(--bd);border-color:var(--line)}
.slb-rt .slb-rt-btn.is-ghost:hover{background:rgba(1,136,254,.06);border-color:var(--b);color:var(--bd)}
.slb-rt .slb-rt-hint{margin:10px 0 0;font-size:13.5px;color:var(--mut)}
.slb-rt .slb-rt-kind{display:inline-flex;align-items:center;gap:6px;margin-right:8px;padding:2px 10px;border-radius:999px;background:rgba(22,163,74,.1);color:#166534;font-size:12.5px;font-weight:700}
.slb-rt .slb-rt-msg{margin:10px 0 0;font-size:14px;font-weight:600;color:var(--err)}
.slb-rt .slb-rt-again,.slb-rt .slb-rt-link{display:inline;margin:10px 0 0;padding:0;min-height:0;border:0;background:none;box-shadow:none;color:var(--bd);font:inherit;font-size:14px;font-weight:700;line-height:1.4;letter-spacing:normal;text-transform:none;text-decoration:underline;cursor:pointer}
.slb-rt .slb-rt-again:hover,.slb-rt .slb-rt-link:hover{background:none;box-shadow:none;color:var(--b)}
.slb-rt .slb-rt-link:disabled{color:var(--mut);text-decoration:none;cursor:default}
.slb-rt .slb-rt-note{margin:0 0 14px;padding:11px 14px;border:1px solid #fde68a;border-radius:12px;background:#fffbeb;color:#92400e;font-size:13.5px}
.slb-rt .slb-rt-top{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 12px;margin:0 0 10px}
.slb-rt .slb-rt-no{font-size:13px;font-weight:700;color:var(--mut);letter-spacing:.3px}
.slb-rt .slb-rt-no b{color:var(--ink);font-size:15px;letter-spacing:.5px}
.slb-rt .slb-rt-badge{display:inline-flex;align-items:center;gap:8px;padding:6px 14px;border-radius:999px;background:rgba(1,136,254,.1);color:var(--bd);font-size:14px;font-weight:800;line-height:1.3}
.slb-rt .slb-rt-badge i{flex:0 0 9px;width:9px;height:9px;border-radius:50%;background:currentColor}
.slb-rt .is-wait .slb-rt-badge{background:rgba(245,158,11,.14);color:var(--warn)}
.slb-rt .is-done .slb-rt-badge{background:rgba(22,163,74,.12);color:#166534}
.slb-rt .is-stop .slb-rt-badge{background:rgba(179,38,30,.1);color:var(--err)}
.slb-rt .slb-rt-explain{margin:0 0 18px;font-size:17px;font-weight:700;line-height:1.45;color:var(--ink)}
.slb-rt .slb-rt-steps{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));margin:0 0 18px;padding:0;list-style:none}
.slb-rt .slb-rt-steps.slb-rt-steps>li{position:relative;margin:0;padding:0 2px;text-align:center;font-size:12.5px;font-weight:700;color:#94a3b8}
.slb-rt .slb-rt-steps>li::before{content:"";display:block;width:22px;height:22px;margin:0 auto 7px;border:2px solid #cbd5e1;border-radius:50%;background:#fff;position:relative;z-index:1}
.slb-rt .slb-rt-steps>li::after{content:"";position:absolute;top:10px;left:-50%;width:100%;height:2px;background:#cbd5e1}
.slb-rt .slb-rt-steps>li:first-child::after{display:none}
.slb-rt .slb-rt-steps>li.is-done{color:var(--ink)}
.slb-rt .slb-rt-steps>li.is-done::before{border-color:var(--ok);background:var(--ok) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23fff' stroke-width='3.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M5 12.5l4.5 4.5L19 7.5'/%3E%3C/svg%3E") center/13px no-repeat}
.slb-rt .slb-rt-steps>li.is-done::after,.slb-rt .slb-rt-steps>li.is-now::after{background:var(--ok)}
.slb-rt .slb-rt-steps>li.is-now{color:var(--bd)}
.slb-rt .slb-rt-steps>li.is-now::before{border-color:var(--b);background:var(--b);box-shadow:0 0 0 5px rgba(1,136,254,.16)}
.slb-rt .is-wait .slb-rt-steps>li.is-now{color:var(--warn)}
.slb-rt .is-wait .slb-rt-steps>li.is-now::before{border-color:#f59e0b;background:#f59e0b;box-shadow:0 0 0 5px rgba(245,158,11,.18)}
.slb-rt .is-stop .slb-rt-steps>li.is-now{color:var(--err)}
.slb-rt .is-stop .slb-rt-steps>li.is-now::before{border-color:var(--err);background:var(--err);box-shadow:0 0 0 5px rgba(179,38,30,.14)}
.slb-rt .slb-rt-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;margin:0}
.slb-rt .slb-rt-fact{padding:11px 13px;border:1px solid #eef2f7;border-radius:12px;background:var(--bg)}
.slb-rt .slb-rt-k{display:block;margin:0 0 3px;font-size:11.5px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--mut)}
.slb-rt .slb-rt-v{display:block;font-size:15px;font-weight:700;color:var(--ink);overflow-wrap:anywhere}
.slb-rt .slb-rt-v.is-money{color:#047857;font-size:17px}
.slb-rt .slb-rt-h{margin:0 0 12px;font-size:16px;font-weight:800;color:var(--ink)}
.slb-rt .slb-rt-pills{display:flex;flex-wrap:wrap;gap:8px}
.slb-rt .slb-rt-pill{display:inline-flex;align-items:center;gap:7px;padding:6px 13px 6px 11px;border:1px solid var(--line);border-radius:999px;background:#f8fafc;color:#334155;font-size:13.5px;font-weight:600;line-height:1.3}
.slb-rt .slb-rt-pill::before{content:"";flex:0 0 7px;width:7px;height:7px;border-radius:50%;background:#d97706}
.slb-rt .slb-rt-parts{margin:0;padding:0;list-style:none;display:grid;gap:8px}
.slb-rt .slb-rt-parts.slb-rt-parts>li{display:flex;align-items:center;gap:12px;margin:0;padding:10px 12px;border:1px solid #eef2f7;border-radius:12px;background:var(--bg)}
.slb-rt .slb-rt-part-ic{flex:0 0 36px;width:36px;height:36px;border-radius:10px;background:rgba(22,163,74,.12);color:var(--ok);display:flex;align-items:center;justify-content:center}
.slb-rt .slb-rt-part-ic svg{width:19px;height:19px}
.slb-rt .slb-rt-part-ic.has-img{flex-basis:44px;width:44px;height:44px;padding:0;background:#fff;border:1px solid var(--line);overflow:hidden}
.slb-rt .slb-rt-part-ic.has-img img{display:block;width:100%!important;height:100%!important;object-fit:cover}
.slb-rt .slb-rt-part-ic.is-service{background:rgba(1,136,254,.10);color:var(--b)}
.slb-rt .slb-rt-part-n{flex:1;min-width:0;font-size:15px;font-weight:700;color:var(--ink);overflow-wrap:anywhere}
.slb-rt .slb-rt-part-q{flex:0 0 auto;padding:3px 10px;border-radius:999px;background:#fff;border:1px solid var(--line);font-size:13px;font-weight:800;color:#334155}
.slb-rt .slb-rt-lead{margin:-6px 0 12px;font-size:13.5px;color:var(--mut)}
.slb-rt .slb-rt-sub{margin:14px 0 0;font-size:13.5px;color:var(--mut)}
.slb-rt .slb-rt-sub b{color:var(--ink)}
.slb-rt .slb-rt-tl{position:relative;margin:0;padding:0 0 0 28px;list-style:none}
.slb-rt .slb-rt-tl::before{content:"";position:absolute;left:7px;top:8px;bottom:8px;width:2px;background:var(--line)}
.slb-rt .slb-rt-tl.slb-rt-tl>li{position:relative;margin:0;padding:0 0 20px}
.slb-rt .slb-rt-tl.slb-rt-tl>li:last-child{padding-bottom:0}
.slb-rt .slb-rt-tl>li::before{content:"";position:absolute;left:-28px;top:3px;width:16px;height:16px;border:3px solid #cbd5e1;border-radius:50%;background:#fff}
.slb-rt .slb-rt-tl>li:first-child::before{border-color:var(--b);box-shadow:0 0 0 4px rgba(1,136,254,.15)}
.slb-rt .slb-rt-ts{font-size:15px;font-weight:700;color:#1f2937;line-height:1.4}
.slb-rt .slb-rt-tl>li:first-child .slb-rt-ts{color:var(--bd)}
.slb-rt .slb-rt-new{display:inline-block;margin-left:8px;padding:1px 8px;border-radius:999px;background:rgba(1,136,254,.1);color:var(--bd);font-size:11.5px;font-weight:800;vertical-align:1px}
.slb-rt .slb-rt-tm{margin-top:2px;font-size:12.5px;color:var(--mut)}
.slb-rt .slb-rt-tn{margin-top:8px;padding:10px 12px;border:1px solid #eef2f7;border-radius:10px;background:var(--bg);font-size:14px;color:#374151;overflow-wrap:anywhere}
.slb-rt .slb-rt-empty{margin:0;color:var(--mut)}
.slb-rt .slb-rt-chip{display:inline-flex;align-items:center;gap:6px;margin:2px 0;padding:4px 10px;border:1px solid #bfdbfe;border-radius:8px;background:#eff6ff;color:var(--bd);font-size:13px;font-weight:700;line-height:1.2;text-decoration:none;white-space:nowrap;vertical-align:middle}
.slb-rt .slb-rt-chip svg{width:14px;height:14px}
.slb-rt .slb-rt-chip span{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;letter-spacing:.4px}
.slb-rt .slb-rt-gal{display:grid;grid-template-columns:repeat(auto-fill,minmax(92px,1fr));gap:10px;margin:14px 0 0}
.slb-rt .slb-rt-ph{display:block;aspect-ratio:1/1;min-height:0;margin:0;padding:0;border:0;border-radius:10px;background:#e2e8f0;box-shadow:none;overflow:hidden;cursor:zoom-in}
.slb-rt .slb-rt-ph img{display:block;width:100%!important;height:100%!important;object-fit:cover}
.slb-rt .slb-rt-gate{border-color:rgba(1,136,254,.3);background:rgba(1,136,254,.04)}
.slb-rt .slb-rt-gate-top{display:flex;gap:12px;align-items:flex-start;margin:0 0 4px}
.slb-rt .slb-rt-lock{flex:0 0 40px;width:40px;height:40px;border-radius:12px;background:rgba(1,136,254,.12);color:var(--b);display:flex;align-items:center;justify-content:center}
.slb-rt .slb-rt-lock svg{width:20px;height:20px}
.slb-rt .slb-rt-gate p{margin:0;font-size:14px;color:#475569}
.slb-rt .slb-rt-boxes{display:flex;gap:10px;justify-content:center;margin:16px 0 0}
.slb-rt .slb-rt-box{flex:0 1 56px;width:56px;min-width:0;height:60px;margin:0;padding:0;border:1.5px solid #cbd5e1;border-radius:12px;background:#fff;box-shadow:none;font:inherit;font-size:27px;font-weight:800;line-height:58px;text-align:center;color:var(--ink)}
.slb-rt .slb-rt-box:focus{outline:none;border-color:var(--b);box-shadow:0 0 0 3px rgba(1,136,254,.18)}
.slb-rt .slb-rt-boxes.is-bad .slb-rt-box{border-color:var(--err)}
.slb-rt .slb-rt-boxes.is-shake{animation:slb-rt-shake .35s}
.slb-rt .slb-rt-err{margin:10px 0 0;text-align:center;font-size:13.5px;font-weight:600;color:var(--err)}
.slb-rt .slb-rt-fine{margin:10px 0 0;text-align:center;font-size:12.5px;color:var(--mut)}
.slb-rt .slb-rt-two{display:flex;flex-direction:column;align-items:center;gap:6px}
.slb-rt .slb-rt-two .slb-rt-link{margin:0}
.slb-rt .slb-rt-center{text-align:center}
.slb-rt .slb-rt-jobs{display:grid;gap:8px;margin:0}
.slb-rt .slb-rt-job{display:flex;align-items:center;justify-content:space-between;gap:10px;width:100%;min-height:0;margin:0;padding:11px 14px;border:1.5px solid var(--line);border-radius:12px;background:#fff;box-shadow:none;color:var(--ink);font:inherit;font-weight:400;line-height:1.35;letter-spacing:normal;text-align:left;text-transform:none;cursor:pointer}
.slb-rt .slb-rt-job:hover{background:#fff;box-shadow:none;color:var(--ink)}
.slb-rt .slb-rt-job.is-on{border-color:var(--b);background:rgba(1,136,254,.05)}
.slb-rt .slb-rt-job b{display:block;font-size:15px}
.slb-rt .slb-rt-job small{display:block;font-size:12.5px;color:var(--mut)}
.slb-rt .slb-rt-job em{flex:0 0 auto;font-style:normal;font-size:12.5px;font-weight:700;color:var(--bd)}
.slb-rt .slb-rt-job.is-done em{color:#166534}
.slb-rt .slb-rt-tips{margin:10px 0 0;padding:0;list-style:none}
.slb-rt .slb-rt-tips.slb-rt-tips>li{position:relative;margin:0 0 8px;padding:0 0 0 22px;font-size:14px;color:#475569}
.slb-rt .slb-rt-tips>li::before{content:"";position:absolute;left:4px;top:8px;width:7px;height:7px;border-radius:50%;background:var(--b)}
.slb-rt .slb-rt-ask{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px 14px;background:var(--bg)}
.slb-rt .slb-rt-ask strong{font-size:15px}
.slb-rt .slb-rt-ask-btns{display:flex;flex-wrap:wrap;gap:8px}
.slb-rt .slb-rt-ask a{display:inline-flex;align-items:center;gap:7px;padding:9px 15px;border-radius:10px;font-size:14px;font-weight:700;line-height:1.2;text-decoration:none}
.slb-rt .slb-rt-ask a svg{width:16px;height:16px}
.slb-rt .slb-rt-wa{background:#16a34a;color:#fff}
.slb-rt .slb-rt-tel{border:1px solid var(--line);background:#fff;color:var(--ink)}
.slb-rt .slb-rt-sk{height:14px;margin:0 0 12px;border-radius:7px;background:linear-gradient(90deg,#eef2f7 25%,#e2e8f0 37%,#eef2f7 63%);background-size:400% 100%;animation:slb-rt-sk 1.2s ease infinite}
.slb-rt-lb{position:fixed;inset:0;z-index:999999;display:flex;align-items:center;justify-content:center;background:rgba(15,23,42,.92)}
.slb-rt-lb[hidden]{display:none}
.slb-rt-lb img{max-width:92vw;max-height:86vh;border-radius:10px}
.slb-rt-lb button{position:absolute;width:46px;height:46px;min-height:0;margin:0;padding:0;border:0;border-radius:50%;background:rgba(255,255,255,.14);box-shadow:none;color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center}
.slb-rt-lb button:hover{background:rgba(255,255,255,.26);box-shadow:none;color:#fff}
.slb-rt-lb button svg{width:22px;height:22px;fill:none;stroke:currentColor;stroke-width:2.4;stroke-linecap:round;stroke-linejoin:round}
.slb-rt-lb .slb-rt-lb-x{top:16px;right:16px}
.slb-rt-lb .slb-rt-lb-p{left:12px;top:50%;margin-top:-23px}
.slb-rt-lb .slb-rt-lb-n{right:12px;top:50%;margin-top:-23px}
.slb-rt .slb-rt-quote.is-waiting{border:2px solid var(--b);box-shadow:0 6px 18px rgba(1,136,254,.12)}
.slb-rt .slb-rt-quote.is-approved{border-color:#86efac;background:#f7fdf9}
.slb-rt .slb-rt-quote.is-declined{border-color:#fecaca}
.slb-rt .slb-rt-qhead{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 12px}
.slb-rt .slb-rt-qstate{display:inline-flex;align-items:center;padding:4px 12px;border-radius:999px;background:rgba(245,158,11,.14);color:var(--warn);font-size:13px;font-weight:800;line-height:1.3}
.slb-rt .is-approved .slb-rt-qstate{background:rgba(22,163,74,.12);color:#166534}
.slb-rt .is-declined .slb-rt-qstate{background:rgba(179,38,30,.1);color:var(--err)}
.slb-rt .slb-rt-qlines .slb-rt-part-n small{display:block;margin-top:1px;font-size:12.5px;font-weight:600;color:var(--mut)}
.slb-rt .slb-rt-qamt{flex:0 0 auto;font-size:15px;font-weight:800;color:var(--ink);white-space:nowrap}
.slb-rt .slb-rt-qamt.is-free{color:#166534}
.slb-rt .slb-rt-qtotal{display:flex;align-items:baseline;justify-content:space-between;gap:10px;margin:12px 0 0;padding:13px 16px;border-radius:12px;background:var(--ink);color:#fff}
.slb-rt .slb-rt-qtotal span{font-size:14px;font-weight:700;opacity:.85}
.slb-rt .slb-rt-qtotal b{font-size:22px;font-weight:800;letter-spacing:.3px}
.slb-rt .slb-rt-quote.is-approved .slb-rt-qtotal{background:#e8f7ee;color:#14532d}
.slb-rt .slb-rt-quote.is-approved .slb-rt-qtotal span{opacity:1}
.slb-rt .slb-rt-quote.is-declined .slb-rt-qtotal{background:#f1f5f9;color:var(--ink)}
.slb-rt .slb-rt-qmore{margin-top:10px}
.slb-rt .slb-rt-paid{list-style:none;margin:12px 0 0;padding:0}
.slb-rt .slb-rt-paid li{margin:6px 0 0;padding:9px 12px;border-radius:10px;background:#e8f7ee;color:#14532d;font-size:14px;font-weight:700}
.slb-rt .slb-rt-paid li.is-refunded{background:#fff7ed;color:#9a3412}
.slb-rt .slb-rt-paydone{margin:8px 0 0;font-size:14px;font-weight:700;color:#15803d}
.slb-rt .slb-rt-paydone.is-wait{color:#b45309}
.slb-rt .slb-rt-opts{display:grid;gap:8px;margin:10px 0 0}
.slb-rt .slb-rt-opt{display:flex;gap:12px;align-items:flex-start;margin:0;padding:12px 14px;border:1.5px solid #e2e8f0;border-radius:12px;background:#fff;cursor:pointer;font-weight:400;text-transform:none;letter-spacing:normal}
.slb-rt .slb-rt-opt.is-on{border-color:var(--b);background:rgba(1,136,254,.05);box-shadow:0 0 0 3px rgba(1,136,254,.1)}
.slb-rt .slb-rt-opt input{flex:0 0 18px;width:18px;height:18px;margin:2px 0 0;padding:0;accent-color:var(--b)}
.slb-rt .slb-rt-opt b{display:block;font-size:15px;color:var(--ink)}
.slb-rt .slb-rt-opt small{display:block;margin-top:2px;font-size:13.5px;line-height:1.45;color:#475569}
.slb-rt .slb-rt-pay-form{margin-top:14px;padding-top:14px;border-top:1px dashed #cbd5e1}
.slb-rt .slb-rt-paynote{margin:10px 0 0;padding:8px 12px;border-radius:10px;background:#f1f5f9;font-size:13.5px;color:#334155}
.slb-rt .slb-rt-paydone.is-refund{color:#9a3412}
.slb-rt .slb-rt-pay{margin:14px 0 0;padding:14px 16px;border:1.5px solid rgba(1,136,254,.35);border-radius:14px;background:#fff}
.slb-rt .slb-rt-pay-top{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px 16px}
.slb-rt .slb-rt-pay-top b{display:block;font-size:16px;color:var(--ink)}
.slb-rt .slb-rt-pay-top small{display:block;margin-top:2px;font-size:13.5px;color:#475569}
.slb-rt .slb-rt-pay-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:0 12px}
.slb-rt .slb-rt-in{display:block;width:100%;box-sizing:border-box;margin:0 0 10px;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:10px;background:#fff;box-shadow:none;font:inherit;font-size:15px;color:var(--ink)}
.slb-rt textarea.slb-rt-in{min-height:64px;resize:vertical}
.slb-rt .slb-rt-in:focus{outline:none;border-color:var(--b);box-shadow:0 0 0 3px rgba(1,136,254,.15)}
@media (max-width:560px){.slb-rt .slb-rt-pay-grid{grid-template-columns:minmax(0,1fr)}.slb-rt .slb-rt-pay-top .slb-rt-btn{width:100%}}
.slb-rt .slb-rt-qgate{cursor:default}
.slb-rt .slb-rt-qg-h{margin:10px 0 2px;font-size:18px}
.slb-rt .slb-rt-qg-box{margin:14px 0 0;padding:16px 16px 12px;border:1.5px dashed rgba(1,136,254,.45);border-radius:14px;background:rgba(1,136,254,.05)}
.slb-rt .slb-rt-qg-top{display:flex;gap:12px;align-items:flex-start}
.slb-rt .slb-rt-qg-top b{display:block;font-size:16px;line-height:1.35;color:var(--ink)}
.slb-rt .slb-rt-qg-top small{display:block;margin-top:2px;font-size:13.5px;color:#475569}
.slb-rt .slb-rt-qg-eg{display:inline-block;margin-top:6px;padding:2px 10px;border-radius:12px;background:#fff;border:1px solid #dbeafe;font-size:13px;color:#475569}
.slb-rt .slb-rt-qg-eg b{display:inline;font-size:13px;color:var(--b);letter-spacing:.5px}
.slb-rt .slb-rt-qg-box .slb-rt-fine{margin:10px 0 0;text-align:center}
.slb-rt .slb-rt-qg-help{margin:12px 0 0;font-size:13.5px;color:#64748b;text-align:center}
.slb-rt .slb-rt-qg-help a{font-weight:700;color:var(--b);text-decoration:none}
.slb-rt .slb-rt-qmore>summary{cursor:pointer;font-size:14px;font-weight:700;color:var(--b);list-style:revert}
.slb-rt .slb-rt-qmore[open]>summary{margin-bottom:10px}
.slb-rt .slb-rt-qnotice{margin:0 0 12px;padding:10px 13px;border:1px solid #86efac;border-radius:10px;background:#f0fdf4;color:#166534;font-size:14px;font-weight:700}
.slb-rt .slb-rt-qnotice.is-warn{border-color:#fde68a;background:#fffbeb;color:#92400e}
.slb-rt .slb-rt-qact{margin-top:16px}
.slb-rt .slb-rt-qbtns{display:flex;flex-wrap:wrap;gap:10px}
.slb-rt .slb-rt-btn.is-ok{background:var(--ok);border-color:var(--ok)}
.slb-rt .slb-rt-btn.is-ok:hover{background:#15803d;border-color:#15803d}
.slb-rt .slb-rt-btn.is-danger{background:var(--err);border-color:var(--err)}
.slb-rt .slb-rt-btn.is-danger:hover{background:#991b1b;border-color:#991b1b}
.slb-rt .slb-rt-btn.is-ok:disabled,.slb-rt .slb-rt-btn.is-danger:disabled{opacity:.6}
.slb-rt .slb-rt-qconfirm,.slb-rt .slb-rt-qdecline{padding:14px;border:1px solid var(--line);border-radius:12px;background:var(--bg)}
.slb-rt .slb-rt-qwhy{display:block;width:100%;margin:0 0 10px;padding:10px 12px;border:1.5px solid var(--line);border-radius:12px;background:#fff;box-shadow:none;font:inherit;font-size:15px;line-height:1.45;color:var(--ink);resize:vertical}
.slb-rt .slb-rt-qwhy:focus{outline:none;border-color:var(--b);box-shadow:0 0 0 3px rgba(1,136,254,.15)}
.slb-rt .slb-rt-qact .slb-rt-err{text-align:left}
.slb-rt .slb-rt-qact .slb-rt-fine{text-align:left}
@keyframes slb-rt-shake{20%{transform:translateX(-6px)}40%{transform:translateX(6px)}60%{transform:translateX(-4px)}80%{transform:translateX(4px)}}
@keyframes slb-rt-sk{0%{background-position:100% 50%}100%{background-position:0 50%}}
@media (min-width:768px){.slb-rt .slb-rt-gal{grid-template-columns:repeat(auto-fill,minmax(124px,1fr))}}
@media (hover:hover){.slb-rt .slb-rt-job:hover{border-color:var(--b)}.slb-rt .slb-rt-chip:hover{background:var(--b);border-color:var(--b);color:#fff}}
@media (prefers-reduced-motion:reduce){.slb-rt .slb-rt-sk,.slb-rt .slb-rt-boxes.is-shake{animation:none}}
@media (max-width:560px){.slb-rt .slb-rt-card{padding:18px 16px}.slb-rt .slb-rt-row{flex-direction:column}.slb-rt .slb-rt-q{flex:none;width:100%}.slb-rt .slb-rt-btn{width:100%}.slb-rt .slb-rt-explain{font-size:16px}.slb-rt .slb-rt-steps.slb-rt-steps>li{font-size:11.5px}.slb-rt .slb-rt-facts{grid-template-columns:repeat(2,minmax(0,1fr))}.slb-rt .slb-rt-ask{flex-direction:column;align-items:flex-start}.slb-rt .slb-rt-qbtns .slb-rt-btn{width:100%}.slb-rt .slb-rt-qtotal b{font-size:20px}}
EOD;
        return '<style id="slb-rt-css" data-no-optimize="1" data-no-minify="1">' . "\n" . $css . "\n</style>\n";
    }

    public function footer_script() {
        if (empty($GLOBALS['slb_rt_used'])) { return; }
        $js = <<<'EOD'
/* slb-repair-tracker — the marker WP Rocket's Delay-JS exclusion matches. */
(function () {
  'use strict';
  /* WP Rocket parks click/key listeners until the first interaction unless they say isRocket. */
  function on(el, type, fn) { if (el) { el.addEventListener(type, fn, { isRocket: true }); } }
  function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
  var BN = { '০': '0', '১': '1', '২': '2', '৩': '3', '৪': '4', '৫': '5', '৬': '6', '৭': '7', '৮': '8', '৯': '9' };
  function ascii(s) { return String(s || '').replace(/[০-৯]/g, function (c) { return BN[c]; }); }
  function load(k) { try { return JSON.parse(window.localStorage.getItem(k) || 'null'); } catch (e) { return null; } }
  function save(k, v) { try { window.localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
  var IC = {
    lock: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"></rect><path d="M8 11V8a4 4 0 0 1 8 0v3"></path></svg>',
    truck: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h11v9H3z"></path><path d="M14 9h4l3 3v3h-7"></path><circle cx="7" cy="18" r="1.6"></circle><circle cx="17" cy="18" r="1.6"></circle></svg>',
    chat: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11.5a8 8 0 0 1-11.8 7L4 20l1.5-4.2A8 8 0 1 1 20 11.5z"></path></svg>',
    phone: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h3l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v3a3 3 0 0 1-3 3A15 15 0 0 1 3 6a3 3 0 0 1 3-3z"></path></svg>',
    part: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="7" width="10" height="10" rx="1.5"></rect><rect x="10" y="10" width="4" height="4" rx=".6"></rect><path d="M9.5 3.5V7M14.5 3.5V7M9.5 17v3.5M14.5 17v3.5M3.5 9.5H7M3.5 14.5H7M17 9.5h3.5M17 14.5h3.5"></path></svg>',
    service: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14.7 6.3a4 4 0 0 0-5.2 5.2L4 17l3 3 5.5-5.5a4 4 0 0 0 5.2-5.2l-2.5 2.5-2.3-.7-.7-2.3z"></path><path d="M5.5 4l3 3M4 5.5L5.5 4l1 .2 3.2 3.2-1.3 1.3-3.2-3.2z"></path><path d="M15 15l5 5-1.6 1.6-5-5"></path></svg>',
    x: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"></path></svg>',
    prev: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"></path></svg>',
    next: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"></path></svg>'
  };

  /* What was typed: the same rules as the server, only to label the box while typing. */
  function kindOf(raw) {
    var q = ascii(raw).trim().replace(/^(job\s*sheet|job|js|no\.?|#)\s*[:#.]*\s*/i, '');
    var c = q.replace(/[\s\-.]+/g, ''), d = q.replace(/\D+/g, '');
    if (!q) { return ''; }
    if (/^\+?[\d\s\-().]+$/.test(q) && (/^01[3-9]\d{8}$/.test(d) || /^8801[3-9]\d{8}$/.test(d) || /^1[3-9]\d{8}$/.test(d))) { return 'phone'; }
    if (/^20\d{2}\s*[\/\\\-_.\s]\s*\d{1,6}$/.test(q) || /^20\d{6}$/.test(c) || /^\d{1,4}$/.test(c)) { return 'job'; }
    if (/^[A-Za-z0-9]{6,30}$/.test(c) && /\d/.test(c)) { return 'serial'; }
    return '';
  }

  /* One box per digit (the SMS code and the "last 4 digits"). */
  function boxes(wrap, n, label, done) {
    var list = [], i;
    wrap.innerHTML = '';
    for (i = 0; i < n; i++) {
      var b = document.createElement('input');
      b.type = 'text'; b.className = 'slb-rt-box'; b.maxLength = 1; b.setAttribute('inputmode', 'numeric');
      b.setAttribute('aria-label', label.replace('{n}', i + 1));
      b.autocomplete = i === 0 ? 'one-time-code' : 'off';
      wrap.appendChild(b); list.push(b);
    }
    function val() { return list.map(function (b) { return b.value; }).join(''); }
    function spread(text, from) {
      var d = ascii(text).replace(/\D+/g, '').split('');
      for (var k = from; k < n && d.length; k++) { list[k].value = d.shift(); }
      var next = Math.min(n - 1, val().length);
      list[next].focus();
      if (val().length === n) { done(val()); }
    }
    list.forEach(function (b, idx) {
      on(b, 'input', function () {
        wrap.classList.remove('is-bad');
        var v = ascii(b.value).replace(/\D+/g, '');
        if (v.length > 1) { b.value = ''; spread(v, idx); return; }
        b.value = v;
        if (v && idx < n - 1) { list[idx + 1].focus(); }
        if (val().length === n) { done(val()); }
      });
      on(b, 'keydown', function (e) {
        if (e.key === 'Backspace' && !b.value && idx > 0) { list[idx - 1].value = ''; list[idx - 1].focus(); e.preventDefault(); }
        if (e.key === 'ArrowLeft' && idx > 0) { list[idx - 1].focus(); e.preventDefault(); }
        if (e.key === 'ArrowRight' && idx < n - 1) { list[idx + 1].focus(); e.preventDefault(); }
      });
      on(b, 'paste', function (e) {
        var t = (e.clipboardData || window.clipboardData).getData('text');
        e.preventDefault(); list.forEach(function (x) { x.value = ''; }); spread(t, 0);
      });
    });
    return {
      fill: function (code) { list.forEach(function (x) { x.value = ''; }); spread(code, 0); },
      focus: function () { list[0].focus(); },
      bad: function () { list.forEach(function (x) { x.value = ''; }); wrap.classList.add('is-bad', 'is-shake'); setTimeout(function () { wrap.classList.remove('is-shake'); }, 400); list[0].focus(); }
    };
  }

  function init(root) {
    if (root.getAttribute('data-ready')) { return; }
    root.setAttribute('data-ready', '1');
    var T = {}; try { T = JSON.parse(root.getAttribute('data-i18n') || '{}'); } catch (e) {}
    var api = root.getAttribute('data-api'), qapi = root.getAttribute('data-qapi') || '', papi = root.getAttribute('data-papi') || '', lang = root.getAttribute('data-lang') || 'en';
    var wa = root.getAttribute('data-wa') || '', tel = root.getAttribute('data-phone') || '';
    var form = root.querySelector('.slb-rt-search'), input = root.querySelector('.slb-rt-q'), go = root.querySelector('.slb-rt-go');
    var kindEl = root.querySelector('.slb-rt-kind'), helpEl = root.querySelector('.slb-rt-help'), msgEl = root.querySelector('.slb-rt-msg');
    var againEl = root.querySelector('.slb-rt-again'), out = root.querySelector('.slb-rt-out');
    var cur = { q: '', sn: '' }, busy = false, timer = null, photos = [];

    /* A number inside a Bangla sentence is written in Bangla digits. */
    function num(n) { return lang === 'bn' ? String(n).replace(/\d/g, function (c) { return '০১২৩৪৫৬৭৮৯'.charAt(c); }) : String(n); }
    function tokens() { var t = load('slbRepairTok'); return Array.isArray(t) ? t.slice(-8) : []; }
    function keep(tok) { if (!tok) { return; } var t = tokens().filter(function (x) { return x !== tok; }); t.push(tok); save('slbRepairTok', t.slice(-8)); }
    function say(text) { msgEl.textContent = text || ''; msgEl.hidden = !text; }
    function card(cls, html) { return '<div class="slb-rt-card ' + cls + '">' + html + '</div>'; }

    function label() {
      var k = kindOf(input.value);
      kindEl.hidden = !k;
      if (k) { kindEl.textContent = '✓ ' + T['is_' + k]; }
    }
    on(input, 'input', function () { say(''); label(); });

    /* Courier tracking inside a note: a Pathao consignment ID becomes a tappable chip.
       Runs on ALREADY-ESCAPED text and matches only [A-Z0-9], so it cannot carry markup. */
    function noteHtml(raw) {
      var html = esc(raw).replace(/\n/g, '<br>'), chips = [];
      function stash(id) { chips.push(String(id).toUpperCase()); return '\u0000C' + (chips.length - 1) + '\u0000'; }
      html = html.replace(/https?:\/\/[^\s<]*pathao[^\s<]*consignment_id=([A-Za-z0-9]+)/gi, function (m, id) { return stash(id); });
      html = html.replace(/\b([A-Z]{2,3}\d{6,8}[A-Z0-9]{4,10})\b/g, function (m, id) { return stash(id); });
      return html.replace(/\u0000C(\d+)\u0000/g, function (m, i) {
        var id = chips[parseInt(i, 10)];
        return '<a class="slb-rt-chip" href="https://merchant.pathao.com/public-tracking?consignment_id=' + encodeURIComponent(id) + '" target="_blank" rel="noopener noreferrer" title="' + esc(T.track) + '">' + IC.truck + '<span>' + id + '</span></a>';
      });
    }

    function post(extra) {
      var body = { q: cur.q, sn: cur.sn, lang: lang, tok: tokens() };
      Object.keys(extra || {}).forEach(function (k) { body[k] = extra[k]; });
      return fetch(api, { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'omit', body: JSON.stringify(body) })
        .then(function (r) { return r.json(); });
    }

    function skeleton() {
      out.innerHTML = card('', '<div class="slb-rt-sk" style="width:40%"></div><div class="slb-rt-sk" style="width:85%;height:20px"></div><div class="slb-rt-sk" style="width:100%;height:44px"></div><div class="slb-rt-sk" style="width:70%;margin:0"></div><span class="screen-reader-text">' + esc(T.loading) + '</span>');
    }

    function search(extra, quiet) {
      if (busy) { return Promise.resolve(null); }
      busy = true; go.disabled = true; say('');
      if (!quiet) { skeleton(); }
      return post(extra).then(function (r) {
        busy = false; go.disabled = false;
        return r;
      }).catch(function () {
        busy = false; go.disabled = false;
        return { ok: false, code: 'net', message: T.net };
      });
    }

    function show(r) {
      if (!r) { return; }
      if (timer) { clearInterval(timer); timer = null; }
      if (r.token) { keep(r.token); }
      if (r.ok && r.confirm) { return gateOnly(r); }
      if (r.ok && r.job) { return job(r); }
      if (r.code === 'otp_sent') { return otp(r); }
      if (r.code === 'invalid') { out.innerHTML = ''; say(r.message); input.focus(); return; }
      if (r.code === 'not_found') { return notFound(); }
      out.innerHTML = card('slb-rt-center', '<p class="slb-rt-explain" style="margin:0 0 12px">' + esc(r.message || T.net) + '</p><button type="button" class="slb-rt-btn is-ghost slb-rt-retry">' + esc(T.retry) + '</button>');
      on(out.querySelector('.slb-rt-retry'), 'click', function () { search().then(show); });
    }

    function start(q, sn) {
      cur = { q: String(q || '').trim(), sn: String(sn || '').trim() };
      if (!cur.q) { say(T.label); input.focus(); return; }
      search().then(function (r) { show(r); if (r && r.ok) { reveal(); } });
    }

    function reveal() {
      var r = out.getBoundingClientRect();
      if (r.top >= 0 && r.top < window.innerHeight * 0.6) { return; }
      var hdr = document.querySelector('.header-wrapper.stuck, #header.has-sticky .header-wrapper');
      window.scrollTo({ top: Math.max(0, r.top + window.pageYOffset - (hdr ? hdr.getBoundingClientRect().height : 0) - 14), behavior: 'smooth' });
    }

    function askRow(no) {
      var text = encodeURIComponent((T.wa_text || '').replace('{no}', no || ''));
      var btns = (wa ? '<a class="slb-rt-wa" href="https://wa.me/' + esc(wa) + '?text=' + text + '" target="_blank" rel="noopener noreferrer">' + IC.chat + esc(T.wa) + '</a>' : '') +
                 (tel ? '<a class="slb-rt-tel" href="tel:' + esc(tel.replace(/[^\d+]/g, '')) + '">' + IC.phone + esc(T.call) + '</a>' : '');
      return btns ? card('slb-rt-ask', '<strong>' + esc(T.ask) + '</strong><div class="slb-rt-ask-btns">' + btns + '</div>') : '';
    }

    function notFound() {
      out.innerHTML = card('', '<div class="slb-rt-h">' + esc(T.nf_h) + '</div><ul class="slb-rt-tips"><li>' + esc(T.nf_1) + '</li><li>' + esc(T.nf_2) + '</li><li>' + esc(T.nf_3) + '</li></ul>') + askRow('');
    }

    function fact(k, v, cls) { return v ? '<div class="slb-rt-fact"><span class="slb-rt-k">' + esc(k) + '</span><span class="slb-rt-v' + (cls ? ' ' + cls : '') + '">' + esc(v) + '</span></div>' : ''; }

    /* The repair quotation: the owner approves or declines it here; the ERP gets the answer. */
    /* The visitor has the job number only: confirming it is theirs is the card's one job. */
    function quoteGate(gate) {
      var h = '<p class="slb-rt-explain slb-rt-qg-h">' + esc(T.qg_h) + '</p><p class="slb-rt-lead" style="margin:0">' + esc(T.qg_p) + '</p>';
      var help = (wa ? '<a href="https://wa.me/' + esc(wa) + '?text=' + encodeURIComponent((T.wa_text || '').replace('{no}', '')) + '" target="_blank" rel="noopener noreferrer">' + esc(T.wa) + '</a>' : '') +
        (wa && tel ? ' · ' : '') + (tel ? '<a href="tel:' + esc(tel.replace(/[^\d+]/g, '')) + '">' + esc(T.call) + '</a>' : '');
      if (!gate || !gate.last4) { return h + '<p class="slb-rt-qg-help" style="text-align:left">' + esc(T.qg_nomob) + (help ? ' ' + help : '') + '</p>'; }
      return h + '<div class="slb-rt-gate slb-rt-qg-box"><div class="slb-rt-qg-top"><div class="slb-rt-lock">' + IC.lock + '</div><div><b>' + esc(T.qg_step) + '</b>' +
        '<small>' + esc(T.qg_num) + '</small><span class="slb-rt-qg-eg">' + esc(T.qg_eg).replace(/\{d\}/g, '<b>' + esc(T.qg_d) + '</b>') + '</span></div></div>' +
        '<div class="slb-rt-boxes"></div><p class="slb-rt-err" role="alert" hidden></p><p class="slb-rt-fine">' + esc(T.gate_once) + '</p></div>' +
        (help ? '<p class="slb-rt-qg-help">' + esc(T.qg_help) + ' ' + help + '</p>' : '');
    }
    function quoteHtml(j, notice, gate) {
      var q = j.quote;
      if (!q) { return ''; }
      var head = function (st) { return '<div class="slb-rt-qhead"><div class="slb-rt-h" style="margin:0">' + esc(T.q_h) + '</div><span class="slb-rt-qstate">' + esc(st === 'approved' ? T.q_ok : (st === 'declined' ? (q.via === 'no_answer' ? T.q_closed : T.q_no) : T.q_wait)) + '</span></div>'; };
      if (j.view !== 'full') {
        return q.waiting ? card('slb-rt-quote is-waiting slb-rt-qgate', head('waiting') + quoteGate(gate)) : '';
      }
      var st = q.state;
      var lines = (q.lines || []).map(function (l) {
        var k = l.kind === 'service' ? 'service' : 'part';
        return '<li><span class="slb-rt-part-ic' + (k === 'service' ? ' is-service' : '') + (l.img ? ' has-img' : '') + '" data-kind="' + k + '">' + (l.img ? '<img src="' + esc(l.img) + '" alt="" loading="lazy" decoding="async" width="44" height="44">' : IC[k]) + '</span>' +
          '<span class="slb-rt-part-n">' + esc(l.name) + '<small>' + esc(l.covered ? T.q_covered : l.qty + ' × ' + l.each) + '</small></span>' +
          '<span class="slb-rt-qamt' + (l.covered ? ' is-free' : '') + '">' + esc(l.covered ? T.q_free : l.total) + '</span></li>';
      }).join('');
      var lead = st === 'approved' ? T.q_ok_p.replace('{when}', q.decided || '')
        : (st === 'declined' ? (q.via === 'no_answer' ? T.q_exp_p : T.q_no_p).replace('{when}', q.decided || '')
        : T.q_lead + (q.by ? ' ' + T.q_by.replace('{date}', q.by) : ''));
      var top = notice ? '<div class="slb-rt-qnotice' + (st === 'waiting' ? ' is-warn' : '') + '" role="status">' + esc(notice) + '</div>' : '';
      var list = '<ul class="slb-rt-parts slb-rt-qlines">' + lines + '</ul>' +
        '<div class="slb-rt-qtotal"><span>' + esc(T.q_total) + '</span><b>' + esc(q.total) + '</b></div>' +
        (q.note ? '<div class="slb-rt-tn"><b>' + esc(T.q_note) + ':</b> ' + noteHtml(q.note) + '</div>' : '');
      /* Approved: the quotation IS this repair's parts and service (one card, prices kept). */
      if (st === 'approved') {
        var newer = q.newer ? '<div class="slb-rt-qnotice" role="status">' + esc(T.q_newer.replace('{no}', q.newer.no).replace('{total}', q.newer.total).replace('{when}', q.newer.when || '')) + '</div>' : '';
        return card('slb-rt-quote is-approved', top + newer + '<div class="slb-rt-qhead"><div class="slb-rt-h" style="margin:0">' + esc(T.parts_svc) + '</div><span class="slb-rt-qstate">' + esc(T.q_ok) + '</span></div>' +
          '<p class="slb-rt-lead" style="margin:6px 0 12px">' + esc(lead) + '</p>' + list + payHtml(q.pay));
      }
      /* The approved repair could not be done: why, what happens next, the money; the lines on request. */
      if (st === 'cancelled') {
        var nd = q.nd || {}, why = T['nd_' + (nd.why || 'other')] || T.nd_other;
        return card('slb-rt-quote is-declined', top + '<div class="slb-rt-qhead"><div class="slb-rt-h" style="margin:0">' + esc(T.q_h) + '</div><span class="slb-rt-qstate">' + esc(T.q_nd) + '</span></div>' +
          '<p class="slb-rt-lead" style="margin:6px 0 0">' + esc(why) + (nd.why === 'other' && nd.note ? ' ' + esc(nd.note) : '') + ' ' + esc(T.nd_next) + '</p>' +
          '<details class="slb-rt-qmore"><summary>' + esc(T.q_see.replace('{total}', q.total)) + '</summary>' + list + '</details>' + payHtml(q.pay));
      }
      /* Declined / closed: what happens next first; the lines only on request. */
      if (st === 'declined') {
        return card('slb-rt-quote is-declined', top + head(st) + '<p class="slb-rt-lead" style="margin:6px 0 0">' + esc(lead) + '</p>' +
          '<details class="slb-rt-qmore"><summary>' + esc(T.q_see.replace('{total}', q.total)) + '</summary>' + list + '</details>' + payHtml(q.pay));
      }
      var h = top + head(st) + '<p class="slb-rt-lead" style="margin:6px 0 12px">' + esc(lead) + '</p>' + list;
      if (st === 'waiting') {
        h += '<div class="slb-rt-qact">' +
          '<div class="slb-rt-qbtns slb-rt-qmain"><button type="button" class="slb-rt-btn is-ok slb-rt-qyes">' + esc(T.q_approve) + '</button><button type="button" class="slb-rt-btn is-ghost slb-rt-qno">' + esc(T.q_decline) + '</button></div>' +
          '<div class="slb-rt-qconfirm" hidden><p class="slb-rt-explain" style="margin:0 0 4px;font-size:16px">' + esc(T.q_sure.replace('{total}', q.total)) + '</p><p class="slb-rt-lead" style="margin:0 0 12px">' + esc(T.q_sure_p) + '</p>' +
            '<div class="slb-rt-qbtns"><button type="button" class="slb-rt-btn is-ok slb-rt-qgo" data-d="approve">' + esc(T.q_yes) + '</button><button type="button" class="slb-rt-btn is-ghost slb-rt-qback">' + esc(T.q_cancel) + '</button></div></div>' +
          '<div class="slb-rt-qdecline" hidden><label class="slb-rt-lbl" for="slb-rt-qwhy">' + esc(T.q_why) + '</label><textarea id="slb-rt-qwhy" class="slb-rt-qwhy" rows="2" maxlength="300" placeholder="' + esc(T.q_why_ph) + '"></textarea>' +
            '<div class="slb-rt-qbtns"><button type="button" class="slb-rt-btn is-danger slb-rt-qgo" data-d="decline">' + esc(T.q_decline_go) + '</button><button type="button" class="slb-rt-btn is-ghost slb-rt-qback">' + esc(T.q_cancel) + '</button></div></div>' +
          '<p class="slb-rt-err slb-rt-qerr" role="alert" hidden></p>' + (q.payon ? '<p class="slb-rt-paynote">' + esc(T.q_paynote) + '</p>' : '') + '<p class="slb-rt-fine">' + esc(T.q_ask) + '</p></div>';
      }
      return card('slb-rt-quote is-' + esc(st), h);
    }
    /* Paying an approved quotation online: what was paid, then "Pay online" -> the delivery address -> WooCommerce. */
    function payHtml(p) {
      if (!p) { return ''; }
      var rows = (p.rows || []).map(function (x) {
        return '<li class="is-' + esc(x.what) + '">' + esc((x.what === 'paid' ? T.pay_row : T.pay_ref).replace('{amount}', x.amount).replace('{date}', x.at).replace('{no}', x.no || '')) + '</li>';
      }).join('');
      var h = rows ? '<ul class="slb-rt-paid">' + rows + '</ul>' : '';
      if (!p.open) {
        return h + (p.reason === 'paid' && rows ? '<p class="slb-rt-paydone">' + esc(T.pay_done) + '</p>' : '') +
          (p.reason === 'checking' ? '<p class="slb-rt-paydone is-wait">' + esc(T.pay_check) + '</p>' : '') +
          (p.refund ? '<p class="slb-rt-paydone is-refund">' + esc(T.pay_refund.replace('{amount}', p.refund)) + '</p>' : '');
      }
      var a = p.addr || {}, field = function (k, label, type, val) {
        return '<label class="slb-rt-lbl" for="slb-rt-pay-' + k + '">' + esc(label) + '</label>' + (type === 'area'
          ? '<textarea id="slb-rt-pay-' + k + '" class="slb-rt-in" data-k="' + k + '" rows="2" maxlength="300">' + esc(val || '') + '</textarea>'
          : '<input id="slb-rt-pay-' + k + '" class="slb-rt-in" data-k="' + k + '" type="' + type + '" maxlength="' + (k === 'phone' ? 20 : 100) + '" value="' + esc(val || '') + '"' + (k === 'phone' ? ' inputmode="tel"' : '') + '>');
      };
      /* cash on delivery is the default and needs nothing; online is the customer's choice */
      return h + '<div class="slb-rt-pay"><div class="slb-rt-h" style="margin:0 0 2px;font-size:16px">' + esc((p.paid ? T.pay_how_rest : T.pay_how).replace('{amount}', p.balance)) + '</div>' +
        '<div class="slb-rt-opts" role="radiogroup">' +
          '<label class="slb-rt-opt is-on"><input type="radio" name="slb-rt-paywith" value="cod" checked><span><b>' + esc(T.pay_cod_t) + '</b><small>' + esc(T.pay_cod_p.replace('{amount}', p.balance)) + '</small></span></label>' +
          '<label class="slb-rt-opt"><input type="radio" name="slb-rt-paywith" value="online"><span><b>' + esc(T.pay_on_t) + '</b><small>' + esc(T.pay_on_p) + '</small></span></label>' +
        '</div>' +
        '<div class="slb-rt-pay-form" hidden><div class="slb-rt-h" style="margin:0 0 10px;font-size:16px">' + esc(T.pay_addr_h) + '</div>' +
        '<div class="slb-rt-pay-grid"><div>' + field('name', T.pay_name, 'text', a.name) + '</div><div>' + field('phone', T.pay_phone, 'tel', a.phone) + '</div></div>' +
        field('line', T.pay_line, 'area', a.line) + field('city', T.pay_city, 'text', a.city) +
        '<p class="slb-rt-err slb-rt-pay-err" role="alert" hidden></p>' +
        '<div class="slb-rt-qbtns"><button type="button" class="slb-rt-btn is-ok slb-rt-pay-next">' + esc(T.pay_next.replace('{amount}', p.balance)) + '</button></div>' +
        '<p class="slb-rt-fine">' + esc(T.pay_safe) + '</p></div></div>';
    }
    function payWire(j) {
      var box = out.querySelector('.slb-rt-pay');
      if (!box || !papi) { return; }
      var form = box.querySelector('.slb-rt-pay-form'), err = box.querySelector('.slb-rt-pay-err'), next = box.querySelector('.slb-rt-pay-next');
      function choose(r) {
        if (!r) { return; }
        r.checked = true;
        Array.prototype.forEach.call(box.querySelectorAll('.slb-rt-opt'), function (o) { o.classList.toggle('is-on', o.querySelector('input') === r); });
        var online = r.value === 'online', was = !form.hidden;
        form.hidden = !online; err.hidden = true;
        if (online && !was) { var f = form.querySelector('.slb-rt-in'); if (f) { f.focus(); } }
      }
      Array.prototype.forEach.call(box.querySelectorAll('.slb-rt-opt'), function (o) {
        var r = o.querySelector('input');
        /* WP Rocket's Delay JS cancels (and later replays) the page's first click at the window: a
           replayed click does not tick a radio. Stop the click here, before it gets there, and set
           the choice ourselves (idempotent: a replay changes nothing). */
        on(o, 'click', function (e) { e.stopPropagation(); choose(r); });
        on(r, 'change', function () { if (r.checked) { choose(r); } });
      });
      on(next, 'click', function () {
        if (next.disabled) { return; }
        var addr = {};
        Array.prototype.forEach.call(form.querySelectorAll('.slb-rt-in'), function (x) { addr[x.getAttribute('data-k')] = String(x.value || '').trim(); });
        if (addr.name.length < 2 || !/^(\+?88)?01[3-9]\d{8}$/.test(ascii(addr.phone).replace(/[\s\-]/g, '')) || addr.line.length < 6 || addr.city.length < 2) { err.textContent = T.pay_fill; err.hidden = false; return; }
        var label = next.textContent;
        next.disabled = true; next.textContent = T.pay_wait; err.hidden = true;
        var body = { q: j.no, sn: cur.sn, lang: lang, tok: tokens(), address: addr, back: window.location.origin + window.location.pathname };
        fetch(papi, { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'omit', body: JSON.stringify(body) })
          .then(function (r) { return r.json(); })
          .then(function (r) {
            if (r && r.ok && r.pay_url) { window.location.href = r.pay_url; return; }
            next.disabled = false; next.textContent = label; err.textContent = (r && r.message) || T.net; err.hidden = false;
          })
          .catch(function () { next.disabled = false; next.textContent = label; err.textContent = T.net; err.hidden = false; });
      });
    }
    function quoteWire(j) {
      var box = out.querySelector('.slb-rt-quote .slb-rt-qact');
      if (!box || !qapi) { return; }
      var main = box.querySelector('.slb-rt-qmain'), conf = box.querySelector('.slb-rt-qconfirm'), dec = box.querySelector('.slb-rt-qdecline'), err = box.querySelector('.slb-rt-qerr');
      function only(el) { main.hidden = el !== main; conf.hidden = el !== conf; dec.hidden = el !== dec; err.hidden = true; }
      on(box.querySelector('.slb-rt-qyes'), 'click', function () { only(conf); conf.querySelector('.slb-rt-qgo').focus(); });
      on(box.querySelector('.slb-rt-qno'), 'click', function () { only(dec); dec.querySelector('textarea').focus(); });
      Array.prototype.forEach.call(box.querySelectorAll('.slb-rt-qback'), function (b) { on(b, 'click', function () { only(main); }); });
      Array.prototype.forEach.call(box.querySelectorAll('.slb-rt-qgo'), function (b) {
        on(b, 'click', function () {
          if (b.disabled) { return; }
          var d = b.getAttribute('data-d'), label = b.textContent, all = box.querySelectorAll('button, textarea');
          function lock(v) { Array.prototype.forEach.call(all, function (x) { x.disabled = v; }); }
          lock(true); b.textContent = T.q_saving;
          var body = { q: j.no, sn: cur.sn, lang: lang, tok: tokens(), quote: j.quote.id, decision: d, reason: d === 'decline' ? dec.querySelector('textarea').value : '' };
          fetch(qapi, { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'omit', body: JSON.stringify(body) })
            .then(function (r) { return r.json(); })
            .then(function (r) {
              if (r && r.ok && r.job) {
                show(r);
                /* bring the answered card back into view, below the site's sticky header */
                var c = out.querySelector('.slb-rt-quote'), hdr = document.querySelector('.header-wrapper.stuck, #header.has-sticky .header-wrapper');
                if (c) { window.scrollTo({ top: Math.max(0, c.getBoundingClientRect().top + window.pageYOffset - (hdr ? hdr.getBoundingClientRect().height : 0) - 14), behavior: 'smooth' }); }
                return;
              }
              lock(false); b.textContent = label; err.textContent = (r && r.message) || T.net; err.hidden = false;
            })
            .catch(function () { lock(false); b.textContent = label; err.textContent = T.net; err.hidden = false; });
        });
      });
    }

    /* The "last 4 digits" step, used inside a result and on its own. */
    function gateHtml(gate, heading, text) {
      if (gate && gate.last4) {
        return card('slb-rt-gate', '<div class="slb-rt-gate-top"><div class="slb-rt-lock">' + IC.lock + '</div><div><div class="slb-rt-h" style="margin:0 0 3px">' + esc(heading) + '</div><p>' + esc(text) + '</p>' +
          '<span class="slb-rt-qg-eg">' + esc(T.qg_eg).replace(/\{d\}/g, '<b>' + esc(T.qg_d) + '</b>') + '</span></div></div>' +
          '<div class="slb-rt-boxes"></div><p class="slb-rt-err" role="alert" hidden></p><p class="slb-rt-fine">' + esc(T.gate_once) + '</p>');
      }
      return card('slb-rt-gate', '<div class="slb-rt-gate-top"><div class="slb-rt-lock">' + IC.lock + '</div><div><div class="slb-rt-h" style="margin:0 0 3px">' + esc(heading) + '</div><p>' + esc(T.gate_alt) + '</p></div></div>');
    }
    var toQuote = false;
    function gateWire() {
      var wrap = out.querySelector('.slb-rt-gate .slb-rt-boxes');
      if (!wrap) { return; }
      var err = out.querySelector('.slb-rt-gate .slb-rt-err'), fromQuote = !!wrap.closest('.slb-rt-qgate');
      var bx = boxes(wrap, 4, T.digit, function (code) {
        search({ last4: code }, true).then(function (r) {
          if (r && r.ok && r.job && r.job.view === 'full') { toQuote = fromQuote; show(r); return; }
          bx.bad();
          err.textContent = ((r && r.message) || T.net) + (r && typeof r.left === 'number' && r.left > 0 ? ' ' + T.gate_left.replace('{n}', num(r.left)) : '');
          err.hidden = false;
        });
      });
      return bx;
    }
    function gateOnly(r) {
      out.innerHTML = gateHtml(r.gate, T.confirm_h, T.confirm_p.replace('{no}', r.no || '')) + askRow(r.no || '');
      var bx = gateWire(); if (bx) { bx.focus(); }
      tapToDigits();
    }
    /* A 4-digit box: a tap anywhere on its card puts the cursor in the first empty box. */
    function tapToDigits() {
      Array.prototype.forEach.call(out.querySelectorAll('.slb-rt-gate'), function (g) {
        var c = g.closest('.slb-rt-qgate') || g;
        if (c.getAttribute('data-tap')) { return; }
        c.setAttribute('data-tap', '1');
        on(c, 'click', function (e) {
          if (e.target.closest('a, input, button, textarea')) { return; }
          var bs = c.querySelectorAll('.slb-rt-box'), k;
          for (k = 0; k < bs.length; k++) { if (!bs[k].value) { bs[k].focus(); return; } }
          if (bs.length) { bs[bs.length - 1].focus(); }
        });
      });
    }

    function otp(r) {
      var n = r.length || 4;
      out.innerHTML = card('slb-rt-gate', '<div class="slb-rt-gate-top"><div class="slb-rt-lock">' + IC.lock + '</div><div><div class="slb-rt-h" style="margin:0 0 3px">' + esc(T.otp_h) + '</div><p>' + esc(T.otp_p.replace('{n}', num(n)).replace('{phone}', r.phone || '')) + '</p></div></div>' +
        '<div class="slb-rt-boxes"></div><p class="slb-rt-err" role="alert" hidden></p>' +
        '<p class="slb-rt-fine slb-rt-two"><button type="button" class="slb-rt-link slb-rt-resend" disabled></button><button type="button" class="slb-rt-link slb-rt-other">' + esc(T.otp_other) + '</button></p>');
      var err = out.querySelector('.slb-rt-err'), resend = out.querySelector('.slb-rt-resend');
      var bx = boxes(out.querySelector('.slb-rt-boxes'), n, T.digit, function (code) {
        search({ otp: code }, true).then(function (res) {
          if (res && res.ok) { show(res); return; }
          bx.bad(); err.textContent = (res && res.message) || T.net; err.hidden = false;
        });
      });
      var left = r.resend_wait || 30;
      function tick() {
        if (left > 0) { resend.disabled = true; resend.textContent = T.otp_wait.replace('{s}', num(left)); left--; }
        else { resend.disabled = false; resend.textContent = T.otp_resend; clearInterval(timer); timer = null; }
      }
      tick(); timer = setInterval(tick, 1000);
      on(resend, 'click', function () { search({}, true).then(show); });
      on(out.querySelector('.slb-rt-other'), 'click', function () { out.innerHTML = ''; input.value = ''; label(); input.focus(); });
      bx.focus();
      /* Android Chrome: read the code straight from the SMS (the customer taps "Allow" once). */
      if ('OTPCredential' in window && navigator.credentials && window.AbortController) {
        var ac = new AbortController();
        setTimeout(function () { ac.abort(); }, 180000);
        navigator.credentials.get({ otp: { transport: ['sms'] }, signal: ac.signal })
          .then(function (c) { if (c && c.code && out.contains(resend)) { bx.fill(c.code); } })
          .catch(function () {});
      }
      if (r.dev_otp) { err.textContent = 'TEST SITE code: ' + r.dev_otp; err.hidden = false; }
    }

    function job(r) {
      var j = r.job, full = j.view === 'full', h = '', i;
      save('slbRepairLast', j.no);
      if (r.stale) { h += '<div class="slb-rt-note">' + esc(T.stale) + '</div>'; }

      if (r.jobs && r.jobs.length > 1) {
        var list = '';
        for (i = 0; i < r.jobs.length; i++) {
          var o = r.jobs[i];
          list += '<button type="button" class="slb-rt-job' + (o.no === j.no ? ' is-on' : '') + (o.done ? ' is-done' : '') + '" data-no="' + esc(o.no) + '"><span><b>' + esc(o.no) + '</b><small>' + esc([o.model, o.received].filter(Boolean).join(' · ')) + '</small></span><em>' + esc(o.done ? T.done : o.status) + '</em></button>';
        }
        h += card('', '<div class="slb-rt-h">' + esc(T.yours_n) + '</div><div class="slb-rt-jobs">' + list + '</div>');
      }

      var steps = '';
      for (i = 1; i <= 5; i++) { steps += '<li class="' + (j.stage > i ? 'is-done' : (j.stage === i ? 'is-now' : '')) + '"' + (j.stage === i ? ' aria-current="step"' : '') + '>' + esc(T['s' + i]) + '</li>'; }
      h += card('slb-rt-main is-' + esc(j.tone), '<div class="slb-rt-top"><span class="slb-rt-badge"><i></i>' + esc(j.status || '-') + '</span><span class="slb-rt-no">' + esc(T.job) + ' <b>' + esc(j.no) + '</b></span></div>' +
        '<p class="slb-rt-explain">' + esc(j.explain) + '</p><ol class="slb-rt-steps">' + steps + '</ol>' +
        '<div class="slb-rt-facts">' + fact(T.model, j.model) + fact(T.received, j.received) + fact(T.due, j.due) + fact(T.warranty, j.warranty) + (full ? fact(T.cost, j.cost, 'is-money') : '') + '</div>');

      h += quoteHtml(j, r.notice, r.gate);
      var qGate = !full && j.quote && j.quote.waiting;

      if ((j.problems && j.problems.length) || j.accessories) {
        var pills = (j.problems || []).map(function (p) { return '<span class="slb-rt-pill">' + esc(p) + '</span>'; }).join('');
        h += card('', (pills ? '<div class="slb-rt-h">' + esc(T.problems) + '</div><div class="slb-rt-pills">' + pills + '</div>' : '') +
          (j.accessories ? '<p class="slb-rt-sub"' + (pills ? '' : ' style="margin:0"') + '><b>' + esc(T.accessories) + ':</b> ' + esc(j.accessories) + '</p>' : ''));
      }

      /* While a quotation waits (or was declined) nothing has been fitted yet: no "Parts we replaced". */
      var q = j.quote, unfitted = q && (q.waiting || q.state === 'waiting' || q.state === 'declined');
      var inQuote = full && q && q.state === 'approved';   /* the approved quotation card already lists them, with prices */
      if (j.parts && j.parts.length && !unfitted && !inQuote) {
        var svc = j.parts.some(function (p) { return p.kind === 'service'; });
        var pl = j.parts.map(function (p) { return '<li class="is-' + (p.kind === 'service' ? 'service' : 'part') + '"><span class="slb-rt-part-ic' + (p.kind === 'service' ? ' is-service' : '') + (p.img ? ' has-img' : '') + '" data-kind="' + (p.kind === 'service' ? 'service' : 'part') + '">' + (p.img ? '<img src="' + esc(p.img) + '" alt="" loading="lazy" decoding="async" width="44" height="44">' : (p.kind === 'service' ? IC.service : IC.part)) + '</span><span class="slb-rt-part-n">' + esc(p.name) + '</span><span class="slb-rt-part-q">× ' + esc(p.qty) + '</span></li>'; }).join('');
        h += card('', '<div class="slb-rt-h">' + esc(svc ? T.parts_svc : T.parts) + '</div><p class="slb-rt-lead">' + esc(svc ? T.parts_svc_p : T.parts_p) + '</p><ul class="slb-rt-parts">' + pl + '</ul>');
      }

      var tl = '';
      for (i = 0; i < (j.log || []).length; i++) {
        var a = j.log[i], note = String(a.note || ''), long = note.length > 170;
        tl += '<li><div class="slb-rt-ts">' + esc(a.status || '-') + (i === 0 ? '<span class="slb-rt-new">' + esc(T.latest) + '</span>' : '') + '</div>' +
          '<div class="slb-rt-tm">' + esc(a.at) + (a.by ? ' · ' + esc(T.by.replace('{name}', a.by)) : '') + '</div>' +
          (note ? '<div class="slb-rt-tn" data-i="' + i + '"><span>' + (long ? noteHtml(note.substring(0, 170)) + '…' : noteHtml(note)) + '</span>' + (long ? ' <button type="button" class="slb-rt-link slb-rt-more" style="margin:0" aria-expanded="false">' + esc(T.more) + '</button>' : '') + '</div>' : '') + '</li>';
      }
      h += card('', '<div class="slb-rt-h">' + esc(T.updates) + '</div>' + (tl ? '<ol class="slb-rt-tl">' + tl + '</ol>' : '<p class="slb-rt-empty">' + esc(T.no_updates) + '</p>'));

      photos = full ? (j.photos || []) : [];
      if (full) {
        var gal = '';
        for (i = 0; i < photos.length; i++) { gal += '<button type="button" class="slb-rt-ph" data-i="' + i + '"><img src="' + esc(photos[i].t) + '" alt="' + esc(T.photo_alt) + '" loading="lazy" decoding="async" width="180" height="180"></button>'; }
        var mine = fact(T.name, j.name) + fact(T.order, j.order) + fact(T.serial, j.serial);
        if (mine || gal) { h += card('', '<div class="slb-rt-h">' + esc(T.yours) + '</div><div class="slb-rt-facts">' + mine + '</div>' + (gal ? '<div class="slb-rt-gal" aria-label="' + esc(T.photos) + '">' + gal + '</div>' : '')); }
      } else if (r.gate && (r.gate.last4 || r.gate.otp) && !qGate) {
        /* (a waiting quotation asks for the digits in its own card: never twice) */
        h += gateHtml(r.gate, T.gate_h, T.gate_p);
      }
      h += askRow(j.no);
      out.innerHTML = h;

      gateWire();
      quoteWire(j);
      payWire(j);
      tapToDigits();
      if (toQuote && full) {
        toQuote = false;
        var qc = out.querySelector('.slb-rt-quote'), hd = document.querySelector('.header-wrapper.stuck, #header.has-sticky .header-wrapper');
        if (qc) {
          window.scrollTo({ top: Math.max(0, qc.getBoundingClientRect().top + window.pageYOffset - (hd ? hd.getBoundingClientRect().height : 0) - 14), behavior: 'smooth' });
          var yes = qc.querySelector('.slb-rt-qyes'); if (yes) { try { yes.focus({ preventScroll: true }); } catch (e2) { yes.focus(); } }
        }
      }
      /* A part picture that will not load gives its place back to the icon. */
      Array.prototype.forEach.call(out.querySelectorAll('.slb-rt-part-ic img'), function (im) {
        on(im, 'error', function () { var t = im.parentNode; t.classList.remove('has-img'); t.innerHTML = t.getAttribute('data-kind') === 'service' ? IC.service : IC.part; });
      });
      Array.prototype.forEach.call(out.querySelectorAll('.slb-rt-job'), function (b) {
        on(b, 'click', function () { if (b.classList.contains('is-on')) { return; } search({ job: b.getAttribute('data-no') }, true).then(show); });
      });
      Array.prototype.forEach.call(out.querySelectorAll('.slb-rt-more'), function (b) {
        on(b, 'click', function () {
          var box = b.parentNode, note = String(j.log[parseInt(box.getAttribute('data-i'), 10)].note || ''), open = b.getAttribute('aria-expanded') === 'true';
          box.querySelector('span').innerHTML = open ? noteHtml(note.substring(0, 170)) + '…' : noteHtml(note);
          b.setAttribute('aria-expanded', open ? 'false' : 'true'); b.textContent = open ? T.more : T.less;
        });
      });
      Array.prototype.forEach.call(out.querySelectorAll('.slb-rt-ph'), function (b) {
        on(b, 'click', function () { lightbox(parseInt(b.getAttribute('data-i'), 10), b); });
      });
      againEl.hidden = true;
    }

    /* Photos, full screen: Esc closes, arrows move, focus returns to the thumbnail. */
    var lb = null, lbAt = 0, lbFrom = null;
    function lightbox(i, from) {
      if (!lb) {
        lb = document.createElement('div'); lb.className = 'slb-rt-lb'; lb.hidden = true; lb.setAttribute('role', 'dialog'); lb.setAttribute('aria-modal', 'true'); lb.setAttribute('aria-label', T.photos);
        lb.innerHTML = '<img alt=""><button type="button" class="slb-rt-lb-x" aria-label="' + esc(T.close) + '">' + IC.x + '</button><button type="button" class="slb-rt-lb-p" aria-label="' + esc(T.prev) + '">' + IC.prev + '</button><button type="button" class="slb-rt-lb-n" aria-label="' + esc(T.next) + '">' + IC.next + '</button>';
        document.body.appendChild(lb);
        on(lb, 'click', function (e) { if (e.target === lb || e.target.closest('.slb-rt-lb-x')) { shut(); } else if (e.target.closest('.slb-rt-lb-p')) { move(-1); } else if (e.target.closest('.slb-rt-lb-n')) { move(1); } });
        /* On the window, before anything else: while a photo is open, Esc and the arrows belong to it
           (the site's campaign popup also listens for Esc and used to take the key). */
        window.addEventListener('keydown', function (e) {
          if (!lb || lb.hidden || ['Escape', 'ArrowLeft', 'ArrowRight'].indexOf(e.key) < 0) { return; }
          e.preventDefault(); e.stopImmediatePropagation();
          if (e.key === 'Escape') { shut(); } else { move(e.key === 'ArrowLeft' ? -1 : 1); }
        }, { capture: true, isRocket: true });
      }
      lbFrom = from; lbAt = i; paint(); lb.hidden = false; lb.querySelector('.slb-rt-lb-x').focus();
    }
    function paint() {
      lb.querySelector('img').src = photos[lbAt].f;
      lb.querySelector('.slb-rt-lb-p').hidden = lb.querySelector('.slb-rt-lb-n').hidden = photos.length < 2;
    }
    function move(d) { if (photos.length > 1) { lbAt = (lbAt + d + photos.length) % photos.length; paint(); } }
    function shut() { lb.hidden = true; lb.querySelector('img').src = ''; if (lbFrom) { lbFrom.focus(); } }

    on(form, 'submit', function (e) { e.preventDefault(); e.stopPropagation(); start(input.value, ''); });
    on(go, 'click', function (e) { e.preventDefault(); e.stopPropagation(); start(input.value, ''); });

    /* The SMS link: /repair-status/?job=2026/0112 (and &sn=serial). Opens with no typing. */
    var p = null; try { p = new URLSearchParams(window.location.search); } catch (e) {}
    var linked = p ? (p.get('job') || p.get('j') || p.get('q') || '').trim() : '';
    if (linked) {
      input.value = linked; label();
      start(linked, p.get('sn') || '');
    } else {
      var last = load('slbRepairLast');
      if (typeof last === 'string' && /^20\d{2}\/\d{4,6}$/.test(last)) {
        againEl.textContent = T.again.replace('{no}', last); againEl.hidden = false;
        on(againEl, 'click', function () { input.value = last; label(); start(last, ''); });
      }
    }
  }

  function boot() { Array.prototype.forEach.call(document.querySelectorAll('.slb-rt'), init); }
  /* Back from the payment page (the browser's page cache): start fresh, not with a stuck "Opening…" button. */
  window.addEventListener('pageshow', function (e) { if (e.persisted && document.querySelector('.slb-rt .slb-rt-pay')) { window.location.reload(); } });
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot, { isRocket: true }); } else { boot(); }
})();
EOD;
        echo '<script id="slb-repair-tracker-js" data-no-optimize="1" data-no-minify="1" data-no-defer="1" data-cfasync="false">' . "\n" . $js . "\n</script>\n";
    }
}

new SLB_Repair_Tracker();
// switched off: the hourly payment clean-up / ERP retry goes too
register_deactivation_hook(__FILE__, function () { wp_clear_scheduled_hook('slb_rt_pay_cron'); });

<?php
/**
 * Plugin Name: Group Buy Social Login
 * Description: Security-first "Continue with Google / Facebook" for Smart Living Group Buy (groupbuy.smartliving.bd), including Google One Tap. Group Buy shows the buttons in its own sign-in panel; customers then confirm their phone once for SMS updates.
 * Version:     1.10.2
 * Author:      Smart Living Bangladesh
 * Requires PHP: 7.4
 * License:     GPLv2 or later
 *
 * GROUP BUY PORT. This file tracks aun-social-login upstream (via the Kohthai
 * port, 1.10.2: Google button in the page's language, fitted to narrow screens)
 * and keeps its VERSION NUMBER in step, so "is it in sync?" is answerable at a
 * glance. It is otherwise identical except for:
 *   - namespace: GB_SL_* / gb_sl_* / .gb-sl-* / [gb_social_login]
 *   - Smart Living palette: teal #14514F focus ring + settings callout on #EAF2EF
 *   - defaults suited to a sign-in panel: wide "Continue with …" buttons, no title
 *   - three hooks for the Group Buy plugin, each a no-op without it:
 *       window.gbSlDone(result)  — popup / One Tap finished: Group Buy continues
 *                                  in place (no reload) when it defines this
 *       window.gbSlMount()       — draw Google's own button into a panel that
 *                                  opened after page load
 *       filter gb_sl_default_redirect / gb_sl_locale — Group Buy's pages and /bn/
 * Keep it that way: structural parity is what makes the next port a rename.
 *
 * SECURITY MODEL (read before changing anything in class-gb-sl-oauth.php):
 *  - Authorization-code flow, handled entirely server-to-server. The browser never
 *    sees a client secret and never carries a token we trust.
 *  - CSRF: a single-use, server-generated `state` (32 random bytes) stored in a
 *    10-minute transient and compared with hash_equals(). Deleted on first use.
 *  - The login BUTTONS carry no nonce on purpose: this site runs WP Rocket, and a
 *    nonce baked into cached HTML goes stale and breaks the flow for real visitors.
 *    `state` is minted at click time (uncached request), which is the correct place.
 *  - An existing account is only ever matched by (a) a previously linked provider
 *    ID, or (b) a PROVIDER-VERIFIED email. An unverified email can never take over
 *    an existing account — that is the classic social-login account-takeover bug.
 *  - Administrator-capable accounts are refused by default (Settings toggle).
 *  - The OAuth URLs are built from get_option('home'), NOT home_url(). TranslatePress
 *    filters home_url() to add /bn/, which silently gave Bangla visitors a redirect
 *    URI that was not registered with Google — English worked, Bangla did not.
 *  - Failure messages travel as short CODES in ?gb_sl_error=, never as sentences.
 *    Escaping stops markup but not a convincing sentence, and a free-text notice
 *    would let anyone hand a customer a link to OUR domain, in OUR error styling,
 *    saying whatever they liked. An unknown code renders nothing.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'GB_SL_VERSION', '1.10.2' );
define( 'GB_SL_FILE', __FILE__ );
define( 'GB_SL_DIR', plugin_dir_path( __FILE__ ) );
define( 'GB_SL_URL', plugin_dir_url( __FILE__ ) );

/*
 * Credentials may live in wp-config.php instead of the database (recommended):
 *   define( 'GB_SL_GOOGLE_CLIENT_SECRET', '...' );
 *   define( 'GB_SL_FACEBOOK_APP_SECRET',  '...' );
 * A constant always wins over the stored value.
 */

require_once GB_SL_DIR . 'includes/class-gb-sl-options.php';
require_once GB_SL_DIR . 'includes/class-gb-sl-oauth.php';
require_once GB_SL_DIR . 'includes/class-gb-sl-avatar.php';
require_once GB_SL_DIR . 'includes/class-gb-sl-popup.php';
require_once GB_SL_DIR . 'includes/class-gb-sl-onetap.php';
require_once GB_SL_DIR . 'includes/class-gb-sl-ui.php';

GB_SL_OAuth::init();
GB_SL_Avatar::init();
GB_SL_OneTap::init();
GB_SL_Popup::init();
GB_SL_UI::init();

if ( is_admin() ) {
	require_once GB_SL_DIR . 'includes/class-gb-sl-settings.php';
	GB_SL_Settings::init();
}

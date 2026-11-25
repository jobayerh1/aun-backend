<?php
/**
 * Regression harness for breo-campaign-bar (ported from AUN's test-campaign-bar.php).
 * Makes its own throwaway products and deletes them at the end: it never touches a
 * real product on the shared bench (AUN's version re-priced the first simple product).
 *
 *   cd ~/wp-local
 *   php -c php.ini wp-cli.phar --path=site eval-file "<path>/test-campaign-bar.php" --skip-themes
 *
 * The point of interest is the campaign WINDOW: it is now enforced in three places
 * (server render, boundary cron, browser timer) and they must agree to the second.
 */

if ( ! class_exists( 'Breo_Campaign_Notice_Bar' ) ) {
	fwrite( STDERR, "breo-campaign-bar is not active on this bench.\n" );
	exit( 1 );
}

function tally( $p = 0, $f = 0 ) { static $P = 0, $F = 0; $P += $p; $F += $f; return array( $P, $F ); }
function t( $label, $got, $want ) {
	if ( $got === $want ) { tally( 1, 0 ); echo "  ok    $label\n"; }
	else { tally( 0, 1 ); echo "  FAIL  $label\n        got:  " . var_export( $got, true ) . "\n        want: " . var_export( $want, true ) . "\n"; }
}
$GLOBALS['fixtures'] = array();
function priv( $method, $args = array() ) {
	$m = new ReflectionMethod( 'Breo_Campaign_Notice_Bar', $method );
	$m->setAccessible( true );
	return $m->invokeArgs( null, $args );
}

/** Set the campaign window from offsets in seconds relative to now (null = blank). */
function set_window( $start_off, $end_off, $extra = array() ) {
	$tz = new DateTimeZone( 'Asia/Dhaka' );
	$fmt = function ( $off ) use ( $tz ) {
		if ( $off === null ) return '';
		$d = new DateTime( '@' . ( time() + $off ) );
		$d->setTimezone( $tz );
		return $d->format( 'Y-m-d H:i' );
	};
	update_option( Breo_Campaign_Notice_Bar::OPTION_KEY, array_merge(
		Breo_Campaign_Notice_Bar::defaults(),
		array(
			'enabled'            => '1',
			'smart_sale_enabled' => '0',   // isolate the campaign path from sale detection
			'timezone'           => 'Asia/Dhaka',
			'start'              => $fmt( $start_off ),
			'end'                => $fmt( $end_off ),
			'message'            => 'CAMPAIGN-MARKER',
		),
		$extra
	) );
}

/* --------------------------------------------------------------- A. window */

echo "\nA. the campaign window\n";

// Minute granularity: build the window a few minutes out so rounding to 'Y-m-d H:i'
// cannot land us on the wrong side of "now".
set_window( -3600, 3600 );
$w = Breo_Campaign_Notice_Bar::window_ts();
t( 'start parses to a timestamp', $w['start'] > 0, true );
t( 'end parses to a timestamp', $w['end'] > 0, true );
t( 'start is before end', $w['start'] < $w['end'], true );
t( 'window is ~2 hours wide', abs( ( $w['end'] - $w['start'] ) - 7200 ) <= 60, true );

// The stored strings are wall-clock Asia/Dhaka; confirm the offset is really applied
// rather than being read as UTC (a 6-hour error would be invisible in a width check).
$back = new DateTime( '@' . $w['start'] );
$back->setTimezone( new DateTimeZone( 'Asia/Dhaka' ) );
$opts = get_option( Breo_Campaign_Notice_Bar::OPTION_KEY );
t( 'timestamp round-trips to the stored Dhaka wall-clock time', $back->format( 'Y-m-d H:i' ), $opts['start'] );

set_window( null, null );
$w = Breo_Campaign_Notice_Bar::window_ts();
t( 'blank dates give an open-ended window', array( $w['start'], $w['end'] ), array( 0, 0 ) );

/* --------------------------------------------------------------- B. active */

echo "\nB. is_active() across the boundaries\n";

set_window( -3600, 3600 );  t( 'inside the window -> active', priv( 'is_active' ), true );
set_window( 3600, 7200 );   t( 'before it opens -> inactive', priv( 'is_active' ), false );
set_window( -7200, -3600 ); t( 'after it closes -> inactive', priv( 'is_active' ), false );
set_window( null, null );   t( 'no dates at all -> active', priv( 'is_active' ), true );

set_window( -3600, 3600, array( 'enabled' => '0' ) );
t( 'master switch off beats the window', priv( 'is_active' ), false );

/* ------------------------------------------------------------ C. shortcode */

echo "\nC. what the shortcode emits\n";

set_window( -3600, 3600 );
$in = do_shortcode( '[breo_campaign_notice]' );
t( 'inside the window: message present', false !== strpos( $in, 'CAMPAIGN-MARKER' ), true );
t( 'inside the window: NOT hidden', false === strpos( $in, 'class="breo-cb-top" data-start' ) ? null : ( false === strpos( $in, ' hidden>' ) ), true );
t( 'inside the window: carries the timer script', false !== strpos( $in, 'breo-cb-top' ), true );

set_window( 3600, 7200 );
$pre = do_shortcode( '[breo_campaign_notice]' );
t( 'before it opens: message IS pre-rendered', false !== strpos( $pre, 'CAMPAIGN-MARKER' ), true );
t( 'before it opens: rendered hidden', false !== strpos( $pre, ' hidden>' ), true );

// After the end / when disabled, no message is rendered. What IS emitted is the
// hidden empty-bar controller — see section L, which is the whole reason it exists.
set_window( -7200, -3600 );
$post = do_shortcode( '[breo_campaign_notice]' );
t( 'after it closes: no message', false === strpos( $post, 'CAMPAIGN-MARKER' ), true );
t( 'after it closes: nothing visible', false === strpos( $post, 'breo-cb-msg' ), true );

set_window( -3600, 3600, array( 'enabled' => '0' ) );
$off = do_shortcode( '[breo_campaign_notice]' );
t( 'disabled: no message', false === strpos( $off, 'CAMPAIGN-MARKER' ), true );
t( 'disabled: nothing visible', false === strpos( $off, 'breo-cb-msg' ), true );

set_window( null, null );
$open = do_shortcode( '[breo_campaign_notice]' );
t( 'open-ended campaign: message shown', false !== strpos( $open, 'CAMPAIGN-MARKER' ), true );
t( 'open-ended campaign: still wrapped, for the dismiss button', false !== strpos( $open, 'class="breo-cb-x"' ), true );

// Nothing to time and nothing to close: emit plain markup, no wrapper, no script.
set_window( null, null, array( 'allow_dismiss' => '0' ) );
$plain = do_shortcode( '[breo_campaign_notice]' );
t( 'open-ended + not dismissible: no wrapper at all', false === strpos( $plain, 'breo-cb-top' ), true );
t( '  ...but the message still renders', false !== strpos( $plain, 'CAMPAIGN-MARKER' ), true );

/* ----------------------------------------------------- D. the browser timer */

echo "\nD. the inline timer\n";

set_window( 3600, 7200 );
$html = do_shortcode( '[breo_campaign_notice]' );
$w    = Breo_Campaign_Notice_Bar::window_ts();

t( 'data-start matches window_ts()', false !== strpos( $html, 'data-start="' . $w['start'] . '"' ), true );
t( 'data-end matches window_ts()', false !== strpos( $html, 'data-end="' . $w['end'] . '"' ), true );
t( 'inline script carries data-no-optimize', false !== strpos( $html, 'data-no-optimize="1"' ), true );
t( 'inline script carries data-no-minify', false !== strpos( $html, 'data-no-minify="1"' ), true );
t( 'the script knows about Breo\'s bar', false !== strpos( $html, "closest('.breo-cb-bar')" ), true );

if ( preg_match( '/<script data-no-optimize[^>]*>(.*?)<\/script>/s', $html, $m ) ) {
	$js = $m[1];
	t( 'braces balance in the timer', substr_count( $js, '{' ), substr_count( $js, '}' ) );
	t( 'parens balance in the timer', substr_count( $js, '(' ), substr_count( $js, ')' ) );
	t( 'the timer re-checks at the boundary', false !== strpos( $js, 'setTimeout(tick' ), true );
	t( 'the top-bar sync is present', false !== strpos( $js, 'function syncBar' ), true );
} else {
	t( 'timer script found', false, true );
}

// Breo prints its stylesheet once, in the <head>; the notices carry none.
set_window( -3600, 3600 );
$twice = do_shortcode( '[breo_campaign_notice][breo_campaign_notice]' );
t( 'message rendered by both shortcodes', substr_count( $twice, 'CAMPAIGN-MARKER' ), 2 );
t( 'no style block inside the notices (it lives in the head)', substr_count( $twice, '<style' ), 0 );

// Each notice gets its own id, and the timer finds it by id rather than by walking
// siblings — wpautop can insert a <p> between the span and the script.
preg_match_all( '/id="(breo-cb-\d+)"/', $twice, $ids );
t( 'two notices rendered', count( $ids[1] ), 2 );
t( 'their ids are distinct', count( array_unique( $ids[1] ) ), 2 );
// Each id should appear exactly twice: once on the span, once in its own
// getElementById call. Anything else means a timer is pointing at the wrong notice.
t( 'each timer targets its own notice',
	array( substr_count( $twice, wp_json_encode( $ids[1][0] ) ), substr_count( $twice, wp_json_encode( $ids[1][1] ) ) ),
	array( 2, 2 ) );
t( 'timer looks the element up by id', false !== strpos( $twice, 'getElementById' ), true );
t( 'timer does NOT rely on previousElementSibling', false === strpos( $twice, 'previousElementSibling' ), true );

// The realistic failure: the widget content goes through wpautop before output.
$autop = wpautop( do_shortcode( '[breo_campaign_notice]' ) );
t( 'survives wpautop: the id is still on the notice', 1, preg_match( '/id="breo-cb-\d+"/', $autop ) );

/* ------------------------------------------------------------ E. cache/cron */

echo "\nE. boundary scheduling\n";

set_window( 3600, 7200 );
Breo_Campaign_Notice_Bar::reschedule_boundaries();
$w = Breo_Campaign_Notice_Bar::window_ts();
t( 'a purge is scheduled at the start', wp_next_scheduled( 'breo_cb_boundary', array( 'start' ) ), $w['start'] );
t( 'a purge is scheduled at the end', wp_next_scheduled( 'breo_cb_boundary', array( 'end' ) ), $w['end'] );

// Distinct args are what let two events survive inside WP's 10-minute dedupe window.
set_window( 120, 300 );
Breo_Campaign_Notice_Bar::reschedule_boundaries();
$w = Breo_Campaign_Notice_Bar::window_ts();
t( 'a 3-minute campaign still gets BOTH purges',
	array( wp_next_scheduled( 'breo_cb_boundary', array( 'start' ) ), wp_next_scheduled( 'breo_cb_boundary', array( 'end' ) ) ),
	array( $w['start'], $w['end'] ) );

// Past boundaries are not scheduled.
set_window( -7200, -3600 );
Breo_Campaign_Notice_Bar::reschedule_boundaries();
t( 'nothing scheduled for a campaign already over',
	array( wp_next_scheduled( 'breo_cb_boundary', array( 'start' ) ), wp_next_scheduled( 'breo_cb_boundary', array( 'end' ) ) ),
	array( false, false ) );

// The self-healing catch-up: fires once for a passed boundary, then stays quiet.
$fired = 0;
add_action( 'breo_cb_cache_purged', function () use ( &$fired ) { $fired++; } );

set_window( -7200, -3600 );
Breo_Campaign_Notice_Bar::reschedule_boundaries();
$fired = 0;
Breo_Campaign_Notice_Bar::catch_up_boundary();
t( 'catch-up purges once for a missed boundary', $fired, 1 );
Breo_Campaign_Notice_Bar::catch_up_boundary();
t( '  ...and does not purge again on the next request', $fired, 1 );

// The ordinary case: the campaign has opened but not yet closed. The start is
// settled now; the end must still be able to fire its own purge later.
set_window( -3600, 3600 );
Breo_Campaign_Notice_Bar::reschedule_boundaries();
$fired = 0;
Breo_Campaign_Notice_Bar::catch_up_boundary();
t( 'a passed start purges', $fired, 1 );
Breo_Campaign_Notice_Bar::catch_up_boundary();
t( '  ...and stays quiet while the end is still ahead', $fired, 1 );
$state = get_option( 'breo_cb_boundaries' );
t( '  ...with the end left unsettled for later', (int) $state['done'] < (int) $state['end'], true );

/* -------------------------------------------------------------- F. settings */

echo "\nF. settings\n";

$d = Breo_Campaign_Notice_Bar::defaults();
t( 'a fresh install shows nothing (campaign off)', $d['enabled'], '0' );
t( 'the bar places itself by default', $d['top_auto'], '1' );
t( 'the product note places itself by default', $d['product_auto'], '1' );
t( 'no Flatsome top-bar option is left', isset( $d['hide_empty_topbar'] ), false );
$saved = Breo_Campaign_Notice_Bar::sanitize_options( array( '_form' => '1', 'enabled' => '1' ) );
t( 'unticking "Bar above the header" really turns it off', array( $saved['top_auto'], $saved['product_auto'] ), array( '0', '0' ) );
$saved = Breo_Campaign_Notice_Bar::sanitize_options( array( 'message' => 'x' ) );
t( '  ...but a partial update leaves the placement alone', array( $saved['top_auto'], $saved['product_auto'] ), array( '1', '1' ) );

/* ------------------------------------------------ G. sanitiser can't wipe data */

echo "\nG. sanitize_options() on partial input\n";

// It runs on EVERY update_option() for our key, not just a form save. A missing
// field must mean "leave alone", or a programmatic update blanks the campaign.
set_window( -3600, 3600 );
$before = get_option( Breo_Campaign_Notice_Bar::OPTION_KEY );

$after = Breo_Campaign_Notice_Bar::sanitize_options( array( 'message' => 'ONLY THIS CHANGED' ) );
t( 'the edited field is applied', $after['message'], 'ONLY THIS CHANGED' );
t( 'other messages are preserved', $after['product_message'], $before['product_message'] );
t( 'the schedule is preserved', array( $after['start'], $after['end'] ), array( $before['start'], $before['end'] ) );
t( 'checkboxes are preserved without the form marker', $after['enabled'], $before['enabled'] );

// A real form save: an unticked box sends nothing and must read as off.
$form = Breo_Campaign_Notice_Bar::sanitize_options( array( '_form' => '1', 'message' => 'x' ) );
t( 'form save: unticked checkbox turns off', $form['enabled'], '0' );
t( 'form save: still keeps untouched messages', $form['product_message'], $before['product_message'] );
t( 'the _form marker is not stored', isset( $form['_form'] ), false );

$tzbad = Breo_Campaign_Notice_Bar::sanitize_options( array( 'timezone' => 'Mars/Olympus' ) );
t( 'an unknown timezone falls back to Asia/Dhaka', $tzbad['timezone'], 'Asia/Dhaka' );
$tzok = Breo_Campaign_Notice_Bar::sanitize_options( array( 'timezone' => 'Asia/Kolkata' ) );
t( 'a real timezone is accepted', $tzok['timezone'], 'Asia/Kolkata' );

t( 'non-array input is ignored', Breo_Campaign_Notice_Bar::sanitize_options( 'nonsense' ), Breo_Campaign_Notice_Bar::get_options() );

/* ------------------------------------------------ H. the "Save ৳X" figure */

echo "\nH. saving_for() on a variable product\n";

$vid = 0;
if ( ! $vid ) {
	$parent = new WC_Product_Variable();
	$parent->set_name( 'Harness Variable Massager' );
	$parent->set_slug( 'harness-variable-massager' );
	$parent->set_status( 'publish' );
	$attr = new WC_Product_Attribute();
	$attr->set_name( 'Size' );
	$attr->set_options( array( 'S', 'L' ) );
	$attr->set_visible( true );
	$attr->set_variation( true );
	$parent->set_attributes( array( $attr ) );
	$vid = $parent->save();
	$GLOBALS['fixtures'][] = $vid;

	// The expensive variation is the discounted one; the cheap one is not on sale.
	// This is precisely the shape the old formula got wrong.
	$v1 = new WC_Product_Variation();
	$v1->set_parent_id( $vid );
	$v1->set_attributes( array( 'size' => 'S' ) );
	$v1->set_regular_price( '50000' );
	$v1->set_sale_price( '45000' );
	$v1->save();

	$v2 = new WC_Product_Variation();
	$v2->set_parent_id( $vid );
	$v2->set_attributes( array( 'size' => 'L' ) );
	$v2->set_regular_price( '10000' );
	$v2->save();

	WC_Product_Variable::sync( $vid );
}

$vp = wc_get_product( $vid );
t( 'the test product is variable and on sale', $vp->is_type( 'variable' ) && $vp->is_on_sale(), true );

$saving = priv( 'saving_for', array( $vp ) );
t( 'reports the real 5,000 saving', (float) $saving, 5000.0 );

// What the previous code computed, kept here so the regression stays visible:
// min regular price across variations minus min "sale" price across variations.
$old = (float) $vp->get_variation_regular_price( 'min', true ) - (float) $vp->get_variation_sale_price( 'min', true );
t( '  ...where the old min-vs-min formula reported nothing', $old, 0.0 );

$s = new WC_Product_Simple();
$s->set_name( 'Harness Simple Massager' );
$s->set_status( 'publish' );
$s->set_regular_price( '20000' );
$s->set_sale_price( '17500' );
$GLOBALS['fixtures'][] = $simple_id = $s->save();
t( 'simple products still measured directly', (float) priv( 'saving_for', array( wc_get_product( $simple_id ) ) ), 2500.0 );

t( 'a non-product is worth nothing, not a warning', priv( 'saving_for', array( null ) ), 0.0 );

/* ----------------------------------------------------------- I. countdown */

echo "\nI. the {countdown} tag\n";

set_window( -60, 2 * DAY_IN_SECONDS + 4 * HOUR_IN_SECONDS, array( 'message' => 'Hurry! Ends in {countdown}.' ) );
$cd = do_shortcode( '[breo_campaign_notice]' );
$w  = Breo_Campaign_Notice_Bar::window_ts();

t( 'the tag is replaced', false === strpos( $cd, '{countdown}' ), true );
t( 'a countdown element is rendered', false !== strpos( $cd, 'class="breo-cb-cd"' ), true );
t( 'it carries the campaign end as an absolute deadline',
	false !== strpos( $cd, 'data-until="' . $w['end'] . '"' ), true );
t( 'the server pre-renders a value for no-JS visitors',
	1, preg_match( '/class="breo-cb-cd"[^>]*>\d+d \d\d:\d\d:\d\d</', $cd ) );

// The text the PHP produces and the text the JS produces must agree, or the
// number visibly jumps the moment the script runs.
t( 'PHP formats days as "2d HH:MM:SS"',
	1, preg_match( '/^2d \d\d:\d\d:\d\d$/', priv( 'countdown_text', array( time() + 2 * DAY_IN_SECONDS + 3661, false ) ) ) );
t( 'under a day it is just the clock',
	1, preg_match( '/^\d\d:\d\d:\d\d$/', priv( 'countdown_text', array( time() + 3661, false ) ) ) );
t( 'Bangla uses Bangla numerals',
	1, preg_match( '/^[০-৯]+ দিন [০-৯]{2}:[০-৯]{2}:[০-৯]{2}$/u', priv( 'countdown_text', array( time() + 2 * DAY_IN_SECONDS + 3661, true ) ) ) );
t( 'an elapsed deadline reads as zero', priv( 'countdown_text', array( time() - 500, false ) ), '00:00:00' );

// No end date: the tag AND its sentence go, rather than leaving "Ends in ."
set_window( null, null, array( 'message' => 'Big sale on now. Hurry! Ends in {countdown}.' ) );
$nocd = do_shortcode( '[breo_campaign_notice]' );
t( 'no end date: the tag is gone', false === strpos( $nocd, '{countdown}' ), true );
t( 'no end date: no dangling "Ends in" sentence', false === strpos( $nocd, 'Ends in' ), true );
t( 'no end date: the rest of the message survives', false !== strpos( $nocd, 'Big sale on now.' ), true );

/* ------------------------------------------------------------- J. dismiss */

echo "\nJ. dismissal\n";

set_window( -60, 3600 );
$d1 = do_shortcode( '[breo_campaign_notice]' );
// Match the BUTTON, not the .breo-cb-x rule that also lives in the style block.
t( 'a close button is rendered', false !== strpos( $d1, 'class="breo-cb-x"' ), true );
t( 'the mute length is passed through', false !== strpos( $d1, 'data-mute="3"' ), true );
t( 'a campaign signature is present', 1, preg_match( '/data-sig="[0-9a-f]{12}"/', $d1 ) );

set_window( -60, 3600, array( 'allow_dismiss' => '0' ) );
$d2 = do_shortcode( '[breo_campaign_notice]' );
t( 'the button disappears when switched off', false === strpos( $d2, 'class="breo-cb-x"' ), true );
t( '  ...and the mute length reads zero', false !== strpos( $d2, 'data-mute="0"' ), true );

// The signature is what stops a closed campaign muting the NEXT one.
preg_match( '/data-sig="([0-9a-f]+)"/', $d1, $s1 );
set_window( -60, 3600, array( 'message' => 'A COMPLETELY DIFFERENT OFFER' ) );
preg_match( '/data-sig="([0-9a-f]+)"/', do_shortcode( '[breo_campaign_notice]' ), $s2 );
t( 'a new message means a new signature', $s1[1] !== $s2[1], true );

set_window( -60, 7200, array( 'message' => 'CAMPAIGN-MARKER' ) );
preg_match( '/data-sig="([0-9a-f]+)"/', do_shortcode( '[breo_campaign_notice]' ), $s3 );
set_window( -60, 3600, array( 'message' => 'CAMPAIGN-MARKER' ) );
preg_match( '/data-sig="([0-9a-f]+)"/', do_shortcode( '[breo_campaign_notice]' ), $s4 );
t( 'new dates mean a new signature', $s3[1] !== $s4[1], true );

$sanit = Breo_Campaign_Notice_Bar::sanitize_options( array( 'dismiss_days' => '-5' ) );
t( 'dismiss_days -5 clamps to 1, not 5', $sanit['dismiss_days'], '1' );
$sanit = Breo_Campaign_Notice_Bar::sanitize_options( array( 'dismiss_days' => '9999' ) );
t( 'dismiss_days is capped at 90', $sanit['dismiss_days'], '90' );

/* -------------------------------------------------------- K. status card */

echo "\nK. settings status\n";

set_window( 3600, 7200 );
t( 'before the start reads as scheduled', Breo_Campaign_Notice_Bar::campaign_state()['key'], 'scheduled' );
set_window( -3600, 3600 );
t( 'inside the window reads as live', Breo_Campaign_Notice_Bar::campaign_state()['key'], 'live' );
set_window( -7200, -3600 );
$ended = Breo_Campaign_Notice_Bar::campaign_state();
t( 'after the end reads as ended', $ended['key'], 'ended' );
t( '  ...and says visitors see nothing', false !== strpos( $ended['detail'], 'visitors see nothing' ), true );
set_window( -3600, 3600, array( 'enabled' => '0' ) );
t( 'disabled reads as off', Breo_Campaign_Notice_Bar::campaign_state()['key'], 'off' );
set_window( -3600, 3600, array( 'message' => '' ) );
$empty = Breo_Campaign_Notice_Bar::campaign_state();
t( 'enabled with an empty message is not reported as live', $empty['key'], 'off' );
t( '  ...and says why', false !== strpos( $empty['detail'], 'message box is empty' ), true );
set_window( null, null );
t( 'open-ended is live', Breo_Campaign_Notice_Bar::campaign_state()['key'], 'live' );
t( '  ...and says there is no end date', false !== strpos( Breo_Campaign_Notice_Bar::campaign_state()['detail'], 'No end date' ), true );

/* --------------------------------------------- L. Breo: bar, note, card tag */

echo "\nL. Breo placement and design\n";

/** What wp_body_open prints, as a fresh page would. */
function bar_html() {
	$p = new ReflectionProperty( 'Breo_Campaign_Notice_Bar', 'bar_printed' ); $p->setAccessible( true ); $p->setValue( null, false );
	ob_start(); Breo_Campaign_Notice_Bar::auto_top_bar(); return ob_get_clean();
}

set_window( -3600, 3600 );
$b = bar_html();
t( 'live campaign: the bar is printed by itself', 1, preg_match( '/<div id="breo-cb-bar" class="breo-cb-bar is-campaign" role="region" aria-label="Offer">/', $b ) );
t( '  ...holding the message', false !== strpos( $b, 'CAMPAIGN-MARKER' ), true );
t( '  ...visible', false === strpos( $b, 'aria-label="Offer" hidden' ), true );
t( '  ...with the height handed to the layout (--breo-cb-h)', false !== strpos( $b, '--breo-cb-h' ), true );
t( '  ...in a script WP Rocket will not delay (marker inside)', false !== strpos( $b, 'breo-cb-top: hands the bar height' ), true );
t( '  ...its resize listener attached past Rocket', false !== strpos( $b, 'isRocket:true' ), true );
t( 'printed once even if wp_body_open fires twice', ( function () { ob_start(); Breo_Campaign_Notice_Bar::auto_top_bar(); return ob_get_clean(); } )(), '' );

set_window( 3600, 7200 );
$b = bar_html();
t( 'scheduled: the bar is pre-rendered hidden', false !== strpos( $b, 'aria-label="Offer" hidden' ), true );
t( '  ...and so is the notice inside it', false !== strpos( $b, ' hidden><span class="breo-cb-msg">' ), true );

set_window( -7200, -3600 );
t( 'ended: no bar at all', bar_html(), '' );
set_window( -3600, 3600, array( 'enabled' => '0' ) );
t( 'switched off: no bar at all', bar_html(), '' );
set_window( -3600, 3600, array( 'top_auto' => '0' ) );
t( '"Bar above the header" unticked: nothing printed by itself', bar_html(), '' );
t( '  ...while the shortcode still works', false !== strpos( do_shortcode( '[breo_campaign_notice]' ), 'CAMPAIGN-MARKER' ), true );

$css = Breo_Campaign_Notice_Bar::front_css();
t( 'the full-screen sections shrink by the bar height', false !== strpos( $css, 'body.breo-bd{--b-screen:calc(100svh - var(--b-hdr-h,60px) - var(--b-top,0px) - var(--breo-cb-h,0px))}' ), true );
t( 'the bar steps aside while the phone menu is open', false !== strpos( $css, 'html.breo-nav-open .breo-cb-bar{display:none}' ), true );
t( 'Breo tokens are used (cream bar, ink text, Breo Sans)', false !== strpos( $css, 'background:var(--b-cream,#f7f2eb)' ) && false !== strpos( $css, 'font-family:var(--b-font,inherit)' ), true );
set_window( -3600, 3600 );
ob_start(); Breo_Campaign_Notice_Bar::render_custom_css(); $head = ob_get_clean();
t( 'the styles are printed in the head, guarded from WP Rocket', false !== strpos( $head, '<style id="breo-cb-css" data-no-optimize="1" data-no-minify="1">' ), true );
set_window( -3600, 3600, array( 'enabled' => '0', 'smart_sale_enabled' => '0' ) );
ob_start(); Breo_Campaign_Notice_Bar::render_custom_css(); $head = ob_get_clean();
t( '  ...and not at all when nothing can show', $head, '' );

// The product note, under the price.
set_window( -3600, 3600, array( 'product_message' => 'NOTE-MARKER' ) );
$GLOBALS['product'] = wc_get_product( $simple_id );
$GLOBALS['product']->set_sale_price( '' ); $GLOBALS['product']->save();
ob_start(); do_action( 'breo_bd_buy_after_price', $GLOBALS['product'] ); $note = ob_get_clean();
t( 'the product note prints under the price by itself', false !== strpos( $note, '<div class="breo-cb-note is-campaign">' ) && false !== strpos( $note, 'NOTE-MARKER' ), true );
t( '  ...with Breo\'s own icon, no Font Awesome', false !== strpos( $note, '<svg' ) && false === strpos( $note, 'fa-' ), true );
set_window( -3600, 3600, array( 'product_message' => 'NOTE-MARKER', 'product_auto' => '0' ) );
ob_start(); do_action( 'breo_bd_buy_after_price', $GLOBALS['product'] ); $note = ob_get_clean();
t( '  ...and not when "Note on product pages" is unticked', $note, '' );
set_window( null, null, array( 'product_message' => 'Last chance at this price: only {countdown} left.' ) );
t( 'a note that was only a countdown sentence prints nothing (no empty box)', do_shortcode( '[breo_campaign_product_notice]' ), '' );

// The "Save ৳X" tag on product cards.
set_window( -3600, 3600, array( 'smart_sale_enabled' => '1' ) );
$sp2 = wc_get_product( $simple_id ); $sp2->set_sale_price( '17500' ); $sp2->save();
$tag = apply_filters( 'breo_bd_card_badge', '', wc_get_product( $simple_id ) );
t( 'a product on sale gets the card tag', 1, preg_match( '/^<span class="breo-cb-save"><span class="breo-cb-save__dot" aria-hidden="true"><\/span>Save .{1,8}2,500<\/span>$/u', $tag ) );
t( '  ...for ANY sale, not only scheduled ones (Breo has no other sale badge)', wc_get_product( $simple_id )->get_date_on_sale_to(), null );
$sp2->set_stock_status( 'outofstock' ); $sp2->save();
t( 'out of stock: no tag', apply_filters( 'breo_bd_card_badge', '', wc_get_product( $simple_id ) ), '' );
$sp2->set_stock_status( 'instock' ); $sp2->set_sale_price( '' ); $sp2->save();
t( 'not on sale: no tag', apply_filters( 'breo_bd_card_badge', '', wc_get_product( $simple_id ) ), '' );
set_window( -3600, 3600, array( 'smart_sale_enabled' => '0' ) );
$sp2->set_sale_price( '17500' ); $sp2->save();
t( 'sale notices switched off: no tag', apply_filters( 'breo_bd_card_badge', '', wc_get_product( $simple_id ) ), '' );
$sp2->set_sale_price( '' ); $sp2->save();

// The bar is printed before WooCommerce sets up $product; on a product page the global
// still holds the product's SLUG, so the page's own product must be looked up.
$GLOBALS['product'] = 'harness-simple-massager';
$GLOBALS['wp_query'] = new WP_Query( array( 'post_type' => 'product', 'p' => $simple_id ) );
$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
$cp = priv( 'current_product' );
t( 'on a product page the real product is found, not the slug string', $cp instanceof WC_Product && $cp->get_id() === $simple_id, true );
// End to end: that product on a scheduled sale -> its own page's bar names the saving.
set_window( -3600, 3600, array( 'smart_sale_enabled' => '1', 'smart_sale_top_message' => 'SALE-SPECIFIC {discount_amount}' ) );
$sp3 = wc_get_product( $simple_id );
$sp3->set_sale_price( '17500' ); $sp3->set_date_on_sale_from( time() - HOUR_IN_SECONDS ); $sp3->set_date_on_sale_to( time() + DAY_IN_SECONDS ); $sp3->save();
Breo_Campaign_Notice_Bar::flush_sale_cache();
$GLOBALS['product'] = 'harness-simple-massager';
$sb = bar_html();
t( 'its page\'s bar shows the product\'s own sale message', false !== strpos( $sb, 'SALE-SPECIFIC' ) && false !== strpos( $sb, 'class="breo-cb-bar is-sale-specific"' ), true );
t( '  ...with the real saving filled in', 1, preg_match( '/SALE-SPECIFIC \D{0,12}2,500/u', html_entity_decode( wp_strip_all_tags( $sb ), ENT_QUOTES, 'UTF-8' ) ) );
$sp3->set_sale_price( '' ); $sp3->set_date_on_sale_from( null ); $sp3->set_date_on_sale_to( null ); $sp3->save();
Breo_Campaign_Notice_Bar::flush_sale_cache();
wp_reset_query();
unset( $GLOBALS['product'] );

/* ------------------------------------------------------------ M. templates */

echo "\nM. campaign templates\n";

$tpls = Breo_Campaign_Notice_Bar::templates();
foreach ( array( 'countdown', 'lastchance', 'flash_countdown' ) as $key ) {
	t( "the '$key' template exists", isset( $tpls[ $key ] ), true );
}

// Every template must only write fields that actually exist, or the Apply button
// silently drops the text into nowhere.
$valid = array_keys( Breo_Campaign_Notice_Bar::defaults() );
foreach ( $tpls as $key => $tpl ) {
	$unknown = array_values( array_diff( array_keys( $tpl['fields'] ), $valid ) );
	t( "'$key' writes only real fields", $unknown, array() );
	$empty = array_keys( array_filter( $tpl['fields'], function ( $v ) { return trim( $v ) === ''; } ) );
	t( "  '$key' has no blank fields", $empty, array() );
}

// Both countdown templates must survive a campaign WITH an end date...
foreach ( array( 'countdown', 'lastchance' ) as $key ) {
	set_window( -60, 2 * DAY_IN_SECONDS, $tpls[ $key ]['fields'] );
	$out = do_shortcode( '[breo_campaign_notice]' );
	t( "'$key' with an end date: renders a live timer", false !== strpos( $out, 'class="breo-cb-cd"' ), true );
	t( "  '$key': no raw tag left behind", false === strpos( $out, '{countdown}' ), true );

	// ...and one WITHOUT, where the whole "only … left" clause must disappear
	// rather than leaving a stranded sentence.
	set_window( null, null, $tpls[ $key ]['fields'] );
	$none = do_shortcode( '[breo_campaign_notice]' );
	// Look at the MESSAGE only: the inline timer script contains "var left", which
	// would otherwise make this assertion pass or fail for the wrong reason.
	preg_match( '/<span class="breo-cb-msg">(.*?)<\/span><button/s', $none, $mm );
	$msg_only = $mm ? $mm[1] : $none;
	t( "'$key' with no end date: tag removed", false === strpos( $msg_only, '{countdown}' ), true );
	t( "  '$key': no dangling 'only … left'", false === stripos( $msg_only, ' left' ), true );
	t( "  '$key': the call to action survives", false !== stripos( $msg_only, 'href="/shop/"' ), true );
}

// The product-page notice supports the tag too — it did not until now.
set_window( -60, 2 * DAY_IN_SECONDS, $tpls['countdown']['fields'] );
$prod = do_shortcode( '[breo_campaign_product_notice]' );
t( 'the product notice renders a timer', false !== strpos( $prod, 'class="breo-cb-cd"' ), true );
t( '  ...with no raw tag', false === strpos( $prod, '{countdown}' ), true );

// Stripping a countdown sentence must never eat a closing tag (AUN's templates could:
// the full stop sat INSIDE <strong>, so the sentence started after it).
foreach ( $tpls as $key => $tpl ) {
	foreach ( $tpl['fields'] as $field => $text ) {
		if ( false === strpos( $text, '{countdown}' ) ) continue;
		$out = priv( 'inject_countdown', array( $text, 0, false ) );
		t( "'$key' / $field: tags still balanced without an end date",
			array( substr_count( $out, '<strong>' ), substr_count( $out, '<a ' ) ),
			array( substr_count( $out, '</strong>' ), substr_count( $out, '</a>' ) ) );
	}
}
foreach ( $tpls as $key => $tpl ) {
	$colours = preg_grep( '/style=|color:/i', $tpl['fields'] );
	t( "'$key' carries no inline colours (Breo styles them)", array_values( $colours ), array() );
}

/* ------------------------------------- N. campaign vs scheduled sale */

echo "\nN. a campaign AND a product sale at the same time\n";

// A real product on a scheduled sale with an end date — the only kind that trips
// the "Flash Sale Active!" magnet.
$np = new WC_Product_Simple();
$np->set_name( 'Harness Sale Massager' );
$np->set_status( 'publish' );
$GLOBALS['fixtures'][] = $sale_id = $np->save();
$sp = wc_get_product( $sale_id );
$sp->set_regular_price( '30000' );
$sp->set_sale_price( '25000' );
$sp->set_date_on_sale_from( time() - HOUR_IN_SECONDS );
$sp->set_date_on_sale_to( time() + 3 * DAY_IN_SECONDS );
$sp->save();
Breo_Campaign_Notice_Bar::flush_sale_cache();

/** Set a live campaign with smart sales ON, at the given priority. */
function both_running( $priority ) {
	$tz  = new DateTimeZone( 'Asia/Dhaka' );
	$fmt = function ( $off ) use ( $tz ) { $d = new DateTime( '@' . ( time() + $off ) ); $d->setTimezone( $tz ); return $d->format( 'Y-m-d H:i' ); };
	update_option( Breo_Campaign_Notice_Bar::OPTION_KEY, array_merge(
		Breo_Campaign_Notice_Bar::defaults(),
		array(
			'enabled'            => '1',
			'smart_sale_enabled' => '1',
			'notice_priority'    => $priority,
			'timezone'           => 'Asia/Dhaka',
			'start'              => $fmt( -3600 ),
			'end'                => $fmt( 3 * DAY_IN_SECONDS ),
			'message'            => 'EID-CAMPAIGN',
			'smart_sale_global_top_message' => 'FLASH-SALE-MAGNET',
		)
	) );
	Breo_Campaign_Notice_Bar::flush_sale_cache();
}

t( 'the magnet really is triggered by this product',
	priv( 'any_scheduled_sale_active' ), true );

both_running( 'campaign' );
$out = do_shortcode( '[breo_campaign_notice]' );
t( 'campaign-first: the campaign shows', false !== strpos( $out, 'EID-CAMPAIGN' ), true );
t( '  ...and the sale magnet is held back', false === strpos( $out, 'FLASH-SALE-MAGNET' ), true );

both_running( 'sale' );
$out = do_shortcode( '[breo_campaign_notice]' );
t( 'sale-first: the magnet shows instead', false !== strpos( $out, 'FLASH-SALE-MAGNET' ), true );
t( '  ...and the campaign is suppressed', false === strpos( $out, 'EID-CAMPAIGN' ), true );

// The magnet must still fill the bar when there is no campaign to show.
both_running( 'campaign' );
$o = get_option( Breo_Campaign_Notice_Bar::OPTION_KEY );
$o['enabled'] = '0';
update_option( Breo_Campaign_Notice_Bar::OPTION_KEY, $o );
Breo_Campaign_Notice_Bar::flush_sale_cache();
t( 'no campaign: the magnet fills the bar',
	false !== strpos( do_shortcode( '[breo_campaign_notice]' ), 'FLASH-SALE-MAGNET' ), true );

// An empty message on the winning side must not blank the bar.
both_running( 'campaign' );
$o = get_option( Breo_Campaign_Notice_Bar::OPTION_KEY );
$o['message'] = '';
$o['message_bn'] = '';
update_option( Breo_Campaign_Notice_Bar::OPTION_KEY, $o );
Breo_Campaign_Notice_Bar::flush_sale_cache();
t( 'campaign-first with an empty campaign message falls through to the magnet',
	false !== strpos( do_shortcode( '[breo_campaign_notice]' ), 'FLASH-SALE-MAGNET' ), true );


$d = Breo_Campaign_Notice_Bar::defaults();
t( 'the default is campaign-first', $d['notice_priority'], 'campaign' );
$sn = Breo_Campaign_Notice_Bar::sanitize_options( array( '_form' => '1', 'notice_priority' => 'sale' ) );
t( "'sale' survives a Save", $sn['notice_priority'], 'sale' );
$sn = Breo_Campaign_Notice_Bar::sanitize_options( array( '_form' => '1', 'notice_priority' => 'nonsense' ) );
t( 'a junk priority falls back to campaign', $sn['notice_priority'], 'campaign' );

// Tidy up so the sale does not leak into other runs of this file.
$sp->set_sale_price( '' );
$sp->set_date_on_sale_to( null );
$sp->set_date_on_sale_from( null );
$sp->save();
Breo_Campaign_Notice_Bar::flush_sale_cache();

/* --------------------------- O. prices flip with the boundary (1.0.1) */

echo "\nO. scheduled sale prices are applied before the cache is cleared\n";

// A sale whose start has passed but whose price WooCommerce's background job has not
// switched yet (the state a midnight start is in until someone visits).
$late = new WC_Product_Simple();
$late->set_name( 'Harness Late Sale Massager' );
$late->set_status( 'publish' );
$late->set_regular_price( '8290' );
$late->set_sale_price( '7461' );
$late->set_date_on_sale_from( time() - 120 );
$late->set_date_on_sale_to( time() + 3 * DAY_IN_SECONDS );
$GLOBALS['fixtures'][] = $late_id = $late->save();
update_post_meta( $late_id, '_price', '8290' );   // the job has not run
wp_cache_delete( $late_id, 'post_meta' );
t( 'fixture: sale started, price still the old one', get_post_meta( $late_id, '_price', true ), '8290' );

// ...and one whose sale has ended but still shows the sale price.
$over = new WC_Product_Simple();
$over->set_name( 'Harness Ended Sale Massager' );
$over->set_status( 'publish' );
$over->set_regular_price( '5950' );
$over->set_sale_price( '5355' );
$over->set_date_on_sale_from( time() - 3 * DAY_IN_SECONDS );
$over->set_date_on_sale_to( time() - 120 );
$GLOBALS['fixtures'][] = $over_id = $over->save();
update_post_meta( $over_id, '_price', '5355' );
update_post_meta( $over_id, '_sale_price_dates_to', time() - 120 );
wp_cache_delete( $over_id, 'post_meta' );

$order = array();
add_action( 'wc_after_products_starting_sales', function () use ( &$order ) { $order[] = 'prices'; } );
add_action( 'breo_cb_cache_purged', function () use ( &$order ) { $order[] = 'purge'; } );
Breo_Campaign_Notice_Bar::purge_caches();
wp_cache_delete( $late_id, 'post_meta' ); wp_cache_delete( $over_id, 'post_meta' );
t( 'the started sale now shows its sale price', get_post_meta( $late_id, '_price', true ), '7461' );
t( 'the ended sale is back to the regular price', get_post_meta( $over_id, '_price', true ), '5950' );
t( 'prices are switched BEFORE the cache is cleared', $order, array( 'prices', 'purge' ) );

/* -------------------------------------------------------------- teardown */

foreach ( $GLOBALS['fixtures'] as $fid ) {
	$fp = wc_get_product( $fid );
	if ( $fp && $fp->is_type( 'variable' ) ) {
		foreach ( $fp->get_children() as $cid ) { wp_delete_post( $cid, true ); }
	}
	wp_delete_post( $fid, true );
}
t( 'fixtures removed', count( array_filter( array_map( 'get_post', $GLOBALS['fixtures'] ) ) ), 0 );
delete_option( Breo_Campaign_Notice_Bar::OPTION_KEY );
delete_option( 'breo_cb_boundaries' );
delete_option( Breo_Campaign_Notice_Bar::SALE_CACHE );
wp_clear_scheduled_hook( 'breo_cb_boundary', array( 'start' ) );
wp_clear_scheduled_hook( 'breo_cb_boundary', array( 'end' ) );

list( $pass, $fail ) = tally();
echo "\n----------------------------------------\n";
echo "$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );

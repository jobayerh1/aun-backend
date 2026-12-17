<?php
/**
 * "Move to the Google Play version" — the steps screen for old website copies.
 *
 * WHY THIS EXISTS (2026-12-15). Every copy of AUN Care installed from our
 * website (up to 2.7.2 / build 146) was signed with a different key from the
 * Google Play copy. Android refuses to install one over the other, so Play's
 * "Update" button on those phones always ends in an error. The only way across
 * is: uninstall the website copy, install from Play, sign in again. Nothing is
 * lost — projectors, warranty, repairs and tickets all live on our server.
 *
 * HOW CUSTOMERS GET HERE. Old copies open the "APK download URL" from
 * AUN App → Settings in the phone's browser when "Update now" is tapped. Set
 * that field to
 *
 *     https://aun-projector.com.bd/get-aun-care-app/?from=app
 *
 * and those taps land on this screen instead of going straight to a Play page
 * that cannot help them. Only website copies ever open that URL: a Play copy's
 * Update button goes to the Play listing itself (AppState.updateUrl in the app).
 * Every other link to /get-aun-care-app/ (QR code, old posts) still goes
 * straight to Google Play.
 *
 * TEMPORARY. Once the old copies are gone (AUN App analytics stops showing
 * versions below 2.8), put the APK download URL back to the plain
 * /get-aun-care-app/ — this file can then be deleted.
 *
 * It is a plain, self-contained screen printed at `init` — no theme, no
 * WordPress page, not cached (query string + nocache headers), and it works
 * whether or not the launch switch is on (before launch it simply isn't used).
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'init', function () {
	if ( ! aun_care_is_download_path() ) return;
	if ( 'app' !== ( isset( $_GET['from'] ) ? sanitize_key( wp_unslash( $_GET['from'] ) ) : '' ) ) return;
	if ( ! aun_care_is_live() ) return; // before launch, the old download behaviour stands
	aun_care_switch_render();
	exit;
}, -1 ); // ahead of the plain redirect to Play (priority 0)

/** en | bn — ?lang= wins, then a /bn/ path, then the phone's browser language. */
function aun_care_switch_lang() {
	$q = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : '';
	if ( in_array( $q, array( 'en', 'bn' ), true ) ) return $q;
	$path = (string) parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
	if ( 0 === strpos( ltrim( $path, '/' ), 'bn/' ) ) return 'bn';
	$al = strtolower( (string) ( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '' ) );
	return ( '' !== $al && 0 === strpos( $al, 'bn' ) ) ? 'bn' : 'en';
}

/** Support WhatsApp from the AUN App API settings, so it is never out of date. */
function aun_care_switch_whatsapp() {
	$n = '';
	if ( function_exists( 'aun_app_api_get_options' ) ) {
		$o = aun_app_api_get_options();
		$n = preg_replace( '/\D+/', '', (string) ( $o['whatsapp_number'] ?? '' ) );
	}
	return '' !== $n ? $n : '8801787698268';
}

function aun_care_switch_render() {
	$lang = aun_care_switch_lang();
	$bn   = 'bn' === $lang;
	$t    = function ( $en, $bangla ) use ( $bn ) { return $bn ? $bangla : $en; };

	$play  = aun_care_play_url( 'app_switch' ); // Play Console → Acquisition shows installs from this screen
	$wa    = aun_care_switch_whatsapp();
	$icon  = aun_care_asset( 'app-icon.webp' );
	$self  = home_url( '/get-aun-care-app/' );
	$other = add_query_arg( array( 'from' => 'app', 'lang' => $bn ? 'en' : 'bn' ), $self );

	nocache_headers();
	status_header( 200 );
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	?><!doctype html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#0188fe">
<title><?php echo esc_html( $t( 'Move AUN Care to Google Play', 'AUN Care গুগল প্লেতে নিন' ) ); ?></title>
<style data-no-optimize="1" data-no-minify="1">
:root{--b:#0188fe;--ink:#0f172a;--mut:#5b6474;--line:#e3e8ef;--bg:#f4f7fb;--card:#fff;--ok:#01875f}
*{box-sizing:border-box}
html{-webkit-text-size-adjust:100%}
body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Bengali","Hind Siliguri",sans-serif}
.wrap{max-width:520px;margin:0 auto;padding:20px 16px 40px}
.top{display:flex;align-items:center;gap:12px;margin-bottom:6px}
.top img{width:48px;height:48px;border-radius:12px;box-shadow:0 2px 8px rgba(1,136,254,.25)}
.top .name{font-weight:800;font-size:15px}
.top .lang{margin-left:auto;font-size:14px;color:var(--b);text-decoration:none;border:1px solid var(--line);background:#fff;border-radius:999px;padding:6px 12px}
h1{font-size:23px;line-height:1.3;margin:18px 0 8px}
.lead{color:var(--mut);margin:0 0 6px}
.safe{display:flex;gap:10px;align-items:flex-start;background:#e9f8f1;border:1px solid #c6ecd9;color:#08513a;border-radius:12px;padding:12px 14px;font-size:14.5px;margin:14px 0 18px}
.safe svg{flex:0 0 20px;margin-top:2px}
.step{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:16px;margin:0 0 14px;display:grid;grid-template-columns:1fr 112px;gap:14px;align-items:center}
.num{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:50%;background:var(--b);color:#fff;font-weight:800;font-size:15px;margin-bottom:6px}
.step h2{font-size:17.5px;margin:0 0 4px;line-height:1.35}
.step p{margin:0;color:var(--mut);font-size:14.5px}
.tip{margin-top:8px!important;font-size:13.5px!important;color:#7a5b00!important;background:#fff7e0;border-radius:8px;padding:7px 9px}
.pic{width:112px;height:176px;border-radius:14px;background:#eef3f9;position:relative;overflow:hidden;border:1px solid var(--line)}
.btn{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;min-height:52px;border-radius:12px;background:var(--ok);color:#fff;font-weight:800;font-size:17px;text-decoration:none;margin-top:12px}
.btn:active{transform:scale(.99)}
.help{text-align:center;color:var(--mut);font-size:14px;margin-top:22px}
.help a{color:var(--b);font-weight:700;text-decoration:none}
/* the little pictures */
.ic{position:absolute;width:44px;height:44px;border-radius:11px;left:34px;top:30px;box-shadow:0 1px 4px rgba(0,0,0,.18)}
.ring{position:absolute;left:28px;top:24px;width:56px;height:56px;border-radius:50%;border:3px solid rgba(1,136,254,.55)}
.menu{position:absolute;left:12px;top:86px;width:88px;background:#fff;border-radius:10px;box-shadow:0 4px 14px rgba(15,23,42,.18);font-size:11.5px;padding:4px 0}
.menu div{padding:5px 9px;display:flex;gap:5px;align-items:center;color:#334155}
.menu .del{color:#c62828;font-weight:800;background:#fdecec}
.play{position:absolute;inset:0;background:#fff;padding:14px 10px}
.play .row{display:flex;gap:7px;align-items:center}
.play img{width:30px;height:30px;border-radius:8px}
.play .t{font-size:10.5px;font-weight:800;line-height:1.2}
.play .s{font-size:9px;color:var(--mut)}
.play .ins{margin-top:14px;background:var(--ok);color:#fff;border-radius:999px;text-align:center;font-weight:800;font-size:12px;padding:7px 0}
.play .no{margin-top:9px;font-size:9.5px;color:#c62828;text-align:center;line-height:1.3}
.sign{position:absolute;inset:0;padding:16px 10px;background:#fff;text-align:center}
.sign img{width:30px;height:30px;border-radius:8px}
.sign .f{margin-top:10px;border:1.5px solid var(--b);border-radius:8px;font-size:10.5px;white-space:nowrap;overflow:hidden;padding:6px 4px;color:var(--ink);text-align:left}
.sign .go{margin-top:8px;background:var(--b);color:#fff;border-radius:8px;font-size:11px;font-weight:800;padding:6px 0}
.sign .ok{margin-top:9px;font-size:10px;color:var(--ok);font-weight:700}
@media (max-width:360px){.step{grid-template-columns:1fr 92px}.pic{width:92px;height:160px}.ic{left:24px}.ring{left:18px}.menu{left:4px;width:84px}}
</style>
</head>
<body>
<div class="wrap">
	<div class="top">
		<img src="<?php echo esc_url( $icon ); ?>" alt="" width="48" height="48">
		<div class="name">AUN Care Bangladesh</div>
		<a class="lang" href="<?php echo esc_url( $other ); ?>"><?php echo $bn ? 'English' : 'বাংলা'; ?></a>
	</div>

	<h1><?php echo esc_html( $t( 'AUN Care is now on Google Play', 'AUN Care এখন গুগল প্লেতে' ) ); ?></h1>
	<p class="lead"><?php echo esc_html( $t(
		'Your copy of the app was installed from our website, so Google Play cannot update it. Replace it once, in about 2 minutes, and from then on Google Play keeps it up to date for you.',
		'আপনার অ্যাপটি আমাদের ওয়েবসাইট থেকে ইনস্টল করা, তাই গুগল প্লে এটি আপডেট করতে পারে না। একবার বদলে নিন — মাত্র ২ মিনিট লাগবে। এরপর থেকে গুগল প্লে নিজেই অ্যাপটি আপডেট রাখবে।'
	) ); ?></p>

	<div class="safe">
		<svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5l-8-3Z" fill="#01875f"/><path d="m8.5 12 2.5 2.5 4.5-5" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
		<div><?php echo esc_html( $t(
			'Nothing is lost. Your projectors, warranty, repairs and support tickets are saved on our server and come back as soon as you sign in.',
			'কিছুই হারাবে না। আপনার প্রজেক্টর, ওয়ারেন্টি, রিপেয়ার ও সাপোর্ট টিকেট আমাদের সার্ভারে সংরক্ষিত আছে — সাইন ইন করলেই সব ফিরে আসবে।'
		) ); ?></div>
	</div>

	<div class="step">
		<div>
			<div class="num"><?php echo $bn ? '১' : '1'; ?></div>
			<h2><?php echo esc_html( $t( 'Uninstall the old app', 'পুরোনো অ্যাপটি আনইনস্টল করুন' ) ); ?></h2>
			<p><?php echo esc_html( $t(
				'Press and hold the AUN Care icon on your phone, then tap Uninstall (on some phones: App info → Uninstall).',
				'ফোনে AUN Care আইকনটি চেপে ধরে রাখুন, তারপর Uninstall চাপুন (কিছু ফোনে: App info → Uninstall)।'
			) ); ?></p>
			<p class="tip"><?php echo esc_html( $t(
				'Then come back to this page — it stays open in your browser.',
				'তারপর এই পেজে ফিরে আসুন — এটি আপনার ব্রাউজারে খোলা থাকবে।'
			) ); ?></p>
		</div>
		<div class="pic" aria-hidden="true">
			<span class="ring"></span>
			<img class="ic" src="<?php echo esc_url( $icon ); ?>" alt="">
			<div class="menu">
				<div>ⓘ App info</div>
				<div class="del">🗑 Uninstall</div>
			</div>
		</div>
	</div>

	<div class="step">
		<div>
			<div class="num"><?php echo $bn ? '২' : '2'; ?></div>
			<h2><?php echo esc_html( $t( 'Install it from Google Play', 'গুগল প্লে থেকে ইনস্টল করুন' ) ); ?></h2>
			<p><?php echo esc_html( $t(
				'Tap the button below and then Install. If Google Play shows “Update” instead of “Install”, the old app is still on your phone — do step 1 first.',
				'নিচের বাটনে চাপুন, তারপর Install চাপুন। গুগল প্লেতে “Install”-এর বদলে “Update” দেখালে বুঝবেন পুরোনো অ্যাপটি এখনও ফোনে আছে — আগে ধাপ ১ করুন।'
			) ); ?></p>
		</div>
		<div class="pic" aria-hidden="true">
			<div class="play">
				<div class="row"><img src="<?php echo esc_url( $icon ); ?>" alt=""><div><div class="t">AUN Care Bangladesh</div><div class="s">Smart Living Bangladesh</div></div></div>
				<div class="ins">Install</div>
				<div class="no"><?php echo esc_html( $t( 'Shows “Update”? Do step 1 first', '“Update” দেখালে? আগে ধাপ ১' ) ); ?></div>
			</div>
		</div>
	</div>
	<a class="btn" href="<?php echo esc_url( $play ); ?>">
		<svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"><path fill="#fff" d="M4.6 2.3c-.3.3-.4.7-.4 1.3v16.8c0 .6.1 1 .4 1.3L14 12 4.6 2.3Zm10.6 10.9 2.7 2.7-11 6.3 8.3-9Zm3.9-4.3 2.3 1.3c.9.5.9 1.4 0 1.9l-2.4 1.4-2.9-2.9 3-2.7ZM6.9 1.8l11 6.3-2.7 2.7-8.3-9Z"/></svg>
		<?php echo esc_html( $t( 'Open Google Play', 'গুগল প্লে খুলুন' ) ); ?>
	</a>

	<div class="step" style="margin-top:14px">
		<div>
			<div class="num"><?php echo $bn ? '৩' : '3'; ?></div>
			<h2><?php echo esc_html( $t( 'Sign in with the same number', 'একই নম্বর দিয়ে সাইন ইন করুন' ) ); ?></h2>
			<p><?php echo esc_html( $t(
				'Open AUN Care and sign in with the phone number you used before. Everything is there.',
				'AUN Care খুলে আগের ফোন নম্বরটি দিয়ে সাইন ইন করুন। সবকিছু আগের মতোই পাবেন।'
			) ); ?></p>
		</div>
		<div class="pic" aria-hidden="true">
			<div class="sign">
				<img src="<?php echo esc_url( $icon ); ?>" alt="">
				<div class="f">01XXX-XXXXXX</div>
				<div class="go"><?php echo esc_html( $t( 'Sign in', 'সাইন ইন' ) ); ?></div>
				<div class="ok">✓ <?php echo esc_html( $t( 'All your projectors', 'সব প্রজেক্টর' ) ); ?></div>
			</div>
		</div>
	</div>

	<p class="help"><?php echo esc_html( $t( 'Stuck on any step?', 'কোনো ধাপে আটকে গেলে?' ) ); ?>
		<a href="<?php echo esc_url( 'https://wa.me/' . $wa ); ?>"><?php echo esc_html( $t( 'WhatsApp us', 'হোয়াটসঅ্যাপে জানান' ) ); ?></a>
	</p>
</div>
</body>
</html>
<?php
}

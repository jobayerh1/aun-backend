<?php
/**
 * Customer-facing spare-parts request form.
 *
 * Shortcode [aun_spare_parts] renders the tool (drop it on a page at /spare-parts/).
 * Two admin-ajax endpoints back it:
 *   - aun_sp_find   : look a purchase up by phone / order / serial (ERP -> legacy)
 *   - aun_sp_submit : create the request, save proof photos, queue compression,
 *                     email the admin, and return the SP- reference.
 *
 * Assets are external files (no inline <style>/<script>), and JS reads its config
 * from data-* attributes — so nothing trips WP Rocket's inline optimisation.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class AUN_SP_Form {

	public function __construct() {
		add_shortcode( 'aun_spare_parts', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_ajax_aun_sp_find',          array( $this, 'ajax_find' ) );
		add_action( 'wp_ajax_nopriv_aun_sp_find',    array( $this, 'ajax_find' ) );
		add_action( 'wp_ajax_aun_sp_submit',         array( $this, 'ajax_submit' ) );
		add_action( 'wp_ajax_nopriv_aun_sp_submit',  array( $this, 'ajax_submit' ) );
		// Fresh-nonce endpoint: the page (and its embedded nonce) is served from the
		// WP Rocket page cache, which can outlive the nonce's 12-24h lifetime. When a
		// call fails with bad_nonce, the JS fetches a live nonce here and retries once,
		// so a long-cached page keeps working instead of erroring "session expired".
		add_action( 'wp_ajax_aun_sp_reg_phone',       array( $this, 'ajax_reg_phone' ) );
		add_action( 'wp_ajax_nopriv_aun_sp_reg_phone', array( $this, 'ajax_reg_phone' ) );
		add_action( 'wp_ajax_aun_sp_nonce',          array( $this, 'ajax_nonce' ) );
		add_action( 'wp_ajax_nopriv_aun_sp_nonce',   array( $this, 'ajax_nonce' ) );
		// The browser's own report when a customer sees "Network error" (see ajax_client_error).
		add_action( 'wp_ajax_aun_sp_client_error',        array( $this, 'ajax_client_error' ) );
		add_action( 'wp_ajax_nopriv_aun_sp_client_error', array( $this, 'ajax_client_error' ) );
	}

	public function ajax_nonce() {
		wp_send_json_success( array( 'nonce' => wp_create_nonce( 'aun_sp_public' ) ) );
	}

	/**
	 * Confirm the number a projector is about to be registered to: one SMS code, through
	 * the warranty plugin's slb_phone_gate() -- the website form's and the app's own codes
	 * and limits. Only asked when the request registers the projector.
	 */
	public function ajax_reg_phone() {
		$this->check_nonce();
		if ( ! $this->rate_ok( 'regphone', 10 ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_rate_limited' ) ), 429 );
		}
		$phone = aun_sp_normalize_phone( AUN_SP_Lookup::ascii_digits( wp_unslash( $_POST['phone'] ?? '' ) ) );
		if ( ! preg_match( '/^01[3-9]\d{8}$/', $phone ) ) {
			wp_send_json_error( array( 'code' => 'otp_phone', 'message' => AUN_SP_I18N::msg( 'srv_bad_phone' ) ) );
		}
		if ( ! function_exists( 'slb_phone_gate' ) ) {
			wp_send_json_success( array( 'vtoken' => '' ) );
		}
		$g = slb_phone_gate( $phone, wp_unslash( $_POST['otp'] ?? '' ) );
		if ( ! empty( $g['ok'] ) ) {
			wp_send_json_success( array( 'vtoken' => (string) $g['vtoken'] ) );
		}
		wp_send_json_error( $g + array( 'message' => slb_phone_gate_message( $g['code'] ), 'phone' => $phone ) );
	}

	/**
	 * The part catalogue: which proof each part needs. `photo` is required|optional|none.
	 * Single source of truth — used to render the form AND validate the submission.
	 */
	public static function parts() {
		$out = array();
		foreach ( AUN_SP_Parts::active() as $p ) {
			$out[ $p['key'] ] = array(
				'label'     => $p['label_en'],
				'label_bn'  => isset( $p['label_bn'] ) ? $p['label_bn'] : '',
				'proof'     => $p['proof_en'],
				'proof_bn'  => isset( $p['proof_bn'] ) ? $p['proof_bn'] : '',
				'photo'     => $p['photo'],
				'ref_image' => isset( $p['ref_image'] ) ? $p['ref_image'] : '',
			);
			// The optional photo guide (0.52.1): a picture of the part itself, a line
			// under its name, a "how they fit" strip, a close-up of what to photograph,
			// and a way out when the number can't be found. All empty = the plain row.
			foreach ( AUN_SP_Parts::guide_fields() as $f ) {
				$out[ $p['key'] ][ $f ] = isset( $p[ $f ] ) ? (string) $p[ $f ] : '';
			}
		}
		return $out;
	}

	/**
	 * A part shows the two-step box (0.52.4) when its guide is filled in: a picture of
	 * the part itself, or any of the step texts. Empty guide = the normal photo row.
	 */
	private static function is_guided( $p ) {
		return '' !== $p['part_image'] || '' !== $p['s1_en'] || '' !== $p['warn_en'] || '' !== $p['why_en'] || '' !== $p['alt_en'];
	}

	/** One language of a guide field, falling back to English when Bangla is empty. */
	private static function gt( $p, $f ) {
		$en = (string) $p[ $f . '_en' ];
		$bn = (string) $p[ $f . '_bn' ];
		return self::t( $en, '' !== $bn ? $bn : $en );
	}

	/**
	 * The two-step box (0.52.4), for a part whose proof is a photo of ANOTHER part: the
	 * heat insulation glass is matched by the serial on the LCD's ribbon. Customers saw an
	 * LCD under "glass", thought they had ticked the wrong part, and filed glass elsewhere.
	 *   Step 1 "The part you chose"  -- Picture of this part (admin fold): the tick is right.
	 *   Step 2 "The photo we need"   -- the part's normal Reference image as "See example",
	 *                                   the proof note as title, a "not the glass" warning.
	 * Nothing shows in the parts LIST: like every part, the box opens when ticked.
	 */
	private static function render_guided( $key, $p, $lbl_bn, $proof_bn ) {
		$bn       = AUN_SP_I18N::current_lang() === 'bn';
		$name     = $bn ? $lbl_bn : $p['label'];
		$required = 'required' === $p['photo'];
		$two      = '' !== $p['part_image'];
		?>
		<div class="aun-sp-upload is-guided" data-part="<?php echo esc_attr( $key ); ?>" data-required="<?php echo $required ? '1' : '0'; ?>" hidden>
			<?php if ( $two ) : ?>
				<div class="aun-sp-gs aun-sp-gs1">
					<div class="aun-sp-gs-h"><span class="aun-sp-gs-n">1</span><?php echo self::t( 'The part you chose', 'আপনি যে পার্টটি বেছেছেন' ); ?></div>
					<div class="aun-sp-proof-row">
						<a class="aun-sp-refimg" href="<?php echo esc_url( $p['part_image'] ); ?>" data-full="<?php echo esc_url( $p['part_image'] ); ?>" data-caption="<?php echo esc_attr( $name ); ?>" title="<?php echo esc_attr( $name ); ?>">
							<img src="<?php echo esc_url( $p['part_image'] ); ?>" alt="<?php echo esc_attr( $name ); ?>" loading="lazy">
						</a>
						<div class="aun-sp-gs-txt">
							<div class="aun-sp-gs-name"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.5 4.5L19 7.5"/></svg><?php echo esc_html( $name ); ?></div>
							<?php if ( '' !== $p['s1_en'] ) : ?>
								<p class="aun-sp-gs-p"><?php echo self::gt( $p, 's1' ); ?></p>
							<?php endif; ?>
						</div>
					</div>
				</div>
			<?php endif; ?>
			<div class="aun-sp-gs aun-sp-gs2">
				<div class="aun-sp-gs-h">
					<?php if ( $two ) : ?><span class="aun-sp-gs-n">2</span><?php endif; ?>
					<?php echo self::t( 'The photo we need', 'যে ছবিটি আমাদের দরকার' ); ?>
					<?php echo $required
						? '<em class="aun-sp-req">' . self::t( 'required', 'আবশ্যক' ) . '</em>'
						: '<em class="aun-sp-opt">' . self::t( 'optional', 'ঐচ্ছিক' ) . '</em>'; ?>
				</div>
				<?php /* Same as every part: the Reference image FIRST, as "See example". */ ?>
				<div class="aun-sp-proof-row">
					<?php if ( '' !== $p['ref_image'] ) : ?>
						<a class="aun-sp-refimg aun-sp-gstep-main" href="<?php echo esc_url( $p['ref_image'] ); ?>" data-full="<?php echo esc_url( $p['ref_image'] ); ?>" data-caption="<?php echo esc_attr( $name ); ?>" title="<?php echo esc_attr( $name ); ?>">
							<img src="<?php echo esc_url( $p['ref_image'] ); ?>" alt="<?php echo esc_attr( $name ); ?>" loading="lazy">
							<span><?php echo self::t( 'See example', 'উদাহরণ দেখুন' ); ?></span>
						</a>
					<?php endif; ?>
					<div class="aun-sp-gs-txt">
						<div class="aun-sp-gs-title">
							<span class="aun-sp-gstep-main"><?php echo self::t( $p['proof'], $proof_bn ); ?></span>
							<?php if ( '' !== $p['alt_en'] ) : ?>
								<span class="aun-sp-gstep-alt" hidden><?php echo self::gt( $p, 'alt_proof' ); ?></span>
							<?php endif; ?>
						</div>
						<?php if ( '' !== $p['warn_en'] ) : ?>
							<span class="aun-sp-gs-warn aun-sp-gstep-main"><svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2 1 21h22L12 2zm1 15h-2v-2h2v2zm0-4h-2V9h2v4z"/></svg><?php echo self::gt( $p, 'warn' ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $p['why_en'] ) : ?>
							<p class="aun-sp-gs-p aun-sp-gstep-main"><?php echo self::gt( $p, 'why' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				<input type="file" name="photo_<?php echo esc_attr( $key ); ?>" accept="image/*">
			</div>
			<?php if ( '' !== $p['alt_en'] ) : ?>
				<p class="aun-sp-alt">
					<button type="button" class="aun-sp-alt-btn" aria-pressed="false" data-on="<?php echo esc_attr( wp_specialchars_decode( self::t( 'Back to the number photo', 'নম্বরের ছবিতে ফিরে যান' ) ) ); ?>" data-off="<?php echo esc_attr( wp_specialchars_decode( self::gt( $p, 'alt' ) ) ); ?>"><?php echo self::gt( $p, 'alt' ); ?></button>
				</p>
				<input type="hidden" name="alt[<?php echo esc_attr( $key ); ?>]" value="0">
			<?php endif; ?>
		</div>
		<?php
	}

	public function register_assets() {
		wp_register_style( 'aun-sp-form', AUN_SP_URL . 'assets/sp-form.css', array(), AUN_SP_VERSION );
		// Shared image lightbox — a dependency of both widgets, so it loads once.
		wp_register_script( 'aun-sp-lightbox', AUN_SP_URL . 'assets/sp-lightbox.js', array(), AUN_SP_VERSION, true );
		wp_register_script( 'aun-sp-form', AUN_SP_URL . 'assets/sp-form.js', array( 'aun-sp-lightbox' ), AUN_SP_VERSION, true );
		wp_register_script( 'aun-sp-track', AUN_SP_URL . 'assets/sp-track.js', array( 'aun-sp-lightbox' ), AUN_SP_VERSION, true );
	}

	/**
	 * Render one string in the language the SITE is currently showing (TranslatePress
	 * /bn/ URL, its switcher, or the WP locale — see AUN_SP_I18N::current_lang()).
	 * There is no in-plugin language toggle any more: the plugin follows the page.
	 * Both languages stay editable in Spare Parts → Translations.
	 */
	private static function t( $en, $bn ) {
		$p = AUN_SP_I18N::php_pair( $en, $bn );
		return esc_html( $p[ AUN_SP_I18N::current_lang() ] );
	}

	/** Like t(), but a {ref} token becomes the reference slot the JS fills in. */
	private static function t_ref( $en, $bn ) {
		$p = AUN_SP_I18N::php_pair( $en, $bn );
		return str_replace( '{ref}', '<strong class="aun-sp-ref"></strong>', esc_html( $p[ AUN_SP_I18N::current_lang() ] ) );
	}

	/**
	 * Largest quantity a customer may pick per part. Kept small on purpose: in
	 * practice almost every request is 1 (occasionally 2), so a short dropdown beats
	 * a free-number field. Anyone needing more is a dealer conversation — and the
	 * admin side has no ceiling, so you can always set a bigger number by hand.
	 */
	public static function max_qty() {
		return max( 1, (int) apply_filters( 'aun_sp_max_qty', 5 ) );
	}

	/** Where the "Send my projector for service" choice goes (the courier guide page). */
	private static function service_url() {
		$u = trim( (string) get_option( 'aun_sp_service_url', '' ) );
		return $u !== '' ? $u : home_url( '/send-projector/' );
	}

	/** The customer tracking page (the "Track this request" button on the done screen). */
	private static function tracking_url() {
		$u = trim( (string) get_option( 'aun_sp_tracking_url', '' ) );
		return $u !== '' ? $u : home_url( '/spare-parts-status/' );
	}

	/** Where a dealer buyer registers, so their phone number finds the projector next time. */
	private static function warranty_url() {
		$u = trim( (string) get_option( 'aun_sp_warranty_url', '' ) );
		return $u !== '' ? $u : home_url( '/warranty-register/' );
	}

	/**
	 * "Where is the serial number?" -- the same explanation as the AUN Care app, box
	 * first and sticker second: people who open this have not found it yet. Drawn
	 * rather than photographed, so it stays sharp and adds nothing to the page weight.
	 * The carton is the app's (SerialLocationArt), to scale.
	 */
	private static function serial_help() {
		ob_start();
		?>
		<div class="aun-sp-help" hidden>
			<div class="aun-sp-help-h"><?php echo self::t( 'Where is the serial number?', 'সিরিয়াল নম্বর কোথায়?' ); ?></div>
			<p class="aun-sp-help-where"><?php echo self::t(
				'It is on the outside of the BOX, on the top: the side with the carry handle. Look near a corner for a small silver sticker.',
				'এটি বক্সের বাইরে, উপরের দিকে — যে পাশে হাতল আছে। কোণার কাছাকাছি দেখুন: ছোট রুপালি রঙের একটি স্টিকার।'
			); ?></p>
			<div class="aun-sp-help-art">
				<svg class="aun-sp-box" viewBox="46 18 112 118" role="img" aria-label="<?php echo esc_attr( self::t( 'The sticker is on the top of the box, near a corner.', 'স্টিকারটি বক্সের উপরে, কোণার কাছে।' ) ); ?>">
					<path d="M56 56H134V127H56Z" fill="#fff" stroke="#9aa3b4" stroke-width="1"/>
					<path d="M134 56L148 32V103L134 127Z" fill="#e2e6ee" stroke="#9aa3b4" stroke-width="1"/>
					<path d="M56 56H134L148 32H70Z" fill="#f2f4f9" stroke="#9aa3b4" stroke-width="1"/>
					<path d="M95 56L109 32" stroke="#9aa3b4" stroke-width=".8"/>
					<path d="M89.5 56H100.5L103.5 50.7H92.6Z" fill="#3e6fb5"/>
					<path d="M88.3 47.4H111.7L116.2 39.7H92.8Z" fill="#5e6a7e"/>
					<path d="M90.7 45.9H111L113.8 41.1H93.5Z" fill="#aeb8c8"/>
					<path d="M120.6 41.6H138.5L143.3 33.4H125.3Z" fill="#fff" stroke="#c6ccd8" stroke-width=".6"/>
					<rect x="63" y="63" width="22" height="10" rx="2" fill="#3e6fb5"/>
					<rect x="74" y="88" width="42" height="22" rx="4" fill="#9ba6b8"/>
					<circle cx="86" cy="99" r="6.5" fill="#dfe4ec"/>
					<path d="M68 42.1H84.4L89.7 33H73.3Z" fill="#ced5e1" stroke="#7e8899" stroke-width=".8"/>
					<path d="M71.6 40.6L75.2 34.4M74.6 40.6L78.2 34.4M77.6 40.6L81.2 34.4M80.6 40.6L84.2 34.4" stroke="#39414f" stroke-width="1.2"/>
					<ellipse class="aun-sp-box-ring" cx="79" cy="37.5" rx="19" ry="11" fill="none" stroke="#16a34a" stroke-width="2"/>
				</svg>
				<div class="aun-sp-sticker" aria-hidden="true">
					<div class="aun-sp-sticker-t">AUN Authenticity Check</div>
					<div class="aun-sp-sticker-bars"></div>
					<div class="aun-sp-sticker-num">523986765361</div>
					<div class="aun-sp-sticker-sn">SN: 0195703</div>
				</div>
			</div>
			<ul class="aun-sp-help-list">
				<li class="is-ok"><?php echo self::t( 'Use the 12 digits under the barcode', 'বারকোডের নিচের ১২ সংখ্যার নম্বরটি ব্যবহার করুন' ); ?></li>
				<li class="is-no"><?php echo self::t( 'Not the shorter “SN” number on the same sticker', 'একই স্টিকারের ছোট “SN” নম্বরটি নয়' ); ?></li>
				<li class="is-no"><?php echo self::t( 'Not the number under the projector', 'প্রজেক্টরের নিচের নম্বরটি নয়' ); ?></li>
			</ul>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * The projector models a customer can choose from. A registration accepts only a
	 * model from the list, so that one has no "not sure".
	 */
	private static function model_field( $name = 'manual_model', $not_sure = true ) {
		$models = AUN_SP_Lookup::model_names();
		if ( ! $models ) {
			return '<input type="text" name="' . esc_attr( $name ) . '" placeholder="' . esc_attr( self::t( 'e.g. A30C Pro', 'যেমন A30C Pro' ) ) . '">';
		}
		$out = '<select name="' . esc_attr( $name ) . '"><option value="">' . self::t( 'Choose your model', 'আপনার মডেল বেছে নিন' ) . '</option>';
		foreach ( $models as $m ) {
			$out .= '<option value="' . esc_attr( $m ) . '">' . esc_html( $m ) . '</option>';
		}
		if ( $not_sure ) {
			$out .= '<option value="Not sure">' . self::t( 'I’m not sure', 'আমি নিশ্চিত নই' ) . '</option>';
		}
		return $out . '</select>';
	}

	/* ----------------------------------------------------------------- Rendering */

	public function render( $atts ) {
		wp_enqueue_style( 'aun-sp-form' );
		wp_enqueue_script( 'aun-sp-form' );

		$ajax  = esc_url( admin_url( 'admin-ajax.php' ) );
		$nonce = wp_create_nonce( 'aun_sp_public' );
		$lang  = AUN_SP_I18N::current_lang();

		ob_start();
		?>
		<?php /* data-no-translation: the plugin already renders the active language itself,
		         so TranslatePress must not re-translate (or re-index) this subtree. */ ?>
		<div class="aun-sp lang-<?php echo esc_attr( $lang ); ?>" data-no-translation data-lang="<?php echo esc_attr( $lang ); ?>" data-ajax="<?php echo $ajax; ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-track-url="<?php echo esc_url( self::tracking_url() ); ?>" data-i18n="<?php echo esc_attr( wp_json_encode( AUN_SP_I18N::js_form_payload() ) ); ?>">

			<div class="aun-sp-step aun-sp-find-step">
				<h3 class="aun-sp-h"><?php echo self::t( 'Find your projector', 'আপনার প্রজেক্টর খুঁজুন' ); ?></h3>
				<?php /* One box: the server works out what was typed (AUN_SP_Lookup::detect). The
				         customer should not have to know which of our systems holds their sale. */ ?>
				<div class="aun-sp-find-row">
					<input type="text" class="aun-sp-q" autocomplete="off" aria-label="<?php echo esc_attr( self::t( 'Phone, serial or invoice number', 'ফোন, সিরিয়াল বা ইনভয়েস নম্বর' ) ); ?>" placeholder="<?php echo esc_attr( self::t( 'Phone, serial or invoice number', 'ফোন, সিরিয়াল বা ইনভয়েস নম্বর' ) ); ?>">
					<button type="button" class="aun-sp-btn aun-sp-find-btn"><?php echo self::t( 'Find', 'খুঁজুন' ); ?></button>
				</div>
				<p class="aun-sp-msg aun-sp-find-msg" role="status"></p>
				<ul class="aun-sp-ways">
					<li>
						<strong><?php echo self::t( 'Bought from AUN, our online store, Daraz, Cartup or Othoba, or registered your warranty?', 'AUN, আমাদের অনলাইন স্টোর, Daraz, Cartup বা Othoba থেকে কিনেছেন, অথবা ওয়ারেন্টি রেজিস্টার করেছেন?' ); ?></strong>
						<?php echo self::t( 'Enter your phone number.', 'আপনার ফোন নম্বর লিখুন।' ); ?>
					</li>
					<li>
						<strong><?php echo self::t( 'Bought from a dealer or shop?', 'ডিলার বা দোকান থেকে কিনেছেন?' ); ?></strong>
						<?php echo self::t( 'Enter the serial number from the box.', 'বক্সের সিরিয়াল নম্বর লিখুন।' ); ?>
						<button type="button" class="aun-sp-where" aria-expanded="false"><?php echo self::t( 'Where is it?', 'কোথায় পাব?' ); ?></button>
					</li>
				</ul>
				<?php echo self::serial_help(); ?>
				<p class="aun-sp-invoice-tip"><?php echo self::t( 'An AUN invoice number also works, like SLA000698 or SO-006209.', 'AUN ইনভয়েস নম্বরও চলবে, যেমন SLA000698 বা SO-006209।' ); ?></p>
				<button type="button" class="aun-sp-nobox"><?php echo self::t( 'No box, or can’t find it? Continue without it', 'বক্স নেই বা খুঁজে পাচ্ছেন না? এটি ছাড়াই এগিয়ে যান' ); ?></button>
				<p class="aun-sp-escape"><a href="<?php echo esc_url( self::service_url() ); ?>"><?php echo self::t( 'Projector won’t turn on? Send it in for service →', 'প্রজেক্টর চালু হচ্ছে না? সার্ভিসে পাঠান →' ); ?></a></p>
			</div>

			<?php /* novalidate: the script checks every field and explains itself. With the
			         browser's own checks on, a date outside the picker's range was stopped by a
			         bare "Value must be 01/09/2026 or later" bubble, saying nothing about why. */ ?>
			<form class="aun-sp-found" novalidate hidden>
				<div class="aun-sp-chooser" hidden>
					<span class="aun-sp-lbl"><?php echo self::t( 'You have more than one purchase — which device needs the part?', 'আপনার একাধিক ক্রয় আছে — কোন ডিভাইসের জন্য পার্টস দরকার?' ); ?></span>
					<select class="aun-sp-device"></select>
				</div>
				<div class="aun-sp-summary">
					<div class="aun-sp-found-head">
						<span class="aun-sp-check">&#10003;</span> <?php echo self::t( 'We found your projector', 'আপনার প্রজেক্টর পাওয়া গেছে' ); ?>
						<span class="aun-sp-source"></span>
					</div>
					<div class="aun-sp-kv">
						<div><span class="aun-sp-lbl"><?php echo self::t( 'Device model', 'ডিভাইস মডেল' ); ?></span><span class="aun-sp-v" data-f="model">—</span></div>
						<div class="aun-sp-kv-date"><span class="aun-sp-lbl"><?php echo self::t( 'Purchase date', 'ক্রয়ের তারিখ' ); ?></span><span class="aun-sp-v" data-f="purchase_date">—</span></div>
						<div><span class="aun-sp-lbl"><?php echo self::t( 'Warranty', 'ওয়ারেন্টি' ); ?></span><span class="aun-sp-warranty" data-f="warranty">—</span></div>
					</div>
				</div>

				<?php /* "Continue without it": no box, or a dealer sale from before our records.
				         The request still goes through; the admin checks the purchase first. */ ?>
				<div class="aun-sp-manual" hidden>
					<div class="aun-sp-manual-h"><?php echo self::t( 'Tell us about your projector', 'আপনার প্রজেক্টর সম্পর্কে বলুন' ); ?></div>
					<p class="aun-sp-hint"><?php echo self::t( 'No problem. Tell us your model and we will check your purchase before we send you a price.', 'কোনো সমস্যা নেই। আপনার মডেল জানান, দাম জানানোর আগে আমরা আপনার ক্রয় যাচাই করে নেব।' ); ?></p>
					<label class="aun-sp-field">
						<span class="aun-sp-lbl"><?php echo self::t( 'Projector model', 'প্রজেক্টরের মডেল' ); ?></span>
						<?php echo self::model_field(); ?>
					</label>
					<label class="aun-sp-field">
						<span class="aun-sp-lbl"><?php echo self::t( 'Where did you buy it? (optional)', 'কোথা থেকে কিনেছেন? (ঐচ্ছিক)' ); ?></span>
						<input type="text" name="manual_shop" maxlength="120" placeholder="<?php echo esc_attr( self::t( 'Shop or dealer name', 'দোকান বা ডিলারের নাম' ) ); ?>">
					</label>
				</div>

				<?php /* Filled by JS when this customer already has open request(s):
				         they see it BEFORE choosing, which prevents most duplicates. */ ?>
				<div class="aun-sp-ongoing" hidden></div>

				<?php /* 0.51.5: first-time customers did not see that these two were a CHOICE
				         (they looked like information). Now a numbered step, a question, an
				         instruction, and two tap rows with an arrow. 0.51.6: both rows look the same until
				         one is hovered or tapped (a permanent "recommended" row read as "selected"). */ ?>
				<div class="aun-sp-fork">
					<div class="aun-sp-fork-step"><?php echo self::t( 'Step 2 of 3', 'ধাপ ২ / ৩' ); ?></div>
					<div class="aun-sp-fork-h"><?php echo self::t( 'What do you need?', 'আপনার কী দরকার?' ); ?></div>
					<p class="aun-sp-fork-hint"><?php echo self::t( 'Tap one to continue.', 'এগিয়ে যেতে একটিতে চাপ দিন।' ); ?></p>
					<div class="aun-sp-fork-cards">
						<button type="button" class="aun-sp-fork-card aun-sp-choose-parts">
							<span class="aun-sp-fork-ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="7" width="10" height="10" rx="1"></rect><path d="M9 2v3M15 2v3M9 19v3M15 19v3M2 9h3M2 15h3M19 9h3M19 15h3"></path></svg></span>
							<span class="aun-sp-fork-txt">
								<span class="aun-sp-fork-title"><?php echo self::t( 'I need a spare part', 'আমার একটি পার্টস দরকার' ); ?></span>
								<span class="aun-sp-fork-sub"><?php echo self::t( 'You know what’s broken. Keep your projector, we ship you the part.', 'কী নষ্ট হয়েছে জানেন? প্রজেক্টর আপনার কাছেই থাকবে, আমরা পার্টস পাঠিয়ে দেব।' ); ?></span>
							</span>
							<span class="aun-sp-fork-go" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></span>
						</button>
						<a class="aun-sp-fork-card aun-sp-choose-service" href="<?php echo esc_url( self::service_url() ); ?>">
							<span class="aun-sp-fork-ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h11v9H3z"></path><path d="M14 9h4l3 3v3h-7"></path><circle cx="7" cy="18" r="1.6"></circle><circle cx="17" cy="18" r="1.6"></circle></svg></span>
							<span class="aun-sp-fork-txt">
								<span class="aun-sp-fork-title"><?php echo self::t( 'Send my projector for service', 'প্রজেক্টর সার্ভিসে পাঠান' ); ?></span>
								<span class="aun-sp-fork-sub"><?php echo self::t( 'Not sure what’s wrong? We diagnose and repair it.', 'সমস্যা বুঝতে পারছেন না? আমরা পরীক্ষা করে মেরামত করে দেব।' ); ?></span>
							</span>
							<span class="aun-sp-fork-go" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></span>
						</a>
					</div>
				</div>

				<div class="aun-sp-parts-panel" hidden>
				<?php /* A dealer's unit nobody registered. The dealer's own date, name and phone
				         stay on the server: none of them is this customer's. Shown here, at the
				         details it talks about (until 0.51.5 it sat in the "found" box, where
				         "your own details below" sent people looking for a form instead of
				         choosing). */ ?>
				<div class="aun-sp-dealer-note" hidden>
					<?php echo self::t( 'This projector was sold through a dealer, so we need your own details below.', 'এই প্রজেক্টরটি ডিলারের মাধ্যমে বিক্রি হয়েছে, তাই নিচে আপনার নিজের তথ্য দিন।' ); ?>
					<?php /* Only when the form cannot register it itself (see .aun-sp-register). */ ?>
					<a class="aun-sp-dealer-reglink" href="<?php echo esc_url( self::warranty_url() ); ?>"><?php echo self::t( 'Register your warranty so your phone number finds it next time →', 'ওয়ারেন্টি রেজিস্টার করুন, পরের বার ফোন নম্বর দিয়েই খুঁজে পাবেন →' ); ?></a>
				</div>
				<fieldset class="aun-sp-fieldset">
					<legend><?php echo self::t( 'Delivery details', 'ডেলিভারি তথ্য' ); ?></legend>
					<div class="aun-sp-onfile">
						<div class="aun-sp-onfile-info">
							<span class="aun-sp-pin" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-5.5-7-11a7 7 0 0 1 14 0c0 5.5-7 11-7 11z"></path><circle cx="12" cy="10" r="2.5"></circle></svg></span>
							<div class="aun-sp-onfile-text">
								<div class="aun-sp-onfile-title"><?php echo self::t( 'Deliver to your details on file', 'আপনার সংরক্ষিত তথ্যে ডেলিভারি হবে' ); ?></div>
								<div class="aun-sp-onfile-val"><span data-f="masked_phone">—</span> &middot; <span data-f="masked_address">—</span></div>
							</div>
						</div>
						<button type="button" class="aun-sp-change"><?php echo self::t( 'Change', 'পরিবর্তন' ); ?></button>
					</div>
					<div class="aun-sp-edit" hidden>
						<?php /* .is-need = we hold none of this person's details (dealer unit, no box);
						         .no-addr = we have their phone but no address (a registration). */ ?>
						<label class="aun-sp-field aun-sp-name-field">
							<span class="aun-sp-lbl"><?php echo self::t( 'Your name', 'আপনার নাম' ); ?></span>
							<input type="text" name="current_name" autocomplete="name" maxlength="120">
						</label>
						<label class="aun-sp-field">
							<span class="aun-sp-lbl">
								<span class="aun-sp-if-keep"><?php echo self::t( 'New phone number (leave blank to keep your current one)', 'নতুন ফোন নম্বর (বর্তমানটি রাখতে খালি রাখুন)' ); ?></span>
								<span class="aun-sp-if-need"><?php echo self::t( 'Your phone number (we send updates here)', 'আপনার ফোন নম্বর (আপডেট এই নম্বরে যাবে)' ); ?></span>
							</span>
							<input type="text" name="current_phone" inputmode="tel" autocomplete="tel" placeholder="01XXXXXXXXX">
						</label>
						<label class="aun-sp-field">
							<span class="aun-sp-lbl">
								<span class="aun-sp-addr-keep"><?php echo self::t( 'New delivery address (leave blank to keep your current one)', 'নতুন ডেলিভারি ঠিকানা (বর্তমানটি রাখতে খালি রাখুন)' ); ?></span>
								<span class="aun-sp-addr-need"><?php echo self::t( 'Delivery address', 'ডেলিভারি ঠিকানা' ); ?></span>
							</span>
							<textarea name="current_address" rows="3" placeholder="House / road / area, city"></textarea>
						</label>
						<button type="button" class="aun-sp-cancel"><?php echo self::t( 'Use my details on file instead', 'সংরক্ষিত তথ্য ব্যবহার করুন' ); ?></button>
					</div>
					<input type="hidden" name="contact_changed" value="0">
				</fieldset>

				<?php /* A dealer's unit nobody has registered: register it to this customer in the
				         same step, as the app does when a device is added. Only the date and the
				         memo are asked; the shop and the model come from our records of the serial.
				         No memo still sends the request, just without registering. */ ?>
				<fieldset class="aun-sp-fieldset aun-sp-register" hidden>
					<legend><?php echo self::t( 'Register your projector', 'আপনার প্রজেক্টর রেজিস্টার করুন' ); ?></legend>
					<div class="aun-sp-reg-fields">
						<p class="aun-sp-hint aun-sp-reg-shop" hidden><?php echo self::t( 'Supplied through', 'সরবরাহকারী ডিলার' ); ?>: <strong></strong></p>
						<p class="aun-sp-hint"><?php echo self::t( 'Add the date and a photo of your shop memo, and we will register the warranty in your name. Next time, your phone number will find this projector.', 'তারিখ ও দোকানের মেমোর ছবি দিন, আমরা আপনার নামে ওয়ারেন্টি রেজিস্টার করে দেব। পরের বার আপনার ফোন নম্বর দিয়েই প্রজেক্টরটি খুঁজে পাবেন।' ); ?></p>
						<label class="aun-sp-field">
							<span class="aun-sp-lbl"><?php echo self::t( 'Purchase date (as on your memo)', 'ক্রয়ের তারিখ (মেমো অনুযায়ী)' ); ?></span>
							<input type="date" name="reg_date" min="2015-01-01" max="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
						</label>
						<label class="aun-sp-field aun-sp-reg-model" hidden>
							<span class="aun-sp-lbl"><?php echo self::t( 'Projector model', 'প্রজেক্টরের মডেল' ); ?></span>
							<?php echo self::model_field( 'reg_model', false ); ?>
						</label>
						<?php /* A real <label for>: it takes the theme's label style like the fields
						         above, and tapping it opens the camera/file picker. Not wrapping the
						         input, because the photo preview link is added inside the box. */
						$memo_id = wp_unique_id( 'aun-sp-memo-' ); ?>
						<div class="aun-sp-field aun-sp-memo">
							<label class="aun-sp-lbl" for="<?php echo esc_attr( $memo_id ); ?>"><?php echo self::t( 'Photo of your shop memo', 'দোকানের মেমোর ছবি' ); ?></label>
							<div class="aun-sp-upload">
								<input type="file" id="<?php echo esc_attr( $memo_id ); ?>" name="reg_memo" accept="image/*">
							</div>
						</div>
						<button type="button" class="aun-sp-cancel aun-sp-nomemo"><?php echo self::t( 'I don’t have the memo', 'আমার কাছে মেমো নেই' ); ?></button>
					</div>
					<div class="aun-sp-reg-skip" hidden>
						<p class="aun-sp-hint"><?php echo self::t( 'No problem. We will check your purchase before we send you a price.', 'কোনো সমস্যা নেই। দাম জানানোর আগে আমরা আপনার ক্রয় যাচাই করে নেব।' ); ?></p>
						<button type="button" class="aun-sp-cancel aun-sp-hasmemo"><?php echo self::t( 'I found my memo', 'মেমো পেয়েছি' ); ?></button>
					</div>
					<input type="hidden" name="reg_skip" value="0">
				</fieldset>

				<fieldset class="aun-sp-fieldset">
					<legend><?php echo self::t( 'Which parts do you need?', 'কোন কোন পার্টস দরকার?' ); ?></legend>
					<div class="aun-sp-parts">
						<?php foreach ( self::parts() as $key => $p ) : ?>
							<?php
							$lbl_bn   = $p['label_bn'] !== '' ? $p['label_bn'] : $p['label'];
							$proof_bn = $p['proof_bn'] !== '' ? $p['proof_bn'] : $p['proof'];
							?>
							<div class="aun-sp-part-block">
								<?php /* The part name and its quantity share ONE row: quantity costs no
								         extra vertical space, and stays invisible until the part is ticked.
								         The <select> is a SIBLING of the checkbox's <label> (not inside it),
								         otherwise opening the dropdown would toggle the checkbox. Its own
								         wrapping <label> associates the "Qty" text with the select. */ ?>
								<div class="aun-sp-part-row">
									<label class="aun-sp-part">
										<input type="checkbox" name="parts[]" value="<?php echo esc_attr( $key ); ?>">
										<span><?php echo self::t( $p['label'], $lbl_bn ); ?></span>
									</label>
									<label class="aun-sp-qty" data-part="<?php echo esc_attr( $key ); ?>" hidden>
										<span class="aun-sp-qty-lbl"><?php echo self::t( 'Qty', 'সংখ্যা' ); ?></span>
										<select class="aun-sp-qty-in" name="qty[<?php echo esc_attr( $key ); ?>]">
											<?php for ( $n = 1; $n <= (int) self::max_qty(); $n++ ) : ?>
												<option value="<?php echo (int) $n; ?>"><?php echo (int) $n; ?></option>
											<?php endfor; ?>
										</select>
									</label>
								</div>
								<?php if ( 'none' !== $p['photo'] && self::is_guided( $p ) ) : ?>
									<?php self::render_guided( $key, $p, $lbl_bn, $proof_bn ); ?>
								<?php elseif ( 'none' !== $p['photo'] ) : ?>
									<div class="aun-sp-upload" data-part="<?php echo esc_attr( $key ); ?>" data-required="<?php echo 'required' === $p['photo'] ? '1' : '0'; ?>" hidden>
										<div class="aun-sp-proof-row">
											<?php if ( ! empty( $p['ref_image'] ) ) : ?>
												<?php
												// The caption names the part in the lightbox, so a customer who
												// opened it from a long list still knows which photo they're on.
												$example_for = AUN_SP_I18N::current_lang() === 'bn' ? $lbl_bn : $p['label'];
												?>
												<a class="aun-sp-refimg" href="<?php echo esc_url( $p['ref_image'] ); ?>" data-full="<?php echo esc_url( $p['ref_image'] ); ?>" data-caption="<?php echo esc_attr( $example_for ); ?>" title="<?php echo esc_attr( $example_for ); ?>">
													<img src="<?php echo esc_url( $p['ref_image'] ); ?>" alt="<?php echo esc_attr( $example_for ); ?>" loading="lazy">
													<span><?php echo self::t( 'See example', 'উদাহরণ দেখুন' ); ?></span>
												</a>
											<?php endif; ?>
											<span class="aun-sp-proof">
												<?php echo self::t( $p['proof'], $proof_bn ); ?>
												<?php echo 'required' === $p['photo']
													? '<em class="aun-sp-req">' . self::t( 'required', 'আবশ্যক' ) . '</em>'
													: '<em class="aun-sp-opt">' . self::t( 'optional', 'ঐচ্ছিক' ) . '</em>'; ?>
											</span>
										</div>
										<input type="file" name="photo_<?php echo esc_attr( $key ); ?>" accept="image/*">
									</div>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				</fieldset>

				<button type="submit" class="aun-sp-btn aun-sp-submit-btn"><?php echo self::t( 'Submit request', 'অনুরোধ জমা দিন' ); ?></button>
				<?php /* Registering the projector: the number must receive a code first (a
				         mistyped number never gets it). As long as the site's OTP setting. */ ?>
				<div class="aun-sp-otp" hidden>
					<?php /* t() escapes, so the digit count sits OUTSIDE the translated text: inside
					         it, the <span> printed as literal text and the code box never opened. */ ?>
					<p class="aun-sp-otp-to"><?php echo self::t( 'To register the projector to your number, we sent a', 'প্রজেক্টরটি আপনার নম্বরে রেজিস্টার করতে SMS-এ' ); ?> <span data-f="otp-len">4</span><?php echo 'bn' === AUN_SP_I18N::current_lang() ? ' ' : ''; ?><?php echo self::t( '-digit code by SMS to', 'সংখ্যার একটি কোড পাঠিয়েছি এই নম্বরে:' ); ?> <strong data-f="otp-phone"></strong></p>
					<button type="button" class="aun-sp-cancel aun-sp-otp-change"><?php echo self::t( 'Wrong number? Change it', 'নম্বর ভুল? পরিবর্তন করুন' ); ?></button>
					<?php /* One box per digit, as many as the site's OTP length (built by the script,
					         like the AUN Care app's login). The hidden field carries the whole code. */
					$otp_id = wp_unique_id( 'aun-sp-otp-' ); ?>
					<div class="aun-sp-field aun-sp-otp-field">
						<label class="aun-sp-lbl" for="<?php echo esc_attr( $otp_id ); ?>-1"><?php echo self::t( 'Code from the SMS', 'SMS-এর কোড' ); ?></label>
						<div class="aun-sp-otp-boxes" role="group" aria-label="<?php echo self::t( 'Code from the SMS', 'SMS-এর কোড' ); ?>" data-id="<?php echo esc_attr( $otp_id ); ?>" data-digit="<?php echo self::t( 'Digit {i} of {n}', '{n}টির মধ্যে {i} নম্বর সংখ্যা' ); ?>"></div>
						<input type="hidden" name="otp">
					</div>
					<p class="aun-sp-otp-err" role="alert" hidden></p>
					<button type="button" class="aun-sp-btn aun-sp-otp-ok"><?php echo self::t( 'Confirm and send', 'নিশ্চিত করে পাঠান' ); ?></button>
					<button type="button" class="aun-sp-cancel aun-sp-otp-resend" disabled></button>
				</div>
				<p class="aun-sp-msg aun-sp-submit-msg" role="status"></p>
				</div><!-- /.aun-sp-parts-panel -->
			</form>

			<div class="aun-sp-done" hidden>
				<div class="aun-sp-done-check">&#10003;</div>
				<h3 class="aun-sp-h"><?php echo self::t( 'Request received', 'অনুরোধ গৃহীত হয়েছে' ); ?></h3>
				<p><?php echo self::t_ref( 'Your reference number is {ref} — please keep it.', 'আপনার রেফারেন্স নম্বর {ref} — সংরক্ষণ করুন।' ); ?></p>
				<p class="aun-sp-done-reg" hidden><?php echo self::t( 'We have also registered this projector to your phone number. Next time, just enter your phone number.', 'আমরা প্রজেক্টরটি আপনার ফোন নম্বরে রেজিস্টারও করে দিয়েছি। পরের বার শুধু ফোন নম্বর দিলেই হবে।' ); ?></p>
				<p class="aun-sp-hint"><?php echo self::t(
					"We'll verify the details and start sourcing your part. Track it any time with your reference number — parts not in stock usually take 3–4 weeks.",
					'আমরা তথ্য যাচাই করে পার্টস সংগ্রহ শুরু করব। যেকোনো সময় রেফারেন্স নম্বর দিয়ে ট্র্যাক করতে পারবেন। স্টকে না থাকলে সাধারণত ৩–৪ সপ্তাহ লাগে।'
				); ?></p>
				<p><a class="aun-sp-btn aun-sp-track-link" href="<?php echo esc_url( self::tracking_url() ); ?>"><?php echo self::t( 'Track this request', 'এই অনুরোধ ট্র্যাক করুন' ); ?></a></p>
			</div>

		</div>
		<?php
		return ob_get_clean();
	}

	/* -------------------------------------------------------------------- Endpoints */

	/**
	 * A customer's browser saw "Network error — please try again".
	 *
	 * Those failures -- a dropped upload on mobile data, a timeout, the host's
	 * "Checking your browser" page, a server error page -- happen BEFORE WordPress
	 * runs, so nothing was ever logged and "is this normal?" had no answer. The form
	 * now reports what it actually got back, as one line in the PHP error log.
	 *
	 * Log-only, and unauthenticated by necessity (the nonce may be the very thing
	 * that failed), so: rate-limited, every field capped, phone numbers masked.
	 */
	public function ajax_client_error() {
		if ( ! $this->rate_ok( 'clienterr', 6 ) ) {
			wp_send_json_success();
		}
		$step = sanitize_key( $_POST['step'] ?? '' );
		if ( ! in_array( $step, array( 'find', 'submit', 'regphone', 'track', 'reupload', 'revive', 'pay', 'approve' ), true ) ) {
			wp_send_json_success();
		}
		$status = substr( sanitize_text_field( wp_unslash( $_POST['status'] ?? '0' ) ), 0, 24 );
		$detail = html_entity_decode( wp_strip_all_tags( (string) wp_unslash( $_POST['detail'] ?? '' ) ), ENT_QUOTES, 'UTF-8' );
		$detail = trim( preg_replace( '/\s+/u', ' ', $detail ) );
		$detail = function_exists( 'mb_substr' ) ? mb_substr( $detail, 0, 160 ) : substr( $detail, 0, 160 );
		$detail = preg_replace( '/(?:\+?88)?01\d{9}/', '01*********', $detail ); // never log a phone number
		$mb     = round( absint( $_POST['bytes'] ?? 0 ) / 1048576, 1 );
		$ms     = absint( $_POST['ms'] ?? 0 );
		$secs   = $ms ? round( $ms / 1000, 1 ) . 's' : '?';
		$online = ( '0' === (string) ( $_POST['online'] ?? '1' ) ) ? 'phone OFFLINE' : 'phone online';
		$ua     = substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ), 0, 120 );
		error_log( sprintf(
			'AUN SP: customer saw "Network error" at %s — HTTP %s after %s, upload %s MB, %s | got: %s | %s',
			$step, ( '' === $status || '0' === $status ) ? '0 (no response)' : $status, $secs, $mb, $online,
			'' === $detail ? '(nothing)' : $detail, $ua
		) );
		wp_send_json_success();
	}

	public function ajax_find() {
		$this->check_nonce();
		if ( ! $this->rate_ok( 'find', 20 ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_rate_limited' ) ), 429 );
		}

		$search_by = sanitize_text_field( wp_unslash( $_POST['search_by'] ?? 'auto' ) );
		$query     = sanitize_text_field( wp_unslash( $_POST['query'] ?? '' ) );
		if ( $query === '' ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_enter_query' ) ) );
		}

		$r = AUN_SP_Lookup::find_all( $search_by, $query );
		if ( empty( $r['found'] ) ) {
			// Only say "not found" when the ERP actually said so. If it could not be
			// reached, the customer's purchase may well exist -- tell them to retry.
			if ( ! empty( $r['erp_unavailable'] ) ) {
				wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_lookup_down' ) ) );
			}
			wp_send_json_error( array( 'code' => 'not_found', 'message' => AUN_SP_I18N::msg( $this->not_found_message( $r, $query ) ) ) );
		}

		// Privacy: never send the customer's full phone/address to the browser — a
		// masked hint is enough to confirm identity. The full values stay server-side
		// and are used on submit only if the customer doesn't change them.
		$matches = array();
		foreach ( $r['matches'] as $m ) {
			$warranty = $m['warranty'];
			if ( 'dealer' === $m['kind'] ) {
				$warranty['ends'] = ''; // it would give away the date the dealer bought the unit
			}
			$matches[] = array(
				'source'         => $m['source'],
				'kind'           => $m['kind'],
				'order_number'   => $this->pick_key( $m ),
				'model'          => $m['model'],
				'purchase_date'  => $this->pretty_date( $m['purchase_date'] ),
				'warranty'       => $warranty,
				'masked_phone'   => $this->mask_phone( $m['phone'] ),
				'masked_address' => $this->mask_address( $m['address'] ),
				'has_address'    => $this->address_complete( $m['address'] ),
				// Whether the form can register it here. The shop it would use stays here.
				'can_register'   => ! empty( $m['reg']['can'] ),
				'need_model'     => ! empty( $m['reg']['can'] ) && '' === (string) $m['reg']['model'],
				// 0.52.5: the dealer we supplied, as the warranty page and the app show it (named
				// by the Dealers list only; '' = not known yet, then nothing is shown or asked).
				'reg_shop'       => ! empty( $m['reg']['can'] ) && ! empty( $m['reg']['shop_id'] ) ? (string) $m['reg']['shop'] : '',
				// The purchase date's range for registering: not before we supplied the
				// dealer, not after today. From the server, never the (cached) page.
				'reg_min'        => ! empty( $m['reg']['can'] ) ? self::reg_min_date( $m ) : '',
				'reg_max'        => current_time( 'Y-m-d' ),
			);
		}

		// Surface anything this customer already has running, so the form can say
		// "you already have SP-… in progress" BEFORE they file another one. Same data
		// the tracking page already returns for a phone number — no new exposure.
		// When they searched by phone, THAT is the number their requests are under: it may
		// be a newer one than the purchase record holds.
		$by_phone = 'mobile' === ( $r['searched_as'] ?? $search_by );
		$ongoing  = $this->open_requests( aun_sp_normalize_phone( $by_phone ? AUN_SP_Lookup::ascii_digits( $query ) : ( $r['matches'][0]['phone'] ?? '' ) ) );

		wp_send_json_success( array( 'matches' => $matches, 'ongoing' => $ongoing ) );
	}

	/** Which "not found" to show: it should talk about the number they actually typed. */
	private function not_found_message( $r, $query ) {
		$digits = preg_replace( '/\D+/', '', AUN_SP_Lookup::ascii_digits( $query ) );
		switch ( $r['searched_as'] ?? '' ) {
			case 'mobile':
				return 'srv_not_found_phone';
			case 'order':
				return 'srv_not_found_order';
			case 'serial':
				return strlen( $digits ) < 12 ? 'srv_serial_short' : 'srv_not_found_serial';
		}
		return 'srv_not_found';
	}

	/**
	 * What the browser hands back to say which purchase it picked. A dealer's invoice
	 * number is not the customer's to see, so that one travels as a hash.
	 */
	private function pick_key( $m ) {
		return 'dealer' === $m['kind'] ? 'd' . substr( md5( (string) $m['order_number'] ), 0, 12 ) : (string) $m['order_number'];
	}

	/** A request from someone we could not match to a sale: only their word for now. */
	private function manual_sale( $typed ) {
		$typed  = AUN_SP_Lookup::ascii_digits( $typed );
		$serial = preg_replace( '/[^A-Za-z0-9]/', '', $typed );
		return array(
			'source'        => 'manual',
			'kind'          => 'manual',
			'order_number'  => '',
			'serial'        => ( 'serial' === AUN_SP_Lookup::detect( $typed ) && strlen( $serial ) >= AUN_SP_Lookup::SERIAL_MIN ) ? $serial : '',
			'model'         => sanitize_text_field( wp_unslash( $_POST['manual_model'] ?? '' ) ),
			'purchase_date' => '',
			'customer_name' => '',
			'phone'         => '',
			'address'       => '',
			'dealer_name'   => sanitize_text_field( wp_unslash( $_POST['manual_shop'] ?? '' ) ),
			'dealer_date'   => '',
			'warranty'      => AUN_SP_Lookup::unconfirmed(),
		);
	}

	/**
	 * Open (non-terminal) requests for a phone, newest first, as safe display rows.
	 * Used for the "already in progress" notice and the duplicate check on submit.
	 *
	 * @param string $phone      normalised 01XXXXXXXXX
	 * @param array  $only_parts optional part_type filter — non-empty means "return
	 *                           only requests containing at least one of these parts"
	 */
	private function open_requests( $phone, $only_parts = array() ) {
		global $wpdb;
		if ( $phone === '' ) {
			return array();
		}
		$t_req  = AUN_SP_Install::table( 'requests' );
		$t_item = AUN_SP_Install::table( 'request_items' );
		$open   = "overall_status NOT IN ('" . implode( "','", AUN_SP_Requests::TERMINAL_STATES ) . "')";

		// Format-tolerant match: requests filed from the Android app store the phone
		// as 8801XXXXXXXXX, the web form as 01XXXXXXXXX.
		$rows = $wpdb->get_results(
			"SELECT id, ref, overall_status, model, created_at FROM $t_req
			 WHERE " . aun_sp_phone_where( 'phone_current', $phone ) . " AND $open ORDER BY created_at DESC LIMIT 10"
		);
		if ( empty( $rows ) ) {
			return array();
		}

		$lang    = AUN_SP_I18N::req_lang();
		$catalog = self::parts();
		$out     = array();

		foreach ( $rows as $row ) {
			$items = $wpdb->get_results( $wpdb->prepare(
				"SELECT part_type, part_label, qty FROM $t_item WHERE request_id = %d ORDER BY id ASC",
				(int) $row->id
			) );

			$types  = array();
			$labels = array();
			foreach ( (array) $items as $it ) {
				$types[] = $it->part_type;
				$lbl     = $it->part_label;
				if ( 'bn' === $lang && isset( $catalog[ $it->part_type ]['label_bn'] ) && $catalog[ $it->part_type ]['label_bn'] !== '' ) {
					$lbl = $catalog[ $it->part_type ]['label_bn'];
				}
				$labels[] = $lbl . ( (int) $it->qty > 1 ? ' ×' . (int) $it->qty : '' );
			}

			if ( ! empty( $only_parts ) && ! array_intersect( $types, $only_parts ) ) {
				continue; // this open request doesn't overlap what they're asking for now
			}

			$out[] = array(
				'ref'     => $row->ref,
				'status'  => AUN_SP_I18N::ov_label( $row->overall_status, $lang ),
				'key'     => $row->overall_status,
				'parts'   => implode( ', ', $labels ),
				'types'   => $types,
				'created' => $row->created_at ? date_i18n( 'j M Y', strtotime( $row->created_at ) ) : '',
				'url'     => AUN_SP_Messages::track_link( $row->ref ),
			);
		}
		return $out;
	}

	public function ajax_submit() {
		$this->check_nonce();
		if ( ! $this->rate_ok( 'submit', 8 ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_rate_limited' ) ), 429 );
		}

		// Re-verify the purchase server-side — never trust model/warranty from the client.
		// The customer may have several purchases, so match the one they picked.
		$search_by = sanitize_text_field( wp_unslash( $_POST['search_by'] ?? '' ) );
		$query     = sanitize_text_field( wp_unslash( $_POST['query'] ?? '' ) );
		$sel_src   = sanitize_text_field( wp_unslash( $_POST['selected_source'] ?? '' ) );
		$sel_order = sanitize_text_field( wp_unslash( $_POST['selected_order'] ?? '' ) );

		if ( 'manual' === $search_by ) {
			$sale = $this->manual_sale( $query );
			if ( '' === $sale['model'] ) {
				wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_choose_model' ) ) );
			}
		} else {
			$all = AUN_SP_Lookup::find_all( $search_by, $query );
			if ( empty( $all['found'] ) ) {
				wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( ! empty( $all['erp_unavailable'] ) ? 'srv_lookup_down' : 'srv_lookup_again' ) ) );
			}

			$sale = null;
			foreach ( $all['matches'] as $m ) {
				if ( $m['source'] === $sel_src && $this->pick_key( $m ) === (string) $sel_order ) {
					$sale = $m;
					break;
				}
			}
			if ( null === $sale ) {
				// ⚠️ The purchase they picked is not in this answer. If the ERP could not
				// be reached, that is why -- and "falling back to the most recent" would
				// file the request against a DIFFERENT (legacy) purchase, with the wrong
				// model and warranty. Ask them to try again instead.
				if ( ! empty( $all['erp_unavailable'] ) && in_array( $sel_src, array( 'erp', 'dealer' ), true ) ) {
					wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_lookup_down' ) ) );
				}
				$sale = $all['matches'][0]; // fall back to the most recent purchase
			}
		}
		$sale['found'] = true;

		$catalog  = self::parts();
		$selected = array();
		foreach ( (array) ( $_POST['parts'] ?? array() ) as $p ) {
			$p = sanitize_key( $p );
			if ( isset( $catalog[ $p ] ) && ! in_array( $p, $selected, true ) ) {
				$selected[] = $p;
			}
		}
		if ( empty( $selected ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_choose_part' ) ) );
		}

		// Quantities: clamp to 1..max server-side — the browser's min/max is a hint,
		// not a guarantee (a hand-crafted POST could ask for 9999 LCD panels).
		$max_qty = self::max_qty();
		$posted  = (array) ( $_POST['qty'] ?? array() );
		$qty     = array();
		foreach ( $selected as $p ) {
			$n           = isset( $posted[ $p ] ) ? (int) $posted[ $p ] : 1;
			$qty[ $p ]   = max( 1, min( $max_qty, $n ) );
		}

		// Required-photo check.
		foreach ( $selected as $p ) {
			if ( 'required' === $catalog[ $p ]['photo'] && empty( $_FILES[ 'photo_' . $p ]['name'] ) ) {
				wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_photo_required', array( 'part' => $catalog[ $p ]['label'] ) ) ) );
			}
		}

		// Validate every provided photo BEFORE creating the request. Previously an
		// oversized or wrong-type file was silently skipped during upload, so a
		// "photo required" request could be created with no photo at all.
		$allowed_mimes = array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' );
		foreach ( $selected as $p ) {
			$field = 'photo_' . $p;
			if ( empty( $_FILES[ $field ]['name'] ) ) {
				continue;
			}
			$err = isset( $_FILES[ $field ]['error'] ) ? (int) $_FILES[ $field ]['error'] : 0;
			if ( UPLOAD_ERR_OK !== $err || empty( $_FILES[ $field ]['tmp_name'] ) ) {
				wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_photo_failed', array( 'part' => $catalog[ $p ]['label'] ) ) ) );
			}
			if ( (int) $_FILES[ $field ]['size'] > 15 * 1024 * 1024 ) {
				wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_photo_large', array( 'part' => $catalog[ $p ]['label'] ) ) ) );
			}
			$check = wp_check_filetype_and_ext( $_FILES[ $field ]['tmp_name'], $_FILES[ $field ]['name'], $allowed_mimes );
			if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
				wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_photo_type', array( 'part' => $catalog[ $p ]['label'] ) ) ) );
			}
		}

		// Smart fill: take whatever the customer typed, and fall back to the on-file
		// value (kept server-side) for any field they left blank — so changing just the
		// address keeps their existing phone, and vice versa.
		$phone_input = trim( AUN_SP_Lookup::ascii_digits( wp_unslash( $_POST['current_phone'] ?? '' ) ) );
		$phone       = aun_sp_normalize_phone( $phone_input );
		// A typed phone must be a real BD mobile — otherwise the confirmation SMS and
		// every status update silently go nowhere. Blank = keep the on-file number.
		if ( $phone_input !== '' && ! preg_match( '/^01[3-9]\d{8}$/', $phone ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_bad_phone' ) ) );
		}
		$address = sanitize_textarea_field( wp_unslash( $_POST['current_address'] ?? '' ) );
		if ( $phone === '' ) {
			$phone = aun_sp_normalize_phone( $sale['phone'] );
		}
		if ( $address === '' ) {
			$address = (string) $sale['address'];
		}
		if ( $phone === '' || $address === '' ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_need_contact' ) ) );
		}
		// A dealer's unit or a request without a box: we hold nothing about this person,
		// so the name on the request is the one they give us. Never the dealer's.
		if ( in_array( $sale['kind'], array( 'dealer', 'manual' ), true ) ) {
			$sale['customer_name'] = sanitize_text_field( wp_unslash( $_POST['current_name'] ?? '' ) );
			if ( '' === $sale['customer_name'] ) {
				wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_need_name' ) ) );
			}
		}
		// Checked before anything is saved, so a wrong date or a bad file is fixed on the
		// form instead of losing the registration.
		$register = $this->registration_input( $sale );

		// ── Duplicate guard ────────────────────────────────────────────────────────
		// Everything else is valid, so this is the last gate: if the same phone already
		// has an OPEN request containing one of these parts, don't create a second one
		// silently. Answer with the offending request(s) and let the browser ask the
		// customer to confirm. The check is server-side and authoritative — a client
		// that skips the dialog still can't create the duplicate without the flag.
		$confirmed = ! empty( $_POST['confirm_duplicate'] );
		$dupes     = $this->open_requests( $phone, $selected );
		if ( $dupes && ! $confirmed ) {
			wp_send_json_error( array(
				'code'       => 'duplicate',
				'duplicates' => $dupes,
				'message'    => AUN_SP_I18N::msg( 'srv_dup_short' ),
			) );
		}

		// The projector is about to be registered to this number, so the visitor must hold
		// it (one SMS code, asked by the form before it sends). A typo used to make a
		// stranger the owner -- every warranty SMS, and any transfer, went to them.
		if ( $register && function_exists( 'slb_phone_verified' )
			&& ! slb_phone_verified( $phone, sanitize_text_field( wp_unslash( $_POST['vtoken'] ?? '' ) ) ) ) {
			wp_send_json_error( array( 'code' => 'otp_needed', 'message' => slb_phone_gate_message( 'otp_needed' ) ) );
		}

		$request_id = $this->create_request( $sale, $phone, $address, $selected, $qty );
		if ( ! $request_id ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_save_error' ) ) );
		}

		// Leave a trail when the customer knowingly filed a second request for a part
		// they already have open — the admin sees this in Activity next to the
		// "same phone" banner, and knows it was a deliberate choice, not a mis-click.
		if ( $dupes ) {
			$refs = array();
			foreach ( $dupes as $d ) {
				$refs[] = $d['ref'];
			}
			$this->log( $request_id, 'duplicate_confirmed', 'Customer was warned this overlaps ' . implode( ', ', $refs ) . ' and chose to submit anyway' );
		}

		// A guided part whose number the customer couldn't find: they sent a photo of
		// the old part instead. Recorded in Activity so staff don't reject the photo as
		// "wrong part" -- it is the fallback the form offered.
		$alts = (array) ( $_POST['alt'] ?? array() );
		foreach ( $selected as $p ) {
			if ( ! empty( $alts[ $p ] ) && '1' === (string) $alts[ $p ] && '' !== $catalog[ $p ]['alt_en'] && ! empty( $_FILES[ 'photo_' . $p ]['name'] ) ) {
				$this->log( $request_id, 'photo_alt', $catalog[ $p ]['label'] . ': the customer could not find the number, so the photo is of their OLD ' . strtolower( $catalog[ $p ]['label'] ) . ' (not the number)' );
			}
		}

		$this->handle_uploads( $request_id, $selected );
		AUN_SP_Image::queue( $request_id );

		$ref = $this->ref_for( $request_id );
		$reg = $register ? $this->register_unit( $request_id, $ref, $sale, $register, $phone ) : null;
		if ( null === $reg && 'dealer' === $sale['kind'] && ! empty( $sale['reg']['can'] ) ) {
			$reg = array( 'ok' => false, 'message' => 'not registered: the customer has no memo' );
		}
		$this->notify_admin( $request_id, $ref, $sale, $phone, $selected, $qty, $dupes, $reg );

		// Confirmation SMS to the customer with their reference + permanent link, so
		// they never lose it (and can also track by phone if they do).
		if ( AUN_SP_SMS::is_configured() && $phone !== '' ) {
			$msg = AUN_SP_Messages::fill(
				AUN_SP_Messages::sms( AUN_SP_Messages::OPT_SMS_RECEIVED ),
				array( 'ref' => $ref, 'track' => AUN_SP_Messages::track_link( $ref ) )
			);
			AUN_SP_SMS::send_tracked( $request_id, $phone, $msg, 'confirmation' );
		}

		wp_send_json_success( array( 'ref' => $ref, 'registered' => ! empty( $reg['ok'] ) ) );
	}

	/**
	 * The registration half of a dealer-unit request: null when there is none to make
	 * (not a dealer unit, already on record, or the customer has no memo). Anything
	 * wrong with what they entered is answered here, before the request is saved.
	 */
	private function registration_input( $sale ) {
		if ( 'dealer' !== $sale['kind'] || empty( $sale['reg']['can'] ) || ! empty( $_POST['reg_skip'] ) ) {
			return null;
		}

		$date = sanitize_text_field( wp_unslash( $_POST['reg_date'] ?? '' ) );
		$ok   = preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $d ) && checkdate( (int) $d[2], (int) $d[3], (int) $d[1] )
			&& $date >= '2015-01-01' && $date <= current_time( 'Y-m-d' );
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_reg_date' ) ) );
		}
		// Not before we supplied the dealer: the same rule as the warranty page and the app.
		$min = self::reg_min_date( $sale );
		if ( $date < $min ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_reg_date_min', array( 'date' => date_i18n( 'j F Y', strtotime( $min . ' 12:00:00' ) ) ) ) ) );
		}

		$model = (string) $sale['reg']['model'];
		if ( '' === $model ) {
			$model = sanitize_text_field( wp_unslash( $_POST['reg_model'] ?? '' ) );
			if ( ! in_array( $model, AUN_SP_Lookup::model_names(), true ) ) {
				wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_choose_model' ) ) );
			}
		}

		$f = $_FILES['reg_memo'] ?? array();
		if ( empty( $f['name'] ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_reg_memo' ) ) );
		}
		if ( UPLOAD_ERR_OK !== (int) ( $f['error'] ?? UPLOAD_ERR_NO_FILE ) || empty( $f['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_reg_memo_failed' ) ) );
		}
		if ( (int) $f['size'] > 15 * 1024 * 1024 ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_reg_memo_large' ) ) );
		}
		$check = wp_check_filetype_and_ext( $f['tmp_name'], $f['name'], self::memo_mimes() );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_reg_memo_type' ) ) );
		}
		return array( 'date' => $date, 'model' => $model, 'file' => $f );
	}

	/** The earliest purchase date a dealer's unit can have: the day we supplied the dealer. */
	private static function reg_min_date( $sale ) {
		$d = substr( (string) ( $sale['dealer_date'] ?? '' ), 0, 10 );
		return ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && $d > '2015-01-01' ) ? $d : '2015-01-01';
	}

	private static function memo_mimes() {
		return array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );
	}

	/**
	 * Register a dealer's unit to the customer through the app's own registration code:
	 * the same checks (shop, model, a purchase date long after the dealer's) and the
	 * same SMS as registering in the app or on the warranty page. If it cannot be made
	 * the request still stands, and the admin is told why.
	 *
	 * @return array { ok:bool, id?:int, status?:string, message?:string }
	 */
	private function register_unit( $request_id, $ref, $sale, $in, $phone ) {
		global $wpdb;
		$t_req = AUN_SP_Install::table( 'requests' );

		$url = $this->store_memo( $in['file'] );
		if ( is_wp_error( $url ) ) {
			$this->log( $request_id, 'registration_failed', 'Warranty registration not made: the memo photo could not be saved (' . $url->get_error_message() . ')' );
			return array( 'ok' => false, 'message' => 'the memo photo could not be saved' );
		}
		$wpdb->update( $t_req, array( 'memo_url' => $url ), array( 'id' => (int) $request_id ) );

		$res = AUN_App_Warranty::register_device( array(
			'user_id'        => 0,
			'customer_name'  => (string) $sale['customer_name'],
			'phone'          => $phone,
			'account_phone'  => '',
			'email'          => '',
			'serial'         => (string) $sale['serial'],
			'model'          => $in['model'],
			'distributor_id' => (int) $sale['reg']['shop_id'],
			'dealer_name'    => (string) $sale['reg']['shop'],
			'purchase_date'  => $in['date'],
			// The form asks for no memo number: staff read it off the photo.
			'invoice_no'     => 'See memo photo',
			'invoice_file'   => $url,
		) );
		if ( empty( $res['ok'] ) ) {
			$why = (string) ( $res['message'] ?? 'unknown reason' );
			$this->log( $request_id, 'registration_failed', 'Warranty registration not made: ' . $why );
			return array( 'ok' => false, 'message' => $why );
		}

		$t   = AUN_App_Warranty::t_regs();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, status, notes FROM $t WHERE serial = %s", AUN_App_Warranty::sanitize_serial( $sale['serial'] ) ) );
		if ( ! $row ) {
			return array( 'ok' => false, 'message' => 'the registration was not found after saving' );
		}
		// The app's code labels the row as the app's own; say where it really came from.
		$ours  = 'Registered on the website with spare-parts request ' . $ref
			. ( function_exists( 'slb_phone_otp_available' ) && slb_phone_otp_available() ? ' · number confirmed by SMS code' : '' );
		$label = ( defined( 'AUN_App_Warranty::APP_NOTE' ) ? AUN_App_Warranty::APP_NOTE : 'Registered via Android app' ) . ' (user #0)';
		$notes = false !== strpos( (string) $row->notes, $label ) ? str_replace( $label, $ours, (string) $row->notes ) : $ours . ' | ' . $row->notes;
		$wpdb->update( $t, array( 'notes' => $notes ), array( 'id' => (int) $row->id ) );

		// From here on the request follows the registration (AUN_SP_Lookup::request_warranty).
		$w = 'approved' === $row->status ? AUN_SP_Lookup::warranty( $in['date'], (string) $sale['serial'] ) : AUN_SP_Lookup::unconfirmed();
		$wpdb->update( $t_req, array(
			'reg_id'         => (int) $row->id,
			'model'          => $in['model'],
			'purchase_date'  => $in['date'],
			'warranty_in'    => ! empty( $w['in_warranty'] ) ? 1 : 0,
			'warranty_check' => ! empty( $w['check'] ) ? 1 : 0,
		), array( 'id' => (int) $request_id ) );
		$this->log( $request_id, 'registered', 'Warranty registration #' . (int) $row->id . ' made with this request (' . $row->status . ')' );

		return array( 'ok' => true, 'id' => (int) $row->id, 'status' => (string) $row->status );
	}

	/** The memo goes where the app and the warranty page keep theirs. */
	private function store_memo( $file ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$sub = function ( $dirs ) {
			$s              = '/warranty-invoices/' . gmdate( 'Y/m' );
			$dirs['path']   = $dirs['basedir'] . $s;
			$dirs['url']    = $dirs['baseurl'] . $s;
			$dirs['subdir'] = $s;
			return $dirs;
		};
		// A name nobody can guess: the memo carries the customer's name and number.
		$ext          = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		$file['name'] = 'invoice-' . wp_generate_password( 20, false, false ) . ( '' !== $ext ? '.' . $ext : '' );
		add_filter( 'upload_dir', $sub );
		$r = wp_handle_sideload( $file, array( 'test_form' => false, 'mimes' => self::memo_mimes() ) );
		remove_filter( 'upload_dir', $sub );
		return isset( $r['error'] ) || empty( $r['url'] ) ? new WP_Error( 'memo', (string) ( $r['error'] ?? 'no file' ) ) : $r['url'];
	}

	/* --------------------------------------------------------------------- Internals */

	private function create_request( $sale, $phone, $address, $selected, $qty = array() ) {
		global $wpdb;
		$t_req  = AUN_SP_Install::table( 'requests' );
		$t_item = AUN_SP_Install::table( 'request_items' );
		$now    = current_time( 'mysql' );
		$w      = $sale['warranty'];

		// Keep the purchase-record contact details alongside the delivery ones, so the
		// admin can SEE when the customer supplied a different phone/address.
		$phone_onfile   = aun_sp_normalize_phone( (string) $sale['phone'] );
		$address_onfile = trim( (string) $sale['address'] );

		$ok = $wpdb->insert( $t_req, array(
			'ref'             => '',
			'source_type'     => $sale['source'],
			'source_order'    => $sale['order_number'],
			'model'           => $sale['model'],
			'purchase_date'   => ( $sale['purchase_date'] && $sale['purchase_date'] !== '0000-00-00' ) ? $sale['purchase_date'] : null,
			'warranty_in'     => ! empty( $w['in_warranty'] ) ? 1 : 0,
			'warranty_check'  => ! empty( $w['check'] ) ? 1 : 0,
			'serial'          => (string) ( $sale['serial'] ?? '' ),
			'dealer_name'     => (string) ( $sale['dealer_name'] ?? '' ),
			'dealer_date'     => ! empty( $sale['dealer_date'] ) ? $sale['dealer_date'] : null,
			'customer_name'   => $sale['customer_name'],
			'phone_current'   => $phone,
			'address_current' => $address,
			'phone_onfile'    => $phone_onfile,
			'address_onfile'  => $address_onfile,
			'channel'         => 'web',
			'overall_status'  => 'submitted',
			'created_at'      => $now,
			'updated_at'      => $now,
		) );
		if ( ! $ok ) {
			return 0;
		}
		$request_id = (int) $wpdb->insert_id;

		// Flag any contact change in the activity log (compared server-side — the
		// client's "changed" checkbox is never trusted).
		$changed = array();
		if ( $phone_onfile !== '' && $phone !== $phone_onfile ) {
			$changed[] = 'phone (on file: ' . $phone_onfile . ')';
		}
		if ( $address_onfile !== '' && trim( $address ) !== $address_onfile ) {
			$changed[] = 'delivery address';
		}
		if ( $changed ) {
			$this->log( $request_id, 'contact_changed', 'Customer supplied a different ' . implode( ' and ', $changed ) . ' than the purchase record' );
		}

		$ref = $this->generate_ref();
		$wpdb->update( $t_req, array( 'ref' => $ref ), array( 'id' => $request_id ) );

		$catalog = self::parts();
		foreach ( $selected as $p ) {
			$wpdb->insert( $t_item, array(
				'request_id'  => $request_id,
				'part_type'   => $p,
				'part_label'  => $catalog[ $p ]['label'],
				'qty'         => isset( $qty[ $p ] ) ? max( 1, (int) $qty[ $p ] ) : 1,
				'line_status' => 'pending',
				'created_at'  => $now,
				'updated_at'  => $now,
			) );
		}

		$this->log( $request_id, 'created', 'Request submitted via web form' );
		return $request_id;
	}

	/** Save each part's proof photo into uploads/aun-spare-parts/. */
	private function handle_uploads( $request_id, $selected ) {
		global $wpdb;
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$t_attach    = AUN_SP_Install::table( 'attachments' );
		$t_item      = AUN_SP_Install::table( 'request_items' );
		$allowed     = array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' );
		$dir_filter  = function ( $dirs ) {
			$dirs['subdir'] = '/aun-spare-parts' . $dirs['subdir'];
			$dirs['path']   = $dirs['basedir'] . $dirs['subdir'];
			$dirs['url']    = $dirs['baseurl'] . $dirs['subdir'];
			return $dirs;
		};

		foreach ( $selected as $p ) {
			$field = 'photo_' . $p;
			if ( empty( $_FILES[ $field ]['name'] ) ) {
				continue;
			}
			if ( (int) $_FILES[ $field ]['size'] > 15 * 1024 * 1024 ) {
				continue; // skip absurdly large files; the form also limits client-side
			}

			add_filter( 'upload_dir', $dir_filter );
			$moved = wp_handle_upload( $_FILES[ $field ], array( 'test_form' => false, 'mimes' => $allowed ) );
			remove_filter( 'upload_dir', $dir_filter );

			if ( empty( $moved['url'] ) || ! empty( $moved['error'] ) ) {
				continue;
			}

			$item_id = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM $t_item WHERE request_id = %d AND part_type = %s LIMIT 1",
				$request_id, $p
			) );

			$wpdb->insert( $t_attach, array(
				'request_id'   => $request_id,
				'item_id'      => $item_id,
				'kind'         => $p,
				'file_url'     => esc_url_raw( $moved['url'] ),
				'bytes_before' => isset( $moved['file'] ) && is_file( $moved['file'] ) ? (int) filesize( $moved['file'] ) : 0,
				'created_at'   => current_time( 'mysql' ),
			) );
		}
	}

	private function notify_admin( $request_id, $ref, $sale, $phone, $selected, $qty = array(), $dupes = array(), $reg = null ) {
		$to = get_option( 'aun_sp_alert_email', get_option( 'admin_email' ) );
		if ( ! is_email( $to ) ) {
			return;
		}
		$catalog = self::parts();
		$labels  = array();
		foreach ( $selected as $p ) {
			$n        = isset( $qty[ $p ] ) ? (int) $qty[ $p ] : 1;
			$labels[] = $catalog[ $p ]['label'] . ( $n > 1 ? ' ×' . $n : '' );
		}
		$w_label = ! empty( $sale['warranty']['check'] ) ? 'warranty TO BE CONFIRMED' : ( ! empty( $sale['warranty']['in_warranty'] ) ? 'IN warranty' : 'OUT of warranty' );

		$lines   = array();
		$lines[] = 'New spare-parts request: ' . $ref;
		$lines[] = '';
		$lines[] = 'Customer : ' . $sale['customer_name'];
		$lines[] = 'Phone    : ' . $phone;
		$lines[] = 'Model    : ' . $sale['model'];
		$lines[] = 'Purchase : ' . ( '' !== (string) $sale['purchase_date'] ? $sale['purchase_date'] : 'not known' ) . ' (' . $w_label . ')';
		$lines[] = 'Parts    : ' . implode( ', ', $labels );
		$lines[] = 'Source   : ' . strtoupper( $sale['source'] );
		if ( ! empty( $sale['serial'] ) ) {
			$lines[] = 'Serial   : ' . $sale['serial'];
		}
		if ( ! empty( $sale['dealer_name'] ) ) {
			$lines[] = 'Dealer   : ' . $sale['dealer_name'] . ( ! empty( $sale['dealer_date'] ) ? ' (sold to them ' . $sale['dealer_date'] . ')' : '' );
		}
		if ( ! empty( $reg['ok'] ) ) {
			$lines[] = 'Warranty : registered with this request (registration #' . (int) $reg['id'] . ', ' . $reg['status'] . ')';
		} elseif ( null !== $reg ) {
			$lines[] = 'Warranty : ' . ( 0 === strpos( (string) $reg['message'], 'not registered' ) ? $reg['message'] : 'registration not made: ' . $reg['message'] );
		}
		if ( 'manual' === $sale['kind'] ) {
			$lines[] = '';
			$lines[] = '!! NOT MATCHED TO A SALE — check the purchase before you quote.';
		}
		if ( $dupes ) {
			$refs = array();
			foreach ( $dupes as $d ) {
				$refs[] = $d['ref'] . ' (' . $d['status'] . ')';
			}
			$lines[] = '';
			$lines[] = '!! POSSIBLE DUPLICATE — the customer was warned and continued.';
			$lines[] = '   Overlaps: ' . implode( ', ', $refs );
		}
		$lines[] = '';
		$lines[] = 'Open it: ' . admin_url( 'admin.php?page=aun-sp&request=' . (int) $request_id );

		$subject = ( $dupes ? '[possible duplicate] ' : '' ) . 'New parts request ' . $ref . ' — ' . implode( ', ', $labels );
		wp_mail( $to, $subject, implode( "\n", $lines ) );
	}

	private function log( $request_id, $type, $message ) {
		global $wpdb;
		$wpdb->insert( AUN_SP_Install::table( 'events' ), array(
			'request_id' => $request_id,
			'type'       => $type,
			'message'    => $message,
			'by_user'    => 'customer',
			'created_at' => current_time( 'mysql' ),
		) );
	}

	/** A request's reference, read from storage. */
	private function ref_for( $id ) {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT ref FROM " . AUN_SP_Install::table( 'requests' ) . " WHERE id = %d", (int) $id ) );
	}

	/**
	 * A random, hard-to-guess reference: SP-YYYY-XXXXXX (6 chars from an unambiguous
	 * alphabet, no 0/O/1/I/L). Sequential numbers would let anyone enumerate other
	 * people's requests on the tracking page, so we avoid them. Retries on the (tiny)
	 * chance of a collision against the UNIQUE ref column.
	 */
	private function generate_ref() {
		global $wpdb;
		$t     = AUN_SP_Install::table( 'requests' );
		$alpha = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
		$year  = current_time( 'Y' );
		$len   = strlen( $alpha );
		for ( $tries = 0; $tries < 12; $tries++ ) {
			$code = '';
			for ( $i = 0; $i < 6; $i++ ) {
				$code .= $alpha[ random_int( 0, $len - 1 ) ];
			}
			$ref = 'SP-' . $year . '-' . $code;
			if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE ref = %s", $ref ) ) ) {
				return $ref;
			}
		}
		return 'SP-' . $year . '-' . strtoupper( substr( md5( uniqid( '', true ) ), 0, 6 ) );
	}

	private function pretty_date( $ymd ) {
		$ymd = trim( (string) $ymd );
		$ts  = $ymd ? strtotime( $ymd ) : false;
		return $ts ? date_i18n( 'j M Y', $ts ) : $ymd;
	}

	/** 01711561441 -> 017****1441 (keep first 3 + last 4). */
	private function mask_phone( $p ) {
		$p   = preg_replace( '/\D+/', '', (string) $p );
		$len = strlen( $p );
		if ( $len >= 7 ) {
			return substr( $p, 0, 3 ) . str_repeat( '*', $len - 7 ) . substr( $p, -4 );
		}
		return $p !== '' ? str_repeat( '*', $len ) : '';
	}

	/** Show only the area + city, hiding house/road specifics. */
	private function mask_address( $a ) {
		$a = trim( (string) $a );
		if ( $a === '' ) {
			return '';
		}
		$parts = array_values( array_filter( array_map( 'trim', explode( ',', $a ) ), 'strlen' ) );
		$n     = count( $parts );
		if ( $n <= 2 ) {
			return $a;
		}
		return '…, ' . $parts[ $n - 2 ] . ', ' . $parts[ $n - 1 ];
	}

	/**
	 * Is the on-file address complete enough to ship to? We treat anything with
	 * fewer than three parts (e.g. just "City, Country") as incomplete, so the form
	 * opens the editable fields and asks the customer for a full delivery address.
	 */
	private function address_complete( $a ) {
		$parts = array_filter( array_map( 'trim', explode( ',', (string) $a ) ), 'strlen' );
		return count( $parts ) >= 3;
	}

	private function check_nonce() {
		if ( ! wp_verify_nonce( $_POST['_nonce'] ?? '', 'aun_sp_public' ) ) {
			// code:bad_nonce tells the JS to fetch a fresh nonce and retry (see ajax_nonce).
			wp_send_json_error( array( 'message' => AUN_SP_I18N::msg( 'srv_session' ), 'code' => 'bad_nonce' ), 403 );
		}
	}

	/**
	 * Fixed-bucket rate limit per visitor IP — see aun_sp_client_ip() for how the
	 * IP is decided, and why the Cloudflare header is only believed when the
	 * request really came through Cloudflare.
	 */
	private function rate_ok( $action, $max ) {
		$ip     = aun_sp_client_ip();
		$bucket = floor( time() / 60 );
		$key    = 'aun_sp_rl_' . $action . '_' . md5( $ip . '_' . $bucket );
		$count  = (int) get_transient( $key );
		if ( $count >= $max ) {
			return false;
		}
		set_transient( $key, $count + 1, 65 );
		return true;
	}
}

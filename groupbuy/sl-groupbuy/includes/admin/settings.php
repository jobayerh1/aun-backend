<?php
/**
 * Group Buy → Settings. Credentials are entered here by the owner.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_menu_page( 'Group Buy', 'Group Buy', 'manage_woocommerce', 'slgb', 'slgb_dashboard_page', 'dashicons-groups', 56 );
	add_submenu_page( 'slgb', 'Group Buy — Dashboard', 'Dashboard', 'manage_woocommerce', 'slgb', 'slgb_dashboard_page' );
	add_submenu_page( 'slgb', 'New deal', 'Add a deal', 'manage_woocommerce', 'post-new.php?post_type=product&slgb_new=1' );
	add_submenu_page( 'slgb', 'Group Buy — Settings', 'Settings', 'manage_woocommerce', 'slgb-settings', 'slgb_settings_page' );
} );

/** New products from "Add a deal" start with the Group deal box ticked. */
add_action( 'admin_footer-post-new.php', function () {
	if ( isset( $_GET['slgb_new'] ) ) { // phpcs:ignore
		echo '<script>jQuery(function($){$("#_slgb_is_deal").prop("checked",true).trigger("change");$(".slgb_options a").trigger("click");});</script>';
	}
} );

function slgb_settings_fields() {
	return array(
		'Payments — SSLCommerz (normally leave empty)' => array(
			array( 'ssl_store_id', 'Store ID', 'text', null, 'Leave these empty: Group Buy uses the store ID, password and Test mode you entered in WooCommerce → Settings → Payments → SSLCommerz. Fill them only to take group-buy payments into a different SSLCommerz store.' ),
			array( 'ssl_store_pass', 'Store password', 'password' ),
			array( 'ssl_mode', 'Mode for this store', 'select', array( 'sandbox' => 'Sandbox (testing, no real money)', 'live' => 'Live' ) ),
		),
		'SMS — sms.net.bd (Alpha SMS)' => array(
			array( 'sms_key', 'API key', 'password', null, 'Leave empty to use the key saved in the Alpha SMS plugin.' ),
			array( 'sms_sender', 'Sender ID (optional)', 'text' ),
		),
		'Pathao courier (only if the Pathao plugin is not installed)' => array(
			array( 'pathao_env', 'Environment', 'select', array( 'live' => 'Live', 'staging' => 'Sandbox' ) ),
			array( 'pathao_id', 'Client ID', 'text' ),
			array( 'pathao_secret', 'Client secret', 'password' ),
			array( 'pathao_user', 'Merchant email', 'text' ),
			array( 'pathao_pass', 'Merchant password', 'password' ),
		),
		'Deal defaults' => array(
			array( 'deposit_pct', 'Deposit %', 'number', null, 'Each deal can override it. ⚠ Bangladesh rules: 10% max for goods not in stock, unless your payments are held in escrow until delivery.' ),
			array( 'balance_days', 'Days to pay the balance', 'number' ),
			array( 'fee_dhaka', 'Delivery inside Dhaka (৳)', 'number' ),
			array( 'fee_out', 'Delivery outside Dhaka (৳)', 'number' ),
			array( 'pickup', 'Free office pickup', 'checkbox' ),
			array( 'pickup_addr', 'Pickup address', 'text' ),
			array( 'eta', 'Default delivery estimate (days)', 'text' ),
			array( 'forfeit', 'Balance not paid in time', 'select', array( 'refund' => 'Release the place and refund the deposit', 'keep' => 'Release the place and keep the deposit' ) ),
			array( 'unpaid_minutes', 'Cancel unfinished payments after (minutes)', 'number' ),
			array( 'show_names', 'Show first names in "joined recently"', 'checkbox' ),
			array( 'stats_min', 'Show the numbers strip once this many have joined', 'number' ),
			array( 'policy_date', 'Policies last updated (YYYY-MM-DD)', 'text' ),
		),
		'Contact' => array(
			array( 'phone', 'Phone', 'text' ),
			array( 'whatsapp', 'WhatsApp number', 'text', null, 'e.g. 01XXXXXXXXX. Shown only as a "WhatsApp us" button — the number itself is never printed on the site.' ),
			array( 'email', 'Support email', 'text', null, 'Shown only as an "Email us" button; the address is not in the page source, so spam bots cannot collect it.' ),
			array( 'facebook', 'Facebook page link', 'text' ),
			array( 'pay_img', 'Payment methods image', 'text', null, 'The "Pay with" banner image from SSLCommerz (upload it to Media and paste its link). Shown in the footer.' ),
		),
	);
}

/** "Send a test SMS" on the settings page. */
add_action( 'admin_init', function () {
	if ( ! isset( $_POST['slgb_test_sms_nonce'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	check_admin_referer( 'slgb_test_sms', 'slgb_test_sms_nonce' );
	$phone = isset( $_POST['slgb_test_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['slgb_test_phone'] ) ) : '';
	$key   = isset( $_POST['slgb_test_key'] ) ? sanitize_key( $_POST['slgb_test_key'] ) : 'joined_dep';
	$lang  = ! empty( $_POST['slgb_test_bn'] ) ? 'bn' : 'en';
	$ex    = slgb_sms_example_vars( $lang );
	$ok    = slgb_sms_send( $phone, slgb_sms_text( $key, $ex, slgb_sms_lang( $key, $lang ) ) );
	wp_safe_redirect( add_query_arg( 'smstest', $ok ? 'ok' : 'fail', admin_url( 'admin.php?page=slgb-settings#slgb-sms' ) ) );
	exit;
} );

add_action( 'admin_init', function () {
	if ( ! isset( $_POST['slgb_settings_nonce'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	check_admin_referer( 'slgb_settings', 'slgb_settings_nonce' );
	$in  = wp_unslash( $_POST ); // phpcs:ignore
	$cur = (array) get_option( 'slgb_settings', array() );
	foreach ( slgb_settings_fields() as $fields ) {
		foreach ( $fields as $f ) {
			$k = $f[0];
			if ( 'checkbox' === $f[2] ) {
				$cur[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
			} elseif ( 'number' === $f[2] ) {
				$cur[ $k ] = isset( $in[ $k ] ) ? absint( $in[ $k ] ) : 0;
			} elseif ( 'password' === $f[2] ) {
				if ( isset( $in[ $k ] ) && '' !== $in[ $k ] && '********' !== $in[ $k ] ) {
					$cur[ $k ] = trim( sanitize_text_field( $in[ $k ] ) );
				} elseif ( ! empty( $in[ $k . '_clear' ] ) ) {
					$cur[ $k ] = '';
				}
			} else {
				$cur[ $k ] = isset( $in[ $k ] ) ? trim( sanitize_text_field( $in[ $k ] ) ) : '';
			}
		}
	}
	$cur['deposit_pct'] = max( 1, min( 100, (int) $cur['deposit_pct'] ) );
	$banners            = array();
	for ( $i = 0; $i < 3; $i++ ) {
		$b = isset( $in['ban'][ $i ] ) ? (array) $in['ban'][ $i ] : array();
		$row = array( 'on' => empty( $b['on'] ) ? '0' : '1' );
		foreach ( array( 'k_en', 'k_bn', 't_en', 't_bn', 'p_en', 'p_bn', 'b_en', 'b_bn' ) as $f ) {
			$row[ $f ] = isset( $b[ $f ] ) ? sanitize_text_field( $b[ $f ] ) : '';
		}
		$row['img']  = isset( $b['img'] ) ? esc_url_raw( $b['img'] ) : '';
		$row['link'] = isset( $b['link'] ) ? esc_url_raw( $b['link'] ) : '';
		$banners[]   = $row;
	}
	$cur['banners'] = $banners;
	$sms            = array();
	foreach ( slgb_sms_templates() as $k => $t ) {
		$en        = isset( $in['sms'][ $k ]['en'] ) ? trim( sanitize_textarea_field( $in['sms'][ $k ]['en'] ) ) : '';
		$bn        = isset( $in['sms'][ $k ]['bn'] ) ? trim( sanitize_textarea_field( $in['sms'][ $k ]['bn'] ) ) : '';
		$sms[ $k ] = array( 'en' => $en === $t[1] ? '' : $en, 'bn' => $bn ); // unchanged = follow future default wording
	}
	$cur['sms'] = $sms;
	update_option( 'slgb_settings', $cur, false );
	slgb_purge();
	if ( function_exists( 'litespeed_purge_all' ) ) {
		do_action( 'litespeed_purge_all' );
	}
	wp_safe_redirect( add_query_arg( 'saved', 1, admin_url( 'admin.php?page=slgb-settings' ) ) );
	exit;
} );

function slgb_settings_page() {
	$o = slgb_opt();
	echo '<div class="wrap slgb-wrap"><h1>Group Buy — Settings</h1>';
	if ( isset( $_GET['saved'] ) ) { // phpcs:ignore
		echo '<div class="notice notice-success"><p>Saved. Page caches were cleared.</p></div>';
	}
	if ( isset( $_GET['smstest'] ) ) { // phpcs:ignore
		echo 'ok' === $_GET['smstest'] // phpcs:ignore
			? '<div class="notice notice-success"><p>Test SMS sent. If it does not arrive within a minute, check the balance and sender ID in Alpha SMS.</p></div>'
			: '<div class="notice notice-error"><p>The test SMS could not be sent. Check the phone number and the API key (WooCommerce → Status → Logs → sl-groupbuy shows the reply from sms.net.bd).</p></div>';
	}
	echo '<form method="post">';
	wp_nonce_field( 'slgb_settings', 'slgb_settings_nonce' );
	foreach ( slgb_settings_fields() as $title => $fields ) {
		echo '<h2>' . esc_html( $title ) . '</h2><table class="form-table" role="presentation">';
		foreach ( $fields as $f ) {
			$k   = $f[0];
			$val = isset( $o[ $k ] ) ? $o[ $k ] : '';
			echo '<tr><th scope="row"><label for="slgb-' . esc_attr( $k ) . '">' . esc_html( $f[1] ) . '</label></th><td>';
			if ( 'select' === $f[2] ) {
				echo '<select id="slgb-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '">';
				foreach ( $f[3] as $v => $l ) {
					echo '<option value="' . esc_attr( $v ) . '"' . selected( (string) $val, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
				}
				echo '</select>';
			} elseif ( 'checkbox' === $f[2] ) {
				echo '<input type="checkbox" id="slgb-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="1"' . checked( ! empty( $val ), true, false ) . '>';
			} elseif ( 'password' === $f[2] ) {
				echo '<input type="password" class="regular-text" id="slgb-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . ( $val ? '********' : '' ) . '" autocomplete="new-password">' . ( $val ? ' <label><input type="checkbox" name="' . esc_attr( $k ) . '_clear" value="1"> clear</label>' : '' );
			} else {
				echo '<input type="' . ( 'number' === $f[2] ? 'number' : 'text' ) . '" class="regular-text" id="slgb-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( $val ) . '">';
			}
			if ( ! empty( $f[4] ) ) {
				echo '<p class="description">' . esc_html( $f[4] ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
	}

	slgb_sms_editor( $o );

	// Banners
	$names = array( 'Slide 1 (gold — your main campaign)', 'Slide 2 (requests)', 'Slide 3 (refund promise)' );
	echo '<h2>Homepage banners</h2><p class="description">Leave a field empty to keep the built-in text. Images: a transparent PNG or a photo about 600×600 looks best.</p>';
	$ban = (array) $o['banners'];
	for ( $i = 0; $i < 3; $i++ ) {
		$b = isset( $ban[ $i ] ) ? (array) $ban[ $i ] : array();
		$g = function ( $f ) use ( $b ) {
			return isset( $b[ $f ] ) ? $b[ $f ] : '';
		};
		echo '<fieldset class="slgb-ban"><legend>' . esc_html( $names[ $i ] ) . '</legend>';
		echo '<label><input type="checkbox" name="ban[' . $i . '][on]" value="1"' . checked( ! isset( $b['on'] ) || '1' === (string) $b['on'], true, false ) . '> Show</label>';
		foreach ( array( 'k' => 'Small label (slide 1 only)', 't' => 'Headline', 'p' => 'Text', 'b' => 'Button' ) as $f => $l ) {
			if ( 'k' === $f && 0 !== $i ) {
				continue;
			}
			echo '<div class="slgb-ban__row"><span>' . esc_html( $l ) . '</span><input type="text" name="ban[' . $i . '][' . $f . '_en]" value="' . esc_attr( $g( $f . '_en' ) ) . '" placeholder="English"><input type="text" name="ban[' . $i . '][' . $f . '_bn]" value="' . esc_attr( $g( $f . '_bn' ) ) . '" placeholder="বাংলা"></div>';
		}
		echo '<div class="slgb-ban__row"><span>Link</span><input type="url" name="ban[' . $i . '][link]" value="' . esc_attr( $g( 'link' ) ) . '" placeholder="default"></div>';
		echo '<div class="slgb-ban__row"><span>Image</span><input type="url" class="slgb-img" name="ban[' . $i . '][img]" value="' . esc_attr( $g( 'img' ) ) . '" placeholder="default drawing"><button type="button" class="button slgb-pick">Choose…</button></div>';
		echo '</fieldset>';
	}
	submit_button( 'Save settings' );
	echo '</form>';

	echo '<h2>Send a test SMS</h2><form method="post" class="slgb-smstest">';
	wp_nonce_field( 'slgb_test_sms', 'slgb_test_sms_nonce' );
	echo '<input type="tel" name="slgb_test_phone" placeholder="01XXXXXXXXX" required> <select name="slgb_test_key">';
	foreach ( slgb_sms_templates() as $k => $t ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $k, 'joined_dep', false ) . '>' . esc_html( $t[0] ) . '</option>';
	}
	echo '</select> <label><input type="checkbox" name="slgb_test_bn" value="1"> Bangla version</label> ';
	submit_button( 'Send test', 'secondary', 'submit', false );
	echo '<p class="description">Sends the chosen message with sample values (order GB-1024). Save your changes first.</p></form>';

	$cron = wp_next_scheduled( 'slgb_tick' );
	echo '<h2>Health</h2><ul class="slgb-health">';
	$cr  = slgb_ssl_creds();
	$wcs = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=sslcommerz' );
	if ( 'official' === $cr['source'] ) {
		echo '<li>✅ SSLCommerz: using the store from the SSLCommerz plugin — <b>' . ( $cr['live'] ? 'LIVE' : 'TEST MODE (sandbox)' ) . '</b>, store ' . esc_html( substr( $cr['id'], 0, 4 ) ) . '…. Change it in <a href="' . esc_url( $wcs ) . '">WooCommerce → Payments → SSLCommerz</a>.</li>';
	} elseif ( 'own' === $cr['source'] ) {
		echo '<li>✅ SSLCommerz: using the separate store entered above — <b>' . ( $cr['live'] ? 'LIVE' : 'sandbox' ) . '</b>.</li>';
	} else {
		echo '<li>❌ SSLCommerz not set — enter your store ID and password in <a href="' . esc_url( $wcs ) . '">WooCommerce → Payments → SSLCommerz</a>. Customers cannot pay until then.</li>';
	}
	$sc = slgb_sms_creds();
	if ( ! $sc[0] ) {
		echo '<li>❌ No SMS key — sign-in codes cannot be sent. Enter it in Alpha SMS → Settings (or above).</li>';
	} else {
		echo '<li>✅ SMS: ' . ( trim( (string) slgb_opt( 'sms_key' ) ) ? 'using the key entered above' : 'using the API key from the Alpha SMS plugin' ) . ( $sc[1] ? ', sender ID <b>' . esc_html( $sc[1] ) . '</b>' : ', no sender ID (default number)' ) . '.</li>';
	}
	$ov = slgb_alpha_overlap();
	echo '<li>' . ( $ov ? '⚠️ Alpha SMS would text customers too (' . esc_html( implode( ', ', $ov ) ) . ') — turn those off in <a href="' . esc_url( admin_url( 'admin.php?page=alpha_sms_settings' ) ) . '">Alpha SMS → Settings</a>.' : '✅ Alpha SMS order messages are off — only Group Buy texts customers (no doubles).' ) . '</li>';
	echo '<li>' . ( function_exists( 'pt_hms_get_token' ) ? '✅ Pathao plugin found' : ( slgb_opt( 'pathao_id' ) ? '✅ Pathao credentials saved' : '➖ Pathao not set (tracking shows the import journey only)' ) ) . '</li>';
	echo '<li>' . ( $cron ? '✅ Deal clock runs next at ' . esc_html( slgb_ts_to_local( $cron, 'g:i A' ) ) : '❌ Deal clock not scheduled' ) . ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? ' (server cron)' : ' — for exact deadlines add a cPanel cron job every 5 minutes: <code>wget -q -O - ' . esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ) . ' &gt;/dev/null 2&gt;&amp;1</code>' ) . '</li>';
	echo '<li>Refund API: SSLCommerz only accepts refund calls from a registered server IP. Ask them to whitelist this server\'s public IP' . ( ! empty( $_SERVER['SERVER_ADDR'] ) ? ' (looks like <code>' . esc_html( sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) ) . '</code>)' : '' ) . '.</li>'; // phpcs:ignore
	echo '<li>SSLCommerz IPN URL to give them: <code>' . esc_html( WC()->api_request_url( 'slgb_ssl_ipn' ) ) . '</code></li>';
	echo '</ul></div>';
}

/** Two site settings that silently break the shop. */
add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	if ( '' === (string) get_option( 'permalink_structure' ) ) {
		echo '<div class="notice notice-error"><p><strong>Group Buy:</strong> deal and Bangla (/bn/) pages need pretty links. Go to <a href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">Settings → Permalinks</a>, choose <b>Post name</b> and save.</p></div>';
	}
	if ( 'yes' === get_option( 'woocommerce_coming_soon' ) ) {
		echo '<div class="notice notice-warning"><p><strong>Group Buy:</strong> WooCommerce is in <b>Coming soon</b> mode, so visitors see a placeholder instead of the deals. When you are ready to launch: <a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=site-visibility' ) ) . '">WooCommerce → Settings → Site visibility → Live</a>.</p></div>';
	}
	if ( ! slgb_ssl_ready() && isset( $_GET['page'] ) && 0 === strpos( sanitize_key( $_GET['page'] ), 'slgb' ) ) { // phpcs:ignore
		echo '<div class="notice notice-info"><p><strong>Group Buy:</strong> add your SSLCommerz store ID and password in WooCommerce → Settings → Payments → SSLCommerz before opening a deal — until then customers cannot pay.</p></div>';
	}
} );

/** Settings → SMS messages: every message, English (sent by default) and optional Bangla. */
function slgb_sms_editor( $o ) {
	$saved = isset( $o['sms'] ) ? (array) $o['sms'] : array();
	echo '<h2 id="slgb-sms">SMS messages</h2>';
	echo '<p class="description" style="max-width:820px">Group Buy texts customers at every step below — you do not need Alpha SMS\'s own order messages (keep those off). English is sent by default: one SMS part holds 160 characters. A <b>Bangla</b> text is optional; when filled it is sent to customers who joined on the Bangla site, but a Bangla SMS part holds only 70 characters, so it costs about 2–3 times as much. Leave Bangla empty to always send English. Words in {braces} are filled in automatically — keep them as they are. <b>{deal}</b> = product, <b>{order}</b> = order number, <b>{link}</b> = the customer\'s order page.</p>';
	echo '<table class="widefat striped slgb-smsed"><thead><tr><th style="width:22%">When</th><th>English</th><th>বাংলা (optional)</th></tr></thead><tbody>';
	foreach ( slgb_sms_templates() as $k => $t ) {
		$en = ! empty( $saved[ $k ]['en'] ) ? $saved[ $k ]['en'] : $t[1];
		$bn = ! empty( $saved[ $k ]['bn'] ) ? $saved[ $k ]['bn'] : '';
		echo '<tr><td><b>' . esc_html( $t[0] ) . '</b>' . ( $t[2] ? '<br><small>' . esc_html( $t[2] ) . '</small>' : '' ) . '</td>';
		echo '<td><textarea name="sms[' . esc_attr( $k ) . '][en]" rows="3" data-sms>' . esc_textarea( $en ) . '</textarea><small class="slgb-cnt"></small></td>';
		echo '<td><textarea name="sms[' . esc_attr( $k ) . '][bn]" rows="3" data-sms placeholder="ইংরেজিই যাবে">' . esc_textarea( $bn ) . '</textarea><small class="slgb-cnt"></small></td></tr>';
	}
	echo '</tbody></table>';
	echo '<style>.slgb-smsed textarea{width:100%;font-size:13px}.slgb-smsed .slgb-cnt{color:#646970}.slgb-smsed .slgb-cnt.is-long{color:#b32d2e}</style>';
	// Rough length guide: placeholders count as their typical filled length.
	echo '<script>(function(){var guess={"{deal}":30,"{order}":7,"{link}":45,"{paylink}":49,"{deallink}":50,"{track}":48,"{paid}":8,"{due}":8,"{price}":8,"{refund}":8,"{date}":6,"{stage}":20,"{note}":0,"{tracking}":13,"{courier}":7,"{report_by}":6,"{report}":5,"{message}":80,"{code}":6};function upd(t){var s=t.value,n=s.replace(/\{[a-z_]+\}/g,function(m){return new Array((guess[m]||8)+1).join("x");}).length,uni=/[^\x00-\x7F]/.test(s.replace(/[৳’‘“”–—…]/g,"")),per=uni?(n>70?67:70):(n>160?153:160),parts=s?Math.ceil(n/per):0,c=t.nextElementSibling;c.textContent=s?("≈ "+n+" characters · "+parts+" SMS"+(uni?" (Bangla)":"")):"";c.className="slgb-cnt"+(parts>2?" is-long":"");}document.querySelectorAll(".slgb-smsed textarea").forEach(function(t){upd(t);t.addEventListener("input",function(){upd(t);});});})();</script>';
}

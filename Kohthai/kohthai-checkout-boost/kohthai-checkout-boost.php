<?php
/**
 * Plugin Name: Kohthai Checkout Boost
 * Description: Keeps the standard WooCommerce checkout, with small changes for a Bangladesh-only shop: the Country / Region box is hidden (always Bangladesh), the Postcode box is hidden, Email is optional, and WooCommerce's password-strength meter is not loaded on shop pages. Each change has its own switch under WooCommerce → Checkout Boost.
 * Version: 1.2.0
 * Author: Kohthai
 * Requires Plugins: woocommerce
 * Text Domain: kohthai-checkout-boost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class KT_Checkout_Boost {

	const OPT     = 'kt_cb_checkout_options';
	const VERSION = '1.2.0';
	const COUNTRY = 'BD';

	public static function defaults() {
		return array(
			'hide_country'   => 1,
			'hide_postcode'  => 1,
			'email_optional' => 1,
			'no_pw_meter'    => 1,
		);
	}

	public static function get( $key ) {
		$o = get_option( self::OPT, array() );
		$o = is_array( $o ) ? array_merge( self::defaults(), $o ) : self::defaults();
		return isset( $o[ $key ] ) ? $o[ $key ] : null;
	}

	public static function boot() {
		// Late priority so theme/other plugins' field edits run first.
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'checkout_fields' ), 9999 );
		add_filter( 'default_checkout_billing_country', array( __CLASS__, 'default_country' ), 9999 );
		add_filter( 'default_checkout_shipping_country', array( __CLASS__, 'default_country' ), 9999 );
		add_filter( 'woocommerce_checkout_get_value', array( __CLASS__, 'country_value' ), 9999, 2 );
		add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'force_country' ), 9999 );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'print_css' ), 1 );
		// Flatsome's header login/register popup queues the meter on every page, sometimes from the
		// footer, so drop it just before the head scripts AND just before the footer scripts print.
		add_action( 'wp_print_scripts', array( __CLASS__, 'drop_pw_meter' ), 1 );
		add_action( 'wp_print_footer_scripts', array( __CLASS__, 'drop_pw_meter' ), 1 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Field changes
	 * ------------------------------------------------------------------ */
	public static function checkout_fields( $fields ) {
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			if ( empty( $fields[ $group ] ) || ! is_array( $fields[ $group ] ) ) {
				continue;
			}
			$c = $group . '_country';
			$p = $group . '_postcode';

			// Country: the field stays in the page (WooCommerce needs it to load the District list),
			// it is only hidden from view and always set to Bangladesh.
			if ( self::get( 'hide_country' ) && isset( $fields[ $group ][ $c ] ) ) {
				$cls   = isset( $fields[ $group ][ $c ]['class'] ) ? (array) $fields[ $group ][ $c ]['class'] : array();
				$cls[] = 'kt-cb-hidden';
				$fields[ $group ][ $c ]['class']   = $cls;
				$fields[ $group ][ $c ]['default'] = self::COUNTRY;
			}
			if ( self::get( 'hide_postcode' ) && isset( $fields[ $group ][ $p ] ) ) {
				unset( $fields[ $group ][ $p ] );
			}
		}
		if ( self::get( 'email_optional' ) && isset( $fields['billing']['billing_email'] ) ) {
			$fields['billing']['billing_email']['required'] = false;
		}
		return $fields;
	}

	public static function default_country( $value ) {
		return self::get( 'hide_country' ) ? self::COUNTRY : $value;
	}

	/** Logged-in customers with an old non-BD saved address still get Bangladesh (and its District list). */
	public static function country_value( $value, $input ) {
		if ( self::get( 'hide_country' ) && in_array( $input, array( 'billing_country', 'shipping_country' ), true ) ) {
			return self::COUNTRY;
		}
		return $value;
	}

	/** A hidden box must never let a wrong country through (VPN visitors, old saved addresses). */
	public static function force_country( $data ) {
		if ( ! self::get( 'hide_country' ) || ! is_array( $data ) ) {
			return $data;
		}
		$data['billing_country'] = self::COUNTRY;
		if ( array_key_exists( 'shipping_country', $data ) || ! empty( $data['ship_to_different_address'] ) ) {
			$data['shipping_country'] = self::COUNTRY;
		}
		return $data;
	}

	public static function print_css() {
		if ( ! self::get( 'hide_country' ) ) {
			return;
		}
		echo '<style data-no-optimize="1" data-no-minify="1">.woocommerce-checkout .kt-cb-hidden{display:none !important}</style>' . "\n";
	}

	/**
	 * WooCommerce's password-strength meter needs WordPress's core meter from /wp-admin/js/. The host's
	 * "Checking your browser" gate answers some visitors' /wp-admin/ requests with an HTML page, which
	 * breaks as a script ("Unexpected token '<'" on every page), and the meter also pulls in zxcvbn
	 * (~400 KB) for every visitor. Registration and password changes still work without it; only the
	 * weak/strong hint is gone. wp-admin and wp-login.php keep WordPress's own meter.
	 */
	public static function drop_pw_meter() {
		if ( ! self::get( 'no_pw_meter' ) || is_admin() || 'wp-login.php' === ( $GLOBALS['pagenow'] ?? '' ) ) {
			return;
		}
		wp_dequeue_script( 'wc-password-strength-meter' );
	}

	/* ------------------------------------------------------------------ *
	 * Settings (WooCommerce → Checkout Boost)
	 * ------------------------------------------------------------------ */
	public static function menu() {
		add_submenu_page( 'woocommerce', 'Checkout Boost', 'Checkout Boost', 'manage_woocommerce', 'kt-checkout-boost', array( __CLASS__, 'page' ) );
	}

	public static function register() {
		register_setting( 'kt_cb_checkout', self::OPT, array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
	}

	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = array();
		foreach ( array_keys( self::defaults() ) as $k ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
		return $out;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$rows = array(
			'hide_country'   => array( 'Hide Country / Region', 'Hide the Country box. Every order is saved as Bangladesh.' ),
			'hide_postcode'  => array( 'Hide Postcode', 'Hide the Postcode / ZIP box.' ),
			'email_optional' => array( 'Email optional', 'Customers can order without an email address.' ),
			'no_pw_meter'    => array( 'Skip password-strength meter', 'Don\'t load WooCommerce\'s password-strength meter on shop pages. Saves about 400 KB per visitor and stops the "Unexpected token \'<\'" error. Registering still works; only the weak/strong hint is gone.' ),
		);
		?>
		<div class="wrap">
			<h1>Kohthai Checkout Boost</h1>
			<p>Everything else on the checkout is the normal WooCommerce checkout.</p>
			<form method="post" action="options.php">
				<?php settings_fields( 'kt_cb_checkout' ); ?>
				<table class="form-table" role="presentation">
					<?php foreach ( $rows as $k => $r ) : ?>
					<tr><th scope="row"><?php echo esc_html( $r[0] ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::OPT . '[' . $k . ']' ); ?>" value="1" <?php checked( 1, (int) self::get( $k ) ); ?>> <?php echo esc_html( $r[1] ); ?></label></td></tr>
					<?php endforeach; ?>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}

add_action( 'plugins_loaded', array( 'KT_Checkout_Boost', 'boot' ) );

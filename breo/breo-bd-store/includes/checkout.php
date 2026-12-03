<?php
/**
 * Checkout for Bangladeshi cash-on-delivery buyers (WooCommerce block checkout).
 *
 * 1. Email is optional. Block checkout hard-codes it as required twice:
 *    - in the browser: `wcSettings.defaultFields.email.required` (flipped by a
 *      small script printed right after WooCommerce's own settings);
 *    - on the server: OrderController::validate_email() runs on every order.
 *      An empty email gets a stand-in address just before that check
 *      (`<phone>@no-email.invalid`, a domain that can never receive mail),
 *      and the stand-in is removed again before payment, so the saved order
 *      simply has no email: no customer emails are attempted, Meta gets no
 *      fake address, and a signed-in customer's saved email is never touched.
 * 2. Country is hidden (CSS) when the store sells to one country only; the field
 *    still exists, so District stays a dropdown and the value is still sent.
 * 3. "Prefer to order by chat?" WhatsApp / Messenger buttons sit right above
 *    Place Order (moved into place by breo.js, which also reports chat taps to
 *    the Meta pixel as `Contact`).
 *
 * City and last name stay as they are (owner's decision, 2026-11-25).
 */
defined( 'ABSPATH' ) || exit;

const BREO_BD_NO_EMAIL_DOMAIN = 'no-email.invalid';

function breo_bd_co_on( $key ) {
	return 'no' !== breo_bd_opt( $key );
}

/** The one country the store sells and ships to, or '' when there are several. */
function breo_bd_co_single_country() {
	if ( ! function_exists( 'WC' ) || ! WC()->countries ) {
		return '';
	}
	$sell = array_keys( WC()->countries->get_allowed_countries() );
	$ship = array_keys( WC()->countries->get_shipping_countries() );
	if ( 1 === count( $sell ) && ( ! $ship || $ship === $sell ) ) {
		return $sell[0];
	}
	return '';
}

function breo_bd_is_no_email( $email ) {
	$email = strtolower( (string) $email );
	$tail  = '@' . BREO_BD_NO_EMAIL_DOMAIN;
	return '' !== $email && substr( $email, -strlen( $tail ) ) === $tail;
}

/** Stand-in address for an order placed without an email (unique per phone number). */
function breo_bd_no_email_address( $order ) {
	$digits = preg_replace( '/\D+/', '', (string) $order->get_billing_phone() );
	$local  = $digits ? 'p' . $digits : 'o' . wp_generate_password( 10, false, false );
	return strtolower( $local ) . '@' . BREO_BD_NO_EMAIL_DOMAIN;
}

/* ------------------------------------------------------------------------
 * 1 + 2. Browser side: the field definitions block checkout renders from.
 * --------------------------------------------------------------------- */

function breo_bd_co_field_script() {
	if ( ! breo_bd_co_on( 'checkout_email_optional' ) ) {
		return '';
	}
	// wc-settings keeps a shallow copy of window.wcSettings, so defaultFields is the same object it reads later.
	return '/* breo-co-fields */(function(s){var f=s&&s.defaultFields;if(f&&f.email){f.email.required=false;}})(window.wcSettings);';
}

/**
 * Country is hidden with CSS, NOT with the field's `hidden` flag: block checkout
 * reads the District list through the rendered Country field, so a flagged-hidden
 * Country turns District into a free-text "State/County" box (checked on the bench).
 */
function breo_bd_co_country_css() {
	if ( ! breo_bd_co_on( 'checkout_hide_country' ) || '' === breo_bd_co_single_country() ) {
		return '';
	}
	return '.wc-block-checkout .wc-block-components-address-form__country{display:none !important}';
}

add_action( 'wp_enqueue_scripts', function () {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-received' ) ) {
		return;
	}
	$js = breo_bd_co_field_script();
	if ( $js && wp_script_is( 'wc-settings', 'registered' ) ) {
		wp_add_inline_script( 'wc-settings', $js, 'after' );
	}
	$css = breo_bd_co_country_css();
	if ( $css ) {
		wp_add_inline_style( 'breo-bd', $css );
	}
}, 30 );

// WP Rocket / Cloudflare: leave this tiny script exactly where it is.
add_filter( 'wp_inline_script_attributes', function ( $attrs ) {
	if ( isset( $attrs['id'] ) && 'wc-settings-js-after' === $attrs['id'] ) {
		$attrs['data-no-optimize'] = '1';
		$attrs['data-no-minify']   = '1';
		$attrs['data-no-defer']    = '1';
		$attrs['data-cfasync']     = 'false';
	}
	return $attrs;
} );
add_filter( 'rocket_delay_js_exclusions', function ( $list ) {
	$list[] = 'breo-co-fields';
	return $list;
} );

// A new shopper starts with the store's only country, even when "Default customer location" is empty.
add_filter( 'woocommerce_customer_default_location_array', function ( $loc ) {
	$only = breo_bd_co_on( 'checkout_hide_country' ) ? breo_bd_co_single_country() : '';
	if ( $only && empty( $loc['country'] ) ) {
		$loc['country'] = $only;
	}
	return $loc;
} );

/* ------------------------------------------------------------------------
 * 1. Server side: let an order through without an email.
 * --------------------------------------------------------------------- */

// Placing the order (POST /checkout): stand in for the missing email so validate_email() passes.
add_action( 'woocommerce_store_api_checkout_update_order_from_request', function ( $order, $request ) {
	if ( ! breo_bd_co_on( 'checkout_email_optional' ) || ! $request instanceof WP_REST_Request || 'POST' !== $request->get_method() ) {
		return;
	}
	if ( '' === trim( (string) $order->get_billing_email() ) ) {
		$order->set_billing_email( breo_bd_no_email_address( $order ) );
		$order->update_meta_data( '_breo_no_email', 'yes' );
	}
}, 20, 2 );

// Store API copies the order's address into a signed-in customer's profile: never let the stand-in in.
add_action( 'woocommerce_before_customer_object_save', function ( $customer ) {
	if ( ! breo_bd_is_no_email( $customer->get_billing_email( 'edit' ) ) ) {
		return;
	}
	$data = $customer->get_data(); // stored values, before this request's changes
	$prev = isset( $data['billing']['email'] ) ? (string) $data['billing']['email'] : '';
	$customer->set_billing_email( breo_bd_is_no_email( $prev ) ? '' : $prev );
} );

// Validated and stock reserved, payment not yet taken: drop the stand-in so the order is saved with no email.
add_action( 'woocommerce_store_api_checkout_order_processed', function ( $order ) {
	if ( breo_bd_is_no_email( $order->get_billing_email() ) ) {
		$order->set_billing_email( '' );
		$order->save();
	}
}, 1 );

// "Order received" asks a returning guest to confirm the order's email; an order without one can't, so
// skip that step for these orders only (the secret order key in the link is still required).
add_filter( 'woocommerce_order_email_verification_required', function ( $required, $order ) {
	if ( $required && $order instanceof WC_Order && 'yes' === $order->get_meta( '_breo_no_email' ) && '' === $order->get_billing_email() ) {
		return false;
	}
	return $required;
}, 10, 2 );

// Belt and braces: nothing is ever mailed to a stand-in address.
add_filter( 'pre_wp_mail', function ( $short, $atts ) {
	if ( null !== $short || empty( $atts['to'] ) ) {
		return $short;
	}
	$to   = is_array( $atts['to'] ) ? $atts['to'] : explode( ',', (string) $atts['to'] );
	$real = array_filter( array_map( 'trim', $to ), function ( $a ) {
		return '' !== $a && ! breo_bd_is_no_email( preg_replace( '/^.*<([^>]+)>.*$/', '$1', $a ) );
	} );
	return $real ? $short : false;
}, 10, 2 );

/* ------------------------------------------------------------------------
 * District name: WooCommerce calls BD-45 "Nawabganj"; people know it as
 * Chapai Nawabganj. Only the label changes, the stored code stays BD-45.
 * --------------------------------------------------------------------- */

add_filter( 'woocommerce_states', function ( $states ) {
	if ( isset( $states['BD']['BD-45'] ) ) {
		$states['BD']['BD-45'] = 'Chapai Nawabganj';
	}
	return $states;
}, 20 );

/* ------------------------------------------------------------------------
 * 3. Chat buttons above Place Order.
 * --------------------------------------------------------------------- */

/** WhatsApp message listing what is in the cart. */
function breo_bd_co_chat_text() {
	$lines = array();
	if ( WC()->cart ) {
		foreach ( WC()->cart->get_cart() as $line ) {
			if ( ! empty( $line['data'] ) && $line['data'] instanceof WC_Product ) {
				$lines[] = wp_strip_all_tags( $line['data']->get_name() ) . ' x ' . (int) $line['quantity'];
			}
		}
	}
	return $lines
		? 'Hi Breo Bangladesh, I want to order: ' . implode( ', ', $lines )
		: 'Hi Breo Bangladesh, I want to place an order';
}

add_action( 'wp_footer', function () {
	if ( ! breo_bd_co_on( 'checkout_chat' ) || ! function_exists( 'is_checkout' ) || ! is_checkout()
		|| is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) {
		return;
	}
	$wa = breo_bd_whatsapp_url( breo_bd_co_chat_text() );
	$ms = breo_bd_messenger_url( 'checkout' );
	if ( ! $wa && ! $ms ) {
		return;
	}
	?>
	<div id="breo-co-chat" class="breo-co-chat" hidden>
		<p class="breo-co-chat__h">Prefer to order by chat?</p>
		<p class="breo-co-chat__m">Send us a message and we'll take your order there. You still pay cash on delivery.</p>
		<div class="breo-co-chat__btns">
			<?php if ( $wa ) : ?>
				<a class="breo-chat breo-chat--wa" href="<?php echo esc_url( $wa ); ?>" target="_blank" rel="noopener"><?php echo breo_bd_social_icon( 'whatsapp' ); // phpcs:ignore ?> WhatsApp</a>
			<?php endif; ?>
			<?php if ( $ms ) : ?>
				<a class="breo-chat breo-chat--ms" href="<?php echo esc_url( $ms ); ?>" target="_blank" rel="noopener"><?php echo breo_bd_social_icon( 'messenger' ); // phpcs:ignore ?> Messenger</a>
			<?php endif; ?>
		</div>
	</div>
	<?php
}, 5 );

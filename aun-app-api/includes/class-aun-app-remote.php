<?php
/**
 * The phone remote: which projectors get one in the app, and how it talks to them.
 *
 * AUN Care shows a Remote button on a projector only when this says so. Per
 * WEBSITE PRODUCT, an admin picks (AUN App → Phone remote):
 *
 *  - `ble`       — the projector's own Bluetooth menu finds the phone (A32 Pro, U002 Pro);
 *  - `classic`   — paired through the projector's Bluetooth Speaker app (A005, A004 Pro);
 *  - `google_tv` — Google TV models: the app points to Google's own remote instead;
 *  - `none`      — no remote button for this product.
 *
 * plus the model's extra keys (Menu, Input, Focus + / −) as HID usages traced
 * with AUN Key Inspector: "k:XX" (keyboard usage) or "c:XXXX" (consumer usage).
 *
 * ⚠️ A device is matched to its product EXACTLY — by the SKU of the ERP
 * product it was sold as (a colour variation's SKU counts: APB-A005-GRY is
 * the A005), then by ERP product id (AUN_App_Projectors::product_for_device
 * without the name guess) — and only then by its model name, and that only
 * when the normalised name is exactly one of the tested models. A wrong match
 * is not dangerous (the keys simply do nothing) but it would show a button
 * that does not work, so nothing here guesses.
 *
 * ⚠️ PER-SKU rows (1.119.0): one website product can hold several SKUs
 * (colour variations, or a new hardware revision sold as a variation) whose
 * remotes differ. A row set for a SKU wins over its product's row — but only
 * for a device whose SKU IS that one and that SKU is still on the product it
 * matched. A device with no SKU known gets the product's row.
 *
 * ⚠️ Matched against EVERY projector product, discontinued ones included
 * (AUN_App_Projectors::all_models), never the planner's list: owners keep
 * their remote when a model leaves the shop.
 *
 * ⚠️ Every key is checked against the ranges the app's Bluetooth report map
 * declares (keyboard 0x04–0x73, consumer 0x001–0x3FF). The app checks again;
 * a key outside them would be dropped by the projector anyway.
 *
 * @package AUN_App_API
 */

defined( 'ABSPATH' ) || exit;

class AUN_App_Remote {

	/** Option: WooCommerce product id => row (see clean_row()). */
	const OPTION = 'aun_app_remote_map';

	/** Option: lower-cased SKU => row (see clean_row()); wins over the product's row. */
	const SKU_OPTION = 'aun_app_remote_sku_map';

	/** The ways a projector can be reached, in the order the admin select shows them. */
	const METHODS = array(
		'ble'       => 'Bluetooth — projector’s own Bluetooth menu finds the phone',
		'classic'   => 'Bluetooth — paired through the projector’s Bluetooth Speaker app',
		'google_tv' => 'Google TV — send the customer to Google’s own phone remote',
		'none'      => 'No phone remote for this model',
	);

	/** The extra keys, as stored and as sent to the app. */
	const KEYS = array( 'menu', 'input', 'focus_in', 'focus_out' );

	/**
	 * The models tested on real projectors (2026-12-06), used for a product the
	 * admin has not set. Keyed on AUN_App_Projectors::normalise_model().
	 */
	const DEFAULTS = array(
		// Same IR remote (traced on A32 Pro): Focus + F9, Focus − F10, Menu, Input = consumer 0x89.
		'a32 pro'  => array( 'method' => 'ble', 'menu' => 'c:0040', 'input' => 'c:0089', 'focus_in' => 'k:42', 'focus_out' => 'k:43' ),
		'a005'     => array( 'method' => 'classic', 'menu' => 'c:0040', 'input' => 'c:0089', 'focus_in' => 'k:42', 'focus_out' => 'k:43' ),
		// The maker's Generic.kl: F16 / F20 = focus, KEY_GREEN = input.
		'a004 pro' => array( 'method' => 'classic', 'menu' => 'c:0040', 'input' => 'c:006A', 'focus_in' => 'k:6B', 'focus_out' => 'k:6F' ),
		// Stock Generic.kl: Menu only (owner kept typing over the maker's key layout).
		'u002 pro' => array( 'method' => 'ble', 'menu' => 'c:0040', 'input' => '', 'focus_in' => '', 'focus_out' => '' ),
		// Google TV: Google's own remote works over Wi-Fi and types.
		'a45 pro'  => array( 'method' => 'google_tv', 'menu' => '', 'input' => '', 'focus_in' => '', 'focus_out' => '' ),
		'u001 pro' => array( 'method' => 'google_tv', 'menu' => '', 'input' => '', 'focus_in' => '', 'focus_out' => '' ),
		'u001'     => array( 'method' => 'google_tv', 'menu' => '', 'input' => '', 'focus_in' => '', 'focus_out' => '' ),
	);

	/** Words that make a different model of the same family ("a005" vs "a005 pro"). */
	const VARIANTS = array( 'pro', 'max', 'plus', 'lite', 'mini', 'ultra', 'se', 'air', 'neo' );

	/**
	 * A key spec in its one accepted spelling, or '' if it is not a key the
	 * app can send. "c:40" → "c:0040", "K:6b" → "k:6B".
	 *
	 * @param string $spec Raw spec.
	 * @return string
	 */
	public static function clean_spec( $spec ) {
		$spec = strtolower( trim( (string) $spec ) );
		if ( ! preg_match( '/^([kc]):(?:0x)?([0-9a-f]{1,4})$/', $spec, $m ) ) {
			return '';
		}
		$v = hexdec( $m[2] );
		if ( 'k' === $m[1] ) {
			// Keyboard usages 0x04 (a) … 0x73 (F24): what the report map declares.
			return ( $v >= 0x04 && $v <= 0x73 ) ? sprintf( 'k:%02X', $v ) : '';
		}
		// Consumer usages 0x001 … 0x3FF.
		return ( $v >= 0x001 && $v <= 0x3FF ) ? sprintf( 'c:%04X', $v ) : '';
	}

	/**
	 * A stored row from raw input: a valid method and only valid keys. Focus is
	 * a pair or nothing — one focus button alone would be useless.
	 *
	 * @param array $raw method + keys.
	 * @return array|null null when the method is not valid.
	 */
	public static function clean_row( array $raw ) {
		$method = (string) ( $raw['method'] ?? '' );
		if ( ! isset( self::METHODS[ $method ] ) ) {
			return null;
		}
		$row = array( 'method' => $method );
		foreach ( self::KEYS as $k ) {
			$row[ $k ] = in_array( $method, array( 'ble', 'classic' ), true )
				? self::clean_spec( (string) ( $raw[ $k ] ?? '' ) )
				: '';
		}
		if ( '' === $row['focus_in'] || '' === $row['focus_out'] ) {
			$row['focus_in']  = '';
			$row['focus_out'] = '';
		}
		return $row;
	}

	/**
	 * The admin's rows.
	 *
	 * @return array<int,array>
	 */
	public static function map() {
		$stored = get_option( self::OPTION, array() );
		$out    = array();
		if ( is_array( $stored ) ) {
			foreach ( $stored as $pid => $raw ) {
				$row = is_array( $raw ) ? self::clean_row( $raw ) : null;
				if ( (int) $pid > 0 && null !== $row ) {
					$out[ (int) $pid ] = $row;
				}
			}
		}
		return $out;
	}

	/**
	 * Replace the admin's rows. Anything invalid is dropped, never stored.
	 *
	 * @param array $map product id => raw row.
	 */
	public static function save( array $map ) {
		$clean = array();
		foreach ( $map as $pid => $raw ) {
			$row = is_array( $raw ) ? self::clean_row( $raw ) : null;
			if ( (int) $pid > 0 && null !== $row ) {
				$clean[ (int) $pid ] = $row;
			}
		}
		update_option( self::OPTION, $clean, false );
	}

	/**
	 * A SKU as the per-SKU rows are keyed: trimmed, lower case (SKUs match
	 * case-insensitively everywhere in this plugin).
	 *
	 * @param string $sku Raw SKU.
	 * @return string
	 */
	public static function sku_key( $sku ) {
		return strtolower( trim( (string) $sku ) );
	}

	/**
	 * The admin's per-SKU rows.
	 *
	 * @return array<string,array> sku_key => row
	 */
	public static function sku_map() {
		$stored = get_option( self::SKU_OPTION, array() );
		$out    = array();
		if ( is_array( $stored ) ) {
			foreach ( $stored as $sku => $raw ) {
				$key = self::sku_key( $sku );
				$row = is_array( $raw ) ? self::clean_row( $raw ) : null;
				if ( '' !== $key && null !== $row ) {
					$out[ $key ] = $row;
				}
			}
		}
		return $out;
	}

	/**
	 * Replace the per-SKU rows. Anything invalid is dropped, never stored.
	 *
	 * @param array $map SKU => raw row.
	 */
	public static function save_sku_map( array $map ) {
		$clean = array();
		foreach ( $map as $sku => $raw ) {
			$key = self::sku_key( $sku );
			$row = is_array( $raw ) ? self::clean_row( $raw ) : null;
			if ( '' !== $key && strlen( $key ) <= 100 && null !== $row ) {
				$clean[ $key ] = $row;
			}
		}
		update_option( self::SKU_OPTION, $clean, false );
	}

	/**
	 * The per-SKU row for a SKU of a product, or null. The SKU must still be
	 * one of the product's own SKUs — a row left behind after a SKU moved to
	 * another product never applies.
	 *
	 * @param string $sku  Device SKU.
	 * @param array  $skus The product's SKUs.
	 * @return array|null
	 */
	public static function for_sku( $sku, array $skus ) {
		$key = self::sku_key( $sku );
		if ( '' === $key ) {
			return null;
		}
		$on_product = false;
		foreach ( $skus as $candidate ) {
			if ( self::sku_key( $candidate ) === $key ) {
				$on_product = true;
				break;
			}
		}
		if ( ! $on_product ) {
			return null;
		}
		$map = self::sku_map();
		return $map[ $key ] ?? null;
	}

	/**
	 * The tested-model default for a product name or a model name: the name is
	 * that model, or BEGINS with it ("u002 pro dustproof tof laser …") and the
	 * next word does not make it another model ("a005 pro" is not "a005").
	 *
	 * @param string $name Product title or model.
	 * @param bool   $exact Only an exact model name counts.
	 * @return array|null
	 */
	public static function default_for_name( $name, $exact = false ) {
		$key = self::key( $name );
		if ( '' === $key ) {
			return null;
		}
		if ( isset( self::DEFAULTS[ $key ] ) ) {
			return self::DEFAULTS[ $key ];
		}
		if ( $exact ) {
			return null;
		}
		$found = null;
		foreach ( self::DEFAULTS as $model => $row ) {
			if ( 0 !== strpos( $key . ' ', $model . ' ' ) ) {
				continue;
			}
			$next = strtok( trim( substr( $key, strlen( $model ) ) ), ' ' );
			if ( false !== $next && in_array( $next, self::VARIANTS, true ) ) {
				continue;
			}
			if ( null !== $found ) {
				return null; // two models fit: not a guess we make
			}
			$found = $row;
		}
		return $found;
	}

	/**
	 * The setting that applies to a website product: the admin's row, else the
	 * tested-model default for its title.
	 *
	 * @param int    $pid  WooCommerce product id.
	 * @param string $name Its title.
	 * @return array|null row, or null when nothing applies
	 */
	public static function for_product( $pid, $name ) {
		$map = self::map();
		if ( isset( $map[ (int) $pid ] ) ) {
			return $map[ (int) $pid ];
		}
		return self::default_for_name( $name );
	}

	/**
	 * What the app gets for THIS device: null (no Remote button), or
	 * array( mode, menu, input, focus_in, focus_out ) with absent keys as null.
	 *
	 * @param array $device serial, model, model_id, erp_product_id (any of them).
	 * @return array|null
	 */
	public static function for_device( array $device ) {
		$r = self::explain( $device );
		return $r['payload'];
	}

	/**
	 * for_device(), with the reasons — what the admin "Check a serial" box
	 * shows, so a missing Remote button can be traced without guessing.
	 *
	 * @param array $device serial, model, model_id, erp_product_id, sku (any of them).
	 * @return array{product_id:int,product:string,discontinued:bool,how:string,setting:string,payload:array|null}
	 */
	public static function explain( array $device ) {
		$out = array(
			'product_id'   => 0,
			'product'      => '',
			'discontinued' => false,
			'how'          => '',
			'setting'      => '',
			'payload'      => null,
		);
		$why  = '';
		$pid  = 0;
		$skus = array();
		if ( class_exists( 'AUN_App_Projectors' ) ) {
			$models = (array) AUN_App_Projectors::all_models();
			$pid    = (int) AUN_App_Projectors::product_for_device( $device, false, $why, $models );
			foreach ( $models as $p ) {
				if ( $pid > 0 && (int) ( $p['id'] ?? 0 ) === $pid ) {
					$out['product']      = (string) ( $p['name'] ?? '' );
					$out['discontinued'] = ! empty( $p['discontinued'] );
					$skus                = (array) ( $p['skus'] ?? array() );
					break;
				}
			}
		}
		if ( $pid > 0 ) {
			$out['product_id'] = $pid;
			$out['how']        = $why;
			$map               = self::map();
			$by_sku            = self::for_sku( (string) ( $device['sku'] ?? '' ), $skus );
			if ( null !== $by_sku ) {
				$row            = $by_sku;
				$out['setting'] = 'your row for SKU ' . trim( (string) $device['sku'] );
			} elseif ( isset( $map[ $pid ] ) ) {
				$row            = $map[ $pid ];
				$out['setting'] = 'your row on this page';
			} else {
				$row            = self::default_for_name( $out['product'] );
				$out['setting'] = $row ? 'built-in (tested model)' : 'none — not a tested model, and no row set';
			}
		} else {
			// No exact product link: only a model name that IS one of the
			// tested models.
			$row            = self::default_for_name( (string) ( $device['model'] ?? '' ), true );
			$out['how']     = 'no website product found by SKU or ERP id';
			$out['setting'] = $row ? 'built-in, by its exact model name' : 'none';
		}
		$out['payload'] = self::payload( $row );
		return $out;
	}

	/**
	 * A row as the app receives it.
	 *
	 * @param array|null $row Stored or default row.
	 * @return array|null
	 */
	public static function payload( $row ) {
		if ( ! is_array( $row ) ) {
			return null;
		}
		$row = self::clean_row( $row );
		if ( null === $row || 'none' === $row['method'] ) {
			return null;
		}
		$out = array( 'mode' => $row['method'] );
		foreach ( self::KEYS as $k ) {
			$out[ $k ] = '' === $row[ $k ] ? null : $row[ $k ];
		}
		return $out;
	}

	/**
	 * Normalise a name the way the rest of the plugin does.
	 *
	 * @param string $name Raw name.
	 * @return string
	 */
	public static function key( $name ) {
		if ( class_exists( 'AUN_App_Projectors' ) ) {
			return AUN_App_Projectors::normalise_model( $name );
		}
		return trim( strtolower( preg_replace( '/[^a-z0-9 ]/i', '', (string) $name ) ) );
	}
}

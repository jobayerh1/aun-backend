<?php
/**
 * Which models have a dust filter, and where it is.
 *
 * Three facts live here, and every one of them is per MODEL, not per app build:
 *
 *  - `back`            — the filter comes out of the rear panel;
 *  - `bottom`          — a wide tray in the underside, pulled out sideways;
 *  - `bottom_vertical` — a tall card in the underside, drawn straight out;
 *  - `none`            — no user-serviceable filter at all.
 *
 * ⚠️ The two `bottom` values are not the same setting with a different picture.
 * Which way a part comes out IS the instruction: a customer pulling a card
 * sideways when it seats front-to-back will feel it stick, decide it is clipped
 * in, and force it.
 *
 * ⚠️ `none` is not cosmetic. It suppresses the maintenance reminders entirely
 * for that model. Telling someone to clean a filter their projector does not
 * have is worse than saying nothing: they go looking, find no filter, and the
 * next reminder we send — about a warranty, a repair, anything — arrives at a
 * customer who has already learnt that our messages are not about their
 * machine. One wrong reminder devalues all of them.
 *
 * ⚠️ Keyed on the NORMALISED model name, not on a product id. Devices arrive
 * from the ERP carrying a typed model string ("A005 pro", "AUN-A005-Pro"), and
 * they have to resolve to the same setting as the WooCommerce product. This
 * reuses AUN_App_Projectors::normalise_model() rather than inventing a second
 * spelling rule — two normalisers in one codebase will disagree, and the day
 * they do, a customer gets the wrong picture or a reminder they should not.
 *
 * @package AUN_App_API
 */

defined( 'ABSPATH' ) || exit;

class AUN_App_Filters {

	/** Option holding the map: normalised model => one of CHOICES. */
	const OPTION = 'aun_app_filter_map';

	/** Valid values, in the order the admin select shows them. */
	const CHOICES = array(
		'back'            => 'Back panel',
		'bottom'          => 'Underside — wide tray, pulls out sideways',
		'bottom_vertical' => 'Underside — tall card, pulls straight out',
		'none'            => 'No dust filter (no filter reminders)',
	);

	/**
	 * The whole map.
	 *
	 * @return array<string,string>
	 */
	public static function map() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		// 1.120.0: one-time copy of title-keyed settings onto product ids.
		$stored = self::maybe_migrate( $stored );
		// Re-keyed on every read: settings saved while the normaliser was
		// broken are stored under the old spelling, and must keep applying.
		// Product keys ("p:123") are ids, not spellings, and are kept as they are.
		$out = array();
		foreach ( $stored as $k => $v ) {
			$k  = (string) $k;
			$nk = self::is_product_key( $k ) ? $k : self::key( $k );
			if ( '' !== $nk && ! isset( $out[ $nk ] ) ) {
				$out[ $nk ] = $v;
			}
		}
		return $out;
	}

	/**
	 * The map key for one website product: "p:<product id>".
	 *
	 * ⚠️ 1.120.0. Settings used to be saved under the product's TITLE
	 * (normalised), so editing a title for SEO quietly dropped that model's
	 * setting: wrong pictures, or reminders for a filter it does not have. An id
	 * never changes. Old title keys are still read, so nothing set before this
	 * version stops applying.
	 *
	 * @param int $product_id WooCommerce product id.
	 * @return string
	 */
	public static function product_key( $product_id ) {
		return 'p:' . (int) $product_id;
	}

	/** Whether a map key is a product key ("p:123"). */
	public static function is_product_key( $key ) {
		return 1 === preg_match( '/^p:[1-9]\d*$/', (string) $key );
	}

	/** Option flag: title keys have been copied onto product ids. */
	const MIGRATED = 'aun_app_filter_map_ids';

	/**
	 * Copy every title-keyed setting onto the product it names, once.
	 *
	 * Only an EXACT title match is copied; the title key itself is kept, so
	 * this can only add, never lose, a setting. Needs WooCommerce, so it waits
	 * for a request where the catalogue is available.
	 *
	 * @param array $stored Raw option value.
	 * @return array
	 */
	private static function maybe_migrate( array $stored ) {
		if ( get_option( self::MIGRATED ) || ! class_exists( 'AUN_App_Projectors' ) || ! function_exists( 'wc_get_products' ) ) {
			return $stored;
		}
		$models = (array) AUN_App_Projectors::all_models();
		if ( empty( $models ) ) {
			return $stored; // catalogue not readable on this request: try again later
		}
		$changed = false;
		foreach ( $models as $p ) {
			$pid = (int) ( $p['id'] ?? 0 );
			$nk  = self::key( (string) ( $p['name'] ?? '' ) );
			if ( $pid < 1 || '' === $nk || isset( $stored[ self::product_key( $pid ) ] ) ) {
				continue;
			}
			foreach ( $stored as $k => $v ) {
				if ( ! self::is_product_key( (string) $k ) && self::key( (string) $k ) === $nk && isset( self::CHOICES[ $v ] ) ) {
					$stored[ self::product_key( $pid ) ] = $v;
					$changed = true;
					break;
				}
			}
		}
		if ( $changed ) {
			update_option( self::OPTION, $stored, false );
		}
		update_option( self::MIGRATED, AUN_APP_API_VERSION, false );
		return $stored;
	}

	/**
	 * The setting for one website product: its id key, else (settings made
	 * before 1.120.0) the key of its current title.
	 *
	 * @param array  $map  map().
	 * @param int    $pid  Product id.
	 * @param string $name Product name.
	 * @return string|null
	 */
	private static function for_product( array $map, $pid, $name ) {
		$pk = self::product_key( $pid );
		if ( isset( $map[ $pk ] ) ) {
			return $map[ $pk ];
		}
		$nk = self::key( (string) $name );
		return ( '' !== $nk && isset( $map[ $nk ] ) ) ? $map[ $nk ] : null;
	}

	/**
	 * map() as title => setting, for matching a device's model NAME: every
	 * product's current title carries its id setting, plus the old title keys.
	 * Lets the name fallback in location() see id-keyed settings.
	 *
	 * @param array $map map().
	 * @return array<string,string>
	 */
	private static function by_title( array $map ) {
		$out = array();
		if ( class_exists( 'AUN_App_Projectors' ) ) {
			foreach ( (array) AUN_App_Projectors::all_models() as $p ) {
				$pk = self::product_key( (int) ( $p['id'] ?? 0 ) );
				$nk = self::key( (string) ( $p['name'] ?? '' ) );
				if ( '' !== $nk && isset( $map[ $pk ] ) ) {
					$out[ $nk ] = $map[ $pk ];
				}
			}
		}
		foreach ( $map as $k => $v ) {
			if ( ! self::is_product_key( (string) $k ) && ! isset( $out[ $k ] ) ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Replace the map. Values outside CHOICES are dropped rather than stored,
	 * so a bad POST cannot put a value in here that the app has no picture for.
	 *
	 * @param array $map normalised model => choice.
	 */
	public static function save( array $map ) {
		$clean = array();
		foreach ( $map as $model => $choice ) {
			$model = self::is_product_key( (string) $model ) ? (string) $model : self::key( $model );
			if ( '' === $model || ! isset( self::CHOICES[ $choice ] ) ) {
				continue;
			}
			$clean[ $model ] = $choice;
		}
		update_option( self::OPTION, $clean, false );
		// A save is made from the id-keyed page, so nothing is left to copy.
		update_option( self::MIGRATED, AUN_APP_API_VERSION, false );
	}

	/**
	 * Normalise a model name into the map's key.
	 *
	 * @param string $model Raw model name.
	 * @return string
	 */
	public static function key( $model ) {
		if ( class_exists( 'AUN_App_Projectors' ) ) {
			return AUN_App_Projectors::normalise_model( $model );
		}
		// Only reachable if the planner class is somehow absent; keeps the
		// admin page usable rather than fataling.
		return trim( strtolower( preg_replace( '/[^a-z0-9 ]/i', '', (string) $model ) ) );
	}

	/**
	 * Where this model's filter is.
	 *
	 * @param string $model Model name as the device reports it.
	 * @return string one of CHOICES, or 'unknown' when not configured
	 */
	public static function location( $model ) {
		$key = self::key( $model );
		if ( '' === $key ) {
			return 'unknown';
		}
		$map = self::by_title( self::map() );
		if ( isset( $map[ $key ] ) ) {
			return $map[ $key ];
		}

		// The setting is saved under the website title ("u002 pro dustproof tof
		// laser auto focus 4k support") while a device says "u002 pro". A title
		// that BEGINS with the device's model counts — but only when it picks out
		// one model: "a005" must never take "a005 pro"'s setting.
		$variant = array( 'pro', 'max', 'plus', 'lite', 'mini', 'ultra', 'se', 'air', 'neo' );
		$found   = array();
		foreach ( $map as $k => $v ) {
			if ( 0 !== strpos( $k . ' ', $key . ' ' ) ) {
				continue;
			}
			$next = strtok( trim( substr( $k, strlen( $key ) ) ), ' ' );
			if ( false !== $next && in_array( $next, $variant, true ) ) {
				continue; // a different model in the same family
			}
			$found[ $v ] = true;
		}
		if ( 1 === count( $found ) ) {
			return (string) key( $found );
		}

		// Not configured. ⚠️ Deliberately 'unknown' and NOT a guess: the app
		// draws a projector without pointing at a face and says "check the back
		// or the underside", which is honest. Defaulting to 'back' would be
		// right about half the range and confidently wrong about the rest.
		return 'unknown';
	}

	/**
	 * Should this model get dust-filter reminders at all?
	 *
	 * ⚠️ Unconfigured models DO get them. The reminder predates this setting
	 * and every model in the range that has a filter needs it; going silent for
	 * anything an admin has not touched yet would quietly switch off a live
	 * feature for the whole catalogue the moment this ships.
	 *
	 * @param string $model Model name.
	 * @return bool
	 */
	public static function reminders_enabled( $model ) {
		return 'none' !== self::location( $model );
	}

	/**
	 * Where THIS DEVICE's filter is — found through its website product.
	 *
	 * ⚠️ Use this, not location($model), wherever a device is at hand. The
	 * setting belongs to a website product; a device carries the model as it
	 * was registered. The device is resolved exactly, the way the planner does
	 * it — serial → SKU, then the ERP product id — and only then by name.
	 *
	 * @param array $device serial, model, model_id, erp_product_id, sku (any of them).
	 * @return string one of CHOICES, or 'unknown'
	 */
	public static function location_for( array $device ) {
		$map = self::map();
		if ( empty( $map ) ) {
			return 'unknown';
		}
		if ( class_exists( 'AUN_App_Projectors' ) ) {
			// Every projector product, discontinued ones too: an owner's
			// projector keeps its setting when the model leaves the shop (the
			// Dust filters page keeps listing a discontinued model's row).
			$models = (array) AUN_App_Projectors::all_models();
			$why    = '';
			$pid    = (int) AUN_App_Projectors::product_for_device( $device, false, $why, $models );
			if ( $pid > 0 ) {
				foreach ( $models as $p ) {
					if ( (int) ( $p['id'] ?? 0 ) === $pid ) {
						$v = self::for_product( $map, $pid, (string) ( $p['name'] ?? '' ) );
						if ( null !== $v ) {
							return $v;
						}
						break;
					}
				}
			}
		}
		return self::location( (string) ( $device['model'] ?? '' ) );
	}

	/** Should THIS DEVICE get dust-filter reminders? See location_for(). */
	public static function reminders_enabled_for( array $device ) {
		return 'none' !== self::location_for( $device );
	}
}

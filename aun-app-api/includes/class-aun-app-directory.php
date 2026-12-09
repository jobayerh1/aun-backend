<?php
/**
 * Step A6 (1.122.0): the warranty plugin's shop list (wp_slb_distributors) and model list
 * (wp_slb_products) fill themselves from the ERP once a day, instead of being typed by hand.
 *
 * Source: GET /api/app-lookup/directory on the ERP (dealer-group contacts + the projector
 * category's products), with the ERP connection from AUN App → Settings.
 *
 * ⚠️ Design: the lists are FILLED, never re-keyed or rebuilt. Each row keeps its id,
 * because the registrations, serials, the app's model_id and every firmware / manual /
 * help entry point at those ids. So:
 *  - a row is matched by its ERP id (erp_customer_id / erp_product_id); a row with no ERP
 *    id yet is linked when its name is the ERP name (same text, case ignored);
 *  - a matched row only gets what it is MISSING (address, code); a name is never changed
 *    (registrations compare the model / shop name typed at the time);
 *  - nothing is ever deleted; an ERP entry marked inactive is never added;
 *  - a new projector model is added only when the website has a product for one of its
 *    SKUs (keeps accessories filed in the same ERP category out of the warranty form),
 *    named with the website's "App name" (step A3), else the ERP name.
 * ERP down or not configured: nothing changes, and the result says why.
 *
 * @package AUN_App_API
 */

defined( 'ABSPATH' ) || exit;

class AUN_App_Directory {

	const OPTION = 'aun_app_erp_directory_last';
	const HOOK   = 'aun_app_erp_directory_fill';

	/** The ERP product category holding the projectors (AUN App → Settings, default 1). */
	public static function category_id() {
		$o = aun_app_api_get_options();
		$c = isset( $o['erp_projector_category_id'] ) ? (int) $o['erp_projector_category_id'] : 1;
		return $c > 0 ? $c : 1;
	}

	/** Both lists exist (the warranty plugin is installed). */
	public static function available() {
		global $wpdb;
		foreach ( array( 'slb_distributors', 'slb_products' ) as $t ) {
			$t = $wpdb->prefix . $t;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The ERP-id columns. slb-erp-sync used to add them; it is being retired (step A7),
	 * so they are added here too when missing. Safe to call every run.
	 */
	public static function ensure_columns() {
		global $wpdb;
		$d = $wpdb->prefix . 'slb_distributors';
		$p = $wpdb->prefix . 'slb_products';
		if ( ! in_array( 'erp_customer_id', (array) $wpdb->get_col( "SHOW COLUMNS FROM $d" ), true ) ) {
			$wpdb->query( "ALTER TABLE $d ADD COLUMN erp_customer_id bigint(20) DEFAULT NULL" );
		}
		if ( ! in_array( 'erp_product_id', (array) $wpdb->get_col( "SHOW COLUMNS FROM $p" ), true ) ) {
			$wpdb->query( "ALTER TABLE $p ADD COLUMN erp_product_id bigint(20) DEFAULT NULL" );
		}
	}

	/** Daily job (and the "Fill now" button). */
	public static function run() {
		$out = self::fill();
		update_option( self::OPTION, $out, false );
		return $out;
	}

	/** Settings page button. */
	public static function fill_now() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aun_app_directory_fill' );
		$r = self::run();
		wp_safe_redirect( add_query_arg( 'aun_dir', $r['ok'] ? 'ok' : 'err', wp_get_referer() ?: admin_url() ) );
		exit;
	}

	/**
	 * @param array|null $data Test seam: a directory answer instead of asking the ERP.
	 * @return array{ok:bool,at:string,error:string,dealers_added:int,dealers_linked:int,dealers_filled:int,models_added:int,models_linked:int,skipped:array}
	 */
	public static function fill( $data = null ) {
		$out = array(
			'ok' => false, 'at' => current_time( 'mysql' ), 'error' => '',
			'dealers_added' => 0, 'dealers_linked' => 0, 'dealers_filled' => 0,
			'models_added' => 0, 'models_linked' => 0, 'skipped' => array(),
		);
		if ( ! self::available() ) {
			$out['error'] = 'The warranty plugin\'s lists are not installed.';
			return $out;
		}
		if ( null === $data ) {
			$data = AUN_App_ERP::directory( self::category_id() );
		}
		if ( is_wp_error( $data ) ) {
			$out['error'] = $data->get_error_message();
			return $out;
		}
		if ( ! is_array( $data ) || ! isset( $data['dealers'], $data['products'] ) ) {
			$out['error'] = 'The ERP sent an unexpected answer (is the ERP updated with step A6?).';
			return $out;
		}
		self::ensure_columns();
		self::fill_dealers( (array) $data['dealers'], $out );
		self::fill_models( (array) $data['products'], $out );
		$out['skipped'] = array_slice( $out['skipped'], 0, 30 );
		$out['ok']      = true;
		return $out;
	}

	private static function fill_dealers( array $dealers, array &$out ) {
		global $wpdb;
		$t = $wpdb->prefix . 'slb_distributors';
		foreach ( $dealers as $d ) {
			$cid  = isset( $d['contact_id'] ) ? (int) $d['contact_id'] : 0;
			$name = mb_substr( trim( sanitize_text_field( (string) ( $d['name'] ?? '' ) ) ), 0, 191 );
			if ( $cid <= 0 || '' === $name ) {
				continue;
			}
			$addr = mb_substr( trim( sanitize_text_field( (string) ( $d['address'] ?? '' ) ) ), 0, 255 );
			$code = mb_substr( trim( sanitize_text_field( (string) ( $d['code'] ?? '' ) ) ), 0, 100 );

			$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, name, address, code, erp_customer_id FROM $t WHERE erp_customer_id = %d ORDER BY id ASC LIMIT 1", $cid ) );
			if ( ! $row ) {
				$same = $wpdb->get_row( $wpdb->prepare( "SELECT id, name, address, code, erp_customer_id FROM $t WHERE LOWER(name) = LOWER(%s) LIMIT 1", $name ) );
				if ( $same && (int) $same->erp_customer_id > 0 ) {
					if ( empty( $d['active'] ) ) {
						continue; // an inactive namesake: nothing to add, nothing to report
					}
					// The name belongs to another ERP contact: two ERP shops with one name.
					$out['skipped'][] = 'Shop "' . $name . '" (ERP contact ' . $cid . '): the name is already used by ERP contact ' . (int) $same->erp_customer_id . '.';
					continue;
				}
				if ( $same ) {
					$wpdb->update( $t, array( 'erp_customer_id' => $cid ), array( 'id' => (int) $same->id ) );
					$out['dealers_linked']++;
					$row = $same;
				} elseif ( ! empty( $d['active'] ) ) {
					$wpdb->insert( $t, array( 'name' => $name, 'address' => '' !== $addr ? $addr : null, 'code' => '' !== $code ? $code : null, 'erp_customer_id' => $cid ) );
					if ( $wpdb->insert_id ) {
						$out['dealers_added']++;
					}
					continue;
				} else {
					continue;
				}
			}
			$fill = array();
			if ( '' !== $addr && '' === trim( (string) $row->address ) ) {
				$fill['address'] = $addr;
			}
			if ( '' !== $code && '' === trim( (string) $row->code ) ) {
				$fill['code'] = $code;
			}
			if ( $fill ) {
				$wpdb->update( $t, $fill, array( 'id' => (int) $row->id ) );
				$out['dealers_filled']++;
			}
		}
	}

	private static function fill_models( array $products, array &$out ) {
		global $wpdb;
		$t = $wpdb->prefix . 'slb_products';
		foreach ( $products as $p ) {
			$pid  = isset( $p['product_id'] ) ? (int) $p['product_id'] : 0;
			$erpn = mb_substr( trim( sanitize_text_field( (string) ( $p['name'] ?? '' ) ) ), 0, 191 );
			if ( $pid <= 0 || '' === $erpn ) {
				continue;
			}
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE erp_product_id = %d LIMIT 1", $pid ) ) ) {
				continue; // already linked: never renamed
			}
			$skus = array_values( array_filter( array_map( 'strval', array_merge( (array) ( $p['variation_skus'] ?? array() ), array( (string) ( $p['sku'] ?? '' ) ) ) ) ) );
			$web  = '';
			foreach ( $skus as $s ) {
				if ( function_exists( 'wc_get_product_id_by_sku' ) && wc_get_product_id_by_sku( $s ) ) {
					$web = AUN_App_Projectors::app_name( $s );
					break;
				}
			}
			// A row typed by hand: linked when its name is the ERP name or the website name.
			foreach ( array_unique( array_filter( array( $erpn, $web ) ) ) as $n ) {
				$same = $wpdb->get_row( $wpdb->prepare( "SELECT id, erp_product_id FROM $t WHERE LOWER(name) = LOWER(%s) LIMIT 1", $n ) );
				if ( $same && (int) $same->erp_product_id <= 0 ) {
					$wpdb->update( $t, array( 'erp_product_id' => $pid ), array( 'id' => (int) $same->id ) );
					$out['models_linked']++;
					continue 2;
				}
			}
			if ( empty( $p['active'] ) ) {
				continue;
			}
			if ( '' === $web ) {
				$out['skipped'][] = 'Model "' . $erpn . '" (ERP product ' . $pid . '): no website product has its SKU, so it was not added.';
				continue;
			}
			$name = mb_substr( $web, 0, 191 );
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE LOWER(name) = LOWER(%s) LIMIT 1", $name ) ) ) {
				$out['skipped'][] = 'Model "' . $name . '" (ERP product ' . $pid . '): the name is already used by another ERP product.';
				continue;
			}
			$wpdb->insert( $t, array( 'name' => $name, 'erp_product_id' => $pid ) );
			if ( $wpdb->insert_id ) {
				$out['models_added']++;
			}
		}
	}
}

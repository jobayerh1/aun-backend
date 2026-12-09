<?php
/**
 * Product mapping health (1.120.0): one page that shows whether every
 * projector can be traced to ONE product, by id and SKU, across the places
 * that hold product data.
 *
 * The ERP product (its id + SKU) is the source. Two lists copy it:
 *  - the warranty plugin's models (wp_slb_products, linked by erp_product_id);
 *  - the website's WooCommerce products (SKUs on the product or its
 *    variations, plus the _aun_erp_product_id meta).
 * Every app service — remote, dust filter, Help tab, firmware, rewards —
 * finds a customer's projector through those links. When a link is missing,
 * the app either shows nothing (no Remote button, generic help) or, in the
 * few places that still allow it, GUESSES by name. This page lists both, so
 * a gap is fixed in the ERP / product editor before a customer meets it.
 *
 * 1.120.5: the page can also FIX the one link that lives on the website —
 * each product's ERP product id (the `_aun_erp_product_id` meta, the same
 * value as the "ERP product ID" box in the product editor; one value, two
 * places to edit it). An editable column in section 1, and a one-click
 * "Link" on a problem row whose website product is unambiguous. Nothing here
 * ever writes to the ERP. Everything else on the page only reads.
 *
 * @package AUN_App_API
 */

defined( 'ABSPATH' ) || exit;

class AUN_App_Mapping {

	/**
	 * Everything the page shows, computed once.
	 *
	 * @return array{products:array,orphans:array,devices:array,regs:array,problems:int}
	 */
	public static function report() {
		global $wpdb;

		$models   = class_exists( 'AUN_App_Projectors' ) ? (array) AUN_App_Projectors::all_models() : array();
		$has_slb  = class_exists( 'AUN_App_Warranty' ) && AUN_App_Warranty::available();
		$problems = 0;

		// Warranty models, by ERP id.
		$slb_by_erp = array();
		$slb_rows   = array();
		if ( $has_slb ) {
			$t    = AUN_App_Warranty::t_prods();
			$cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM $t" );
			$sel  = in_array( 'erp_product_id', $cols, true ) ? 'id, name, erp_product_id' : 'id, name, 0 AS erp_product_id';
			$slb_rows = (array) $wpdb->get_results( "SELECT $sel FROM $t ORDER BY name ASC" );
			foreach ( $slb_rows as $r ) {
				if ( (int) $r->erp_product_id > 0 ) {
					$slb_by_erp[ (int) $r->erp_product_id ][] = $r;
				}
			}
		}

		// SKU → products using it (a SKU on two products is ambiguous).
		$sku_users = array();
		foreach ( $models as $p ) {
			foreach ( (array) ( $p['skus'] ?? array() ) as $sku ) {
				$k = strtolower( trim( (string) $sku ) );
				if ( '' !== $k ) {
					$sku_users[ $k ][ (int) $p['id'] ] = true;
				}
			}
		}

		// 1. Website products.
		$products = array();
		$web_erp  = array();
		foreach ( $models as $p ) {
			$pid    = (int) ( $p['id'] ?? 0 );
			$erp    = (int) ( $p['erp_id'] ?? 0 );
			$skus   = array_values( array_filter( array_map( 'trim', (array) ( $p['skus'] ?? array() ) ) ) );
			$issues = array();
			if ( ! $skus ) {
				$issues[] = 'No SKU — give this website product (or its colour variations) the SKU the ERP sells it by';
			}
			foreach ( $skus as $sku ) {
				if ( count( $sku_users[ strtolower( $sku ) ] ?? array() ) > 1 ) {
					$issues[] = 'SKU ' . $sku . ' is also on another product';
				}
			}
			if ( $erp < 1 && ! $skus ) {
				$issues[] = 'No ERP product id either — nothing links it to a sale';
			}
			$slb = $erp > 0 ? ( $slb_by_erp[ $erp ] ?? array() ) : array();
			if ( $erp > 0 ) {
				$web_erp[ $erp ] = true;
			}
			if ( $has_slb && $erp > 0 && ! $slb ) {
				$issues[] = 'No warranty model carries ERP id ' . $erp . ' (firmware, manuals and Help are keyed on it)';
			}
			if ( count( $slb ) > 1 ) {
				$issues[] = count( $slb ) . ' warranty models share ERP id ' . $erp;
			}
			$problems += count( $issues );
			$products[] = array(
				'id'           => $pid,
				'name'         => (string) ( $p['name'] ?? '' ),
				'skus'         => $skus,
				'erp'          => $erp,
				'slb'          => $slb ? (string) $slb[0]->name . ' (#' . (int) $slb[0]->id . ')' : '',
				'discontinued' => ! empty( $p['discontinued'] ),
				'issues'       => $issues,
			);
		}

		// 2. Warranty models no website product answers to.
		$orphans = array();
		foreach ( $slb_rows as $r ) {
			$why = '';
			$pid = class_exists( 'AUN_App_Projectors' )
				? (int) AUN_App_Projectors::product_for_device( array( 'model_id' => (int) $r->id ), false, $why, $models )
				: 0;
			if ( $pid > 0 ) {
				continue;
			}
			$sku = class_exists( 'AUN_App_Projectors' ) ? AUN_App_Projectors::sku_for_model( (int) $r->id ) : '';
			if ( (int) $r->erp_product_id < 1 ) {
				$why = 'Has no ERP product id';
			} elseif ( '' !== $sku ) {
				$why = 'The ERP sells it as SKU ' . $sku . ', and no website product has that SKU.' . self::sku_hint( $sku, $models, (int) $r->erp_product_id );
			} else {
				$n_ser = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . AUN_App_Warranty::t_serials() . ' WHERE product_id = %d', (int) $r->id ) );
				$why   = self::backfill_fix( (int) $r->erp_product_id, $n_ser );
			}
			$link      = ( (int) $r->erp_product_id > 0 && '' !== $sku ) ? self::near_product( $sku, $models ) : array();
			$orphans[] = array(
				'id'        => (int) $r->id,
				'name'      => (string) $r->name,
				'erp'       => (int) $r->erp_product_id,
				'sku'       => $sku,
				'why'       => $why,
				'link_pid'  => (int) ( $link['id'] ?? 0 ),
				'link_name' => (string) ( $link['name'] ?? '' ),
			);
		}
		$problems += count( $orphans );

		// 3. Customers' devices that reach a product only by NAME (or not at all).
		$devices = array();
		$t_dev   = aun_app_api_devices_table();
		$dcols   = (array) $wpdb->get_col( "SHOW COLUMNS FROM $t_dev" );
		$sku_sel = in_array( 'product_sku', $dcols, true ) ? 'product_sku' : "''";
		$groups  = (array) $wpdb->get_results(
			"SELECT model, erp_product_id, $sku_sel AS sku, MIN(serial) AS serial, COUNT(*) AS n
			 FROM $t_dev GROUP BY model, erp_product_id, $sku_sel ORDER BY n DESC LIMIT 200"
		);
		foreach ( $groups as $g ) {
			$device = array(
				'serial'         => (string) $g->serial,
				'model'          => (string) $g->model,
				'erp_product_id' => (int) $g->erp_product_id,
				'sku'            => (string) $g->sku,
			);
			$why = '';
			$pid = class_exists( 'AUN_App_Projectors' )
				? (int) AUN_App_Projectors::product_for_device( $device, false, $why, $models )
				: 0;
			if ( $pid > 0 ) {
				continue;
			}
			$guess = class_exists( 'AUN_App_Projectors' ) ? (int) AUN_App_Projectors::match_model( (string) $g->model ) : 0;
			$link  = ( (int) $g->erp_product_id > 0 && '' !== (string) $g->sku ) ? self::near_product( (string) $g->sku, $models ) : array();
			$devices[] = array(
				'link_pid'  => (int) ( $link['id'] ?? 0 ),
				'link_name' => (string) ( $link['name'] ?? '' ),
				'model' => (string) $g->model,
				'erp'   => (int) $g->erp_product_id,
				'sku'   => (string) $g->sku,
				'n'     => (int) $g->n,
				'guess' => $guess > 0 ? (string) get_the_title( $guess ) : '',
				'fix'   => '' !== (string) $g->sku
					? 'No website product has SKU ' . (string) $g->sku . '.' . self::sku_hint( (string) $g->sku, $models, (int) $g->erp_product_id )
					: 'No SKU is stored for this sale yet. The app copies it from the ERP at the next daily check (within a day). If the row is still here tomorrow, type ' . ( (int) $g->erp_product_id > 0 ? (int) $g->erp_product_id : 'its ERP product id' ) . ' as the ERP product ID of its website product in section 1 and click Save.',
			);
		}
		$problems += count( $devices );

		// 4. Registrations whose model is known only by its typed name.
		$regs = array();
		if ( $has_slb ) {
			$t_regs = AUN_App_Warranty::t_regs();
			$t_ser  = AUN_App_Warranty::t_serials();
			$rows   = (array) $wpdb->get_results(
				"SELECT r.product_model AS model, COUNT(*) AS n
				 FROM $t_regs r LEFT JOIN $t_ser s ON s.serial = r.serial
				 WHERE r.status IN ('approved','pending') AND ( s.product_id IS NULL OR s.product_id = 0 )
				 GROUP BY r.product_model ORDER BY n DESC LIMIT 100"
			);
			foreach ( $rows as $r ) {
				$regs[] = array(
					'model' => (string) $r->model,
					'n'     => (int) $r->n,
					'found' => AUN_App_Warranty::resolve_model_id( (string) $r->model ) > 0,
				);
			}
			// Informational: these resolve by the warranty model's exact name,
			// which is the list the customer picked from. Counted only when the
			// name matches no warranty model at all.
			foreach ( $regs as $r ) {
				if ( ! $r['found'] ) {
					$problems++;
				}
			}
		}

		return array(
			'products' => $products,
			'orphans'  => $orphans,
			'devices'  => $devices,
			'regs'     => $regs,
			'problems' => $problems,
		);
	}

	/**
	 * Explain a SKU the website does not have, and give the fix — always on
	 * the WEBSITE side. ⛔ Owner rule (2026-12-09): never tell anyone to edit
	 * an ERP SKU for this. A Variable ERP product has a main SKU
	 * (APB-U002-PRO) and colour SKUs (APB-U002-PRO-SLV); the two must never
	 * be the same, and the ERP's lookups send the MAIN one. The exact,
	 * website-side link is the product's "ERP product ID" box.
	 * Display only: matching never guesses from the SKU's shape.
	 *
	 * @param string $sku    The ERP's SKU.
	 * @param array  $models AUN_App_Projectors::all_models().
	 * @param int    $erp    The ERP product id the sale was for (0 = unknown).
	 * @return string ' …' or ''.
	 */
	private static function sku_hint( $sku, $models, $erp = 0 ) {
		$sku  = strtolower( trim( (string) $sku ) );
		$near = array();
		$name = '';
		if ( '' === $sku ) {
			return '';
		}
		foreach ( $models as $p ) {
			foreach ( (array) ( $p['skus'] ?? array() ) as $web ) {
				$w = strtolower( trim( (string) $web ) );
				if ( '' !== $w && ( 0 === strpos( $w, $sku . '-' ) || 0 === strpos( $sku, $w . '-' ) ) ) {
					$near[] = trim( (string) $web ) . ' (' . (string) ( $p['name'] ?? '' ) . ')';
					$name   = (string) ( $p['name'] ?? '' );
				}
			}
		}
		$near = array_values( array_unique( $near ) );
		if ( ! $near ) {
			return ' Give its website product (or the right colour variation) exactly this SKU: a website-side change, the ERP stays as it is. '
				. 'Only if that is not possible, type ' . ( (int) $erp > 0 ? (int) $erp : 'its ERP product id' ) . ' as the ERP product ID of that website product in section 1 and click Save.';
		}
		return ' The website has ' . implode( ' / ', $near )
			. ': most likely this is the ERP main SKU of a product with colour variations. Leave the ERP as it is.'
			. self::erp_box_fix( $erp, 1 === count( $near ) ? $name : '' );
	}

	/**
	 * The website-side fix: type the ERP product id into the product's box.
	 *
	 * @param int    $erp  ERP product id (0 = unknown).
	 * @param string $name Website product name, when known.
	 * @return string
	 */
	private static function erp_box_fix( $erp, $name ) {
		$where = '' !== $name ? $name : 'its website product';
		if ( (int) $erp > 0 ) {
			return ' Fix here: type ' . (int) $erp . ' as the ERP product ID of ' . $where . ' in section 1 above and click Save (or use the Link button when it shows).';
		}
		return ' Fix here: type its ERP product id as the ERP product ID of ' . $where . ' in section 1 above and click Save.';
	}

	/**
	 * Advice for a warranty model no website product answers to because its
	 * dealer-stock serials carry no SKU. Three cases, told apart by data:
	 *  - no serial listed at all: harmless, clears with the first dealer sale;
	 *  - serials listed, no Backfill yet (or SLB ERP Sync older than 1.1.2):
	 *    run the Backfill first, it copies the SKU from the ERP;
	 *  - a Backfill already ran and still no SKU: the serials predate the ERP
	 *    (inFlow era / added by hand), so link the MODEL by its ERP id (exact).
	 * Live 2026-12-09: the Backfill cleared A005 White, A005 Pro, A32, U002;
	 * U001 (ERP 14) stayed — the third case.
	 *
	 * @param int $erp       The warranty model's ERP product id.
	 * @param int $n_serials How many slb_serials rows the model has.
	 * @return string
	 */
	private static function backfill_fix( $erp, $n_serials = 0 ) {
		$erp = (int) $erp;
		$box = $erp > 0 ? 'type ' . $erp . ' as the ERP product ID of its website product in section 1 and click Save' : 'type its ERP product id as the ERP product ID of its website product in section 1 and click Save';
		if ( (int) $n_serials < 1 ) {
			return 'No dealer-stock serial is listed for this model yet, so there is nothing to read a SKU from. '
				. 'Harmless: units bought directly are matched by their own sale, and this row clears itself with the model\'s first dealer sale. '
				. 'To link it now anyway, ' . $box . '.';
		}
		$ver  = self::sync_version();
		$need = '' !== $ver && version_compare( $ver, '1.1.2', '<' )
			? ' Update SLB ERP Sync to 1.1.2 or later first (you have ' . $ver . '; older versions never fill in a missing SKU).'
			: '';
		$opts = get_option( 'slb_sync_settings', array() );
		$last = is_array( $opts ) ? trim( (string) ( $opts['last_backfill_ts'] ?? '' ) ) : '';
		$head = 'Its ' . (int) $n_serials . ' dealer-stock serial' . ( 1 === (int) $n_serials ? ' has' : 's have' ) . ' no SKU stored, so the app cannot match the model to a website product.';
		if ( '' !== $last && '' === $need ) {
			return $head . ' A Backfill already ran (' . $last . ') and found no SKU for them in the ERP: they are older than the ERP or were added by hand. '
				. 'Link the model instead: ' . $box . ' (exact; it also covers these old serials). '
				. 'If you ran the Backfill from a later date than your ERP go-live, run it once more from the go-live date first.';
		}
		return $head . $need . ' Fix: SLB Warranty → ERP Sync → Run Backfill from your ERP go-live date; it copies each serial\'s SKU from the ERP. '
			. 'If the row is still here afterwards, the serials are older than the ERP or were added by hand: then ' . $box . '.';
	}

	/** Installed SLB ERP Sync version, or '' when it is not installed. */
	private static function sync_version() {
		if ( ! function_exists( 'get_plugins' ) && is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			return '';
		}
		foreach ( (array) get_plugins() as $data ) {
			if ( 'SLB ERP Sync' === trim( (string) ( $data['Name'] ?? '' ) ) ) {
				return trim( (string) ( $data['Version'] ?? '' ) );
			}
		}
		return '';
	}

	/**
	 * The ONE website product whose SKU is this ERP SKU plus or minus a colour
	 * ending — only to OFFER a one-click link the admin confirms. Matching
	 * itself never uses this. Nothing is offered when two products qualify,
	 * or when the product already carries another ERP id (that is changed in
	 * section 1 by hand, never by a button).
	 *
	 * @param string $sku    The ERP's SKU.
	 * @param array  $models AUN_App_Projectors::all_models().
	 * @return array{id:int,name:string}|array{}
	 */
	private static function near_product( $sku, $models ) {
		$sku  = strtolower( trim( (string) $sku ) );
		$hits = array();
		if ( '' === $sku ) {
			return array();
		}
		foreach ( $models as $p ) {
			foreach ( (array) ( $p['skus'] ?? array() ) as $web ) {
				$w = strtolower( trim( (string) $web ) );
				if ( '' !== $w && ( 0 === strpos( $w, $sku . '-' ) || 0 === strpos( $sku, $w . '-' ) ) ) {
					$hits[ (int) $p['id'] ] = $p;
				}
			}
		}
		if ( 1 !== count( $hits ) ) {
			return array();
		}
		$p = reset( $hits );
		if ( (int) ( $p['erp_id'] ?? 0 ) > 0 ) {
			return array();
		}
		return array( 'id' => (int) $p['id'], 'name' => (string) ( $p['name'] ?? '' ) );
	}

	/**
	 * Apply a save from the page. Pure (no nonce, no redirect) so it can be
	 * tested; save() does the checks around it.
	 *
	 * Writes ONLY the website product meta `_aun_erp_product_id`, and only for
	 * projector products this page lists, and only where the value changed.
	 * Refuses the whole save when it would give two products the same ERP id
	 * (the app could then not tell them apart).
	 *
	 * @param array $post Unslashed $_POST.
	 * @return array{0:string,1:string} [ 'success'|'error'|'info', message ]
	 */
	public static function apply( $post ) {
		if ( ! class_exists( 'AUN_App_Projectors' ) ) {
			return array( 'error', 'The product list is not available.' );
		}
		$names   = array();
		$current = array();
		foreach ( (array) AUN_App_Projectors::all_models() as $p ) {
			$pid             = (int) ( $p['id'] ?? 0 );
			$names[ $pid ]   = (string) ( $p['name'] ?? '' );
			$current[ $pid ] = (int) AUN_App_Projectors::erp_id_of( $pid );
		}
		$want = $current;
		if ( isset( $post['link_pid'] ) ) {
			$pid = absint( $post['link_pid'] );
			$erp = absint( $post['link_erp'] ?? 0 );
			if ( ! isset( $names[ $pid ] ) || $erp < 1 ) {
				return array( 'error', 'Nothing linked: that product or ERP id is not valid.' );
			}
			if ( $current[ $pid ] > 0 && $current[ $pid ] !== $erp ) {
				return array( 'error', 'Nothing linked: ' . $names[ $pid ] . ' already has ERP product ID ' . $current[ $pid ] . '. Change it in section 1 if that is wrong.' );
			}
			$want[ $pid ] = $erp;
		} else {
			foreach ( (array) ( $post['erp'] ?? array() ) as $pid => $v ) {
				$pid = (int) $pid;
				if ( ! isset( $names[ $pid ] ) ) {
					continue;
				}
				$v = trim( (string) $v );
				if ( '' !== $v && ! ctype_digit( $v ) ) {
					return array( 'error', 'Not saved: "' . $v . '" for ' . $names[ $pid ] . ' is not a number.' );
				}
				$want[ $pid ] = (int) $v;
			}
		}
		// App names (step A3, 1.122.0): the short model name the app shows. Stored on the
		// website product (meta _aun_app_name); empty = the product title.
		$name_set = array();
		if ( ! isset( $post['link_pid'] ) ) {
			foreach ( (array) ( $post['app_name'] ?? array() ) as $pid => $v ) {
				$pid = (int) $pid;
				if ( ! isset( $names[ $pid ] ) ) {
					continue;
				}
				$v = mb_substr( trim( sanitize_text_field( (string) $v ) ), 0, 40 );
				if ( $v !== trim( (string) get_post_meta( $pid, AUN_App_Projectors::APP_NAME_META, true ) ) ) {
					$name_set[ $pid ] = $v;
				}
			}
		}
		$changed = array();
		foreach ( $want as $pid => $erp ) {
			if ( $erp !== $current[ $pid ] ) {
				$changed[ $pid ] = true;
			}
		}
		if ( ! $changed && ! $name_set ) {
			return array( 'info', 'Nothing changed.' );
		}
		// Two products on one ERP id — refuse, but only when this save causes it.
		$by_erp = array();
		foreach ( $want as $pid => $erp ) {
			if ( $erp > 0 ) {
				$by_erp[ $erp ][] = $pid;
			}
		}
		foreach ( $by_erp as $erp => $pids ) {
			if ( count( $pids ) > 1 && array_intersect_key( array_flip( $pids ), $changed ) ) {
				$who = array();
				foreach ( $pids as $pid ) {
					$who[] = $names[ $pid ];
				}
				return array( 'error', 'Not saved: ERP product ID ' . $erp . ' would be on two products (' . implode( ' and ', $who ) . '). One ERP product links to one website product.' );
			}
		}
		$done = array();
		foreach ( $name_set as $pid => $v ) {
			update_post_meta( $pid, AUN_App_Projectors::APP_NAME_META, $v );
			$done[] = $names[ $pid ] . ' → App name ' . ( '' !== $v ? '"' . $v . '"' : 'none (the product title is used)' );
		}
		foreach ( $changed as $pid => $unused ) {
			update_post_meta( $pid, '_aun_erp_product_id', $want[ $pid ] > 0 ? $want[ $pid ] : '' );
			$line = $names[ $pid ] . ' → ' . ( $want[ $pid ] > 0 ? $want[ $pid ] : 'none' );
			// erp_id_of() also reads an all-digit SKU as the ERP id; clearing the
			// box cannot remove that, so say so instead of claiming "none".
			$now = (int) AUN_App_Projectors::erp_id_of( $pid );
			if ( $now !== $want[ $pid ] ) {
				$line .= ' (it still counts as ' . $now . ', because its SKU is that number)';
			}
			$done[] = $line;
		}
		AUN_App_Projectors::flush();
		return array( 'success', 'Saved: ' . implode( '; ', $done ) . '. The app uses it straight away.' );
	}

	/** admin-post handler: checks, apply(), back to the page with a notice. */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You are not allowed to do this.' );
		}
		check_admin_referer( 'aun_app_mapping_save' );
		$res = self::apply( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		set_transient( 'aun_app_mapping_msg_' . get_current_user_id(), $res, 300 );
		wp_safe_redirect( admin_url( 'admin.php?page=aun-app-mapping' ) );
		exit;
	}

	/** One-click "Link" form (sections 2 and 3). */
	private static function link_button( $pid, $name, $erp ) {
		if ( (int) $pid < 1 || (int) $erp < 1 ) {
			return '';
		}
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:6px">'
			. '<input type="hidden" name="action" value="aun_app_mapping_save">'
			. wp_nonce_field( 'aun_app_mapping_save', '_wpnonce', true, false )
			. '<input type="hidden" name="link_pid" value="' . (int) $pid . '">'
			. '<input type="hidden" name="link_erp" value="' . (int) $erp . '">'
			. '<button type="submit" class="button button-primary">Link ERP ' . (int) $erp . ' to ' . esc_html( $name ) . '</button>'
			. '</form>';
	}

	/** The admin page. */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You are not allowed to see this page.' );
		}
		$r = self::report();

		if ( class_exists( 'AUN_App_Admin' ) ) {
			AUN_App_Admin::page_head( 'Product mapping', 'One product per projector: the ERP, the website and the warranty list linked up.', 'networking', true );
		} else {
			echo '<div class="wrap"><h1>Product mapping</h1>';
		}
		$key = 'aun_app_mapping_msg_' . get_current_user_id();
		$msg = get_transient( $key );
		if ( is_array( $msg ) && 2 === count( $msg ) ) {
			delete_transient( $key );
			echo '<div class="notice notice-' . esc_attr( (string) $msg[0] ) . ' is-dismissible"><p>' . esc_html( (string) $msg[1] ) . '</p></div>';
		}
		echo AUN_App_Product_Table::help( // phpcs:ignore WordPress.Security.EscapeOutput -- fixed copy
			'',
			'<p>Every projector a customer owns has to be traced to <strong>one product</strong>: the remote, dust-filter reminders, Help, firmware and Owner Rewards all use these links. '
			. 'The ERP product (its id and SKU) is the source; the website product and the warranty model both carry it. '
			. 'A row below is a link that is missing. Fix it right here: the ERP product ID column in section 1, or the Link button on a problem row. '
			. 'That model then works everywhere at once. This page never changes anything in the ERP.</p>'
			. '<p>The <strong>ERP product ID</strong> column is the same value as the ERP product ID box in the editor of each product (General tab): change it here or there. '
			. 'It is the number in the address bar of the ERP when you edit that product (portal&hellip;/products/<strong>64</strong>/edit). '
			. '<strong>Leave it empty when the row says OK:</strong> matching SKUs link every colour automatically (A005: three single ERP products, one website product with three colour variations of the same SKUs). '
			. 'Fill it only for a product that is <em>Variable</em> in the ERP (it sells by one main SKU the website does not have, like U002 Pro and U001 Pro). '
			. 'For a new colour: create it in the ERP as usual and give the website variation exactly the same SKU.</p>'
			. '<p>The <strong>App name</strong> column is the short model name the AUN Care app shows on the projector card of a customer (e.g. <em>U002 Pro</em>), max 40 characters. '
			. 'Empty = the product title. It counts for every colour of the product and for owners of hidden or discontinued models too, straight away.</p>',
			'mapping'
		);

		// Problems on discontinued products are counted apart: they are rarely worked on.
		$disc_problems = 0;
		$n_disc        = 0;
		$n_attn        = 0;
		foreach ( $r['products'] as $p ) {
			if ( $p['discontinued'] ) {
				$n_disc++;
				$disc_problems += count( $p['issues'] );
			}
			$n_attn += $p['issues'] ? 1 : 0;
		}
		$now_problems = (int) $r['problems'] - $disc_problems;
		if ( 0 === (int) $r['problems'] ) {
			echo '<div class="notice notice-success inline"><p><strong>Everything links up.</strong> No product, model or device below needs attention.</p></div>';
		} elseif ( 0 === $now_problems ) {
			echo '<div class="notice notice-success inline"><p><strong>Every current product links up.</strong> <span style="color:#646970">' . (int) $disc_problems . ' note' . ( 1 === $disc_problems ? '' : 's' ) . ' on discontinued products (in the folded group).</span></p></div>';
		} else {
			echo '<div class="notice notice-warning inline"><p><strong>' . $now_problems . ' thing' . ( 1 === $now_problems ? '' : 's' ) . ' to fix.</strong> Details per section below.'
				. ( $disc_problems > 0 ? ' <span style="color:#646970">Plus ' . (int) $disc_problems . ' on discontinued products (in the folded group).</span>' : '' ) . '</p></div>';
		}

		// 1.
		echo '<h2>1. Website projector products</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="aun_app_mapping_save">'
			. wp_nonce_field( 'aun_app_mapping_save', '_wpnonce', true, false );
		echo AUN_App_Product_Table::open( 'mapping', count( $r['products'] ) - $n_disc, $n_disc, $n_attn ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<table class="widefat"><thead><tr><th>Product</th><th>SKUs</th><th>ERP product ID</th><th>App name</th><th>Warranty model</th><th>Needs attention</th></tr></thead><tbody>';
		$head_done = false;
		foreach ( AUN_App_Product_Table::sort( $r['products'] ) as $p ) {
			if ( $p['discontinued'] && ! $head_done ) {
				echo AUN_App_Product_Table::group_head( $n_disc, 6 ); // phpcs:ignore WordPress.Security.EscapeOutput
				$head_done = true;
			}
			$app_name = trim( (string) get_post_meta( (int) $p['id'], AUN_App_Projectors::APP_NAME_META, true ) );
			echo '<tr' . AUN_App_Product_Table::row( $p['discontinued'], 'p' . (int) $p['id'], $p['name'] . ' ' . implode( ' ', $p['skus'] ) . ' ' . $app_name . ' ' . $p['slb'], (bool) $p['issues'] ) . '>'
				. '<td><a href="' . esc_url( (string) get_edit_post_link( $p['id'] ) ) . '">' . esc_html( $p['name'] ) . '</a>'
				. ( $p['discontinued'] ? AUN_App_Product_Table::badge() : '' ) . '</td>'
				. '<td>' . ( $p['skus'] ? '<code>' . implode( '</code><br><code>', array_map( 'esc_html', $p['skus'] ) ) . '</code>' : '<span style="color:#a7aaad">—</span>' ) . '</td>'
				. '<td><input type="number" min="0" step="1" style="width:90px" name="erp[' . (int) $p['id'] . ']" value="' . ( $p['erp'] > 0 ? (int) $p['erp'] : '' ) . '"></td>'
				. '<td><input type="text" maxlength="40" style="width:140px" name="app_name[' . (int) $p['id'] . ']" value="' . esc_attr( $app_name ) . '" placeholder="(product title)"></td>'
				. '<td>' . esc_html( '' !== $p['slb'] ? $p['slb'] : '—' ) . '</td>'
				. '<td>' . ( $p['issues'] ? '<span style="color:#b32d2e">' . implode( '<br>', array_map( 'esc_html', $p['issues'] ) ) . '</span>' : '<span style="color:#008a20">OK</span>' ) . '</td></tr>';
		}
		if ( ! $r['products'] ) {
			echo '<tr><td colspan="6"><em>No projector products found — check the product categories in AUN App → Settings.</em></td></tr>';
		}
		echo AUN_App_Product_Table::empty_row( 6 ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</tbody></table>';
		echo AUN_App_Product_Table::close(); // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $r['products'] ) {
			echo '<p><button type="submit" class="button button-primary">Save ERP product IDs and App names</button></p>';
			echo AUN_App_Product_Table::save_bar( 'Save ERP product IDs and App names' ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</form>';

		// 2.
		echo '<h2>2. Warranty models no website product answers to</h2>';
		if ( ! $r['orphans'] ) {
			echo '<p style="color:#008a20">None.</p>';
		} else {
			echo '<p style="max-width:820px">The app cannot place these models by their SKU. An owner of one gets no Remote button, no dust-filter picture and the generic Help answers, unless their own sale carries a SKU the website knows. '
				. 'The link is the SKU: most models have the SAME SKU in the ERP and on the website (APB-A005-GRY on both). '
				. 'A model with colour variations in the ERP is sent by its MAIN SKU, which no website product has; do not change the ERP for it. '
				. 'Link it here instead: the Link button below, or the <strong>ERP product ID</strong> column in section 1; exact and at once. '
				. 'A row that says no SKU is stored is different: run the ERP Sync Backfill first.</p>';
			echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Warranty model</th><th>ERP id</th><th>Why</th></tr></thead><tbody>';
			foreach ( $r['orphans'] as $o ) {
				echo '<tr><td>' . esc_html( $o['name'] ) . ' <span style="color:#777">#' . (int) $o['id'] . '</span></td><td>' . ( $o['erp'] > 0 ? (int) $o['erp'] : '—' ) . '</td><td>' . esc_html( $o['why'] ) . self::link_button( $o['link_pid'], $o['link_name'], $o['erp'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}

		// 3.
		echo '<h2>3. Directly bought projectors that match no product exactly</h2>';
		if ( ! $r['devices'] ) {
			echo '<p style="color:#008a20">None — every directly bought projector matches by SKU or ERP id.</p>';
		} else {
			echo '<p style="max-width:820px">These match only by their model <em>name</em>, or not at all. The remote and dust-filter settings never use a name guess, so these owners miss them until the link is made. '
				. 'The Fix column says what to do; Link or Save in section 1 works straight away.</p>';
			echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>Model (as sold)</th><th>ERP id</th><th>SKU</th><th>Devices</th><th>A name match would pick</th><th>Fix</th></tr></thead><tbody>';
			foreach ( $r['devices'] as $d ) {
				echo '<tr><td>' . esc_html( $d['model'] ) . '</td><td>' . ( $d['erp'] > 0 ? (int) $d['erp'] : '—' ) . '</td><td><code>' . esc_html( $d['sku'] ) . '</code></td><td>' . (int) $d['n'] . '</td><td>' . esc_html( '' !== $d['guess'] ? $d['guess'] : '— nothing' ) . '</td><td>' . esc_html( $d['fix'] ) . self::link_button( $d['link_pid'], $d['link_name'], $d['erp'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}

		// 4.
		echo '<h2>4. Registrations whose serial is not in the dealer stock sync</h2>';
		if ( ! $r['regs'] ) {
			echo '<p style="color:#008a20">None.</p>';
		} else {
			echo '<p style="max-width:820px">Their model comes from the name the customer picked. That is the warranty model list, so it is usually right; a row marked <strong>no match</strong> picked a name that is no longer in that list.</p>';
			echo '<table class="widefat striped" style="max-width:700px"><thead><tr><th>Model picked</th><th>Registrations</th><th>Warranty model</th></tr></thead><tbody>';
			foreach ( $r['regs'] as $g ) {
				echo '<tr><td>' . esc_html( $g['model'] ) . '</td><td>' . (int) $g['n'] . '</td><td>' . ( $g['found'] ? '<span style="color:#008a20">found by name</span>' : '<strong style="color:#b32d2e">no match</strong>' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '</div>';
	}
}

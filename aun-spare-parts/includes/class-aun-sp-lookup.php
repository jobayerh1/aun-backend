<?php
/**
 * Sales lookup + warranty calculation.
 *
 * A customer may have bought several times — some sales in the live ERP (Nov 2025
 * onward), some in the legacy inFlow archive (2019 -> Nov 2025). find_all() searches
 * BOTH, merges and de-duplicates, and returns every matching purchase newest-first
 * so the form can show a "which device?" chooser. Each match carries its computed
 * warranty.
 *
 * ⚠️ WHO OWNS THE PROJECTOR (0.50)
 * The ERP records a dealer sale under the DEALER. Reading that as the customer's own
 * purchase put the dealer's name, phone, address and purchase date on the customer's
 * form -- and sent the SMS to the dealer unless the customer pressed Change. So:
 *   1. A warranty registration wins: it holds the real owner and their real date.
 *      It is also what lets a dealer buyer be found by their phone number.
 *   2. A dealer sale with no registration comes back as kind='dealer': the model only,
 *      with every contact field EMPTY. The customer gives their own details, and the
 *      dealer's stay server-side for the admin. They never reach the browser.
 *   3. Anything else is the customer's own direct purchase, as before.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class AUN_SP_Lookup {

	/**
	 * True when the last ERP lookup could not get an answer (after its retry).
	 * Read by callers so "we could not ASK" is never reported to the customer as
	 * "you bought nothing".
	 */
	protected static $erp_unavailable = false;

	/** Registration states that still name a real owner ('rejected', 'duplicate', 'released' do not). */
	const OWNER_STATES = array( 'approved', 'pending', 'not_found', 'mismatch' );

	/** Shortest text searched as a serial: a partial number would match other people's sales. */
	const SERIAL_MIN = 6;

	public static function erp_unavailable() {
		return self::$erp_unavailable;
	}

	/**
	 * What a customer typed into the one search box: 'mobile', 'order' or 'serial'.
	 *
	 * Only a guess at where to look FIRST; find_all( 'auto' ) tries the others too,
	 * because a serial may look like an invoice number or the other way round.
	 */
	public static function detect( $query ) {
		$q = preg_replace( '/[\s\-]+/', '', trim( (string) $query ) );
		if ( preg_match( '/^(?:\+?88)?01[3-9]\d{8}$/', $q ) ) {
			return 'mobile';
		}
		// SO-006209 (inFlow), SLA000698 (UltimatePOS). AUN box serials are digits only.
		if ( preg_match( '/^[A-Za-z]{2,4}\/?\d{3,}$/', $q ) ) {
			return 'order';
		}
		return 'serial';
	}

	/** Numbers typed on a Bangla keyboard (০১৭…) as the digits every record is stored in. */
	public static function ascii_digits( $text ) {
		return strtr( (string) $text, array(
			'০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
			'৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
		) );
	}

	/** Invoice numbers as they are stored, however they were typed. */
	public static function normalize_order( $query ) {
		$q = strtoupper( preg_replace( '/\s+/', '', trim( (string) $query ) ) );
		return preg_match( '/^SO(\d+)$/', $q, $m ) ? 'SO-' . $m[1] : $q;
	}

	/**
	 * @return array { found:bool, matches:array<int, match> }
	 *   match = { source, order_number, model, purchase_date, customer_name, phone, address, warranty }
	 */
	public static function find_all( $search_by, $query ) {
		if ( 'auto' === $search_by ) {
			return self::find_auto( $query );
		}
		$search_by = in_array( $search_by, array( 'mobile', 'order', 'serial' ), true ) ? $search_by : 'mobile';
		$query     = trim( (string) $query );
		self::$erp_unavailable = false;
		if ( $query === '' ) {
			return array( 'found' => false, 'matches' => array() );
		}

		if ( 'mobile' === $search_by ) {
			$q = aun_sp_normalize_phone( $query );
		} elseif ( 'serial' === $search_by ) {
			// Serials are alphanumeric; keep letters (stripping them corrupted real
			// serials) and require a real length — a short "serial" would LIKE-match
			// half the ERP and let anyone enumerate customer purchases.
			$q = preg_replace( '/[^A-Za-z0-9]/', '', $query );
			if ( strlen( $q ) < self::SERIAL_MIN ) {
				return array( 'found' => false, 'matches' => array() );
			}
		} else {
			$q = self::normalize_order( $query );
		}
		if ( $q === '' ) {
			return array( 'found' => false, 'matches' => array() );
		}

		$sales = self::gather( $search_by, $q );

		// De-duplicate by order number (a sale in the Nov-2025 overlap could appear in
		// both sources); the ERP copy wins because it was added first.
		$seen    = array();
		$matches = array();
		foreach ( $sales as $sale ) {
			$dedupe = strtolower( trim( (string) ( $sale['order_number'] ?? '' ) ) );
			if ( $dedupe !== '' ) {
				if ( isset( $seen[ $dedupe ] ) ) {
					continue;
				}
				$seen[ $dedupe ] = true;
			}
			$matches[] = self::decorate( $sale );
		}

		// Newest purchase first.
		usort( $matches, function ( $a, $b ) {
			return strcmp( (string) $b['purchase_date'], (string) $a['purchase_date'] );
		} );

		return array(
			'found'           => ! empty( $matches ),
			'matches'         => $matches,
			// The ERP could not be asked. Any matches above came from the legacy
			// archive only, so the customer's recent purchases may be missing.
			'erp_unavailable' => self::$erp_unavailable,
		);
	}

	/**
	 * The one search box: start with what the text looks like, then try the other
	 * kinds of number before saying "not found". 'searched_as' records what it looked
	 * like, so the not-found message can talk about the right number.
	 */
	protected static function find_auto( $query ) {
		$query = self::ascii_digits( $query );
		$first = self::detect( $query );
		$tries = array(
			'mobile' => array( 'mobile', 'serial' ),
			'order'  => array( 'order', 'serial' ),
			'serial' => array( 'serial', 'order' ),
		);
		$r     = array( 'found' => false, 'matches' => array() );
		foreach ( $tries[ $first ] as $by ) {
			$r = self::find_all( $by, $query );
			// "We could not ask" must stay that way: a later try must not turn it into "no".
			if ( ! empty( $r['found'] ) || ! empty( $r['erp_unavailable'] ) ) {
				break;
			}
		}
		$r['searched_as'] = $first;
		return $r;
	}

	/** Every sale for this search, each already saying who owns the projector. */
	protected static function gather( $search_by, $q ) {
		if ( 'serial' === $search_by ) {
			// A registration names the real owner, so the dealer does not come into it.
			$regs = self::query_registrations( 'serial', $q );
			if ( $regs ) {
				return $regs;
			}
			$sales  = self::query_erp( 'serial', $q );
			$dealer = self::dealer_for_serial( $q, $sales );
			return $dealer ? array( self::dealer_sale( $q, $dealer, $sales ) ) : $sales;
		}

		// ERP first (authoritative for recent sales), then legacy.
		$sales = array_merge( self::query_erp( $search_by, $q ), self::query_legacy( $search_by, $q ) );

		if ( 'mobile' === $search_by ) {
			foreach ( self::query_registrations( 'mobile', $q ) as $reg ) {
				if ( ! self::same_device( $reg, $sales ) ) {
					$sales[] = $reg;
				}
			}
			return $sales;
		}

		// An invoice made out to a dealer is not the customer's own order.
		foreach ( $sales as $i => $sale ) {
			if ( self::is_dealer_name( $sale['customer_name'] ?? '' ) ) {
				$sales[ $i ] = self::dealer_sale( '', array(
					'name'    => (string) $sale['customer_name'],
					'date'    => (string) $sale['purchase_date'],
					'model'   => (string) $sale['model'],
					'invoice' => (string) $sale['order_number'],
				), array() );
			}
		}
		return $sales;
	}

	/** A warranty-plugin table, or '' on a site that does not run that plugin. */
	protected static function slb_table( $name ) {
		global $wpdb;
		static $known = array();
		if ( ! array_key_exists( $name, $known ) ) {
			$t              = $wpdb->prefix . 'slb_' . $name;
			$known[ $name ] = $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ? $t : '';
		}
		return $known[ $name ];
	}

	/** The models a customer can pick when we cannot find their sale: the warranty form's list. */
	public static function model_names() {
		global $wpdb;
		$t = self::slb_table( 'products' );
		return '' === $t ? array() : array_values( array_filter( array_map( 'strval', (array) $wpdb->get_col( "SELECT name FROM $t ORDER BY name ASC LIMIT 200" ) ) ) );
	}

	/**
	 * Devices registered through the warranty plugin or the app, by phone or serial.
	 *
	 * Registrations hold no address, so the form asks for one. A registration still
	 * under review counts as found, but its warranty is left for a person to confirm.
	 */
	protected static function query_registrations( $search_by, $q ) {
		global $wpdb;
		$t = self::slb_table( 'registrations' );
		if ( '' === $t ) {
			return array();
		}
		$states = "'" . implode( "','", self::OWNER_STATES ) . "'";
		$where  = 'serial' === $search_by
			? $wpdb->prepare( 'serial = %s', $q )
			: aun_sp_phone_where( 'phone', $q );
		$rows   = $wpdb->get_results( "SELECT * FROM $t WHERE $where AND status IN ($states) ORDER BY purchase_date DESC LIMIT 20" );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$date  = (string) $row->purchase_date;
			$out[] = array(
				'source'        => 'registered',
				'kind'          => 'own',
				'order_number'  => (string) $row->serial,
				'serial'        => (string) $row->serial,
				'model'         => (string) $row->product_model,
				'purchase_date' => $date,
				'customer_name' => (string) $row->customer_name,
				'phone'         => (string) $row->phone,
				'address'       => '',
				'dealer_name'   => (string) $row->dealer_name,
				'warranty'      => 'approved' === $row->status ? self::warranty( $date, (string) $row->serial ) : self::unconfirmed(),
			);
		}
		return $out;
	}

	/** True when a registration is the same projector as one of these purchases. */
	protected static function same_device( $reg, $sales ) {
		$key = function ( $model ) {
			return strtolower( preg_replace( '/[^a-z0-9]/i', '', str_ireplace( 'AUN', '', (string) $model ) ) );
		};
		foreach ( $sales as $sale ) {
			$days = abs( strtotime( (string) $sale['purchase_date'] ) - strtotime( (string) $reg['purchase_date'] ) ) / DAY_IN_SECONDS;
			if ( $key( $sale['model'] ) === $key( $reg['model'] ) && $days <= 45 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The dealer a serial was sold to, or null when it is not dealer stock.
	 *
	 * The ERP's customer group is the same test the app uses. The local serial table
	 * answers when the ERP cannot, and also holds stock older than the ERP.
	 */
	protected static function dealer_for_serial( $serial, $sales ) {
		global $wpdb;
		if ( class_exists( 'AUN_App_ERP' ) && AUN_App_ERP::configured() ) {
			$sale = AUN_App_ERP::lookup_serial( $serial );
			if ( is_array( $sale ) ) {
				if ( ! AUN_App_ERP::is_dealer_sale( $sale ) ) {
					return null;
				}
				return array(
					'name'       => (string) ( $sale['contact_name'] ?? '' ),
					'date'       => substr( (string) ( $sale['sale_date'] ?? '' ), 0, 10 ),
					'model'      => (string) ( $sale['product_name'] ?? '' ),
					'invoice'    => (string) ( $sale['invoice_no'] ?? '' ),
					// Kept for registering the unit: they name the shop and the model exactly.
					'contact_id' => (int) ( $sale['contact_id'] ?? 0 ),
					'product_id' => (int) ( $sale['product_id'] ?? 0 ),
				);
			}
		}

		$t = self::slb_table( 'serials' );
		if ( '' !== $t ) {
			$d   = self::slb_table( 'distributors' );
			$p   = self::slb_table( 'products' );
			$row = $wpdb->get_row( $wpdb->prepare(
				"SELECT s.shipped_date, d.name AS dealer, p.name AS model FROM $t s
				 LEFT JOIN $d d ON s.distributor_id = d.id LEFT JOIN $p p ON s.product_id = p.id
				 WHERE s.serial = %s LIMIT 1",
				$serial
			) );
			if ( $row ) {
				return array(
					'name'    => (string) $row->dealer,
					'date'    => (string) $row->shipped_date,
					'model'   => (string) $row->model,
					'invoice' => '',
				);
			}
		}

		// Neither could say, but the ERP sale may still be made out to a known dealer.
		foreach ( (array) $sales as $sale ) {
			if ( self::is_dealer_name( $sale['customer_name'] ?? '' ) ) {
				return array(
					'name'    => (string) $sale['customer_name'],
					'date'    => (string) $sale['purchase_date'],
					'model'   => (string) $sale['model'],
					'invoice' => (string) $sale['order_number'],
				);
			}
		}
		return null;
	}

	protected static function is_dealer_name( $name ) {
		global $wpdb;
		$t    = self::slb_table( 'distributors' );
		$name = trim( (string) $name );
		return '' !== $t && '' !== $name
			&& (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE LOWER(name) = LOWER(%s)", $name ) );
	}

	/** A dealer's stock as the form sees it: the model, and nothing about the dealer. */
	protected static function dealer_sale( $serial, $dealer, $sales ) {
		$first = $sales ? reset( $sales ) : array();
		return array(
			'source'        => 'dealer',
			'kind'          => 'dealer',
			'order_number'  => '' !== $dealer['invoice'] ? $dealer['invoice'] : (string) ( $first['order_number'] ?? $serial ),
			'serial'        => $serial,
			'model'         => '' !== $dealer['model'] ? $dealer['model'] : (string) ( $first['model'] ?? '' ),
			'purchase_date' => '',
			'customer_name' => '',
			'phone'         => '',
			'address'       => '',
			'dealer_name'   => $dealer['name'],
			'dealer_date'   => $dealer['date'],
			'warranty'      => self::dealer_warranty( $dealer['date'], (string) $serial ),
			'reg'           => self::registration_offer( $serial, $dealer ),
		);
	}

	/**
	 * Whether the request form can register this dealer unit to the customer, and with
	 * which shop and model. Server-side only: the shop is the dealer's.
	 *
	 * The registration itself is the app's own code (AUN_App_Warranty::register_device),
	 * so the app, the warranty page and this form follow one set of rules. Anything
	 * already on record for the serial -- even a rejected or released registration, or
	 * an app owner -- is left for a person, never registered over.
	 *
	 * @return array { can:bool, model:string ('' = the customer must choose), shop_id:int, shop:string }
	 */
	public static function registration_offer( $serial, $dealer ) {
		global $wpdb;
		$no = array( 'can' => false, 'model' => '', 'shop_id' => 0, 'shop' => '' );
		$t  = self::slb_table( 'registrations' );
		if ( '' === (string) $serial || '' === $t || ! class_exists( 'AUN_App_Warranty' )
			|| ! method_exists( 'AUN_App_Warranty', 'register_device' ) || ! method_exists( 'AUN_App_Warranty', 'distributor_for' ) ) {
			return $no;
		}
		$serial = AUN_App_Warranty::sanitize_serial( $serial );
		if ( '' === $serial || (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE serial = %s", $serial ) ) ) {
			return $no;
		}
		if ( class_exists( 'AUN_App_Transfers' ) ) {
			$owner = AUN_App_Transfers::owner_of( $serial );
			if ( 'none' !== ( $owner['kind'] ?? '' ) ) {
				return $no;
			}
		}

		// The shop the serial's own stock row names, as the app preselects it: a customer
		// who bought from a smaller shop could not pick the distributor from a list.
		$shop_id = (int) AUN_App_Warranty::distributor_for( $serial, (int) ( $dealer['contact_id'] ?? 0 ) );
		$shop    = '';
		$t_dist  = self::slb_table( 'distributors' );
		if ( $shop_id > 0 && '' !== $t_dist ) {
			$shop = (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM $t_dist WHERE id = %d", $shop_id ) );
		}
		return array(
			'can'     => true,
			'model'   => self::registration_model( $serial, $dealer ),
			'shop_id' => '' !== $shop ? $shop_id : 0,
			'shop'    => '' !== $shop ? $shop : (string) $dealer['name'],
		);
	}

	/**
	 * The model as the warranty plugin lists it, or '' when it cannot be told for sure
	 * (the registration refuses any other name, so the customer picks it instead).
	 */
	protected static function registration_model( $serial, $dealer ) {
		global $wpdb;
		$t = self::slb_table( 'products' );
		if ( '' === $t || ! (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ) ) {
			return (string) $dealer['model']; // no model list: any name is accepted
		}
		$id = method_exists( 'AUN_App_Warranty', 'wp_product_id_from_serial' ) ? (int) AUN_App_Warranty::wp_product_id_from_serial( $serial ) : 0;
		if ( ! $id && ! empty( $dealer['product_id'] ) && method_exists( 'AUN_App_Warranty', 'wp_product_id_from_erp' ) ) {
			$id = (int) AUN_App_Warranty::wp_product_id_from_erp( (int) $dealer['product_id'] );
		}
		$name = $id ? (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM $t WHERE id = %d", $id ) ) : '';
		if ( '' === $name && '' !== (string) $dealer['model'] ) {
			$name = (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM $t WHERE LOWER(name) = LOWER(%s) LIMIT 1", (string) $dealer['model'] ) );
		}
		return $name;
	}

	/** A registration row by id (null when it is gone or the warranty plugin is not here). */
	public static function registration( $id ) {
		global $wpdb;
		$t = self::slb_table( 'registrations' );
		return ( '' === $t || (int) $id <= 0 ) ? null : $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", (int) $id ) );
	}

	/** Convenience: the single best (most recent) match, or { found:false }. */
	public static function find( $search_by, $query ) {
		$r = self::find_all( $search_by, $query );
		if ( empty( $r['found'] ) ) {
			return array( 'found' => false );
		}
		$best          = $r['matches'][0];
		$best['found'] = true;
		return $best;
	}

	/** Legacy inFlow archive. Mobile can return many rows; order returns one. */
	protected static function query_legacy( $search_by, $q ) {
		global $wpdb;
		$t = AUN_SP_Install::table( 'legacy_sales' );

		if ( 'order' === $search_by ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE order_number = %s", $q ) );
		} elseif ( 'mobile' === $search_by ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE phone = %s ORDER BY order_date DESC", $q ) );
		} else {
			return array(); // inFlow archive has no serials
		}

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'source'        => 'legacy',
				'kind'          => 'own',
				'order_number'  => $row->order_number,
				'model'         => $row->primary_model !== '' ? $row->primary_model : (string) $row->models,
				'purchase_date' => (string) $row->order_date,
				'customer_name' => $row->customer_name,
				'phone'         => $row->phone,
				'address'       => (string) $row->address,
			);
		}
		return $out;
	}

	/**
	 * Live ERP via /api/sales-lookup. Runs server-side, so the secret never reaches
	 * the browser. Returns array() if the endpoint isn't deployed / key unset.
	 */
	protected static function query_erp( $search_by, $q ) {
		$key = defined( 'AUN_SP_ERP_API_KEY' ) ? AUN_SP_ERP_API_KEY : '';
		if ( $key === '' ) {
			return array();
		}

		$url  = add_query_arg( array( 'search_by' => $search_by, 'query' => $q ), trailingslashit( AUN_SP_ERP_URL ) . 'sales-lookup' );

		// ⚠️ The ERP answers a genuine "no purchase" with HTTP 200 and
		// {"success":true,"data":[]}. ANYTHING else is a failure to ask, not an
		// answer -- and this used to return array() for both, so a single
		// transient failure told a real customer they had bought nothing. The
		// failure is transient (the very next call succeeds), so try once more
		// before giving up, and record what came back so the cause is visible.
		$body = null;
		foreach ( array( 10, 8 ) as $attempt => $timeout ) {
			$resp = wp_remote_get( $url, array(
				'timeout' => $timeout,
				'headers' => array( 'X-API-KEY' => $key, 'Accept' => 'application/json' ),
			) );
			$why = self::erp_failure( $resp );
			if ( '' === $why ) {
				$body = json_decode( wp_remote_retrieve_body( $resp ), true );
				break;
			}
			// The query is masked: error logs are no place for a customer's phone number.
			$masked = strlen( $q ) > 5 ? substr( $q, 0, 3 ) . str_repeat( '*', strlen( $q ) - 5 ) . substr( $q, -2 ) : '***';
			error_log( sprintf( 'AUN SP: ERP lookup attempt %d/2 failed (%s by %s): %s', $attempt + 1, $masked, $search_by, $why ) );
			// 401 / 422 mean the key or the query is wrong: asking again cannot help.
			$code = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
			if ( 401 === $code || 422 === $code ) {
				break;
			}
			if ( 0 === $attempt ) {
				usleep( 400000 );
			}
		}

		if ( null === $body ) {
			self::$erp_unavailable = true;
			return array();
		}
		if ( empty( $body['data'] ) ) {
			return array(); // a real answer: no purchases in the ERP
		}

		// The endpoint returns a list of sales (a customer may have several).
		$rows = $body['data'];
		if ( isset( $rows['order_number'] ) || isset( $rows['invoice_no'] ) ) {
			$rows = array( $rows ); // tolerate a single-object response too
		}

		$out = array();
		foreach ( (array) $rows as $d ) {
			$out[] = array(
				'source'        => 'erp',
				'kind'          => 'own',
				'order_number'  => $d['invoice_no'] ?? ( $d['order_number'] ?? '' ),
				'model'         => $d['product_name'] ?? ( $d['model'] ?? '' ),
				'purchase_date' => isset( $d['sale_date'] ) ? substr( (string) $d['sale_date'], 0, 10 ) : ( $d['purchase_date'] ?? '' ),
				'customer_name' => $d['customer_name'] ?? '',
				'phone'         => $d['mobile'] ?? '',
				'address'       => $d['address'] ?? '',
			);
		}
		return $out;
	}

	/**
	 * '' when the response is a real answer from the ERP, otherwise a short,
	 * log-safe description of what came back instead.
	 */
	protected static function erp_failure( $resp ) {
		if ( is_wp_error( $resp ) ) {
			return 'transport: ' . $resp->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$raw  = (string) wp_remote_retrieve_body( $resp );
		$peek = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( substr( $raw, 0, 300 ) ) ) );
		if ( 200 !== $code ) {
			return 'HTTP ' . $code . ': ' . substr( $peek, 0, 160 );
		}
		$body = json_decode( $raw, true );
		if ( ! is_array( $body ) ) {
			return 'HTTP 200 but not JSON: ' . substr( $peek, 0, 160 );
		}
		if ( empty( $body['success'] ) ) {
			return 'success=false: ' . substr( (string) ( $body['message'] ?? '' ), 0, 160 );
		}
		return '';
	}

	/** Attach the computed warranty to a raw sale row. */
	protected static function decorate( array $sale ) {
		return array(
			'source'        => $sale['source'] ?? 'legacy',
			'kind'          => $sale['kind'] ?? 'own',
			'order_number'  => $sale['order_number'] ?? '',
			'serial'        => $sale['serial'] ?? '',
			'model'         => $sale['model'] ?? '',
			'purchase_date' => $sale['purchase_date'] ?? '',
			'customer_name' => $sale['customer_name'] ?? '',
			'phone'         => $sale['phone'] ?? '',
			'address'       => $sale['address'] ?? '',
			'dealer_name'   => $sale['dealer_name'] ?? '',
			'dealer_date'   => $sale['dealer_date'] ?? '',
			'warranty'      => $sale['warranty'] ?? self::warranty( $sale['purchase_date'] ?? '', (string) ( $sale['serial'] ?? '' ) ),
			'reg'           => $sale['reg'] ?? array( 'can' => false, 'model' => '', 'shop_id' => 0, 'shop' => '' ),
		);
	}

	/** Warranty a person has to confirm: the customer is told that, not told "no". */
	public static function unconfirmed() {
		return array( 'known' => false, 'check' => true, 'in_warranty' => false, 'ends' => '', 'label' => 'To be confirmed' );
	}

	/**
	 * Warranty on a dealer's unit nobody registered. It runs from the day the CUSTOMER
	 * bought, which we do not know, but that day cannot be before the dealer got it:
	 * still inside the period counted from the dealer's date means certainly in
	 * warranty. Past that only their memo can tell, so we never answer "no".
	 */
	public static function dealer_warranty( $dealer_date, $serial = '' ) {
		$w = self::warranty( $dealer_date, $serial );
		return ! empty( $w['in_warranty'] ) ? $w : self::unconfirmed();
	}

	/** The warranty of a saved request, from whichever date applies to it. */
	public static function request_warranty( $r ) {
		// Registered with the request: the registration decides, as it stands NOW, so
		// approving it in the warranty plugin is all it takes.
		if ( ! empty( $r->reg_id ) ) {
			$reg = self::registration( (int) $r->reg_id );
			if ( $reg ) {
				return 'approved' === $reg->status ? self::warranty( $reg->purchase_date, (string) $reg->serial ) : self::unconfirmed();
			}
		}
		if ( 'dealer' === ( $r->source_type ?? '' ) ) {
			return self::dealer_warranty( $r->dealer_date ?? '', (string) ( $r->serial ?? '' ) );
		}
		return ! empty( $r->warranty_check ) ? self::unconfirmed() : self::warranty( $r->purchase_date, (string) ( $r->serial ?? '' ) );
	}

	/**
	 * Warranty = purchase date + N months + grace days (grace covers the 2-3 day
	 * online-delivery gap). Both N and grace are admin settings.
	 *
	 * @return array { known:bool, in_warranty:bool, ends:Y-m-d, label }
	 */
	public static function warranty( $purchase_date, $serial = '' ) {
		$purchase_date = trim( (string) $purchase_date );
		$months        = (int) get_option( 'aun_sp_warranty_months', 12 );
		$grace         = (int) get_option( 'aun_sp_warranty_grace_days', 4 );

		if ( $purchase_date === '' || $purchase_date === '0000-00-00' ) {
			return array( 'known' => false, 'in_warranty' => false, 'ends' => '', 'label' => 'Purchase date unknown' );
		}

		// ⚠️ A projector we know by serial ends where its warranty SMS said it does:
		// the product's own length in the ERP (slb_warranty_end, the warranty plugin's
		// and the app's rule). The 12 months + grace below said "out of warranty" a
		// year early for a 2-year product, and charged for a free part.
		if ( '' !== (string) $serial && function_exists( 'slb_warranty_end' ) ) {
			$ends = (string) slb_warranty_end( $purchase_date, (string) $serial );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ends ) ) {
				$in = current_time( 'Y-m-d' ) <= $ends;
				return array( 'known' => true, 'in_warranty' => $in, 'ends' => $ends, 'label' => $in ? 'Yes — in warranty' : 'No — out of warranty' );
			}
		}

		try {
			$end = new DateTime( $purchase_date );
		} catch ( \Exception $e ) {
			return array( 'known' => false, 'in_warranty' => false, 'ends' => '', 'label' => 'Purchase date unknown' );
		}

		$end->modify( '+' . $months . ' months' )->modify( '+' . $grace . ' days' );
		$today = new DateTime( current_time( 'Y-m-d' ) );
		$in    = ( $today <= $end );

		return array(
			'known'       => true,
			'in_warranty' => $in,
			'ends'        => $end->format( 'Y-m-d' ),
			'label'       => $in ? 'Yes — in warranty' : 'No — out of warranty',
		);
	}
}

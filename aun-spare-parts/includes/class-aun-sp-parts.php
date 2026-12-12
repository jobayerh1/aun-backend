<?php
/**
 * The spare-parts catalogue — editable from the admin (Spare Parts → Parts catalogue)
 * instead of being hardcoded. Each part stores English + Bangla label and proof text,
 * its photo requirement, and an active flag. The form, reject templates, and (later)
 * the bilingual layer all read from here.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class AUN_SP_Parts {

	const OPTION = 'aun_sp_parts';

	/** The catalogue a fresh install starts with: the seven parts plus the shipped guides. */
	public static function defaults() {
		$out = self::defaults_v0();
		$g   = self::guide_defaults();
		foreach ( $out as $i => $part ) {
			if ( isset( $g[ $part['key'] ] ) ) {
				$out[ $i ] = array_merge( $part, $g[ $part['key'] ] );
			}
		}
		return $out;
	}

	/** The seven we started with, as first shipped (kept to recognise untouched wording). */
	public static function defaults_v0() {
		return array(
			array( 'key' => 'lcd',         'label_en' => 'LCD screen',            'label_bn' => 'এলসিডি স্ক্রিন',        'proof_en' => 'Photo of the LCD serial (printed on the ribbon)',        'proof_bn' => 'এলসিডি সিরিয়াল নম্বরের ছবি (রিবনে লেখা থাকে)',          'photo' => 'required', 'active' => 1 ),
			array( 'key' => 'heat_glass',  'label_en' => 'Heat insulation glass',  'label_bn' => 'হিট ইনসুলেশন গ্লাস',   'proof_en' => 'Photo of the LCD serial — the glass must match your LCD', 'proof_bn' => 'এলসিডি সিরিয়াল নম্বরের ছবি — গ্লাস এলসিডির সাথে মিলতে হবে', 'photo' => 'required', 'active' => 1 ),
			array( 'key' => 'fresnel',     'label_en' => 'Fresnel lens',           'label_bn' => 'ফ্রেনেল লেন্স',        'proof_en' => '',                                                       'proof_bn' => '',                                                       'photo' => 'none',     'active' => 1 ),
			array( 'key' => 'motherboard', 'label_en' => 'Motherboard',            'label_bn' => 'মাদারবোর্ড',           'proof_en' => 'Photo of the board (the model number printed on it)',    'proof_bn' => 'বোর্ডের ছবি (বোর্ডে লেখা মডেল নম্বরসহ)',                  'photo' => 'required', 'active' => 1 ),
			array( 'key' => 'led',         'label_en' => 'LED',                    'label_bn' => 'এলইডি',                'proof_en' => 'Photo of the LED chip (the model number near it)',       'proof_bn' => 'এলইডি চিপের ছবি (পাশে লেখা মডেল নম্বরসহ)',                'photo' => 'required', 'active' => 1 ),
			array( 'key' => 'power_board', 'label_en' => 'Power board',            'label_bn' => 'পাওয়ার বোর্ড',         'proof_en' => 'Photo of the power board (so we match an identical one)', 'proof_bn' => 'পাওয়ার বোর্ডের ছবি (যাতে আমরা হুবহু মিলিয়ে দিতে পারি)',   'photo' => 'required', 'active' => 1 ),
			array( 'key' => 'remote',      'label_en' => 'Remote control',         'label_bn' => 'রিমোট কন্ট্রোল',       'proof_en' => 'Photo of the remote (optional — skip if you lost it)',    'proof_bn' => 'রিমোটের ছবি (ঐচ্ছিক — হারিয়ে ফেললে বাদ দিন)',            'photo' => 'optional', 'active' => 1 ),
		);
	}

	/**
	 * The optional two-step guide of a part (0.52.4) — for a part whose proof photo is of
	 * ANOTHER part (heat glass → the LCD's ribbon serial). Step 1 shows the part itself
	 * ("the part you chose"), Step 2 the photo we need, with the part's normal Reference
	 * image as its "See example". `part_image` is a URL; the rest are EN/BN text pairs.
	 * A part with none of them set works like every other part.
	 */
	public static function guide_fields() {
		return array(
			'part_image',
			's1_en', 's1_bn', 'warn_en', 'warn_bn', 'why_en', 'why_bn',
			'alt_en', 'alt_bn', 'alt_proof_en', 'alt_proof_bn',
		);
	}

	/** Guide fields that hold an image URL (the rest are text). */
	public static function guide_images() {
		return array( 'part_image' );
	}

	/** Fields of the earlier guide layouts (0.52.1-0.52.3), removed on upgrade. */
	private static function obsolete_fields() {
		return array( 'closeup', 'fit_image', 'hint_en', 'hint_bn', 'fit_en', 'fit_bn', 'fit_cap_en', 'fit_cap_bn', 'step_en', 'step_bn' );
	}

	/**
	 * What we ship for the heat insulation glass. Every heat glass is the SAME size; it
	 * must MATCH the LCD or the picture goes wrong (wrong colours, black looks white,
	 * sometimes a negative image) -- hence the LCD ribbon serial as its proof. Optical
	 * order front to back: front Fresnel, LCD, heat glass, rear Fresnel, LED.
	 * The images are only a starting point for a fresh install; both are edited in the
	 * Parts catalogue (Picture of this part = Step 1, Reference image = Step 2).
	 */
	public static function guide_defaults() {
		$img = defined( 'AUN_SP_URL' ) ? AUN_SP_URL . 'assets/guide/' : '';
		return array(
			'heat_glass' => array(
				'part_image'   => $img . 'heat-glass.jpg',
				'ref_image'    => $img . 'lcd-screen.jpg',
				'proof_en'     => 'Photograph the serial number on your LCD\'s ribbon',
				'proof_bn'     => 'আপনার এলসিডির রিবনে লেখা সিরিয়াল নম্বরের ছবি তুলুন',
				's1_en'        => 'This is the part we will send you.',
				's1_bn'        => 'এই পার্টটিই আমরা আপনাকে পাঠাব।',
				'warn_en'      => 'Not the glass — the LCD',
				'warn_bn'      => 'গ্লাস নয় — এলসিডি',
				'why_en'       => 'The glass must match your LCD, or the colours come out wrong (black looks white, even a negative picture).',
				'why_bn'       => 'গ্লাসটি আপনার এলসিডির সাথে মিলতে হবে, না হলে ছবির রং ঠিক আসে না (কালো রং সাদা দেখায়, এমনকি ছবি নেগেটিভ হয়ে যায়)।',
				'alt_en'       => 'Can\'t find the number? Send a photo of your old glass instead',
				'alt_bn'       => 'নম্বর খুঁজে পাচ্ছেন না? তার বদলে পুরনো গ্লাসের ছবি দিন',
				'alt_proof_en' => 'Photograph your old heat glass (the whole sheet)',
				'alt_proof_bn' => 'আপনার পুরনো হিট গ্লাসের ছবি তুলুন (পুরো গ্লাসটি)',
			),
		);
	}

	/** Wording we shipped earlier: still equal to one of these = never edited, safe to update. */
	private static function old_defaults() {
		$v0 = array();
		foreach ( self::defaults_v0() as $d ) {
			$v0[ $d['key'] ] = $d;
		}
		return array(
			'heat_glass' => array(
				'proof_en' => array( $v0['heat_glass']['proof_en'], 'Photograph this: the number on your LCD\'s ribbon' ),
				'proof_bn' => array( $v0['heat_glass']['proof_bn'], 'এই ছবিটি তুলুন: এলসিডির রিবনে লেখা নম্বর' ),
				'why_en'   => array(
					'Heat glass comes in different sizes, and each size fits one kind of LCD. Your LCD\'s number tells us exactly which glass fits.',
					'Heat glass looks the same for every projector, but it must match your LCD. With a glass that doesn\'t match, the colours come out wrong: black can look white, and sometimes the picture turns negative. Your LCD\'s number tells us which glass matches.',
				),
				'why_bn'   => array(
					'হিট গ্লাস বিভিন্ন মাপের হয়, আর প্রতিটি মাপ নির্দিষ্ট এলসিডিতে ফিট করে। আপনার এলসিডির নম্বর দেখে আমরা ঠিক মাপের গ্লাসটি বাছাই করি।',
					'সব হিট গ্লাস দেখতে একই রকম, কিন্তু গ্লাসটি আপনার এলসিডির সাথে মিলতে হবে। না মিললে ছবির রং ঠিক আসে না: কালো রং সাদা দেখায়, কখনো ছবি নেগেটিভ হয়ে যায়। আপনার এলসিডির নম্বর দেখে আমরা মানানসই গ্লাসটি বাছাই করি।',
				),
			),
		);
	}

	/**
	 * Bring a SAVED catalogue to the current guide, once (flag `aun_sp_guides_v3`, so a
	 * field the admin clears later stays cleared). A field is filled only when it is empty
	 * or still holds wording WE shipped; anything the admin wrote or chose -- including
	 * their own Reference image -- is kept. Fields of the old layouts are removed.
	 */
	public static function add_guides() {
		if ( get_option( 'aun_sp_guides_v3' ) ) {
			return;
		}
		$saved = get_option( self::OPTION, null );
		if ( is_array( $saved ) && ! empty( $saved ) ) {
			$g   = self::guide_defaults();
			$old = self::old_defaults();
			foreach ( $saved as $i => $part ) {
				foreach ( self::obsolete_fields() as $f ) {
					unset( $saved[ $i ][ $f ] );
				}
				$k = isset( $part['key'] ) ? $part['key'] : '';
				if ( ! isset( $g[ $k ] ) ) {
					continue;
				}
				foreach ( $g[ $k ] as $f => $v ) {
					$cur = isset( $part[ $f ] ) ? (string) $part[ $f ] : '';
					$was = isset( $old[ $k ][ $f ] ) ? $old[ $k ][ $f ] : array();
					if ( '' === $cur || in_array( $cur, $was, true ) ) {
						$saved[ $i ][ $f ] = $v;
					}
				}
			}
			update_option( self::OPTION, $saved );
		}
		update_option( 'aun_sp_guides_v3', 1 );
	}

	/** All catalogue entries (falls back to defaults if never saved). */
	public static function all() {
		$p = get_option( self::OPTION, null );
		return ( is_array( $p ) && ! empty( $p ) ) ? $p : self::defaults();
	}

	/** Only the active entries, in order — what the form offers. */
	public static function active() {
		return array_values( array_filter( self::all(), function ( $x ) {
			return ! empty( $x['active'] );
		} ) );
	}

	public static function get( $key ) {
		foreach ( self::all() as $p ) {
			if ( $p['key'] === $key ) {
				return $p;
			}
		}
		return null;
	}

	public static function save( array $parts ) {
		update_option( self::OPTION, array_values( $parts ) );
	}

	/** Seed the option once on activation so the admin can see/edit them. */
	public static function seed() {
		if ( get_option( self::OPTION, null ) === null ) {
			add_option( self::OPTION, self::defaults() );
		}
	}
}

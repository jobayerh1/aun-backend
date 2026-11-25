<?php
/**
 * Editable customer messages + reject reason templates.
 *
 * Everything the customer receives (status SMS, rejection SMS, "send a better
 * photo" SMS) and the reject reason templates live in options so the admin can
 * reword them — including writing them in Bangla — without touching code.
 *
 * Placeholders (replaced at send time): {ref} {model} {status} {reason} {coupon}
 * {track} {parts} {date} {age} {changes} {detail} {total} {pay} {phone} {contact}.
 * Unknown ones are stripped.
 *
 * ⚠️ OUR SMS GO OUT UNDER A MASKED SENDER ID ("AUN"), NOT A PHONE NUMBER. A customer
 * cannot reply to them. Never write "reply to this message / number" — give them a
 * link, or {contact} (a real phone number, see contact_line()).
 *
 * {changes} vs {detail} on a parts update:
 *   {changes} — short:  "LCD screen: Arrived at AUN, Dhaka"
 *   {detail}  — spelled out: adds the explanation of what that stage means. Much
 *               longer, so it costs more SMS segments (a Bangla SMS is only 70
 *               characters per part) — opt in per site.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class AUN_SP_Messages {

	const OPT_SMS_RECEIVED = 'aun_sp_sms_received';
	const OPT_SMS_TRACK_OTP = 'aun_sp_sms_track_otp';   // the code for a mobile-number search on the tracking page
	const OPT_SMS_STATUS   = 'aun_sp_sms_status';
	const OPT_SMS_PARTS    = 'aun_sp_sms_parts';
	const OPT_SMS_REJECT   = 'aun_sp_sms_reject';
	const OPT_SMS_PHOTO    = 'aun_sp_sms_photo';
	const OPT_SMS_QUOTE    = 'aun_sp_sms_quote';
	const OPT_SMS_APPROVED = 'aun_sp_sms_approved';
	const OPT_SMS_PAY      = 'aun_sp_sms_pay';
	const OPT_SMS_PAID     = 'aun_sp_sms_paid';
	const OPT_SMS_REFUND   = 'aun_sp_sms_refund';
	const OPT_SMS_REMIND   = 'aun_sp_sms_remind';
	const OPT_SMS_REMIND2  = 'aun_sp_sms_remind_final';
	const OPT_SMS_EXPIRED  = 'aun_sp_sms_expired';
	const OPT_SMS_DECLINED = 'aun_sp_sms_declined';
	const OPT_SMS_COUPON   = 'aun_sp_sms_coupon';
	const OPT_SMS_DONE     = 'aun_sp_sms_done';
	const OPT_SMS_CONTACT  = 'aun_sp_sms_contact';
	const OPT_WA_CHASE     = 'aun_sp_wa_chase';
	const OPT_REJECT_TPL   = 'aun_sp_reject_templates';
	const OPT_PAY_INFO     = 'aun_sp_pay_info';

	/** Default SMS bodies, keyed by option name. */
	public static function sms_defaults() {
		return array(
			// "Save this number" meant the SP reference — but with a masked sender it
			// reads as "save the number this came from", and there is none.
			self::OPT_SMS_RECEIVED => 'AUN: thank you! Your spare-parts request {ref} has been received. Keep this reference and track it any time here: {track}',
			// [otp] and [min], like the app's own code SMS. Sent only to a number that HAS a request.
			self::OPT_SMS_TRACK_OTP => '[otp] is your AUN code to see your spare-parts requests. Valid [min] min. Do not share it.',
			self::OPT_SMS_STATUS   => 'AUN: your spare-parts request {ref} is now "{status}". Track it: {track}',
			self::OPT_SMS_PARTS    => 'AUN: update on your spare-parts request {ref} — {changes}. Track it: {track}',
			// The reasons offer help ("we can suggest an upgrade"), so the message has to
			// say how to take it up: {contact}, never "reply".
			self::OPT_SMS_REJECT   => 'AUN: update on your spare-parts request {ref}. {reason} {coupon} {contact}',
			self::OPT_SMS_PHOTO    => 'AUN: {ref} needs a new photo. {reason} Re-upload: {track}',
			// "Nothing is ordered until you approve" is the sentence that stops a quote
			// going quiet — customers assume asking for the part was the whole job.
			self::OPT_SMS_QUOTE    => 'AUN: your spare-parts quote for {ref} is ready - total Tk {total}. Nothing is ordered until you approve it here: {track} (valid until {expires})',
			self::OPT_SMS_APPROVED => 'AUN: thank you, your quote for {ref} is approved. We will now start sourcing your parts. {pay}',
			self::OPT_SMS_PAY      => 'AUN: to pay online for {ref} (Tk {total}), open this link: {link}',
			self::OPT_SMS_PAID     => 'AUN: payment of Tk {total} received for {ref} - thank you. Track it: {track}',
			self::OPT_SMS_REFUND   => 'AUN: we have refunded Tk {total} for {ref}. It should reach your account shortly. Details: {track}',
			// The nudges say the thing the quote itself did not: nothing is ordered
			// until they answer. That misunderstanding is the usual reason a quote
			// goes quiet — the customer thinks asking was enough.
			self::OPT_SMS_REMIND   => 'AUN: reminder about your spare-parts quote {ref} - Tk {total}. We have NOT ordered your part yet; we start only after you approve. Approve here: {track} (valid until {expires})',
			self::OPT_SMS_REMIND2  => 'AUN: last reminder - your spare-parts quote {ref} (Tk {total}) expires on {expires} and your part has not been ordered. Approve here: {track} {contact}',
			self::OPT_SMS_EXPIRED  => 'AUN: your spare-parts quote {ref} has expired as we did not hear back, so nothing was ordered. Still want the part? Tap here and we will re-quote: {track}',
			// A decline gets a written acknowledgement too — partly courtesy, mostly
			// because a mis-tap on a phone is otherwise silent and unrecoverable: this
			// is the customer's only signal that it happened, and their way back.
			self::OPT_SMS_DECLINED => 'AUN: we have cancelled your spare-parts quote {ref} as requested - nothing was ordered and nothing is owed. Tapped by mistake, or changed your mind? You can ask us for a new quote here: {track}',
			// The goodwill line that fills {coupon} in the rejection SMS. It used to be
			// an English sentence hardcoded in the PHP, so it could not be reworded or
			// written in Bangla like every other message. Empty coupon code = no line.
			self::OPT_SMS_COUPON   => 'As an apology, use code {code} for a discount on an upgrade.',
			// The last message of the job. Deliberately carries NO tracking link: there
			// is nothing left to track, and a "track it" link on a completed request
			// invites the customer back to a page that can only repeat itself.
			self::OPT_SMS_DONE     => 'AUN: your spare parts for {ref} have been delivered - thank you for staying with AUN. If anything is wrong with the part, tell us within 3 days. {contact}',
			// What {contact} becomes in the messages above: a REAL way to reach us,
			// because nobody can reply to a masked SMS. {phone} is the contact phone
			// from Settings; with no phone set the line is left out altogether.
			self::OPT_SMS_CONTACT  => 'Need help? Call or WhatsApp {phone}.',
			// Not an SMS: the message pre-written for the "Chase on WhatsApp" button on
			// a request. It is still text a customer reads, so it belongs here.
			self::OPT_WA_CHASE     => "Assalamu alaikum {name}, this is AUN. Your spare-parts quote {ref} is Tk {total}. We have not ordered the part yet - we start only once you confirm. Would you like us to go ahead? You can also approve here: {track}",
		);
	}

	/**
	 * Remove bracketed groups whose only content of interest is an EMPTY placeholder.
	 *
	 * "…approve it here: {track} (valid until {expires})" must not ship as "(valid
	 * until )" when quotes are set never to expire. This used to be a regex matching
	 * the literal English words "(valid until {expires})" — which silently stopped
	 * working the moment the admin reworded the template, and never worked at all for
	 * a Bangla one. Matching on the BRACKETS instead is language-agnostic.
	 *
	 * Only bracketed groups are removed: deleting a bare clause mid-sentence would
	 * take neighbouring placeholders with it, which is worse than a missing word.
	 */
	public static function drop_empty_brackets( $template, $vars ) {
		foreach ( $vars as $k => $v ) {
			if ( trim( (string) $v ) !== '' ) {
				continue;
			}
			$tok      = preg_quote( '{' . $k . '}', '/' );
			$template = preg_replace( '/\s*[\(\[][^\(\)\[\]]*' . $tok . '[^\(\)\[\]]*[\)\]]/u', '', $template );
		}
		return (string) $template;
	}

	/**
	 * Replace a saved template ONLY if it still matches a superseded default.
	 *
	 * seed() writes defaults into options on first install, so a later improvement to
	 * the default wording never reaches an existing site. This pushes it to sites that
	 * never customised that message, and leaves an admin's own edit strictly alone.
	 */
	public static function upgrade_default( $key, $old_default ) {
		$saved = get_option( $key, null );
		if ( null === $saved ) {
			return false; // never seeded — sms() already serves the current default
		}
		if ( trim( (string) $saved ) !== trim( (string) $old_default ) ) {
			return false; // the admin rewrote it; never clobber that
		}
		$d = self::sms_defaults();
		if ( ! isset( $d[ $key ] ) || $d[ $key ] === $saved ) {
			return false;
		}
		update_option( $key, $d[ $key ] );
		return true;
	}

	/** The contact phone from Settings ('' when not set). */
	public static function contact_phone() {
		return trim( (string) get_option( 'aun_sp_contact_phone', '' ) );
	}

	/**
	 * {contact}: the "how to reach us" line. Empty when no contact phone is set — a
	 * sentence telling someone to call a number we never give them is worse than none.
	 */
	public static function contact_line() {
		$phone = self::contact_phone();
		if ( '' === $phone ) {
			return '';
		}
		return self::fill( self::sms( self::OPT_SMS_CONTACT ), array( 'phone' => $phone ) );
	}

	/**
	 * Our SMS go out under a masked sender ID, so they cannot be replied to. Finds any
	 * customer message that still asks for a reply (an older default, or a wording an
	 * admin wrote) — shown as a warning on the Messages page.
	 *
	 * @return string[] option keys whose text asks the customer to reply
	 */
	public static function asks_for_reply() {
		$bad = array();
		foreach ( array_keys( self::sms_defaults() ) as $k ) {
			if ( self::OPT_WA_CHASE === $k ) {
				continue; // sent from our WhatsApp — a reply there does reach us
			}
			if ( preg_match( '/\breply\b|\bwrite back\b|\btext us back\b|উত্তর দিন|রিপ্লাই/iu', self::sms( $k ) ) ) {
				$bad[] = $k;
			}
		}
		return $bad;
	}

	/**
	 * Migration: take the "or reply to this number if you have a question" sentence out
	 * of a message the admin has otherwise customised, putting {contact} in its place.
	 * Only that exact sentence is touched; the rest of their wording is kept.
	 */
	public static function strip_reply_line( $key ) {
		$saved = get_option( $key, null );
		if ( ! is_string( $saved ) || false === stripos( $saved, 'reply to this number' ) ) {
			return false;
		}
		$new = preg_replace( '/\s*-?\s*or reply to this number if you have a question\.?/i', ' {contact}', $saved );
		$new = trim( preg_replace( '/[ \t]{2,}/', ' ', (string) $new ) );
		if ( $new === $saved ) {
			return false;
		}
		update_option( $key, $new );
		return true;
	}

	/** Payment instructions shown with the quote (admin-editable; may be empty). */
	public static function pay_info() {
		return (string) get_option( self::OPT_PAY_INFO, '' );
	}

	/**
	 * A customer's permanent direct link to their request: the tracking page with
	 * ?ref=SP-... appended, so the SMS link opens straight to their request (and the
	 * Approve button when a quote is waiting).
	 */
	public static function track_link( $ref ) {
		$base = trim( (string) get_option( 'aun_sp_tracking_url', '' ) );
		if ( $base === '' ) {
			// Fall back to the standard status-page slug so the SMS never carries a
			// dangling "track it here:" with no link when the setting is unset.
			$base = home_url( '/spare-parts-status/' );
		}
		$ref = trim( (string) $ref );
		if ( $ref === '' ) {
			return $base;
		}
		return $base . ( strpos( $base, '?' ) !== false ? '&' : '?' ) . 'ref=' . rawurlencode( $ref );
	}

	/** Default reject reason templates (genuine "cannot supply" + duplicate cases). */
	public static function reject_defaults() {
		return array(
			array( 'name' => 'Duplicate request',               'text' => "It looks like you sent us this request more than once. No problem — we're handling it under your earlier request, so we've closed this duplicate. You can keep tracking the original one; nothing else is needed from you." ),
			array( 'name' => 'Old device — parts discontinued', 'text' => "Your {model} was purchased on {date} and is now about {age} years old. The factory no longer produces the {parts} for a unit this old, so we're unable to source it. We're sorry for the inconvenience — if you'd like, we can suggest a current model as an upgrade." ),
			array( 'name' => 'Part discontinued (model)',        'text' => "We checked with the factory: the {parts} for the {model} has been discontinued and is no longer available. Unfortunately we can't supply this part." ),
			array( 'name' => 'Not economically repairable',      'text' => "For the {model}, the cost of the {parts} plus shipping now exceeds what a newer projector would cost. Rather than spend on an aging unit, we'd recommend an upgrade — we're happy to help you choose." ),
		);
	}

	/**
	 * One-time migration: append a default reject template to an EXISTING saved set
	 * if no template by that name is present. New defaults (like "Duplicate request")
	 * otherwise only reach fresh installs via seed(); this gets them to live sites
	 * without clobbering the admin's own edits. Called from install on version bump.
	 */
	public static function ensure_reject_template( $name ) {
		$saved = get_option( self::OPT_REJECT_TPL, null );
		if ( ! is_array( $saved ) ) {
			return; // never customised — seed()/reject_templates() already serve defaults
		}
		foreach ( $saved as $tpl ) {
			if ( isset( $tpl['name'] ) && strcasecmp( trim( $tpl['name'] ), $name ) === 0 ) {
				return; // already there (or admin re-added it)
			}
		}
		foreach ( self::reject_defaults() as $def ) {
			if ( strcasecmp( $def['name'], $name ) === 0 ) {
				array_unshift( $saved, $def );
				update_option( self::OPT_REJECT_TPL, $saved );
				return;
			}
		}
	}

	public static function sms( $key ) {
		$d = self::sms_defaults();
		return (string) get_option( $key, isset( $d[ $key ] ) ? $d[ $key ] : '' );
	}

	public static function reject_templates() {
		$t = get_option( self::OPT_REJECT_TPL, null );
		return ( is_array( $t ) && ! empty( $t ) ) ? $t : self::reject_defaults();
	}

	/** Replace {placeholders} and tidy whitespace. */
	public static function fill( $template, $vars ) {
		foreach ( $vars as $k => $v ) {
			$template = str_replace( '{' . $k . '}', (string) $v, $template );
		}
		$template = preg_replace( '/\{[a-z_]+\}/', '', $template ); // drop any leftover tokens
		return trim( preg_replace( '/\s{2,}/', ' ', $template ) );
	}

	public static function seed() {
		foreach ( self::sms_defaults() as $k => $v ) {
			add_option( $k, $v );
		}
		add_option( self::OPT_PAY_INFO, '' );
		if ( get_option( self::OPT_REJECT_TPL, null ) === null ) {
			add_option( self::OPT_REJECT_TPL, self::reject_defaults() );
		}
	}
}

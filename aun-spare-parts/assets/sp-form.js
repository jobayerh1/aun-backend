( function () {
	'use strict';

	var I18N = {
		en: {
			searching: 'Searching…', submitting: 'Submitting…',
			enter_number: 'Please enter your number.',
			choose_part: 'Please choose at least one part.',
			need_photo: 'Please add the required photo for: ',
			too_large: 'That photo is over 15 MB — please choose a smaller one for: ',
			net_err: 'Network error — please try again.',
			not_found: "We couldn't find that purchase.",
			verified: 'verified', on_record: 'on record', src_registered: 'registered', src_dealer: 'through a dealer',
			w_in: 'Yes — in warranty', w_out: 'No — out of warranty', w_unknown: 'Purchase date unknown',
			w_check: 'We will confirm this when we check your request',
			open_one: 'You already have a request in progress:',
			open_many: 'You already have {n} requests in progress:',
			open_track: 'Track it',
			dup_h: 'You have already requested this part',
			dup_body: 'We are still working on your earlier request. Sending it again will not make it faster — it only creates a second request we have to cancel.',
			dup_track: 'Track my existing request',
			dup_anyway: 'This is a different problem — submit anyway',
			dup_cancel: 'Cancel',
			chosen_photo: 'Your photo',
			too_large_1: 'That photo is over 15 MB — please choose a smaller one.',
			need_reg_date: 'Please enter the purchase date from your memo.',
			need_memo: 'Please add a photo of your shop memo, or choose “I don’t have the memo”.',
			need_model: 'Please choose your projector model.',
			otp_sending: 'Sending the code…', otp_enter: 'Please enter the code from the SMS.',
			otp_wait: 'Send a new code in {s} s', otp_resend: 'Send a new code'
		},
		bn: {
			searching: 'খোঁজা হচ্ছে…', submitting: 'জমা হচ্ছে…',
			enter_number: 'আপনার নম্বর লিখুন।',
			choose_part: 'অন্তত একটি পার্টস নির্বাচন করুন।',
			need_photo: 'এই অংশের জন্য ছবি দিন: ',
			too_large: 'ছবিটি ১৫ MB-এর বেশি — অনুগ্রহ করে ছোট ছবি দিন: ',
			net_err: 'নেটওয়ার্ক সমস্যা — আবার চেষ্টা করুন।',
			not_found: 'আপনার ক্রয় খুঁজে পাওয়া যায়নি।',
			verified: 'যাচাইকৃত', on_record: 'রেকর্ডে আছে', src_registered: 'রেজিস্টার করা', src_dealer: 'ডিলারের মাধ্যমে',
			w_check: 'অনুরোধ যাচাইয়ের সময় আমরা এটি নিশ্চিত করব',
			w_in: 'হ্যাঁ — ওয়ারেন্টিতে আছে', w_out: 'না — ওয়ারেন্টির বাইরে', w_unknown: 'ক্রয়ের তারিখ অজানা',
			open_one: 'আপনার একটি অনুরোধ ইতিমধ্যেই চলমান আছে:',
			open_many: 'আপনার ইতিমধ্যেই {n} টি অনুরোধ চলমান আছে:',
			open_track: 'ট্র্যাক করুন',
			dup_h: 'আপনি এই পার্টসটি ইতিমধ্যেই চেয়েছেন',
			dup_body: 'আপনার আগের অনুরোধটি নিয়ে আমরা এখনো কাজ করছি। আবার পাঠালে দ্রুত হবে না — বরং একটি দ্বিতীয় অনুরোধ তৈরি হবে যা আমাদের বাতিল করতে হবে।',
			dup_track: 'আমার চলমান অনুরোধ ট্র্যাক করুন',
			dup_anyway: 'এটি ভিন্ন সমস্যা — তবুও জমা দিন',
			dup_cancel: 'বাতিল',
			chosen_photo: 'আপনার ছবি',
			too_large_1: 'ছবিটি ১৫ MB-এর বেশি — অনুগ্রহ করে ছোট ছবি দিন।',
			need_reg_date: 'মেমো অনুযায়ী ক্রয়ের তারিখ দিন।',
			need_memo: 'দোকানের মেমোর ছবি দিন, অথবা “আমার কাছে মেমো নেই” বেছে নিন।',
			need_model: 'আপনার প্রজেক্টরের মডেল বেছে নিন।',
			otp_sending: 'কোড পাঠানো হচ্ছে…', otp_enter: 'SMS-এর কোডটি লিখুন।',
			otp_wait: '{s} সেকেন্ড পর নতুন কোড পাঠানো যাবে', otp_resend: 'নতুন কোড পাঠান'
		}
	};

	// Same ceiling the server enforces (see ajax_submit).
	var MAX_BYTES = 15 * 1024 * 1024;

	function init( root ) {
		var input     = root.querySelector( '.aun-sp-q' );
		var findBtn   = root.querySelector( '.aun-sp-find-btn' );
		var foundForm = root.querySelector( '.aun-sp-found' );
		// Bail on non-form roots (e.g. the tracking widget also carries .aun-sp).
		if ( ! findBtn || ! foundForm ) { return; }

		var ajax      = root.getAttribute( 'data-ajax' );
		var nonce     = root.getAttribute( 'data-nonce' );

		// Merge admin-edited translations (Spare Parts → Translations) over the defaults.
		try {
			var _o = JSON.parse( root.getAttribute( 'data-i18n' ) || 'null' );
			if ( _o ) {
				[ 'en', 'bn' ].forEach( function ( L ) {
					if ( _o[ L ] ) { for ( var k in _o[ L ] ) { I18N[ L ][ k ] = _o[ L ][ k ]; } }
				} );
			}
		} catch ( e ) {}

		var findMsg   = root.querySelector( '.aun-sp-find-msg' );
		var chooser   = root.querySelector( '.aun-sp-chooser' );
		var deviceSel = root.querySelector( '.aun-sp-device' );
		var submitBtn = root.querySelector( '.aun-sp-submit-btn' );
		var submitMsg = root.querySelector( '.aun-sp-submit-msg' );
		var doneBox   = root.querySelector( '.aun-sp-done' );
		var changeBtn = root.querySelector( '.aun-sp-change' );
		var cancelBtn = root.querySelector( '.aun-sp-cancel' );
		var editBox   = root.querySelector( '.aun-sp-edit' );
		var onfileBox = root.querySelector( '.aun-sp-onfile' );
		var changedFl = root.querySelector( '[name="contact_changed"]' );
		var forkBox   = root.querySelector( '.aun-sp-fork' );
		var partsPanel = root.querySelector( '.aun-sp-parts-panel' );
		var choosePartsBtn = root.querySelector( '.aun-sp-choose-parts' );
		var ongoingBox = root.querySelector( '.aun-sp-ongoing' );
		var summaryBox = root.querySelector( '.aun-sp-summary' );
		var manualBox  = root.querySelector( '.aun-sp-manual' );
		var dealerNote = root.querySelector( '.aun-sp-dealer-note' );
		var dateRow    = root.querySelector( '.aun-sp-kv-date' );
		var helpBox    = root.querySelector( '.aun-sp-help' );
		var whereBtn   = root.querySelector( '.aun-sp-where' );
		var noBoxBtn   = root.querySelector( '.aun-sp-nobox' );
		var regBox     = root.querySelector( '.aun-sp-register' );
		var regFields  = root.querySelector( '.aun-sp-reg-fields' );
		var regSkipBox = root.querySelector( '.aun-sp-reg-skip' );
		var regSkip    = root.querySelector( '[name="reg_skip"]' );
		var regModel   = root.querySelector( '.aun-sp-reg-model' );
		var regLink    = root.querySelector( '.aun-sp-dealer-reglink' );
		var doneReg    = root.querySelector( '.aun-sp-done-reg' );

		// 'auto' lets the server work out what was typed; 'manual' = continuing without a match.
		var searchBy   = 'auto';
		var foundQuery = '';
		var matches    = [];
		var selected   = 0;

		// Language comes from the server (TranslatePress / WP locale) — there is no
		// in-plugin toggle any more, so the widget always matches the page it sits on.
		var lang = root.getAttribute( 'data-lang' ) === 'en' ? 'en' : 'bn';
		function t( k ) { return ( I18N[ lang ] && I18N[ lang ][ k ] ) || I18N.en[ k ] || k; }
		function warrantyLabel( w ) {
			if ( w && w.check ) { return t( 'w_check' ); }
			if ( ! w || ! w.known ) { return t( 'w_unknown' ); }
			return w.in_warranty ? t( 'w_in' ) : t( 'w_out' );
		}

		function openEdit() { if ( editBox ) { editBox.hidden = false; } if ( onfileBox ) { onfileBox.hidden = true; } if ( changedFl ) { changedFl.value = '1'; } }
		function closeEdit() {
			if ( editBox ) {
				editBox.hidden = true;
				// Wipe anything typed — otherwise "use my details on file" still submits
				// the abandoned phone/address and the server ships to the wrong place.
				editBox.querySelectorAll( 'input, textarea' ).forEach( function ( f ) { f.value = ''; } );
			}
			if ( onfileBox ) { onfileBox.hidden = false; }
			if ( changedFl ) { changedFl.value = '0'; }
		}

		// Whether we already hold this customer's details decides what the delivery box asks.
		function contactMode( m, fresh ) {
			var need = m.kind === 'dealer' || m.kind === 'manual';
			if ( editBox ) {
				editBox.classList.toggle( 'is-need', need );
				editBox.classList.toggle( 'no-addr', ! m.has_address );
			}
			if ( need || ! m.has_address ) { openEdit(); } else if ( fresh ) { closeEdit(); }
		}

		// A dealer's unit nobody registered: offer to register it in the same step.
		// "I don't have the memo" just sends the request without registering.
		function memoMode( has ) {
			if ( regFields ) { regFields.hidden = ! has; }
			if ( regSkipBox ) { regSkipBox.hidden = has; }
			if ( regSkip ) { regSkip.value = has ? '0' : '1'; }
			if ( ! has && regBox ) {
				// Nothing they will not send rides along in the upload.
				var fi = regBox.querySelector( 'input[type=file]' );
				if ( fi && fi.value ) { fi.value = ''; fi.dispatchEvent( new Event( 'change' ) ); }
			}
		}
		function registerMode( m ) {
			var on = !! ( m && m.kind === 'dealer' && m.can_register );
			if ( regBox ) { regBox.hidden = ! on; }
			if ( regModel ) { regModel.hidden = ! ( on && m.need_model ); }
			// The dealer is shown, never asked (0.52.5).
			var regShop = regBox ? regBox.querySelector( '.aun-sp-reg-shop' ) : null;
			if ( regShop ) {
				regShop.querySelector( 'strong' ).textContent = ( on && m.reg_shop ) ? m.reg_shop : '';
				regShop.hidden = ! ( on && m.reg_shop );
			}
			// The date picker offers only possible days: from the day we supplied the
			// dealer to today (both from the server: the page itself may be cached).
			var rdate = regBox ? regBox.querySelector( '[name="reg_date"]' ) : null;
			if ( rdate && on ) {
				if ( m.reg_min ) { rdate.min = m.reg_min; }
				if ( m.reg_max ) { rdate.max = m.reg_max; }
				if ( rdate.value && ( ( rdate.min && rdate.value < rdate.min ) || ( rdate.max && rdate.value > rdate.max ) ) ) { rdate.value = ''; }
			}
			if ( regLink ) { regLink.hidden = on; }
			memoMode( true );
		}
		var noMemoBtn  = root.querySelector( '.aun-sp-nomemo' );
		var hasMemoBtn = root.querySelector( '.aun-sp-hasmemo' );
		if ( noMemoBtn ) { noMemoBtn.addEventListener( 'click', function () { memoMode( false ); } ); }
		if ( hasMemoBtn ) { hasMemoBtn.addEventListener( 'click', function () { memoMode( true ); } ); }

		if ( whereBtn && helpBox ) {
			whereBtn.addEventListener( 'click', function () {
				helpBox.hidden = ! helpBox.hidden;
				whereBtn.setAttribute( 'aria-expanded', helpBox.hidden ? 'false' : 'true' );
			} );
		}

		// No box, or nothing found: the same request form, with the model chosen by hand.
		if ( noBoxBtn ) {
			noBoxBtn.addEventListener( 'click', function () {
				searchBy   = 'manual';
				foundQuery = input.value.trim();
				root.classList.add( 'has-result' );
				matches    = [ { source: 'manual', kind: 'manual', order_number: '', has_address: false } ];
				selected   = 0;
				msg( findMsg, '' );
				if ( chooser ) { chooser.hidden = true; }
				if ( ongoingBox ) { ongoingBox.hidden = true; ongoingBox.textContent = ''; }
				if ( summaryBox ) { summaryBox.hidden = true; }
				if ( manualBox ) { manualBox.hidden = false; }
				if ( forkBox ) { forkBox.hidden = true; }
				if ( partsPanel ) { partsPanel.hidden = false; }
				contactMode( matches[ 0 ], true );
				registerMode( null );
				foundForm.hidden = false;
				foundForm.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
			} );
		}

		// ── Confirm the number a projector is registered to: one SMS code ──
		var otpBox = root.querySelector( '.aun-sp-otp' ), otpIn = root.querySelector( '[name="otp"]' );
		var otpErr = root.querySelector( '.aun-sp-otp-err' ), otpOk = root.querySelector( '.aun-sp-otp-ok' );
		var resendBtn = root.querySelector( '.aun-sp-otp-resend' ), phoneIn = root.querySelector( '[name="current_phone"]' );
		var vtoken = '', vphone = '', otpTimer = null, afterCode = null, otpFor = '';
		function registering() { return !! ( regBox && ! regBox.hidden && regSkip && regSkip.value !== '1' ); }
		function phoneNow() {
			var d = String( phoneIn ? phoneIn.value : '' ).replace( /[০-৯]/g, function ( c ) { return '০১২৩৪৫৬৭৮৯'.indexOf( c ); } ).replace( /\D+/g, '' );
			if ( d.indexOf( '880' ) === 0 ) { d = '0' + d.slice( 3 ); } else if ( d.indexOf( '88' ) === 0 && d.length === 13 ) { d = d.slice( 2 ); }
			return d;
		}
		function showOtp( on ) {
			if ( otpBox ) { otpBox.hidden = ! on; }
			if ( submitBtn ) { submitBtn.hidden = !! on; }
			if ( ! on && otpTimer ) { clearInterval( otpTimer ); otpTimer = null; }
		}
		function otpError( text ) {
			if ( otpErr ) { otpErr.textContent = text || ''; otpErr.hidden = ! text; }
			if ( boxWrap ) { boxWrap.classList.toggle( 'is-bad', !! text ); }
		}

		// The code, one box per digit. Typing moves on, Backspace goes back, a pasted or
		// SMS-autofilled code fills every box, and a full code is checked at once.
		var boxWrap = root.querySelector( '.aun-sp-otp-boxes' ), boxes = [];
		function codeDigits( s ) { return String( s || '' ).replace( /[০-৯]/g, function ( c ) { return '০১২৩৪৫৬৭৮৯'.indexOf( c ); } ).replace( /\D+/g, '' ); }
		function boxSync() {
			otpIn.value = boxes.map( function ( b ) { return b.value; } ).join( '' );
			boxes.forEach( function ( b ) { b.classList.toggle( 'is-filled', b.value !== '' ); } );
		}
		function boxesFull() { return boxes.length > 0 && otpIn.value.length === boxes.length; }
		function boxFill( from, text ) {
			var d = codeDigits( text );
			for ( var k = 0; k < d.length && from + k < boxes.length; k++ ) { boxes[ from + k ].value = d.charAt( k ); }
			boxSync();
			boxes[ Math.min( from + d.length, boxes.length - 1 ) ].focus();
			if ( boxesFull() ) { confirmCode(); }
		}
		function bindBox( b, i ) {
			var opt = { isRocket: true };
			b.addEventListener( 'input', function () {
				if ( otpErr && ! otpErr.hidden ) { otpError( '' ); }
				var v = codeDigits( b.value );
				if ( v.length > 1 ) { b.value = ''; boxFill( i, v ); return; } // pasted, or filled in from the SMS
				b.value = v; boxSync();
				if ( v && i < boxes.length - 1 ) { boxes[ i + 1 ].focus(); }
				if ( boxesFull() ) { confirmCode(); }
			}, opt );
			b.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Backspace' && b.value === '' && i > 0 ) { e.preventDefault(); boxes[ i - 1 ].value = ''; boxSync(); boxes[ i - 1 ].focus(); }
				else if ( e.key === 'ArrowLeft' && i > 0 ) { e.preventDefault(); boxes[ i - 1 ].focus(); }
				else if ( e.key === 'ArrowRight' && i < boxes.length - 1 ) { e.preventDefault(); boxes[ i + 1 ].focus(); }
				else if ( e.key === 'Enter' ) { confirmCode( e ); }
			}, opt );
			b.addEventListener( 'paste', function ( e ) {
				var cd = e.clipboardData || window.clipboardData;
				var txt = cd ? cd.getData( 'text' ) : '';
				if ( codeDigits( txt ) ) { e.preventDefault(); boxFill( 0, txt ); }
			}, opt );
			// Select the digit so a new one replaces it -- but only while the cursor is still
			// here: a late select() pulled the cursor back when typing ran ahead of it.
			b.addEventListener( 'focus', function () { setTimeout( function () { if ( document.activeElement === b && b.select ) { b.select(); } }, 0 ); }, opt );
		}
		function buildBoxes( n ) {
			if ( ! boxWrap ) { return; }
			boxWrap.textContent = ''; boxes = [];
			for ( var i = 0; i < n; i++ ) {
				var b = document.createElement( 'input' );
				b.type = 'text'; b.className = 'aun-sp-otp-box'; b.inputMode = 'numeric'; b.maxLength = n;
				b.setAttribute( 'autocomplete', 0 === i ? 'one-time-code' : 'off' );
				if ( 0 === i ) { b.id = boxWrap.getAttribute( 'data-id' ) + '-1'; }
				b.setAttribute( 'aria-label', ( boxWrap.getAttribute( 'data-digit' ) || '' ).replace( '{i}', i + 1 ).replace( '{n}', n ) );
				bindBox( b, i );
				boxWrap.appendChild( b ); boxes.push( b );
			}
			boxSync();
		}
		function clearBoxes( shake ) {
			boxes.forEach( function ( b ) { b.value = ''; } ); boxSync();
			if ( boxes[ 0 ] ) { boxes[ 0 ].focus(); }
			if ( shake && boxWrap ) { boxWrap.classList.remove( 'is-shake' ); void boxWrap.offsetWidth; boxWrap.classList.add( 'is-shake' ); }
		}
		function startWait( sec ) {
			if ( otpTimer ) { clearInterval( otpTimer ); }
			var left = Math.max( 0, parseInt( sec, 10 ) || 30 );
			var tick = function () {
				if ( left > 0 ) { resendBtn.disabled = true; resendBtn.textContent = t( 'otp_wait' ).replace( '{s}', lang === 'bn' ? String( left ).replace( /\d/g, function ( c ) { return '০১২৩৪৫৬৭৮৯'[ c ]; } ) : left ); left--; }
				else { resendBtn.disabled = false; resendBtn.textContent = t( 'otp_resend' ); clearInterval( otpTimer ); otpTimer = null; }
			};
			tick(); otpTimer = setInterval( tick, 1000 );
		}
		function otpAnswer( res ) {
			submitBtn.disabled = false; if ( otpOk ) { otpOk.disabled = false; }
			var data = ( res && res.data ) || {};
			if ( res && res.success ) {
				vtoken = data.vtoken || ''; vphone = phoneNow(); showOtp( false ); otpError( '' );
				var next = afterCode; afterCode = null; if ( next ) { next(); }
				return;
			}
			if ( data.code === 'otp_sent' ) {
				// Each piece looked up on its own: a missing one must never keep the box shut.
				var phEl = root.querySelector( '[data-f="otp-phone"]' ), lenEl = root.querySelector( '[data-f="otp-len"]' );
				var len = parseInt( data.length, 10 ) || 4;
				otpFor = data.phone || phoneNow();
				if ( phEl ) { phEl.textContent = otpFor; }
				if ( lenEl ) { lenEl.textContent = lang === 'bn' ? String( len ).replace( /\d/g, function ( c ) { return '০১২৩৪৫৬৭৮৯'[ c ]; } ) : String( len ); }
				otpIn.setAttribute( 'data-len', len );
				msg( submitMsg, '' ); otpError( '' ); showOtp( true ); buildBoxes( len ); if ( boxes[ 0 ] ) { boxes[ 0 ].focus(); } startWait( data.resend_wait );
				return;
			}
			if ( data.code === 'otp_wrong' || data.code === 'otp_expired' || data.code === 'otp_locked' ) {
				otpError( data.message || t( 'otp_enter' ) );
				clearBoxes( data.code === 'otp_wrong' );
				if ( data.code !== 'otp_wrong' ) { resendBtn.disabled = false; resendBtn.textContent = t( 'otp_resend' ); }
				return;
			}
			showOtp( false );
			msg( submitMsg, data.message || t( 'net_err' ), 'is-error' );
		}
		function askCode( then ) {
			if ( then ) { afterCode = then; }
			submitBtn.disabled = true; msg( submitMsg, t( 'otp_sending' ) );
			var fd = new FormData(); fd.append( 'phone', phoneNow() );
			var t0 = Date.now();
			post( 'aun_sp_reg_phone', fd ).then( otpAnswer ).catch( function ( e ) { reportFailure( 'regphone', e, fd, t0 ); submitBtn.disabled = false; msg( submitMsg, t( 'net_err' ), 'is-error' ); } );
		}
		function confirmCode( e ) {
			if ( e ) { e.preventDefault(); e.stopPropagation(); }
			var code = String( otpIn.value ).replace( /[০-৯]/g, function ( c ) { return '০১২৩৪৫৬৭৮৯'.indexOf( c ); } ).replace( /\D+/g, '' );
			if ( code.length < ( parseInt( otpIn.getAttribute( 'data-len' ), 10 ) || 4 ) ) { otpError( t( 'otp_enter' ) ); return; }
			if ( otpOk.disabled ) { return; } // already checking (a full code checks itself)
			otpOk.disabled = true;
			var fd = new FormData(); fd.append( 'phone', phoneNow() ); fd.append( 'otp', code );
			var t0 = Date.now();
			post( 'aun_sp_reg_phone', fd ).then( otpAnswer ).catch( function ( e ) { reportFailure( 'regphone', e, fd, t0 ); otpOk.disabled = false; otpError( t( 'net_err' ) ); } );
		}
		if ( otpOk ) {
			otpOk.addEventListener( 'click', confirmCode, { isRocket: true } );
			resendBtn.addEventListener( 'click', function ( e ) { e.stopPropagation(); if ( ! resendBtn.disabled ) { askCode(); } }, { isRocket: true } );
			root.querySelector( '.aun-sp-otp-change' ).addEventListener( 'click', function ( e ) {
				e.stopPropagation(); showOtp( false ); if ( phoneIn ) { phoneIn.focus(); }
			}, { isRocket: true } );
		}
		// A different number needs its own code. Only a REAL change closes the box: WP
		// Rocket replays the typing it held back while loading, and a replayed "input"
		// (same number) would shut the code box the moment it opened.
		if ( phoneIn ) {
			phoneIn.addEventListener( 'input', function () {
				var now = phoneNow();
				if ( now !== vphone ) { vtoken = ''; }
				if ( otpBox && ! otpBox.hidden && now !== otpFor ) { showOtp( false ); }
			}, { isRocket: true } );
		}

		if ( changeBtn ) { changeBtn.addEventListener( 'click', openEdit ); }
		if ( cancelBtn ) { cancelBtn.addEventListener( 'click', closeEdit ); }

		// Fork: after a match the customer first chooses "spare part" or "send projector".
		// "Send projector" is a plain link; "spare part" reveals the parts/delivery panel.
		// The tapped row turns blue at once and the other clears: "Send for service" opens
		// another page, so without this nothing on screen answered the tap while it loaded.
		var forkCards = root.querySelectorAll( '.aun-sp-fork-card' );
		function pickFork( card ) {
			Array.prototype.forEach.call( forkCards, function ( c ) { c.classList.toggle( 'is-picked', c === card ); } );
		}
		Array.prototype.forEach.call( forkCards, function ( c ) {
			c.addEventListener( 'click', function () { pickFork( c ); }, { isRocket: true } );
		} );
		// Back from the service page, the browser restores this page exactly as it was left.
		// Clear the pick on the way OUT (pagehide). A 'pageshow' listener set up here did not
		// fire on the live site: this script runs inside WP Rocket's delayed-script phase,
		// which re-routes pageshow listeners added during it (one added later does hear it).
		window.addEventListener( 'pagehide', function () { pickFork( null ); }, { isRocket: true } );

		function resetFork() { pickFork( null ); if ( forkBox ) { forkBox.hidden = false; } if ( partsPanel ) { partsPanel.hidden = true; } }

		// After "Find": the customer must SEE the question, not only "We found your
		// projector" (on a phone the choice used to sit below the fold). Scroll only when
		// the choice is not already fully on screen, and keep the result's top clear of
		// the theme's sticky header.
		function showResult() {
			var target = ( forkBox && ! forkBox.hidden ) ? forkBox : foundForm;
			var r = target.getBoundingClientRect();
			if ( r.top >= 0 && r.bottom <= window.innerHeight ) { return; }
			var hdr = document.querySelector( '.header-wrapper.stuck, #header.has-sticky .header-wrapper' );
			var gap = ( hdr ? hdr.getBoundingClientRect().height : 0 ) + 16;
			var top = foundForm.getBoundingClientRect().top + window.pageYOffset - gap;
			// If the result plus the choice is taller than the screen, bring the choice up instead.
			if ( r.bottom - foundForm.getBoundingClientRect().top > window.innerHeight - gap ) {
				top = r.top + window.pageYOffset - gap;
			}
			window.scrollTo( { top: Math.max( 0, top ), behavior: 'smooth' } );
		}
		if ( choosePartsBtn ) {
			choosePartsBtn.addEventListener( 'click', function () {
				if ( forkBox ) { forkBox.hidden = true; }
				if ( partsPanel ) { partsPanel.hidden = false; partsPanel.scrollIntoView( { behavior: 'smooth', block: 'nearest' } ); }
			} );
		}

		function msg( el, text, kind ) { el.textContent = text || ''; el.classList.remove( 'is-error', 'is-ok' ); if ( kind ) { el.classList.add( kind ); } }

		// ── When the customer sees "Network error", record WHY in the server log ──
		// That message covers anything that is not a JSON answer: a dropped mobile
		// upload, a timeout, the host's "Checking your browser" page, a server error
		// page. Those happen before WordPress runs, so the server never logged them.
		// readJSON keeps what actually came back; reportFailure sends one short line
		// to the log -- best effort, it never blocks or delays the customer.
		function readJSON( r ) {
			return r.text().then( function ( txt ) {
				try { return JSON.parse( txt ); } catch ( e ) {
					var err = new Error( 'not json' );
					err.status  = r.status;
					err.snippet = String( txt ).slice( 0, 200 );
					throw err;
				}
			} );
		}
		function reportFailure( step, err, fd, t0 ) {
			try {
				var bytes = 0;
				if ( fd && fd.forEach ) {
					fd.forEach( function ( v ) { if ( v && typeof v === 'object' && typeof v.size === 'number' ) { bytes += v.size; } } );
				}
				var rf = new FormData();
				rf.append( 'action', 'aun_sp_client_error' );
				rf.append( 'step', step );
				rf.append( 'status', ( err && err.status ) ? err.status : 0 );
				rf.append( 'detail', ( err && err.snippet ) ? err.snippet : ( ( err && err.message ) ? err.message : String( err ) ) );
				rf.append( 'bytes', bytes );
				rf.append( 'ms', t0 ? ( Date.now() - t0 ) : 0 );
				rf.append( 'online', ( navigator.onLine === false ) ? '0' : '1' );
				if ( navigator.sendBeacon && navigator.sendBeacon( ajax, rf ) ) { return; }
				fetch( ajax, { method: 'POST', body: rf, keepalive: true } ).catch( function () {} );
			} catch ( e ) {}
		}

		// POST helper with one automatic retry on a stale nonce: the page (and its
		// embedded nonce) can be served from a long-lived cache, so on bad_nonce we
		// fetch a fresh nonce from admin-ajax and re-send the same request once.
		function post( action, fd ) {
			fd.append( 'action', action );
			fd.append( '_nonce', nonce );
			// admin-ajax runs outside TranslatePress's URL context, so tell the server
			// which language this page was rendered in (it replies in that language).
			fd.append( 'lang', lang );
			return fetch( ajax, { method: 'POST', credentials: 'same-origin', body: fd } )
				.then( readJSON )
				.then( function ( res ) {
					if ( res && ! res.success && res.data && res.data.code === 'bad_nonce' ) {
						var nf = new FormData();
						nf.append( 'action', 'aun_sp_nonce' );
						return fetch( ajax, { method: 'POST', credentials: 'same-origin', body: nf } )
							.then( readJSON )
							.then( function ( nr ) {
								if ( ! nr || ! nr.success || ! nr.data || ! nr.data.nonce ) { return res; }
								nonce = nr.data.nonce;
								fd.set( '_nonce', nonce );
								return fetch( ajax, { method: 'POST', credentials: 'same-origin', body: fd } ).then( readJSON );
							} );
					}
					return res;
				} );
		}

		// ── "You already have a request in progress" ────────────────────────────────
		// Shown as soon as we recognise the customer, i.e. BEFORE they fill anything
		// in. Most duplicate submissions are people who forgot they already asked.
		function renderOngoing( list ) {
			if ( ! ongoingBox ) { return; }
			ongoingBox.textContent = '';
			if ( ! list || ! list.length ) { ongoingBox.hidden = true; return; }

			var head = document.createElement( 'div' );
			head.className = 'aun-sp-ongoing-h';
			head.textContent = list.length === 1 ? t( 'open_one' ) : t( 'open_many' ).replace( '{n}', list.length );
			ongoingBox.appendChild( head );

			list.forEach( function ( o ) {
				var row = document.createElement( 'div' );
				row.className = 'aun-sp-ongoing-row';

				var left = document.createElement( 'div' );
				var ref  = document.createElement( 'strong' );
				ref.textContent = o.ref;
				left.appendChild( ref );
				var meta = document.createElement( 'div' );
				meta.className = 'aun-sp-ongoing-meta';
				meta.textContent = ( o.parts || '' ) + ( o.created ? ' · ' + o.created : '' );
				left.appendChild( meta );
				row.appendChild( left );

				var right = document.createElement( 'div' );
				right.className = 'aun-sp-ongoing-right';
				var chip = document.createElement( 'span' );
				chip.className = 'aun-sp-warranty mid';
				chip.textContent = o.status;
				right.appendChild( chip );
				if ( o.url ) {
					var a = document.createElement( 'a' );
					a.className = 'aun-sp-ongoing-link';
					a.href = o.url;
					a.textContent = t( 'open_track' ) + ' →';
					right.appendChild( a );
				}
				row.appendChild( right );
				ongoingBox.appendChild( row );
			} );
			ongoingBox.hidden = false;
		}

		// ── Duplicate confirmation ──────────────────────────────────────────────────
		// The server refuses a submission that overlaps an open request unless the
		// customer explicitly confirms. This is that confirmation: a modal naming the
		// existing request, with "track it" as the easy path and an explicit opt-in to
		// continue. Resubmits the SAME FormData plus confirm_duplicate=1.
		function showDuplicateDialog( dupes, resubmit ) {
			var ov = document.createElement( 'div' );
			ov.className = 'aun-sp-modal';

			var box = document.createElement( 'div' );
			box.className = 'aun-sp-modal-box';
			box.setAttribute( 'role', 'dialog' );
			box.setAttribute( 'aria-modal', 'true' );

			var h = document.createElement( 'div' );
			h.className = 'aun-sp-modal-h';
			h.textContent = t( 'dup_h' );
			box.appendChild( h );

			var p = document.createElement( 'p' );
			p.className = 'aun-sp-modal-p';
			p.textContent = t( 'dup_body' );
			box.appendChild( p );

			( dupes || [] ).forEach( function ( d ) {
				var row = document.createElement( 'div' );
				row.className = 'aun-sp-modal-row';
				var s = document.createElement( 'strong' );
				s.textContent = d.ref;
				row.appendChild( s );
				var m = document.createElement( 'div' );
				m.className = 'aun-sp-ongoing-meta';
				m.textContent = ( d.parts || '' ) + ( d.created ? ' · ' + d.created : '' );
				row.appendChild( m );
				var chip = document.createElement( 'span' );
				chip.className = 'aun-sp-warranty mid';
				chip.textContent = d.status;
				row.appendChild( chip );
				box.appendChild( row );
			} );

			var acts = document.createElement( 'div' );
			acts.className = 'aun-sp-modal-actions';

			var trackUrl = ( dupes && dupes[0] && dupes[0].url ) || root.getAttribute( 'data-track-url' ) || '';
			if ( trackUrl ) {
				var go = document.createElement( 'a' );
				go.className = 'aun-sp-btn';
				go.href = trackUrl;
				go.textContent = t( 'dup_track' );
				acts.appendChild( go );
			}

			var anyway = document.createElement( 'button' );
			anyway.type = 'button';
			anyway.className = 'aun-sp-btn aun-sp-btn-ghost';
			anyway.textContent = t( 'dup_anyway' );
			anyway.addEventListener( 'click', function () { close(); resubmit(); } );
			acts.appendChild( anyway );

			var cancel = document.createElement( 'button' );
			cancel.type = 'button';
			cancel.className = 'aun-sp-modal-cancel';
			cancel.textContent = t( 'dup_cancel' );
			cancel.addEventListener( 'click', function () { close(); } );
			acts.appendChild( cancel );

			box.appendChild( acts );
			ov.appendChild( box );

			function close() {
				if ( ov.parentNode ) { ov.parentNode.removeChild( ov ); }
				document.removeEventListener( 'keydown', onKey );
			}
			function onKey( e ) { if ( e.key === 'Escape' ) { close(); } }
			ov.addEventListener( 'click', function ( e ) { if ( e.target === ov ) { close(); } } );
			document.addEventListener( 'keydown', onKey );

			document.body.appendChild( ov );
			anyway.focus();
		}

		function rebuildDropdown() {
			deviceSel.innerHTML = '';
			matches.forEach( function ( m, i ) {
				var opt = document.createElement( 'option' );
				opt.value = String( i );
				opt.textContent = ( m.model || 'Purchase' ) + ' — ' + ( m.purchase_date || '' ) + ' (' + warrantyLabel( m.warranty ) + ')';
				deviceSel.appendChild( opt );
			} );
		}

		function doFind() {
			var q = input.value.trim();
			if ( ! q ) { msg( findMsg, t( 'enter_number' ), 'is-error' ); return; }
			findBtn.disabled = true;
			msg( findMsg, t( 'searching' ) );
			// Clear any previously found purchase, so a new search that finds nothing (or
			// errors) never leaves a stale result showing below.
			foundForm.hidden = true;
			searchBy = 'auto';
			root.classList.remove( 'has-result' );
			if ( noBoxBtn ) { noBoxBtn.classList.remove( 'is-on' ); }
			if ( manualBox ) { manualBox.hidden = true; }
			if ( summaryBox ) { summaryBox.hidden = false; }
			if ( chooser ) { chooser.hidden = true; }
			if ( ongoingBox ) { ongoingBox.hidden = true; ongoingBox.textContent = ''; }
			matches = [];
			var fd = new FormData();
			fd.append( 'search_by', searchBy );
			fd.append( 'query', q );
			var findT0 = Date.now();
			post( 'aun_sp_find', fd ).then( function ( res ) {
				findBtn.disabled = false;
				if ( ! res || ! res.success ) {
					msg( findMsg, ( res && res.data && res.data.message ) || t( 'not_found' ), 'is-error' );
					// A dead end is the one thing this page must not be: bring the way on forward.
					if ( noBoxBtn && res && res.data && res.data.code === 'not_found' ) { noBoxBtn.classList.add( 'is-on' ); }
					return;
				}
				matches    = res.data.matches || [];
				foundQuery = q;
				if ( ! matches.length ) { msg( findMsg, t( 'not_found' ), 'is-error' ); return; }
				msg( findMsg, '' );
				root.classList.add( 'has-result' );
				if ( matches.length > 1 ) { rebuildDropdown(); chooser.hidden = false; } else { chooser.hidden = true; }
				selectMatch( 0, true );
				renderOngoing( res.data.ongoing );
				resetFork();
				foundForm.hidden = false;
				showResult();
			} ).catch( function ( e ) { findBtn.disabled = false; reportFailure( 'find', e, null, findT0 ); msg( findMsg, t( 'net_err' ), 'is-error' ); } );
		}

		findBtn.addEventListener( 'click', doFind );
		input.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Enter' ) { e.preventDefault(); doFind(); } } );
		if ( deviceSel ) { deviceSel.addEventListener( 'change', function () { selectMatch( parseInt( deviceSel.value, 10 ) || 0, false ); } ); }

		function setField( name, value ) { var el = foundForm.querySelector( '[data-f="' + name + '"]' ); if ( el ) { el.textContent = value || '—'; } }

		function selectMatch( idx, prefill ) {
			selected = idx;
			var m = matches[ idx ];
			if ( ! m ) { return; }
			setField( 'model', m.model );
			setField( 'purchase_date', m.purchase_date );
			setField( 'masked_phone', m.masked_phone );
			setField( 'masked_address', m.masked_address );

			var w   = m.warranty || {};
			var wEl = foundForm.querySelector( '.aun-sp-warranty' );
			if ( wEl ) {
				wEl.textContent = warrantyLabel( w );
				wEl.classList.remove( 'in', 'out', 'unknown' );
				wEl.classList.add( ! w.known ? 'unknown' : ( w.in_warranty ? 'in' : 'out' ) );
			}
			var src = foundForm.querySelector( '.aun-sp-source' );
			if ( src ) {
				src.textContent = m.kind === 'dealer' ? t( 'src_dealer' ) : ( m.source === 'registered' ? t( 'src_registered' ) : ( m.source === 'erp' ? t( 'verified' ) : t( 'on_record' ) ) );
			}
			// A dealer's purchase date is not the customer's: show none rather than the wrong one.
			if ( dateRow ) { dateRow.style.display = m.kind === 'dealer' ? 'none' : ''; }
			if ( dealerNote ) { dealerNote.hidden = m.kind !== 'dealer'; }

			contactMode( m, prefill );
			registerMode( m );
		}

		// Ticking a part reveals its quantity picker and (if any) its photo box.
		// The picker is a plain <select> so there is nothing to validate client-side —
		// and it renders as a native wheel on phones, which beats tiny +/− buttons.
		foundForm.querySelectorAll( '.aun-sp-part input[type=checkbox]' ).forEach( function ( cb ) {
			cb.addEventListener( 'change', function () {
				var up = foundForm.querySelector( '.aun-sp-upload[data-part="' + cb.value + '"]' );
				if ( up ) { up.hidden = ! cb.checked; }
				var qt = foundForm.querySelector( '.aun-sp-qty[data-part="' + cb.value + '"]' );
				if ( qt ) {
					qt.hidden = ! cb.checked;
					// Reset to 1 when unticked so a hidden 3 can't ride along later.
					if ( ! cb.checked ) {
						var qi = qt.querySelector( '.aun-sp-qty-in' );
						if ( qi ) { qi.value = '1'; }
					}
				}
			} );
		} );

		// "Can't find the number?" on a guided part (the heat glass): the customer sends a
		// photo of the old part instead and STAYS on this row -- the reason they used to
		// file glass under another part. The photo is still asked for; only what to
		// photograph changes, and the request records which kind they sent.
		foundForm.querySelectorAll( '.aun-sp-alt-btn' ).forEach( function ( btn ) {
			var up  = btn.closest( '.aun-sp-upload' );
			var inp = up && up.parentNode.querySelector( 'input[name="alt[' + up.getAttribute( 'data-part' ) + ']"]' );
			btn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				var on = btn.getAttribute( 'aria-pressed' ) !== 'true';
				btn.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				btn.textContent = btn.getAttribute( on ? 'data-on' : 'data-off' );
				up.classList.toggle( 'is-alt', on );
				up.querySelectorAll( '.aun-sp-gstep-main' ).forEach( function ( el ) { el.hidden = on; } );
				var alt = up.querySelector( '.aun-sp-gstep-alt' );
				if ( alt ) { alt.hidden = ! on; }
				if ( inp ) { inp.value = on ? '1' : '0'; }
			}, { isRocket: true } );
		} );

		// A quantity above 1 is unusual, so make it visibly deliberate once chosen.
		foundForm.querySelectorAll( '.aun-sp-qty-in' ).forEach( function ( sel ) {
			sel.addEventListener( 'change', function () {
				sel.closest( '.aun-sp-qty' ).classList.toggle( 'is-multi', parseInt( sel.value, 10 ) > 1 );
			} );
		} );

		// Show the photo the customer just picked, as the same thumbnail as the
		// "see example" photo — tap it to see it large in the same lightbox. This lets
		// them check the serial is actually readable BEFORE sending, and an oversize
		// file is refused right here instead of after a long upload on mobile data.
		foundForm.querySelectorAll( '.aun-sp-upload input[type=file]' ).forEach( function ( fi ) {
			var up   = fi.closest( '.aun-sp-upload' );
			var part = up ? up.getAttribute( 'data-part' ) : '';
			var cb   = part ? foundForm.querySelector( '.aun-sp-part input[type=checkbox][value="' + part + '"]' ) : null;
			var nm   = cb && cb.parentNode.querySelector( 'span' );
			var pname = nm ? nm.textContent.trim() : '';

			var box = document.createElement( 'div' );
			box.className = 'aun-sp-upload-preview';
			box.hidden = true;
			fi.parentNode.insertBefore( box, fi.nextSibling );

			var blob = '';
			fi.addEventListener( 'change', function () {
				if ( blob ) { URL.revokeObjectURL( blob ); blob = ''; }
				box.textContent = '';
				box.hidden = true;
				var f = fi.files && fi.files[0];
				if ( ! f ) { return; }
				if ( f.size > MAX_BYTES ) {
					fi.value = '';
					var w = document.createElement( 'span' );
					w.className = 'aun-sp-upload-warn';
					w.textContent = t( 'too_large_1' );
					box.appendChild( w );
					box.hidden = false;
					return;
				}
				if ( ! window.URL || ! URL.createObjectURL ) { return; }
				blob = URL.createObjectURL( f );
				var cap = pname ? t( 'chosen_photo' ) + ' · ' + pname : t( 'chosen_photo' );
				var a = document.createElement( 'a' );
				a.className = 'aun-sp-refimg';
				a.href = blob;
				a.setAttribute( 'data-full', blob );
				a.setAttribute( 'data-caption', cap );
				a.title = cap;
				var img = document.createElement( 'img' );
				img.src = blob;
				img.alt = cap;
				a.appendChild( img );
				var lb = document.createElement( 'span' );
				lb.textContent = t( 'chosen_photo' );
				a.appendChild( lb );
				box.appendChild( a );
				box.hidden = false;
			} );
		} );

		foundForm.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var checked = foundForm.querySelectorAll( '.aun-sp-part input:checked' );
			if ( ! checked.length ) { msg( submitMsg, t( 'choose_part' ), 'is-error' ); return; }

			var missing = null, tooLarge = null;
			checked.forEach( function ( cb ) {
				var up = foundForm.querySelector( '.aun-sp-upload[data-part="' + cb.value + '"]' );
				if ( ! up ) { return; }
				var file   = up.querySelector( 'input[type=file]' );
				var nameEl = cb.parentNode.querySelector( 'span' );
				var pname  = nameEl ? nameEl.textContent.trim() : cb.value;
				if ( up.getAttribute( 'data-required' ) === '1' && ( ! file || ! file.files.length ) ) {
					missing = pname;
				}
				if ( file && file.files.length && file.files[0].size > 15 * 1024 * 1024 ) {
					tooLarge = pname;
				}
			} );
			if ( missing ) { msg( submitMsg, t( 'need_photo' ).replace( /\s*$/, '' ) + ' ' + missing, 'is-error' ); return; }
			if ( tooLarge ) { msg( submitMsg, t( 'too_large' ).replace( /\s*$/, '' ) + ' ' + tooLarge, 'is-error' ); return; }

			if ( regBox && ! regBox.hidden && regSkip && regSkip.value !== '1' ) {
				var rd = regBox.querySelector( '[name="reg_date"]' );
				var rm = regBox.querySelector( '[name="reg_model"]' );
				var rf = regBox.querySelector( '[name="reg_memo"]' );
				if ( ! rd || ! rd.value || ( rd.max && rd.value > rd.max ) ) { msg( submitMsg, t( 'need_reg_date' ), 'is-error' ); return; }
				if ( rd.min && rd.min > '2015-01-01' && rd.value < rd.min ) {
					var dm = new Date( rd.min + 'T12:00:00' );
					msg( submitMsg, t( 'reg_date_min' ).replace( '{date}', dm.toLocaleDateString( lang === 'bn' ? 'bn-BD' : 'en-GB', { day: 'numeric', month: 'long', year: 'numeric' } ) ), 'is-error' );
					return;
				}
				if ( regModel && ! regModel.hidden && rm && ! rm.value ) { msg( submitMsg, t( 'need_model' ), 'is-error' ); return; }
				if ( ! rf || ! rf.files.length ) { msg( submitMsg, t( 'need_memo' ), 'is-error' ); return; }
				if ( rf.files[0].size > MAX_BYTES ) { msg( submitMsg, t( 'too_large_1' ), 'is-error' ); return; }
			}

			// Registering the projector: the number must receive a code first.
			if ( registering() && ( ! vtoken || vphone !== phoneNow() ) ) {
				askCode( function () { send( false ); } );
				return;
			}
			send( false );

			// confirmed=true replays the exact same submission with the duplicate
			// override, after the customer has said yes in the dialog.
			function send( confirmed ) {
				var m = matches[ selected ] || {};
				submitBtn.disabled = true;
				msg( submitMsg, t( 'submitting' ) );
				var fd = new FormData( foundForm );
				fd.append( 'search_by', searchBy );
				fd.append( 'query', foundQuery );
				fd.append( 'selected_source', m.source || '' );
				fd.append( 'selected_order', m.order_number || '' );
				if ( confirmed ) { fd.append( 'confirm_duplicate', '1' ); }
				fd.append( 'vtoken', vtoken );

				var subT0 = Date.now();
				post( 'aun_sp_submit', fd ).then( function ( res ) {
					submitBtn.disabled = false;
					if ( ! res || ! res.success ) {
						// The server refused because this overlaps an open request — ask.
						if ( res && res.data && res.data.code === 'duplicate' ) {
							msg( submitMsg, '' );
							showDuplicateDialog( res.data.duplicates, function () { send( true ); } );
							return;
						}
						// The confirmed number ran out (30 min) or changed: a new code.
						if ( res && res.data && res.data.code === 'otp_needed' ) {
							vtoken = '';
							askCode( function () { send( confirmed ); } );
							return;
						}
						if ( ! ( res && res.data && res.data.message ) ) {
							reportFailure( 'submit', { status: 'answer-without-message', snippet: JSON.stringify( res ).slice( 0, 200 ) }, fd, subT0 );
						}
						msg( submitMsg, ( res && res.data && res.data.message ) || t( 'net_err' ), 'is-error' );
						return;
					}
					root.querySelectorAll( '.aun-sp-ref' ).forEach( function ( el ) { el.textContent = res.data.ref; } );
					// Deep-link the "Track this request" button straight to this reference.
					var tl = root.querySelector( '.aun-sp-track-link' );
					if ( tl ) {
						var base = tl.getAttribute( 'href' ) || '';
						tl.setAttribute( 'href', base + ( base.indexOf( '?' ) > -1 ? '&' : '?' ) + 'ref=' + encodeURIComponent( res.data.ref ) );
					}
					if ( doneReg ) { doneReg.hidden = ! res.data.registered; }
					root.querySelector( '.aun-sp-find-step' ).hidden = true;
					foundForm.hidden = true;
					doneBox.hidden = false;
					doneBox.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
				} ).catch( function ( e ) { submitBtn.disabled = false; reportFailure( 'submit', e, fd, subT0 ); msg( submitMsg, t( 'net_err' ), 'is-error' ); } );
			}
		} );
	}

	// The reference-image lightbox lives in sp-lightbox.js (shared with the tracking
	// page) and binds itself via a delegated listener — nothing to wire up here.

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '.aun-sp' ).forEach( init );
	} );
} )();

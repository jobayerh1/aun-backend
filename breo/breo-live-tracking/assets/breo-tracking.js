/* Breo Live Tracking 2.0: submit the lookup, render the server's HTML, and on a stale cached nonce
 * ('bad_nonce') mint a fresh one and replay exactly once. The customer's other orders are buttons
 * that search that order. Listeners carry {isRocket:true} so WP Rocket's Delay JS (if it is ever
 * switched on) does not park them until the first interaction. */
(function () {
	'use strict';
	var cfg = window.breoTracking;
	var root = document.querySelector('[data-breo-trk]');
	if (!cfg || !root) return;

	var form = root.querySelector('form');
	var input = root.querySelector('#breo-trk-q');
	var btn = root.querySelector('.breo-trk__btn');
	var out = root.querySelector('.breo-trk__result');
	var t = cfg.i18n || {};
	var lang = root.getAttribute('data-lang') || cfg.lang || 'en';
	var busy = false;

	function esc(s) {
		var d = document.createElement('div');
		d.textContent = String(s);
		return d.innerHTML;
	}
	function note(msg) { out.innerHTML = '<div class="breo-trk-note is-error" role="alert">' + esc(msg) + '</div>'; }
	function post(data) {
		var fd = new FormData();
		Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
		return fetch(cfg.ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.catch(function () { return { success: false, data: t.conn }; });
	}
	function reveal() {
		var top = out.getBoundingClientRect().top;
		if (top > window.innerHeight * 0.55 || top < 0) {
			out.scrollIntoView({ behavior: 'smooth', block: 'start' });
		}
	}
	function lookup(q, retried) {
		return post({ action: 'breo_track_order', search: q, nonce: cfg.nonce, lang: lang }).then(function (res) {
			if (res && res.success) {
				out.innerHTML = res.data.html;
				reveal();
				return;
			}
			var d = res ? res.data : null;
			if (d && d.code === 'bad_nonce' && !retried) {
				return post({ action: 'breo_track_nonce' }).then(function (n) {
					if (n && n.success && n.data && n.data.nonce) {
						cfg.nonce = n.data.nonce;
						return lookup(q, true);
					}
					note(t.reload);
				});
			}
			note(typeof d === 'string' ? d : (d && d.message) || t.generic);
		});
	}
	function run() {
		if (busy) return;
		var q = input.value.trim();
		if (!q) { note(t.empty); input.focus(); return; }
		busy = true;
		btn.disabled = true;
		btn.textContent = t.tracking;
		out.innerHTML = '<div class="breo-trk-loading"><span></span>' + esc(t.fetching) + '</div>';
		lookup(q, false).then(function () {
			busy = false;
			btn.disabled = false;
			btn.textContent = t.track;
		});
	}

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		run();
	}, { isRocket: true });

	// "Your other orders": search that order.
	out.addEventListener('click', function (e) {
		var b = e.target && e.target.closest ? e.target.closest('[data-breo-trk-search]') : null;
		if (!b) return;
		e.preventDefault();
		input.value = b.getAttribute('data-breo-trk-search');
		run();
	}, { isRocket: true });

	// Deep link: /track-order/?order=1024 runs the lookup straight away.
	if (input.value.trim()) {
		run();
	}
})();

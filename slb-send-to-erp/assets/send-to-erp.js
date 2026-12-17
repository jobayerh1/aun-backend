/* SLB Send to ERP: the pop-up on the order screen. Every check is the ERP's (preview); this only shows it
   and collects the corrections: customer, delivery address, serials, sell note, advance, transaction number. */
(function ($) {
	'use strict';
	var C = window.SLB_STE || {};
	var state = null; // { order, data: {payload, info, erp}, edit }

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function money(n) {
		var v = Number(n || 0);
		return C.currency + v.toLocaleString('en-US', { minimumFractionDigits: v % 1 ? 2 : 0, maximumFractionDigits: 2 });
	}

	function modal() {
		var $m = $('#slb-ste-modal');
		if (!$m.length) {
			$m = $('<div id="slb-ste-modal" role="dialog" aria-modal="true" aria-labelledby="slb-ste-title"><div class="slb-ste-card">' +
				'<div class="slb-ste-head"><h2 id="slb-ste-title">Send to ERP</h2><button type="button" class="slb-ste-x" aria-label="Close">&times;</button></div>' +
				'<div class="slb-ste-body"></div><div class="slb-ste-foot"></div></div></div>').appendTo('body');
			$m.on('click', '.slb-ste-x, .slb-ste-close', close);
		}
		return $m;
	}
	function close() {
		$('#slb-ste-modal').hide();
		$('body').removeClass('slb-ste-open-body');
	}

	function loading(msg) {
		var $m = modal().show();
		$('body').addClass('slb-ste-open-body');
		$m.find('.slb-ste-body').html('<p class="slb-ste-wait"><span class="spinner is-active"></span>' + esc(msg) + '</p>');
		$m.find('.slb-ste-foot').empty();
	}

	function call(action, done) {
		$.ajax({ url: C.ajax, type: 'POST', timeout: 130000, dataType: 'json',
			data: { action: action, nonce: C.nonce, order_id: state.order, edit: JSON.stringify(state.edit) } })
			.done(function (r) {
				if (!r || typeof r !== 'object') {
					return done(null, { msg: 'Your login on this page has expired. Reload the page and try again.' });
				}
				done(r.success ? r.data : null, r.success ? null : (r.data || {}));
			})
			.fail(function (x, kind) {
				var m = x.status === 403 || x.responseText === '-1' ? 'Your login on this page has expired. Reload the page and try again.'
					: kind === 'timeout' || x.status === 0 || x.status >= 500
						? 'The website did not answer in time (' + (x.status || kind) + ').' + (action === 'slb_ste_create' ? ' The sale may or may not have been created: press "Check again".' : ' Try again.')
						: 'The website could not be reached (' + x.status + '). Try again.';
				done(null, { msg: m, uncertain: action === 'slb_ste_create' });
			});
	}

	function preview() {
		loading('Checking the order with the ERP…');
		call('slb_ste_preview', function (data, err) {
			if (!data) {
				return fatal(err.msg);
			}
			state.data = data;
			state.uncertain = false;
			C.districts = data.lists.districts;
			C.division = data.lists.division;
			C.methods = data.lists.methods;
			if (data.sent) {
				$('#slb-ste-box-inner').html('<p class="slb-ste-done">In the ERP: <strong>' + esc(data.sent) + '</strong></p>');
			}
			if (!state.edit.customer) {
				// first look: start from the order, with the customer the ERP found
				var c = $.extend({}, data.payload.customer);
				c.contact_id = data.erp.contact ? data.erp.contact.id : 0;
				c.new = false; // several customers with this phone: staff choose (the ERP asks)
				state.edit.customer = c;
				state.edit.shipping_address = data.payload.shipping_address;
				state.edit.sale_note = data.payload.sale_note;
				state.edit.serials = {};
				state.edit.transaction_no = data.payload.payments[0] ? data.payload.payments[0].transaction_no : '';
				state.edit.advance = { amount: '', method: C.advance, transaction_no: '' };
			}
			render();
		});
	}

	function fatal(msg) {
		var $m = modal();
		$m.find('.slb-ste-body').html('<div class="slb-ste-problems"><p>' + esc(msg || 'Something went wrong.') + '</p></div>');
		$m.find('.slb-ste-foot').html('<button type="button" class="button slb-ste-close">Close</button>');
	}

	function render() {
		var d = state.data, p = d.payload, info = d.info, erp = d.erp, e = state.edit, h = [];
		var $m = modal();
		$m.find('#slb-ste-title').text('Send order #' + info.order_number + ' to ERP');

		if (d.sent) {
			h.push('<div class="slb-ste-ok">Already sent: ERP invoice <strong>' + esc(d.sent) + '</strong>.</div>');
		}
		// what kind of order
		h.push('<div class="slb-ste-chips">' +
			(info.online ? '<span class="slb-ste-chip ok">Paid online · ' + esc(info.gateway) + (info.paid_on ? ' · ' + esc(info.paid_on) : '') + '</span>'
				: '<span class="slb-ste-chip">' + (/cash|cod/i.test(info.gateway) ? esc(info.gateway) : 'Cash on delivery · ' + esc(info.gateway)) + '</span>') +
			(info.consignment ? '<span class="slb-ste-chip ok">Pathao ' + esc(info.consignment) + ' → Shipped</span>'
				: info.pathao_bulk ? '<span class="slb-ste-chip warn" title="When Pathao sends its number, it is added to this ERP sale.">Booked with Pathao (bulk), number not back yet</span>'
				: '<span class="slb-ste-chip warn" title="You can still send it. When you book Pathao, its number is added to this ERP sale.">Not booked with Pathao yet</span>') +
			'</div>');

		// the ERP's verdict
		if ((erp.problems || []).length) {
			h.push('<div class="slb-ste-problems"><strong>Fix before sending:</strong><ul>' + erp.problems.map(function (x) { return '<li>' + esc(String(x).replace("Write it in the line's description.", 'Type it in its box below.')) + '</li>'; }).join('') + '</ul></div>');
		} else if (!d.sent && !state.uncertain) {
			h.push('<div class="slb-ste-ok">The ERP checked it: ready to create' + (erp.user ? ', recorded as ' + esc(erp.user) : '') + '.</div>');
		}
		if ((erp.warnings || []).length) {
			h.push('<div class="slb-ste-warn">' + erp.warnings.map(esc).join('<br>') + '</div>');
		}

		// customer
		h.push('<section><h3>Customer</h3>');
		var matches = erp.matches || [];
		if (matches.length) {
			h.push('<div class="slb-ste-matches">');
			matches.forEach(function (m) {
				var on = !e.customer.new && Number(e.customer.contact_id) === Number(m.id);
				h.push('<label class="slb-ste-match' + (on ? ' on' : '') + '"><input type="radio" name="slb-ste-contact" value="' + m.id + '"' + (on ? ' checked' : '') + '> ' +
					'<strong>' + esc(m.name) + '</strong> <span class="slb-ste-muted">' + esc(m.contact_id) + ' · ' + esc(m.mobile) + '</span>' +
					(m.address ? '<span class="slb-ste-addr">' + esc(m.address) + '</span>' : '') + '</label>');
			});
			h.push('<label class="slb-ste-match' + (e.customer.new ? ' on' : '') + '"><input type="radio" name="slb-ste-contact" value="new"' + (e.customer.new ? ' checked' : '') + '> <strong>A new customer</strong> <span class="slb-ste-muted">same phone, someone else</span></label>');
			h.push('</div>');
			if (!e.customer.new) {
				h.push('<p class="slb-ste-muted">Their saved ERP address stays as it is. This order\'s address goes in the sale\'s Shipping Address.</p>');
			}
		}
		if (!matches.length || e.customer.new) {
			var c = e.customer;
			var opts = '<option value="">Choose…</option>' + (C.districts || []).map(function (x) {
				return '<option' + (x === c.city ? ' selected' : '') + '>' + esc(x) + '</option>';
			}).join('');
			h.push('<p class="slb-ste-muted">' + (matches.length ? '' : 'Not in the ERP yet: a new customer is created.') + '</p>' +
				'<div class="slb-ste-grid">' +
				field('Prefix', 'prefix', c.prefix, 'Mr / Mrs', 'sm') + field('First name', 'first_name', c.first_name, '', '', true) +
				field('Middle name', 'middle_name', c.middle_name) + field('Last name', 'last_name', c.last_name) +
				field('Mobile', 'mobile', c.mobile, '01XXXXXXXXX', '', true) + field('Email', 'email', c.email) +
				field('Address line 1', 'address_line_1', c.address_line_1, '', 'wide') + field('Address line 2', 'address_line_2', c.address_line_2, '', 'wide') +
				'<label class="slb-ste-f"><span>District (City) *</span><select data-c="city">' + opts + '</select>' +
				'<em class="slb-ste-muted" data-division>' + esc((C.division || {})[c.city] || '') + '</em></label>' +
				field('Zip code', 'zip_code', c.zip_code, '', 'sm') +
				'</div>' +
				(info.town ? '<p class="slb-ste-muted">Customer typed the town as “' + esc(info.town) + '”' + (info.state_code ? ' and chose ' + esc(info.state_code) : '') + '.</p>' : ''));
		}
		h.push('<label class="slb-ste-f wide"><span>Shipping address (this order)</span><textarea rows="2" data-e="shipping_address">' + esc(e.shipping_address) + '</textarea></label>');
		h.push('</section>');

		// products
		h.push('<section><h3>Products</h3><table class="slb-ste-items"><thead><tr><th>Product</th><th>In the ERP</th><th class="n">Qty</th><th class="n">Price</th><th class="n">Discount</th><th>Serial number</th></tr></thead><tbody>');
		var byItem = {};
		(erp.lines || []).forEach(function (l) { byItem[l.item] = l; });
		p.items.forEach(function (it, i) {
			var l = byItem[i];
			var disc = Number(it.discount_amount) > 0 ? (it.discount_type === 'percentage' ? Number(it.discount_amount) + '%' : money(it.discount_amount) + ' each') : '—';
			var serial = '';
			if (l && Number(l.enable_sr_no) === 1) {
				var have = String((e.serials[i] != null ? e.serials[i] : it.serials) || '').split(/[\s,;]+/).filter(Boolean);
				for (var k = 0; k < Number(it.quantity); k++) {
					serial += '<input type="text" inputmode="numeric" class="slb-ste-serial" data-item="' + i + '" value="' + esc(have[k] || '') + '" placeholder="12-digit serial" autocomplete="off">';
				}
			} else if (l) {
				serial = '<span class="slb-ste-muted">not needed</span>';
			}
			h.push('<tr><td><strong>' + esc(it.name) + '</strong><br><span class="slb-ste-muted">SKU ' + esc(it.sku || '—') + '</span></td>' +
				'<td>' + (l ? '<span class="slb-ste-yes">' + esc(l.name) + '</span>' : '<span class="slb-ste-no">not matched</span>') + '</td>' +
				'<td class="n" data-l="Qty">' + Number(it.quantity) + '</td><td class="n" data-l="Price">' + money(it.unit_price) + '</td><td class="n" data-l="Discount">' + disc + '</td><td>' + serial + '</td></tr>');
		});
		h.push('</tbody></table></section>');

		// money
		h.push('<section><h3>Money</h3><div class="slb-ste-money">' +
			'<div><span>Delivery charge</span><strong>' + money(p.shipping_charges) + '</strong>' + (info.fees && info.fees.length ? '<em class="slb-ste-muted">includes ' + esc(info.fees.join(', ')) + '</em>' : '') + '</div>' +
			(Number(p.invoice_discount) > 0 ? '<div><span>Order discount</span><strong>−' + money(p.invoice_discount) + '</strong><em class="slb-ste-muted">' + esc((info.fees_off || []).join(', ')) + '</em></div>' : '') +
			'<div><span>Website total</span><strong>' + money(info.total) + '</strong></div>' +
			'<div><span>ERP total</span><strong class="' + (Math.abs(Number(erp.final_total) - Number(info.total)) > 1 ? 'slb-ste-no' : '') + '">' + money(erp.final_total) + '</strong></div>' +
			'</div>');
		if (info.online) {
			var pay = (erp.payments || [])[0];
			h.push('<div class="slb-ste-grid">' +
				'<div class="slb-ste-f"><span>Payment</span><strong>' + (pay ? esc(pay.label) + ' · ' + money(pay.amount) : '<span class="slb-ste-no">no method set in settings</span>') + '</strong></div>' +
				'<label class="slb-ste-f"><span>Bank transaction no.</span><input type="text" data-e="transaction_no" value="' + esc(e.transaction_no) + '"></label></div>');
		} else {
			var mopts = (C.methods || []).map(function (m) {
				return '<option value="' + esc(m.key) + '"' + (m.key === e.advance.method ? ' selected' : '') + '>' + esc(m.label) + '</option>';
			}).join('');
			h.push('<p class="slb-ste-muted">Cash on delivery: sent with nothing paid. Took an advance? Type it here.</p><div class="slb-ste-grid">' +
				'<label class="slb-ste-f sm"><span>Advance paid</span><input type="number" min="0" step="1" data-a="amount" value="' + esc(e.advance.amount) + '" placeholder="0"></label>' +
				'<label class="slb-ste-f"><span>Method</span><select data-a="method">' + mopts + '</select></label>' +
				'<label class="slb-ste-f"><span>Reference</span><input type="text" data-a="transaction_no" value="' + esc(e.advance.transaction_no) + '" placeholder="bKash TrxID…"></label></div>');
		}
		h.push('<label class="slb-ste-f wide"><span>Sell note</span><input type="text" data-e="sale_note" value="' + esc(e.sale_note) + '"></label></section>');

		$m.find('.slb-ste-body').html(h.join(''));
		var ready = !(erp.problems || []).length && !d.sent;
		$m.find('.slb-ste-foot').html(
			'<span class="slb-ste-dirty slb-ste-muted" hidden>Changed: check again before creating.</span>' +
			'<button type="button" class="button slb-ste-check">Check again</button>' +
			'<button type="button" class="button button-primary slb-ste-create"' + (ready ? '' : ' disabled') + '>Create sale in ERP</button>');
		bind($m);
	}

	function field(label, key, val, ph, cls, req) {
		return '<label class="slb-ste-f ' + (cls || '') + '"><span>' + esc(label) + (req ? ' *' : '') + '</span><input type="text" data-c="' + key + '" value="' + esc(val) + '" placeholder="' + esc(ph || '') + '"></label>';
	}

	function dirty($m) {
		$m.find('.slb-ste-create').prop('disabled', true);
		$m.find('.slb-ste-dirty').prop('hidden', false);
	}

	function bind($m) {
		$m.find('input[name="slb-ste-contact"]').on('change', function () {
			if (this.value === 'new') {
				state.edit.customer.new = true;
				state.edit.customer.contact_id = 0;
			} else {
				state.edit.customer.new = false;
				state.edit.customer.contact_id = Number(this.value);
			}
			preview();
		});
		$m.find('[data-c]').on('input change', function () {
			state.edit.customer[$(this).data('c')] = this.value;
			if ($(this).data('c') === 'city') {
				$m.find('[data-division]').text((C.division || {})[this.value] || '');
			}
			dirty($m);
		});
		$m.find('[data-e]').on('input change', function () { state.edit[$(this).data('e')] = this.value; dirty($m); });
		$m.find('[data-a]').on('input change', function () { state.edit.advance[$(this).data('a')] = this.value; dirty($m); });
		$m.find('.slb-ste-serial').on('input change', function () {
			var i = $(this).data('item');
			state.edit.serials[i] = $m.find('.slb-ste-serial[data-item="' + i + '"]').map(function () { return this.value.trim(); }).get().join('\n');
			dirty($m);
		}).on('keydown', function (ev) {
			if (ev.key === 'Enter') { ev.preventDefault(); $m.find('.slb-ste-check').trigger('click'); }
		});
		$m.find('.slb-ste-check').on('click', preview);
		$m.find('.slb-ste-create').on('click', create);
		var $first = $m.find('.slb-ste-serial').filter(function () { return !this.value; }).first();
		($first.length ? $first : $m.find('.slb-ste-create')).trigger('focus');
	}

	function create() {
		var $m = modal();
		$m.find('.slb-ste-create').prop('disabled', true).text('Creating…');
		call('slb_ste_create', function (data, err) {
			if (data) {
				$m.find('.slb-ste-body').html('<div class="slb-ste-ok big">Created ERP invoice <strong>' + esc(data.invoice_no) + '</strong>.</div>' +
					((data.warnings || []).length ? '<div class="slb-ste-warn">' + data.warnings.map(esc).join('<br>') + '</div>' : ''));
				// 1.3.3: one click to the ERP's printable invoice
				var pr = /^https:\/\//.test(data.invoice_url || '') ? '<a class="button button-primary" href="' + esc(data.invoice_url) + '" target="_blank" rel="noopener">Print invoice</a> ' : '';
				$m.find('.slb-ste-foot').html(pr + '<button type="button" class="button' + (pr ? '' : ' button-primary') + ' slb-ste-close">Close</button>');
				$('#slb-ste-box-inner').html('<p class="slb-ste-done">In the ERP: <strong>' + esc(data.invoice_no) + '</strong><br><span class="description">just now</span>'
					+ (pr ? '<br><a class="button" href="' + esc(data.invoice_url) + '" target="_blank" rel="noopener">Print invoice</a>' : '') + '</p>');
				return;
			}
			if (err && err.existing && err.existing.invoice_no) {
				$('#slb-ste-box-inner').html('<p class="slb-ste-done">In the ERP: <strong>' + esc(err.existing.invoice_no) + '</strong></p>');
				state.data.sent = err.existing.invoice_no;
			}
			if (err && err.uncertain) {
				// the answer got lost: not a "no". Create stays locked until "Check again" asks the ERP what happened
				state.uncertain = true;
				state.data.erp.warnings = [err.msg];
				render();
				dirty(modal());
				modal().find('.slb-ste-check').addClass('button-primary').trigger('focus');
				return;
			}
			// show the ERP's reasons on the same screen, nothing typed is lost
			state.data.erp.problems = (err && err.problems && err.problems.length) ? err.problems : [err && err.msg ? err.msg : 'The ERP did not create the sale.'];
			render();
		});
	}

	$(document).on('click', '.slb-ste-open', function () {
		state = { order: $(this).data('order'), data: null, edit: {} };
		preview();
	});
})(jQuery);

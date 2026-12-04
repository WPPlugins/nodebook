/* Nodebook admin */
(function (win, doc) {
	'use strict';
	var cfg = win.nodebookAdmin || {};
	var t = cfg.i18n || {};

	function post(action, data) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', cfg.nonce);
		Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
		return fetch(cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { return r.json(); });
	}
	function fmt(s) {
		var args = Array.prototype.slice.call(arguments, 1);
		return String(s).replace(/%(\d)\$s/g, function (m, i) { return args[i - 1]; });
	}
	function el(tag, attrs, text) {
		var e = doc.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, attrs[k]); });
		if (text !== undefined) { e.textContent = text; }
		return e;
	}

	/* Confirm destructive links */
	doc.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('.nb-confirm');
		if (a && !win.confirm(t.confirm)) { e.preventDefault(); }
	});

	/* Custom field rows */
	var addMeta = doc.querySelector('[data-nb-add-meta]');
	if (addMeta) {
		addMeta.addEventListener('click', function () {
			var wrap = doc.querySelector('[data-nb-meta]');
			var rows = wrap.querySelectorAll('.nb-meta__row');
			var clone = rows[rows.length - 1].cloneNode(true);
			var i = rows.length;
			clone.querySelectorAll('input').forEach(function (inp) {
				inp.value = '';
				inp.name = inp.name.replace(/\[\d+\]/, '[' + i + ']');
			});
			wrap.appendChild(clone);
			clone.querySelector('input').focus();
		});
	}

	/* Export: hide contact-only filters for other entities */
	var exEntity = doc.querySelector('[data-nb-export-entity]');
	if (exEntity) {
		var sync = function () {
			doc.querySelectorAll('[data-nb-contacts-only]').forEach(function (n) { n.hidden = exEntity.value !== 'contacts'; });
		};
		exEntity.addEventListener('change', sync); sync();
	}

	/* Segment rule builder */
	var segForm = doc.querySelector('[data-nb-segment]');
	if (segForm) {
		var list = segForm.querySelector('[data-nb-conditions]');
		var counter = 0;
		var fields = cfg.fields || {};
		var ops = cfg.ops || {};
		var opts = cfg.options || {};

		var valueInput = function (kind, name, value) {
			var source = opts[kind] && Object.keys(opts[kind]).length ? opts[kind] : null;
			var input;
			if (source) {
				input = el('select', { name: name, 'aria-label': 'Value' });
				Object.keys(source).forEach(function (k) {
					var o = el('option', { value: k }, source[k]);
					if (String(k) === String(value)) { o.selected = true; }
					input.appendChild(o);
				});
			} else {
				input = el('input', { name: name, type: kind === 'number' || kind === 'date' ? 'text' : 'text', 'aria-label': 'Value' });
				input.value = value || '';
				if (kind === 'number' || kind === 'amount') { input.setAttribute('inputmode', 'decimal'); }
			}
			input.className = 'nb-cond__value';
			return input;
		};

		var addRow = function (cond) {
			cond = cond || {};
			var i = counter++;
			var row = el('div', { 'class': 'nb-cond' });
			var fieldSel = el('select', { name: 'rules[conditions][' + i + '][field]', 'aria-label': 'Field' });
			Object.keys(fields).forEach(function (k) {
				var o = el('option', { value: k }, fields[k][0]);
				if (k === cond.field) { o.selected = true; }
				fieldSel.appendChild(o);
			});
			var opSel = el('select', { name: 'rules[conditions][' + i + '][op]', 'aria-label': 'Operator' });
			var valueWrap = el('span', { 'class': 'nb-cond__value-wrap' });
			var remove = el('button', { type: 'button', 'class': 'nb-icon-btn nb-icon-btn--danger', 'aria-label': t.remove, title: t.remove });
			remove.innerHTML = '<svg class="nb-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';

			var refresh = function (keepValue) {
				var kind = (fields[fieldSel.value] || [])[1] || 'text';
				opSel.innerHTML = '';
				Object.keys(ops[kind] || {}).forEach(function (k) {
					var o = el('option', { value: k }, ops[kind][k]);
					if (keepValue && k === cond.op) { o.selected = true; }
					opSel.appendChild(o);
				});
				valueWrap.innerHTML = '';
				valueWrap.appendChild(valueInput(kind, 'rules[conditions][' + i + '][value]', keepValue ? cond.value : ''));
				toggleValue();
			};
			var toggleValue = function () {
				valueWrap.hidden = ['empty', 'not_empty', 'yes', 'no'].indexOf(opSel.value) !== -1;
			};
			fieldSel.addEventListener('change', function () { refresh(false); });
			opSel.addEventListener('change', toggleValue);
			remove.addEventListener('click', function () { row.remove(); });

			row.appendChild(fieldSel); row.appendChild(opSel); row.appendChild(valueWrap); row.appendChild(remove);
			list.appendChild(row);
			refresh(true);
		};

		var initial = [];
		try { initial = JSON.parse(list.getAttribute('data-initial') || '[]'); } catch (e) { initial = []; }
		if (initial.length) { initial.forEach(addRow); } else { addRow({ field: 'status', op: 'is', value: 'customer' }); }
		segForm.querySelector('[data-nb-add-condition]').addEventListener('click', function () { addRow({}); });

		segForm.querySelectorAll('input[name="type"]').forEach(function (r) {
			r.addEventListener('change', function () {
				var smart = segForm.querySelector('input[name="type"]:checked').value === 'smart';
				segForm.querySelector('[data-nb-rules]').hidden = !smart;
				segForm.querySelector('[data-nb-static-help]').hidden = smart;
			});
		});
	}

	/* Progress helpers */
	function bar(wrap, pct, text) {
		wrap.hidden = false;
		wrap.querySelector('.nb-progress__bar span').style.width = pct + '%';
		wrap.querySelector('.nb-progress__text').textContent = text;
	}

	/* CSV import runner */
	var importBox = doc.querySelector('[data-nb-import]');
	if (importBox) {
		var token = importBox.getAttribute('data-nb-import');
		var prog = importBox.querySelector('.nb-progress');
		var step = function () {
			post('nodebook_import_batch', { token: token }).then(function (res) {
				if (!res || !res.success) { bar(prog, 100, (res && res.data && res.data.message) || t.error); return; }
				var d = res.data;
				bar(prog, d.progress, d.progress + '% · ' + fmt(t.imported, d.created, d.updated, d.skipped));
				if (d.done) {
					importBox.querySelector('h2').textContent = t.done;
					importBox.querySelector('.nb-import-done').hidden = false;
				} else { step(); }
			}).catch(function () { bar(prog, 100, t.error); });
		};
		step();
	}

	/* WooCommerce backfill */
	doc.querySelectorAll('[data-nb-backfill]').forEach(function (back) {
		var btn = back.querySelector('[data-nb-backfill-start]');
		var wrap = back.querySelector('.nb-progress');
		if (!btn || !wrap) { return; }
		var action = back.getAttribute('data-action') || 'nodebook_woo_backfill';
		var per = parseInt(back.getAttribute('data-per'), 10) || 25;
		btn.addEventListener('click', function () {
			var roles = Array.prototype.map.call(back.querySelectorAll('input[type=checkbox][data-nb-role]:checked'), function (i) { return i.value; });
			if (back.querySelector('[data-nb-role]') && !roles.length) { return; }
			btn.disabled = true;
			var run = function (page) {
				post(action, { page: page, roles: roles.join(',') }).then(function (res) {
					if (!res || !res.success) { bar(wrap, 100, t.error); btn.disabled = false; return; }
					var d = res.data;
					var pages = Math.max(1, Math.ceil(d.total / per));
					bar(wrap, Math.min(100, Math.round(d.page / pages * 100)), Math.min(d.total, d.page * per) + ' / ' + d.total);
					if (d.done || d.total === 0) { bar(wrap, 100, d.total + ' / ' + d.total + ' · ' + t.done); btn.disabled = false; } else { run(page + 1); }
				}).catch(function () { bar(wrap, 100, t.error); btn.disabled = false; });
			};
			run(1);
		});
	});

	/* Bulk "Update a field…": show its controls when picked; add/subtract only for number fields. */
	var bf = doc.querySelector('[data-nb-bulk-field]');
	var bulkSel = doc.getElementById('bulk-action-selector-top');
	if (bf && bulkSel) {
		var bfField = bf.querySelector('[name="nb_bf_field"]');
		var bfMode = bf.querySelector('[name="nb_bf_mode"]');
		var bfValue = bf.querySelector('[name="nb_bf_value"]');
		var sync = function () {
			bf.hidden = bulkSel.value !== 'setfield';
			var numeric = bfField.options[bfField.selectedIndex].getAttribute('data-numeric') === '1';
			Array.prototype.forEach.call(bfMode.options, function (o) {
				o.disabled = o.getAttribute('data-numeric-only') === '1' && !numeric;
			});
			if (bfMode.options[bfMode.selectedIndex].disabled) { bfMode.value = 'set'; }
			bfValue.hidden = bfMode.value === 'clear';
		};
		[bulkSel, bfField, bfMode].forEach(function (x) { x.addEventListener('change', sync); });
		sync();
	}

	/* Move in from another CRM: batches until done. */
	doc.querySelectorAll('[data-nb-crm-import]').forEach(function (card) {
		var btn = card.querySelector('[data-nb-crm-start]');
		var wrap = card.querySelector('.nb-progress');
		btn.addEventListener('click', function () {
			btn.disabled = true;
			var run = function (fresh) {
				post('nodebook_crm_import', { source: card.getAttribute('data-nb-crm-import'), fresh: fresh ? 1 : 0 }).then(function (res) {
					if (!res || !res.success) { bar(wrap, 100, (res && res.data && res.data.message) || t.error); btn.disabled = false; return; }
					var d = res.data, s = d.stats;
					if (d.done) {
						bar(wrap, 100, fmt(t.crmdone || '%1$s %2$s %3$s %4$s', s.created, s.updated, s.notes, s.events));
						btn.disabled = false;
					} else {
						bar(wrap, d.progress, Math.min(d.seen, d.total) + ' / ' + d.total);
						run(false);
					}
				}).catch(function () { bar(wrap, 100, t.error); btn.disabled = false; });
			};
			run(true);
		});
	});

	/* Status: can a browser reach the tracking endpoint? (Same URL and method the tracker uses.) */
	var ping = doc.querySelector('[data-nb-ping]');
	if (ping && cfg.beacon) {
		var state = ping.querySelector('[data-state]');
		var msg = ping.querySelector('[data-msg]');
		var show = function (ok) {
			state.className = 'nb-check__state nb-check__state--' + (ok ? 'ok' : 'bad');
			state.textContent = ok ? (t.ok || 'OK') : (t.problem || '!');
			msg.textContent = msg.getAttribute(ok ? 'data-ok' : 'data-bad');
		};
		fetch(cfg.beacon, { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'text/plain' }, body: '{"ping":1}' })
			.then(function (r) { return r.ok ? r.json() : null; })
			.then(function (d) { show(!!(d && d.nodebook)); })
			.catch(function () { show(false); });
	}

	/* Profile: owner select saves on change; reminder date only when "On a date…"; contact buttons prefill the log. */
	doc.querySelectorAll('[data-nb-autosubmit]').forEach(function (sel) {
		sel.addEventListener('change', function () { sel.form.submit(); });
	});
	doc.querySelectorAll('[data-nb-remind]').forEach(function (remind) {
		var dateInput = remind.form.querySelector('.nb-remind-date');
		if (!dateInput) { return; }
		var sync = function () { dateInput.hidden = remind.value !== 'date'; if (!dateInput.hidden) { dateInput.focus(); } };
		remind.addEventListener('change', sync);
		dateInput.hidden = true;
	});

	/* Log form: "How did it go?" for calls and messages, and a next step that follows from the answer. */
	var logForm = doc.querySelector('[data-nb-logform]');
	if (logForm) {
		var outcomeBox = logForm.querySelector('[data-nb-outcome]');
		var outcome = logForm.querySelector('[name="outcome"]');
		var nextTitle = logForm.querySelector('[name="task_title"]');
		var nextWhen = logForm.querySelector('[name="remind"]');
		var suggested = '';
		var showOutcome = function () {
			var ch = logForm.querySelector('[name="channel"]:checked');
			outcomeBox.hidden = !ch || ch.value === 'note';
			if (outcomeBox.hidden) { outcome.value = ''; }
		};
		logForm.querySelectorAll('[name="channel"]').forEach(function (r) { r.addEventListener('change', showOutcome); });
		outcome.addEventListener('change', function () {
			var plans = cfg.nextSteps || {};
			var plan = plans[outcome.value];
			// Only replace what we suggested ourselves, never what the user typed.
			if (nextTitle.value === '' || nextTitle.value === suggested) {
				nextTitle.value = plan ? plan[0] : '';
				suggested = nextTitle.value;
				if (plan && plan[1]) { nextWhen.value = plan[1]; nextWhen.dispatchEvent(new Event('change')); }
				if (!plan) { nextWhen.value = ''; nextWhen.dispatchEvent(new Event('change')); }
			}
		});
		showOutcome();
	}

	/* Reply templates: rewrite the WhatsApp and email text of the same row. */
	doc.querySelectorAll('[data-nb-template]').forEach(function (pick) {
		var box = pick.parentNode;
		var links = box.querySelectorAll('.nb-act--whatsapp, .nb-act--email');
		links.forEach(function (a) { a.setAttribute('data-href', a.getAttribute('href')); });
		pick.addEventListener('change', function () {
			var tpl = (cfg.templates || [])[pick.value];
			links.forEach(function (a) {
				var orig = a.getAttribute('data-href');
				if (!tpl) { a.setAttribute('href', orig); return; }
				var text = tpl.text
					.replace(/\{first_name\}/g, pick.getAttribute('data-first-name') || '')
					.replace(/\{item\}/g, pick.getAttribute('data-item') || t.site || '')
					.replace(/\{site\}/g, t.site || '')
					.replace(/\{my_name\}/g, t.me || '');
				if (a.classList.contains('nb-act--whatsapp')) {
					a.setAttribute('href', orig.split('?')[0] + '?text=' + encodeURIComponent(text));
				} else {
					var subject = (orig.match(/[?&]subject=([^&]*)/) || [])[1] || '';
					a.setAttribute('href', orig.split('?')[0] + '?subject=' + subject + '&body=' + encodeURIComponent(text));
				}
			});
		});
	});
	/* One-to-one email: the Email button opens a compose sheet; sent through the site's mail and logged. */
	var composeBtns = doc.querySelectorAll('[data-nb-compose]');
	if (composeBtns.length && win.HTMLDialogElement) {
		var sheet = el('dialog', { 'class': 'nb-compose', 'aria-labelledby': 'nb-compose-title' });
		sheet.innerHTML = '<form method="dialog" class="nb-compose__form">' +
			'<header class="nb-compose__head"><button type="button" class="button-link nb-compose__cancel" data-close></button><h2 id="nb-compose-title"></h2><button type="submit" class="button button-primary nb-compose__send"></button></header>' +
			'<p class="nb-compose__to"></p>' +
			'<p class="nb-compose__warn" hidden></p>' +
			'<div class="nb-compose__tpl" hidden><label for="nb-compose-tpl"></label><select id="nb-compose-tpl"></select></div>' +
			'<label class="screen-reader-text" for="nb-compose-subject"></label><input type="text" id="nb-compose-subject" class="nb-compose__subject" required>' +
			'<label class="screen-reader-text" for="nb-compose-body"></label><textarea id="nb-compose-body" class="nb-compose__body" rows="10" required></textarea>' +
			'<p class="nb-compose__foot"><span class="nb-compose__hint"></span> <a class="nb-compose__app" target="_blank" rel="noopener"></a> <a class="nb-compose__wa" target="_blank" rel="noopener noreferrer" hidden></a></p>' +
			'<p class="nb-compose__error" role="alert" hidden></p></form>';
		doc.body.appendChild(sheet);
		var q = function (s) { return sheet.querySelector(s); };
		q('[data-close]').textContent = t.cancel || 'Cancel';
		q('.nb-compose__send').textContent = t.send || 'Send';
		q('label[for="nb-compose-tpl"]').textContent = t.template || 'Template';
		q('label[for="nb-compose-subject"]').textContent = t.subject || 'Subject';
		q('label[for="nb-compose-body"]').textContent = t.message || 'Message';
		q('.nb-compose__hint').textContent = t.replyHint || '';
		q('.nb-compose__app').textContent = t.mailApp || '';
		q('.nb-compose__wa').textContent = t.waInstead || 'WhatsApp';
		q('.nb-compose__wa').addEventListener('click', function () {
			post('nodebook_review_asked', { id: current.getAttribute('data-nb-compose') });
			sheet.close();
		});
		var subject = q('#nb-compose-subject');
		var bodyBox = q('#nb-compose-body');
		var tplPick = q('#nb-compose-tpl');
		var errBox = q('.nb-compose__error');
		var current = null;
		var tpls = cfg.templates || [];
		if (tpls.length) {
			q('.nb-compose__tpl').hidden = false;
			tplPick.appendChild(el('option', { value: '' }, t.noTemplate || '—'));
			tpls.forEach(function (tp, i) { tplPick.appendChild(el('option', { value: String(i) }, tp.name)); });
		}
		var fill = function (text) {
			return String(text)
				.replace(/\{first_name\}/g, current.getAttribute('data-first-name') || '')
				.replace(/\{item\}/g, current.getAttribute('data-item') || t.site || '')
				.replace(/\{site\}/g, t.site || '')
				.replace(/\{my_name\}/g, t.me || '');
		};
		var syncApp = function () {
			q('.nb-compose__app').href = 'mailto:' + encodeURIComponent(current.getAttribute('data-to')) + '?subject=' + encodeURIComponent(subject.value) + '&body=' + encodeURIComponent(bodyBox.value);
			var waBase = current.getAttribute('data-wa');
			if (waBase) { q('.nb-compose__wa').href = waBase.split('?')[0] + '?text=' + encodeURIComponent(bodyBox.value); }
		};
		var tplBox = q('.nb-compose__tpl');
		tplPick.addEventListener('change', function () {
			var tp = tpls[tplPick.value];
			bodyBox.value = tp ? fill(tp.text) : fill(current.getAttribute('data-body') || '');
			syncApp();
		});
		subject.addEventListener('input', syncApp);
		bodyBox.addEventListener('input', syncApp);
		q('[data-close]').addEventListener('click', function () { sheet.close(); });
		q('.nb-compose__app').addEventListener('click', function () { sheet.close(); });
		composeBtns.forEach(function (btn) {
			btn.addEventListener('click', function (e) {
				if (e.metaKey || e.ctrlKey || e.shiftKey) { return; } // Modifier click: the mail app, as before.
				e.preventDefault();
				current = btn;
				q('#nb-compose-title').textContent = fmt(t.emailTo || 'Email %1$s', btn.getAttribute('data-name'));
				q('.nb-compose__to').textContent = btn.getAttribute('data-to');
				subject.value = btn.getAttribute('data-subject') || '';
				bodyBox.value = btn.getAttribute('data-body') || '';
				tplPick.value = '';
				// Review requests come with their own message; templates are for replies.
				tplBox.hidden = !tpls.length || btn.getAttribute('data-kind') === 'review';
				errBox.hidden = true;
				q('.nb-compose__wa').hidden = !btn.getAttribute('data-wa');
				var warn = btn.getAttribute('data-warn') || '';
				q('.nb-compose__warn').textContent = warn;
				q('.nb-compose__warn').hidden = !warn;
				syncApp();
				sheet.showModal();
				bodyBox.focus();
				bodyBox.setSelectionRange(bodyBox.value.length, bodyBox.value.length);
			});
		});
		q('form').addEventListener('submit', function (e) {
			e.preventDefault();
			var send = q('.nb-compose__send');
			send.disabled = true;
			errBox.hidden = true;
			post('nodebook_send_email', { id: current.getAttribute('data-nb-compose'), kind: current.getAttribute('data-kind') || '', subject: subject.value, body: bodyBox.value })
				.then(function (res) {
					send.disabled = false;
					if (!res || !res.success) {
						errBox.textContent = (res && res.data && res.data.message) || t.problem || 'Problem';
						errBox.hidden = false;
						return;
					}
					sheet.close();
					// Show it on the timeline straight away, with a confirmation.
					var u = new URL(win.location.href);
					u.searchParams.set('nb_notice', 'emailsent');
					win.location.href = u.toString();
				})
				.catch(function () { send.disabled = false; errBox.textContent = t.problem || 'Problem'; errBox.hidden = false; });
		});
	}
	/* @mentions: type @ in a note to pick a teammate. */
	var people = cfg.team || [];
	doc.querySelectorAll('[data-nb-mention]').forEach(function (box) {
		if (!people.length) { return; }
		var menu = el('ul', { 'class': 'nb-mention', role: 'listbox', hidden: '' });
		box.parentNode.insertBefore(menu, box.nextSibling);
		var at = -1;
		var pick = 0;
		var shown = [];
		var close = function () { menu.hidden = true; at = -1; };
		var choose = function (p) {
			var before = box.value.slice(0, at);
			var after = box.value.slice(box.selectionStart);
			box.value = before + '@' + p[0] + ' ' + after;
			var pos = before.length + p[0].length + 2;
			box.setSelectionRange(pos, pos);
			close();
			box.focus();
		};
		var render = function () {
			menu.innerHTML = '';
			shown.forEach(function (p, i) {
				var li = el('li', { role: 'option', 'aria-selected': i === pick ? 'true' : 'false', 'class': i === pick ? 'is-on' : '' });
				li.appendChild(el('strong', {}, p[1]));
				li.appendChild(el('span', {}, '@' + p[0]));
				li.addEventListener('mousedown', function (e) { e.preventDefault(); choose(p); });
				menu.appendChild(li);
			});
			menu.hidden = !shown.length;
		};
		box.addEventListener('input', function () {
			var upto = box.value.slice(0, box.selectionStart);
			var m = upto.match(/(^|[\s(,;])@([^\s@]{0,30})$/);
			if (!m) { close(); return; }
			at = upto.length - m[2].length - 1;
			var qv = m[2].toLowerCase();
			shown = people.filter(function (p) { return p[0].toLowerCase().indexOf(qv) === 0 || p[1].toLowerCase().indexOf(qv) === 0 || p[1].toLowerCase().indexOf(' ' + qv) > -1; }).slice(0, 6);
			pick = 0;
			render();
		});
		box.addEventListener('keydown', function (e) {
			if (menu.hidden) { return; }
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); pick = (pick + (e.key === 'ArrowDown' ? 1 : shown.length - 1)) % shown.length; render(); }
			else if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); choose(shown[pick]); }
			else if (e.key === 'Escape') { close(); }
		});
		box.addEventListener('blur', function () { setTimeout(close, 150); });
	});

	/* Review request on WhatsApp: note it (the link itself opens WhatsApp). */
	doc.querySelectorAll('[data-nb-review-wa]').forEach(function (a) {
		a.addEventListener('click', function () { post('nodebook_review_asked', { id: a.getAttribute('data-nb-review-wa') }); });
	});
	doc.querySelectorAll('[data-nb-log]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var radio = doc.querySelector('#nb-log input[name="channel"][value="' + btn.getAttribute('data-nb-log') + '"]');
			if (!radio) { return; }
			radio.checked = true;
			var log = doc.getElementById('nb-log');
			log.classList.add('is-ready');
			setTimeout(function () { log.scrollIntoView({ behavior: 'smooth', block: 'center' }); doc.getElementById('nb-note').focus(); }, 300);
		});
	});

	/* Boards (contacts by status, deals by stage): drag cards between columns (or use the card's menu). One request per move, with undo. */
	var board = doc.querySelector('[data-nb-board]');
	if (board) {
		// The attribute names the AJAX action: status board (contacts) or deal stages.
		var action = board.getAttribute('data-nb-board') || 'nodebook_set_status';
		var toast = doc.querySelector('.nb-toast');
		var toastTimer;
		var count = function (col, delta) {
			var num = col.querySelector('[data-count]');
			var n = parseInt(num.textContent.replace(/\D/g, ''), 10) || 0;
			num.textContent = String(Math.max(0, n + delta));
		};
		var colOf = function (status) { return board.querySelector('[data-status="' + status + '"]'); };
		var place = function (card, status) {
			var from = card.closest('[data-status]');
			var to = colOf(status);
			if (!to || from === to) { return; }
			to.querySelector('[data-drop]').prepend(card);
			count(from, -1); count(to, 1);
			card.querySelector('[data-nb-move]').value = status;
		};
		var move = function (card, status, undoable) {
			var from = card.closest('[data-status]').getAttribute('data-status');
			if (from === status) { return; }
			place(card, status);
			card.classList.add('is-saving');
			var params = { id: card.getAttribute('data-id'), status: status };
			if (/[?&]who=all\b/.test(window.location.search)) { params.who = 'all'; }
			post(action, params).then(function (res) {
				card.classList.remove('is-saving');
				if (!res || !res.success) { place(card, from); return say(t.error); }
				if (res.data && res.data.totals) {
					Object.keys(res.data.totals).forEach(function (k) {
						var c = colOf(k);
						var tot = c && c.querySelector('[data-total]');
						if (tot) { tot.textContent = res.data.totals[k]; }
					});
				}
				if (!undoable) { return say(t.done); }
				say((t.moved || '%s').replace('%s', res.data.label), function () { move(card, from, false); });
			}).catch(function () { card.classList.remove('is-saving'); place(card, from); say(t.error); });
		};
		var say = function (text, undo) {
			clearTimeout(toastTimer);
			toast.textContent = text + ' ';
			if (undo) {
				var b = el('button', { type: 'button', class: 'button-link' }, t.undo || 'Undo');
				b.addEventListener('click', function () { toast.hidden = true; undo(); });
				toast.appendChild(b);
			}
			toast.hidden = false;
			toastTimer = setTimeout(function () { toast.hidden = true; }, 5000);
		};
		var dragging = null;
		board.addEventListener('dragstart', function (e) {
			var card = e.target.closest && e.target.closest('.nb-card-mini');
			if (!card) { return; }
			dragging = card;
			card.classList.add('is-dragging');
			e.dataTransfer.effectAllowed = 'move';
			e.dataTransfer.setData('text/plain', card.getAttribute('data-id'));
		});
		board.addEventListener('dragend', function () {
			if (dragging) { dragging.classList.remove('is-dragging'); }
			board.querySelectorAll('.is-over').forEach(function (c) { c.classList.remove('is-over'); });
			dragging = null;
		});
		board.addEventListener('dragover', function (e) {
			var col = e.target.closest && e.target.closest('[data-status]');
			if (!col || !dragging) { return; }
			e.preventDefault();
			board.querySelectorAll('.is-over').forEach(function (c) { if (c !== col) { c.classList.remove('is-over'); } });
			col.classList.add('is-over');
		});
		board.addEventListener('drop', function (e) {
			var col = e.target.closest && e.target.closest('[data-status]');
			if (!col || !dragging) { return; }
			e.preventDefault();
			col.classList.remove('is-over');
			move(dragging, col.getAttribute('data-status'), true);
		});
		board.addEventListener('change', function (e) {
			if (!e.target.matches('[data-nb-move]')) { return; }
			var card = e.target.closest('.nb-card-mini');
			move(card, e.target.value, true);
			e.target.focus();
		});
	}

	/* Copy buttons (webhook URL). */
	doc.querySelectorAll('[data-nb-copy]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var input = doc.querySelector(btn.getAttribute('data-nb-copy'));
			if (!input) { return; }
			var done = function () { var t0 = btn.textContent; btn.textContent = btn.getAttribute('data-done') || '✓'; setTimeout(function () { btn.textContent = t0; }, 1500); };
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(input.value).then(done, function () { input.select(); });
			} else { input.select(); try { doc.execCommand('copy'); done(); } catch (e) {} }
		});
	});

	/* Fields screen: reorder your fields, show "Choices" only for choice fields, confirm deletes. */
	doc.querySelectorAll('[data-nb-reorder]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var row = btn.closest('[data-nb-row]') || btn.closest('tr'), dir = parseInt(btn.getAttribute('data-nb-reorder'), 10);
			var sib = dir < 0 ? row.previousElementSibling : row.nextElementSibling;
			if (!sib || !sib.classList.contains('nb-fields-table__own')) { return; }
			row.parentNode.insertBefore(row, dir < 0 ? sib : sib.nextSibling);
			row.parentNode.querySelectorAll('[data-nb-order]').forEach(function (input, i) { input.value = i + 1; });
			btn.focus();
		});
	});
	/* Fields screen: one object at a time (Contacts / Companies / Deals), following the address. */
	var ftabs = doc.querySelector('[data-nb-ftabs]');
	if (ftabs) {
		var panels = doc.querySelectorAll('[data-nb-fpanel]');
		var showF = function () {
			var h = (win.location.hash || '').replace('#nb-', '');
			if (h === 'found') { h = 'contact'; }
			if (!doc.querySelector('[data-nb-fpanel="' + h + '"]')) { h = 'contact'; }
			panels.forEach(function (p) { p.hidden = p.getAttribute('data-nb-fpanel') !== h; });
			ftabs.querySelectorAll('[data-nb-ftab]').forEach(function (a) {
				var on = a.getAttribute('data-nb-ftab') === h;
				a.classList.toggle('is-active', on);
				if (on) { a.setAttribute('aria-current', 'page'); } else { a.removeAttribute('aria-current'); }
			});
		};
		ftabs.querySelectorAll('[data-nb-ftab]').forEach(function (a) {
			a.addEventListener('click', function (e) {
				e.preventDefault();
				if (win.history && win.history.replaceState) { win.history.replaceState(null, '', a.getAttribute('href')); } else { win.location.hash = a.getAttribute('href'); }
				showF();
			});
		});
		win.addEventListener('hashchange', showF);
		showF();
		if (win.location.hash === '#nb-found') { var fc = doc.getElementById('nb-found'); if (fc) { fc.scrollIntoView(); } }
	}
	/* Settings → Team: the team-only rows show only for "Me and my team". */
	var sizeRadios = doc.querySelectorAll('[data-nb-team-size]');
	if (sizeRadios.length) {
		var syncTeam = function () {
			var solo = doc.querySelector('[data-nb-team-size][value="solo"]').checked;
			doc.querySelectorAll('.nb-team-only').forEach(function (row) { row.hidden = solo; });
		};
		sizeRadios.forEach(function (r) { r.addEventListener('change', syncTeam); });
	}
	doc.querySelectorAll('[data-nb-show]').forEach(function (cb) {
		var box = cb.closest('.nb-bfield');
		if (box) { cb.addEventListener('change', function () { box.classList.toggle('is-hidden', !cb.checked); }); }
	});
	doc.querySelectorAll('[data-nb-delete-field]').forEach(function (cb) {
		var row = cb.closest('[data-nb-row]');
		if (row) { cb.addEventListener('change', function () { row.classList.toggle('is-deleting', cb.checked); }); }
	});
	doc.querySelectorAll('[data-nb-type]').forEach(function (sel) {
		var opts = sel.parentNode.querySelector('[data-nb-options]');
		var sync = function () { if (opts) { opts.hidden = sel.value !== 'select'; } };
		sel.addEventListener('change', sync);
		sync();
	});
	var target = doc.querySelector('[data-nb-target]');
	if (target) {
		var fresh = doc.querySelector('[data-nb-newfield]'), label = doc.getElementById('nb-promote-label');
		var syncT = function () { fresh.hidden = target.value !== '__new'; };
		target.addEventListener('change', syncT);
		syncT();
		doc.querySelectorAll('[data-nb-found]').forEach(function (box) {
			box.addEventListener('change', function () {
				if (box.checked && label && !label.value) { label.value = box.getAttribute('data-label'); }
			});
		});
	}

	/* Pickers: search contacts or companies while typing (ARIA combobox). Without JavaScript the box
	   still takes an email address, a contact ID or a company name. */
	var pickN = 0;
	doc.querySelectorAll('[data-nb-pick]').forEach(function (input) {
		var kind = input.getAttribute('data-nb-pick');
		var noNew = input.hasAttribute('data-nb-no-new');
		var hidden = kind === 'company' ? input.parentNode.querySelector('[data-nb-pick-id]') : null;
		var help = doc.getElementById(input.getAttribute('aria-describedby') || '') || null;
		var helpDefault = help ? help.textContent : '';
		var box = el('span', { 'class': 'nb-pick__box' });
		input.parentNode.insertBefore(box, input);
		box.appendChild(input);
		var listId = 'nb-pick-list-' + (++pickN);
		var list = el('ul', { 'class': 'nb-pick__list', role: 'listbox', id: listId, hidden: '' });
		box.appendChild(list);
		var live = el('span', { 'class': 'screen-reader-text', 'aria-live': 'polite' });
		box.appendChild(live);
		input.setAttribute('role', 'combobox');
		input.setAttribute('aria-autocomplete', 'list');
		input.setAttribute('aria-expanded', 'false');
		input.setAttribute('aria-controls', listId);
		var items = [], active = -1, timer = null, seq = 0;

		function close() {
			list.hidden = true; list.textContent = ''; items = []; active = -1;
			input.setAttribute('aria-expanded', 'false');
			input.removeAttribute('aria-activedescendant');
		}
		function mark(i) {
			active = i;
			Array.prototype.forEach.call(list.children, function (li, n) { li.setAttribute('aria-selected', n === i ? 'true' : 'false'); });
			if (i >= 0 && list.children[i]) {
				input.setAttribute('aria-activedescendant', list.children[i].id);
				list.children[i].scrollIntoView({ block: 'nearest' });
			} else {
				input.removeAttribute('aria-activedescendant');
			}
		}
		function choose(i) {
			var it = items[i];
			if (!it) { return; }
			input.value = it.value;
			if (hidden) { hidden.value = it.id || 0; }
			if (help) {
				help.textContent = it['new'] ? (kind === 'company' ? t.newCo : t.newPerson) : it.label + (it.sub && it.sub !== it.label ? ' · ' + it.sub : '');
			}
			close();
			input.dispatchEvent(new Event('change', { bubbles: true }));
		}
		function render(res) {
			list.textContent = '';
			items = (res || []).filter(function (it) { return !(noNew && it['new']); });
			if (!items.length) {
				list.appendChild(el('li', { 'class': 'nb-pick__empty', role: 'option', 'aria-disabled': 'true', id: listId + '-none' }, t.noMatch));
				list.hidden = false; input.setAttribute('aria-expanded', 'true');
				live.textContent = t.noMatch;
				return;
			}
			items.forEach(function (it, n) {
				var li = el('li', { role: 'option', id: listId + '-' + n, 'aria-selected': 'false', 'class': it['new'] ? 'is-new' : '' });
				li.appendChild(el('strong', {}, it.label));
				if (it.sub) { li.appendChild(el('span', { 'class': 'nb-muted' }, it.sub)); }
				li.addEventListener('mousedown', function (e) { e.preventDefault(); choose(n); });
				list.appendChild(li);
			});
			list.hidden = false; input.setAttribute('aria-expanded', 'true');
			live.textContent = fmt(t.results, items.length);
			mark(-1);
		}
		input.addEventListener('input', function () {
			if (hidden) { hidden.value = 0; }
			if (help) { help.textContent = helpDefault; }
			clearTimeout(timer);
			var q = input.value.trim();
			if (q.length < 2) { close(); return; }
			timer = setTimeout(function () {
				var mine = ++seq;
				post('nodebook_pick', { kind: kind, q: q, exclude: input.getAttribute('data-nb-exclude') || 0 }).then(function (r) {
					if (mine === seq && doc.activeElement === input) { render(r && r.success ? r.data : []); }
				}).catch(close);
			}, 200);
		});
		input.addEventListener('keydown', function (e) {
			if (list.hidden || !items.length) { return; }
			if (e.key === 'ArrowDown') { e.preventDefault(); mark(Math.min(active + 1, items.length - 1)); }
			else if (e.key === 'ArrowUp') { e.preventDefault(); mark(Math.max(active - 1, 0)); }
			else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); choose(active); }
			else if (e.key === 'Escape') { e.preventDefault(); close(); }
		});
		input.addEventListener('blur', function () { setTimeout(close, 120); });
	});

	/* Settings: highlight the section in view; ⌘S / Ctrl+S saves. "/" jumps to the search box. */
	var spy = doc.querySelector('[data-nb-spy]');
	if (spy && 'IntersectionObserver' in win) {
		var links = {};
		spy.querySelectorAll('a[href^="#"]').forEach(function (a) { links[a.getAttribute('href').slice(1)] = a; });
		var seen = {};
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (en) { seen[en.target.id] = en.isIntersecting ? en.boundingClientRect.top : null; });
			var best = null;
			Object.keys(seen).forEach(function (id) { if (seen[id] !== null && (best === null || seen[id] < seen[best])) { best = id; } });
			if (best) { Object.keys(links).forEach(function (id) { links[id].classList.toggle('is-active', id === best); }); }
		}, { rootMargin: '-60px 0px -55% 0px' });
		Object.keys(links).forEach(function (id) { var sec = doc.getElementById(id); if (sec) { io.observe(sec); } });
	}
	doc.addEventListener('keydown', function (e) {
		var tag = (e.target && e.target.tagName) || '';
		if ((e.metaKey || e.ctrlKey) && (e.key === 's' || e.key === 'S')) {
			var f = doc.querySelector('form.nb-settings');
			if (f) { e.preventDefault(); (f.querySelector('[type=submit]') || f).click(); }
		} else if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(tag) && !e.target.isContentEditable) {
			var q = doc.getElementById('nb-global-search');
			if (q) { e.preventDefault(); q.focus(); }
		}
	});
	doc.querySelectorAll('[data-nb-confirm-delete]').forEach(function (btn) {
		btn.form.addEventListener('submit', function (e) {
			if (btn.form.querySelector('[data-nb-delete-field]:checked') && !win.confirm(btn.getAttribute('data-nb-confirm-delete'))) { e.preventDefault(); }
		});
	});
	/* Deal stages (Settings): move rows up and down, remove, add. Saved with the settings form, in screen order. */
	doc.querySelectorAll('[data-nb-stages]').forEach(function (list) {
		var box = list.closest('.nb-stage-editor');
		var tpl = box.querySelector('[data-nb-stage-tpl]');
		var add = box.querySelector('[data-nb-stage-add]');
		var max = parseInt(list.getAttribute('data-max'), 10) || 12;
		var seq = 0;
		function refresh() {
			var rows = list.querySelectorAll('.nb-stage');
			rows.forEach(function (li, i) {
				li.querySelector('.nb-stage__n').textContent = String(i + 1);
				li.querySelector('[data-nb-stage-move="-1"]').disabled = i === 0;
				li.querySelector('[data-nb-stage-move="1"]').disabled = i === rows.length - 1;
				li.querySelector('[data-nb-stage-remove]').disabled = rows.length < 2;
			});
			if (add) { add.disabled = rows.length >= max; }
		}
		list.addEventListener('click', function (e) {
			var btn = e.target.closest('button');
			if (!btn || !list.contains(btn)) { return; }
			var li = btn.closest('.nb-stage');
			if (btn.hasAttribute('data-nb-stage-remove')) {
				var next = li.nextElementSibling || li.previousElementSibling;
				li.remove();
				if (next) { next.querySelector('input[type=text]').focus(); }
			} else if (btn.hasAttribute('data-nb-stage-move')) {
				if (btn.getAttribute('data-nb-stage-move') === '-1' && li.previousElementSibling) {
					list.insertBefore(li, li.previousElementSibling);
				} else if (btn.getAttribute('data-nb-stage-move') === '1' && li.nextElementSibling) {
					list.insertBefore(li.nextElementSibling, li);
				}
				btn.disabled ? li.querySelector('input[type=text]').focus() : btn.focus();
			}
			refresh();
		});
		if (add && tpl) {
			add.addEventListener('click', function () {
				var html = tpl.innerHTML.replace(/__i__/g, 'n' + Date.now() + '_' + (seq++));
				list.insertAdjacentHTML('beforeend', html);
				refresh();
				list.lastElementChild.querySelector('input[type=text]').focus();
			});
		}
		refresh();
	});
	/* Node in the corner: opens a panel on this screen (focus + a tip about the record you are looking at). */
	doc.querySelectorAll('[data-nb-node]').forEach(function (fab) {
		var btn = fab.querySelector('.nb-node-fab__btn');
		var panel = fab.querySelector('.nb-node-panel');
		var body = fab.querySelector('[data-nb-node-body]');
		var loaded = false;
		function post(action, extra) {
			var fd = new FormData();
			fd.append('action', action);
			fd.append('nonce', fab.getAttribute('data-nonce'));
			fd.append('ctx', fab.getAttribute('data-ctx') || '');
			fd.append('id', fab.getAttribute('data-id') || '0');
			Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
			return fetch(win.nodebookAdmin ? win.nodebookAdmin.ajax : win.ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
		}
		function fill(res) {
			if (!res || !res.success) { body.innerHTML = '<p class="nb-muted">Node could not load. <a href="admin.php?page=nodebook-today">Open Today</a></p>'; return; }
			body.innerHTML = res.data.html;
			loaded = true;
			var n = fab.querySelector('.nb-node-fab__n');
			if (n) { if (res.data.count) { n.textContent = String(res.data.count); } else { n.remove(); } }
		}
		function open() {
			panel.hidden = false;
			btn.setAttribute('aria-expanded', 'true');
			fab.classList.add('is-open');
			if (!loaded) { post('nodebook_node_panel').then(fill, function () { fill(null); }); }
			var f = panel.querySelector('a, button'); if (f) { f.focus(); }
		}
		function close(focusBtn) {
			panel.hidden = true;
			btn.setAttribute('aria-expanded', 'false');
			fab.classList.remove('is-open');
			if (focusBtn) { btn.focus(); }
		}
		btn.addEventListener('click', function () { panel.hidden ? open() : close(false); });
		panel.addEventListener('click', function (e) {
			var later = e.target.closest('[data-nb-node-later]');
			if (later) {
				later.disabled = true;
				later.closest('li').classList.add('is-going');
				post('nodebook_node_later', { key: later.getAttribute('data-nb-node-later') }).then(fill, function () { fill(null); });
				return;
			}
			if (e.target.closest('[data-nb-node-close]')) { close(true); return; }
			var go = e.target.closest('[data-nb-node-go]');
			if (go && go.getAttribute('href').charAt(0) === '#') {
				var t = doc.querySelector(go.getAttribute('href'));
				if (t) { e.preventDefault(); close(false); t.scrollIntoView({ behavior: 'smooth', block: 'start' }); var inp = t.querySelector('textarea, input[type=text]'); if (inp) { setTimeout(function () { inp.focus({ preventScroll: true }); }, 350); } }
			}
		});
		doc.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) { close(true); } });
		doc.addEventListener('click', function (e) { if (!panel.hidden && !fab.contains(e.target)) { close(false); } });
	});
	/* Node tip links on a page (#nb-log, #nb-tasks): scroll there and put the cursor in. */
	doc.querySelectorAll('.nb-nodetip a[href^="#"]').forEach(function (a) {
		a.addEventListener('click', function (e) {
			var t = doc.querySelector(a.getAttribute('href'));
			if (!t) { return; }
			e.preventDefault();
			t.scrollIntoView({ behavior: 'smooth', block: 'start' });
			var inp = t.querySelector('textarea, input[type=text]');
			if (inp) { setTimeout(function () { inp.focus({ preventScroll: true }); }, 350); }
		});
	});
	/* Growth: look at the site again (automatically when the last look is old). */
	doc.querySelectorAll('[data-nb-growth]').forEach(function (box) {
		var status = box.querySelector('[data-nb-growth-status]');
		var btn = box.querySelector('[data-nb-growth-recheck]');
		function run() {
			if (btn) { btn.disabled = true; }
			if (status) { status.textContent = '…'; box.classList.add('is-checking'); }
			var fd = new FormData();
			fd.append('action', 'nodebook_growth_probe');
			fd.append('nonce', box.getAttribute('data-nonce'));
			fetch(win.nodebookAdmin ? win.nodebookAdmin.ajax : win.ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
				.then(function (r) { return r.json(); })
				.then(function () { win.location.reload(); }, function () { win.location.reload(); });
		}
		if (btn) { btn.addEventListener('click', run); }
		if (box.getAttribute('data-stale') === '1') { run(); }
	});
	/* Settings → Node: connect a phone (one-time code + QR). */
	doc.querySelectorAll('[data-nb-phone]').forEach(function (box) {
		var btn = box.querySelector('[data-nb-phone-connect]');
		var out = box.querySelector('.nb-phone__code');
		btn.addEventListener('click', function () {
			btn.disabled = true;
			post('nodebook_app_code', {}).then(function (res) {
				btn.disabled = false;
				if (!res || !res.success) { win.alert(res && res.data && res.data.message ? res.data.message : t.error); return; }
				var d = res.data;
				box.querySelector('[data-nb-phone-digits]').textContent = d.code.slice(0, 3) + ' ' + d.code.slice(3);
				var qrBox = box.querySelector('[data-nb-phone-qr]');
				qrBox.innerHTML = '';
				if (typeof win.qrcode === 'function') {
					var qr = win.qrcode(0, 'M');
					qr.addData(d.url);
					qr.make();
					qrBox.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
				}
				var link = box.querySelector('[data-nb-phone-link]');
				if (link) { link.textContent = d.url; }
				out.hidden = false;
				btn.textContent = btn.getAttribute('data-again') || btn.textContent;
			}).catch(function () { btn.disabled = false; });
		});
	});
	/* Settings → Node: morning note days and time. */
	doc.querySelectorAll('[data-nb-toggles]').forEach(function (cb) {
		var target = doc.querySelector(cb.getAttribute('data-nb-toggles'));
		if (!target) { return; }
		var sync = function () { target.classList.toggle('is-off', !cb.checked); };
		cb.addEventListener('change', sync);
		sync();
	});
	doc.querySelectorAll('.nb-when').forEach(function (box) {
		var days = box.querySelectorAll('.nb-day input');
		box.querySelectorAll('[data-nb-days]').forEach(function (b) {
			b.addEventListener('click', function () {
				var want = b.getAttribute('data-nb-days').split(',');
				days.forEach(function (d) { d.checked = want.indexOf(d.value) !== -1; });
			});
		});
		days.forEach(function (d) {
			d.addEventListener('change', function () {
				var any = Array.prototype.some.call(days, function (x) { return x.checked; });
				if (!any) { d.checked = true; }
			});
		});
	});
	/* Gatherings: roster filter, the gathering picker on a contact (each gathering has its own nonce). */
	doc.querySelectorAll('[data-nb-rfilter]').forEach(function (bar) {
		var rows = doc.querySelectorAll('.nb-rlist .nb-rrow');
		bar.addEventListener('click', function (e) {
			var b = e.target.closest('[data-f]');
			if (!b) { return; }
			var f = b.getAttribute('data-f');
			bar.querySelectorAll('[data-f]').forEach(function (x) { x.classList.toggle('is-active', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
			rows.forEach(function (r) { r.hidden = f !== '' && (' ' + r.getAttribute('data-tags') + ' ').indexOf(' ' + f + ' ') === -1; });
		});
	});
	doc.querySelectorAll('[data-nb-gpick]').forEach(function (sel) {
		var nonce = sel.form.querySelector('[data-nb-gnonce]');
		sel.addEventListener('change', function () { nonce.value = sel.options[sel.selectedIndex].getAttribute('data-nonce'); });
	});
	var rowHash = (win.location.hash || '').match(/^#nb-p-\d+$/);
	if (rowHash) {
		var row = doc.querySelector(rowHash[0]);
		if (row) { row.classList.add('is-flash'); row.scrollIntoView({ block: 'center' }); }
	}
	/* The setup: one question at a time; the kind of business pre-sets what is switched on. */
	doc.querySelectorAll('[data-nb-welcome]').forEach(function (form) {
		var steps = Array.prototype.slice.call(form.querySelectorAll('[data-nb-wstep]'));
		var bar = doc.querySelector('[data-nb-wprogress]');
		var defaults = {};
		try { defaults = JSON.parse(form.getAttribute('data-defaults') || '{}'); } catch (e) {}
		var touched = {};
		var at = 0;
		form.classList.add('is-js');
		var show = function (n, focus) {
			at = Math.max(0, Math.min(steps.length - 1, n));
			steps.forEach(function (st, k) { st.hidden = k !== at; });
			if (bar) { bar.style.width = Math.round((at + 1) / steps.length * 100) + '%'; }
			var back = steps[at].querySelector('[data-nb-wback]');
			if (back) { back.style.visibility = at ? 'visible' : 'hidden'; }
			if (focus) { var h = steps[at].querySelector('h2'); if (h) { h.setAttribute('tabindex', '-1'); h.focus(); } win.scrollTo(0, 0); }
		};
		form.addEventListener('click', function (e) {
			// Picking a card (also one that was already picked) moves on, except on the last question.
			var r = e.target.matches && e.target.matches('.nb-wcard input[type=radio]') ? e.target : null;
			if (r && e.detail !== -1 && r.closest('[data-nb-wstep]') !== steps[steps.length - 1]) {
				var from = at;
				setTimeout(function () { if (at === from) { show(at + 1, true); } }, 260);
			}
			if (e.target.closest('[data-nb-wnext]')) { e.preventDefault(); show(at + 1, true); }
			if (e.target.closest('[data-nb-wback]')) { e.preventDefault(); show(at - 1, true); }
		});
		// A single-choice question moves on by itself once answered.
		form.addEventListener('change', function (e) {
			var t = e.target;
			if (t.matches('[data-nb-feature]')) { touched[t.getAttribute('data-nb-feature')] = true; }
			if (t.matches('[data-nb-fields-check]')) { touched.fields = true; }
			if (t.matches('[data-nb-niche]')) {
				var d = defaults[t.value] || {};
				form.querySelectorAll('[data-nb-feature]').forEach(function (cb) {
					var k = cb.getAttribute('data-nb-feature');
					if (!touched[k] && Object.prototype.hasOwnProperty.call(d, k)) { cb.checked = !!d[k]; }
				});
				form.querySelectorAll('[data-nb-fields-for]').forEach(function (set) {
					var on = set.getAttribute('data-nb-fields-for') === t.value;
					set.hidden = !on;
					var cb = set.querySelector('[data-nb-fields-check]');
					if (cb) { cb.disabled = !on; if (on && !touched.fields) { cb.checked = true; } }
				});
			}
		});
		show(0, false);
	});
	/* List search boxes: one field with a placeholder; Enter searches. */
	doc.querySelectorAll('.nb-wrap p.search-box').forEach(function (box) {
		var input = box.querySelector('input[type=search]');
		var btn = box.querySelector('input[type=submit]');
		if (input && btn && !input.placeholder) { input.placeholder = btn.value; }
	});

	// Phones: the sidebar opens as a sheet from the tab bar's More button.
	(function () {
		var frame = doc.querySelector('.nb-frame');
		if (!frame) { return; }
		var opener = frame.querySelector('[data-nb-side-open]');
		function set(open) {
			frame.classList.toggle('is-side-open', open);
			if (opener) { opener.setAttribute('aria-expanded', open ? 'true' : 'false'); }
			if (open) {
				var first = frame.querySelector('.nb-side a');
				if (first) { first.focus(); }
			} else if (opener && doc.activeElement && frame.querySelector('.nb-side').contains(doc.activeElement)) {
				opener.focus();
			}
		}
		if (opener) { opener.addEventListener('click', function () { set(!frame.classList.contains('is-side-open')); }); }
		frame.querySelectorAll('[data-nb-side-close]').forEach(function (b) { b.addEventListener('click', function () { set(false); }); });
		doc.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && frame.classList.contains('is-side-open')) { set(false); }
		});
	})();

	// App mode: Screen Options sits with the page buttons instead of floating over them.
	(function () {
		if (!doc.body.classList.contains('nb-appmode')) { return; }
		var links = doc.getElementById('screen-meta-links');
		var meta = doc.getElementById('screen-meta');
		var head = doc.querySelector('.nb-main .nb-head');
		if (!links || !head) { return; }
		var actions = head.querySelector('.nb-head__actions');
		if (!actions) {
			actions = doc.createElement('div');
			actions.className = 'nb-head__actions';
			head.appendChild(actions);
		}
		actions.insertBefore(links, actions.firstChild);
		if (meta) { head.parentNode.insertBefore(meta, head.nextSibling); }
		links.classList.add('nb-screen-opts');
	})();

	// Contact page: lists save as you tap them; a new name makes the list and adds the contact.
	doc.querySelectorAll('[data-nb-lists]').forEach(function (form) {
		var id = form.getAttribute('data-id');
		var status = form.querySelector('.nb-lists__status');
		var input = form.querySelector('input[name="new_list"]');
		function say(msg) { if (status) { status.textContent = msg; } }
		function wire(box) {
			box.addEventListener('change', function () {
				var label = box.parentNode.querySelector('span');
				var name = label ? label.textContent : '';
				box.disabled = true;
				post('nodebook_contact_list', { id: id, segment: box.value, on: box.checked ? '1' : '' }).then(function (r) {
					box.disabled = false;
					if (!r || !r.success) { box.checked = !box.checked; say(t.error); return; }
					say(fmt(box.checked ? t.listOn : t.listOff, name));
				}).catch(function () { box.disabled = false; box.checked = !box.checked; say(t.error); });
			});
		}
		form.querySelectorAll('.nb-chip input[type=checkbox]').forEach(wire);
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var name = input ? input.value.trim() : '';
			if (!name) { return; }
			post('nodebook_contact_list', { id: id, name: name }).then(function (r) {
				if (!r || !r.success) { say(t.error); return; }
				var chips = form.querySelector('.nb-chips');
				if (!chips) {
					chips = el('div', { 'class': 'nb-chips' });
					var empty = form.querySelector('.nb-lists__empty');
					if (empty) { empty.parentNode.replaceChild(chips, empty); } else { form.insertBefore(chips, form.querySelector('.nb-lists__new')); }
				}
				var box = chips.querySelector('input[value="' + r.data.id + '"]');
				if (!box) {
					var chip = el('label', { 'class': 'nb-chip' });
					box = el('input', { type: 'checkbox', name: 'segments[]', value: String(r.data.id) });
					chip.appendChild(box);
					chip.appendChild(el('span', {}, r.data.name));
					chips.appendChild(chip);
					wire(box);
				}
				box.checked = true;
				input.value = '';
				say(fmt(t.listOn, r.data.name));
			}).catch(function () { say(t.error); });
		});
	});
})(window, document);

/* 1.36: Nodebook as an app on the computer (install, own window, count on the icon). */
(function (win, doc) {
	'use strict';
	var standalone = win.matchMedia && (win.matchMedia('(display-mode: standalone)').matches || win.matchMedia('(display-mode: window-controls-overlay)').matches) || win.navigator.standalone === true;
	var prompt = null;
	function show(sel, on) { doc.querySelectorAll(sel).forEach(function (n) { n.hidden = !on; }); }
	function installed() {
		show('[data-nb-install]', false);
		show('[data-nb-desktop-ready]', false);
		show('[data-nb-desktop-how]', false);
		show('[data-nb-desktop-done]', true);
	}
	if (standalone) {
		doc.body.classList.add('nb-appmode', 'nb-installed');
		installed();
		// Today's count on the app icon.
		var badge = doc.querySelector('.nb-tabs .nb-tab[href*="page=nodebook-today"] .nb-tab__badge');
		var n = badge ? parseInt(badge.textContent.replace(/\D/g, ''), 10) : 0;
		if (navigator.setAppBadge) {
			try { if (n > 0) { navigator.setAppBadge(n); } else { navigator.clearAppBadge(); } } catch (e) { /* not allowed here */ }
		}
		return;
	}
	win.addEventListener('beforeinstallprompt', function (e) {
		e.preventDefault();
		prompt = e;
		show('[data-nb-install]', true);
		show('[data-nb-desktop-ready]', true);
		show('[data-nb-desktop-how]', false);
	});
	win.addEventListener('appinstalled', function () { prompt = null; installed(); });
	doc.addEventListener('click', function (e) {
		var b = e.target.closest('[data-nb-install]');
		if (!b || !prompt) { return; }
		prompt.prompt();
		prompt.userChoice.then(function (c) { if (c && c.outcome === 'accepted') { installed(); } prompt = null; });
	});
})(window, document);

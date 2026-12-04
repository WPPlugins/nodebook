/* Node on your phone: offline support, fresh data when you come back, and a confirm before disconnecting. */
(function (win, doc) {
	'use strict';
	var me = doc.currentScript;
	var sw = me ? me.getAttribute('data-sw') : '';
	if (sw && 'serviceWorker' in navigator) {
		navigator.serviceWorker.register(sw).catch(function () {});
	}
	// Coming back to the app after a while: show what changed.
	var hidden = 0;
	doc.addEventListener('visibilitychange', function () {
		if (doc.hidden) { hidden = Date.now(); return; }
		if (hidden && Date.now() - hidden > 60000 && !doc.querySelector('textarea:focus, input:focus')) { win.location.reload(); }
	});
	doc.addEventListener('submit', function (e) {
		var f = e.target;
		var what = f.querySelector('input[name=do]');
		if (what && what.value === 'forget') {
			if (!win.confirm(f.querySelector('button').textContent + '?')) { e.preventDefault(); return; }
			if (navigator.serviceWorker && navigator.serviceWorker.controller) { navigator.serviceWorker.controller.postMessage('forget'); }
		}
		var b = f.querySelector('button');
		if (b) { setTimeout(function () { b.disabled = true; }, 0); }
	});
	// Compose: a template replaces the message (empty choice brings back the suggestion).
	doc.querySelectorAll('[data-na-template]').forEach(function (sel) {
		var body = doc.querySelector('.na-compose__body');
		sel.addEventListener('change', function () { body.value = sel.value || body.getAttribute('data-na-default') || ''; });
	});
	// Next step: "On a date…" shows the date field.
	doc.querySelectorAll('[data-na-when]').forEach(function (sel) {
		var date = sel.parentNode.querySelector('input[type=date]');
		var sync = function () { date.hidden = sel.value !== 'date'; };
		sel.addEventListener('change', sync); sync();
	});
	// @mentions: type @ for a list of teammates.
	doc.querySelectorAll('[data-na-mention]').forEach(function (box) {
		var people = [];
		try { people = JSON.parse(box.getAttribute('data-na-mention')) || []; } catch (err) { people = []; }
		if (!people.length) { return; }
		var menu = doc.createElement('ul');
		menu.className = 'na-mention'; menu.hidden = true; menu.setAttribute('role', 'listbox');
		box.parentNode.insertBefore(menu, box.nextSibling);
		var at = -1;
		var close = function () { menu.hidden = true; at = -1; };
		box.addEventListener('input', function () {
			var upto = box.value.slice(0, box.selectionStart);
			var m = upto.match(/(^|[\s(,;])@([^\s@]{0,30})$/);
			if (!m) { close(); return; }
			at = upto.length - m[2].length - 1;
			var q = m[2].toLowerCase();
			var hits = people.filter(function (p) { return p[0].toLowerCase().indexOf(q) === 0 || p[1].toLowerCase().indexOf(q) === 0 || p[1].toLowerCase().indexOf(' ' + q) > -1; }).slice(0, 5);
			menu.innerHTML = '';
			hits.forEach(function (p) {
				var li = doc.createElement('li');
				li.setAttribute('role', 'option');
				li.innerHTML = '<strong></strong><span></span>';
				li.firstChild.textContent = p[1]; li.lastChild.textContent = '@' + p[0];
				li.addEventListener('mousedown', function (e) { e.preventDefault(); pick(p); });
				li.addEventListener('touchstart', function (e) { e.preventDefault(); pick(p); }, { passive: false });
				menu.appendChild(li);
			});
			menu.hidden = !hits.length;
		});
		var pick = function (p) {
			var before = box.value.slice(0, at);
			var after = box.value.slice(box.selectionStart);
			box.value = before + '@' + p[0] + ' ' + after;
			var pos = before.length + p[0].length + 2;
			box.focus(); box.setSelectionRange(pos, pos);
			close();
		};
		box.addEventListener('blur', function () { setTimeout(close, 200); });
	});
	// Flash messages fade out.
	var flash = doc.querySelector('.na-flash:not(.na-flash--hello)');
	if (flash) { setTimeout(function () { flash.classList.add('is-gone'); }, 2500); }
})(window, document);

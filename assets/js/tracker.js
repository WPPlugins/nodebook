/*! Nodebook visit beacon v1.9.0 | GPL-2.0-or-later */
(function (win, doc) {
	'use strict';
	var cfg = win.nodebookTracker;
	if (!cfg || !cfg.endpoint) { return; }

	function readCookie(name) {
		var m = doc.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
		return m ? decodeURIComponent(m[1]) : '';
	}
	function uuid() {
		if (win.crypto && win.crypto.randomUUID) { return win.crypto.randomUUID(); }
		var b = new Uint8Array(16);
		(win.crypto || win.msCrypto).getRandomValues(b);
		b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
		var h = Array.prototype.map.call(b, function (x) { return (x + 256).toString(16).slice(1); }).join('');
		return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
	}
	/* Consent from the banner the site already uses (Nodebook never shows its own). */
	var manual = null;
	function gcm() {
		// Google Consent Mode: last consent default/update for analytics_storage wins.
		var dl = win.dataLayer, state = null;
		if (!dl || !dl.length) { return null; }
		for (var i = 0; i < dl.length; i++) {
			var e = dl[i];
			if (e && e[0] === 'consent' && e[2] && e[2].analytics_storage) { state = e[2].analytics_storage === 'granted'; }
		}
		return state;
	}
	function consented() {
		if (!cfg.consent) { return true; }
		if (manual !== null) { return manual; }
		if (typeof win.wp_has_consent === 'function' && win.wp_has_consent('statistics')) { return true; }
		if (win.Cookiebot && win.Cookiebot.consent && win.Cookiebot.consent.statistics) { return true; }
		var c = doc.cookie;
		if (/(?:^|; )cmplz_statistics=allow/.test(c)) { return true; }
		if (/(?:^|; )cookieyes-consent=[^;]*analytics:yes/.test(c)) { return true; }
		if (/(?:^|; )cookielawinfo-checkbox-analytics=yes/.test(c)) { return true; }
		if (/(?:^|; )CookieConsent=[^;]*statistics(?::|%3A)true/.test(c)) { return true; }
		var b = readCookie('borlabs-cookie');
		if (b) { try { var bj = JSON.parse(b); if (bj && bj.consents && bj.consents.statistics) { return true; } } catch (e1) {} }
		var m = readCookie('moove_gdpr_popup');
		if (m) { try { var mj = JSON.parse(m); if (mj && mj.thirdparty && String(mj.thirdparty) !== '0') { return true; } } catch (e2) {} }
		return gcm() === true;
	}
	/* For any other banner: window.nodebookConsent(true) after the visitor accepts statistics. */
	win.nodebookConsent = function (allow) { manual = !!allow; if (manual && !sent) { send(); } };

	var KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid', 'ttclid', 'li_fat_id'];

	/* First touch: remember how this browser first arrived (no identifier, set once). */
	function rememberSource() {
		if (!cfg.src || readCookie(cfg.src)) { return; }
		var data = { l: (win.location.pathname + win.location.search).slice(0, 250), t: Math.floor(Date.now() / 1000) };
		try {
			var params = new URLSearchParams(win.location.search);
			KEYS.forEach(function (k) { var v = params.get(k); if (v) { data[k] = v.slice(0, 150); } });
		} catch (e) { /* old browser: landing path still carries the query */ }
		var ref = doc.referrer;
		if (ref) {
			try { if (new URL(ref).host !== win.location.host) { data.r = ref.slice(0, 250); } } catch (e2) { data.r = ref.slice(0, 250); }
		}
		doc.cookie = cfg.src + '=' + encodeURIComponent(JSON.stringify(data)) + '; path=/; max-age=31536000; SameSite=Lax' + (cfg.secure ? '; Secure' : '');
	}

	var sent = false;
	function send() {
		if (!consented()) { return false; }
		sent = true;
		rememberSource();
		if (cfg.mode === 'off') { return true; }
		var vid = readCookie(cfg.cookie);
		if (!vid) {
			if (cfg.mode !== 'all') { return true; } // Known-only: wait until the visitor identifies.
			vid = uuid();
			doc.cookie = cfg.cookie + '=' + vid + '; path=/; max-age=31536000; SameSite=Lax' + (cfg.secure ? '; Secure' : '');
		}
		beacon({ v: vid, u: win.location.href, t: doc.title.slice(0, 200), r: doc.referrer, o: cfg.item || 0, c: cfg.consent ? 1 : 0 });
		return true;
	}

	function beacon(payload) {
		var body = JSON.stringify(payload);
		try {
			if (navigator.sendBeacon && navigator.sendBeacon(cfg.endpoint, new Blob([body], { type: 'text/plain' }))) { return; }
		} catch (e) { /* fall through */ }
		if (win.fetch) {
			win.fetch(cfg.endpoint, { method: 'POST', body: body, keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'text/plain' } });
		}
	}

	/* High-intent clicks: call, WhatsApp, email, file downloads, booking links, directions. */
	var BOOKING = /(^|\.)(ownerrez\.com|orbirental\.com|hostfully\.com|airbnb\.[a-z.]+|vrbo\.com|booking\.com|lodgify\.com|guesty\.com|hospitable\.com|calendly\.com|acuityscheduling\.com|cal\.com|zcal\.co|setmore\.com|fresha\.com|vagaro\.com|booksy\.com|janeapp\.com|mindbodyonline\.com|opentable\.[a-z.]+)$/i;
	var FILES = /\.(pdf|docx?|xlsx?|pptx?|zip|dwg|dxf|stp|step|igs|iges|stl|csv)(\?|#|$)/i;
	function kindOf(a) {
		var href = a.getAttribute('href') || '';
		if (/^tel:/i.test(href)) { return 'call'; }
		if (/^mailto:/i.test(href)) { return 'email'; }
		if (/^(whatsapp:|https?:\/\/(wa\.me|api\.whatsapp\.com|web\.whatsapp\.com|chat\.whatsapp\.com))/i.test(href)) { return 'whatsapp'; }
		var host = '';
		try { host = new URL(a.href, win.location.href).host; } catch (e) { return ''; }
		if (/(^|\.)google\.[a-z.]+$/i.test(host) && /\/maps/.test(a.href) || /^(maps\.google\.[a-z.]+|maps\.apple\.com|waze\.com|www\.waze\.com|goo\.gl)$/i.test(host) && /maps|waze|goo\.gl\/maps/i.test(a.href)) { return 'directions'; }
		if (BOOKING.test(host)) { return 'booking'; }
		if (FILES.test(a.href)) { return 'download'; }
		return '';
	}
	function onClick(ev) {
		var a = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
		if (!a) { return; }
		var kind = kindOf(a);
		if (!kind || !consented()) { return; }
		var vid = readCookie(cfg.cookie);
		if (!vid) { return; }
		beacon({ v: vid, u: win.location.href, e: 'click', k: kind, h: (a.href || a.getAttribute('href') || '').slice(0, 250), x: (a.textContent || '').trim().slice(0, 80), o: cfg.item || 0, c: cfg.consent ? 1 : 0 });
	}

	/* Any other form (opt-in): visible fields only; form plugins Nodebook already reads are skipped. */
	var OWN = '.wpcf7,.wpforms-container,.gform_wrapper,.nf-form-cont,.elementor-form,.frm_forms,.fluentform,.ff-el-form,.nodebook-form,.nodebook-ignore,.woocommerce-checkout,.woocommerce-cart-form,.woocommerce-form-login,.woocommerce-form-register,.woocommerce-ResetPassword,.search-form,.comment-form,.post-password-form,#commentform,#loginform,#registerform,#lostpasswordform';
	var NEVER = /pass|pwd|card|cvv|cvc|iban|ssn|token|nonce|captcha|honeypot|secret|^_/i;
	function labelOf(el) {
		var t = '';
		if (el.labels && el.labels.length) { t = el.labels[0].textContent; }
		t = t || el.getAttribute('aria-label') || el.getAttribute('placeholder') || el.name || '';
		return t.replace(/\s+/g, ' ').replace(/\*$/, '').trim().slice(0, 80);
	}
	function onSubmit(ev) {
		var f = ev.target;
		if (!f || f.tagName !== 'FORM' || (f.matches && (f.matches(OWN) || (f.closest && f.parentNode && f.parentNode.closest && f.parentNode.closest(OWN))))) { return; }
		if (f.getAttribute('role') === 'search' || /wp-login\.php|wp-comments-post\.php/.test(f.getAttribute('action') || '')) { return; }
		if (f.querySelector('input[type=password],input[name="s"]')) { return; }
		var out = [], contact = false, trap = false;
		Array.prototype.forEach.call(f.elements, function (el) {
			var type = (el.type || el.tagName).toLowerCase(), name = el.name || el.id || '';
			if (!name || el.disabled || /^(hidden|password|file|submit|button|reset|image|fieldset)$/.test(type) || NEVER.test(name) || NEVER.test(el.autocomplete || '')) { return; }
			if ((type === 'checkbox' || type === 'radio') && !el.checked) { return; }
			var val = type === 'select-one' && el.selectedIndex >= 0 ? el.options[el.selectedIndex].text : String(el.value || '');
			if (!val.trim()) { return; }
			if (el.offsetParent === null && type !== 'checkbox' && type !== 'radio' && !el.closest('details')) { trap = true; return; } // Filled but invisible: a spam trap.
			if (type === 'email' || type === 'tel' || /@/.test(val) || /^[+()\d\s.\-]{7,}$/.test(val)) { contact = true; }
			out.push([labelOf(el), name.slice(0, 80), type, val.slice(0, 2000)]);
		});
		if (trap || !contact || !out.length) { return; }
		if (consented() && cfg.mode !== 'off' && !readCookie(cfg.cookie)) {
			// Let the server link this browser to the new contact, as form plugins do.
			doc.cookie = cfg.cookie + '=' + uuid() + '; path=/; max-age=31536000; SameSite=Lax' + (cfg.secure ? '; Secure' : '');
		}
		var name = f.getAttribute('aria-label') || f.getAttribute('data-name') || f.getAttribute('name') || f.id || '';
		beacon({ e: 'form', u: win.location.href, t: doc.title.slice(0, 150), n: name.slice(0, 100), f: out.slice(0, 40), o: cfg.item || 0 });
	}

	function run() {
		if (cfg.clicks && cfg.mode !== 'off') { doc.addEventListener('click', onClick, true); }
		if (cfg.forms) { doc.addEventListener('submit', onSubmit, true); }
		if (send() === false) {
			// Waiting for consent: react to banner events, and check briefly in the background as a fallback.
			var retry = function () { if (!sent) { send(); } };
			['wp_listen_for_consent_change', 'cmplz_status_change', 'cmplz_fire_categories', 'cookieyes_consent_update', 'CookiebotOnAccept', 'borlabs-cookie-consent-saved', 'moove_gdpr_modal_closed'].forEach(function (n) {
				(n === 'CookiebotOnAccept' ? win : doc).addEventListener(n, retry);
			});
			var tries = 0;
			var timer = setInterval(function () { if (sent || ++tries > 120) { clearInterval(timer); return; } retry(); }, 1000);
		}
	}

	if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', run); } else { run(); }
})(window, document);

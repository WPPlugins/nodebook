/* Nodebook blocks: a contact form and a newsletter sign-up, rendered on the server. No build step. */
(function (wp) {
	if (!wp || !wp.blocks) { return; }
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var SSR = wp.serverSideRender;
	var icon = el('svg', { viewBox: '0 0 24 24', width: 24, height: 24 }, el('rect', { x: 3, y: 4, width: 18, height: 16, rx: 3, fill: 'none', stroke: 'currentColor', strokeWidth: 1.8 }), el('path', { d: 'M7 9h10M7 13h6', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round' }));
	var mail = el('svg', { viewBox: '0 0 24 24', width: 24, height: 24 }, el('rect', { x: 3, y: 5, width: 18, height: 14, rx: 2.5, fill: 'none', stroke: 'currentColor', strokeWidth: 1.8 }), el('path', { d: 'M3 7l9 6 9-6', fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round' }));

	function edit(name, panels) {
		return function (props) {
			var a = props.attributes, set = props.setAttributes;
			return el('div', be.useBlockProps(),
				el(be.InspectorControls, {}, panels(a, set)),
				el(c.Disabled, {}, el(SSR, { block: name, attributes: a }))
			);
		};
	}

	wp.blocks.registerBlockType('nodebook/form', {
		apiVersion: 3,
		title: __('Nodebook form', 'nodebook'),
		description: __('A contact form. Every message becomes a contact in Nodebook.', 'nodebook'),
		category: 'widgets',
		icon: icon,
		keywords: ['contact', 'form', 'crm', 'lead'],
		supports: { html: false, align: ['wide'] },
		edit: edit('nodebook/form', function (a, set) {
			return [
				el(c.PanelBody, { title: __('Fields', 'nodebook'), key: 'f' },
					el('p', { className: 'components-base-control__help' }, __('Name and email are always asked.', 'nodebook')),
					el(c.ToggleControl, { label: __('Phone', 'nodebook'), checked: a.phone, onChange: function (v) { set({ phone: v }); } }),
					el(c.ToggleControl, { label: __('Company', 'nodebook'), checked: a.company, onChange: function (v) { set({ company: v }); } }),
					el(c.ToggleControl, { label: __('Message', 'nodebook'), checked: a.message, onChange: function (v) { set({ message: v }); } })
				),
				el(c.PanelBody, { title: __('Newsletter', 'nodebook'), key: 'n' },
					el(c.ToggleControl, { label: __('Ask to subscribe (unticked box)', 'nodebook'), checked: a.newsletter, onChange: function (v) { set({ newsletter: v }); } }),
					a.newsletter ? el(c.TextControl, { label: __('Checkbox text', 'nodebook'), value: a.newsletterText, placeholder: __('Yes, send me news and offers by email. I can unsubscribe at any time.', 'nodebook'), onChange: function (v) { set({ newsletterText: v }); } }) : null
				),
				el(c.PanelBody, { title: __('Words', 'nodebook'), key: 'w', initialOpen: false },
					el(c.TextControl, { label: __('Button', 'nodebook'), value: a.button, placeholder: __('Send', 'nodebook'), onChange: function (v) { set({ button: v }); } }),
					el(c.TextControl, { label: __('Thank-you message', 'nodebook'), value: a.success, placeholder: __('Thank you! We received your message.', 'nodebook'), onChange: function (v) { set({ success: v }); } }),
					el(c.TextControl, { label: __('Source name in Nodebook', 'nodebook'), help: __('Shown on the contact, e.g. “Spring campaign page”.', 'nodebook'), value: a.source, onChange: function (v) { set({ source: v }); } })
				)
			];
		}),
		save: function () { return null; }
	});

	wp.blocks.registerBlockType('nodebook/signup', {
		apiVersion: 3,
		title: __('Newsletter sign-up', 'nodebook'),
		description: __('Email sign-up. People who send it are saved as subscribers, with proof of their consent.', 'nodebook'),
		category: 'widgets',
		icon: mail,
		keywords: ['newsletter', 'subscribe', 'email', 'mailing list'],
		supports: { html: false, align: ['wide'] },
		edit: edit('nodebook/signup', function (a, set) {
			return [
				el(c.PanelBody, { title: __('Sign-up', 'nodebook'), key: 's' },
					el(c.ToggleControl, { label: __('Ask for a name too', 'nodebook'), checked: a.name, onChange: function (v) { set({ name: v }); } }),
					el(c.TextControl, { label: __('Button', 'nodebook'), value: a.button, placeholder: __('Subscribe', 'nodebook'), onChange: function (v) { set({ button: v }); } }),
					el(c.TextControl, { label: __('Your promise (shown under the button)', 'nodebook'), value: a.promise, placeholder: __('One email a month, no spam. Unsubscribe any time.', 'nodebook'), onChange: function (v) { set({ promise: v }); } }),
					el(c.TextControl, { label: __('Thank-you message', 'nodebook'), value: a.success, placeholder: __('You are on the list. Thank you!', 'nodebook'), onChange: function (v) { set({ success: v }); } })
				)
			];
		}),
		save: function () { return null; }
	});
})(window.wp);

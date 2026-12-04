=== Nodebook ===
Contributors: nodeandco
Tags: customer journey, lead tracking, attribution, vacation rentals, real estate
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.38.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Customer journeys for WordPress: where every lead came from, what they looked at, when they come back and what they booked or bought.

== Description ==

Most WordPress CRMs are email-marketing tools. Nodebook isn't one. It shows the journey of every lead and customer on your own site: where they first came from, which pages they read, when they come back, and what they bought. It also tells you the moment a known contact is back on your pricing page.

It works without setup. Every form submission, booking, appointment and WooCommerce order becomes a contact with a timeline. Your data stays in your own WordPress database; nothing is sent anywhere unless you connect an email tool yourself (see External services below).

= Built for how you sell =

Pick your business type (or let Nodebook detect it) and the words, reports and alerts follow:

* **Vacation rentals:** which properties and which dates a known guest keeps checking, "Properties in demand", bookings from MotoPress Hotel Booking, inquiries linked to the property page they came from, and OwnerRez, Hostfully or any channel manager through the inbound webhook.
* **Real estate:** which listings a lead viewed, how often and at what price, bedrooms and size. A form sent from a listing becomes "Viewing request: Penthouse Punta Pacifica". Works with Houzez, RealHomes, Estatik and other listing themes; IDX leads arrive through the webhook.
* **Services, clinics and med spas:** which treatments and pricing pages someone read before booking. Appointments from Amelia, LatePoint and Simply Schedule Appointments land on the timeline and turn the lead into a customer.
* **B2B and industrial:** companies, not just people. See which companies are on your site, how many people from each, and which products and spec sheets they keep opening. A quote form on a product page becomes "Quote request: X200". Datasheet downloads count as buying signals.
* **Retreats and gatherings:** a roster per retreat or trip with spots, deposits, balances and a waitlist, filled by forms, tickets and bookings.
* **Online shops:** WooCommerce orders, lifetime value and products bought, with WooCommerce's own order attribution used as a fallback.

Taps on phone numbers, WhatsApp, booking-engine links, directions and downloads are recorded too: for many businesses that click is the conversion.

= Know who to call today =

**Node**, a friendly little blob at the top of Today, tells you the three things that matter most right now (someone waiting for an answer, an overdue task, a buyer showing interest, a deal to close) and walks new users through setup. Playful or calm, your choice, with an optional morning email.

Node also lives on your phone: scan a QR code in Settings for today's focus, one-tap call and WhatsApp, and quick notes on the go.

**Growth** checks what helps people find you on Google and in AI answers, for any kind of site, and shows how often ChatGPT, Claude and Perplexity read your pages. Each tip says why it matters and links to the fix.

The Contacts screen opens with **Follow up today**: the known contacts who viewed a high-intent page or tapped call or WhatsApp in the last 7 days, plus good contacts who have gone quiet (a lead with no movement in 30 days, someone who came back several times and then stopped, a customer not back in 90 days). Each one shows why they are on the list and what they are most interested in, with one-tap **Call**, **WhatsApp** and **Email** buttons whose message is already written ("Hi Maria, I saw you were looking at Villa 26. Shall I check availability for your dates?"). Mark them done, or snooze them for three days, a week or a month. The same buttons are in every alert email, so you can reply from your phone while they are still on your site.

= What makes it different =

* **Per-contact attribution, without Google Analytics.** Nodebook remembers how each visitor first arrived (UTM campaign tags, Google/Microsoft/Meta/TikTok/LinkedIn ad clicks, search engines, social networks, AI assistants, email, referrals) and saves it on the contact the moment they submit a form or order. Each profile reads like: "Google Ads · spring-sale → landed on /pricing/ → 3 visits over 9 days → filled in the quote form → ordered €240."
* **"They're back" alerts.** Mark pages as high-intent (pricing, booking, checkout). When a known contact views one, they're flagged "hot" and you get an email. Watch any contact to be told when they return, get a daily digest, and see a dashboard widget of who is on your site right now.
* **A journey report.** Contacts, customers, conversion and revenue per first-touch source and campaign; the pages people read *before* converting; median days and visits to convert.
* **Zero-setup capture.** Works with MotoPress Hotel Booking, Amelia, LatePoint, Simply Schedule Appointments, Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Elementor Pro Forms, Fluent Forms, Formidable Forms, WordPress registrations and WooCommerce. Name, email, phone, company, job title, website and address fields are recognised automatically in English, Dutch, German, Spanish and French.
* **One person, one journey.** Duplicate detection (same email ignoring Gmail dots and +tags, same phone, same WordPress user, same name at the same company) and one-click merging. Old addresses are remembered, so later forms and orders from them land on the same contact, and a phone-only contact is stitched to their email when they give it.
* **No email-marketing bloat.** No campaigns, no funnels, no upsell screens. Fast custom tables and standard WordPress screens.

= Features =

* **Team permissions:** salespeople see only their own contacts (or theirs plus unassigned ones), and you decide who may export and who may delete
* **Deals:** as many pipelines as you need (sales, rentals, partnerships…), each with its own stages and board, the value per stage, expected close dates, next steps, won and lost (with reasons); a won deal makes the contact a customer
* **Timeline per contact:** visits with the pages viewed, every form submission with the full message, WooCommerce orders with products and totals, refunds, status changes and your notes
* **Journey card:** first touch, first conversion, days and visits it took, lifetime value
* **Contacts and companies:** status, company, job title, address, unlimited custom fields; companies are created from a "Company" field or from business email domains (never from free mail)
* **Smart segments** from rules that stay up to date: viewed a property/listing/product by title, clicked call/WhatsApp/booking link, first-touch source/medium/campaign/landing page, viewed a page, viewed a high-intent page recently, watched, status, location, orders, total spent, visits, dates, products bought, activity and other segments
* **Static segments** filled by bulk action, from a profile or on import
* **CSV import** with column mapping suggestions, comma/semicolon/tab files, batches for large files and segment assignment; **CSV export** of contacts, companies and activity, safe against spreadsheet formula injection
* **WooCommerce:** customers and orders sync automatically (HPOS compatible), lifetime value net of refunds, products bought, a link from each order to its contact, and a one-click import of past orders
* **Duplicates & merge:** review likely duplicates with the reason shown, merge into either contact, mark pairs as "not the same person", merge from a profile or by bulk action; timelines, segments, custom fields, first touch and WooCommerce totals are combined
* **Interests:** every profile lists the properties, listings, treatments or products the person viewed, with key facts (price, bedrooms, guests, location) and the dates they searched; company profiles add up everyone at that company
* **Inbound webhook:** a secret URL that accepts leads and bookings from Zapier, Make, n8n, channel managers, IDX providers or any system that can POST JSON
* **Getting started checklist** that detects what is already working, and a **Status** panel that tests the tracking endpoint, scheduled tasks, consent setup and email delivery (with a test alert)
* **Segment templates** per business type: hot this week, came back still a lead, customers gone quiet, past guests, read prices without booking, downloaded specs and more
* **Built-in form:** `[nodebook_form]` for sites without a form plugin

= Looks like an app, loads like WordPress =

Nodebook has its own header with tabs (Today, Contacts, Deals, Board, Companies, Journeys, Segments) and a search box that works from every screen. The **Board** shows contacts as cards in columns by status. Drag a card to move it, or use the menu on the card (works with the keyboard and without JavaScript), and undo with one click. Every screen is rendered by WordPress itself with a few kilobytes of plain JavaScript: no React bundle and no stream of background requests.

= Built for teams =

* **Lead owners:** assign contacts to a teammate (one by one, in bulk, or automatically for new contacts). Alerts about a contact go to its owner.
* **Mine / Everyone:** each person sees their own follow-ups plus unassigned ones, so new leads are never lost between people.
* **Reminders:** "Follow up again tomorrow / next week / on a date". When the day comes, the contact is back in Follow up today and in the daily digest.
* **Log what you did** in one click: call, WhatsApp, email or meeting, with an optional note. It counts as the follow-up.
* **Access by role:** let shop managers, editors or any role use Nodebook. Settings stay admin-only.
* **Nodebook user role:** for salespeople and assistants who should only see the CRM, not your pages, posts or orders.
* **Your own fields:** text, number, amount, date, choice, yes/no or link, on contacts and companies. Forms, the webhook and CSV imports fill them in by name; show them as columns and use them in segments. Ready-made fields for your business type are one click away.
* **Today and tasks:** one screen with who is waiting for an answer, which tasks are due and who shows interest, each with the last contact and the next step. Tasks with due dates, assignees and outcomes; logging a call asks how it went and plans the next step. Reply templates for WhatsApp and email.
* **Email consent with proof:** subscribed, unsubscribed, bounced or marked as spam, with when, where and the exact wording they agreed to. Newsletter checkboxes in the common form plugins are recognised; a privacy-policy box is not mistaken for consent, and an unsubscribe always wins.
* **Moving in from FluentCRM, Groundhogg or Jetpack CRM:** one click copies contacts, companies, tags, lists, fields, consent, notes and events.
* **Modules:** extra parts you switch on only when you need them, like **AI assistants** (WordPress 6.9+ Abilities API). A module that is off is not loaded at all.
* **Pinned facts:** the things to know before you call ("travels with two kids", "decides with her partner") sit at the top of the profile and in the follow-up list.
* **Weekly summary:** every Monday (or the day you pick), new contacts by source, form submissions, orders and revenue against last week, pipeline movement and the pages people looked at most. Sent to the addresses you choose with your site's normal WordPress email.

= Fast on big sites =

Measured on MariaDB in strict MySQL 8 mode with **100,000 contacts and 1,000,000 timeline entries**:

* Recording a page view (the visitor-side request): about 1.5 ms of database time
* Contact profile: 4 ms · contacts list: 14 ms · Contacts home with follow-ups: 0.3 s
* Journeys report: instant from cache; rebuilt in the background (about 6 s at this size, never while you wait)
* Duplicate scan across all 100,000 contacts: 0.4 s, 74 MB
* Smart segments on contact fields: under 35 ms; segments on page views or clicks: about 1 s (counts are cached on the Segments screen)

On large sites the page analysis in Journeys uses the most recent 30,000 page views and 2,000 conversions, and "All time" analyses behaviour over the last 12 months. The screen says so when this applies.

= Privacy by design =

* By default only people who identified themselves (form, order, login) are recognised on later visits
* Optional anonymous history is attached once someone identifies and purged after a retention period you choose
* Works with your consent banner: Complianz, CookieYes, Cookiebot, Borlabs, Real Cookie Banner, GDPR Cookie Compliance, Google Consent Mode and any plugin using the WP Consent API. Turn on "require consent" and nothing is tracked or stored until the visitor accepts statistics/analytics cookies. Nodebook shows no banner of its own.
* WordPress personal-data export and erasure, suggested privacy-policy text, role exclusions, page-view retention
* All data stays in your WordPress database. Nodebook only talks to an outside service when you connect one yourself (Mailchimp or Brevo, see External services); the inbound webhook only receives data you send to it

Demo, documentation and support: [nodeandcompany.com/nodebook](https://nodeandcompany.com/nodebook/)

= Cookies =

* `nodebook_src`: how this browser first arrived (campaign tags, referrer, landing page, time). No identifier. One year.
* `nodebook_vid`: a random visitor ID, set once someone identifies (or for everyone if you choose "track everyone"). One year.

= Source code =

Every `.min.js` and `.min.css` file sits next to its readable source, which is included: JavaScript is minified with terser (`terser file.js -c -m --comments '/^!/'`), CSS with csso (`csso file.css --no-restructure`). With `SCRIPT_DEBUG` on, the readable files are loaded. There are no other build steps.

== External services ==

Nodebook works on its own and does not contact any outside service by default: no tracking of you, no usage data, no remote code, no fonts or scripts from other servers. Visitor tracking is first-party: the small script on your pages sends page views to your own site only.

It connects to a service only when you choose one under Settings → Integrations → Email tools and enter your own API key:

* **Mailchimp** (Intuit Mailchimp). Used to keep one Mailchimp audience in step with email consent in Nodebook. When someone subscribes, unsubscribes, bounces or complains, their email address, first name and last name and the new status are sent to your audience; once a day Nodebook asks Mailchimp for people who unsubscribed there. Requests go to your account's `*.api.mailchimp.com` address. [Terms of use](https://mailchimp.com/legal/terms/), [privacy policy](https://www.intuit.com/privacy/statement/).
* **Brevo** (formerly Sendinblue). Same purpose and the same data: email address, first name, last name, list and consent status, sent to `api.brevo.com` when consent changes, plus a daily request for recent unsubscribes. [Terms of use](https://www.brevo.com/legal/termsofuse/), [privacy policy](https://www.brevo.com/legal/privacypolicy/).

MailPoet runs inside your own WordPress, so nothing leaves your site with it. Disconnecting the tool stops all requests. The Growth screen checks your own site's pages, robots.txt and llms.txt with requests to your own address; nothing goes elsewhere.

== Installation ==

1. Install and activate Nodebook.
2. Open **Nodebook → Contacts** and follow the getting-started checklist. **Settings → Status** shows anything that blocks tracking or email.
3. Submit one of your forms: the contact appears under **Nodebook → Contacts** with its first touch.
4. Using WooCommerce? Go to **Nodebook → Import & Export** and click **Import past orders**.

== Frequently Asked Questions ==

= How is this different from a regular CRM plugin? =

Regular WordPress CRMs focus on sending email. Nodebook focuses on what people do on your site: where they came from, what they read, when they return and what they buy. You can use it next to any email tool.

= Do I need Google Analytics? =

No. Attribution is stored per contact in your own database. You can keep using any analytics tool alongside.

= Which booking and appointment plugins are supported? =

MotoPress Hotel Booking, Amelia, LatePoint and Simply Schedule Appointments are connected automatically. Anything else (OwnerRez, Hostfully, Lodgify, Bookly, Calendly, an IDX provider…) can send bookings and leads to the inbound webhook under Settings, directly or through Zapier, Make or n8n.

= How does Nodebook know which property or product a form was about? =

When a form is sent from a property, listing, service or product page, the inquiry is linked to that page. Forms on general pages such as Contact or About are not linked to anything.

= Which forms are supported? =

Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Elementor Pro Forms, Fluent Forms, Formidable Forms and the built-in `[nodebook_form]`. Forms built into your theme or page builder, and hand-made HTML forms, can be captured too: switch on "Any other form" under Settings → Capture. Password, payment, file and hidden fields are never read. Developers can send anything else with `nodebook_capture()`.

= What counts as a high-intent page? =

You decide under Settings. If you leave the list empty, Nodebook uses defaults for your business type: booking and availability pages for rentals, viewing and mortgage pages for real estate, booking and pricing pages for clinics, quote and datasheet pages for B2B. Use `*` as a wildcard. Calls, WhatsApp and booking-link clicks are high intent too.

= Visits are not showing up. =

Open **Settings → Status**. If the tracking endpoint is blocked, allow POST requests to `/wp-json/nodebook/v1/hit` in your security plugin or firewall. If a minify/combine plugin is active, exclude `nodebook/assets/js/tracker.min.js`.

= Can I add my own fields? =

Yes, under Nodebook → Fields, for contacts and companies. Fields that your forms already send but Nodebook did not recognise are listed there too: tick the ones that mean the same thing ("Budget", "budget", "Presupuesto") and turn them into one field. The data you already have moves over in the background, and new submissions fill the field in. Values are stored typed and indexed, so a segment like "Budget at least 300,000" stays fast on large sites.

= Can my team use it? =

Yes. Under Settings → Team, choose which roles can use Nodebook (for example Shop manager or Editor), or give people the **Nodebook user** role so they only see the CRM. Assign contacts to owners; each person sees their own follow-ups and gets alerts for their own contacts.

= Does Nodebook show a cookie banner? =

No, on purpose. A banner has to cover every cookie on your site (analytics, pixels, embeds), so that is the job of a dedicated consent plugin. Nodebook follows the one you use: with "Only track after the visitor accepts statistics cookies" on, it waits for that consent from Complianz, CookieYes, Cookiebot, Borlabs, Real Cookie Banner, GDPR Cookie Compliance, Google Consent Mode or any WP Consent API plugin. For other banners, call `window.nodebookConsent(true)` once the visitor accepts. Settings → Status shows which banner was detected.

= Will I get flooded with emails? =

No. At most one alert per contact every six hours, only for known contacts, and the digest and weekly summary are sent only when something happened. "Gone quiet" puts each person on the list once, for a week. All of it can be turned off.

= Does it slow my site down? =

No. One small deferred script (about 3 KB gzipped) sends a single beacon per page view after load and works behind page caches.

= Is it GDPR friendly? =

It is designed to be: identified-only tracking by default, consent support, retention settings, no third parties unless you connect an email tool, and the WordPress export/erase tools cover Nodebook data. You remain responsible for your privacy policy and consent banner.

= My [nodebook_form] page is cached. =

The form uses a WordPress nonce. If a page cache serves the page for longer than a day, exclude that page from caching or use one of the supported form plugins.

= Does Nodebook send newsletters? =

Not by itself. It records who agreed to receive your emails, with proof, so you can export your subscribers (Segments → "Email subscribers" → Export CSV) to the tool you use. Nodebook can also keep MailPoet, Mailchimp or Brevo in step with who agreed (Settings → Integrations → Email tools). Sending designed campaigns from WordPress is part of the separate Nodebook Pro add-on.

= I use FluentCRM, Groundhogg or Jetpack CRM. Can I move over? =

Yes. Under Nodebook → Import & Export, "Move in from …" appears for each one found in your database and copies contacts, companies, tags and lists (as static segments), custom fields, email consent, notes and events. The other CRM is not changed, so you can try Nodebook next to it. Contacts Nodebook already has are matched by email and only get their empty fields filled in.

= What are modules? =

Optional parts of Nodebook that you switch on under Nodebook → Modules when you need them. Each one shows what it adds to your site (database tables, background tasks, anything on your site's pages) before you switch it on. A module that is off is not loaded at all, so the core stays light. Switching a module off keeps its data; "Delete its data" removes it.

= Can AI assistants use Nodebook? =

Yes, with the AI assistants module (WordPress 6.9 or later). It registers Nodebook abilities with the WordPress Abilities API, so an assistant connected to your site (for example through the WordPress MCP adapter and an application password) can search contacts, read a contact, list follow-ups, get the weekly numbers and add notes. It acts as the user it signs in as and needs the same permission as the Nodebook screens. The module itself sends nothing anywhere: the assistant connects to your site.

= Is there a Pro version? =

Yes: Nodebook Pro is a separate add-on, sold on nodeandcompany.com, with campaigns, flows, email logging, forecasts, team numbers, webhooks and white label. Nothing in this plugin is limited or locked, needs a licence, or stops working after a trial.

= Can developers extend Nodebook? =

* `nodebook_capture( $data, $source )` adds a contact from anywhere. Add `'email_consent' => true` when the person opted in to email, or `'email_status' => 'unsubscribed'` to pass on a status from another system
* `nodebook_track( $email_or_id, 'webinar_attended', array( 'value' => '…' ) )` records a custom event; the inbound webhook accepts `"track": "webinar_attended"` and `"newsletter": true` / `"email_status": "unsubscribed"`
* `Nodebook_Subscription::can_email( $contact )` tells whether marketing email may be sent; `nodebook_email_status_changed` fires on every change
* `Nodebook_Conversions::record( $person, 'booking', $title, $args )` records a booking, appointment or other conversion from any plugin
* Actions: `nodebook_conversion`, `nodebook_alert` (send alerts to Slack, SMS…), `nodebook_contacts_merged`, `nodebook_contact_created`, `nodebook_contact_updated`, `nodebook_captured`, `nodebook_activity_added`, `nodebook_contact_visit`, `nodebook_loaded`, plus screen hooks
* Modules: register your own with the `nodebook_modules` filter and a class extending `Nodebook_Module_Base` (install, boot, deactivate, uninstall; tables, options and scheduled tasks are cleaned up for you). Modules load only when switched on. Screen hooks for modules: `nodebook_tabs`, `nodebook_admin_menu`, `nodebook_contact_main`, `nodebook_contact_sidebar`, `nodebook_company_main`, `nodebook_company_sidebar`, `nodebook_journeys_sections`, `nodebook_settings_sections`, `nodebook_notices`, `nodebook_weekly_data`, `nodebook_weekly_sections`, `nodebook_activity_types`, `nodebook_activity_icons`
* Importers: add another CRM with the `nodebook_import_sources` filter
* Filters: `nodebook_attribution`, `nodebook_referrer_map`, `nodebook_intent_patterns`, `nodebook_niches`, `nodebook_item_attributes`, `nodebook_interest_post_types`, `nodebook_conversion_types`, `nodebook_click_kinds`, `nodebook_capture_data`, `nodebook_contact_fields`, `nodebook_segment_rule_fields`, `nodebook_capability`, `nodebook_quiet_days`, `nodebook_open_statuses`, `nodebook_anyform_fields`, `nodebook_field_presets` and more

== Screenshots ==

1. Today: who is waiting for an answer, which tasks are due and which deals should close, with Node pointing out what deserves your attention first.
2. A contact: where they came from, their first inquiry, how long they took to decide, and one tap to call, WhatsApp or email them.
3. Contacts with status, company, likely-to-buy score and first source. Filter by segment, owner or email consent.
4. Deals on a board, one per pipeline, with value, close date and owner.
5. Journeys: new contacts, new customers, people who came back and how long it took them to buy.
6. Growth: plain-language checks that help people find you on Google and in AI answers.
7. Automations: one switch each for the follow-ups you always mean to do.
8. The phone app: Today and a contact, added to the home screen straight from your own site, no app store.

== Changelog ==

= 1.38.2 =
* Faster: visitor pages and the tracking endpoint no longer read any Nodebook settings from the database on their own; the few that are needed on every request are loaded with WordPress's own settings.
* Faster: the Contacts list counts all statuses in one query instead of two per status, segments are read once per screen, and teammates' @handles come with the team list.
* Faster: Nodebook's admin styles and scripts load minified (about a third smaller); the readable files are included and load with SCRIPT_DEBUG.
* Faster: the website checks behind Node's growth tips are cached and refresh as soon as you edit a post, page or image.

= 1.38.1 =
* Security: every database query now passes all values through one prepare() call (lists of IDs and segment rules included).
* Security: switching board/list or pipeline is only remembered from Nodebook's own signed links; a new deal can only be started for a contact you may see.

= 1.38.0 =
* New: several pipelines (Settings → Pipelines): add, rename, order and delete pipelines, each with its own stages and its own board under Deals.
* Security: the CSV import uses WordPress's own uploader; cookie and tracking data are sanitized value by value; tasks check the contact they are added to; the inbound webhook checks its key before anything else runs.

= 1.37.1 =
* Readme: an External services section says exactly what is sent to Mailchimp or Brevo, and when (only after you connect one with your own key); corrected wording that said nothing ever leaves your site.
* Readme: the FAQ now describes the Nodebook Pro add-on, and confirms nothing in this plugin is limited or locked.
* Readme: the description fits WordPress.org's 2,500-word limit again (developer hooks moved to the FAQ); older changelog entries moved to changelog.txt.

= 1.37.0 =
* New: hooks for add-ons on deal cards and the deal page, and for your own product name, mark and app names (white label).
* Fix: the Open, Won and Lost tabs no longer show as active on other Deals pages.

= 1.36.0 =
* New: Nodebook as an app on your computer. Chrome and Edge offer “Install Nodebook” (and so does the sidebar), Safari has File → Add to Dock. It opens in its own window with its own icon, shows Today’s count on the icon, and has shortcuts to Today, Contacts, Add contact and Deals. See Settings → Node.
* Better: add-ons can add sections and screens to the phone app.
= 1.35.1 =
* Changed: Automations has its own place in the sidebar, instead of a tab under Settings (administrators only).
* Better: add-ons can show a small label after the Nodebook name in the sidebar (Nodebook Pro shows “Pro”).
= 1.35.0 =
* Better: ready for more than one pipeline. Deals shows a switch per pipeline, a deal can move to another pipeline from its page, and summaries, exports and Node count every pipeline.
* Fix: moving a deal with the stage menu on a card (without dragging) now checks the stage against the deal's own pipeline.

Older versions: see changelog.txt.

=== Foody WooCommerce Integration ===
Contributors: orionas.elite
Tags: woocommerce, catalog, synchronization, promotions
Requires at least: 6.5
Requires PHP: 8.1
Requires Plugins: woocommerce
Stable tag: 0.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Catalog synchronization and reviewed promotions through the Delivery Hero Partner API.

== Description ==

Independent integration for merchants using the Delivery Hero Partner API.
Not affiliated with or endorsed by Foody, Delivery Hero or WooCommerce.

* Configurable sync interval, default 60 minutes; disabled on initial installation.
* Explicit product scope by SKU or category, including published variations.
* Current or regular VAT-inclusive prices; stock quantity opt-in.
* OAuth client-credentials tokens, encrypted local secrets, request throttling and bounded retries.
* HMAC or static-token authenticated asynchronous result webhooks and private job reports.
* Reviewed strikethrough promotions, with vendor scope, dates and usage limits.
* GitHub updates via bundled Plugin Update Checker v6.0.
* English source and bundled Greek translation; standard WordPress gettext and WPML String Translation support.
* WPML-aware original-product selection, translated category mapping and base-currency price reads.
* Private diagnostic events, JSON export, configurable 7-90 day retention (default 30).
* Automatic bounded CSV feedback summaries, item-error notices and stale-result warnings.

This version does not import orders, create initial platform catalog products,
or send same-item bundle promotions (currently marked WIP in the reference).
Confirm market endpoints, product mappings, currency/VAT, locales and enabled
API capabilities with your account manager. An API acceptance is not evidence
that every item synchronized successfully. Review the item reports.

== Installation ==

1. Install the plugin ZIP and activate with WooCommerce installed.
2. Open the independent Foody Integration admin menu as an administrator.
3. Configure the confirmed environment, credentials, chain, vendors and selected products.
4. Configure the displayed webhook URL and matching authentication secret in Partner Portal.
5. Test access, review the catalog preview, then explicitly enable synchronization.

Use a real server cron for reliable unattended processing. Action Scheduler is
used when available, with WP-Cron fallback. Changing the interval replaces its
recurring event. Deactivation unschedules plugin-owned work and preserves settings.

== External services ==

Configured Delivery Hero Partner API host: sends client credentials to the OAuth
endpoint and Bearer-authenticated selected product SKUs, price/availability,
optional quantity, selected vendor IDs and manually confirmed promotion details.
Only configured operations run; no customer order data is sent by this plugin.
Result report requests are restricted to administrator-approved HTTPS hosts.

GitHub (api.github.com and GitHub download hosts): the bundled updater checks
the public GeorgeWebDevCy/foody-woocommerce-integration repository for plugin
versions and downloads updates. Standard HTTP request metadata, such as IP and
the updater user agent, is visible to the receiving services. No merchant API
credentials are sent to GitHub. See https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement

Delivery Hero: https://www.deliveryhero.com/privacy-policy/
Foody: https://www.foody.com.cy/

== Frequently Asked Questions ==

= Does installation immediately push my products? =
No. Sync is disabled until an administrator completes and enables it.

= Can the interval change? =
Yes. The administrator setting is in minutes, initially 60.

= How do I use Greek or WPML? =
Choose Greek in your WordPress user profile or site language setting. English
is the source language; Greek is bundled. WPML String Translation can scan the
plugin text domain for custom translations. WPML is optional. Operational
settings, credentials and API identifiers are not translated. With WPML active,
catalog updates use original product/variation records and normalized category
IDs rather than sending translated copies of the same product.

= Does quantity set remote inventory? =
Not a remote inventory ledger. It is an opt-in input to the provider's sales
buffer logic. Confirm buffer thresholds with the provider before enabling it.

= How are credentials protected? =
Secrets and cached tokens use authenticated encryption derived from the site's
WordPress auth salt. Database access plus site salts can decrypt them. Changing
salts requires re-entering secrets. Secrets are never shown back in settings.

== Changelog ==

= 0.4.0 =
Added authenticated AJAX admin actions, activity indicators and live local-state
refreshes. Catalog progress tracks settled batches without claiming item success;
provider waiting stays indeterminate. Preserves input on validation errors,
blocks duplicate clicks and never automatically replays uncertain mutations.
Native forms/downloads remain available; English and Greek UI included.

= 0.3.2 =
Added contextual English/Greek guidance to every admin section and a detailed
feature reference with a release-time documentation freshness check.
Fixed hidden variable-parent selection, cleanup/stale-scan starvation and invalid
promotion calendar dates being silently normalized.

= 0.3.1 =
Corrected author display name to George Nicolaou and updated Greek translations.
WordPress.org contributor username remains orionas.elite.

= 0.3.0 =
Internationalized admin menus, forms, notices and errors; bundled Greek PO/MO
and POT template. Optional WPML adapter avoids translated product/variation
duplicates and maps category selection to originals. Catalog price getters use
base-currency edit context. Private logs/jobs are excluded from WPML translation.
Packaging checks translation completeness and compiled MO freshness.

= 0.2.2 =
Added sidebar submenu links for every tab with matching active-section highlighting.

= 0.2.1 =
Moved Foody Integration to its own top-level admin menu, preserving existing URLs.

= 0.2.0 =
Private structured diagnostic logger, JSON export, configurable history retention,
automatic report retrieval and conservative item-feedback summaries. Flags unknown,
incomplete and overdue results. Early callbacks request retry instead of being lost.
No credentials, authorization headers, signed URLs or request bodies in diagnostic events.

= 0.1.1 =
Category-name selector and GitHub main-branch updater verification.

= 0.1.0 =
Initial catalog and promotions implementation. No live merchant API credentials
are included. Provider sandbox and end-to-end testing are required before use.

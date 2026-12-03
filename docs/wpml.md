# Languages and WPML

English is the source language. Greek (`el`) is bundled in `languages/` as PO
and compiled MO files, alongside the POT template for other languages. Choose
Greek in the WordPress user profile or site language setting, or configure the
WPML administration language. WPML String Translation can scan the plugin's
`foody-woocommerce-integration` text domain. WPML is optional, not an activation
dependency. Existing diagnostic codes, API enums, identifiers and provider data
retain their original values; labels and plugin messages are translatable.

The catalog adapter uses WPML's documented language/object-ID hooks. It queries
all content languages inside a restored context and sends original products and
variations once, including originals authored in a secondary language. Category
selections map to their original taxonomy IDs while showing translated names.
Price getters use WooCommerce's `edit` context so customer-facing conversion
filters do not change catalog prices. The merchant must still confirm that the
store's base currency, VAT and Foody contract match. Arbitrary destination-currency
conversion is not implemented.

This catalog API updates existing SKUs, price and availability; enabling WPML
does not translate names/descriptions in Foody or create its initial catalog.
Promotion display names/locales remain explicitly entered and reviewed. No
credentials, chain/vendor IDs or other operational settings are exposed as WPML
admin-text translations. Private job/log types and internal metadata are marked
non-translatable in `wpml-config.xml`.

## Maintaining translations with every feature

1. Wrap every new UI/error string with WordPress gettext and this text domain.
   Use numbered placeholders and translator comments for dynamic content, and
   `_n()` for plurals. Translate labels, never protocol values or HTML attributes.
2. Regenerate the POT with `wp i18n make-pot . languages/foody-woocommerce-integration.pot
   --domain=foody-woocommerce-integration --exclude=lib,private-docs,.local-backups,tests,tools
   --skip-js` (one command).
3. Update all Greek PO entries and compile the MO (WP-CLI `i18n make-mo` or
   a PO editor). Preserve placeholders and plural forms.
4. Run `python tools/check-translations.py`, PHP checks, and English/Greek admin
   integration checks. Packaging runs the translation check automatically.

The check detects source/POT drift, missing/fuzzy Greek entries, placeholder
mismatches and compiled MO drift. Developers must still review whether new
visible text was correctly wrapped in gettext.

## Local Docker testing

Use the isolated `tools/docker/compose.yaml` stack, project name `gn-fwi-wpml`.
It binds WordPress only to `127.0.0.1`, uses dedicated volumes and synthetic
products, and never requires credentials for a real Foody account. Provide
random database passwords, a path containing only packaged runtime files and a
private WPML ZIP directory through an ignored environment file. Do not mount
the entire repository into the public plugin directory. The CLI profile mounts
`tests/integration/` read-only. Prefix CLI commands with `wp`.

Install WordPress/WooCommerce and activate the plugin; install the licensed
WPML CMS, String Translation and WCML ZIPs from `private-docs/wpml/` into this
local environment only. Do not register a production license, enable automatic
paid translations or commit commercial ZIPs. Run `tests/integration/wpml-setup.php`
then `tests/integration/wpml.php` through `wp eval-file /integration/...`.
Run `standalone.php` with all three WPML plugins disabled to verify the optional
dependency. These fixture scripts intentionally modify only a disposable local
test database; export it before changing existing test configuration.

Verified 3 December 2026: WordPress7.0.1, PHP8.2, WooCommerce11.3.1, WPML CMS5.4.2,
String Translation5.4.0 and WCML5.9.2. The original baseline passed 26 real WPML
checks, 11 real checks with WPML disabled and 71 in-memory checks. Both admin languages, every tab,
translated categories, simple/variable products and original-language restoration
were exercised. Conversion-filter isolation was tested with real WooCommerce
getter filters; this is not a full WCML checkout/currency-switcher audit or a
Foody sandbox E2E test. No official WPML compatibility certification is claimed.

The 0.4.0 UI adds localized AJAX messages and native progress labels, with private
run/state metadata excluded from WPML translation. Run `live.php` for real SQL
progress checks, and `tests/browser/live.cjs` for browser coverage of actions,
callbacks/reports, promotion polling, downloads, errors and English/Greek UI.
The browser test requires Playwright, Chrome, local-admin credentials via
`GN_FWI_TEST_CREDENTIALS`, a private output folder via `GN_FWI_TEST_OUTPUT`, and
an installed Playwright module (or `GN_FWI_PLAYWRIGHT` module path).

On the disposable local stack only, temporarily copy `ui-mock.php` into
`wp-content/mu-plugins/gn-fwi-ui-mock.php`, then run `ui-fixture.php init` using
WP-CLI before the browser test. The mock intercepts Partner API transport with
synthetic responses and blocks other external HTTP while the fixture is active.
It is never packaged or installed on a merchant site. After the test run
`ui-fixture.php cleanup`, then remove the temporary MU plugin. Export and verify
the local database before fixture setup. Provider interoperability remains a
separate test with approved real credentials and account configuration.

References:

- [WordPress internationalization](https://developer.wordpress.org/plugins/internationalization/how-to-internationalize-your-plugin/)
- [WPML language scope](https://wpml.org/wpml-hook/wpml_switch_language/)
- [WPML element language details](https://wpml.org/wpml-hook/wpml_element_language_details/)
- [WPML object IDs](https://wpml.org/wpml-hook/wpml_object_id/)

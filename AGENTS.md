# Project instructions

## Scope

Build a reusable WordPress/WooCommerce plugin for Foody integrations across
multiple merchants. Intended markets are Cyprus and Greece; verify actual
provider availability and contracts per market. Derive endpoints, auth and
payloads from the vendor docs; record unresolved questions instead of inventing
an API. Read `docs/development.md` before scaffolding or changing distribution.

## User preferences

- Local root: `D:\GitHub Projects\foody-woocommerce-integration`.
- Use lowercase names for new folders. Existing parent is `GitHub Projects`.
- WordPress.org identity: `orionas.elite`.
- Author/display name: **George Nicolaou**. Use this name in plugin metadata,
  credits and documentation; keep `orionas.elite` as the contributor username.
- Prefer https://wppb.me/ for the plugin boilerplate. Do not claim a manually
  written scaffold was generated there.
- For builds distributed outside WordPress.org, use
  https://github.com/YahnisElsts/plugin-update-checker for GitHub updates.
- Public repository: `GeorgeWebDevCy/foody-woocommerce-integration`.

## Private input and backups

Read vendor specifications from `private-docs/foody/` locally. That folder and
`.local-backups/` are excluded from Git. Keep vendor documents, merchant exports,
real payloads, correspondence and credentials out of tracked files, GitHub
issues, build artifacts and release assets. Use synthetic data for public tests.
Do not force-add ignored files. Inspect staged changes before every push.

Before Foody API design or implementation, read
`private-docs/foody/integration-notes.md`: it indexes the received catalog/promo
PDFs, the coordination email, endpoint scope and unresolved specification
conflicts. Keep this vendor-derived reference local and ignored.

Before modifying existing files or live systems, save and verify timestamped
local backups under `.local-backups/`. Record absent paths for new files.
Make no live merchant-site changes as a side effect of repository work.

## Catalog synchronization schedule

User decision: default automatic catalog sync interval is **60 minutes**. Expose
the interval in minutes as an administrator-editable plugin setting, stored per
site with the WordPress Options API. Reschedule the existing recurring job when
the value changes, avoiding duplicate schedules. This requirement concerns
catalog synchronization, not API-token expiry or background job/webhook handling.
The interval is implemented in Settings/Catalog. Fresh installs are disabled;
enabling sync creates the recurring event, and changing the interval replaces it.

## Feature documentation — required for every change

Read `docs/features.md` before implementing/reviewing a feature, setting, admin
action, integration, scheduling behavior or safeguard. It is the authoritative
implemented-feature reference. Update affected sections, actual defaults/limits,
failure behavior, known limitations and source map in the same change. Update
contextual UI guidance when a merchant needs an explanation, and translate new
UI text into Greek. Keep public documentation free of merchant/private inputs.
Run `python tools/check-feature-docs.py --refresh` only after reviewing/updating
the reference; normal packaging checks the saved source/version hashes and fails
on drift. This guard requires review but does not prove prose completeness.
Keep README.md a rich, current GitHub landing page: overview, workflows, setup,
feature tables, examples, troubleshooting, verification and links to the full
reference. Update its affected sections with every feature; exact behavior is
authoritative in docs/features.md so summary prose remains consistent.

## Translation maintenance — required for every feature

Every new or changed user-facing string must use the plugin text domain
`foody-woocommerce-integration`. Update the POT template and the bundled Greek
(`el`) PO/MO translation with each feature or wording change; English is the
source language. Preserve placeholders, plural forms, escaping and protocol
values. Never translate API keys/enums, credentials, IDs or diagnostic codes.
Run the translation completeness check and Greek/English admin rendering checks
before packaging or releasing. Translation updates are part of completing a
feature, not optional follow-up work. Keep WPML commercial ZIPs private.

## Names and scope

User chose catalog synchronization and promotions only, with no order import.
Use PHP namespace `GN\FoodyWooCommerce`, `gn_fwi_` for WordPress hooks/options,
and `GN_FWI_` for global constants. Keep third-party namespaces unchanged.

## Implementation direction

Use WordPress/WooCommerce APIs and hooks. Keep merchant credentials, store IDs,
country/channel configuration and identifier mappings configurable per site;
never hardcode a client. Plan catalog and order/POS workflows separately.
Validate signatures/auth, idempotency, stock ownership and retries against the
actual API before enabling production traffic. Redact secrets and personal
data from logs. A future release must package from an allowlist, never ZIP the
whole working directory, because ignored local files still exist on disk.

## Shell

Follow `C:\Users\georg\.codex\RTK.md`: prefix shell commands with `rtk`; use
`rtk proxy` for unfiltered execution.

## Current state

3 December 2026: version 0.4.0 implements catalog sync, OAuth, private async jobs,
authenticated callbacks, allowlisted reports and reviewed strikethrough promos.
Initial product creation and same-item bundles remain excluded (upstream beta/WIP).
The live reference was retrieved through HTTPS and parsed locally as OpenAPI
v2.0.2; its private copy is in private-docs/foody/. Neither it nor supplied decks
may be committed. No real API credentials are configured and no sandbox end-to-end
API test is complete. User authorized installing on littletikescyprus.com with
sync disabled and testing a patch-version GitHub main-branch upgrade after backup.

Installed and activated 0.1.0 on littletikescyprus.com after a downloaded,
SHA-256-verified full database backup. Pushed 0.1.1 to main; native WordPress
plugin update downloaded the GitHub main archive and successfully upgraded
0.1.0 to 0.1.1. Fresh verification confirmed active, sync disabled, interval 60,
no catalog cron event and unchanged absent settings. Home/shop/cart/checkout
returned HTTP 200. Local deployment evidence and original live-plugin ZIP are
under `.local-backups/live-install-20261203T163704Z/`. No provider API E2E test
has been performed; credentials, market configuration and onboarding remain.

0.2.0 adds a private structured diagnostic logger (`gn_fwi_log`), admin JSON
export, 7-90 day retention (default 30), hourly bounded cleanup and scheduling
diagnostics. Only allowlisted event names, numeric context and known states are
logged: never log headers, bodies, credentials or signed report URLs. Catalog
callbacks queue bounded report retrieval; CSV summaries distinguish explicit
feedback failures, successes and unknown values. Unknown schemas/statuses,
duplicates, empty reports and mismatched row counts require review. Summaries
are not independent remote catalog verification; never equate HTTP202 with
item success. Full raw reports remain a short-lived admin-only text preview.
61 in-memory behavior checks pass; provider sandbox testing remains pending.
Before-state backups: `.local-backups/observability-20261203T190202/`.
Live upgrade 0.1.1 -> 0.2.0 through GitHub main succeeded. Verified active,
sync disabled, interval60, retention30, no catalog event, one hourly maintenance
event, private logger registration and real plugin_loaded event. Settings/logs/
jobs admin views rendered with admin templates loaded. PHP8.2.36 runtime CSV
summary and maintenance checks passed; home/shop/cart/checkout HTTP200. Saved
settings remain absent. WP-Cron is still enabled; a real server cron has not
been independently configured or verified. See upgrade-verified.json,
http-verified.json and runtime-smoke.json in the backup directory.

0.2.1: moved navigation to an independent top-level **Foody Integration** menu
(`gn-fwi`, dashicons-update, administrator manage_options capability). Existing
admin.php?page=gn-fwi&tab=... URLs and all tabs remain valid. Native GitHub live
upgrade verified 0.2.0 -> 0.2.1; top-level page registration and settings render
passed, synchronization still disabled/60 minutes and settings unchanged.
Verified local original plugin/state backup:
`.local-backups/admin-menu-20261203T191550/`.

0.2.2: added Settings, Catalog preview, Promotions, Jobs & reports and Diagnostic
logs as sidebar submenus under Foody Integration. Shared tab labels/slugs and
submenu_file highlighting preserve existing tab URLs. Native live upgrade and
all five submenu registrations, administrator capability, rendered sections and
active-submenu selections verified with WordPress admin screen helpers loaded.
Sync remains disabled/60 minutes; settings unchanged. Verified backups/evidence:
`.local-backups/admin-submenus-20261203T191918/`.

0.3.0: gettext internationalization with 203 POT entries and complete bundled
Greek el.po/el.mo (English source). Packaging runs tools/check-translations.py
to catch source/POT drift, missing Greek entries/placeholders and stale MO files.
Optional WPML adapter scopes catalog queries to all languages, restores context,
keeps original products/variations only (including secondary-language originals),
normalizes translated category selections and preserves canonical selector IDs.
Prices use WooCommerce edit-context getters to avoid display-currency filters.
WPML config excludes private job/log records and their metadata from translation;
credentials and operational settings must never be registered as admin texts.
Docker test stack: WordPress7.0.1/PHP8.2, WooCommerce11.3.1, WPML CMS5.4.2,
String Translation5.4.0, WCML5.9.2. 26 real WPML integration checks, 11 real
WordPress checks with WPML disabled and 71 adapter checks passed. Docker site:
http://localhost:8098; private credentials/config/runtime/backups under
`.local-backups/wpml-20261203T192235/`. Licensed ZIPs: private-docs/wpml/.
No WPML plugins installed on littletikescyprus.com. No provider API E2E calls.
0.3.0 was confirmed installed and loaded on littletikescyprus.com by a fresh
read-only Novamira check after the user's version question. Do not equate GitHub
main version with the site's installed version without checking it.

0.3.1: corrected plugin author/display credit to **George Nicolaou**, retaining
`orionas.elite` as the WordPress.org contributor. Updated English/Greek metadata,
POT, PO and MO; translation completeness passed. Live GitHub update verified
0.3.0 -> 0.3.1, author George Nicolaou, settings unchanged, sync disabled/60min.
Verified original live plugin/state backups: `.local-backups/author-20261203T195028/`.
Novamira v2 now requires review metadata for mutating calls; follow refreshed
tools/list instructions. A canceled approval must only be resubmitted when the
user asks; the author update was retried after that explicit instruction.

0.3.2: added detailed docs/features.md, rich GitHub README, all-tab contextual
English/Greek help and reviewed-source documentation build gate. Fixed hidden
variation-parent eligibility, retention/stale scan starvation beyond 200 records,
and normalized invalid promotion calendar dates/timezone offsets. Verified 77
behavior checks, 36 real WPML checks, 4 real WordPress maintenance checks and
221 complete Greek translation entries. Before-state backups and local test
evidence: .local-backups/feature-reference-20261203T204825/. Last verified live
version remains 0.3.1; repository publication does not imply site deployment.

0.4.0: AJAX actions and local-state live progress are implemented. Keep native
forms/downloads working, never invent provider percentages or replay uncertain
mutations. Update PHP, admin JS/CSS, English/Greek guidance and docs together.
Fresh local backup: .local-backups/ajax-progress-20261203T192102Z/.

Verified 0.4.0 locally: 31 Playwright browser checks (AJAX actions, real synthetic
callback/report processing, promotion polling, downloads, Greek, errors/resume,
and no-JS fallback), 77 behavior checks, 36 WPML checks, 7 SQL progress checks,
4 maintenance checks and 236 complete Greek translations. Local-only network
mock and owned UI fixture were removed; merchant credentials were never used.

Live 0.4.0: upgraded from 0.3.1 through the native GitHub updater after verified
local plugin/state backup. All five admin tabs and authenticated AJAX status
passed live Playwright checks; assets match the runtime release. Settings remain
unchanged, sync disabled, interval 60. Homepage HTTP 200. No live API credentials
or synthetic fixtures installed on the merchant site. Release: v0.4.0.
Evidence and restoration archive: .local-backups/ajax-progress-20261203T192102Z/.

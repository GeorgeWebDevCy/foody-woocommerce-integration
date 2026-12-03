# Foody WooCommerce Integration

![Catalog, connected.](assets/banner.png)

![Version 0.4.0](https://img.shields.io/badge/version-0.4.0-193344)
![WordPress 6.5+](https://img.shields.io/badge/WordPress-6.5%2B-21759b)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![Languages English and Greek](https://img.shields.io/badge/languages-English%20%7C%20Greek-c74f47)
![GPL 2.0 or later](https://img.shields.io/badge/license-GPL--2.0--or--later-315c45)

**Connect selected WooCommerce products to the Delivery Hero Partner API, review
promotions before sending, and follow asynchronous results from WordPress.**

Built by **George Nicolaou** for reusable merchant integrations, with Cyprus and
Greece as target markets. Each merchant's endpoint, country/channel support,
catalog mapping and commercial configuration must be confirmed with the provider.
This is an independent integration, without affiliation with or endorsement by
Foody, Delivery Hero, WooCommerce or WPML.

> **Current status:** v0.4.0 implements catalog updates, reviewed strikethrough
> promotions, private diagnostics, English/Greek UI and optional WPML handling.
> WordPress/Docker/admin/updater behavior has been tested. Provider sandbox and
> merchant end-to-end testing remain required. Fresh installs have sync disabled.

**[Complete feature reference](docs/features.md)** · **[WPML and languages](docs/wpml.md)** ·
**[Development](docs/development.md)** · **[Changelog](readme.txt)** · **[License](LICENSE.txt)**

## Explore

- [What the plugin does](#what-the-plugin-does)
- [How data moves](#how-data-moves)
- [Requirements](#requirements)
- [Install and configure](#install-and-configure)
- [WordPress dashboard](#wordpress-dashboard)
- [Settings at a glance](#settings-at-a-glance)
- [Catalog selection and pricing](#catalog-selection-and-pricing)
- [Promotions](#promotions)
- [Job states and reports](#job-states-and-reports)
- [Logging and retention](#logging-and-retention)
- [English, Greek and WPML](#english-greek-and-wpml)
- [Security and data handling](#security-and-data-handling)
- [GitHub updates](#github-updates)
- [Troubleshooting](#troubleshooting)
- [Testing and local development](#testing-and-local-development)
- [Keeping documentation and translations current](#keeping-documentation-and-translations-current)
- [Scope boundaries](#scope-boundaries)
- [Project structure and credits](#project-structure-and-credits)

## What the plugin does

| Area | Implemented capabilities |
| --- | --- |
| Catalog | Explicit SKU/category scope, descendant categories, simple products and variations, existing SKU identity, current/regular VAT-inclusive prices, availability and opt-in managed quantities/order caps |
| Scheduling | Editable interval initially **60 minutes**, full selected snapshots, paged planning, bounded batches, Action Scheduler background tasks with WP-Cron fallback |
| Authentication | Client-credentials OAuth, encrypted secret/token storage, lazy renewal before cache expiry and one 401 recovery attempt |
| Async processing | Private job ledger, configuration fingerprints, guarded submissions, throttling, bounded retries, authenticated callbacks and promotion polling |
| Results | Exact-host HTTPS report retrieval, CSV outcome summaries, bounded SKU samples, unknown/incomplete-result review states and original report text |
| Promotions | Percentage, absolute discount or final-price strikethrough campaigns; explicit vendors/SKUs, dates, activation flags, usage limits, preview and separate confirmation |
| Diagnostics | Private structured logger, safe context allowlist, JSON export, configurable retention, bounded maintenance and overdue-result checks |
| Administration | Independent menu, five submenus/tabs, contextual collapsible guidance, administrator-only forms, useful notices and scheduling diagnostics |
| Languages | English source, complete bundled Greek translation, translatable state labels, optional WPML original-product/category handling |
| Distribution | Bundled GitHub updater, artwork, allowlisted ZIP build, translation completeness and feature-documentation freshness checks |

The [full reference](docs/features.md) is authoritative for defaults, exact limits,
every admin action, failure behavior, storage and known limitations.

## How data moves

### Catalog updates

```mermaid
---
config:
  htmlLabels: false
  flowchart:
    htmlLabels: false
    padding: 24
    diagramPadding: 24
---
flowchart TD
    A["WooCommerce products"] --> B["Saved SKU and category selection"]
    B --> C["Local preview: no API request"]
    B --> D["Manual or scheduled sync"]
    D --> E["Plan batches and queue local jobs"]
    E --> F["Authenticated Partner API submission"]
    F --> G["HTTP 202 and remote job ID"]
    G --> H["Provider sends authenticated callback"]
    H --> I["Fetch and summarize result CSV"]
    I --> J["Review item results"]
```

### Promotions

```mermaid
---
config:
  htmlLabels: false
  flowchart:
    htmlLabels: false
    padding: 24
    diagramPadding: 24
---
flowchart TD
    A["Enter campaign details"] --> B["Validate and preview local draft"]
    B --> C["Administrator explicitly confirms"]
    C --> D["Queue local promotion job"]
    D --> E["Authenticated Partner API submission"]
    E --> F["HTTP 202 and remote job ID"]
    F --> G["Plugin polls promotion status"]
    G --> H["Review status and result details"]
```

These show the successful paths. Catalog results arrive by **webhook**;
promotion results are checked by **polling**. They are separate workflows.
Submission failures, retries, unknown results and overdue work are described in
[Job states and reports](#job-states-and-reports).

**Remote catalog export** is a third, on-demand workflow: request an export,
receive its authenticated callback, then read the report manually. It does not
use the automatic catalog-update outcome summary.

The private logger records selected events across these workflows; it is an
observability feature, not an extra processing step.

**HTTP 202 means the provider accepted a job. It does not mean every item was
updated.** Reports and job messages must be reviewed, especially when feedback
is unfamiliar, rows fail, coverage is incomplete or acceptance was uncertain.

## Requirements

| Requirement | Detail |
| --- | --- |
| WordPress |6.5 or later |
| PHP |8.1 or later; OpenSSL with AES-256-GCM for secrets |
| WooCommerce | Must be installed and active; declared as a WordPress plugin dependency and checked before integration startup. No explicit minimum WooCommerce version is enforced. |
| Merchant access | Confirmed Partner API credentials, chain/vendor IDs and provider configuration |
| Catalog | Products already onboarded to the provider with matching existing SKUs |
| Webhook | Reachable HTTPS WordPress REST route and matching portal authentication |
| Scheduling | Working WP-Cron; a real server cron is recommended for unattended operation |
| WPML | Optional; Greek UI also works without WPML |

One site configuration represents one chain and explicit vendor list. Every
configured vendor receives the same selected WooCommerce inventory. Independent
physical-store stock and per-vendor product rules are outside this version.

## Install and configure

### 1. Build the runtime ZIP

Clone this public repository and build from its allowlist:

```bash
git clone https://github.com/GeorgeWebDevCy/foody-woocommerce-integration.git
cd foody-woocommerce-integration
python -m pip install -r tools/requirements-dev.txt
python tools/build.py
```

The current output is `dist/foody-woocommerce-integration-0.4.0.zip`, with a
SHA256/file-count manifest beside it. Upload that ZIP through WordPress
**Plugins → Add Plugin → Upload Plugin**, then activate it with WooCommerce active.
Do not ZIP the whole workspace: private local inputs are not distribution files.

### 2. Confirm onboarding with Foody

Obtain the actual merchant API host, client ID/secret, chain/vendor IDs, supported
locale, currency/VAT contract and report-download hosts. Confirm that existing
provider SKUs match the WooCommerce products you intend to send. If using
quantities, agree the provider's sales-buffer behavior first.

### 3. Save a deliberate product scope

Open **Foody Integration → Settings**. Keep synchronization disabled while
entering connection details. Select SKUs, categories or both. Empty scope sends
nothing; it never silently means all products. Decide whether current sale
prices or regular prices should be used and whether manual promotions are needed.

### 4. Configure the webhook

The plugin shows your site's exact URL:

```text
https://your-store.example/wp-json/gn-fwi/v1/jobs
```

Configure the same secret and method in Partner Portal. HMAC-SHA256 is the default;
static Authorization is supported. Use uncompressed callbacks. Add only the exact
HTTPS report hostnames provided by Foody to the result-download allowlist.

### 5. Preview, test, then enable

Run the connection test and build a catalog preview. The connection test checks
category access for the **first configured vendor only**; it does not prove that
all products, vendors, writes, promotions or callbacks work. Agree provider E2E
testing and verify cron before enabling production synchronization. Monitor
**Jobs & reports** after the first queued run.

## WordPress dashboard

The plugin has its own **Foody Integration** menu with matching sidebar submenus
and tabs. Access requires `manage_options`.

| Section | What you can do |
| --- | --- |
| **Settings** | Configure connection, scope, price/quantity rules, interval, promotions, webhook and history retention; test authentication/vendor access |
| **Catalog preview** | Build a local preview, inspect the first 100 rows and skipped reasons, queue a sync, request a remote catalog export |
| **Promotions** | Enter a campaign, review its exact JSON payload, then explicitly confirm sending |
| **Jobs & reports** | Inspect newest 30 jobs, timestamps, state, remote IDs and report/result details; use eligible retry/read/recheck actions |
| **Diagnostic logs** | Inspect newest 100 safe events, export newest 500 as JSON, and inspect scheduled catalog/maintenance times |

Every section includes **How to use this section**, a collapsible English/Greek
guide. It explains what the buttons do and links to the full feature reference.
Opening the guide does not change settings or contact the provider.

### Live actions and progress

Admin actions run through authenticated AJAX, with an indeterminate activity
indicator while the request runs. Settings validation errors preserve your input;
uncertain network failures are never automatically replayed. Diagnostic JSON
export stays a normal browser download. Without JavaScript, ordinary POST forms
remain available.

Jobs and the latest catalog run refresh every **10 seconds** while the page is
visible. Planning shows pages scanned and batches queued, without a made-up
percentage. Once planning finishes, a native progress bar counts batches with
results or requiring attention against all queued batches. **100% settled does
not mean 100% successful**: failed, paused and review-needed batches remain visible.
Provider waiting and individual pending jobs use indeterminate indicators.

Live checks read local WordPress state only, pause after 15 minutes or three
consecutive errors, and offer a Resume button. They do not execute background
workers or contact Foody. Unsaved settings and campaign forms are not replaced
by polling. [Exact UI behavior and limits](docs/features.md#live-actions-and-progress).

## Settings at a glance

| Setting | Initial value / behavior |
| --- | --- |
| Enable synchronization |Off |
| Sync interval |60 minutes; editable 1–10080 |
| Partner API base URL |Sandbox host; replace only with the confirmed merchant host |
| Market |Cyprus; Greece is also selectable, without automatically changing the endpoint |
| Environment confirmed |Unchecked acknowledgement of provider contract/setup |
| Client ID / secret |Empty; secret encrypted and never shown back |
| Chain ID |Empty |
| Vendor IDs |Empty explicit list; no wildcard |
| Included SKUs |Empty; variable-parent SKU can select its variations |
| Included categories |Empty; selected categories include descendants |
| Price source |Current price, including sale price; regular-price mode available |
| Send managed quantities |Off until provider buffer rules are confirmed |
| Maximum units per order |Empty, so the remote order-cap field is omitted |
| Manual promotions |Off; separate from main synchronization |
| Webhook mode |HMAC-SHA256; static Authorization alternative |
| Webhook secret |Empty; encrypted |
| Allowed result-download hosts |Empty exact-host allowlist |
| History retention |30 days; editable 7–90 |

There are 19 stored settings; the client ID/secret row above groups two fields.
See the [setting-by-setting reference](docs/features.md#every-saved-setting)
for normalization, clear-secret behavior, validation and enablement requirements.

## Catalog selection and pricing

- Selection is the union of explicit SKUs and selected categories/descendants.
- Eligible published simple products and variations are sent. Variable parents
  expand into children rather than becoming their own payload rows.
- Hidden, virtual/downloadable, unpublished and missing-SKU records are excluded.
  Variations also respect the parent's publication, visibility and eligibility.
- Out-of-stock items remain eligible so an inactive status can be sent.
- Invalid, missing, zero or negative prices cannot be submitted.
- Price reads bypass customer-facing conversion filters and use store-base VAT
  calculation. No commission markup or cart coupons are added.
- Managed quantity is opt-in. It is not a remote inventory ledger and does not
  import Foody orders or reserve stock in WooCommerce.
- Each run sends the full selected snapshot in batches up to 100 rows per vendor;
  it does not calculate deltas.

Example catalog request body using synthetic data and default field selection:

```json
{
  "products": [
    { "sku": "DEMO-TOY-001", "price": 19.99, "active": true },
    { "sku": "DEMO-TOY-002", "price": 24.5, "active": false }
  ]
}
```

Opting into managed quantities can add `quantity`; configuring a positive order
cap can add `maximum_sales_quantity`. Names, descriptions, images and barcodes
are not sent by the implemented catalog-update workflow.

**Remote catalog export** asks the provider for its own current catalog through
an asynchronous export job. It does not import, replace or merge WooCommerce products.

## Promotions

Supported strikethrough discounts:

| Type | Meaning |
| --- | --- |
| `PERCENTAGE` |Percentage discount between 1 and100 |
| `ABSOLUTE` |Positive absolute discount amount |
| `FINAL_PRICE` |Positive final-price value |

Enter explicit configured vendors and existing SKUs, a display name, provider-
confirmed locale, valid timezone-bearing dates and optional positive usage limits.
Discount values support up to 3 decimal places; extra precision is rejected.
The campaign end must follow the start, and invalid calendar dates do not roll
over silently into another day.

**Preview campaign** validates and stores a per-user draft for 10 minutes without
sending it. **Confirm and queue this campaign** sends only the reviewed draft
while main sync and manual promotions are enabled. Deactivation/removal flags
are supported, but campaign identity/dates must be entered correctly for an
existing provider campaign. No automatic WooCommerce coupon mirroring or bundle
promotion generation is implemented.

## Job states and reports

| State | How to interpret it |
| --- | --- |
| Pending / Retry scheduled |Local work is waiting for submission or another permitted attempt. |
| Paused |The worker found a required toggle off. Re-enabling does not automatically resume every paused job. |
| Accepted |The provider queued the request. Await results. |
| Report ready |An authenticated completion callback supplied a result reference. |
| Report reviewed |A recognized report was summarized with matching row count and no failed/unknown classification. Final remote values are not independently reconciled. |
| Item errors / Needs review |Check failed/unknown items, report coverage, errors or overdue work. |
| Completed / Duplicate |Promotion endpoint returned a terminal status; inspect its result details. |
| Failed |Submission/provider/configuration failure; inspect the message and available actions. |

The worker uses configuration/selection fingerprints and bounded retries. A
transport failure can leave remote acceptance unknown; manually resending may
create a duplicate provider job. Per-item failures are not automatically resent.

Catalog reports are fetched only from configured allowed HTTPS hosts, with no
redirects and bounded response/CSV size. The parser recognizes explicit feedback
wording, separates successful/failed/unknown counts and keeps at most 100 error/
unknown SKU samples. Empty, duplicate or incomplete coverage needs review.
Unknown formats can be read as original escaped text. Accepted jobs and
summarized reports do not replace provider E2E verification.

See [job behavior](docs/features.md#background-jobs-and-retries),
[webhook authentication](docs/features.md#webhooks) and
[report limits](docs/features.md#reports) for exact statuses, timing and limits.

## Logging and retention

The plugin has an independent **private database logger**, not a growing disk
log file. It records allowlisted events for plugin loading, settings saves, job
creation/transitions, API status, token renewal, unmatched authenticated callbacks
and report counts.

Example safe event structure:

```json
{
  "time": "2026-12-03T12:00:00+00:00",
  "event": "api_response",
  "context": { "http_status": 202 }
}
```

Diagnostic events deliberately exclude credentials, headers, request/response
bodies, SKUs and signed download URLs. Job records and original reports are
separate and can contain product data. Review exported information before sharing.

Retention defaults to 30 days and is configurable 7–90. Hourly cleanup runs in
bounded batches, preserves active work and targets the newest 5,000 events. ID
cursors advance beyond retained rows so old active jobs cannot starve later
cleanup/stale candidates. These are bounded maintenance passes, not a hard
concurrent-write cap or exact-time deletion guarantee.

## English, Greek and WPML

**English** is the source language; **Greek (`el`)** is bundled as editable PO
and compiled MO files. Choose Greek in the WordPress user profile or site language,
or use the WPML administration language. WPML String Translation can scan the
plugin text domain. WPML is optional, including for Greek UI.

With WPML active, the catalog adapter:

- Queries all content languages within a temporary context and restores it.
- Exports original products/variations once, including originals authored in a
  secondary language.
- Resolves translated category selections to their original taxonomy identity.
- Keeps canonical selector IDs while displaying available translated names.
- Leaves credentials, vendor IDs, API enum values and operational records intact.

Private jobs/logs are marked non-translatable. The integration does not translate
Foody catalog text, choose campaign locales or implement destination-currency
conversion. See [WPML documentation](docs/wpml.md) for setup and test boundaries.

## Security and data handling

| Control | Behavior |
| --- | --- |
| Admin access |`manage_options` capability; nonce-protected POST actions |
| Secrets |AES-256-GCM derived from WordPress auth salt; blank preserves, explicit clear removes |
| Tokens |Encrypted transient cache; renewed on demand with expiry margin |
| API destinations |Confirmed HTTPS Partner API hostname pattern, fixed versioned paths, WordPress safe HTTP transport |
| Report downloads |Exact-host HTTPS allowlist, no redirects or attached API Bearer token |
| Webhooks |Raw-body HMAC-SHA256 or exact static Authorization; body/encoding validation |
| Jobs |Private storage, environment/selection checks, guarded workers and bounded retries |
| Output |Escaped admin values and original report text; JSON diagnostic export |
| Privacy |No customer order data sent by this integration |

Database access plus WordPress salts can decrypt secrets; this is not protection
against full server compromise. Changing salts requires re-entering secrets.
Webhook deduplication is job/state-based, without a timestamp replay window.
See [the exact safeguards and limits](docs/features.md#validation-and-operational-limits).

## GitHub updates

The bundled [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker)
tracks this repository's `main` branch, prefers a matching versioned release ZIP
when supplied, and supports a branch-source fallback. No GitHub token is embedded.
Generated icon/banner artwork is exposed through update metadata.

Pushing a version to GitHub does not prove a site installed it. WordPress update
settings determine installation behavior; verify the installed version after
each deployment. The editable catalog interval does not control update checks.

Deactivation unschedules plugin-owned catalog/planner/worker/report/poll/
maintenance hooks and clears the current token cache while preserving merchant
settings and history. No uninstall data-purge routine is included.

## Troubleshooting

| Symptom | What to check |
| --- | --- |
| Cannot enable sync |Environment confirmation, valid host, credentials, chain/vendors, explicit product scope and webhook secret. Saving alone does not test credentials. |
| Empty preview |Saved scope, SKU spelling/case, category membership, publication/visibility, virtual/downloadable flags, parent eligibility and valid prices. |
| Preview appears shorter than expected |Only100 rows display. The scan is bounded to 100 pages/10,000 parents, with variable-product expansion caveats. |
| Connection test passes, products fail |The test checks only the first vendor's category access, not all SKUs/vendors or write permissions. Review item results and provider mapping. |
| Job remains accepted |Webhook reachability, matching mode/secret/vendor, allowed result host, provider queue and scheduling. A valid early callback may need provider retry. |
| Needs review / item errors |Read the original report, inspect failed/unknown samples and compare report coverage. Do not equate 202 with completion. |
| Report cannot be fetched |Exact HTTPS hostname allowlist, expired URL, redirects, provider status or size/schema limits. |
| Paused job after enabling again |Retry only eligible retained submissions or create a fresh sync; re-enabling does not resume every old task. |
| Work does not run on time |WP-Cron/server cron, Action Scheduler availability and overdue timestamps. A scheduled future time is not proof of execution. |
| Secrets stopped working after migration |WordPress auth salts may have changed; re-enter encrypted secrets. |
| Greek UI stays English |User/site/WPML admin locale, bundled `el` language files and custom overrides. API/diagnostic codes intentionally remain unchanged. |
| Stock differs between stores |All configured vendors share one selected WooCommerce inventory; independent physical-store stock is not implemented. |

## Testing and local development

```bash
php tests/run.php
python -m pip install -r tools/requirements-dev.txt
python tools/check-translations.py
python tools/check-feature-docs.py
python tools/build.py
```

Public behavior tests use explicit in-memory WordPress adapters; they do not
replace a real WordPress/provider test. PHP lint and Docker integration checks
are used alongside them. The Docker compose stack binds WordPress to localhost,
uses dedicated volumes and mounts packaged runtime files instead of the full
private workspace.

| Verification area | Evidence |
| --- | --- |
| Behavior checks |Configuration, encryption, URL guards, schedules, scope/payloads, OAuth 401/429 paths, callbacks, report outcomes/retries, retention, WPML adapter and regression cases |
| Real WordPress + WPML |English/Greek rendering of every tab/help section, original/translated products and variations, categories, language restoration and stable API enum values |
| Real maintenance |Bounded scanning, progress beyond 200 retained rows, stale-result detection and active-work preservation |
| Optional dependency |English/Greek administration and scoped catalog behavior with WPML disabled |
| Distribution |Translation/doc gates, allowlisted ZIP/checksum, PHP lint and actual GitHub installation/update checks |
| Provider interoperability |Sandbox and merchant E2E verification still pending; no claim of provider production certification |

See [Docker/WPML instructions](docs/wpml.md). Commercial plugin ZIPs and license
details remain private and are never included in public tests or packages.

## Keeping documentation and translations current

Every feature change includes:

1. Updated behavior/defaults/limits in [docs/features.md](docs/features.md).
2. Updated affected README sections, changelog and contextual UI guidance.
3. Updated POT, Greek PO and compiled MO for new/changed UI text.
4. Relevant behavior/integration checks.
5. Explicit reference review and `python tools/check-feature-docs.py --refresh`.

Normal packaging **checks** recorded documentation hashes; it never refreshes
them automatically. Translation checks reject missing/fuzzy Greek entries,
placeholder mismatches and stale compiled MO data. These gates require review
and consistency, while human review still determines documentation quality.

## Scope boundaries

This version does not implement order/POS import, order acceptance/fulfillment,
Foody-driven WooCommerce stock decrement/reservations, initial product creation,
barcode-driven updates, bundle promotions, automatic coupons, delta-only sync,
per-vendor inventory rules, a remote campaign editor, exact remote SKU/value
reconciliation, emailed failure alerts, full lifetime-history pagination,
network-wide multisite management or uninstall erasure.

Country/channel availability, provider credentials and end-to-end onboarding
remain merchant-specific. [The complete reference](docs/features.md) distinguishes
implemented safeguards from these operational boundaries.

## Project structure and credits

```text
foody-woocommerce-integration.php   Bootstrap, metadata and updater
includes/                         First-party runtime modules
languages/                        POT and bundled Greek PO/MO
assets/                           Generated icon and banner
lib/plugin-update-checker/        Bundled updater and upstream license
wpml-config.xml                   Operational translation exclusions
docs/                             Feature reference and focused workflows
tests/                            Behavior and local integration tests
tools/                            Build, consistency checks and Docker
private-docs/                     Ignored vendor inputs / commercial ZIPs
.local-backups/                   Ignored local backup and test evidence
dist/                             Ignored allowlisted build artifacts
```

- **Author:** George Nicolaou — [WordPress.org profile](https://profiles.wordpress.org/orionas.elite/).
- **WordPress.org contributor username:** `orionas.elite`.
- **Namespace / prefix:** `GN\FoodyWooCommerce`, `gn_fwi_`, `GN_FWI_`.
- **Foundation:** adapted official WordPress Plugin Boilerplate hook loader;
  [generator preference and provenance](docs/development.md#boilerplate).
- **Updater:** bundled Plugin Update Checker v6.0; upstream MIT license retained.
- **Plugin license:** [GPL-2.0-or-later](LICENSE.txt).
- **Artwork:** original generated plugin icon/banner; [artwork notes](docs/artwork.md).

Store confidential Foody API/PDF/Postman inputs in `private-docs/foody/` and
licensed WPML ZIPs in `private-docs/wpml/`. Those folders and `.local-backups/`
are ignored and excluded from source archives; create them locally after a
fresh clone. Keep real credentials, merchant exports and correspondence out of
commits, GitHub issues and distribution artifacts. Use synthetic data when
describing a reproducible issue.

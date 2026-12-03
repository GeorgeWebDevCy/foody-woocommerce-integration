# Foody WooCommerce Integration: complete feature reference

**Documented version: 0.4.0. Reviewed: 3 December 2026. Author: George Nicolaou.**

This reference describes the implemented plugin, its defaults, limits and failure
behavior. It is not a promise that a merchant account or market supports every
provider capability. Source coverage is the main plugin file, all first-party
`includes/*.php`, `wpml-config.xml`, packaging/translation tools and the bundled
updater's configured integration. Unused features inside vendor libraries are
not plugin features. Provider documents, merchant settings and credentials stay
outside this public reference.

## Contents

1. [Purpose and dependencies](#purpose-and-dependencies)
2. [Administration and guidance](#administration-and-guidance)
3. [Every saved setting](#every-saved-setting)
4. [Every administrator action](#every-administrator-action)
5. [Catalog selection and payloads](#catalog-selection-and-payloads)
6. [Planning and scheduling](#planning-and-scheduling)
7. [Authentication and HTTP transport](#authentication-and-http-transport)
8. [Background jobs and retries](#background-jobs-and-retries)
9. [Webhooks](#webhooks)
10. [Reports](#reports)
11. [Promotions](#promotions)
12. [Diagnostics and retention](#diagnostics-and-retention)
13. [Languages and WPML](#languages-and-wpml)
14. [Updates and distribution](#updates-and-distribution)
15. [Storage and lifecycle](#storage-and-lifecycle)
16. [Validation and operational limits](#validation-and-operational-limits)
17. [Maintenance and source map](#maintenance-and-source-map)

## Purpose and dependencies

- Updates **existing** provider catalog products using WooCommerce SKU, price,
  availability and optional quantities/order caps. It does not create an initial
  Foody catalog, translate provider product copy or invent missing identifiers.
- Sends explicitly reviewed strikethrough promotions, with vendor/SKU scope,
  dates, discount type/value, activation flags and optional usage limits.
- Handles asynchronous submissions, callbacks, report retrieval, diagnostic
  events, retries and administrator review.
- Intended merchant markets are Cyprus and Greece. The market dropdown is a
  label; it does not select an endpoint, convert currency or prove API support.
- Declares WordPress **6.5+**, PHP **8.1+**, and `Requires Plugins: woocommerce`.
  The normal WordPress dependency mechanism requires active WooCommerce. The
  runtime integration starts only if `class_exists('WooCommerce')`; the GitHub
  updater and text-domain registration are initialized separately.
- No minimum WooCommerce version is enforced by plugin code. OpenSSL with
  AES-256-GCM support is necessary to save/use secrets. Missing encryption
  support causes secret storage/decryption to fail rather than storing plaintext.
- Declares WooCommerce HPOS compatibility when its feature utility is present;
  the plugin does not read or write customer order storage.
- WPML is optional. Action Scheduler is used when available; WP-Cron is the
  fallback for single background tasks. Recurring catalog and maintenance
  schedules use WP-Cron.
- No customer-facing shop, desktop/mobile menu, cart, checkout, payment,
  shipping or stock-editing UI is added by this plugin.

## Administration and guidance

The independent **Foody Integration** top-level menu uses the sync Dashicon and
menu position56. Access requires `manage_options`, rather than merely the
WooCommerce shop-manager role. The same capability protects page rendering,
form actions, report access and JSON export.

| Sidebar submenu / tab | URL relative to wp-admin | What it contains |
| --- | --- | --- |
| Settings | `admin.php?page=gn-fwi` or `&tab=settings` | Connection, product scope, price/quantity rules, webhook, promotions toggle, retention, connection test |
| Catalog preview | `admin.php?page=gn-fwi&tab=catalog` | Read-only preview, manual sync request, remote catalog export request |
| Promotions | `admin.php?page=gn-fwi&tab=promotions` | Campaign form, exact JSON review and separate confirmation |
| Jobs & reports | `admin.php?page=gn-fwi&tab=jobs` | Latest30 jobs, timestamps, state, remote ID, messages, results/summaries and eligible actions |
| Diagnostic logs | `admin.php?page=gn-fwi&tab=logs` | Latest100 structured events, latest500 export and scheduling diagnostics |

Sidebar selection follows the active tab. The Plugins screen also gets a
Settings link. The page header shows plugin title, author credit and runtime
version. Notices are per-user, stored for120 seconds and consumed on display.
Across all tabs a warning links to jobs if any of the latest30 jobs is `failed`,
`item_errors` or `needs_review`.

Each tab has a keyboard-operable native **How to use this section** disclosure,
closed initially. It explains the relevant workflow and consequences of actions,
with a link to this public GitHub reference. Opening help performs no write or
API call; following the reference link opens GitHub in a separate tab.

### Live actions and progress

`assets/admin.js` and `assets/admin.css` load only on this plugin's admin pages
for users with `manage_options`. Native forms are progressively enhanced through
`wp_ajax_gn_fwi_action`, reusing the normal nonce/capability-checked handler.
JSON export remains a native POST download. Every other admin action shows an
indeterminate native progress indicator, disables submit buttons during the
request and replaces only the plugin wrapper on a confirmed successful response.
The resulting tab URL and native sidebar highlight follow that response.
Validation errors return HTTP 400 JSON and preserve form inputs. A failed or
unparseable network response instructs the administrator to inspect results
before trying again: mutations are never automatically retried. There is no
server-wide idempotency key for simultaneous requests from separate browsers.
Ordinary POST/redirect forms remain usable when JavaScript is unavailable.

`wp_ajax_gn_fwi_status` is logged-in-only, requires `manage_options` and a separate
`gn_fwi_live` nonce, returns local progress/recent-jobs HTML and sends no-cache
headers. It does not drive workers or make provider API calls. The client polls
at 10-second intervals (first check after one second), with no overlapping polls,
and skips requests while the page is hidden or a form action runs. It pauses
after 15 minutes or three consecutive failures; a Resume button restarts checks.
Returning to a visible tab requests an immediate check, subject to that pause.
Requests already in flight are not canceled when the tab becomes hidden.
Action requests have a 60-second browser deadline; status requests have 25 seconds.
Aborting a browser request does not undo server work. Status responses started
before an action are discarded so they cannot overwrite its newer result.

Polling replaces only the latest-run progress panel and the jobs section when
present. Settings, promotion drafts and preview forms are not replaced by polls.
The jobs section is left intact while focus is inside it, so a keyboard user
can operate its buttons; changes appear after focus leaves and a later check.
Action completion focuses the response notice or heading. Activity messages use
a polite live region, and progress elements have localized accessible labels.
The latest-run panel and job table are not continuously announced as live regions.
The diagnostic log table and top attention count are not automatically refreshed.

The latest catalog run uses local `gn_fwi_catalog_run` counters and grouped SQL
counts over private job metadata `_gn_fwi_run` and `_gn_fwi_state`:

- During planning: indeterminate progress plus scanned parent-page count, queued
  batch count and invalid-price skips. Total eligible products is not known yet.
- After planning: settled batches / all queued batches. Settled states are
  `report_reviewed`, `item_errors`, `needs_review`, `failed`, `paused`.
  Attention counts include every settled state except `report_reviewed`.
  **Settled is an operational state, not item-level success.**
- `accepted` and `report_ready` counts explicitly describe waiting for provider
  results or report processing, whose percentage is unknown. Other queued states
  remain unsettled. Each pending/retry/accepted/report-ready job has its own
  indeterminate indicator, including promotion and export jobs.
- Zero batches shows no eligible batches. Missing metadata in old jobs or partial
  history retention suppresses the numeric bar rather than inventing a total.
  Only new jobs receive run/state tracking; no historical migration is performed.
- Counts cover the entire latest run, while the jobs table still shows only 30
  recent records. They do not cover every historical run or per-product outcome.

A planning run can remain visibly pending if cron is stopped or configuration
changes. Polling does not repair it, advance it, or bypass the existing workers'
configuration checks. Background activity is independent of browser visibility.

## Every saved setting

All19 settings live in the per-site `gn_fwi_settings` option. Fresh defaults are
read in memory; viewing the page does not create a merchant-settings record.
Saving validates the submitted values, preserves supported existing values where
specified below, and stores the option without autoloading.

| Key / UI control | Default | Exact behavior and validation |
| --- | --- | --- |
| `enabled` / Enable synchronization | `false` | Stops ordinary catalog planning/submission, promotion submission/polling and automatic report processing when off. It does not stop local maintenance, GitHub update checks, connection testing, previewing, manually reading reports or authenticated webhook receipt. |
| `interval` / Sync interval (minutes) | `60` | Integer1–10080 inclusive. Saving replaces the recurring catalog event. This interval does not control token expiry, retries, callbacks or promotion polling. |
| `base_url` / Partner API base URL | `https://sandbox.partner.deliveryhero.io` | Trimmed and trailing slash removed on save. HTTPS, exactly one lowercase hostname label before `.partner.deliveryhero.io`; no user/password, query, fragment, explicit port or non-root path. Confirm the actual merchant endpoint with Foody. |
| `market` / Market | `CY` | `CY` or `GR`; an unrecognized input falls back to `CY`. Label only. |
| `market_confirmed` / Environment confirmed | `false` | Administrator acknowledgement of host, API access, currency and tax-inclusive price contract. Required to enable sync and to run the connection test. It is not automatic verification. |
| `client_id` / Client ID | empty | Sanitized text, stored unencrypted. Required when enabling. |
| `client_secret` / Client secret | empty | Authenticated encrypted storage. Blank input keeps the saved secret. Clear saved secret explicitly removes it; a new nonempty input encrypts/replaces it. A clear checkbox takes precedence over a new value. Never rendered back into the password field. |
| `chain_id` / Chain ID | empty | Sanitized text. One chain per installation; URL encoded in request paths. Required when enabling. |
| `vendors` / Vendor IDs | empty list | Explicit IDs consisting of ASCII letters, digits, underscore or hyphen. No `*`. One per line; commas also split values. All configured vendors receive the same selected WooCommerce inventory. Required when enabling. |
| `skus` / Included SKUs | empty list | Existing case-sensitive SKU strings, not WooCommerce numeric IDs. One per line or comma-separated; trimmed, sanitized, de-duplicated. A variable parent SKU selects its eligible variations. Combined with categories using OR. |
| `categories` / Included categories | empty list | Existing `product_cat` term IDs selected by name; positive integer normalization and term-existence checks. Includes descendant categories. WPML normalizes translated selections to originals. Empty SKUs **and** categories mean no products, and prevent enabling sync. |
| `price_mode` / Price source | `current` | `current` includes a WooCommerce sale price; `regular` uses the regular price. Other input falls back to current. No commission markup, currency conversion or cart-coupon application is added. |
| `send_quantity` / Send managed quantities | `false` | Opt-in only. Sends floored nonnegative stock quantity when stock is managed and a quantity is available. Foody's sales-buffer interpretation must be confirmed. |
| `max_quantity` / Maximum units per order | empty | Empty omits `maximum_sales_quantity`. Otherwise a digit-only positive integer; zero and negative/decimal values rejected. This is a per-order purchase cap, not remote inventory. |
| `promotions_enabled` / Enable manual promotions | `false` | Separate permission for queued/manual campaign sending. Main synchronization must also be enabled to send. Does not mirror WooCommerce coupons or schedule automatic promotions. |
| `webhook_mode` / Webhook mode | `hmac` | `hmac` uses SHA256 HMAC; `static` uses an exact Authorization value. Other input falls back to HMAC. Must match Partner Portal. |
| `webhook_secret` / Webhook secret | empty | Same encrypted blank-preserve/explicit-clear behavior as the client secret. A usable secret is required to enable sync. |
| `download_hosts` / Allowed result-download hosts | empty list | Exact lowercase DNS-style hostnames supplied by Foody, without URLs, paths or wildcard. HTTPS host matching is enforced at retrieval. Empty is allowed when saving/enabling, but automatic reports cannot be downloaded without an allowed host. |
| `retention_days` / History retention (days) | `30` | Integer7–90 inclusive. Used by hourly bounded cleanup of private event/job history; not a hard deadline or guaranteed immediate deletion. |

List normalization trims/sanitizes values, removes empty/duplicate strings and
splits scalar lists on comma or newline. Configure identifiers that do not
depend on those delimiters. Enabling additionally requires confirmation, chain,
client ID, decryptable client secret, at least one vendor, explicit product scope
and decryptable webhook secret. API credentials are not tested by saving alone.

## Every administrator action

All actions are POSTs to `admin-post.php` using `action=gn_fwi_action`, a
`gn_fwi_action` nonce and the administrator capability. They redirect to the
relevant tab with a notice, except JSON export, which directly returns a file.

| Operation / button | Behavior |
| --- | --- |
| `save` / Save settings | Validate and persist all settings, invalidate the old token cache when an existing option changes, reschedule catalog sync and record `settings_saved`. Explicitly reschedules on first option creation too. |
| `test` / Test authentication and vendor access | Can run while sync is off after confirmation, secret, chain and vendors are configured. Obtains/caches a token and GETs **the first vendor's categories only**. Success does not verify every vendor, SKU, write permission, webhook or promotion. |
| `preview` / Build preview | Reads saved product scope and builds local rows without provider product mutations. Stores preview per administrator for300 seconds. |
| `sync` / Queue catalog sync now | Starts catalog planning if enabled and not already recently planning; subsequent jobs send asynchronously. Opens Jobs & reports. |
| `export` / Request remote catalog export | Requires enabled sync; queues one provider export job for each configured vendor. No WooCommerce product import or overwrite occurs. |
| `promotion_preview` / Preview campaign | Validates campaign and stores exact payload, environment fingerprint and unique draft nonce for600 seconds per administrator. Does not send the campaign. |
| `promotion_send` / Confirm and queue this campaign | Requires sync and promotions enabled, an unexpired matching-environment draft and matching draft nonce. Consumes the preview and queues one campaign job. |
| `retry` / Retry submission | Available for `failed`/`paused` jobs with a retained nonempty payload and matching environment. Resets submission attempts to0 and queues work. Catalog selection mismatch is still rejected by the worker. Export jobs have null payload and are not eligible. |
| `report` / Read item report | Requires a report URL and matching environment. Fetches via the exact-host HTTPS allowlist, stores raw text per administrator for300 seconds and displays an escaped readonly textarea. Does not require enabled sync or resend products. |
| `report_process` / Recheck report | Calls the report processor for eligible `catalog` jobs in `report_ready`/`needs_review`, with matching environment, enabled sync and a report URL. May queue a download retry. No product resubmission. An ineligible job is a no-op; the notice alone does not prove a fetch occurred. |
| `log_export` / Export diagnostic events (JSON) | Downloads `foody-diagnostic-events.json` containing plugin version, generation UTC time and newest up to500 safe events. Uses JSON content type, no-cache and nosniff headers. Not an export of all job payloads or lifetime log history. |

## Catalog selection and payloads

Published simple and variable parent IDs are read in ascending ID pages of100.
A variable parent expands into children; the parent itself is not a payload row.
Eligible payload records are published simple products or variations with a
nonempty SKU, visible catalog status and neither virtual nor downloadable flag.
Variable children must also have an eligible published, visible, non-virtual,
non-downloadable original parent. Hidden variable parents therefore exclude
their variations. WPML translated copies are excluded as described below.

A product is selected by its own SKU, its variable parent's SKU, or an assigned
category/ancestor matching the configured category list. Variations use parent
categories. This is OR selection, with no separate exclusions or per-vendor
product mappings. Eligible out-of-stock products remain selected so their
deactivation can be sent. Other product types, missing SKUs and excluded records
are silently omitted. Selected products with invalid prices produce preview
errors; live planning increments its skipped-price count.

| Outgoing catalog field | Derivation |
| --- | --- |
| `sku` | Existing WooCommerce SKU, unchanged as a string. Catalog updates use SKU, not barcode. |
| `price` | Positive numeric current/regular price read in WooCommerce `edit` context, passed to `wc_get_price_including_tax(qty=1, price=raw)`, rounded to3 decimal places and encoded as a number. Missing/zero/negative/non-numeric raw prices fail. |
| `active` | Exactly whether the record's WooCommerce stock status equals `instock`; no backorder allowance is inferred. |
| `quantity` | Only if opted in and the product manages stock. Reads the stock-managing product/parent ID, floors the available quantity and clamps at0. Omitted if no manager quantity is available. |
| `maximum_sales_quantity` | Configured positive order cap; omitted when blank. |

No names, descriptions, images, categories, tax breakdowns, barcodes, shipping,
commission markup or customer data are sent in catalog-update payloads. Taxes
follow WooCommerce's configured calculation. The store base currency and Foody
currency agreement must match; there is no remote-currency setting or conversion.
Quantity is an input to provider buffer rules, not a persisted Foody inventory
ledger. Store stock is never decremented by this plugin for Foody orders.

Preview scans at most100 pages/10,000 parent IDs and stops after a page that
brings selected rows to at least10,000. A variable page can expand into more
rows, so this is not a strict10,000-variation cap. The interface displays only
the first100 stored rows with product name and payload/error. Live planning has
no equivalent total-parent limit and sends every selected snapshot, not deltas.

## Planning and scheduling

- Recurring `gn_fwi_catalog_sync` uses schedule `gn_fwi_interval`, initially3600
  seconds. Enabling/saving schedules the first event about60 seconds later.
  Rescheduling clears the old event. Normal initialization restores a missing
  catalog event when sync is enabled.
- `Catalog::start` requires enabled sync, takes a60-second planning lock and
  declines a run whose planning marker was updated within the last1800 seconds.
  Creates a UUID run with page/queued/skipped counters and environment fingerprint;
  queues page1 after2 seconds. This is a planning guard, not a remote-completion
  barrier: a new run may start while earlier provider jobs are still accepted.
- Each planning page holds a180-second lock. Lock contention requeues after15
  seconds. Matching run ID, page, environment and enabled state are checked.
- Per page, outgoing rows are chunked into at most100 products per request for
  **each** configured vendor. Each job is initially scheduled after3 seconds.
  Another page is queued after10 seconds if the page contained100 parent IDs.
- `gn_fwi_maintenance` uses the hourly schedule even with sync disabled; first
  event about300 seconds after initialization if absent.
- Background single tasks use Action Scheduler group `foody-integration` where
  present, deduplicating matching pending hook+arguments. Otherwise matching
  WP-Cron single events are deduplicated. In-progress work can schedule a retry.
- A real server cron is recommended; the plugin neither provisions it nor sets
  `DISABLE_WP_CRON`. Event timestamps do not prove execution. Normal WordPress
  traffic and external hosting configuration determine execution reliability.

| Hook | Arguments / scheduling role |
| --- | --- |
| `gn_fwi_catalog_sync` | No arguments; recurring start of selected catalog planning. |
| `gn_fwi_plan_catalog` | Run UUID and page number; single background planning page. |
| `gn_fwi_work_job` | Local job ID; submission worker and submission retries. |
| `gn_fwi_poll_job` | Local job ID; promotion-status polling. |
| `gn_fwi_fetch_report` | Local job ID; catalog report fetch/summary and retrieval retries. |
| `gn_fwi_maintenance` | No arguments; hourly retention, log cap and stale-result scans. |

## Authentication and HTTP transport

| Outgoing operation | Method / path |
| --- | --- |
| OAuth token | `POST /v2/oauth/token` |
| Product updates | `PUT /v2/chains/{chain}/vendors/{vendor}/catalog` |
| Vendor access test | `GET /v2/chains/{chain}/vendors/{vendor}/categories` |
| Remote catalog export | `POST /v2/chains/{chain}/vendors/{vendor}/catalog/export` |
| Promotion submission | `PUT /v2/chains/{chain}/promotion` |
| Promotion status | `GET /v2/chains/{chain}/promotion/jobs/{job_id}` |

Path identifiers are URL encoded. The generic transport can issue other `/v2/`
requests internally, but no paginated remote-product browser/reconciliation UI
is implemented. Report downloads use the supplied allowed HTTPS URL separately.

OAuth sends URL-encoded `grant_type=client_credentials`, client ID and decrypted
secret, without a Bearer header. Other API requests use JSON and Bearer auth.
Token responses require a nonempty string access token, exact `Bearer` type and
expiry at least120 seconds. Encrypted token TTL is `min(7200, expires_in)-90`
seconds. Renewal happens lazily on the next request, not by a two-hour timer.
A60-second OAuth lock limits overlapping renewals. A401 clears the token and
retries authentication/request once; repeated401 is returned as an error.

All API calls, including token requests, share a local30-request/60-second
fixed-window quota per site, protected by a10-second reservation lock. Its
scope is this installation, not all other merchant software. Quota exhaustion
returns a delay until the next window; lock contention delays3 seconds.

Requests use WordPress safe HTTP transport, a25-second timeout, no redirects,
2MiB response-read limit, JSON Accept header and `Foody-WooCommerce/<version>`
user agent. API URL must pass the configured-host validator; paths must start
`/v2/` without `://`. Successful responses must decode to an array. There is no
general schema validator for every200 response. Transport failure reports that
remote acceptance is unknown and supplies a60-second retry delay. Errors use
generic local text/status, never remote error bodies.

429 and5xx support integer or HTTP-date `Retry-After`, default60 seconds, clamped
to5–86400 seconds. Other HTTP failures are not automatically retryable through
this response mechanism. Report download retries are described separately.

## Background jobs and retries

Each `catalog`, `export` or `promotion` job is a private database record. It
contains method/path, original payload until acceptance, vendor/run identity,
attempt counters, remote ID, timestamps, local messages and later report/result
information. No dedicated Jobs screen pagination or lifetime-history export is
implemented; the current UI shows the newest30.

Environment fingerprint covers host, chain, client ID and ordered vendor list.
Catalog selection fingerprint covers SKUs, categories, price mode, quantity
toggle and order cap. A worker rejects mismatched environment or, for catalog
jobs, selection rules. These are configuration guards, not a live re-read of
every product's stock/price immediately before submission. A queued snapshot
can therefore be older than a later WooCommerce edit.

A120-second per-job lock protects submission/report/webhook work. Submission
also takes a90-second API-worker lock; contention requeues after15 seconds.
Disabled synchronization pauses a submission; disabled manual promotions pauses
a promotion submission. A job already outside pending/retry is not resubmitted.

Retryable submission failures increment attempts; attempts below5 can retry
after `max(provider_delay, 15 * 2^attempts)` seconds. Otherwise the job fails.
An accepted request must return HTTP202 and a job ID; the remote ID is saved,
payload cleared and state set to accepted. Uncertain transport retries may
create more than one remote job; there is no provider idempotency key.

| Stored state | Meaning |
| --- | --- |
| `pending` | Created or manually reset for submission. |
| `retry` | Retryable submission failure waiting for another attempt. |
| `paused` | Worker found main sync or required promotion toggle off. Re-enabling alone does not automatically resume paused records. |
| `failed` | Nonretryable/exhausted submission, changed configuration, invalid acceptance, provider failure or terminal promotion failure. Inspect message/payload availability. |
| `accepted` | Provider queued the request; item success is unproven. |
| `report_ready` | Authenticated COMPLETED callback recorded; catalog report is eligible for processing. Export reports remain available for manual reading. |
| `report_reviewed` | Recognized catalog report had matching nonzero row count and no failed/unknown classifications. Not an independent remote-value reconciliation. |
| `item_errors` | At least one explicitly failed report row. |
| `needs_review` | Unknown/incomplete/empty report, report-processing failure, exhausted promotion polling or overdue result. |
| `completed` | Promotion status endpoint reported COMPLETED; inspect returned item details. |
| `duplicate` | Promotion status endpoint reported DUPLICATE; inspect result. |

Promotion polling starts60 seconds after acceptance, then every120 seconds up
to30 polls. It checks matching environment and enabled sync. Recognized terminal
statuses are COMPLETED, FAILED and DUPLICATE; returned `result` is stored for
display. Exhaustion becomes needs_review. Turning off only manual promotions
does not cancel polling of an already accepted promotion.

## Webhooks

Inbound route: **POST `/wp-json/gn-fwi/v1/jobs`**. WordPress login is not
required; the callback itself authenticates the raw request using the secret.
It remains available while synchronization is disabled.

- Body above1,048,576 bytes:413. Content-Encoding other than absent/`identity`:
  415; compressed callbacks are not decompressed and accepted.
- HMAC mode: `X-DH-Signature` must be exactly64 lowercase hexadecimal characters
  equal, via constant-time comparison, to SHA256 HMAC of raw body with the secret.
- Static mode: `Authorization` must exactly equal the saved secret; the plugin
  does not add or remove a `Bearer ` prefix.
- Invalid authentication:401. Body must decode to an array with a nonempty
  string `job_id` at most200 bytes; otherwise400.
- Finds up to10 local records by sanitized remote ID, then checks exact remote
  ID and environment. `platform_vendor_id` or fallback `vendor_id` must match
  the recorded vendor exactly; mismatch400. Busy job lock returns503.
- Accepts status `COMPLETED` or `FAILED` from `status`, falling back to
  `job_status`; other statuses400. Saves sanitized `download_url` when a string.
  COMPLETED becomes report_ready and queues catalog report retrieval after5
  seconds; FAILED becomes failed. Export report text is not auto-summarized.
- Duplicates for completed/report_ready/report_reviewed/item_errors return200
  without overwriting those results. Other state transitions can be revisited
  by another valid callback.
- Unknown remote ID for a configured vendor returns503 and records
  webhook_unmatched, allowing a callback arriving before local ID persistence
  to be retried by the provider. Unrelated unmatched vendors are acknowledged
  with200 and `matched=false`, without storing arbitrary payloads.

Authentication has no timestamp/nonce replay window. Deduplication is by local
job/state, not cryptographic replay prevention. The route does not implement
order callbacks or a generic product-creation job-status endpoint.

## Reports

Report retrieval requires an HTTPS URL whose hostname matches the configured
allowlist, with no embedded credentials or explicit port. WordPress safe HTTP
checks apply; redirects are disabled, timeout25 seconds and response limit2MiB.
No API Bearer token is attached to report downloads. Body reaching2,097,152
bytes is rejected so a truncated limit-sized report is not treated as complete.
Network failures retry after60 seconds;429/5xx after120 seconds. Other download
statuses or host/schema/size failures require review.

Automatic processing applies only to catalog jobs in report_ready/needs_review,
matching environment, enabled sync and a saved report URL. Lock contention
requeues after30 seconds. Retryable report failures get at most5 automatic
attempts, using `max(retry_delay, 60 * report_attempts)`; then needs_review.
Manual Recheck can request another eligible pass; it does not reset counters.

CSV processing:

1. Strips an initial UTF-8 BOM; uses comma-separated CSV with double-quote
   enclosure and no backslash escape convention.
2. Trims/lowercases column names. Requires unique column names and `sku` and
   `feedback`; extra distinct columns are allowed. Export CSV without feedback
   is not mistaken for an update-result report.
3. Skips blank CSV lines, accepts up to20,000 data rows, and requires every row
   to match header width. This is not a full strict CSV grammar/schema validator.
4. Trims/lowercases feedback. Exact `product creation|assignment|update failed`
   classifies failed; corresponding exact `... successful` classifies successful.
   All other wording is unknown. A duplicate/empty SKU is unknown, even when its
   feedback claims success.
5. Stores rows/successful/failed/unknown/expected counts and up to100 failed or
   unknown samples: sanitized SKU truncated to100 bytes plus classification.
   Arbitrary free-form provider details are excluded from this summary.
6. Empty rows, unknown outcomes, missing/zero expected count or row-count mismatch
   require review. Any failed row yields item_errors, otherwise needs_review or
   report_reviewed. A report_ready callback alone never means every item passed.

Expected coverage compares **counts**, not the exact submitted SKU set or final
remote values. A successful-looking report can therefore still require manual
reconciliation. Samples are a bounded subset, not a complete failed-SKU export.
Failed product rows are never automatically resubmitted. Raw reports remain
available as short-lived escaped text, not a downloadable formula-capable CSV.

## Promotions

Only `STRIKETHROUGH` campaigns are implemented, with outgoing reason
`COMPETITIVENESS`. Same-item bundles and automatic sale/coupon mirroring are
not available. Fields are entered manually; no campaign library or remote
promotion list/reconciliation screen is implemented.

| Form field | Validation / outgoing behavior |
| --- | --- |
| Vendors | Nonempty explicit subset of configured vendor IDs; no wildcard. |
| SKUs |1–20000 nonempty normalized SKU strings, no barcode mapping or remote existence lookup. |
| Display name | Required sanitized text under the single supplied locale key. |
| Locale | Required `xx_XX` pattern, lowercase2-letter language and uppercase2-letter region. Merchant must confirm provider locale support; WPML/admin language does not choose it. |
| Start/end | Exact whole-second RFC3339-shaped text with `T` and `Z` or numeric offset; valid calendar/time round-trip and timezone offset hours00–23/minutes00–59. End must be after start. No mandatory future-start check. |
| Discount type | `PERCENTAGE`, `ABSOLUTE`, `FINAL_PRICE`; translated labels preserve these values. |
| Discount value | Positive decimal with up to3 fractional digits. Percentage additionally1–100. Extra precision is rejected, not silently truncated. |
| Per-order/global limits | Optional digit-only positive integers; empty omits the corresponding `limits.order_limit` / `limits.global_limit`. |
| Campaign active | Checked initially; false sends campaign `active=false`. |
| Items active | Checked initially; false sends discount-item `active=false` for the supplied SKUs. |

The payload has one discount entry containing the SKU list, subtype, numeric
discount and item flag; dates are serialized with timezone. There is no durable
local campaign ID editor: editing/deactivating an existing campaign requires the
appropriate same identity/dates entered manually. Overlap precedence and remote
Portal edits must be checked with Foody; local state is not a remote live view.

## Diagnostics and retention

The independent private logger uses database records, not disk log files.
Each event stores UTC ISO timestamp, allowlisted event name and filtered context.
Unknown event names are discarded. Numeric context is clamped to nonnegative
integers; string context accepts known state/type values only.

| Event | Trigger |
| --- | --- |
| `plugin_loaded` | First normal initialization for a changed plugin version marker. |
| `settings_saved` | Successful administrator save; includes retention days. |
| `job_created` | Private job created; job ID/type/pending state. |
| `job_state` | Stored job state or submission-attempt count changes; previous/new state, job ID/type, attempts. |
| `api_response` | API HTTP response received, including auth responses; status only. |
| `api_transport` | API network/transport failure; no raw transport body. |
| `oauth_renewed` | Valid replacement token cached; never includes token. |
| `webhook_unmatched` | Valid unmatched callback for a configured vendor. |
| `report_summary` | Catalog feedback summary produced; counts and job ID only. |

Allowed numeric context keys: `job_id`, `http_status`, `attempts`, `rows`,
`failed`, `unknown`, `successful`, `retention_days`. Allowed string keys:
`state`, `previous`, `type`. Credentials, headers, payloads, response bodies,
SKUs, signed URLs and arbitrary caller context are never copied to diagnostic
events. This does not mean separate job records/raw reports contain no product
data. Failed log insertion is not escalated into an API failure.

The logs screen shows100 events; export up to500 newest events. It reports
page-load WP-Cron enabled/disabled, next catalog/maintenance event UTC time and
whether that time is over10 minutes overdue. It does not prove a real server
cron exists or provide a full cron debugger. No emailed alerts or automatic
support submissions are sent; warnings appear inside the plugin admin UI.

Hourly maintenance, protected by a120-second lock:

- Scans up to200 age-eligible records per owned type using a persistent ID
  cursor. It advances past protected rows, resetting after the end so later
  records are not starved by retained active jobs.
- Deletes expired event records. For jobs it preserves pending, retry, accepted
  and report_ready; other jobs are deleted only if both creation and last update
  are older than retention. Deletion is permanent, not WordPress Trash.
- Independently deletes up to200 events beyond the newest5,000. This is a
  bounded cleanup target, not a transactional hard cap on concurrent writes.
- Scans up to200 jobs per pass, with a separate cursor, for accepted/report_ready
  jobs whose last update is over21,600 seconds old; marks needs_review. Large
  histories may take several hourly passes to reach a record, so this is not
  an exact six-hour alarm.

Retention is not an unlimited audit archive. Cleanup intentionally leaves
protected work intact and does not purge other plugins' records or database
logs, nor clear customer/order/product tables.

## Languages and WPML

English source and complete bundled Greek (`el`) PO/MO translation use text
domain `foody-woocommerce-integration` and `/languages`. Text-domain loading is
registered at `init` priority0. User/site language or WPML administration language
controls translated labels. POT is supplied for further translations.

UI labels, menus, notices, local errors, contextual guidance and known state
labels are translatable. Static historic job messages can be looked up in the
current locale; arbitrary provider text or already formatted dynamic messages
are not automatically translated by a language service. Stored state/event/API
codes, credentials and identifiers remain unchanged. No translation API keys or
paid automatic translations are used.

WPML detection checks the `wpml_current_language` filter. Without it, the adapter
is a no-op. With it, catalog planning/preview temporarily switch to all languages
and restore the previous context even after exceptions. Product/variation language
details and object-ID hooks resolve originals, including originals authored in
a secondary language. Taxonomies use term-taxonomy IDs for language lookup and
term IDs for selection; the selector keeps canonical IDs with available translated
names. Private job/log types and internal metadata are explicitly non-translatable
in `wpml-config.xml`; operational settings are not registered as admin texts.

This is tested optional integration, not official WPML certification. See
[WPML setup/testing](wpml.md) for exact versions and boundaries. Foody product
names/descriptions, promotion locales, remote currencies and independent
physical-store stock are not automatically inferred from WPML.

## Updates and distribution

- Author **George Nicolaou**; WordPress.org contributor **orionas.elite**.
  PHP namespace `GN\FoodyWooCommerce`, global constants `GN_FWI_VERSION` /
  `GN_FWI_FILE`, loader class `GN_Foody_WooCommerce_Loader`.
- Adapted official WordPress Plugin Boilerplate hook loader registers plugin
  actions/filters. GPL-2.0-or-later license and upstream notices are retained.
- Bundled Plugin Update Checker v6.0 with its own MIT license checks the public
  `GeorgeWebDevCy/foody-woocommerce-integration` GitHub repository on `main`.
  Its native checker scheduling/admin controls follow the bundled library and
  WordPress; catalog interval does not determine update-check cadence.
- Prefers a matching release asset named
  `foody-woocommerce-integration-<numeric-version>.zip` when available. Falls
  back to GitHub branch-source distribution. The manual allowlisted build and
  branch archive are different packaging paths; private ignored inputs are
  never committed, and archive exclusions are defined in `.gitattributes`.
- No GitHub token ships in the public plugin. Updater requests do not receive
  merchant API credentials. Standard HTTP metadata is visible to GitHub.
- Metadata supplies generated banner/icon PNGs from plugin `assets/`. There is
  no automatic image generation or external-artwork fetch during catalog sync.
- `tools/build.py` runs translation and feature-documentation checks, then creates
  `dist/foody-woocommerce-integration-<version>.zip` and a SHA256/file-count manifest.
  Runtime allowlist: main PHP, readme.txt, LICENSE.txt, wpml-config.xml, includes,
  lib, assets and languages. Tests/tools/docs/private files/backups are excluded.
- Deployed version must be checked separately from GitHub main version; pushing
  code alone does not prove WordPress installed it. Automatic installation is
  governed by WordPress/user updater settings, not enabled by this plugin itself.

## Storage and lifecycle

| Storage | Purpose |
| --- | --- |
| `gn_fwi_settings` | Per-site settings; only the two secret values are encrypted. |
| `gn_fwi_catalog_run` | Current run UUID, planning flag, page, queued/skipped counters, timestamp and environment hash. |
| `gn_fwi_http_quota` | Current local quota window start/count. |
| `gn_fwi_loaded_version` | Version marker for one plugin_loaded event after a version change. |
| `gn_fwi_lock_<md5>` | Expiry+unique token for logical locks; atomic add_option reservation and conditional owner-token deletion prevent stale owners releasing another lock. |
| `gn_fwi_scan_retention_gn_fwi_log`, `gn_fwi_scan_retention_gn_fwi_job`, `gn_fwi_scan_stale_gn_fwi_job` | Bounded maintenance cursors. |
| `gn_fwi_token_<md5>` transient | Encrypted cached access token; cache key depends on host/client ID/encrypted secret. |
| `gn_fwi_notice_<user>` transient | Notice,120-second TTL, removed on display. |
| `gn_fwi_preview_<user>` transient | Catalog preview rows,300-second TTL. |
| `gn_fwi_promo_<user>` transient | Reviewed campaign payload/environment/draft nonce,600-second TTL, consumed on confirm. |
| `gn_fwi_report_<user>` transient | Raw report text,300-second TTL; escaped administrator display. |
| Private post type `gn_fwi_job` | Job titles/records, `_gn_fwi` payload/state, `_gn_fwi_remote_id` lookup, `_gn_fwi_run` and `_gn_fwi_state` progress indexes. |
| Private post type `gn_fwi_log` | Event titles and `_gn_fwi_log` metadata. |
| `external_updates-foody-woocommerce-integration` / update-plugin transients | Bundled updater state and WordPress update metadata. |

Secrets/token encryption uses AES-256-GCM, a random12-byte IV,16-byte tag and
SHA256-derived key from `wp_salt('auth')`. The IV/tag/ciphertext bundle is base64
encoded. Tampered/undecipherable values return empty. Site salts plus database
access can decrypt; this is not protection against full server compromise.
Changing salts requires re-entering secrets. Job payloads and report product
data are not encrypted with this secret-storage mechanism.

Private post types have no normal WordPress post-type UI, REST exposure, rewrite
rules or native export capability. The plugin's own administrator views/JSON
export provide the explicitly described access.

Deactivation clears recurring/single WP-Cron hooks for catalog, planner, worker,
promotion poll, report fetch and maintenance, unschedules the same Action Scheduler
group hooks and deletes the current token transient. It preserves settings,
history, counters and preview/draft/report transients until natural expiry/cleanup.
There is no uninstall.php/data-erasure routine. Reactivation restores missing
enabled recurring schedules, not every old single/paused task. Back up files and
the relevant database state before updates/removal or resetting merchant settings.

## Validation and operational limits

Implemented checks include capability/nonce enforcement, URL/host restrictions,
secret encryption/authentication, bounded HTTP/report input, explicit product
scope, environment/selection fingerprints, rate throttling, lock ownership,
retry bounds, conservative report classifications and escaped admin output.

These do not replace provider E2E testing. No Foody credentials or actual
provider sandbox/write verification are included. Before enabling for a merchant:
confirm endpoint/chain/vendors, SKU matching, scope, currency/VAT, locales,
sales buffer, allowed report hosts and webhook delivery; then agree E2E testing
with Foody and verify cron. Connection-test success alone is insufficient.

Not implemented: order/POS import or acceptance/fulfillment/cancellation, Foody
stock reservation/decrement, initial product creation, barcode-driven updates,
bundle promotions, automatic coupons, delta-only sync, per-vendor product/stock
rules, exact remote SKU/value reconciliation, email alerts, cryptographic replay
timestamps, full historical job/log pagination, a campaign dashboard, an uninstall
purge, central multi-client management or explicit network-wide multisite setup.
Individual site configuration is the supported model; network behavior is not
claimed tested. No automatic cleanup of non-plugin site media/cache/logs occurs.

Validation evidence: adapter behavior checks, real Docker WordPress/WooCommerce
with and without WPML, both admin languages, translation completeness/compiled-MO
checks, PHP lint and actual GitHub installation/update checks. These establish
the tested local/admin/update behavior, not provider production interoperability.

## Maintenance and source map

Every feature/change must update this reference, contextual UI guidance where
useful, readme/changelog and translations together. `tools/check-feature-docs.py`
compares version and reviewed source hashes against `docs/features-sources.json`.
After reviewing and updating this document, explicitly run its `--refresh`
command. Normal packaging checks freshness without refreshing it. A hash check
requires review after source changes; it cannot judge prose completeness.

| Source | Feature responsibility |
| --- | --- |
| [Main plugin](../foody-woocommerce-integration.php) | Metadata, dependency/runtime gate, translations, HPOS declaration, updater/artwork |
| [Admin](../includes/class-admin.php) | Every menu/tab/form/action, notices, preview/report display, export |
| [Help](../includes/class-help.php) | Contextual steps and reference link for all five tabs |
| [Settings/Lock](../includes/class-settings.php) | All19 defaults/validation, encryption, safe host rule and atomic locks |
| [Catalog](../includes/class-catalog.php) | Selection, price/stock mapping, preview, recurring schedule, paged planning |
| [API](../includes/class-api.php) | Paths, OAuth, token cache, quota, bounded transport/report retrieval |
| [Live UI](../includes/class-live.php) | AJAX registration, authenticated status, grouped run counts and progress HTML |
| [Admin JavaScript](../assets/admin.js) | Form enhancement, activity, live refresh, failure handling and focus |
| [Admin styles](../assets/admin.css) | Scoped native progress and panel presentation |
| [Jobs](../includes/class-jobs.php) | Ledger, fingerprints, queueing, submission retry, promotion polling, callback |
| [Reports](../includes/class-reports.php) | CSV summary, coverage/classification, retrieval retry |
| [Logger](../includes/class-logger.php) | Event/context allowlists, queries/export support, cursor-based maintenance |
| [Multilingual](../includes/class-multilingual.php) | Optional WPML context, original identity and category options |
| [I18n](../includes/class-i18n.php) | Human state labels and static stored-message lookup |
| [Plugin](../includes/class-plugin.php) | Hook registration, recurring-event repair and deactivation |
| [Loader](../includes/class-loader.php) | Adapted boilerplate action/filter registration |
| [WPML config](../wpml-config.xml) | Operational post/meta translation exclusions |
| [Packaging](../tools/build.py) | Build checks, runtime allowlist, ZIP/checksum manifest |
| [Translation check](../tools/check-translations.py) | Source/POT/Greek PO/MO consistency and placeholders |
| [Documentation check](../tools/check-feature-docs.py) | Reviewed feature-reference version/source freshness |

See [development notes](development.md), [WPML workflow](wpml.md) and
[artwork notes](artwork.md) for focused maintenance instructions. Tests are
under `tests/`; Docker scaffolding is under `tools/docker/`. Private provider
inputs/commercial ZIPs, local backups and deployment evidence remain ignored.

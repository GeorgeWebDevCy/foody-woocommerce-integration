# Development starting point

## Boilerplate

User normally uses https://wppb.me/. This implementation adapts the official
WordPress Plugin Boilerplate source and hook-loader convention, rather than
claiming a ZIP was generated through the web form. Upstream clone resolves to
DevinVinson/WordPress-Plugin-Boilerplate, commit
65a87940e99eb29395e4adbae9eab269fb2f37c1. The loader was renamed for this plugin;
unused sample assets were not imported. GPL license is retained in LICENSE.txt.

Suggested generator values:

| Field | Value |
| --- | --- |
| Plugin Name | Foody WooCommerce Integration |
| Slug | foody-woocommerce-integration |
| Plugin URL | https://github.com/GeorgeWebDevCy/foody-woocommerce-integration |
| Author Name | George Nicolaou |
| Author URL | https://profiles.wordpress.org/orionas.elite/ |

Author email has not been specified. Do not infer it from a client's contact
details. Record the generator version/source when importing a scaffold.
Keep folder names lowercase, including `admin`, `includes`, `public`,
`languages`, `tests` and `docs` if used.

## API discovery

Read catalog and POS/order specs in `private-docs/foody/`. Identify versions,
markets, sandbox/production endpoints, auth, webhook verification, product/store
identifiers, price/tax rules, stock semantics, rate limits and order lifecycle.
Keep client-specific onboarding separate from public, reusable functionality.
Support for Greece is an objective, not confirmed API compatibility.

## GitHub updates

Use the maintained Plugin Update Checker API matching the version actually
installed. Its upstream documentation currently shows the v6 namespace,
`YahnisElsts\PluginUpdateChecker\v6\PucFactory`, with a GitHub repository URL.
Initialize during normal plugin loading, not only admin requests, so management
tools can discover updates.

Prefer packaged, versioned GitHub release assets for production distribution.
Configure the updater's `enableReleaseAssets()` filename filter for the plugin
ZIP and match the installed plugin folder/slug. Include the updater dependency
and its license in the release build. Do not embed GitHub access tokens in a
public plugin. Public repository access does not require shipping such a token.

Plugin Update Checker v6.0 (commit bb71d4eaf1e83b645d5ae368eb4f2f6986752b5d)
is bundled under lib/plugin-update-checker with its MIT license. It tracks main
and prefers a matching versioned release ZIP if supplied; branch-source fallback
supports the requested main-branch bump test. Runtime artwork is exposed in its
plugin metadata. readme.txt credits contributor orionas.elite.

References:

- https://wppb.me/
- https://github.com/YahnisElsts/plugin-update-checker#github-integration

## Release boundary

Build ZIPs from an explicit file allowlist. `.gitignore` and Git archive
exclusions do not protect arbitrary filesystem ZIP commands. Ship only plugin
runtime files and intended public documentation/licenses. Exclude private-docs,
local backups, secrets, merchant catalogs and operational payloads.

## Verification

`php tests/run.php` runs deterministic behavior checks using an explicitly
limited in-memory WordPress adapter. It covers configuration, encryption, URL
guards, schedule changes, payload selection, OAuth/401/429 paths, job acceptance,
callback auth/idempotency and promotion validation. These are not a complete
WordPress test environment or a provider sandbox test. Installation/upgrade
must also be verified on WordPress. Lint all first-party PHP before packaging.

No credentials: no merchant API calls. Do not enable catalog sync on a client
site just to test plugin installation or the GitHub updater.

On 3 December 2026, live WordPress installation of 0.1.0 and a native plugin
upgrade to 0.1.1 were verified on littletikescyprus.com. The updater detected the
version bump on main and WordPress installed the GitHub branch archive into
the correct plugin directory. Fresh verification found the plugin active,
synchronization disabled, the default 60-minute interval, no catalog cron event
and no saved merchant settings. Home, shop, cart and checkout returned HTTP 200.
Full database and original plugin backups were downloaded and hash-verified
locally before changes. This verifies installation and GitHub updating; provider
authentication, catalog updates and promotions still require sandbox E2E testing.

## Diagnostics and feedback (0.2.0)

`Logger` stores private structured event records, with an explicit event/context
allowlist so credentials, headers, bodies and signed URLs cannot accidentally
enter diagnostics. The administrator-only Diagnostic logs tab displays the
latest 100 records and exports the latest 500 as JSON. Default retention is 30
days (configurable 7-90). Hourly cleanup removes up to 200 expired records of
each owned type and 200 diagnostic records beyond the newest 5,000. The cap is
a cleanup target, not a transactional hard limit. Queued/active jobs are kept.
The latest 200 jobs are inspected for missing results after six hours; promotion
poll exhaustion also produces an explicit needs-review state. Scheduling
diagnostics do not claim that a real server cron has been configured.

`Reports` fetches catalog feedback through the existing exact-host HTTPS
allowlist. It rejects reports reaching 2 MiB, more than 20,000 rows, unexpected
columns and malformed row lengths. Exact feedback phrases are classified;
unknown feedback and duplicate/missing SKUs require review. Row count is
compared with the submitted batch count. At most 100 error/unknown SKU samples
are retained without free-form provider details. A summarized report does not
prove that every intended remote value was applied: E2E verification and SKU
mapping confirmation remain required. No product mutations occur during report
processing, and per-item errors are never automatically resubmitted.

Authenticated callbacks arriving before a matching local job ID now return503
for configured vendors, allowing the provider's documented retries rather than
silently discarding an early result. Manual report retrieval remains available
for export CSVs and unrecognized feedback formats. No order integration or
automatic WooCommerce coupon/promotion mirroring was added.

Live verification on 3 December 2026: native GitHub upgrade 0.1.1 -> 0.2.0
succeeded. Private log registration and the plugin-loaded event, settings/logs/
jobs admin rendering, report and maintenance hooks, a single maintenance event,
and the live PHP8.2 CSV parser were verified. Home/shop/cart/checkout returned
HTTP200. Sync remained disabled, interval60, retention30 and no catalog event;
existing merchant settings were not changed. All61 local adapter behavior checks
and first-party PHP lint passed. No provider API E2E calls were made.

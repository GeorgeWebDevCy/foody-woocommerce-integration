# Foody WooCommerce Integration

A reusable WordPress/WooCommerce integration for merchants in Cyprus
and Greece. Independent project; no affiliation with or endorsement by Foody
is implied. Country/platform support must be verified against the supplied API
specifications before implementation.

**Status:** catalog and promotions implementation (0.3.1). Integration
with an actual provider sandbox is still required; no live API credentials are
included. Orders and initial product creation are outside this version's scope.

![Catalog, connected.](assets/banner.png)

## Features

- Administrator-configurable sync interval, initially **60 minutes**.
- Explicit catalog scope using existing SKUs or category IDs, including variations.
- Current/regular tax-inclusive prices; stock quantity sending is opt-in.
- OAuth token renewal, encrypted stored secrets, throttled background jobs and retries.
- Authenticated result webhooks, job tracking, and allowlisted item-report retrieval.
- Reviewed strikethrough promotions, with selected vendors, dates and usage limits.
- Private diagnostic events and JSON export, with configurable history retention.
- Automatic bounded CSV report summaries, failure notices and overdue-result checks.
- GitHub updates through bundled Plugin Update Checker v6.0, tracking `main`.
- English source and bundled Greek translation, with optional WPML integration.

Sync is **disabled** on a fresh install. Setup is under the independent **Foody Integration** admin menu. A merchant account, confirmed endpoint/market, chain/vendor IDs,
matching catalog SKUs and portal webhook configuration are required. The selected
WooCommerce inventory is shared across the configured vendor IDs; separate
physical-store inventory management is not implemented.

Diagnostic events deliberately exclude credentials, headers, payloads, response bodies
and signed URLs. The default 30-day history retention can be changed to 7-90 days;
hourly bounded cleanup also targets 5,000 diagnostic events. Active jobs are retained.
The logger uses private database records rather than creating disk log files.
CSV summaries recognize explicit feedback wording only. Unknown columns/statuses,
duplicate SKUs, empty reports and mismatched row counts require review; a report
summary does not independently verify the final remote catalog. Reports larger than
2 MiB or 20,000 rows must be reviewed outside automatic processing. Error samples
store up to 100 SKUs and classifications, without the provider's free-form details.

Run checks: `php tests/run.php`. Build an allowlisted plugin ZIP:
`python tools/build.py`. See [development notes](docs/development.md).

Translation maintenance is required for every feature: update the POT and Greek
PO/MO together, then run `python tools/check-translations.py`. Install the tooling
dependency with `python -m pip install -r tools/requirements-dev.txt`.
See [WPML setup and testing](docs/wpml.md). The plugin works without WPML;
Greek also works through WordPress's user/site language settings.

## Local workspace

`D:\GitHub Projects\foody-woocommerce-integration`

Store Foody's supplied API specifications, PDFs, Postman collections and private
examples in **`private-docs/foody/`**. This directory already exists locally and
is ignored in Git and source archives. It will not appear in a fresh clone;
create it locally when needed. Keep credentials outside the repository in a
local secret store or environment, rather than in public files or examples.

The original client site's catalogs and correspondence stay in that client's
project; this repository contains reusable plugin work only.

## Author and distribution

- Author: **George Nicolaou**.
- WordPress.org username/contributor: **orionas.elite**.
- Author profile: https://profiles.wordpress.org/orionas.elite/
- GitHub: https://github.com/GeorgeWebDevCy/foody-woocommerce-integration
- Preferred foundation: [WordPress Plugin Boilerplate generator](https://wppb.me/).
- Preferred updater for GitHub-distributed builds:
  [YahnisElsts/plugin-update-checker](https://github.com/YahnisElsts/plugin-update-checker).

See [development notes](docs/development.md) for the agreed starting approach.
No confidential vendor documents, credentials or merchant records belong in
commits or GitHub issues. Installation and updater-test status is recorded in
the local project notes; no production API synchronization is assumed.

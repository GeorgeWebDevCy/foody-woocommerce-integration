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
| Author Name | orionas.elite |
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

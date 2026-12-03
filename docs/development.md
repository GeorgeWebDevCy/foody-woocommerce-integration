# Development starting point

## Boilerplate

User normally uses https://wppb.me/. Use that foundation when implementation
starts; the current repository is preparation, not a generated plugin.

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

No updater has been installed or wired yet. Select and pin the dependency
version when building; verify first install and upgrade on a test WordPress
site before publishing production releases. Include a standard `readme.txt`
with contributor `orionas.elite` when scaffolding the plugin.

References:

- https://wppb.me/
- https://github.com/YahnisElsts/plugin-update-checker#github-integration

## Release boundary

Build ZIPs from an explicit file allowlist. `.gitignore` and Git archive
exclusions do not protect arbitrary filesystem ZIP commands. Ship only plugin
runtime files and intended public documentation/licenses. Exclude private-docs,
local backups, secrets, merchant catalogs and operational payloads.

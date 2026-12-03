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

Before modifying existing files or live systems, save and verify timestamped
local backups under `.local-backups/`. Record absent paths for new files.
Make no live merchant-site changes as a side effect of repository work.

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

3 December 2026: public repository foundation only. Vendor API documents are
awaiting placement in the ignored local folder. No plugin scaffold, dependency
installation, release or production integration has been created yet.

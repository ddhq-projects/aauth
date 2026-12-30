# AAuth 0.3.0 — WordPress authentication core

WordPress users remain the source of truth. Core owns social providers, account linking, standard WP-cookie login, Magic Link storage/configuration, shared Config/Audit/RateLimiter and extension contracts.

JWT is implemented in the separate [AAuth JWT addon](../aauth-jwt/README.md). Core does not issue/validate JWT, manage signing keys or create JWT/refresh session tables. Disabling/removing the JWT addon leaves WordPress cookie login and social linking available.

## Extension boundaries

`AAuth\Auth\Server` / `Servers` is a generic interface for an optional auth-server addon: readiness, completion of a successful social login and authentication of an API request. Core social `delivery=token` requires a ready server; absent server gives 503 before handoff consumption. Ordinary `delivery=wp_cookie` does not require an addon. JWT transport, CORS and validation stay in the JWT plugin.

Social providers extend `AAuth\Social\CoreApi`, provider registry and schema hooks. See [social-login spec](docs/specs/social-login.md) for provider contracts, settings, link/unlink and UI.

Magic Link is opt-in. Its generic store and CLI remain core; HTTP token verification is supplied by the server addon. See [magic-link spec](docs/specs/magic-link.md).

## Configuration and settings

Priority: wp-config constant → environment/.env → `aauth_settings` → schema default. Core registers only its own settings. Addons register schema keys and extend form groups through `aauth/settings/groups`; saving a form preserves other groups. Settings → AAuth owns core modes, connections and Magic Link; server settings and key rotation belong to the addon.

Core `Database/Installer` owns social identities/flows, audit and Magic Link tables. It runs idempotently under normal and MU loading. JWT tables/migration version belong to `aauth-jwt`.

## Development

Requires WordPress 6.4+, PHP 8.2+, OpenSSL and Composer. This is a standalone plugin checkout: commands run from its root, and the local WordPress consumer (for example the WPCraft MU loader or `wp-env` from `aauth-meta`) supplies a WP-CLI runner when one is needed.

```sh
composer install
composer test
composer lint
```

Core tests cover core responsibilities. JWT unit/integration suites, their fixtures and runners are in `../aauth-jwt` with that plugin's own dependencies. No JWT test suite or integration script is maintained here.

For catalogue work, `bin/i18n.sh core` extracts core-only strings into `tmp/aauth-core.pot` without touching the published `languages/` catalog. The full catalogue that also includes JWT-owned `aauth` strings is released from the aauth-meta root with `bin/i18n.sh`.

## Release

Releases are triggered by pushing a `vX.Y.Z` (or `vX.Y.Z-prerelease`) tag that is reachable from `main`.

1. Set `Version:` and `AAUTH_VERSION` in `aauth.php` to the release version and commit the change.
2. Create and push the tag: `git tag vX.Y.Z && git push origin vX.Y.Z`.
3. `.github/workflows/release.yml` validates the tag and version, runs quality checks on PHP 8.2/8.4, builds `dist/aauth-<version>.zip` with `bin/build-release.sh`, verifies it with `bin/verify-release.sh`, smoke-installs it in a clean WordPress, then creates or updates the GitHub Release with the ZIP and `.sha256`. Re-running the pipeline for the same tag replaces only those two assets and keeps the existing release.

Local build and verification from a clean Git checkout:

```sh
./bin/build-release.sh
./bin/verify-release.sh dist/aauth-0.3.0.zip 0.3.0
./bin/test-release.sh
```

The build requires Composer and writes artifacts to the Git-ignored `dist/`. `bin/smoke-release.sh dist/aauth-0.3.0.zip 0.3.0` performs the clean-WordPress activation check locally when a MySQL database, WP-CLI and network access are available (see environment variables at the top of the script). Release behavior is documented in [docs/specs/release-pipeline.md](docs/specs/release-pipeline.md).

## Documentation

- [Social login](docs/specs/social-login.md)
- [Magic Link](docs/specs/magic-link.md)
- [i18n catalogs and locale behavior](docs/specs/i18n.md)
- [Release pipeline](docs/specs/release-pipeline.md)
- [JWT addon REST contract](../aauth-jwt/docs/specs/rest-api.md)
- [JWT addon session model](../aauth-jwt/docs/specs/jwt.md)
- [Change log](LOG.md)

## Localization

User-facing strings use the `aauth` text domain with English source strings and
bundled `ru_RU` / `zh_CN` catalogs in `languages/`. See
[i18n spec](docs/specs/i18n.md) for the workflow and exceptions.

# AAuth — WordPress authentication core

WordPress users remain the source of truth. Core owns social providers, account linking, standard WP-cookie login, Magic Link storage/configuration, shared Config/Audit/RateLimiter and extension contracts.

Core does not issue or validate JWT, manage signing keys or create JWT/refresh session tables; those belong to an optional auth-server addon (see [Addons](#addons)). Disabling or removing the addon leaves WordPress cookie login and social linking available.

## Extension boundaries

`AAuth\Auth\Server` / `Servers` is a generic interface for an optional auth-server addon: readiness, completion of a successful social login and authentication of an API request. Core social `delivery=token` requires a ready server; absent server gives 503 before handoff consumption. Ordinary `delivery=wp_cookie` does not require an addon. JWT transport, CORS and validation stay in the JWT plugin.

Social providers extend `AAuth\Social\CoreApi`, provider registry and schema hooks. See [social-login spec](docs/specs/social-login.md) for provider contracts, settings, link/unlink and UI.

Magic Link is opt-in. Its generic store and CLI remain core; HTTP token verification is supplied by the server addon. See [magic-link spec](docs/specs/magic-link.md).

## PHP entry point

The global `aauth(): AAuth\Plugin` function returns the shared core plugin
instance, the same object as `AAuth\Plugin::instance()`. Services are accessed
through typed methods; repeated calls return the same service objects:

```php
add_action('init', static function (): void {
    if (! function_exists('aauth')) {
        return;
    }

    $enabled = aauth()->config()->get('AAUTH_MAGIC_LINK_ENABLED');
    $providers = aauth()->providers()->publicList();
});
```

Available accessors are `config()`, `audit()`, `magicLinks()`, `completion()`,
`identities()`, `flows()` and `providers()`. They expose the existing core
services; JWT services belong to the separate auth-server addon. Provider
addons continue to use `AAuth\Social\CoreApi` and the registration hooks
described in the [social-login spec](docs/specs/social-login.md).

Call the helper on `init` or on `plugins_loaded` after priority 10, once core
has booted. The helper is defined when `aauth.php` is loaded. Calling it before
the scheduled boot initializes core immediately, including hook registration,
settings migration and database upgrade checks. Integrations that can run
without AAuth should check `function_exists('aauth')` inside their callback.

## Configuration and settings

Priority: wp-config constant → environment/.env → `aauth_settings` → schema default. Core registers only its own settings. Addons register schema keys and extend form groups through `aauth/settings/groups`; saving a form preserves other groups. Settings → AAuth owns core modes, connections and Magic Link; server settings and key rotation belong to the addon.

Core `Database/Installer` owns social identities/flows, audit and Magic Link tables. It runs idempotently under normal and MU loading. Auth-server addon tables and migration versions belong to the addon.

## Development

Requires WordPress 6.4+, PHP 8.2+, OpenSSL and Composer. This is a standalone plugin checkout: commands run from its root, and the local WordPress consumer (for example the WPCraft MU loader or `wp-env` from `aauth-meta`) supplies a WP-CLI runner when one is needed.

```sh
composer install
composer test
composer lint
```

Core tests cover core responsibilities. Addon unit/integration suites, their fixtures and runners live with each addon and its own dependencies. No addon test suite or integration script is maintained here.

For catalogue work, `bin/i18n.sh core` extracts core-only strings into `tmp/aauth-core.pot` without touching the published `languages/` catalog. The full catalogue that also includes JWT-owned `aauth` strings is released from the aauth-meta root with `bin/i18n.sh`.

## Release

Releases are triggered by pushing a `X.Y.Z` (or `X.Y.Z-prerelease`) tag.

1. Set `Version:` and `AAUTH_VERSION` in `aauth.php` to the release version and commit the change.
2. Create and push the tag: `git tag X.Y.Z && git push origin X.Y.Z`.
3. Actions builds and verifies the production ZIP, signs it with Pulse, then creates a draft and uploads ZIP, `.sha256` and `fair-metadata.json`. It verifies the uploaded bytes before publishing the complete release. Identical retries are a no-op; published assets are immutable. Code quality checks run separately on pull requests.

Start the release by pushing its tag; Actions owns creation and publication of
the GitHub Release. If a public release already exists without the full FAIR
asset set, bump the version and push a fresh tag. An existing compatible draft
can resume; an incomplete public version remains unchanged.

Local build and verification from a clean Git checkout:

```sh
./bin/build-release.sh
./bin/verify-release.sh dist/aauth-<version>.zip <version>
./bin/test-release.sh
```

The build requires Composer and writes artifacts to the Git-ignored `dist/`. `bin/smoke-release.sh dist/aauth-<version>.zip <version>` performs the clean-WordPress activation check locally when a MySQL database, WP-CLI and network access are available (see environment variables at the top of the script). Release behavior is documented in [docs/specs/release-pipeline.md](docs/specs/release-pipeline.md).

## Documentation

- [Social login](docs/specs/social-login.md)
- [Magic Link](docs/specs/magic-link.md)
- [i18n catalogs and locale behavior](docs/specs/i18n.md)
- [Release pipeline](docs/specs/release-pipeline.md)
- [Change log](LOG.md)

## Localization

User-facing strings use the `aauth` text domain with English source strings and
bundled `ru_RU` / `zh_CN` catalogs in `languages/`. See
[i18n spec](docs/specs/i18n.md) for the workflow and exceptions.

## Installation and FAIR updates

Download the production `aauth-<version>.zip` and checksum from
[GitHub Releases](https://github.com/ddhq-projects/aauth/releases).
The Source code ZIP is not an installable build. Upload the production ZIP in
WordPress → Plugins → Add New → Upload Plugin. For manual updates, upload the next
ZIP and replace the installed plugin; preserve the `aauth/aauth.php` basename.

The official Plugin ID is `did:plc:za2truzcfsikfjstwighghky`. The Release workflow
signs the production ZIP with pinned FAIR Pulse and publishes ZIP, checksum and
`fair-metadata.json` together. A manual Actions run verifies a version and saves
the signed files as an artifact without publishing a release. The first complete
public FAIR release is [0.3.4](https://github.com/ddhq-projects/aauth/releases/tag/0.3.4);
end-to-end installation/update acceptance remains separate.
See [distribution](docs/specs/distribution.md) and the
[distribution RFC](../../docs/rfc/261230-promo/rfc.md) for the bootstrap and
end-to-end verification. Review [FAIR Connect's features and privacy information](https://github.com/fairpm/fair-plugin#readme)
before enabling it: it also changes other WordPress services.

## Addons

Optional plugins extend core through its public contracts and are installed separately:

- **Auth server**
  - AAuth JWT — JWT access/refresh-token authentication server (paid, in development; no public package yet).
- **Social login providers**
  - [AAuth QQ](https://github.com/ddhq-projects/aauth-qq) — QQ Connect.
  - [AAuth Weibo](https://github.com/ddhq-projects/aauth-weibo) — Sina Weibo.
  - AAuth GitHub — GitHub (not yet published separately).
  - AAuth Microsoft — Microsoft identity platfor
  - AAuth Facebook — Facebook Login
  - AAuth LinkedIn — LinkedIn OpenID Connect
  - AAuth X — X OAuth 2.0
  - AAuth Discord — Discord OAuth2

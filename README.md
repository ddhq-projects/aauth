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
2. Create and publish the GitHub Release for the `X.Y.Z` (or `X.Y.Z-prerelease`) tag; the tag must point to a commit on `main`.
3. Publishing the release pushes its tag, which triggers Actions: it builds and verifies the production ZIP, signs it with Pulse, then uploads the missing ZIP, `.sha256` and `fair-metadata.json` into that release. It verifies the uploaded bytes and marks stable versions latest. Existing assets are compared byte for byte and never overwritten; identical retries are a no-op. A release published manually before the build (including an empty public release) is completed this way. Code quality checks run separately on pull requests.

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

## Installation

Requires WordPress 6.4+ and PHP 8.2+. Production release ZIPs include Composer
runtime dependencies and bundled translations. Choose one update manager for
AAuth: FAIR Connect or Git Updater.

### 1. WP-CLI and a GitHub Releases ZIP

Run from the WordPress root (or pass `--path=/path/to/wordpress`). Select a
published version from [GitHub Releases](https://github.com/ddhq-projects/aauth/releases):

```sh
AAUTH_RELEASE_VERSION=0.3.6
curl -fL -O "https://github.com/ddhq-projects/aauth/releases/download/${AAUTH_RELEASE_VERSION}/aauth-${AAUTH_RELEASE_VERSION}.zip"
curl -fL -O "https://github.com/ddhq-projects/aauth/releases/download/${AAUTH_RELEASE_VERSION}/aauth-${AAUTH_RELEASE_VERSION}.zip.sha256"
sha256sum -c "aauth-${AAUTH_RELEASE_VERSION}.zip.sha256"
wp plugin install "./aauth-${AAUTH_RELEASE_VERSION}.zip" --activate
```

On macOS use `shasum -a 256 -c` for the checksum check. For Multisite, use
`--activate-network` when network activation is intended. Use the production
`aauth-<version>.zip` asset; the GitHub Source code ZIP lacks installed dependencies.

For a manual update, back up the site, verify the next production ZIP and use
`wp plugin install ./aauth-<version>.zip --force`. Check the installed plugin's
actual directory first: FAIR Connect can rename it to `aauth-8d929e`, including
when a ZIP is uploaded. Reusing the ZIP route for an existing FAIR installation
needs a separate migration check to avoid a second copy. A ZIP installation by
itself does not configure automatic GitHub updates. See the
[WP-CLI command reference](https://developer.wordpress.org/cli/commands/plugin/install/).

### 2. FAIR Connect and the package ID

1. Install and activate [FAIR Connect](https://github.com/fairpm/fair-plugin/releases).
2. Open **Plugins → Add New → Direct Install**. In Multisite, use Network Admin.
3. Paste the official package ID and click **View Details**:

   ```text
   did:plc:za2truzcfsikfjstwighghky
   ```

4. Check the package details, install, then activate it for the intended site or network.

Connect resolves the DID to signed metadata and the production ZIP on GitHub.
Connect 1.5.0 installs this DID into `aauth-8d929e/`; the suffix is expected and
stable for this ID. Preserve the actual installed basename during updates.
Configure automatic updates explicitly in WordPress if desired.

Review [Connect's features and privacy information](https://github.com/fairpm/fair-plugin#readme):
it also changes other WordPress services. Metadata includes PHP/WordPress
requirements, author information and the packaged readme sections. A validated
domain alias additionally requires a DID alias and matching DNS record; it is
independent of the author URL.

### 3. Git Updater

1. Install and activate [Git Updater](https://git-updater.com/knowledge-base/installation/).
2. Open **Settings → Git Updater → Install Plugin** (Network Admin settings on
   Multisite). Select GitHub as the repository host.
3. Enter the full production release asset URL, for example:

   ```text
   https://github.com/ddhq-projects/aauth/releases/download/0.3.6/aauth-0.3.6.zip
   ```

4. Set branch `main` if the form requests a branch, install and activate AAuth.
5. Confirm AAuth is listed for `https://github.com/ddhq-projects/aauth` in Git
   Updater settings. Refresh its cache and check WordPress Updates for the next release.

Use the release asset URL for the first installation: the bare repository URL
can select a source ZIP without `vendor/`. AAuth ships `GitHub Plugin URI`,
`Primary Branch: main` and `Release Asset: true`, which configure later updates
from built release assets. Public repository access does not normally need a
token; consult the settings documentation if GitHub rate limits require one.
See [remote installation](https://git-updater.com/knowledge-base/remote-installation/)
and [release asset settings](https://git-updater.com/knowledge-base/settings/).

After installation, open **Settings → AAuth**, configure a provider and test
sign-in. Installation/update checks do not prove a successful external-provider
login. The release channel and remaining acceptance checks are described in
[distribution](docs/specs/distribution.md).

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

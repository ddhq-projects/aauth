# LOG

Changelog by day. Format and rules are in the [aauth-meta AGENTS.md](../../AGENTS.md#log).

## 2027-01-01

- Moved core agent instructions from `AGENTS.md` into the aauth-meta root `AGENTS.md`.
- Removed the pinned version from the core README and moved addon descriptions into a separate Addons section with links to the published addon repositories.
- Assigned the official AAuth PLC DID in the plugin header and configured its GitHub Actions variable and verification-key secrets. Release builds now reject a missing or mismatched DID; signing and FAIR metadata publication remain pending.
- Connected pinned Pulse signing to the verified production ZIP, deterministic FAIR metadata with preserved stable history, DID/key/endpoint checks and immutable three-asset publication. Added read-only Actions verification and offline tests against the actual Connect 1.5.0 download hook and WordPress 6.4 signature verifier; live installation/update acceptance remains separate.
- Prepared 0.3.4 after 0.3.3 was published as an empty public release. The publisher preserves that version; preparation now reports the specific recovery (a new tag owned by Actions) before the generic version-order check. Added coverage for both rejection and the first complete FAIR release after an empty predecessor.
- Published the first complete FAIR release, 0.3.4, through the tag-triggered Actions workflow. Its production ZIP, checksum and signed metadata are public, and the permanent latest-metadata URL resolves successfully. Live WordPress installation/update acceptance remains pending.
- Added the global `aauth()` entry point for the shared core instance and documented typed service access and the existing early-boot behavior.
- Updated plugin metadata (author and header order) and bumped the version to 0.3.6.
- Release pipeline now completes a manually published release by adding missing assets (existing assets remain byte-identical), allows initial FAIR metadata on a published release, and skips empty public releases in FAIR history while still rejecting asset-bearing releases without metadata.

- Documented WP-CLI/release ZIP, FAIR DID and Git Updater installation. Bundled a standard readme.txt and fed it from the verified ZIP into Pulse metadata to populate the install card with description, installation, FAQ, changelog and support links. Domain alias verification remains a separate DID/DNS operation.

## 2026-12-30

- Recorded the GitHub-only free-package direction using FAIR Pulse metadata; Beacon is optional. Pulse source-archive fallback and metadata overwrite require adaptation before enabling CI or claiming live FAIR updates. Paid regional storefronts remain a later phase.

- Prepared 0.3.3 for GitHub production packages and FAIR: added external update/Git Updater headers, a guarded real-DID writer, an installation guide and a local addon catalog without invented purchase links. No official DID or live FAIR channel is configured yet.
- Release publication now preserves existing asset bytes, resumes compatible drafts and rejects incomplete public releases or API failures; ZIP uploads before checksum for Git Updater selection. Added publisher regression tests and archive verification in release CI.
- Reproducible builds now refuse Composer source fallbacks that differ from dist exports and prune VCS metadata. Added FAIR metadata/ZIP contract checks; actual signature verification and ddpa.ru update acceptance remain with FAIR Connect.
- Refreshed Russian/Chinese catalogs for the distribution UI; standalone i18n header normalization no longer requires a booted WordPress.

- Release tags no longer use a `v` prefix: pushing `0.3.2` triggers the release workflow.
- Bumped AAuth core version to 0.3.2 and refreshed release docs to match the build-only, PR-only quality setup.
- Release ZIP now prunes Composer vendor tests, docs, examples, CI configs, changelogs and package metadata so the WordPress plugin archive carries only plugin runtime files plus the Composer runtime dependencies (license files kept).
- Simplified the release workflow to only build and publish the plugin ZIP (with its SHA-256): removed verification, release-script tests and clean-WordPress smoke from CI, and restricted the archive allowlist to `aauth.php`, `src/`, `assets/`, `languages/` and Composer `vendor/`.
- Restored a standalone `Quality` workflow that runs PHPUnit, `composer lint` and `php -l` on PHP 8.2/8.4 only for pull requests; removed the quality job from the tag-triggered release workflow.
- Merged the `Quality` checks into the tag-triggered `release.yml` workflow and removed the standalone `quality.yml` push/PR workflow, so the Actions page only shows release runs for now.
- Social login now links a verified provider email to an existing WordPress user and logs in; unverified email collisions still require an explicit signed-in link. Added `AAUTH_REGISTER_ALLOW` (create social users even when WordPress registration is disabled) and `AAUTH_REGISTER_ROLE` (role for new social users, defaulting to WordPress `default_role`), with a Connections settings notice linking to WordPress General settings when registration is disabled. Built-in social buttons now send consent and Yandex `default_email` is treated as verified.
- Simplified the Basic settings copy for `AAUTH_MODE_IDP` to state only what the switch turns on; the IdP tab now presents ready-made server-auth plugins to install and marks AAuth JWT as in development.
- Auth Client mode (`AAUTH_ENABLED`) is now enabled by default; the "Disabled" inverse checkbox on Basic settings is unchecked out of the box, and checking it still turns social login off temporarily.
- Added a Settings action link on the Plugins list row for AAuth, pointing to Settings → AAuth (`options-general.php?page=aauth`), with Russian/Chinese catalog entries for the link label.
- Extracted AAuth core into the standalone `aauth` Git checkout under `aauth-meta/includes/aauth` (origin `git@github.com:ddhq-projects/aauth.git`) and made the checkout independent of WPCraft paths and `bin/wp @local`.
- Split i18n tooling: `bin/i18n.sh core pot` writes a core-only candidate to `tmp/aauth-core.pot` without overwriting the published full catalog; the full release is owned by `aauth-meta/bin/i18n.sh` and validates JWT sources first.
- Removed the stale JWT-oriented `bin/integration-smoke.sh` and Makefile smoke target from core; JWT HTTP checks belong to `aauth-jwt`.
- Registered a core `AAuth\Admin\SiteHealth` debug-information section (`aauth`, modes/magic link/HTTPS) so the Overview Site Health link works without the JWT addon; the addon merges its JWT fields on top when active.
- Extracted all JWT server implementation, schemas, keys, REST transport, diagnostics, CLI and tests into the JWT addon. Core keeps only the generic Auth Server contract and cookie/social services.

- Connections: moved the per-provider **Enable provider** checkbox above the
  Callback URI and the other provider fields; added a SettingsPageTest assertion
  that it renders before Callback URI.
- Moved the Basic settings section to the top of Overview, before the
  state summary postbox and quick actions.
- Addons table links use plain anchors instead of `.button` to keep rows compact.
- Rendered the Overview Addons section as a standard `.widefat.striped`
  table (Addon / Description / Status / Link) instead of cards.
- Added the three WordPress REST API authentication plugin recommendations
  from the handbook to the IdP tab: OAuth 1.0a Server, JSON Web Tokens and
  Basic Authentication (development/testing only warning).
- Removed the legacy Quick start curl block from Overview; JWT server
  setup belongs to the AAuth JWT addon or a dedicated JWT plugin.
- Moved addon cards out of Overview quick actions into an **Addons**
  section at the bottom of Overview; entries are provided by the core
  placeholder catalogue and overridden by addon plugins via the
  `aauth/settings/addons` filter (JWT links to its settings page, GitHub/VK/Sber
  link to Connections provider sections). Reworked Overview styling to use
  native `.postbox`, `.card`, `.widefat` and `.button` components.
- Reworked the Overview tab into a state hero, quick-action hero grid,
  Basic settings and a next-steps guide. Moved health/status checks (key
  material, HTTPS, Authorization header, refresh-token rotation) to
  WordPress Site Health via `site_status_tests` and `debug_information`.
- Unified Auth Client mode and social login switch into the single
  `AAUTH_ENABLED` option; the Modes section on Overview now owns the switch
  and Connections no longer duplicates it.
- Removed the Additional tab from core settings; social rate limit moved
  to the Connections general form. Added paid addon draft `_aauth-jwt` with
  its own `Settings → AAuth JWT` page (`options-general.php?page=aauth-jwt`)
  exposing JWT/CORS settings and RSA key rotation, marked Paid addon — draft.
- `AAUTH_MODE_IDP` now controls a conditional **IdP** settings tab:
  Overview only explains the mode and links to the tab when enabled; the tab
  lists recommended plugins with download links/install instructions and a
  highlighted future JWT + refresh section.
- Moved Magic link settings out of Additional into their own Magic link
  tab (`?page=aauth&tab=magic`); Additional keeps JWT/CORS, social rate limit
  and RSA keys.
- Moved the Modes section (Auth Client + IdP / Server Auth options and
  recommended-plugin links) from Connections to the Overview tab.
- Added Modes section on Connections: Auth Client mode (`AAUTH_MODE_CLIENT`,
  default true, inverse temporary-disable checkbox) and IdP / Server Auth
  (`AAUTH_MODE_IDP`, planned non-functional option with recommended
  openid-connect-server / WordPress REST auth plugin links and a Request
  details placeholder URL). Social routes/UI now require both Auth Client mode
  and `AAUTH_ENABLED`.
- Inverted the social-login enable checkbox in the admin UI to a temporary
  “Temporarily disable social login” switch (checked = `AAUTH_ENABLED=false`);
  bool sanitization now respects submitted `0`/`1` values.
- Final hook name for provider metadata/admin sections is
  `aauth/settings/providers` (instead of `aauth/providers`); addons, docs,
  and specs updated.
- Renamed the provider metadata/admin-section filter from
  `aauth/admin/social_providers` to `aauth/providers`; addon plugins and
  docs updated.
- Added Connections automation toggles under Enable social login:
  `AAUTH_AUTO_WP_LOGIN`, `AAUTH_AUTO_WC_LOGIN`, `AAUTH_AUTO_WC_ACCOUNT`
  (default true), gating auto buttons in the WP login form, WooCommerce login
  form, and WooCommerce account connection blocks.
- Connections provider list is sorted by a provider `order` field (default
  100; core: OpenID 10, Google 20, Apple 30, WeChat 40, Yandex 50; addons
  GitHub 60, VK 70, Sber 80). `aauth/admin/social_providers` entries can
  override `order` or add new providers at any position.
- Added HybridAuth providers Apple, WeChat and OpenID to core:
  Apple/WeChat drivers on `HybridOAuthProvider` (Apple uses Services ID +
  Team ID + Key ID + `.p8` key content with `firebase/php-jwt` and
  `phpseclib3`; WeChat uses App ID/App secret), and generic OpenID 2.0
  provider on HybridAuth OpenID adapter with identifier setting. Added
  schema keys, Connections fields/instructions, core SVG icons, palettes,
  and tests.
- Connections tab provider sections are now native `<details>` accordions:
  each summary shows provider name + status and can be collapsed/expanded
  independently.
- Dashboard “Social sign-in” markup simplified to plain HTML (`h2`, `p`,
  `strong`, link and provider buttons) without the card/border/custom CSS.
- Removed the redundant `/social/` REST prefix: routes are now
  `/wp-json/aauth/v1/providers`, `/{provider}/start`, `/{provider}/callback`,
  `/exchange`, `/identities`, `/identities/{id}`; callback URLs and the flow
  cookie path were updated accordingly.
- Account dashboard `/my` now shows a dedicated “Social sign-in” card: plain
  text summary of connected providers, a sentence with the Account details
  link for managing/disconnecting them, and a “Connect another provider”
  suggestion with the remaining provider buttons.
- Social connections split between WooCommerce account pages: `/my`
  dashboard now shows only connected providers, a link/instruction to
  disconnect on Account details, and connect links for providers not yet
  connected; password-confirmed unlink forms moved to `/my/edit-account`
  via `woocommerce_after_edit_account_form`.
- Added AAuth provider buttons to the WooCommerce My Account login form via
  `woocommerce_login_form_start`, matching legacy Socialify placement; the
  login buttons return to the current account URL and use the same styled
  icon links.
- Fixed a fatal on real Yandex callback/token exchange: `GenericRequest`
  redeclared Saloon's inherited `$headers` (and `$query`) with an incompatible
  private array type. Renamed its promoted payload properties to
  `$requestHeaders`, `$requestQuery`, `$requestBody`, `$requestBodyType`;
  added `GenericRequestTest`.
- Connections → provider sections now show a short 3-step instruction list
  under each provider heading, with a direct link to the provider console
  where Client ID/Secret are issued. Core supplies Google/Yandex instructions;
  `_aauth-github`, `_aauth-vk`, and `_aauth-sber` add their own through the
  `aauth/admin/social_providers` provider `instructions` field.
- Moved GitHub out of core into single-provider addon `_aauth-github` in
  `includes/wp-alfa-plugins/`: `AAuthGithub\Plugin`, thin `GitHubDriver` on
  core `HybridOAuthProvider`/`HybridDriverTrait`, `AAUTH_GITHUB_*` schema,
  admin section, `assets/icons/github.svg` via `aauth/social/provider_icons`,
  docs and PHPUnit suite. Core now registers only Google and Yandex; local
  `AlfaPlugins` loads `_aauth-github` beside `_aauth-vk`/`_aauth-sber`.
- Connections tab now shows only the social-login master switch; the
  `AAUTH_ALLOWED_REDIRECTS` option was removed and `AAUTH_RATE_LIMIT` moved to
  the Additional tab as a separate social-login extra option. `redirect_to`
  is validated by `RedirectPolicy` against the current site's origin and
  path prefix (multisite-safe), and legacy stored `AAUTH_ALLOWED_REDIRECTS`
  keys are dropped by `SettingsMigration`.
- Split `_aauth-ru` into two single-provider addons in the same parent
  directory: `_aauth-vk` (VK ID, OAuth 2.1 + PKCE, `assets/icons/vk.svg`,
  namespace `AAuthVk`) and `_aauth-sber` (Sber ID, OIDC confidential client,
  `assets/icons/sber.svg`, namespace `AAuthSber`). The local `AlfaPlugins`
  loader now loads both separately; each plugin keeps its own schema, admin
  section, icon filter, README, provider card and PHPUnit suite.
- Provider SVG ownership moved to addons: core keeps only `google`,
  `github`, and `yandex` under `_aauth/assets/icons/`; `vk.svg` and `sber.svg`
  now live in `_aauth-ru/assets/icons/`.
- Added `aauth/social/provider_icons` filter (addon icon definitions fed into
  the core `aauth` WordPress 7.1 icon collection) and
  `aauth/social/extra_buttons` filter (`login` / `connections` contexts) so
  future provider plugins can add their own providers, custom buttons, and
  icons without changing core. `_aauth-ru` registers its icons through the new
  filter.
- Social action buttons now render as plain `<a href>` links to
  `GET /social/{provider}/start` with a `wp_rest` nonce for link intent (the
  start route accepts GET and POST); no button tags, hidden form fields, or
  JavaScript are needed for login/connect. Unlink still uses its password
  confirmation form.
- Provider buttons use the WordPress button block classes
  (`wp-block-button__link wp-element-button`) styled with a daisyUI-like
  login-button palette via `assets/social.css`. Provider SVG icons live in
  `assets/icons/` and are registered in the WordPress 7.1 Icons API under the
  `aauth` collection, then rendered through `wp_get_icon()`.
- Social connection buttons now render automatically for logged-in users on
  the WooCommerce account dashboard (`woocommerce_account_dashboard`, priority
  33, same hook as legacy Socialify), the WooCommerce account details form
  (`woocommerce_edit_account_form`), and the user's own WordPress profile
  (`show_user_profile`/`edit_user_profile`). Inside existing forms the buttons
  use `formaction`/`formmethod` with a scoped nonce instead of nested forms;
  `redirect_to` is passed only when the current URL is in
  `AAUTH_ALLOWED_REDIRECTS`.
- Settings → AAuth gained a Connections tab with general social settings and
  separate sections for each registered provider (Google, GitHub, Yandex and
  addon providers). Each section has its own form, shows a copyable callback
  URI and a runtime-based readiness badge, and locks fields supplied by
  `wp-config.php`/`.env` with their source.
- Social configuration keys dropped the `SOCIAL_` segment (`AAUTH_ENABLED`,
  `AAUTH_GOOGLE_*`, `AAUTH_YANDEX_*`, addon `AAUTH_VK_*`/`AAUTH_SBER_*`);
  `SettingsMigration` moves stored `aauth_settings` keys on boot.
  `SettingsPage::sanitizeSettings()` now merges a section into the stored
  option instead of replacing the whole array, so saving one form preserves
  other providers and tabs.
- Client secrets are never rendered in HTML. Empty submit keeps a stored
  secret, typing a value replaces it, and a separate checkbox deletes it;
  external secrets cannot be replaced or deleted.
- Added unit coverage for settings section isolation, secret retention,
  replacement and deletion, external lock/source rendering, secret absence
  from HTML and legacy settings migration.
- Added English-source i18n with `aauth` domain, `Domain Path: /languages`,
  `Textdomain` loading/filter for normal and MU installs, and bundled
  `aauth.pot` + `ru_RU`/`zh_CN` PO/MO catalogs generated by `bin/i18n.sh`.
- Magic Link mail now builds subject/body and runs its filters in the
  recipient's WordPress locale through `AAuth\I18n\LocaleContext` and
  `AAuth\MagicLink\MagicLinkMailer`, restoring the previous locale in
  `finally`; the JWT addon REST controller calls the core mailer.
- Wrapped remaining user-facing core REST/activation strings (including the
  addon's `aauth`-domain Site Health/REST strings in the catalog), added
  catalog-integrity/locale unit tests, a real-WordPress integration matrix and
  a horizontal scroll wrapper for the Overview addons table on narrow screens.

- Restored an Additional settings tab in core and moved `AAUTH_RATE_LIMIT`
  there from Connections, with explanation of the `attempts/window-seconds`
  format, the `start`/`callback`/`exchange` per-IP scope and HTTP 429
  blocking; the generic rate-limit description on Magic link now states the
  same format.
- Added the tag-triggered release pipeline `.github/workflows/release.yml`:
  validates a SemVer tag reachable from `main` and the version in `aauth.php`,
  runs quality on PHP 8.2/8.4 via `workflow_call`, builds and verifies the
  production ZIP, smoke-installs it in a clean WordPress, then publishes an
  idempotent GitHub Release with only the ZIP and `.sha256` using
  `GITHUB_TOKEN`. Pre-release tags are marked as prereleases.
- Added `bin/build-release.sh` (clean-tree check, runtime allowlist, Composer
  `--no-dev` staging from `composer.lock`, deterministic ZIP and SHA-256),
  `bin/verify-release.sh` (root/version/production-package/dev-path/SHA
  checks), `bin/smoke-release.sh`, `bin/check-release-version.sh` and
  `bin/test-release.sh`; added `dist/` to `.gitignore`. Synced the quality
  matrix and PHPCS `testVersion` to PHP 8.2 as the minimum.

## 2026-08-30

- Created `AGENTS.md`: plugin basics, purpose, usage scenarios, architectural
  principles, repo structure.
- Set up `LOG.md`, added logging rules to `AGENTS.md`.
- Expanded the MVP RFC (`docs/rfc/mvp/rfc.md`): MVP now covers magic-link login
  alongside password JWT, both REST-only and aimed at an external Astro frontend.
  Key decisions: the emailed link points at the frontend and the one-time token is
  spent by a separate `POST /magic-link/verify` (so email security scanners can't
  burn it with a GET), a new `wp_aauth_magic_links` table with hash-only storage and
  atomic consumption, and a CORS allow-list — without it a browser frontend on
  another domain cannot call the API at all.
- Implemented the Magic Link module and CORS layer from the RFC: `wp_aauth_magic_links`
  table (schema v2), `MagicLinkStore` (atomic one-time consume, mirroring
  `RefreshTokenStore::rotate()`'s reuse-safe pattern), `POST /magic-link` +
  `POST /magic-link/verify` routes, `wp aauth magic-link create|prune`, `aauth.amr`
  claim (`pwd` vs `magic_link`), and `Http/Cors` (route-scoped exact-origin allow-list,
  wildcard only in development). Generalized `RateLimiter` to take its config key as a
  constructor argument so magic-link requests reuse it instead of a second
  implementation.
- Added `docs/specs/rest-api.md`, `docs/specs/jwt.md`, `docs/specs/magic-link.md` as the
  client/internal contracts, and `bin/integration-smoke.sh` (`make smoke`) — a real-HTTP
  smoke test against `.wp-env.json` covering both login chains and the RFC's negative
  cases (refresh reuse, revoke, magic-token reuse, no-enumeration, cooldown/rate-limit,
  CORS allow/deny). Fixed the `Makefile`, which was still templated for a sibling
  `_fforms` plugin (wrong plugin slug, REST namespace, and port).
- Verified end to end against a real `wp-env` WordPress + MySQL instance: schema
  migrated to v2, both login chains and every negative case in `bin/integration-smoke.sh`
  pass (18/18), `composer test` and `composer lint` clean. Note for future
  `wp-env`/`make up` runs on a network that blocks raw UDP DNS (only `getaddrinfo`
  works): `wp-env`'s own reachability check uses `dns.resolve()` and reports "offline"
  even when HTTPS works fine — pre-seed `~/.wp-env/<md5(configFilePath)>/wp-env-cache.json`
  with `{"latestWordPressVersion": "<version>"}` to route around it.
- RFC `docs/rfc/jwt-zero-config-refresh/rfc.md`: `POST /token` no longer creates a
  refresh-token session by default — new `AAUTH_REFRESH_ENABLED` flag (default
  `false`) gates `RefreshTokenStore::issue()`, the `refresh_token`
  response field/cookie, the `aauth.sid` claim, and the `/token/refresh`,
  `/token/revoke`, `/sessions`, `/sessions/{id}` routes (404 when off, same as
  `/magic-link`). `TokenValidator` only queries `sessionIsActive()` when the flag is
  on and the token actually carries a `sid` — with it off, access tokens are
  genuinely stateless, validated purely by `exp` + the `pwd`-hash claim, matching
  what `docs/specs/jwt.md` already claimed but didn't implement. `AAUTH_ACCESS_TTL`
  default changed from a fixed 900s to `apply_filters('auth_cookie_expiration', 14 *
  DAY_IN_SECONDS, 0, true)` — the same WP-core "remember me" duration, so a site that
  already extended its own remember-me cookie gets a matching access-token lifetime
  for free; `max` raised from `DAY_IN_SECONDS` to `10 * YEAR_IN_SECONDS` to stop
  clamping that. Breaking change for anyone who was relying on the implicit
  always-on refresh session (no stable release yet, so no migration path needed).
  `.wp-env.json` deliberately left on zero-config defaults (no
  `AAUTH_REFRESH_ENABLED`, and `AAUTH_MAGIC_LINK_ENABLED` removed too) — `make smoke`'s
  refresh and magic-link sections will 404 until a future session re-enables them
  there on purpose to test that path.
- `SettingsPage::source()` no longer prints a "Saved in the admin" badge next to every
  field on the Additional tab — that source is the normal/expected state for a
  settings form and was showing on nearly every row once the form had been submitted
  once (since WP's Settings API writes the whole `aauth_settings` array on save). The
  badge now only appears for `wp-config.php`/`.env` sources, where it actually matters
  because the field is locked and can't be edited here.

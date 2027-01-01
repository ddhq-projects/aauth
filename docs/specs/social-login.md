# Spec: Social Login (milestone 1)

Server integration (core 0.3.2): token delivery delegates through `AAuth\Auth\Server` / `Servers`. JWT implementation and tests live entirely in `aauth-jwt`; core owns only providers, flows, identities and WP-cookie login. A missing server rejects token start/exchange before consuming one-time material. See [JWT addon contract](../../../aauth-jwt/docs/specs/rest-api.md).

This spec describes what is implemented in `aauth` after the first
milestone of RFC `aauth-check-ha`: shared identity/flow core (A+B),
Google, Apple, WeChat and OpenID on HybridAuth and Yandex on Saloon inside
core; GitHub is a separate addon.

## Scope implemented

- `AAuth\Social\CoreApi`: stable addon surface (v1) — `registerSchema()`
  for addon settings, `config()`, `providers()`, and `http()` returning the
  public Saloon-backed `HttpClientInterface` (`HttpRequest` /
  `HttpResponse`, no vendor types). Compatibility requires core 0.2.0+.
- `AAuth\Social\ProviderInterface` / `ProviderRegistry`: provider registry
  populated by core and by the `aauth/social/register_providers` action
  (`$registry, '1'`). Duplicate IDs throw `InvalidArgumentException`.
  Public listing contains only enabled and fully configured providers.
- UI extension hooks: registered providers automatically get login/connect
  buttons; addons can also add custom UI buttons through the
  `aauth/social/extra_buttons` filter (`$buttons, $context` where context is
  `login` or `connections`; each button has `id`, `label`, `url`, optional
  `icon` id in the `aauth` icon collection, and optional `class`) and add
  provider SVG icons through `aauth/social/provider_icons`
  (`providerId => ['label' => string, 'file_path' => string]` or inline
  `content`). Addon icon files belong to the addon plugin, not core.
- `IdentityStore`: table `{$prefix}aauth_identities`, unique
  `identity_key = sha256(provider . "\0" . issuer . "\0" . subject)`. The
  issuer includes an app namespace derived from the client ID, so the same
  provider subject under different apps is not the same identity. A losing
  concurrent insert re-reads the existing row and reports `exists_same` or
  `conflict`.
- `AccountResolver`: `/login` returns the user of an existing identity
  regardless of provider email; a verified provider email matching an existing
  WordPress user links the identity to that user and logs in; an unverified
  email collision returns `needs_login` (never auto-merges); new-user
  registration requires a verified provider email, explicit consent and
  registration enabled either by WordPress `users_can_register` or the plugin
  `AAUTH_REGISTER_ALLOW` bypass; new users get the role from
  `AAUTH_REGISTER_ROLE`, falling back to WordPress `default_role`
  (both filterable via `aauth/social/register_role`), never a provider-supplied
  role. A new user is marked `aauth_social_only=1`.
- `FlowStore`: table `{$prefix}aauth_social_flows` (schema version 3).
  Flow TTL 600 s, one-time atomic consume, browser-binding hash for
  `wp_cookie` delivery, one-time handoff TTL 60 s bound to the client's
  PKCE verifier (`code_challenge`). No PHP session is used; HybridAuth uses
  `FlowStorage` backed by the attempt row.
- Routes under `/wp-json/aauth/v1` (registered when
  `AAUTH_ENABLED=true`): `GET /providers`,
  `GET|POST /{provider}/start`, `GET|POST /{provider}/callback`,
  `POST /exchange`, `GET /identities`, `DELETE /identities/{id}`. Responses carry `Cache-Control:
  no-store`. Tokens/provider tokens never appear in URLs.
- `LoginCompletion`: shared token response completion extracted from
  `RestController`; password and magic-link responses are unchanged.
  Social token login records `aauth.amr=["social"]`.
- Providers in core: `google`, `apple`, `wechat`, `openid` (HybridAuth
  3.13.0, pinned in `composer.lock`; Apple uses `firebase/php-jwt` +
  `phpseclib/phpseclib`) and `yandex` (Saloon 4.5.3 requests, core).
  Apple settings are Services ID, Team ID, Key ID and `.p8` private key
  content; OpenID uses a single OpenID identifier URL; WeChat uses App ID and
  App secret. Yandex `default_email` is treated as verified for social login
  and account creation.
- Settings → AAuth → Overview tab is the main page: a hero summarizes the
  current state (Auth Client mode, configured providers, magic link, JWT
  keys), a hero grid links to Connections, Magic link, IdP, AAuth JWT and
  WordPress Site Health, and a Basic settings form plus “What it is and what
  to do next” guide explain the next steps. Health/status checks (JWT key
  material, HTTPS, Authorization header, refresh-token rotation) are
  registered through the WordPress Site Health API (`site_status_tests` and
  `debug_information`), not shown on the Overview page. Core registers the
  `aauth` debug-information section (Auth Client mode, IdP mode, magic link
  and HTTPS) so the Info tab link works on its own; the JWT addon merges its
  JWT fields into that section and adds the status tests. Addon plugins are
  listed in an **Addons** section at the bottom of Overview; core ships
  placeholder entries for JWT, GitHub, VK and Sber, and active addons override
  their entry via the `aauth/settings/addons` filter with a link to their
  settings (JWT) or the matching provider section in Connections.
- Overview has a **Basic settings** section:
  `AAUTH_ENABLED` (the single social-login / Auth Client mode switch,
  default `true`; inverse checkbox temporarily disables social login without
  deactivating the plugin) and `AAUTH_MODE_IDP` (default `false`, IdP / Server Auth
  planned option: not implemented). When enabled, a conditional **IdP** tab
  appears with
  recommended plugins/install instructions (OpenID Connect Server, OAuth 1.0a
  Server, JSON Web Tokens / JWT Authentication for WP REST API, Basic
  Authentication, WordPress REST API authentication guide),
  a highlighted planned “JWT authorization with refresh” section and a
  “Request details” link. Social REST routes and
  buttons require `AAUTH_ENABLED`. The Connections tab has automation
  toggles `AAUTH_AUTO_WP_LOGIN`,
  `AAUTH_AUTO_WC_LOGIN`, `AAUTH_AUTO_WC_ACCOUNT` (all default `true`) and a
  separate `<details>` accordion per registered provider (summary shows
  provider name and `Disabled` / `Not configured` / `Configured` status):
  enable/client ID/client secret/scope and copyable callback URI.
  provider keys use `AAUTH_{PROVIDER}_*` without
  `SOCIAL_`; legacy `AAUTH_SOCIAL_*` keys in `aauth_settings` are migrated
  on boot. The **Additional** tab holds `AAUTH_RATE_LIMIT`, the social login
  rate limit (`attempts/window-seconds`, default `30/60`) applied to the
  `start`, `callback` and `exchange` REST steps per IP address, and explains
  the format, scope and HTTP 429 blocking in the field description. `redirect_to` is accepted only when it stays on the current
  site's origin and path prefix, so multisite subsites generate and validate
  their own URLs without a manual allow-list. Addon providers extend sections via `Schema::register()` +
  `aauth/settings/providers`. Each section posts its own form so saving
  one section never resets other providers or tabs. Values from
  `wp-config.php`/`.env` are shown read-only with their source; stored
  secrets are never rendered, empty submit keeps them, replace is explicit
  input and delete is an explicit checkbox action. Provider entries from
  `aauth/settings/providers` may include an `instructions` array of 3–4
  safe HTML steps rendered under the provider heading; each provider shows a
  link to its console where credentials are issued. Provider definitions also
  accept `order` (integer, lower first, default 100) to control Connections
  order; core defaults are OpenID 10, Google 20, Apple 30, WeChat 40,
  Yandex 50, addon providers can override `order` in
  `aauth/settings/providers` or add new entries with their own order.
- Single-provider addons: `aauth-github` registers `github` (GitHub on
  core HybridAuth, `assets/icons/github.svg`), `aauth-vk` registers `vk`
  (VK ID OAuth 2.1 + PKCE, `assets/icons/vk.svg`), `aauth-sber` registers
  `sber` (Sber ID OAuth/OIDC confidential client, `assets/icons/sber.svg`),
  `aauth-microsoft` registers `microsoft` (common authority + PKCE + UserInfo,
  `assets/icons/microsoft.svg`), `aauth-facebook` registers `facebook`
  (HybridAuth Facebook with selected Graph API `vN.N`, `assets/icons/facebook.svg`),
  `aauth-linkedin` registers `linkedin` (LinkedIn OpenID Connect UserInfo,
  `assets/icons/linkedin.svg`), `aauth-x` registers `x` (X OAuth 2.0 + PKCE,
  `assets/icons/x.svg`), `aauth-discord` registers `discord` (Discord
  OAuth2 `identify email`, `assets/icons/discord.svg`), `aauth-qq` registers
  `qq` (QQ Connect OAuth 2.0 through `HybridOAuthProvider` + `QQDriver`,
  `assets/icons/qq.svg`) and `aauth-weibo` registers `weibo` (Sina Weibo
  OAuth 2.0 direct adapter through `CoreApi::http()`, `assets/icons/weibo.svg`)
  through `aauth/social/register_providers`; each owns its settings schema,
  admin section, icon filter, docs and tests. See `aauth-github/README.md`,
  `aauth-vk/README.md`, `aauth-sber/README.md`, the social-provider addon
  READMEs (including `aauth-qq/README.md` and `aauth-weibo/README.md`) and
  provider cards in their `docs/providers/`. Addons have no runtime
  Composer dependencies and fail safe with an admin notice on incompatible core/PHP.
  QQ and Weibo do not provide a verified email (`emailVerified=false`), so they
  support existing-link sign-in and account linking but not new-account
  registration; their email matching never merges accounts.
- UI localization: login/connect buttons, connection lists and REST social
  error messages use English `aauth` msgids with bundled `ru_RU` / `zh_CN`
  catalogs; brand and provider names stay unchanged. See
  [i18n](i18n.md).
- UI: shortcodes `[aauth_social_login]` and `[aauth_social_connections]`,
  buttons in the standard WP login form and WooCommerce My Account login form
  (`woocommerce_login_form_start`), connection links and connected-provider
  summary on the WooCommerce account dashboard (with a link to Account
  details), full disconnect-with-password management after the WooCommerce
  account details form (`woocommerce_after_edit_account_form`), and own
  WordPress user profile using plain `<a href>` start links (GET/POST
  `/{provider}/start`, no JS or nested forms), unlink confirmation with
  password and last-method protection.
- CLI: `wp aauth social migrate [--apply] [--format=json]` — dry-run by
  default, imports only unambiguous Socialify `socialify_{provider}_id_*`
  links for google/github/yandex with configured provider, reports
  conflicts/skipped, repeatable.
- PHP minimum raised to 8.2 in plugin header, Composer and activation
  check (required by Saloon 4). Composer vendor autoloader is registered
  prepended to take HybridAuth 3.13 ahead of legacy 3.11.

## Known limitations and next steps

- Telegram OIDC adapter is not implemented yet. QQ and Weibo are provided by
  separate addons (`aauth-qq`, `aauth-weibo`) and unit-tested; their live OAuth
  smoke remains blocked until real QQ Connect / Weibo Open Platform
  applications and credentials are provided (see provider cards). Apple,
  WeChat and OpenID live flows are unit-tested at adapter/config level and
  await real applications/credentials for smoke.
- VK ID / Sber ID addon is implemented and unit-tested through the public
  HTTP contract, but real endpoints/scopes/client-auth details and live
  smoke remain unverified until actual applications and credentials are
  provided (see provider cards).
- Real provider smoke, browser acceptance and production verification are
  blocked on provider credentials; automated tests cover registry,
  identity/flow stores, account policy, importer and adapter URL/normalization.
- Apple cross-site POST cookie policy is implemented as `SameSite=None;
  Secure` outside development but not browser-verified yet.

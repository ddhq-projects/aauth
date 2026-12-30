# Spec: Magic Link module

Internal contract for `aauth`'s passwordless login module. For the
client-facing HTTP contract of `/magic-link` and `/magic-link/verify`, see
[`rest-api.md`](../../../aauth-jwt/docs/specs/rest-api.md). This document covers the flow, storage, and
security model those routes implement — see [`jwt.md`](../../../aauth-jwt/docs/specs/jwt.md) for the
session/token layer the module hands off to on success.

## Why the link points at the frontend, not `wp-login.php`

The emailed link opens `AAUTH_MAGIC_LINK_REDIRECT_URL` — a page on the
**frontend's own domain** — with the one-time token as a query parameter. It
never opens a WordPress URL. The token is only spent by an explicit
`POST /magic-link/verify` call the frontend page makes, not by the `GET` that
opens the link.

This matters because corporate email scanners (Outlook Safe Links, Mimecast,
Proofpoint, etc.) issue a `GET`/`HEAD` against every link in an email before
it reaches the inbox. In the classic "link goes straight to a WP verify
endpoint" design, that scanner request burns the one-time token before the
real user ever clicks it. Here, the scanner's `GET` only loads an inert
frontend page — nothing is consumed until the page itself calls `verify`.

**This only holds if the callback page requires an explicit user action**
(a "Continue signing in" button) before calling `verify`. A callback page
that calls `verify` automatically on render reintroduces the exact problem
this design avoids — a scanner's `GET` would trigger the same auto-verify a
real visit would. This is a client-side integration requirement, not
something the plugin can enforce.

## Off by default

`AAUTH_MAGIC_LINK_ENABLED` (default `false`) gates the entire module: with it
off, `Plugin` never registers the `/magic-link`/`/magic-link/verify` REST
routes and `Cli\Commands` never registers `wp aauth magic-link *` — there's
the routes additionally require an enabled auth-server addon. Core itself does not issue JWT. The AAuth JWT addon owns the token-producing HTTP routes; its JSON/Origin/CSRF requirements apply before consuming a one-time magic token. Configuration of redirect URLs must match the integration frontend.

## Flow

```
1. Astro:  POST /aauth/v1/magic-link            { email }
2. WP:     202 { status: "sent", cooldown }   ← always the same shape
3. Email:  https://app.example.com/auth/callback?token=<opaque>&redirect_to=<...>
4. Astro:  POST /aauth/v1/magic-link/verify     { token }
5. WP:     200 { access_token, expires_in, token_type, user{} } + refresh
```

Step 5's response is produced by the same `RestController::tokenResponse()`
helper `POST /token` uses — same shape, same refresh-delivery behavior
(`body` vs cookie), with `aauth.amr` set to `["magic_link"]` instead of
`["pwd"]`.

## Storage (`wp_aauth_magic_links`, schema version 2)

| Column | Notes |
| --- | --- |
| `token_hash` | `hash('sha256', $token)`, `UNIQUE`. The raw token is never stored. |
| `purpose` | `"login"` for now; reserved for future token kinds sharing this table. |
| `redirect_to` | The resolved return path embedded in the email link (see below). |
| `ua_hash`, `ip` | Request context at issuance, same shape as refresh-token rows. |
| `expires_at`, `consumed_at` | Nullable `consumed_at`; a row is live while `consumed_at IS NULL AND expires_at > NOW()`. |

Token generation: `random_bytes(32)`, base64url-encoded
(`Id::base64UrlEncode`), handed to the client and email; only its SHA-256
hash is ever persisted, logged, or displayed — including in `wp aauth
magic-link create`, `WP_CLI::log()` prints the full link (which contains the
raw token) but nothing else in the codebase ever holds onto it past the
request that issued it.

### Atomic consumption

`MagicLinkStore::consume()` spends a token with one conditional `UPDATE`:

```sql
UPDATE wp_aauth_magic_links
SET consumed_at = NOW()
WHERE token_hash = ? AND consumed_at IS NULL AND expires_at > NOW()
```

Only when this reports exactly one affected row does the request read the
row back and issue tokens. Two concurrent `verify` calls for the same token
race on this single `UPDATE`; the database guarantees only one can win, so
the second always observes zero affected rows — mirroring the pattern
`RefreshTokenStore::rotate()` already uses for refresh-token reuse. There is
deliberately no separate "check, then act" step.

On a successful consume, every other still-pending link for that user is
also marked consumed (`invalidateAllForUser()`) — requesting a new link
invalidates any earlier one still sitting unused in an inbox.

**Unified error**: an unknown token, an expired token, and an already-used
token all produce the same `consume()` result and the same client-facing
`400 aauth_invalid_magic_token` — the module never tells a caller *why* a
token didn't work.

## Enumeration resistance (`POST /magic-link`)

The endpoint always performs a `get_user_by('email', ...)` lookup and always
returns the identical `202 { status: "sent", cooldown }` regardless of
outcome. When no user is found, it runs a throwaway
`hash('sha256', random_bytes(32))` in place of the token-issue-and-`wp_mail()`
work the found-user branch does, so the two branches don't diverge sharply
in wall-clock time. This is a best-effort mitigation, not a cryptographic
guarantee — matching the RFC's "within reason" framing, not a claim of
constant-time response.

## Rate limiting

Two independent gates on the `email` + IP pair, both configurable:

- **Cooldown** (`AAUTH_MAGIC_LINK_COOLDOWN`, default 60s) — a fixed minimum
  interval between requests, enforced with a single transient
  (`aauth_ml_cooldown_<hash>`) storing the next-allowed timestamp.
- **Rate limit** (`AAUTH_MAGIC_LINK_RATE_LIMIT`, default `5/900`) — a sliding
  request-count window, reusing the same `RateLimiter` class `/token` uses
  for login attempts (generalized to take its config key as a constructor
  argument), via its neutral `hit()` method — magic-link requests have no
  pass/fail outcome to report, unlike a login attempt.

Either gate tripping returns `429 aauth_rate_limited` with a `retry_after`
computed as the longer of the two remaining windows.

## Redirect allow-list

`redirect_to` is compared **exactly** against `AAUTH_MAGIC_LINK_ALLOWED_REDIRECTS`
(a comma-separated list, no wildcards or prefix matching). A missing or
non-matching value silently falls back to `AAUTH_MAGIC_LINK_REDIRECT_URL`
itself — never an error — so a mismatched value can't be used as an oracle
to probe the allow-list's contents.

## Localization

`AAuth\MagicLink\MagicLinkMailer` renders the subject and body in the
recipient's WordPress locale (falling back to the site locale, then English for
an unsupported locale). The `aauth/magic_link/email_subject` and
`aauth/magic_link/email_body` filters and `wp_mail()` run in that locale; the
previous locale is restored in `finally` even when a filter or mail transport
throws. The link, TTL, parameters and public response are unchanged. See
[i18n](i18n.md) for the catalog and loading contract.

## Registration

`AAUTH_MAGIC_LINK_REGISTER` (default `false`) is present in the schema but
**not implemented** in this MVP — `POST /magic-link` for an unknown email
never creates an account. Auto-registration from an unknown email is a
Headless CMS Mode concern (`alpha-2`), not a magic-link concern.

## Cleanup

`MagicLinkStore::cleanup()` deletes every row that is expired or already
consumed — magic links carry no audit-retention requirement the way refresh
tokens do, so nothing is kept around after it stops being useful. It runs
on the same `aauth_cleanup_expired_records` daily cron as refresh-token
cleanup (see [`jwt.md`](../../../aauth-jwt/docs/specs/jwt.md)), and can be run on demand via
`wp aauth magic-link prune`.

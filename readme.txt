=== AAuth ===
Tags: authentication, social login, account linking, oauth, openid
Requires at least: 6.4
Requires PHP: 8.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Social login and account linking with existing WordPress users. Extend authentication through provider and auth-server addons.

== Description ==

AAuth adds social sign-in and account linking to WordPress. Your existing WordPress users remain the account database.

* Sign in with supported social providers and connect multiple provider accounts to a WordPress user.
* Configure provider credentials, registration rules and login behavior in Settings > AAuth.
* Add sign-in buttons to WordPress forms and supported account interfaces.
* Extend providers through separate addons and documented hooks.
* Keep standard WordPress cookie login available without an auth-server addon.
* Use bundled Russian and Simplified Chinese translations.

Magic Link storage and configuration are opt-in core capabilities. HTTP token verification is supplied by an auth-server addon. JWT issuance, refresh sessions and JWT API authentication belong to the separate AAuth JWT addon; they are not included in this core package. MFA and a universal OIDC server are not advertised core features.

[Project and developer documentation](https://github.com/ddhq-projects/aauth#readme) | [Provider contracts](https://github.com/ddhq-projects/aauth/blob/main/docs/specs/social-login.md) | [Available addons](https://github.com/ddhq-projects/aauth#addons)

== Installation ==

Choose one update manager for AAuth: FAIR Connect or Git Updater.

1. WP-CLI: download and verify the production aauth-VERSION.zip from GitHub Releases, then run `wp plugin install ./aauth-VERSION.zip --activate` from your WordPress root.
2. FAIR Connect: open Plugins > Add New > Direct Install, enter `did:plc:za2truzcfsikfjstwighghky`, view the details, install and activate.
3. Git Updater: activate Git Updater, open its Install Plugin tab and enter the full GitHub Releases URL of the production aauth-VERSION.zip asset. Install, activate and confirm AAuth is listed in its settings. The plugin headers configure subsequent updates from release assets.

After activation, open Settings > AAuth, configure a provider and test a sign-in. On Multisite, install through Network Admin and choose the intended site or network activation.

[Detailed installation instructions](https://github.com/ddhq-projects/aauth#installation) | [Production release ZIPs](https://github.com/ddhq-projects/aauth/releases)

== Frequently Asked Questions ==

= Do I need Composer on the WordPress server? =

Production release ZIPs include runtime dependencies. The automatic GitHub Source code ZIP is intended for development and does not include installed dependencies.

= Does the core plugin issue JWTs? =

JWT functionality belongs to a separate auth-server addon. Core cookie login and social account linking work independently of that addon.

= Why does FAIR install into aauth-8d929e? =

FAIR Connect adds a short DID hash to the directory name. For this package the suffix is 8d929e. Integrations should use the actual installed plugin path rather than assume a fixed directory.

= Can FAIR Connect and Git Updater both manage AAuth? =

Select one update manager for this package and verify its next update before enabling unattended updates.

= Where can I find documentation and support? =

[Report a reproducible issue](https://github.com/ddhq-projects/aauth/issues) with the plugin, WordPress and PHP versions and the installation method. Keep provider secrets, signing keys, tokens and personal data out of public reports.

[Security information](https://github.com/ddhq-projects/aauth/security) | [Distribution and update behavior](https://github.com/ddhq-projects/aauth/blob/main/docs/specs/distribution.md)

== Changelog ==

See [GitHub Releases](https://github.com/ddhq-projects/aauth/releases) for versioned release notes and [the development change log](https://github.com/ddhq-projects/aauth/blob/main/LOG.md) for implementation history.


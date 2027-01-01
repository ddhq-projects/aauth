---
title: "AAuth: GitHub packages and FAIR distribution"
status: delivery
updated: 2027-01-01
---

# GitHub packages and FAIR distribution

AAuth core is free. GitHub Releases hosts production ZIPs. The FAIR
Pulse/Connect distribution flow is defined in the distribution RFC. The signing
and publication pipeline is implemented; the first complete public FAIR release
is `0.3.4`. Live installation/update acceptance remains separate. WordPress.org publication is not required. Commercial addons are a later
phase and do not gate free-core distribution.

## Deployment design

The single [distribution RFC](../../../../docs/rfc/261230-promo/rfc.md) owns the
GitHub/FAIR proposal and regional paid-store design. The sections below describe
only the currently prepared plugin behavior and checks.

## Implemented behavior

- `aauth.php` advertises the repository through `Plugin URI`, `Update URI` and
  `GitHub Plugin URI`, with `Primary Branch: main` and `Release Asset: true`.
  `Update URI` is an external-source identifier, not a GitHub update API. Core
  has no independent GitHub updater competing with FAIR Connect.
- The official `Plugin ID` is `did:plc:za2truzcfsikfjstwighghky`. Its PLC
  document resolves to the GitHub latest-release metadata URL. Repository
  Actions has the matching `FAIR_DID` variable and the
  `FAIR_VERIFICATION_KEY_PRIVATE` / `FAIR_VERIFICATION_KEY_PUBLIC` secrets.
  The release workflow checks the header against the variable before building;
  rotation keys remain local. Only the metadata preparation step receives the
  verification keys; PR checks use ephemeral test keys.
- `bin/set-plugin-id.php <did> [plugin.php]` writes a real PLC DID issued through standard FAIR tooling
  into the plugin header. The write is idempotent; changing an existing identity
  is refused. Format validation does not prove DID ownership. DID assignment is
  committed before building/tagging, never patched into a published ZIP. No fake
  `Plugin ID` is shipped before the publisher issues it.
- The first complete public FAIR package is `0.3.4`, published by Actions with
  ZIP, checksum and signed metadata. Version `0.3.3` was published as an empty
  public GitHub Release and is left unchanged. Releases are created manually
  first; publishing the release pushes its tag, and the Actions workflow
  completes the existing release with the production ZIP, checksum and signed
  metadata without overwriting existing assets. Empty releases such as `0.3.5`
  carry no package and are skipped by FAIR history; releases with assets but
  missing metadata still block a newer version. A package without a DID remains
  manually installable/updateable from its production ZIP. Automatic FAIR
  updates require a real publisher and DID.
- Settings → AAuth → Overview explains manual installation, FAIR updates and
  the effects of FAIR Connect, links to its documentation and GitHub Releases,
  and shows the DID only when a valid PLC identifier exists in the package.
- `AAuth\Admin\AddonCatalog` owns the local addon catalog and keeps the existing
  `aauth/settings/addons` extension point. Fields: `id`, `label`, `description`,
  `region`, `type` (`free`/`paid`, empty until selected), `did`, `product_url`,
  `releases_url`, `availability` (`available`/`unavailable`), and the existing
  `active`, `url`, `link_label`, `external` settings-link fields.
- Known addons are listed without invented product URLs or prices. An offer
  needs `availability: available`, a selected type and an HTTPS source:
  `releases_url` for free packages, `product_url` for paid ones. No install/buy
  link is shown otherwise. URL credentials and unsafe schemes are rejected.
  Active addons retain their existing internal settings links. DID is shown
  only for a complete available offer; its provenance must be checked by the
  publisher. Catalog rendering performs no remote requests or telemetry.
- English UI strings have Russian and Simplified Chinese translations bundled
  in the production package. No dependency on WordPress.org translation packs.

## Publisher contract and checks

See [release-pipeline.md](release-pipeline.md) for immutable ZIP publication.
`bin/prepare-fair-release.py <version> ddhq-projects/aauth <dist>` validates the
production ZIP, reads previous snapshots from GitHub and resolves the DID from
PLC Directory. It invokes `bin/generate-fair-release.php` with pinned Pulse
services; it never creates, edits or uploads a GitHub release.

Metadata comes from `aauth/aauth.php` in the ZIP. The adapter fixes Pulse's
WordPress requirement fallback, uses the release commit timestamp, includes a
security information URL and adds artifact language `en` for Connect. All bundled
translations remain in the single ZIP. Stable release records are preserved as
JSON values, including object/array types; replay reuses the saved canonical
snapshot bytes. Changed bytes require a new version. Historical ZIP-only
releases predating the FAIR channel are not retroactively modified.

The signing key pair must match and its public key must be authorized by the
resolved DID document at the expected GitHub metadata endpoint. Pulse signs the
exact ZIP. Sodium verifies the result using WordPress's signature format before
the workflow can publish it. Compatibility checks execute the actual Connect
1.5.0 download hook and WordPress 6.4 verifier with an offline WordPress host stub;
they do not simulate a full WordPress installation or external provider login.

Git Updater chooses a release asset by slug prefix in the inspected version:
`aauth-<version>.zip` must precede `.zip.sha256` in release assets. The publisher
uploads them sequentially. Do not introduce other matching assets ahead of ZIP.

`bin/verify-fair-release.php <metadata.json> <did> <version> <zip>` checks the FAIR metadata's
package identity, release version, single GitHub release artifact, local checksum
and presence of a signature. It rejects Source code ZIP URLs. This is a contract
check, not signature verification; FAIR Connect must verify the signature during
the actual installation/update. Inspect GitHub API asset URLs with an octet-stream
request and compare bytes with the local production ZIP when verifying the host.

## Current limitations

The official DID, Actions credentials, Pulse adapter and three-asset publisher
are implemented. Offline signature/metadata compatibility and public release
delivery are verified; discovery in an aggregator, first installation, update after manual installation,
auto-update cron and continuity during outages have not yet been demonstrated.
Source inspection does not substitute for those checks.

The operator instructions and observed production ddpa.ru state live in
[distribution RFC](../../../../docs/rfc/261230-promo/rfc.md).
The existing `aauth/aauth.php` installation on ddpa.ru is 0.3.2 without a DID;
bootstrap it with a production ZIP containing the real DID before testing the
next update via FAIR. Legacy `_aauth` projections and MU loaders need a separate
migration and are not FAIR update targets. Missing update infrastructure must
not gate AAuth's login functionality.

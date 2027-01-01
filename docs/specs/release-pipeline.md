---
title: "AAuth release pipeline: tag-triggered GitHub Release"
status: done
completed: 2026-12-30
updated: 2027-01-01
rfc: ../../../../docs/rfc/archive/2612/261230-aauth-release-pipeline.md
---

# Spec: AAuth release pipeline

## Implemented Behavior

- **Trigger and version contract.** `.github/workflows/release.yml` runs on a
  pushed tag matching `MAJOR.MINOR.PATCH` or `MAJOR.MINOR.PATCH-prerelease`
  (for example `0.3.2`). The tag must exactly match both the `Version:`
  header and the `AAUTH_VERSION` constant in `aauth.php`; a mismatch or an
  invalid version stops the build. The workflow defaults to
  `contents: read`; only the `publish` job gets `contents: write`. All package
  releases share a concurrency group with `cancel-in-progress: false` so two
  tags cannot race history reads and latest publication. The release commit
  must belong to `main`.
- **Manual verification.** `workflow_dispatch` on `main` takes a `version`,
  builds and signs it, and saves `signed-release-dist` as an Actions artifact.
  It does not publish or edit a GitHub release. Only a tag push can run `publish`.
- **Package identity.** Before building, the workflow requires a valid PLC DID
  in the repository Actions variable `FAIR_DID` matching the `Plugin ID` header
  in `aauth.php`. A missing variable or mismatched identity stops the build.
- **Quality gate.** `.github/workflows/quality.yml` runs only on pull
  requests: PHPUnit, `composer lint` and `php -l` on PHP `8.2` and `8.4`.
  A separate FAIR job tests Pulse/Connect interoperability and history decisions
  without production keys. Release runs repeat the interoperability checks;
  full core PHPUnit/lint checks remain PR-only.
- **Production build.** `bin/build-release.sh [expected-version]` is the only
  build path for local use and CI. It refuses a dirty Git working tree, checks
  the plugin version, copies only the plugin runtime/metadata allowlist (`aauth.php`, `readme.txt`,
  `src/`, `assets/`, `languages/`) into `tmp/release/aauth`, installs
  production dependencies from `composer.lock` with `composer install --no-dev
  --prefer-dist --no-interaction --no-progress --optimize-autoloader`, removes
  Composer metadata from the package, prunes vendor tests/docs/examples/CI and
  changelog/metadata files (keeping license files), and writes a deterministic
  `dist/aauth-<version>.zip` plus `dist/aauth-<version>.zip.sha256` (standard
  `sha256sum` line format). The archive is a WordPress plugin ZIP containing
  only the plugin files and the Composer `vendor/` runtime dependencies;
  `composer.json`/`composer.lock` are build inputs only, the repository
  `vendor/` is never used, and no npm/`wp-scripts` step is involved.
- **Release verification.** The build job runs `bin/verify-release.sh` before
  uploading the CI artifact. It checks versions, checksum, the single `aauth/`
  root, production dependencies and forbidden development/secret/VCS files.
  Clean-WordPress and FAIR integration remain separate acceptance checks.
- **Signing and metadata.** `bin/prepare-fair-release.py` validates the archive,
  downloads the most recent preceding stable FAIR snapshot and any canonical
  snapshot for the current version, and resolves the real DID. A published
  release without metadata is the expected manual-release target and gets its
  initial metadata; an empty intermediate stable release with no assets does
  not block history, while an intermediate release carrying assets without
  metadata is rejected as a skipped package. The PHP adapter
  uses Pulse commit `1afe42cbd3df2e6c171e388cba77ec74f40f9f6e` and its lockfile.
  It checks the key pair, DID verification method and endpoint, signs the exact
  ZIP, verifies the signature with Sodium, and normalizes metadata from the
  packaged header. Requirements are not reduced, timestamps use the commit,
  previous stable records are preserved, and retries retain canonical bytes.
  Pulse's publisher, source archive fallback and metadata overwrite are not used.
- **Publishing and immutability.** `bin/publish-release.sh <version>
  <owner/repository> [dist]` requires the local ZIP/checksum/metadata set and
  validates its metadata contract using `FAIR_DID`. It fails on
  GitHub API errors instead of treating them as an absent release. Missing
  assets are added to the existing release, whether draft or already published,
  so a release created manually before the build is completed by Actions; a
  draft is created only when no release exists yet. ZIP uploads before SHA and
  metadata, sequentially, for Git Updater's slug-prefix selection. Existing
  assets are downloaded and compared byte for byte before any mutation.
  Identical published assets are a no-op. A mismatch, including in a draft,
  stops publication. No `--clobber`, asset deletion or changes to published
  notes occur. Stable versions become latest; prereleases are marked prerelease
  and not latest. All three files are downloaded and compared again before a
  draft is made public. An empty public release without FAIR metadata is a
  normal manual-release starting point; a public release that already carries
  package assets is also completed by adding only the missing assets.
- **Build sources.** Composer source fallback can differ from a dist export;
  a non-dist dependency installation stops the build and asks for a retry.
  VCS metadata is also explicitly pruned. This keeps production archives
  reproducible when a dependency dist endpoint temporarily fails.
- **Helper scripts.** `bin/test-release.sh` covers build/version/archive
  failures, deterministic builds, DID writes and the FAIR metadata contract.
  `python3 bin/test-publish-release.py` tests publisher retries, immutability,
  upload order, partial drafts, API failure and local checksum validation
  against a local `gh` double with no GitHub writes. The Quality workflow runs
  publisher tests alongside PHP tests/lint. `bin/smoke-release.sh` remains
  a separate clean-WordPress smoke tool.
- **FAIR checks.** `bin/test-fair-release.php` executes real pinned Connect
  parsing/download/signature code with WordPress 6.4 and ephemeral keys. It tests
  altered ZIPs, wrong keys/signatures, deterministic generation, stable history,
  canonical retries and missing inputs. `bin/test-fair-history.py` covers GitHub
  selection, legacy snapshots, incomplete releases, prereleases and API errors.
  The local composite action pins Pulse, Connect, WordPress and checkout commits.

## Key Decisions

- Release notes and assets are managed through `gh release` with
  `GH_TOKEN=${github.token}`; no PAT is required. The repository has the
  verification-key secrets only in the signing step. Rotation keys are not in CI.
- Re-runs intentionally do not overwrite release notes/title, matching the
  requirement to preserve manual additions.

## Deviations from the RFC

- Added `bin/check-release-version.sh`, `bin/release-lib.sh` and
  `bin/test-release.sh` as small supporting scripts; the RFC named the build
  and verify scripts and allowed equivalent workflow steps for version checks.
- The clean-WordPress smoke is a dedicated step using WP-CLI/MySQL instead of
  `wp-env`, as permitted by the RFC.

## Known Limitations and Next Steps

- Only the core `aauth` plugin is released; addon releases, WordPress.org SVN,
  automatic changelog generation, production deploy and live FAIR
  installation/update acceptance remain separate; see
  [distribution.md](distribution.md).
- No top-level `LICENSE` file exists in the repository yet. Dependency license
  files are retained; adding a root license also requires updating the build and
  verifier allowlists.

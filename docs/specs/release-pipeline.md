---
title: "AAuth release pipeline: tag-triggered GitHub Release"
status: done
completed: 2026-12-30
rfc: ../../../../docs/rfc/archive/2612/261230-aauth-release-pipeline.md
---

# Spec: AAuth release pipeline

## Implemented Behavior

- **Trigger and version contract.** `.github/workflows/release.yml` runs on a
  pushed tag matching `MAJOR.MINOR.PATCH` or `MAJOR.MINOR.PATCH-prerelease`
  (for example `0.3.2`). The tag must exactly match both the `Version:`
  header and the `AAUTH_VERSION` constant in `aauth.php`; a mismatch or an
  invalid version stops the build. The workflow defaults to
  `contents: read`; only the `publish` job gets `contents: write`. Runs for the
  same tag share the `release-<tag>` concurrency group with
  `cancel-in-progress: false`.
- **Quality gate.** `.github/workflows/quality.yml` runs only on pull
  requests: PHPUnit, `composer lint` and `php -l` on PHP `8.2` and `8.4`.
  The release workflow does not run quality checks.
- **Production build.** `bin/build-release.sh [expected-version]` is the only
  build path for local use and CI. It refuses a dirty Git working tree, checks
  the plugin version, copies only the plugin runtime allowlist (`aauth.php`,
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
- **Release workflow scope.** The workflow only builds and uploads the plugin
  archive; it does not run archive verification, release-script tests, or a
  clean-WordPress smoke install (those scripts remain available locally).
- **Publishing and idempotency.** The `publish` job runs after a successful
  build. It uses only the built-in `GITHUB_TOKEN`, creates a draft Release
  titled `AAuth <version>` with installation notes and attachment links,
  uploads both files, then publishes it. Stable versions are marked latest;
  prerelease tags are marked `prerelease`. If a Release for the tag already
  exists, it is reused, only the two pipeline-owned assets are replaced
  (`--clobber`), and existing notes and other assets are left untouched. A
  failed build leaves no published release.
- **Helper scripts.** `bin/build-release.sh` builds the archive;
  `bin/release-lib.sh` holds shared version and SHA-256 helpers;
  `bin/verify-release.sh`, `bin/smoke-release.sh` and `bin/test-release.sh`
  remain optional local verification tools.

## Key Decisions

- Release notes and assets are managed through `gh release` with
  `GH_TOKEN=${github.token}`; no PAT or additional repository secrets exist.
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
  automatic changelog generation, version bumping, production deploy and
  artifact signing remain out of scope.
- No `LICENSE` file exists in the repository yet; the build already includes it
  in the allowlist once it is added.

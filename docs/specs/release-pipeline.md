---
title: "AAuth release pipeline: tag-triggered GitHub Release"
status: done
completed: 2026-12-30
rfc: ../../../../docs/rfc/archive/2612/261230-aauth-release-pipeline.md
---

# Spec: AAuth release pipeline

## Implemented Behavior

- **Trigger and version contract.** `.github/workflows/release.yml` runs on a
  pushed tag matching `vMAJOR.MINOR.PATCH` or
  `vMAJOR.MINOR.PATCH-prerelease`. The tag must be reachable from `main`; the
  version without the leading `v` must exactly match both the `Version:` header
  and the `AAUTH_VERSION` constant in `aauth.php`. Invalid tags, tags outside
  `main`, and version mismatches stop the pipeline before building. The
  workflow defaults to `contents: read`; only the `publish` job gets
  `contents: write`. Runs for the same tag share the `release-<tag>` concurrency
  group with `cancel-in-progress: false`.
- **Quality gate.** `quality` runs inline inside `release.yml` on PHP `8.2`
  and `8.4`: PHPUnit, `composer lint` and `php -l`. Quality no longer has its
  own push/PR workflow; the Actions page shows only the release pipeline.
- **Production build.** `bin/build-release.sh [expected-version]` is the only
  build path for local use and CI. It refuses a dirty Git working tree, checks
  the plugin version, copies the runtime allowlist (`aauth.php`, `src/`,
  `assets/`, `languages/`, `README.md`, and `LICENSE` when present) into
  `tmp/release/aauth`, installs production dependencies from `composer.lock`
  with `composer install --no-dev --prefer-dist --no-interaction --no-progress
  --optimize-autoloader`, removes Composer metadata from the package, and
  writes a deterministic `dist/aauth-<version>.zip` plus
  `dist/aauth-<version>.zip.sha256` (standard `sha256sum` line format).
  `composer.json`/`composer.lock` are build inputs only; the repository
  `vendor/` is never used. `dist/` is Git-ignored and no npm/`wp-scripts` step
  is involved.
- **Archive verification.** `bin/verify-release.sh <zip> <version>` checks the
  SHA-256 companion, unpacks the archive, and rejects archives that do not have
  exactly one `aauth/` root, lack `aauth.php`, `vendor/autoload.php`, `src/`,
  `assets/`, `languages/`, or any production package from `composer.lock`,
  contain a wrong version, contain dev packages (`phpunit`, `phpcs`,
  `wp-coding-standards` and the rest of `packages-dev`), contain forbidden
  paths (`tests/`, `.git/`, `.github/`, `node_modules/`, `docs/`, `.env*`,
  development configs, logs), or have a mismatched SHA-256 file.
- **Clean-WordPress smoke.** `bin/smoke-release.sh <zip> <version>` verifies
  the archive, installs WordPress and the unzipped package into a fresh
  database, activates AAuth, requests `Settings → AAuth` over HTTP as an
  administrator, checks for fatal/critical errors and the WordPress debug log,
  and confirms the bundled `languages/` catalog loads through the `aauth`
  textdomain.
- **Publishing and idempotency.** The `publish` job runs only after validation,
  quality, build, verification and smoke succeed. It uses only the built-in
  `GITHUB_TOKEN`, creates a draft Release titled `AAuth <version>` with
  installation notes and attachment links, uploads both files, then publishes
  it. Stable versions are marked latest; prerelease tags are marked
  `prerelease`. If a Release for the tag already exists, it is reused, only the
  two pipeline-owned assets are replaced (`--clobber`), and existing notes and
  other assets are left untouched. A failed upstream job leaves no published
  release.
- **Helper scripts.** `bin/check-release-version.sh <version>` performs the
  tag-version check in the workflow; `bin/release-lib.sh` holds shared version
  and SHA-256 helpers; `bin/test-release.sh` exercises build determinism and
  rejects dirty trees, wrong versions, missing files/packages, dev files,
  extra root files and SHA mismatches.

## Key Decisions

- Release notes and assets are managed through `gh release` with
  `GH_TOKEN=${github.token}`; no PAT or additional repository secrets exist.
- Re-runs intentionally do not overwrite release notes/title, matching the
  requirement to preserve manual additions.
- The smoke check uses WP-CLI, a clean WordPress download and the CI MySQL
  service rather than `wp-env`, so the release job stays independent of the
  local Docker setup while still installing the actual built ZIP into a clean
  WordPress.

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

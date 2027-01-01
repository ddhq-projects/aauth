#!/usr/bin/env bash
# Build the distributable AAuth plugin archive from a clean Git checkout.
#
# Usage: bin/build-release.sh [expected-version]
#
# Produces:
#   dist/aauth-<version>.zip
#   dist/aauth-<version>.zip.sha256
#
# Runtime files are copied from an explicit allowlist; Composer dependencies
# are installed from composer.lock with --no-dev into the staging directory.
set -euo pipefail

BIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=release-lib.sh
source "$BIN_DIR/release-lib.sh"

if [ "$#" -gt 1 ]; then
  printf 'Usage: %s [expected-version]\n' "$0" >&2
  exit 2
fi

ROOT="$(release_root)"
cd "$ROOT"

command -v git >/dev/null 2>&1 || release_die "git is required"
git rev-parse --is-inside-work-tree >/dev/null 2>&1 || release_die "$ROOT is not a Git checkout"

if [ -n "$(git status --porcelain)" ]; then
  printf 'release: working tree is not clean:\n' >&2
  git status --short >&2 || true
  release_die "commit or stash changes before building a release"
fi

release_read_versions "$ROOT/aauth.php"
if ! release_is_valid_version "$RELEASE_VERSION_HEADER"; then
  release_die "invalid version in aauth.php: '$RELEASE_VERSION_HEADER'"
fi
if [ "$RELEASE_VERSION_HEADER" != "$RELEASE_VERSION_CONSTANT" ]; then
  release_die "version mismatch in aauth.php: Version: header is '$RELEASE_VERSION_HEADER', AAUTH_VERSION is '$RELEASE_VERSION_CONSTANT'"
fi

VERSION="$RELEASE_VERSION_HEADER"

EXPECTED="${1:-}"
if [ -n "$EXPECTED" ]; then
  release_require_version "$ROOT/aauth.php" "$EXPECTED"
  VERSION="$EXPECTED"
fi

command -v composer >/dev/null 2>&1 || release_die "composer is required"
command -v zip >/dev/null 2>&1 || release_die "zip is required"

STAGING_ROOT="$ROOT/tmp/release"
STAGING="$STAGING_ROOT/aauth"
DIST="$ROOT/dist"

rm -rf "$STAGING_ROOT"
mkdir -p "$STAGING" "$DIST"

# Runtime allowlist. New runtime paths must be added here explicitly.
for item in aauth.php readme.txt src assets languages; do
  if [ -e "$ROOT/$item" ]; then
    cp -R "$ROOT/$item" "$STAGING/$item"
  fi
done

for required in aauth.php readme.txt src assets languages; do
  [ -e "$STAGING/$required" ] || release_die "required runtime path missing: $required"
done

# Never carry local junk into the package.
find "$STAGING" -name '.DS_Store' -delete 2>/dev/null || true

cp "$ROOT/composer.json" "$ROOT/composer.lock" "$STAGING/"

COMPOSER_ALLOW_SUPERUSER=1 composer install \
  --working-dir="$STAGING" \
  --no-dev \
  --prefer-dist \
  --no-interaction \
  --no-progress \
  --optimize-autoloader

# A source fallback may include different files than the package's dist export.
# Refuse it rather than publish different bytes for the same locked build.
php -r '
$installed = json_decode(file_get_contents($argv[1]), true);
foreach ($installed["packages"] ?? [] as $package) {
    if (($package["installation-source"] ?? "") !== "dist") {
        fwrite(STDERR, "release: dependency was not installed from dist: " . $package["name"] . "; retry when its dist download is available\n");
        exit(1);
    }
}
' "$STAGING/vendor/composer/installed.json"

# composer.json and composer.lock are build inputs, not runtime files.
rm -f "$STAGING/composer.json" "$STAGING/composer.lock"

# Composer may fall back to a source checkout after a dist download failure.
# Source installs must not leak VCS history into the production package.
find "$STAGING/vendor" -name .git -prune -exec rm -rf {} +

# Drop package files that are never loaded at runtime: tests, docs, examples,
# CI config, changelogs and Composer metadata. License files are kept.
find "$STAGING/vendor" -type d \( -iname tests -o -iname docs -o -iname examples -o -iname benchmarks -o -iname .github \) \
  -prune -exec rm -rf {} +
find "$STAGING/vendor" -type f \( \
  -iname '*.md' -o -iname '*.markdown' -o -iname '*.rst' -o \
  -iname 'CHANGELOG*' -o -iname 'README*' -o -iname 'UPGRADING*' -o \
  -iname 'CONTRIBUTING*' -o -iname 'CODE_OF_CONDUCT*' -o \
  -iname 'ISSUE_TEMPLATE*' -o -iname 'PULL_REQUEST_TEMPLATE*' -o \
  -name 'composer.json' -o -name 'composer.lock' -o \
  -name 'phpunit.xml*' -o -name 'psalm.xml' -o -name 'psalm-autoload.php' -o \
  -name '.gitignore' -o -name '.editorconfig' -o -name '.travis.yml' -o -name '.scrutinizer.yml' -o \
  -name 'build-phar.sh' -o -name 'build_phar.php' -o -name 'index.html' -o \
  -name 'VERSION' -o -name 'AUTHORS' -o -name 'random_compat.phar.pubkey*' \
\) -delete
find "$STAGING" -type d -empty -delete

# Normalize permissions and timestamps for a reproducible archive.
find "$STAGING" -type d -exec chmod 755 {} +
find "$STAGING" -type f -exec chmod 644 {} +
TZ=UTC find "$STAGING" -exec touch -t 202001010000 {} +

(
  cd "$STAGING_ROOT"
  find aauth -print | LC_ALL=C sort > "$STAGING_ROOT/filelist.txt"
  rm -f "$STAGING_ROOT/aauth-$VERSION.zip"
  zip -X -q "$STAGING_ROOT/aauth-$VERSION.zip" -@ < "$STAGING_ROOT/filelist.txt"
)

mv -f "$STAGING_ROOT/aauth-$VERSION.zip" "$DIST/aauth-$VERSION.zip"
release_write_sha256_file "$DIST/aauth-$VERSION.zip"

printf 'Built dist/aauth-%s.zip\n' "$VERSION"
printf 'Wrote dist/aauth-%s.zip.sha256\n' "$VERSION"

#!/usr/bin/env bash
# Verify a built AAuth release archive and its SHA-256 companion.
#
# Usage: bin/verify-release.sh <zip> <version>
set -euo pipefail

BIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=release-lib.sh
source "$BIN_DIR/release-lib.sh"

if [ "$#" -ne 2 ]; then
  printf 'Usage: %s <zip> <version>\n' "$0" >&2
  exit 2
fi

ROOT="$(release_root)"
ARCHIVE="$1"
EXPECTED_VERSION="$2"

release_is_valid_version "$EXPECTED_VERSION" || release_die "invalid expected version '$EXPECTED_VERSION'"

[ -f "$ARCHIVE" ] || release_die "archive not found: $ARCHIVE"

ARCHIVE_DIR="$(cd "$(dirname "$ARCHIVE")" && pwd)"
ARCHIVE="$ARCHIVE_DIR/$(basename "$ARCHIVE")"
SHA_FILE="${ARCHIVE}.sha256"

[ -f "$SHA_FILE" ] || release_die "SHA-256 file not found: $SHA_FILE"

sha_line="$(head -n 1 "$SHA_FILE")"
recorded_hash="$(printf '%s\n' "$sha_line" | awk '{print $1}')"
recorded_name="$(printf '%s\n' "$sha_line" | awk '{print $2}')"
recorded_name="${recorded_name#\*}"

printf '%s\n' "$recorded_hash" | grep -Eq '^[0-9a-fA-F]{64}$' || release_die "invalid SHA-256 line in $SHA_FILE"

actual_hash="$(release_sha256_file "$ARCHIVE")"
recorded_hash_lower="$(printf '%s' "$recorded_hash" | tr 'A-F' 'a-f')"
if [ "$recorded_hash_lower" != "$actual_hash" ]; then
  release_die "SHA-256 mismatch for $(basename "$ARCHIVE"): file records $recorded_hash, archive has $actual_hash"
fi

if [ -n "$recorded_name" ] && [ "$recorded_name" != "$(basename "$ARCHIVE")" ]; then
  release_die "SHA-256 file names '$recorded_name', expected '$(basename "$ARCHIVE")'"
fi

UNPACK_ROOT="$(mktemp -d "${TMPDIR:-/tmp}/aauth-verify.XXXXXX")"
trap 'rm -rf "$UNPACK_ROOT"' EXIT

mkdir -p "$UNPACK_ROOT/unpacked"
unzip -q "$ARCHIVE" -d "$UNPACK_ROOT/unpacked" || release_die "cannot unpack archive: $ARCHIVE"

UNPACKED="$UNPACK_ROOT/unpacked"
top_level_count="$(find "$UNPACKED" -mindepth 1 -maxdepth 1 -print | wc -l | tr -d ' ')"
if [ "$top_level_count" -ne 1 ]; then
  release_die "archive must contain exactly one root directory, found $top_level_count top-level entries"
fi

ARCHIVE_ROOT="$(find "$UNPACKED" -mindepth 1 -maxdepth 1 -print)"
if [ ! -d "$ARCHIVE_ROOT" ] || [ "$(basename "$ARCHIVE_ROOT")" != "aauth" ]; then
  release_die "archive root must be a directory named aauth"
fi

PLUGIN="$ARCHIVE_ROOT"

for required in aauth.php readme.txt vendor/autoload.php src assets languages; do
  [ -e "$PLUGIN/$required" ] || release_die "missing required path in archive: aauth/$required"
done

release_require_version "$PLUGIN/aauth.php" "$EXPECTED_VERSION"

# Top-level contents must stay within the runtime allowlist.
ALLOWED_TOP_LEVEL=" aauth.php readme.txt src assets languages vendor "
while IFS= read -r entry; do
  [ -n "$entry" ] || continue
  name="$(basename "$entry")"
  case "$ALLOWED_TOP_LEVEL" in
    *" $name "*) ;;
    *) release_die "forbidden path in archive: aauth/$name" ;;
  esac
done < <(find "$PLUGIN" -mindepth 1 -maxdepth 1 -print)

# Production packages from composer.lock must be present; dev packages absent.
if ! php -r '
$lockPath = $argv[1];
$plugin = $argv[2];
$lock = json_decode((string) file_get_contents($lockPath), true);
if (!is_array($lock)) {
    fwrite(STDERR, "cannot read composer.lock\n");
    exit(1);
}
$missing = [];
foreach (($lock["packages"] ?? []) as $package) {
    if (!is_dir($plugin . "/vendor/" . $package["name"])) {
        $missing[] = $package["name"];
    }
}
$dev = [];
foreach (($lock["packages-dev"] ?? []) as $package) {
    if (is_dir($plugin . "/vendor/" . $package["name"])) {
        $dev[] = $package["name"];
    }
}
if ($missing !== []) {
    fwrite(STDERR, "missing production packages: " . implode(", ", $missing) . "\n");
    exit(1);
}
if ($dev !== []) {
    fwrite(STDERR, "dev packages present: " . implode(", ", $dev) . "\n");
    exit(1);
}
' "$ROOT/composer.lock" "$PLUGIN"; then
  release_die "composer package verification failed"
fi

for vendor_dir in phpunit squizlabs wp-coding-standards phpcsstandards dealerdirect phar-io sebastian theseer myclabs nikic; do
  if [ -e "$PLUGIN/vendor/$vendor_dir" ]; then
    release_die "dev package present in archive: aauth/vendor/$vendor_dir"
  fi
done

# Forbidden dev/test/config paths outside vendor.
for pattern in \
  '.git' '.github' 'tests' 'docs' 'node_modules' 'tmp' 'dist' \
  '.phpunit.cache' '.learnings' '.claude' 'artifacts' '.DS_Store' \
  '.env' '.env.*' '*.log' '*.log.*' \
  'phpunit.xml' 'phpunit.xml.dist' 'phpcs.xml' 'phpcs.xml.dist' \
  'package.json' 'package-lock.json' 'playwright.config.js' '.wp-env.json' \
  'Makefile' 'composer.json' 'composer.lock'; do
  found="$(find "$PLUGIN" -path "$PLUGIN/vendor" -prune -o -name "$pattern" -print | head -n 1 || true)"
  if [ -n "$found" ]; then
    release_die "forbidden path in archive: ${found#"$PLUGIN"/}"
  fi
done

# Secrets and VCS metadata are forbidden everywhere, including vendor.
for pattern in '.git' '.env' '.env.*' '.DS_Store'; do
  found="$(find "$PLUGIN" -name "$pattern" -print | head -n 1 || true)"
  if [ -n "$found" ]; then
    release_die "forbidden path in archive: ${found#"$PLUGIN"/}"
  fi
done

printf 'Verified %s (aauth %s)\n' "$ARCHIVE" "$EXPECTED_VERSION"

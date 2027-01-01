#!/usr/bin/env bash
# Exercise the release build and verification scripts, including negative cases.
#
# Usage: bin/test-release.sh
set -euo pipefail

BIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=release-lib.sh
source "$BIN_DIR/release-lib.sh"

ROOT="$(release_root)"
TMP="$(mktemp -d "${TMPDIR:-/tmp}/aauth-release-test.XXXXXX")"
trap 'rm -rf "$TMP"' EXIT

WORK="$TMP/repo"
mkdir -p "$WORK"
command -v rsync >/dev/null 2>&1 || release_die "rsync is required for release script tests"

rsync -a \
  --exclude=.git \
  --exclude=dist \
  --exclude=tmp \
  --exclude=vendor \
  --exclude=node_modules \
  --exclude=.phpunit.cache \
  --exclude=.learnings \
  --exclude=artifacts \
  "$ROOT/" "$WORK/"

cd "$WORK"
git init -q
git config user.email "release-test@example.com"
git config user.name "Release test"
git add -A
git commit -qm "release test snapshot"

release_read_versions "$WORK/aauth.php"
VERSION="$RELEASE_VERSION_HEADER"
DIST="$WORK/dist/aauth-$VERSION.zip"

fail() {
  printf 'FAIL: %s\n' "$*" >&2
  exit 1
}

pass() {
  printf 'ok - %s\n' "$*"
}

# The FAIR identifier is a real, stable release input, never a build placeholder.
sed '/^ \* Plugin ID:/d' "$WORK/aauth.php" > "$TMP/plugin.php"
php "$WORK/bin/set-plugin-id.php" 'did:plc:abcdefghijklmnopqrstuvwx' "$TMP/plugin.php" >/dev/null
before="$(release_sha256_file "$TMP/plugin.php")"
php "$WORK/bin/set-plugin-id.php" 'did:plc:abcdefghijklmnopqrstuvwx' "$TMP/plugin.php" >/dev/null
[ "$before" = "$(release_sha256_file "$TMP/plugin.php")" ] || fail "DID write is not idempotent"
if php "$WORK/bin/set-plugin-id.php" 'did:plc:bcdefghijklmnopqrstuvwxy2' "$TMP/plugin.php" >/dev/null 2>&1; then
  fail "DID writer changed an existing identity"
fi
if php "$WORK/bin/set-plugin-id.php" 'not-a-did' "$TMP/plugin.php" >/dev/null 2>&1; then
  fail "DID writer accepted a placeholder"
fi
[ "$before" = "$(release_sha256_file "$TMP/plugin.php")" ] || fail "rejected DID changed the file"
pass "DID writes are validated, idempotent and preserve existing identities"

# Dirty worktree must fail before doing any build work.
touch "$WORK/untracked-release-test.tmp"
if "$WORK/bin/build-release.sh" >/dev/null 2>&1; then
  fail "build-release.sh accepted a dirty working tree"
fi
rm -f "$WORK/untracked-release-test.tmp"
pass "build rejects dirty working tree"

# Wrong expected version must fail.
if "$WORK/bin/build-release.sh" "9.9.9" >/dev/null 2>&1; then
  fail "build-release.sh accepted a wrong expected version"
fi
pass "build rejects wrong expected version"

# Successful build.
"$WORK/bin/build-release.sh" "$VERSION" >/dev/null
[ -f "$DIST" ] || fail "build did not create $DIST"
[ -f "$DIST.sha256" ] || fail "build did not create $DIST.sha256"
"$WORK/bin/verify-release.sh" "$DIST" "$VERSION" >/dev/null
pass "build creates archive and SHA-256 that verify accepts"

# Validate the Beacon-to-GitHub artifact contract without contacting a server.
php -r '
$metadata = [
    "id" => "did:plc:abcdefghijklmnopqrstuvwx", "type" => "wp-plugin",
    "slug" => "aauth", "filename" => "aauth/aauth.php",
    "releases" => [["version" => $argv[2], "artifacts" => ["package" => [[
        "url" => "https://github.com/ddhq-projects/aauth/releases/download/" . $argv[2] . "/aauth-" . $argv[2] . ".zip",
        "checksum" => "sha256:" . hash_file("sha256", $argv[1]), "signature" => "fixture-signature",
    ]]]]],
];
file_put_contents($argv[3], json_encode($metadata));
' "$DIST" "$VERSION" "$TMP/metadata.json"
php "$WORK/bin/verify-fair-release.php" "$TMP/metadata.json" 'did:plc:abcdefghijklmnopqrstuvwx' "$VERSION" "$DIST" >/dev/null
for defect in checksum signature url; do
  php -r '
  $data = json_decode(file_get_contents($argv[1]), true);
  $data["releases"][0]["artifacts"]["package"][0][$argv[2]] = $argv[2] === "signature" ? "" : "invalid";
  file_put_contents($argv[3], json_encode($data));
  ' "$TMP/metadata.json" "$defect" "$TMP/bad-metadata.json"
  if php "$WORK/bin/verify-fair-release.php" "$TMP/bad-metadata.json" 'did:plc:abcdefghijklmnopqrstuvwx' "$VERSION" "$DIST" >/dev/null 2>&1; then
    fail "FAIR verification accepted invalid $defect"
  fi
done
pass "FAIR metadata matches the ZIP and rejects wrong checksum, signature absence and source URL"

# Deterministic build: the second build must produce the same bytes.
first_hash="$(release_sha256_file "$DIST")"
"$WORK/bin/build-release.sh" "$VERSION" >/dev/null
second_hash="$(release_sha256_file "$DIST")"
[ "$first_hash" = "$second_hash" ] || fail "repeated build is not deterministic ($first_hash != $second_hash)"
pass "repeated build is deterministic"

extract_archive() {
  local dest="$1"
  mkdir -p "$dest"
  unzip -q "$DIST" -d "$dest"
}

repack() {
  local name="$1"
  local source_dir="$2"
  local out_dir="$TMP/negative/$name"
  mkdir -p "$out_dir"
  local out="$out_dir/aauth-$VERSION.zip"
  (cd "$source_dir" && zip -X -q -r "$out" aauth)
  release_write_sha256_file "$out"
  printf '%s\n' "$out"
}

expect_verify_fail() {
  local label="$1"
  local archive="$2"
  if "$WORK/bin/verify-release.sh" "$archive" "$VERSION" >/dev/null 2>&1; then
    fail "verify accepted invalid case: $label"
  fi
  pass "verify rejects $label"
}

# Wrong version inside aauth.php.
extract_archive "$TMP/neg-version"
sed "s/$VERSION/9.9.9/g" "$TMP/neg-version/aauth/aauth.php" > "$TMP/neg-version/aauth/aauth.php.tmp"
mv "$TMP/neg-version/aauth/aauth.php.tmp" "$TMP/neg-version/aauth/aauth.php"
expect_verify_fail "wrong plugin version" "$(repack wrong-version "$TMP/neg-version")"

# Missing packaged card metadata.
extract_archive "$TMP/neg-readme"
rm -f "$TMP/neg-readme/aauth/readme.txt"
expect_verify_fail "missing packaged readme.txt" "$(repack missing-readme "$TMP/neg-readme")"

# Missing vendor/autoload.php.
extract_archive "$TMP/neg-autoload"
rm -f "$TMP/neg-autoload/aauth/vendor/autoload.php"
expect_verify_fail "missing vendor/autoload.php" "$(repack missing-autoload "$TMP/neg-autoload")"

# Missing production package.
extract_archive "$TMP/neg-package"
rm -rf "$TMP/neg-package/aauth/vendor/firebase"
expect_verify_fail "missing production package" "$(repack missing-package "$TMP/neg-package")"

# Dev package/file present.
extract_archive "$TMP/neg-dev"
mkdir -p "$TMP/neg-dev/aauth/vendor/phpunit/phpunit"
touch "$TMP/neg-dev/aauth/vendor/phpunit/phpunit/phpunit.php"
expect_verify_fail "dev package present" "$(repack dev-package "$TMP/neg-dev")"

extract_archive "$TMP/neg-tests"
mkdir -p "$TMP/neg-tests/aauth/tests"
touch "$TMP/neg-tests/aauth/tests/Test.php"
expect_verify_fail "tests/ present" "$(repack tests-dir "$TMP/neg-tests")"

# Extra file outside the single aauth/ root.
extract_archive "$TMP/neg-root"
touch "$TMP/neg-root/outside.txt"
mkdir -p "$TMP/negative/wrong-root"
(cd "$TMP/neg-root" && zip -X -q -r "$TMP/negative/wrong-root/aauth-$VERSION.zip" aauth outside.txt)
release_write_sha256_file "$TMP/negative/wrong-root/aauth-$VERSION.zip"
expect_verify_fail "file outside aauth/ root" "$TMP/negative/wrong-root/aauth-$VERSION.zip"

# SHA-256 mismatch.
mkdir -p "$TMP/negative/bad-sha"
cp "$DIST" "$TMP/negative/bad-sha/"
printf '%064d  aauth-%s.zip\n' 0 "$VERSION" > "$TMP/negative/bad-sha/aauth-$VERSION.zip.sha256"
expect_verify_fail "SHA-256 mismatch" "$TMP/negative/bad-sha/aauth-$VERSION.zip"

printf 'All release script tests passed.\n'

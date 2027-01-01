#!/usr/bin/env bash
# Publish immutable production assets. Requires GH_TOKEN with contents:write.
# Usage: bin/publish-release.sh <version> <owner/repository> [dist-directory]
set -euo pipefail
BIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
source "$BIN_DIR/release-lib.sh"
[ "$#" -ge 2 ] && [ "$#" -le 3 ] || release_die "usage: $0 <version> <owner/repository> [dist-directory]"
VERSION="$1"
REPO="$2"
release_is_valid_version "$VERSION" || release_die "invalid release version: $VERSION"
[[ "$REPO" =~ ^[a-zA-Z0-9_.-]+/[a-zA-Z0-9_.-]+$ ]] || release_die "invalid repository: $REPO"
DIST="${3:-dist}"
ZIP="aauth-$VERSION.zip"
SHA="$ZIP.sha256"
METADATA="fair-metadata.json"
[ -f "$DIST/$ZIP" ] && [ -f "$DIST/$SHA" ] && [ -s "$DIST/$METADATA" ] || release_die "production ZIP, checksum and FAIR metadata are required"
php "$BIN_DIR/verify-fair-release.php" "$DIST/$METADATA" "${FAIR_DID:-}" "$VERSION" "$DIST/$ZIP"
expected="$(release_sha256_file "$DIST/$ZIP")  $ZIP"
[ "$(cat "$DIST/$SHA")" = "$expected" ] || release_die "invalid checksum companion"
TEMP="$(mktemp -d "${TMPDIR:-/tmp}/aauth-publish.XXXXXX")"
trap 'rm -rf "$TEMP"' EXIT

# Listing failures must stop publication, never masquerade as a missing release.
existing="$(gh api --paginate "repos/$REPO/releases?per_page=100" \
  --jq ".[] | select(.tag_name == \"$VERSION\") | [.id, .draft] | @tsv")"
draft=true
missing=()
if [ -n "$existing" ]; then
  read -r id draft <<< "$existing"
  assets="$(gh api --paginate "repos/$REPO/releases/$id/assets?per_page=100" --jq '.[].name')"
  # Compare ALL existing assets before making ANY mutations.
  for asset in "$ZIP" "$SHA" "$METADATA"; do
    if printf '%s\n' "$assets" | grep -Fxq "$asset"; then
      gh release download "$VERSION" --repo "$REPO" --pattern "$asset" --dir "$TEMP"
      cmp -s "$DIST/$asset" "$TEMP/$asset" || release_die "immutable asset differs: $asset; release a new version"
    else
      missing+=("$DIST/$asset")
    fi
  done
  if [ "$draft" != true ]; then
    [ "${#missing[@]}" -eq 0 ] || release_die "published release is incomplete; release a new version"
    printf 'Release %s already published with identical assets; unchanged.\n' "$VERSION"
    exit 0
  fi
else
  cat > "$TEMP/notes.md" <<EOF
AAuth $VERSION

Download \`$ZIP\` and \`$SHA\` from the assets below (the Source code ZIP is not an installable package).
Verify with \`sha256sum -c $SHA\` (macOS: \`shasum -a 256 -c $SHA\`).
In WordPress open Plugins → Add New → Upload Plugin, upload \`$ZIP\` and activate AAuth.
For a manual update, upload the next production ZIP and choose to replace the installed plugin.

FAIR Connect can use the official AAuth Plugin ID: \`${FAIR_DID}\`.
The signed FAIR metadata is published as \`$METADATA\`; installation/update acceptance is tracked separately.
See the [installation guide](https://github.com/$REPO/blob/$VERSION/docs/specs/distribution.md)
and [FAIR Connect documentation](https://github.com/fairpm/fair-plugin#readme) before enabling it.
EOF
  gh release create "$VERSION" --repo "$REPO" --draft --verify-tag \
    --title "AAuth $VERSION" --notes-file "$TEMP/notes.md"
  missing=("$DIST/$ZIP" "$DIST/$SHA" "$DIST/$METADATA")
fi

if [ "${#missing[@]}" -gt 0 ]; then
  # Git Updater picks the first asset matching the slug; upload ZIP before SHA.
  for asset in "${missing[@]}"; do
    gh release upload "$VERSION" "$asset" --repo "$REPO"
  done
fi
# Verify the bytes GitHub serves while the release is still a draft.
mkdir "$TEMP/final"
for asset in "$ZIP" "$SHA" "$METADATA"; do
  gh release download "$VERSION" --repo "$REPO" --pattern "$asset" --dir "$TEMP/final"
  cmp -s "$DIST/$asset" "$TEMP/final/$asset" || release_die "uploaded asset differs: $asset"
done
if [[ "$VERSION" == *-* ]]; then
  gh release edit "$VERSION" --repo "$REPO" --draft=false --prerelease --latest=false
else
  gh release edit "$VERSION" --repo "$REPO" --draft=false --prerelease=false --latest
fi

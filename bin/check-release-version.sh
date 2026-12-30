#!/usr/bin/env bash
# Check that the version in aauth.php matches the expected release version.
#
# Usage: bin/check-release-version.sh <MAJOR.MINOR.PATCH[-prerelease]>
set -euo pipefail

BIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=release-lib.sh
source "$BIN_DIR/release-lib.sh"

if [ "$#" -ne 1 ]; then
  printf 'Usage: %s <version>\n' "$0" >&2
  exit 2
fi

ROOT="$(release_root)"
release_require_version "$ROOT/aauth.php" "$1"
printf '%s\n' "$1"

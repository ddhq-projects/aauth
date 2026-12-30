#!/usr/bin/env bash
# Shared helpers for the AAuth release scripts. Source from bin/*.sh.

release_root() {
  local dir
  dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
  printf '%s\n' "$dir"
}

release_die() {
  printf 'release: %s\n' "$*" >&2
  exit 1
}

release_is_valid_version() {
  local value="$1"
  local pattern='^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(-[0-9A-Za-z-]+(\.[0-9A-Za-z-]+)*)?$'
  [[ "$value" =~ $pattern ]]
}

# Sets RELEASE_VERSION_HEADER and RELEASE_VERSION_CONSTANT from a plugin file.
release_read_versions() {
  local file="$1"
  [ -r "$file" ] || release_die "cannot read $file"

  RELEASE_VERSION_HEADER="$(sed -nE 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([^[:space:]]+)[[:space:]]*$/\1/p' "$file" | head -n 1)"
  RELEASE_VERSION_CONSTANT="$(sed -nE "s/^[[:space:]]*define\('AAUTH_VERSION',[[:space:]]*'([^']+)'\);[[:space:]]*$/\1/p" "$file" | head -n 1)"

  if [ -z "$RELEASE_VERSION_HEADER" ]; then
    release_die "Version: header not found in $file"
  fi
  if [ -z "$RELEASE_VERSION_CONSTANT" ]; then
    release_die "AAUTH_VERSION constant not found in $file"
  fi
}

# Fails unless the expected release version is valid and matches both
# Version: and AAUTH_VERSION in the given plugin file.
release_require_version() {
  local file="$1"
  local expected="$2"

  if ! release_is_valid_version "$expected"; then
    release_die "invalid release version '$expected' (expected MAJOR.MINOR.PATCH[-prerelease])"
  fi

  release_read_versions "$file"

  if [ "$RELEASE_VERSION_HEADER" != "$expected" ] || [ "$RELEASE_VERSION_CONSTANT" != "$expected" ]; then
    release_die "version mismatch for $file: expected '$expected', Version: header is '$RELEASE_VERSION_HEADER', AAUTH_VERSION is '$RELEASE_VERSION_CONSTANT'"
  fi
}

release_sha256_file() {
  local file="$1"
  if command -v sha256sum >/dev/null 2>&1; then
    sha256sum "$file" | awk '{print $1}'
  elif command -v shasum >/dev/null 2>&1; then
    shasum -a 256 "$file" | awk '{print $1}'
  else
    release_die "neither sha256sum nor shasum is available"
  fi
}

release_write_sha256_file() {
  local file="$1"
  local dir
  local base
  dir="$(cd "$(dirname "$file")" && pwd)"
  base="$(basename "$file")"

  if command -v sha256sum >/dev/null 2>&1; then
    (cd "$dir" && sha256sum "$base" > "$base.sha256")
  elif command -v shasum >/dev/null 2>&1; then
    (cd "$dir" && shasum -a 256 "$base" > "$base.sha256")
  else
    release_die "neither sha256sum nor shasum is available"
  fi
}

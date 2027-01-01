#!/bin/sh
# Regenerate AAuth core translation catalogs through WP-CLI i18n.
#
# Usage:
#   bin/i18n.sh core [pot]   core-only POT -> tmp/aauth-core.pot
#   bin/i18n.sh full [all|pot|po|mo]
#                            full catalog -> languages/ (including JWT-owned
#                            `aauth` domain strings), normally run through
#                            aauth-meta/bin/i18n.sh
#
# Core-only extraction never overwrites the published full catalog in
# languages/. The full release checks every expected source before writing
# and fails without touching languages/ when a source is missing.
#
# WP-CLI runner configuration:
#   WP_BIN / AAUTH_WP_BIN   executable (default: wp)
#   WP_ARGS / AAUTH_WP_ARGS optional word-split arguments (e.g. @local)
#   I18N_SOURCE_DIR         source root for full extraction (default: parent of
#                           this checkout, i.e. aauth-meta/includes)

set -eu

PLUGIN_DIR=$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)
LANGUAGES_DIR="$PLUGIN_DIR/languages"
POT_FULL="$LANGUAGES_DIR/aauth.pot"
STABLE_DATE="2026-12-30 00:00+0000"
EXCLUDE="vendor,tests,node_modules,artifacts,bin,assets,docs,languages,tmp"
CORE_INCLUDE="aauth.php,src"
FULL_INCLUDE="aauth/aauth.php,aauth/src,aauth-jwt/src/Admin/SiteHealth.php,aauth-jwt/src/Http/RestController.php,aauth-jwt/src/Http/BearerAuthentication.php,aauth-jwt/src/Token/TokenValidator.php"

WP_BIN="${WP_BIN:-${AAUTH_WP_BIN:-wp}}"
WP_ARGS="${WP_ARGS:-${AAUTH_WP_ARGS:-}}"

wp_cli() {
  # Intentional word splitting: WP_ARGS carries an optional alias such as @local.
  # shellcheck disable=SC2086
  "$WP_BIN" $WP_ARGS "$@"
}

normalize_dates() {
  wp_cli eval-file "$PLUGIN_DIR/bin/i18n-finalize.php" --skip-wordpress
}

fix_perms() {
  chmod 0644 "$LANGUAGES_DIR"/aauth* 2>/dev/null || true
}

core_pot() {
  out="${I18N_OUT:-$PLUGIN_DIR/tmp/aauth-core.pot}"
  mkdir -p "$(dirname "$out")"
  wp_cli i18n make-pot "$PLUGIN_DIR" "$out" \
    --slug=aauth \
    --domain=aauth \
    --package-name="AAuth" \
    --include="$CORE_INCLUDE" \
    --exclude="$EXCLUDE" \
    --headers="{\"POT-Creation-Date\":\"$STABLE_DATE\"}" \
    --skip-audit
  printf 'Core-only POT: %s (published languages/aauth.pot unchanged)\n' "$out"
}

require_full_sources() {
  SOURCE_DIR="${I18N_SOURCE_DIR:-$(dirname "$PLUGIN_DIR")}"
  for file in \
    "$SOURCE_DIR/aauth/aauth.php" \
    "$SOURCE_DIR/aauth/src" \
    "$SOURCE_DIR/aauth-jwt/src/Admin/SiteHealth.php" \
    "$SOURCE_DIR/aauth-jwt/src/Http/RestController.php" \
    "$SOURCE_DIR/aauth-jwt/src/Http/BearerAuthentication.php" \
    "$SOURCE_DIR/aauth-jwt/src/Token/TokenValidator.php"; do
    if [ ! -e "$file" ]; then
      echo "i18n: full catalog source missing: $file" >&2
      exit 1
    fi
  done
}

full_pot() {
  require_full_sources
  mkdir -p "$PLUGIN_DIR/tmp"
  tmp_pot="$PLUGIN_DIR/tmp/aauth.pot.$$"
  trap 'rm -f "$tmp_pot"' EXIT INT TERM
  wp_cli i18n make-pot "$SOURCE_DIR" "$tmp_pot" \
    --slug=aauth \
    --domain=aauth \
    --package-name="AAuth" \
    --include="$FULL_INCLUDE" \
    --exclude="$EXCLUDE" \
    --headers="{\"POT-Creation-Date\":\"$STABLE_DATE\"}" \
    --skip-audit
  mv "$tmp_pot" "$POT_FULL"
  trap - EXIT INT TERM
  normalize_dates
  fix_perms
}

full_po() {
  require_full_sources
  wp_cli i18n update-po "$POT_FULL" "$LANGUAGES_DIR"
  normalize_dates
  fix_perms
}

full_mo() {
  require_full_sources
  for po in "$LANGUAGES_DIR"/aauth-*.po; do
    [ -f "$po" ] || continue
    wp_cli i18n make-mo "$po" "${po%.po}.mo"
  done
  normalize_dates
  fix_perms
}

mode="${1:-core}"
case "$mode" in
  core)
    if [ "${2:-pot}" = "pot" ]; then
      core_pot
    else
      echo "Usage: $0 core [pot]" >&2
      exit 2
    fi
    ;;
  full)
    action="${2:-all}"
    case "$action" in
      pot) require_full_sources; full_pot ;;
      po) full_po ;;
      mo) full_mo ;;
      all) require_full_sources; full_pot; full_po; full_mo ;;
      *) echo "Usage: $0 full [all|pot|po|mo]" >&2; exit 2 ;;
    esac
    ;;
  *)
    echo "Usage: $0 core [pot] | full [all|pot|po|mo]" >&2
    exit 2
    ;;
esac

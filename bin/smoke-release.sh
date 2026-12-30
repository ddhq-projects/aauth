#!/usr/bin/env bash
# Install a built AAuth archive into a clean WordPress and smoke-check it.
#
# Usage: bin/smoke-release.sh <zip> <version>
#
# Requires a reachable MySQL database, WP-CLI, PHP with mysqli/openssl, curl
# and network access (for the WordPress download). Configure via environment:
#   WP_BIN                     WP-CLI executable (default: wp)
#   AAUTH_SMOKE_DB_NAME        database name (default: wordpress)
#   AAUTH_SMOKE_DB_USER        database user (default: root)
#   AAUTH_SMOKE_DB_PASS        database password (default: root)
#   AAUTH_SMOKE_DB_HOST        database host (default: 127.0.0.1)
#   AAUTH_SMOKE_PORT           local PHP server port (default: random free port)
#   AAUTH_SMOKE_WP_DIR         WordPress directory (default: tmp/smoke/wordpress)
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
VERSION="$2"
ARCHIVE_DIR="$(cd "$(dirname "$ARCHIVE")" && pwd)"
ARCHIVE="$ARCHIVE_DIR/$(basename "$ARCHIVE")"

"$BIN_DIR/verify-release.sh" "$ARCHIVE" "$VERSION"

WP_BIN="${WP_BIN:-wp}"
WP_CLI_BIN="$(command -v "$WP_BIN" 2>/dev/null || true)"
[ -n "$WP_CLI_BIN" ] || release_die "WP-CLI not found: $WP_BIN"
command -v php >/dev/null 2>&1 || release_die "php is required"
command -v curl >/dev/null 2>&1 || release_die "curl is required"
command -v unzip >/dev/null 2>&1 || release_die "unzip is required"

DB_NAME="${AAUTH_SMOKE_DB_NAME:-wordpress}"
DB_USER="${AAUTH_SMOKE_DB_USER:-root}"
DB_PASS="${AAUTH_SMOKE_DB_PASS:-root}"
DB_HOST="${AAUTH_SMOKE_DB_HOST:-127.0.0.1}"
ADMIN_USER="${AAUTH_SMOKE_ADMIN_USER:-admin}"
ADMIN_PASS="${AAUTH_SMOKE_ADMIN_PASS:-smoke-password}"

SMOKE_DIR="$ROOT/tmp/smoke"
WP_DIR="${AAUTH_SMOKE_WP_DIR:-$SMOKE_DIR/wordpress}"
rm -rf "$SMOKE_DIR"
mkdir -p "$SMOKE_DIR/extract" "$WP_DIR"

unzip -q "$ARCHIVE" -d "$SMOKE_DIR/extract"

PORT="${AAUTH_SMOKE_PORT:-}"
if [ -z "$PORT" ]; then
  PORT="$(php -r '$s = stream_socket_server("tcp://127.0.0.1:0", $errno, $errstr); if (!$s) { exit(1); } $name = stream_socket_get_name($s, false); fclose($s); echo substr($name, strrpos($name, ":") + 1);')"
fi
SITE_URL="http://127.0.0.1:$PORT"

wp_cli() {
  php -d memory_limit=512M "$WP_CLI_BIN" --path="$WP_DIR" "$@"
}

wp_cli core download --locale=en_US --force --quiet

wp_cli config create \
  --dbname="$DB_NAME" \
  --dbuser="$DB_USER" \
  --dbpass="$DB_PASS" \
  --dbhost="$DB_HOST" \
  --dbprefix=wp_ \
  --force \
  --extra-php <<'PHP'
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
PHP

wp_cli core install \
  --url="$SITE_URL" \
  --title="AAuth release smoke" \
  --admin_user="$ADMIN_USER" \
  --admin_password="$ADMIN_PASS" \
  --admin_email="admin@example.com" \
  --skip-email \
  --quiet

cp -R "$SMOKE_DIR/extract/aauth" "$WP_DIR/wp-content/plugins/aauth"

wp_cli plugin activate aauth --quiet
wp_cli plugin is-active aauth

PHP_SERVER_LOG="$SMOKE_DIR/php-server.log"
php -S "127.0.0.1:$PORT" -t "$WP_DIR" > "$PHP_SERVER_LOG" 2>&1 &
SERVER_PID=$!
trap 'kill "$SERVER_PID" 2>/dev/null || true; wait "$SERVER_PID" 2>/dev/null || true' EXIT

ready=""
for _ in $(seq 1 40); do
  if curl -sS -o /dev/null "$SITE_URL/" 2>/dev/null; then
    ready="yes"
    break
  fi
  sleep 0.25
done
[ -n "$ready" ] || release_die "local WordPress server did not start (see $PHP_SERVER_LOG)"

COOKIE_JAR="$SMOKE_DIR/cookies.txt"
curl -sS -o /dev/null -c "$COOKIE_JAR" "$SITE_URL/wp-login.php"

login_code="$(curl -sS -o "$SMOKE_DIR/login-response.html" -w '%{http_code}' \
  -b "$COOKIE_JAR" -c "$COOKIE_JAR" \
  --data-urlencode "log=$ADMIN_USER" \
  --data-urlencode "pwd=$ADMIN_PASS" \
  --data-urlencode "wp-submit=Log In" \
  --data-urlencode "redirect_to=$SITE_URL/wp-admin/" \
  --data-urlencode "testcookie=1" \
  "$SITE_URL/wp-login.php")"

case "$login_code" in
  302|303) ;;
  *) release_die "admin login failed during smoke test (HTTP $login_code)" ;;
esac

ADMIN_PAGE="$SMOKE_DIR/aauth-page.html"
admin_code="$(curl -sS -o "$ADMIN_PAGE" -w '%{http_code}' \
  -b "$COOKIE_JAR" \
  "$SITE_URL/wp-admin/options-general.php?page=aauth")"

[ "$admin_code" = "200" ] || release_die "Settings → AAuth returned HTTP $admin_code"
grep -q 'aauth_settings' "$ADMIN_PAGE" || release_die "Settings → AAuth page did not render the AAuth settings form"
if grep -Eqi 'Fatal error|Parse error|There has been a critical error' "$ADMIN_PAGE"; then
  release_die "Settings → AAuth page contains a PHP fatal/critical error"
fi

DEBUG_LOG="$WP_DIR/wp-content/debug.log"
if [ -f "$DEBUG_LOG" ] && grep -Eqi 'Fatal error|Parse error|Uncaught' "$DEBUG_LOG"; then
  cat "$DEBUG_LOG" >&2
  release_die "WordPress debug log contains a fatal error after activating AAuth"
fi

# Confirm the bundled languages/ directory is connected to the aauth textdomain.
translated="$(wp_cli eval 'add_filter("locale", static function () { return "ru_RU"; }); \AAuth\I18n\Textdomain::load(); echo __("Continue with %s", "aauth");')"
if [ -z "$translated" ] || [ "$translated" = "Continue with %s" ]; then
  release_die "bundled languages/ catalog was not loaded for ru_RU (got: '$translated')"
fi

printf 'Smoke passed: aauth %s activated in clean WordPress; Settings → AAuth opened; languages loaded.\n' "$VERSION"

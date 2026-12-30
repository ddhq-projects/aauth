# aauth — local development via wp-env (see .wp-env.json)
# Usage: make <target>   |   make help

WP_ENV = npx wp-env
PORT   = 8899
SITE   = http://localhost:$(PORT)
USER   = aauth-smoke-test

.DEFAULT_GOAL := help
.PHONY: help install up start stop restart destroy reset update xdebug logs tail cli bash wp status e2e

up: ## start the environment (http://localhost:8890, admin/password)
	$(WP_ENV) start

start: up ## alias for `make up`

install: ## install node deps (@wordpress/env)
	npm install


stop: ## stop the environment
	$(WP_ENV) stop

restart: stop start ## stop then start

update: ## restart pulling the latest WordPress core
	$(WP_ENV) start --update

reset: ## wipe the database and reinstall WordPress
	$(WP_ENV) reset all && $(WP_ENV) start

destroy: ## remove containers and volumes
	$(WP_ENV) destroy

xdebug: ## start with Xdebug enabled
	$(WP_ENV) start --xdebug

logs: ## tail PHP and Docker logs
	$(WP_ENV) logs development

tail: ## follow wp-content/debug.log inside the container
	$(WP_ENV) run cli sh -c 'touch /var/www/html/wp-content/debug.log && tail -f /var/www/html/wp-content/debug.log'

cli: ## run WP-CLI, e.g. make cli CMD="plugin list"
	$(WP_ENV) run cli wp $(CMD)

bash: ## open a shell in the WordPress container
	$(WP_ENV) run cli bash

wp: cli ## alias for cli

status: ## report WP/PHP versions and plugin state
	@$(WP_ENV) run cli wp eval 'printf( "wp=%s php=%s plugin=%s permalinks=%s\n", get_bloginfo( "version" ), PHP_VERSION, is_plugin_active( "aauth/aauth.php" ) ? "active" : "inactive", get_option( "permalink_structure" ) ?: "plain" );' --skip-themes 2>/dev/null | grep -E '^wp='
	@printf 'rest=%s jwks=%s home=%s\n' \
	  "$$(curl -s -o /dev/null -w '%{http_code}' $(SITE)/wp-json/aauth/v1)" \
	  "$$(curl -s -o /dev/null -w '%{http_code}' $(SITE)/wp-json/aauth/v1/.well-known/jwks.json)" \
	  "$$(curl -s -o /dev/null -w '%{http_code}' $(SITE)/)"

e2e: ## run the Playwright e2e suite against wp-env (Settings → AAuth pages)
	@WP_BASE_URL=$(SITE) npx playwright test

help: ## show this help
	@grep -E '^[a-z-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-10s\033[0m %s\n", $$1, $$2}'

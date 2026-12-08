# Dev tasks. PHP is the pinned FrankenPHP static build (tools/php, the same binary as in production), unless
# PHP=php names a host PHP 8.4+ with pdo_sqlite and mbstring. FRANKENPHP is the web server of "make serve".
PHP ?= tools/php
FRANKENPHP ?= tools/frankenphp
HOST ?= 127.0.0.1
PORT ?= 8790
CONSOLE := $(PHP) bin/console
COMPOSER := PHP="$(PHP)" tools/composer
PINNED_PHP := tools/php
DEV_CREDENTIALS := var/credentials
DEV_HASH := $(DEV_CREDENTIALS)/owner_password_hash
DEV_STATE := $(CURDIR)/var/caddy
DEV_SECRET_FILE := .env.dev.local
LOOPBACK_HOSTS := 127.0.0.1 localhost
PHP_CHECK := exit(((PHP_VERSION_ID >= 80400) && extension_loaded('pdo_sqlite') && extension_loaded('mbstring')) ? 0 : 1);

# QA_PHP runs PHPStan, PHP-CS-Fixer and Rector: a regular PHP CLI 8.4+. These tools start their worker processes
# through PHP_BINARY, and the FrankenPHP binary under tools/php cannot serve as PHP_BINARY. Xdebug is off for them.
QA_PHP ?= php
QA_RUN := $(QA_PHP) -d xdebug.mode=off
# The schema check migrates this throwaway SQLite file (deleted before and after, with its -wal and -shm files).
SCHEMA_DB := var/schema-check.sqlite
SCHEMA_ENV := APP_ENV=test DATABASE_URL="sqlite:///$(CURDIR)/$(SCHEMA_DB)"
# "make coverage" needs a PHP with pcov or Xdebug (the dev/Dockerfile image has pcov, off until this switch).
COVERAGE_INI := -d pcov.enabled=1 -d xdebug.mode=coverage
COVERAGE_DIR := var/coverage
# The minimum line coverage in percent: the value measured in the dev/Dockerfile image, rounded down, minus 1.
COVERAGE_MIN ?= 97
# PHPStan's workers need more than the default 128M of a stock php.ini (CI runners).
PHPSTAN_MEMORY ?= 1G
SHELLCHECK ?= shellcheck
SHELL_SCRIPTS := bin/deploy deploy/install.sh deploy/render-site deploy/ensure-running \
	tools/php tools/composer tools/fetch-composer tools/fetch-frankenphp tools/sha256

.PHONY: help setup runtime secret vendor database banks password dev-password serve console test lint schema \
	phpstan cs cs-fix rector rector-fix composer-check coverage qa shellcheck deploy-dry-run

help:
	@echo "make setup [DEV_PASSWORD=...]      runtime, Composer packages, dev database, banks, dev password"
	@echo "make serve [HOST=...] [PORT=...]   serve the app (default http://127.0.0.1:8790)"
	@echo "make test [ARGS='--filter X']      run phpunit"
	@echo "make lint                          lint the container, the templates, the config and the schema"
	@echo "make schema                        migrate a temp database, then validate the Doctrine mapping on it"
	@echo "make phpstan                       PHPStan (level max), after a warmup of the test cache"
	@echo "make cs / make cs-fix              PHP-CS-Fixer: show the diff / apply it"
	@echo "make rector / make rector-fix      Rector: show the diff / apply it"
	@echo "make composer-check                composer validate --strict and composer audit (needs internet)"
	@echo "make coverage                      phpunit coverage into $(COVERAGE_DIR), at least $(COVERAGE_MIN)% of the lines"
	@echo "make qa                            lint, composer-check, phpstan, cs, rector and test (before a pull request)"
	@echo "make shellcheck                    shellcheck the shell scripts (skipped without shellcheck)"
	@echo "make console ARGS='debug:router'   run bin/console"
	@echo "make dev-password                  write a new dev owner password hash ($(DEV_HASH))"
	@echo "make deploy-dry-run                build HEAD and show the rsync dry run to the server (bin/deploy)"
	@echo "Options: PHP=php (a host PHP 8.4+ with pdo_sqlite and mbstring), FRANKENPHP=frankenphp, TRUSTED_HOSTS='^...$$'"
	@echo "         QA_PHP=php (the PHP of PHPStan, PHP-CS-Fixer and Rector; never the FrankenPHP binary)"

setup: runtime secret vendor database banks password
	@echo "Ready. Run \"make serve\", open http://$(HOST):$(PORT) and log in as \"owner\"."

# The pinned binary is fetched only when it is the PHP or the web server.
runtime:
	@if [ "$(PHP)" = "$(PINNED_PHP)" ]; then tools/fetch-frankenphp; fi
	@if [ "$(PHP)" != "$(PINNED_PHP)" ] && [ "$(FRANKENPHP)" = "tools/frankenphp" ]; then tools/fetch-frankenphp \
		|| echo "No FrankenPHP binary: make serve uses the PHP built-in server." >&2; fi
	@$(PHP) -r "$(PHP_CHECK)" || { echo "$(PHP) is not PHP 8.4+ with pdo_sqlite and mbstring" >&2; exit 1; }

# A random dev kernel secret in the git-ignored .env.dev.local, written once.
secret:
	@if ! grep -qs '^APP_SECRET=.' $(DEV_SECRET_FILE); then umask 077 \
		&& printf 'APP_SECRET=%s\n' "$$($(PHP) -r 'echo bin2hex(random_bytes(16));')" >> $(DEV_SECRET_FILE) \
		&& echo "Wrote a random APP_SECRET to $(DEV_SECRET_FILE)."; fi

# No Composer scripts: they run PHP_BINARY, which is the FrankenPHP binary under tools/php. The steps follow here.
vendor:
	$(COMPOSER) install --no-scripts --no-interaction --no-progress
	$(CONSOLE) cache:clear
	$(CONSOLE) assets:install public

database:
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration

banks:
	$(CONSOLE) app:bank:import --if-changed

password:
	@if [ -s $(DEV_HASH) ]; then echo "Keep $(DEV_HASH) (make dev-password writes a new one)."; fi
	@if [ ! -s $(DEV_HASH) ]; then $(MAKE) --no-print-directory dev-password PHP="$(PHP)"; fi

# Asks for the password twice (prompts on stderr), or reads DEV_PASSWORD; the file gets only the hash.
dev-password:
	@umask 077 && mkdir -p $(DEV_CREDENTIALS)
	@umask 077 && { if [ -n "$$DEV_PASSWORD" ]; then printf '%s\n%s\n' "$$DEV_PASSWORD" "$$DEV_PASSWORD" \
		| $(CONSOLE) app:owner:hash-password; else $(CONSOLE) app:owner:hash-password; fi; } > $(DEV_HASH).new \
		|| { rm -f $(DEV_HASH).new; exit 1; }
	@mv $(DEV_HASH).new $(DEV_HASH)
	@echo "Wrote $(DEV_HASH)" >&2

# Caddy keeps its own state under var/caddy, not in the home dir. Without FrankenPHP, the PHP built-in server runs.
serve:
	@case " $(LOOPBACK_HOSTS) " in *" $(HOST) "*) ;; *) echo "WARNING: HOST=$(HOST) is not loopback: other computers can reach the dev app over plain http. Set TRUSTED_HOSTS to the address or name they use." >&2 ;; esac
	@if command -v $(FRANKENPHP) >/dev/null 2>&1; then \
		CERT_TRAINER_PUBLIC=$(CURDIR)/public CERT_TRAINER_HOST=$(HOST) CERT_TRAINER_PORT=$(PORT) \
		XDG_DATA_HOME=$(DEV_STATE)/data XDG_CONFIG_HOME=$(DEV_STATE)/config \
		$(FRANKENPHP) run --config dev/Caddyfile --adapter caddyfile; fi
	@if ! command -v $(FRANKENPHP) >/dev/null 2>&1; then $(PHP) -S $(HOST):$(PORT) -t public; fi

console:
	$(CONSOLE) $(ARGS)

test:
	$(PHP) vendor/bin/phpunit $(ARGS)

lint: schema
	$(CONSOLE) lint:container
	$(CONSOLE) lint:twig templates
	$(CONSOLE) lint:yaml config

# The migrations run on an empty SQLite file, then the Doctrine mapping must match the schema that they made.
schema:
	@rm -f $(SCHEMA_DB) $(SCHEMA_DB)-wal $(SCHEMA_DB)-shm
	@$(SCHEMA_ENV) $(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration --quiet \
		&& $(SCHEMA_ENV) $(CONSOLE) doctrine:schema:validate; status=$$?; \
		rm -f $(SCHEMA_DB) $(SCHEMA_DB)-wal $(SCHEMA_DB)-shm; exit $$status

# PHPStan reads the test container (phpstan.dist.neon), so the test cache is warmed up first.
phpstan:
	$(CONSOLE) cache:warmup --env=test --quiet
	$(QA_RUN) vendor/bin/phpstan analyse --memory-limit=$(PHPSTAN_MEMORY)

cs:
	$(QA_RUN) vendor/bin/php-cs-fixer check --diff

cs-fix:
	$(QA_RUN) vendor/bin/php-cs-fixer fix

rector:
	$(QA_RUN) vendor/bin/rector process --dry-run

rector-fix:
	$(QA_RUN) vendor/bin/rector process

# composer audit reads the security advisories from packagist.org, so it needs internet access.
composer-check:
	$(COMPOSER) validate --strict
	$(COMPOSER) audit

coverage:
	rm -f $(COVERAGE_DIR)/clover.xml
	$(PHP) $(COVERAGE_INI) vendor/bin/phpunit --coverage-clover $(COVERAGE_DIR)/clover.xml \
		--coverage-html $(COVERAGE_DIR)/html $(ARGS)
	$(PHP) tools/coverage-check.php $(COVERAGE_DIR)/clover.xml $(COVERAGE_MIN)

qa: lint composer-check phpstan cs rector test

shellcheck:
	@if ! command -v $(firstword $(SHELLCHECK)) >/dev/null 2>&1; then \
		echo "shellcheck is not installed: skipped (CI runs it)." >&2; exit 0; fi; \
		$(SHELLCHECK) $(SHELL_SCRIPTS)

# Only the dry run: the real sync is "bin/deploy --apply".
deploy-dry-run:
	bin/deploy

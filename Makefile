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

.PHONY: help setup runtime secret vendor database banks password dev-password serve console test lint deploy-dry-run

help:
	@echo "make setup [DEV_PASSWORD=...]      runtime, Composer packages, dev database, banks, dev password"
	@echo "make serve [HOST=...] [PORT=...]   serve the app (default http://127.0.0.1:8790)"
	@echo "make test [ARGS='--filter X']      run phpunit"
	@echo "make lint                          lint the container, the templates and the config"
	@echo "make console ARGS='debug:router'   run bin/console"
	@echo "make dev-password                  write a new dev owner password hash ($(DEV_HASH))"
	@echo "make deploy-dry-run                build HEAD and show the rsync dry run to the server (bin/deploy)"
	@echo "Options: PHP=php (a host PHP 8.4+ with pdo_sqlite and mbstring), FRANKENPHP=frankenphp, TRUSTED_HOSTS='^...$$'"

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

lint:
	$(CONSOLE) lint:container
	$(CONSOLE) lint:twig templates
	$(CONSOLE) lint:yaml config

# Only the dry run: the real sync is "bin/deploy --apply".
deploy-dry-run:
	bin/deploy

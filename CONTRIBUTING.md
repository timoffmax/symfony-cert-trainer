# Contributing

cert-trainer is a single-user Symfony 8.2 web app that drills its owner for the Symfony 8 certification exam with
community question banks (`banks/`). In production it runs on a Linux server with systemd under one FrankenPHP
static binary (`deploy/`). The original design is `docs/plan.md`; README.md describes the current state. A change
that departs from either gives the reason in its description.

## Runtime

- PHP is the pinned FrankenPHP build (PHP 8.6.0, with pdo_sqlite): always use `tools/php ...` (for example
  `tools/php bin/console`, `tools/php vendor/bin/phpunit`) or the make targets (`make test`, `make lint`,
  `make console ARGS=...`). A host PHP works only through `PHP=php` and only with pdo_sqlite and mbstring.
- Composer: `tools/composer` (the host `composer` when it exists, else the pinned phar through `tools/php`).
  Use `--no-scripts`; `config.platform` pins php 8.6.0 and ext-pdo_sqlite.
- Packages: the Symfony components in docs/plan.md "Packages", plus doctrine/orm, doctrine/doctrine-bundle,
  doctrine/doctrine-migrations-bundle and phpunit/phpunit. Discuss a new package in an issue first.
- Symfony 8.2: each component has its own root config key (`doctrine:`, `security:`, `twig:`, `cache:`...). Read
  `config/reference.php` for the options. Prefer attributes.
- Deploy files: the units, the Caddyfile and the cron are templates in `deploy/templates/`. `deploy/render-site`
  fills them from `deploy/site.env` (git-ignored; keys in `deploy/site.env.example`). Never commit a site value
  (an address, a LAN, a server path or an account name) to a tracked file.

## Code style (PHP)

- One return per function, into `$result` (initialised at the top, changed conditionally).
- No `else`; no `!` and no `empty()`: compare explicitly, in Yoda order (`null === $x`, `false === $x`).
- Always use braces. No expression spans lines, except argument lists.
- No nested calls: assign each call result to a named variable.
- A blank line before and after every control structure.
- Constants or enums instead of literals; named arguments for booleans.
- Docblocks of 1-2 lines; a newline at the end of every file.

## Rules

- Security: every state change is a POST with a CSRF token; a GET never writes. The active attempt id comes from the
  session, never the request. Output only through Twig autoescape. No outbound connection from the app.
- Tests: phpunit, no network, SQLite in a temp file, `MockClock` for time. Run `make test` and `make lint`.
- The question banks are data: never `include`/`require` a file under `banks/`.

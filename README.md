# cert-trainer

[![CI](https://github.com/timoffmax/symfony-cert-trainer/actions/workflows/ci.yml/badge.svg)](https://github.com/timoffmax/symfony-cert-trainer/actions/workflows/ci.yml)

cert-trainer is a self-hosted web app that drills you for the Symfony 8 certification exam. It has one user and
runs on your own computer or on a small Linux server (for example a NAS) in the LAN.

The app is **unofficial**. SensioLabs and the Symfony project do not support it. The questions come from community
banks (see "Question banks and credits"). Some answers in these banks are wrong or out of date. Use the
correction feature to fix them, and examine each doubtful answer in the Symfony documentation.

**WARNING: the app uses plain http. The password and the session cookie cross the network without encryption.
Use the app only on your own computer or on a trusted LAN. Do not use the same password for other services.**

## Features

- Training and exam runs over the Symfony and PHP questions of all banks, with topic and category filters.
  The category boxes filter only the certificationy questions: with the simulator source they change nothing.
- A timed exam: 75 questions in 90 minutes, with flags, a question grid and a server-side deadline. The page
  countdown also counts the time the computer slept; the server deadline always decides.
- Per-topic statistics by ISO week, timed-exam scores against a pass mark of 70% (not official), and coverage.
- Clear answer feedback: a Correct or Wrong banner, and each answer marked with a colour, a symbol and a text
  (your answer correct, your answer wrong, or a correct answer you missed). A timed exam shows the marks only in
  its review.
- Weak questions and a drill run over them.
- Corrections of bad bank answers (disputed, overridden or excluded). A correction rescores the past answers.
- JSON export and import of the corrections, and daily SQLite backups in production.
- A light and a dark theme. The app follows the light or dark setting of the operating system. The header button
  selects System, Light or Dark. The choice stays in this browser only (`localStorage`), never on the server. Without
  JavaScript the system setting applies and the button is hidden.

## Quick start (dev mode)

Requirements: Linux (x86_64 or aarch64) or macOS (arm64), `make`, `curl`, `git` and `sha256sum` or `shasum`.
You do not need a PHP or Composer on the computer. `make setup` needs internet access: it downloads about
170 MB (the FrankenPHP binary, then `composer.phar` if there is no host Composer, and the packages).

```bash
git clone https://github.com/timoffmax/symfony-cert-trainer.git
cd symfony-cert-trainer
make setup
make serve
```

Then open http://127.0.0.1:8790 and log in as `owner` with the password that `make setup` asked for.

`make setup` does these steps. You can run it again; it keeps what is already there.

1. It downloads the pinned FrankenPHP 1.14.1 binary (PHP 8.6) to `tools/frankenphp` and checks its sha256
   against `deploy/frankenphp.sha256sums`. `tools/php` runs PHP from this binary.
2. It writes a random dev `APP_SECRET` to `.env.dev.local` (git-ignored), if there is none.
3. It installs the Composer packages. It uses the host `composer` if there is one. Else it downloads the
   pinned `composer.phar` (checked against `tools/composer.sha256sums`) and runs it with `tools/php`.
4. It creates the dev database (`var/data_dev.sqlite`), runs the migrations and imports the banks.
5. It asks for the dev password (12 characters or more) and writes only its hash to
   `var/credentials/owner_password_hash`. For a run without questions, set `DEV_PASSWORD`:
   `DEV_PASSWORD='...' make setup`.

Options:

- `PHP=php`: use a host PHP 8.4 or later with pdo_sqlite and mbstring instead of the pinned binary. Use it
  on macOS x86_64: FrankenPHP has no binary for it. Without FrankenPHP, `make serve` runs the PHP built-in server.
- `HOST` and `PORT`: `make serve` listens on 127.0.0.1:8790 by default.

To open the dev app from another computer, give the address that the other computer uses:

```bash
make serve HOST=0.0.0.0 TRUSTED_HOSTS='^192\.0\.2\.10$'
```

**WARNING: with HOST=0.0.0.0, every computer that can reach this one can open the dev app. The dev mode has debug
pages and plain http. Do this only on a trusted LAN.** Without `TRUSTED_HOSTS`, the app refuses every host name
but `localhost` and `127.0.0.1` (http 400).

### Docker (optional)

`compose.yaml` runs the same dev setup in the official `dunglas/frankenphp:1.14.1-php8.6.0` image
(`dev/Dockerfile` adds make, git, unzip, the zip and mbstring extensions and pcov). The project folder is mounted,
so the container and `make serve` share `vendor/` and `var/`.

```bash
DEV_PASSWORD='<12 characters or more>' HOST_UID="$(id -u)" HOST_GID="$(id -g)" docker compose up --build
```

Then open http://127.0.0.1:8790. The port is published on the loopback address of the host only. Use
`HOST_UID` and `HOST_GID`, not `UID` and `GID`: bash does not let a command set `UID`.

## Development

- `make test`: the phpunit tests (no network; each run uses its own SQLite file). The timer test runs
  `public/js/timer.js` under Node.js and is skipped when `node` is not installed.
- `make lint`: run `make schema`, then lint the container, the Twig templates and the YAML config.
- `make console ARGS='debug:router'`: any `bin/console` command.
- `make dev-password`: write a new dev password hash.
- `tools/composer ...`: Composer (add `--no-scripts`; the Symfony scripts call the FrankenPHP binary as PHP).

### Quality checks

Run `make qa` before you open a pull request. It runs `lint`, `composer-check`, `phpstan`, `cs`, `rector` and
`test`.

| Target | What it does |
|---|---|
| `make schema` | Run the migrations on an empty SQLite file, then `doctrine:schema:validate`. |
| `make phpstan` | Warm up the test cache, then run PHPStan at level max (`phpstan.dist.neon`). |
| `make cs` / `make cs-fix` | PHP-CS-Fixer (`.php-cs-fixer.dist.php`): show the diff / apply it. |
| `make rector` / `make rector-fix` | Rector (`rector.php`): show the diff / apply it. |
| `make composer-check` | `composer validate --strict` and `composer audit`. The audit needs internet access. |
| `make coverage` | Run phpunit with coverage into `var/coverage` (clover and HTML). It fails below `COVERAGE_MIN` percent of the lines. |
| `make shellcheck` | Run shellcheck on the shell scripts in `bin/`, `deploy/` and `tools/`. It skips when shellcheck is not installed. |

PHPStan, PHP-CS-Fixer and Rector run under `QA_PHP` (default: `php`), a regular PHP CLI 8.4 or later. These tools
start their worker processes through `PHP_BINARY`, and the FrankenPHP binary cannot do that. `make coverage` needs
a PHP with pcov or Xdebug.

The dev image has all of these tools. To run the checks in it:

```bash
docker compose run --rm --user "$(id -u):$(id -g)" app make qa PHP=php QA_PHP=php
docker compose run --rm --user "$(id -u):$(id -g)" app make coverage PHP=php
```

CI (`.github/workflows/ci.yml`) runs on each push and pull request. It has four jobs:

- `tests-runtime`: `make lint` and `make test` on the pinned FrankenPHP binary (sha256 checked).
- `quality`: `make qa` and `make coverage` in the dev image. The coverage report is a build artifact.
- `compat`: `make test PHP=php` on PHP 8.4 and 8.5.
- `shellcheck`: `make shellcheck`.

Commands of the app:

| Command | What it does |
|---|---|
| `app:bank:import [--if-changed] [--dry-run]` | Read the banks and update the questions. It never deletes a question. |
| `app:bank:convert-simulator` | Convert the PHP arrays of the simulator bank to JSON (without `include`). |
| `app:fixes:export` / `app:fixes:import` | Write or read the corrections as JSON. |
| `app:db:backup [--pre-start]` | Copy the database (`VACUUM INTO`), check the copy, export the corrections (not with `--pre-start`). |
| `app:owner:hash-password` | Ask for a password and print its hash. |

Contributor rules (code style, security rules, approved packages) are in `CONTRIBUTING.md`. The original design note is
`docs/plan.md`.

## Configuration

The app reads these environment variables. `.env` holds the dev defaults. Put local changes in `.env.local`
(git-ignored).

| Variable | Default (dev) | Meaning |
|---|---|---|
| `APP_ENV` | `dev` | `dev`, `test` or `prod`. |
| `APP_SECRET` / `APP_SECRET_FILE` | random, in `.env.dev.local` | The kernel secret. In prod, a file (`APP_SECRET_FILE`). |
| `DATABASE_URL` | `var/data_dev.sqlite` | The SQLite database. Only SQLite is supported. |
| `TRUSTED_HOSTS` | `^(localhost\|127\.0\.0\.1)$` | The Host header allowlist (regular expression). |
| `OWNER_USERNAME` | `owner` | The name of the one user. |
| `OWNER_PASSWORD_HASH_FILE` | `var/credentials/owner_password_hash` | The file with the password hash. |
| `BACKUP_DIR` | `var/backups` | The folder of `app:db:backup`. |
| `APP_TIMEZONE` | `UTC` | The time zone of the statistics weeks (an IANA name). The database uses UTC: the kernel sets the PHP default time zone to UTC at boot, whatever `date.timezone` says. In prod, the `APP_TIMEZONE` key of the site file. |
| `DEFAULT_URI` | `http://127.0.0.1:8790` | The base URL for URLs made in console commands. |

## Deploy to a Linux server

The production setup runs the app under systemd with a strict sandbox: no outbound connections (connect() is
removed, so the app cannot reach other local services on the server either), LAN addresses only, a read-only
system and private credentials. The units target systemd 249 and later. The comments in
`deploy/templates/cert-trainer.service` give the reason for each directive.

You need ssh access as uid 0 to the server, `rsync` on both computers and `setpriv` (util-linux) on the server.
All site values come from a site file.

1. Copy `deploy/site.env.example` to `deploy/site.env` (git-ignored) and set the values: the ssh host, the CPU of
   the server, the app folder, the fixed LAN address, the port, the LAN networks, the trusted hosts, the
   folders of other apps that the units must not see and the time zone.
2. Make sure that the router always gives the server the same address. The Caddyfile binds to that address.
3. Commit your code. `bin/deploy` deploys the committed HEAD only.
4. Run `bin/deploy`. It builds HEAD in `var/deploy-build` (`git archive`, then `composer install --no-dev`) and
   renders the units, the Caddyfile, the cron and `.env.prod.local` from the site file. Then it shows an rsync dry
   run. It changes nothing on the server.
5. Run `bin/deploy --apply`. If rsync would delete a file, it stops. Examine the deletions, then run
   `bin/deploy --apply --allow-deleting`.
6. On the server, run `bash <APP_ROOT>/app/deploy/install.sh --dry-run` and read what it will do.
7. On the server, run `bash <APP_ROOT>/app/deploy/install.sh`. It creates the user `certtrainer`, the folders,
   `credentials/app_secret`, the unit links and `/etc/cron.d/cert-trainer`. It starts nothing.
8. Set the password credential (see the next section).
9. On the server, run `bash <APP_ROOT>/app/deploy/install.sh --enable`.
10. On a LAN computer, open `http://<BIND_ADDRESS>:<PORT>` and log in as `owner`.

The layout under `<APP_ROOT>`:

| Path | Owner and mode | Contents |
|---|---|---|
| `bin/frankenphp` | 0:0, 0755 | The binary (sha256 checked). |
| `app/` | 0:0 | The code and the rendered deploy files. `bin/deploy` writes it. |
| `etc/` | 0:0 | `Caddyfile` and `php.d/app.ini`, copied from `app/deploy/`. |
| `credentials/` | 0:0, 0700, files 0600 | `app_secret` and `owner_password_hash`. Only systemd reads them. |
| `data/` | certtrainer, 0700 | `db/cert.sqlite`, `backups/`, `var/` (cache, sessions, logs), `home/`, `caddy/`. |
| `log/`, `enabled` | 0:0 | The `ensure-running` log and the on/off marker. |

The units are `cert-trainer.service` (the web server; each start runs the cache warmup, a backup, the migrations
and the bank import first) and `cert-trainer-backup.service` with `cert-trainer-backup.timer` (daily at 03:30). The
cron job runs `deploy/ensure-running` at boot and every 15 minutes. It starts the units also when the data volume
mounts after systemd loads its units. It runs as the name of uid 0, which `install.sh` reads with
`getent passwd 0`.

### Set the password credential

The password must have at least 12 characters. The credential file holds only the password hash.

1. On your computer, in the project folder, run this command. It asks for the password two times:

   ```bash
   (umask 077; tools/php bin/console app:owner:hash-password > /tmp/owner_password_hash)
   ```

2. Copy the file to the server through ssh, then delete the local copy:

   ```bash
   ssh <server> 'umask 077; cat > <APP_ROOT>/credentials/owner_password_hash' < /tmp/owner_password_hash
   rm /tmp/owner_password_hash
   ```

3. On the server, set the owner and the mode, then restart the app:

   ```bash
   chown 0:0 <APP_ROOT>/credentials/owner_password_hash
   chmod 600 <APP_ROOT>/credentials/owner_password_hash
   systemctl try-restart cert-trainer.service
   ```

To change the password, do the same steps again. `install.sh` creates `credentials/app_secret` one time (32 random
bytes). A new `app_secret` ends all sessions.

### Backups

`app:db:backup` writes two files to `data/backups/` for each run: `cert-<UTC time>.sqlite` (checked with
`PRAGMA integrity_check`; a bad copy is deleted) and `fixes-<UTC time>.json` (the corrections). It keeps the 14
newest pairs. Each start of `cert-trainer.service` writes only a database copy to `data/backups/pre-start/` (10 newest
kept): it runs before the migrations, so it does not read the corrections through the app's newer data model.
After 5 failed starts in one hour the unit is failed, and `ensure-running` does not start it. Run
`systemctl reset-failed cert-trainer.service` after the fix.

To restore a backup:

1. Run `bash <APP_ROOT>/app/deploy/install.sh --disable`.
2. Move `data/db/cert.sqlite`, `cert.sqlite-wal` and `cert.sqlite-shm` to a safe place.
3. Copy the backup to `data/db/cert.sqlite`. Give it the owner `certtrainer:certtrainer` and the mode 0600.
4. Run `bash <APP_ROOT>/app/deploy/install.sh --enable`.

To restore only the corrections, use `app:fixes:import` with a `fixes-*.json` file. A correction of a question
that changed in the bank since the export is stored as stale and shows under "Needs review". Its answer texts that
match no answer now are kept in its note, when the note has room; the import reports each one. A stale override
that keeps no correct answer is stored as disputed.

### Switch the app off and on

- `install.sh --disable` stops the app and the timer. `ensure-running` then leaves them off.
- `install.sh --enable` starts them again.
- `install.sh --status` shows the units, the timer, the credentials and the newest backups.

## Project layout

| Path | Contents |
|---|---|
| `src/`, `templates/`, `public/`, `config/` | The Symfony app. |
| `banks/` | The question banks, each with its LICENSE and SOURCE file. |
| `tests/` | The phpunit tests. |
| `deploy/templates/` | The units, the Caddyfile and the cron, with site placeholders. |
| `deploy/render-site`, `deploy/install.sh`, `deploy/ensure-running` | Rendering, server install and the cron check. |
| `deploy/site.env.example` | The keys of the git-ignored site file. |
| `bin/deploy` | Build, render and rsync to the server. |
| `dev/` | The dev Caddyfile and the Docker dev and CI image. |
| `tools/` | `php`, `composer`, the download scripts with their pinned checksums and `coverage-check.php`. |
| `.github/workflows/` | The CI workflow. |
| `docs/plan.md` | The original design note. |

## Question banks and credits

| Folder | Source | Licence |
|---|---|---|
| `banks/simulator/` | [raffaelecarelle/symfony-certification-simulator](https://github.com/raffaelecarelle/symfony-certification-simulator) | GPL-3.0-or-later |
| `banks/certificationy-symfony/` | [certificationy/symfony-pack](https://github.com/certificationy/symfony-pack) | MIT |
| `banks/certificationy-php/` | [certificationy/php-pack](https://github.com/certificationy/php-pack) | MIT |

Each folder keeps the LICENSE of its authors and a SOURCE file with the version and the commit. The app runs on
[Symfony](https://symfony.com) and [FrankenPHP](https://frankenphp.dev) (both MIT).

## Licence

cert-trainer is free software under the GNU General Public License, version 3 or later (GPL-3.0-or-later), because
it ships the GPL simulator bank. See `LICENSE` for the licence text and the copyright holder. The certificationy
banks keep their MIT licence.

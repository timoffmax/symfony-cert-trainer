# cert-trainer

[![CI](https://github.com/timoffmax/symfony-cert-trainer/actions/workflows/ci.yml/badge.svg)](https://github.com/timoffmax/symfony-cert-trainer/actions/workflows/ci.yml)

cert-trainer is a self-hosted web app that drills you for the Symfony 8 certification exam. It has user accounts,
each with its own progress, and runs on your own computer or on a small Linux server (for example a NAS) in the LAN.

The app is **unofficial**. SensioLabs and the Symfony project do not support it. The questions come from community
banks (see "Question banks and credits"). Some answers in these banks are wrong or out of date. Use the
correction feature to fix them, and examine each doubtful answer in the Symfony documentation.

In production the app uses https with a certificate from its own local certificate authority (CA). Install the root
certificate of that CA on each device once (see "Trust the certificate"). The app is made for a trusted LAN only: do
not open it to the internet.

## Features

- Training and exam runs over the 3,127 Symfony and PHP questions of the seven public banks (more with private
  packs), with topic and category filters. The default source, "All banks", takes every bank by scope; the category
  boxes filter only the certificationy questions (with "All banks", none ticked is fine).
- The new-quiz page is a wizard of four steps: mode, banks (with the certificationy categories), scope and length,
  with a summary before Start. Certificationy alone skips the scope step. Under "All banks" the categories are a
  closed list that still counts. A "Change" link opens its step, and Next then goes back to the summary. The length
  is a choice of preset buttons (5, 10, 20, 40 or 75 questions; no typed number). The default preset (75 for an exam
  or a mixed run with the simulator, else 10) follows the mode, banks and scope until you pick one. The page opens at
  the summary with the setup of your newest training or exam run: its mode, banks, scope and categories, with the
  default length (a small pool may have cut that run short). The timed exam button sits below the wizard, and its
  error shows there. It stays one form and one POST, and the server checks every value. After an error, the wizard
  opens at the first step that has one and focuses the message. A refused length stays with its error, a preset
  other than the default of the posted setup stays picked, and any other length shows that default. Without
  JavaScript, the page shows all steps as one form.
- Explanations: when a bank explains its answer, the feedback, the attempt review and the question page show it.
  When your fix overrides the answers, it shows as the bank's original explanation.
- A timed exam: 75 questions of all banks in 90 minutes, with flags, a question grid and a server-side deadline. The page
  countdown also counts the time the computer slept; the server deadline always decides.
- Per-topic statistics by ISO week, timed-exam scores against a pass mark of 70% (not official), and coverage.
- Clear answer feedback: a Correct or Wrong banner, and each answer marked with a colour, a symbol and a text
  (your answer correct, your answer wrong, or a correct answer you missed). A timed exam shows the marks only in
  its review.
- Weak questions and a drill run over them.
- Corrections of bad bank answers (disputed, overridden or excluded). A correction rescores the past answers.
- User accounts: each account has its own attempts, statistics, weak questions and unseen questions. The questions
  and the corrections are shared by all accounts. See "Accounts".
- JSON export and import of the corrections, and daily SQLite backups in production.
- A light and a dark theme. The app follows the light or dark setting of the operating system. The System, Light and
  Dark buttons in the header select the theme. The choice stays in this browser only (`localStorage`), never on the
  server. Without JavaScript the system setting applies and the buttons are hidden.
- A mobile-first layout (Tailwind CSS). Below 1024 CSS pixels the header links fold into a "Menu" disclosure (no
  JavaScript), and the wide tables turn into one card per row below 640 pixels. During a quiz, a bar at the top of
  the screen keeps the question number, the time left and a link to the question grid in view. On a phone, the
  answer buttons stay at the bottom of the screen.

## Quick start (dev mode)

Requirements:

- PHP 8.4.1 or later with the pdo_sqlite, mbstring, ctype, iconv and xml extensions.
  `composer check-platform-reqs --lock` names each missing extension but mbstring. The app runs without mbstring
  on `symfony/polyfill-mbstring`, and Composer counts that package as the extension. PHPUnit needs the real
  extension: `php -m` lists it when it is there.
- Composer 2.
- Optional: the [Symfony CLI](https://symfony.com/download) for `symfony serve`. The PHP built-in server works
  too. Run `symfony server:ca:install` one time: then `symfony serve` uses https with a local certificate that your
  browsers trust. Without that CA, `symfony serve` uses http.

```bash
git clone https://github.com/timoffmax/symfony-cert-trainer.git
cd symfony-cert-trainer
composer install
php bin/console doctrine:migrations:migrate -n
php bin/console app:bank:import
tools/fetch-tailwind
php bin/console tailwind:build
symfony serve
```

Without the Symfony CLI, run `php -S 127.0.0.1:8000 -t public` as the last step. `php -S` uses plain http only.
Then open the address that the server shows (https://127.0.0.1:8000 for `symfony serve` with its CA,
http://127.0.0.1:8000 for `php -S`) and log in as `admin` with the password `change-me-now`. The app
then asks for a new password (see "Accounts").

- `composer install` installs the packages. Then the Symfony Flex scripts clear the cache and install the assets.
- The migrations create the dev database (`var/data_dev.sqlite`) and the `admin` account.
- `app:bank:import` reads the question banks into the database. Run it again after a bank changes.
- `tools/fetch-tailwind` downloads the pinned Tailwind CSS binary (v4.3.5) to `tools/tailwindcss` (git-ignored).
  Only the first run needs the network. Each run checks the sha256 against `deploy/tailwind.sha256sums` and
  downloads the binary again on a mismatch. The bundle runs this file and never downloads a binary itself, so run
  `tools/fetch-tailwind` before `tailwind:build`. Pinned binaries: Linux x86_64 and aarch64 (glibc only: on musl,
  for example Alpine, the script stops), macOS arm64.
- `tailwind:build` builds the CSS (`assets/styles/app.css`) into `var/tailwind`. `symfony serve` rebuilds the CSS
  on every change (`.symfony.local.yaml`); with `php -S`, run `php bin/console tailwind:build --watch` in a second
  terminal.
- The dev `APP_SECRET` is in `.env.dev`, as the Symfony recipe writes it. To use another value, put an
  `APP_SECRET=...` line in `.env.dev.local` (git-ignored).

Production runs on FrankenPHP, see "Deploy to a Linux server".

### Make shortcuts (optional)

The `Makefile` runs the same commands with the `php`, `composer` and `symfony` of your `PATH`:

- `make setup`: `composer install`, the migrations, `app:bank:import --if-changed` and the CSS build. You can run
  it again.
- `make css` / `make css-watch`: run `tools/fetch-tailwind`, then build the Tailwind CSS once / on every change. The
  first run downloads the pinned binary (network once). `make serve` and `make test` build it
  first.
- `make serve`: `symfony serve` on 127.0.0.1:8000, or `php -S` on the same address without the Symfony CLI.
  `symfony serve` picks its own PHP, so `PHP=` does not apply to it. When port 8000 is busy, it takes another
  port: open the address that it prints.
- Options: `PHP`, `COMPOSER` and `SYMFONY` (other commands), `HOST` and `PORT` (the address of `make serve`).

To open the dev app from another computer, give the address that the other computer uses:

```bash
make serve HOST=0.0.0.0 TRUSTED_HOSTS='^192\.0\.2\.10$'
```

**WARNING: with HOST=0.0.0.0, every computer that can reach this one can open the dev app. The dev mode has debug
pages, and `php -S` (or `symfony serve` without its CA) uses plain http. Do this only on a trusted LAN.** Without
`TRUSTED_HOSTS`, the app refuses
every host name but `localhost` and `127.0.0.1` (http 400).

The committed dev `APP_SECRET` in `.env.dev` is public. Before you open the dev app to the LAN, put your own value in
`.env.dev.local`: `APP_SECRET=` plus the output of `php -r 'echo bin2hex(random_bytes(16));'`.

### Docker (optional)

Use Docker when the computer has no PHP. `compose.yaml` runs the quick start commands in the dev image
(`dev/Dockerfile`: PHP 8.6 with Composer, make, git, the zip and mbstring extensions and pcov). The project folder
is mounted, so the container and the host share `vendor/` and `var/`.

```bash
HOST_UID="$(id -u)" HOST_GID="$(id -g)" docker compose up --build
```

Then open http://127.0.0.1:8000 and log in as `admin` / `change-me-now`. The port is published on the loopback
address of the host only. Use `HOST_UID` and `HOST_GID`, not `UID` and `GID`: bash does not let a command set `UID`.

## Development

- `php bin/phpunit` (or `make test`): the phpunit tests (no network; each run uses its own SQLite file). The pages
  link the built CSS, so run `tools/fetch-tailwind` and `php bin/console tailwind:build` first (`make test` does).
  The script tests run `assets/js/*.js` under Node.js and are skipped when `node` is not installed.
- `make lint`: run `make schema`, then lint the container, the Twig templates and the YAML config.
- `php bin/console debug:router` (or `make console ARGS='debug:router'`): any `bin/console` command.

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

PHPStan, PHP-CS-Fixer and Rector run under `QA_PHP` (default: `php`) with Xdebug off. `make coverage` needs a PHP
with pcov or Xdebug.

The dev image has all of these tools. To run the checks in it:

```bash
docker compose run --rm --user "$(id -u):$(id -g)" app make qa
docker compose run --rm --user "$(id -u):$(id -g)" app make coverage
```

CI (`.github/workflows/ci.yml`) runs on each push and pull request. It has four jobs:

- `tests`: the quick start commands (`composer install`, the migrations, the bank import), then phpunit, on PHP 8.4
  and 8.5.
- `quality`: `make qa` and `make coverage` in the dev image. The coverage report is a build artifact.
- `production-runtime`: `make lint` and `make test` on the production runtime (see "The production runtime").
- `shellcheck`: `make shellcheck`.

Commands of the app:

| Command | What it does |
|---|---|
| `app:bank:import [--if-changed] [--dry-run]` | Read the banks (and `banks-private/`) and update the questions. It never deletes a question. Each line counts the questions it left out: duplicate, out of scope, invalid. |
| `app:bank:convert-simulator` | Convert the PHP arrays of the simulator bank to JSON (without `include`). |
| `app:fixes:export` / `app:fixes:import` | Write or read the corrections as JSON. |
| `app:db:backup [--pre-start]` | Copy the database (`VACUUM INTO`), check the copy, export the corrections (not with `--pre-start`). |

Contributor rules (code style, security rules, approved packages) are in `CONTRIBUTING.md`. The original design note is
`docs/plan.md`.

## Configuration

The app reads these environment variables. `.env` holds the dev defaults. Put local changes in `.env.local`
(git-ignored).

| Variable | Default (dev) | Meaning |
|---|---|---|
| `APP_ENV` | `dev` | `dev`, `test` or `prod`. |
| `APP_SECRET` / `APP_SECRET_FILE` | in `.env.dev` | The kernel secret. `.env.dev.local` can override it. In prod, a file (`APP_SECRET_FILE`). |
| `DATABASE_URL` | `var/data_dev.sqlite` | The SQLite database. Only SQLite is supported. |
| `TRUSTED_HOSTS` | `^(localhost\|127\.0\.0\.1)$` | The Host header allowlist (regular expression). |
| `REGISTRATION_ENABLED` | `1` | `1`: anyone who can open the app can create an account at `/register`. `0`: `/register` answers 404 and the login page shows no sign-up link. `deploy/site.env` has no key for it yet, so a deployment keeps `1`. |
| `BACKUP_DIR` | `var/backups` | The folder of `app:db:backup`. |
| `APP_TIMEZONE` | `UTC` | The time zone of the statistics weeks (an IANA name). The database uses UTC: the kernel sets the PHP default time zone to UTC at boot, whatever `date.timezone` says. In prod, the `APP_TIMEZONE` key of the site file. |
| `DEFAULT_URI` | `http://127.0.0.1:8000` | The base URL for URLs made in console commands. In prod (`.env.prod.local`), `https://<first name of TLS_NAMES>:<PORT>`, or `https://<BIND_ADDRESS>:<PORT>` when `TLS_NAMES` is empty. |

## Accounts

- First login: the migrations create the account `admin` with the password `change-me-now`
  (`App\Migrations\Version20261208113321::DEFAULT_PASSWORD`). Until you set a new password, every page of that
  account opens "Change password". Change it at once, before other people can reach the app.
- Upgrade of a running server: the unit runs the migrations at its start, so `admin` / `change-me-now` works as soon
  as the unit restarts after the deploy. Log in as `admin` at once and set a new password.
- Existing data: the same migration gives every attempt of the older single-user database to `admin`. An older
  server install keeps a `credentials/owner_password_hash` file. The app no longer reads it, so you can delete it.
- Fixes: only an account with the role `ROLE_ADMIN` saves or removes a fix, because a fix grades the past answers
  of every user again. The migration gives `admin` this role; a new account has only `ROLE_USER` and sees the fix
  without the form.
- Sign-up: `/register` (the "Create an account" link of the login page) makes an account with a user name of 3 to 32
  characters (a-z, 0-9, ".", "_", "-"; upper case reads as lower case) and a password of 12 characters or more.
  One IPv4 address, or one IPv6 /64 network, can post the form 5 times an hour. `REGISTRATION_ENABLED=0` turns
  sign-up off.
- "Change password" in the header menu changes the password of the signed-in account. The account stays signed in;
  its other sessions end. One account can post the form 5 times in 15 minutes.

## Deploy to a Linux server

The production setup runs the app under systemd with a strict sandbox: no outbound connections (connect() is
removed, so the app cannot reach other local services on the server either), LAN addresses only, a read-only
system and private credentials. The units target systemd 249 and later. The comments in
`deploy/templates/cert-trainer.service` give the reason for each directive.

The app sends the security headers (Content-Security-Policy, X-Content-Type-Options, Referrer-Policy) on every
response, in dev too (`src/EventListener/SecurityHeadersListener.php`). The production Caddyfile sets the same
headers again as a second layer, so that static files and the LAN refusal (403) have them as well.

You need ssh access as uid 0 to the server, `rsync` on both computers, `setpriv` (util-linux) on the server, and
`curl` and `sha256sum` or `shasum` on this computer. All site values come from a site file.

The build computer (this computer) must be one that FrankenPHP has a binary for: Linux x86_64, Linux aarch64 or
macOS arm64 (`deploy/frankenphp.sha256sums`). `bin/deploy` installs the packages under that binary.

1. Copy `deploy/site.env.example` to `deploy/site.env` (git-ignored) and set the values: the ssh host, the CPU of
   the server, the app folder, the fixed LAN address, the port, the LAN networks, the trusted hosts, the
   folders of other apps that the units must not see, the time zone and the optional host names of the
   certificate (`TLS_NAMES`).
2. Make sure that the router always gives the server the same address. The Caddyfile binds to that address.
3. Commit your code. `bin/deploy` deploys the committed HEAD only.
4. Run `bin/deploy`. It builds HEAD in `var/deploy-build` (`git archive`, then `composer install --no-dev` on the
   production runtime, then `tailwind:build --minify` with the pinned binary of `tools/fetch-tailwind` and
   `asset-map:compile` into `public/assets`, so the server never needs the Tailwind binary) and renders the units,
   the Caddyfile, the cron and `.env.prod.local` from the site file. Then it shows an rsync dry run. It changes
   nothing on the server.
5. Run `bin/deploy --apply`. If rsync would delete a file, it stops. Examine the deletions, then run
   `bin/deploy --apply --allow-deleting`. Deletions under `app/public/assets/` do not stop it: they are the old
   content-hashed CSS and JS files of an earlier build (`tools/blocking-deletions`).
6. On the server, run `bash <APP_ROOT>/app/deploy/install.sh --dry-run` and read what it will do.
7. On the server, run `bash <APP_ROOT>/app/deploy/install.sh`. It creates the user `certtrainer`, the folders,
   `credentials/app_secret`, the unit links and `/etc/cron.d/cert-trainer`. It starts nothing.
8. On the server, run `bash <APP_ROOT>/app/deploy/install.sh --enable`.
9. Install the root certificate on your devices (see "Trust the certificate").
10. On a LAN computer, open `https://<BIND_ADDRESS>:<PORT>` and log in as `admin` / `change-me-now` at once. Set a
   new password on the page that opens (see "Accounts").

The layout under `<APP_ROOT>`:

| Path | Owner and mode | Contents |
|---|---|---|
| `bin/frankenphp` | 0:0, 0755 | The binary (sha256 checked). |
| `app/` | 0:0 | The code and the rendered deploy files. `bin/deploy` writes it. |
| `etc/` | 0:0 | `Caddyfile` and `php.d/app.ini`, copied from `app/deploy/`. |
| `credentials/` | 0:0, 0700, files 0600 | `app_secret`. Only systemd reads it. |
| `data/` | certtrainer, 0700 | `db/cert.sqlite`, `backups/`, `var/` (cache, sessions, logs), `home/`, `caddy/` (the local CA and the certificates). |
| `log/`, `enabled` | 0:0 | The `ensure-running` log and the on/off marker. |

The units are `cert-trainer.service` (the web server; each start runs the cache warmup, a backup, the migrations
and the bank import first; a failed import is logged, and the app starts on the stored questions) and `cert-trainer-backup.service` with `cert-trainer-backup.timer` (daily at 03:30). The
cron job runs `deploy/ensure-running` at boot and every 15 minutes. It starts the units also when the data volume
mounts after systemd loads its units. It runs as the name of uid 0, which `install.sh` reads with
`getent passwd 0`.

`install.sh` creates `credentials/app_secret` one time (32 random bytes). A new `app_secret` ends all sessions.

### HTTPS

Caddy (in FrankenPHP) serves the app over https on `<BIND_ADDRESS>:<PORT>`. The certificate comes from Caddy's own
local CA (`tls internal`), so the server needs no internet access and no domain.

- The certificate holds `BIND_ADDRESS` and each name of `TLS_NAMES` in the site file. Add such a name to
  `TRUSTED_HOSTS` too: `deploy/render-site` refuses `BIND_ADDRESS` or a name that `TRUSTED_HOSTS` does not match.
  `deploy/check-trusted-hosts.php` does this check with Symfony's own rules (a comma-separated list of PCRE patterns,
  case-insensitive), under `$PHP` or `tools/php`; `bin/deploy` passes `tools/php`. An invalid pattern stops the render, and so does a pattern that matches the reserved name `untrusted.invalid` (such as `a|` or `.`), since it trusts names nobody listed.
- `deploy/render-site` also refuses a repeated name in `TLS_NAMES` and a name whose last label is a number (decimal or
  `0x` hex), because browsers read such a name as an IPv4 address. It refuses a name that DNS does not allow too (a
  label above 63 characters, a name above 253).
- A plain http request on the same port gets a redirect (308) to https. Nothing listens on port 80 or 443.
- A TLS handshake for any other name (SNI) fails, because Caddy has no certificate for it.
- A request with a known name (or the address) in the handshake, but another `Host` header, gets
  `421 Misdirected Request`, without the app.
- Bookmark the https address. An http address is redirected, but that first request goes over plain http.
- Caddy makes the CA at the first start, in `data/caddy/data/caddy/pki/`. The root certificate is valid for about
  10 years. The intermediate certificate (7 days) and the site certificates (12 hours) renew automatically, offline.
- Caddy never writes to the trust store of the server (`skip_install_trust`), and it makes no ACME or OCSP request.
- The session cookie has the `Secure` flag (`cookie_secure: auto`).
- If you delete `data/caddy/`, Caddy makes a new CA at the next start. Install the new root certificate again.

### Trust the certificate

Browsers trust the app only after you install the root certificate of the CA. Do these steps one time per device.

**WARNING: the root certificate has no name constraints, so a device that trusts it accepts a certificate from this
CA for any site, also a bank. Its key (`root.key`) is in `data/caddy/` on the server. A person with a copy of
`data/` or with code execution in the app can make such a certificate. Install the root only on your own devices,
and remove it from each device when you stop using the app.**

1. Copy the root certificate from the server:

   ```bash
   ssh <DEPLOY_HOST> 'cat <APP_ROOT>/data/caddy/data/caddy/pki/authorities/local/root.crt' > cert-trainer-root.crt
   ```

2. Examine it: `openssl x509 -in cert-trainer-root.crt -noout -subject -enddate` shows
   `Caddy Local Authority - <year> ECC Root` and a date about 10 years ahead.
3. Install it as a trusted root CA on each device:
   - Linux, system store (curl and most apps). Debian and Ubuntu: copy the file to
     `/usr/local/share/ca-certificates/`, then run `sudo update-ca-certificates`. Fedora: copy it to
     `/etc/pki/ca-trust/source/anchors/`, then run `sudo update-ca-trust`.
   - Linux, Chrome and Chromium (they read the NSS database; `certutil` is in the package `libnss3-tools`). The
     database exists only after the first start of Chrome. If Chrome never ran, run the first two commands too:

     ```bash
     mkdir -p "$HOME/.pki/nssdb"
     certutil -d "sql:$HOME/.pki/nssdb" -N --empty-password
     certutil -d "sql:$HOME/.pki/nssdb" -A -t "C,," -n cert-trainer -i cert-trainer-root.crt
     ```

   - Firefox (all systems): Settings > Privacy & Security > Certificates > View Certificates > Authorities >
     Import. Select "Trust this CA to identify websites".
   - macOS (Safari and Chrome use the System keychain):

     ```bash
     sudo security add-trusted-cert -d -r trustRoot -k /Library/Keychains/System.keychain cert-trainer-root.crt
     ```

   - Windows: double-click the file > Install Certificate > Current User > "Place all certificates in the
     following store" > Browse > Trusted Root Certification Authorities > OK > Next > Finish. Select Yes in the
     "Security Warning" dialog. Edge and Chrome use it.
   - Android: Settings > Security > More security settings > Encryption & credentials > Install a certificate >
     CA certificate, then select the file. The menu names change a little between vendors.
   - iOS and iPadOS: send the file to the device (AirDrop, mail or Files) and open it. Install the profile in
     Settings > General > VPN & Device Management. Then turn on full trust in Settings > General > About >
     Certificate Trust Settings.
4. Open `https://<BIND_ADDRESS>:<PORT>` and change your bookmarks from http to https.

### The production runtime

Production runs the app on one static FrankenPHP binary: FrankenPHP 1.14.1 with PHP 8.6.0 and pdo_sqlite. The dev
setup does not need it.

- `tools/fetch-frankenphp` downloads the pinned binary for this computer to `tools/frankenphp` (git-ignored) and
  checks its sha256 against `deploy/frankenphp.sha256sums`. FrankenPHP has binaries for Linux x86_64 and aarch64
  and for macOS arm64. `tools/php` runs PHP from this binary, for example `tools/php bin/console about`.
- `tools/composer` runs the host `composer`, or the pinned `composer.phar` through `tools/php` when there is no
  host Composer or when `COMPOSER_PHAR=1` is set. `tools/fetch-composer` downloads the phar and checks it against
  `tools/composer.sha256sums`. Add `--no-scripts`: under `tools/php`, `PHP_BINARY` is the FrankenPHP binary, and
  the Symfony scripts cannot run it.
- `bin/deploy` installs the packages of the build with the pinned `composer.phar` under `tools/php`, so the Composer
  platform check is the one of the server. It copies the binary for `SERVER_ARCH` to `<APP_ROOT>/bin/frankenphp`.
- To run the checks of the CI job `production-runtime`: `tools/fetch-frankenphp`, then `make lint PHP=tools/php`
  and `make test PHP=tools/php`. PHPStan, PHP-CS-Fixer and Rector never run under `tools/php`: they start their
  worker processes through `PHP_BINARY`.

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
| `banks-private/` | Private packs (git-ignored, optional). See "Private packs". |
| `tests/` | The phpunit tests. |
| `deploy/templates/` | The units, the Caddyfile and the cron, with site placeholders. |
| `deploy/render-site`, `deploy/check-trusted-hosts.php`, `deploy/install.sh`, `deploy/ensure-running` | Rendering (with the `TRUSTED_HOSTS` check), server install and the cron check. |
| `deploy/site.env.example` | The keys of the git-ignored site file. |
| `bin/deploy` | Build, render and rsync to the server. |
| `dev/` | The Docker dev and CI image (`dev/Dockerfile`). |
| `tools/` | The production runtime (`php`, `composer`, the download scripts with their pinned checksums) and `coverage-check.php`. |
| `.github/workflows/` | The CI workflow. |
| `docs/plan.md` | The original design note. |

## Question banks and credits

| Folder | Source | Licence |
|---|---|---|
| `banks/simulator/` | [raffaelecarelle/symfony-certification-simulator](https://github.com/raffaelecarelle/symfony-certification-simulator) | GPL-3.0-or-later |
| `banks/certificationy-symfony/` | [certificationy/symfony-pack](https://github.com/certificationy/symfony-pack) | MIT |
| `banks/certificationy-php/` | [certificationy/php-pack](https://github.com/certificationy/php-pack) | MIT |
| `banks/sf8/` | [jasseryah-mazars/Sf-8.0](https://github.com/jasseryah-mazars/Sf-8.0) (Thomas Berends and the Symfony 8 Expert Certification Prep contributors) | MIT |
| `banks/manonlamarre/` | [Manonlamarre/certification-symfony](https://github.com/Manonlamarre/certification-symfony) (Louis-Arnaud) | MIT |
| `banks/t-merlin/` | [t-merlin/symfony-certification-training](https://github.com/t-merlin/symfony-certification-training) (questions credited to t-merlin) | MIT: the repository's LICENSE file, the Symfony skeleton's MIT text |
| `banks/cert-trainer/` | 313 questions written for this project from the Symfony 8.0 documentation, each checked against its doc page (format in its README) | GPL-3.0-or-later (its LICENSE points to the root LICENSE) |

Each folder keeps the LICENSE of its authors and a SOURCE file with the version and the commit (cert-trainer lives
in this repository, so its SOURCE has no commit). The app runs on
[Symfony](https://symfony.com) and [FrankenPHP](https://frankenphp.dev) (both MIT).

The import reads the packs in the order of the table, then the private packs. Rules:

- Stable keys: the first three packs key a question by its normalised text. The sf8, manonlamarre, cert-trainer and
  private packs use the bank's own id (`sf8:<id>`, `manonlamarre:<uuid>`). t-merlin has no ids, so its key is
  `t-merlin:<track>:<sha1 of the normalised text>`, code block included: an edited text is a new question.
- Duplicates: a question of sf8 or a later pack whose normalised text an earlier pack picked by track (simulator,
  sf8 and the packs after it) holds is left out and counted. Certificationy does not count: a quiz draws it by ticked
  category (or as a weak question in a drill), never in the timed exam. The picker leaves out a certificationy copy of any such text, and
  keeps a text that several of those packs hold only in the first pack in import order. Inside the private packs it
  keeps only the copy of the earliest folder in name order, then the lowest id (for example a skipped private folder's
  stored rows and a later folder's copy); repeats inside one public pack stay. A kept copy counts as seen when you
  answered a dropped copy of the same text.
- Left out and counted: questions that the bank marks `out_of_scope` (sf8), and questions with no correct answer.
- Topics: the file, folder or component name gives the exam topic (`src/Bank/SourceTopicMap.php`). HTTP caching is
  legacy: exam runs leave it out. The t-merlin `<info>` tags are removed and its code snippet goes below the question.
  A manonlamarre question links its first help link; its help text keeps every link.
- sf8 is machine-written, manonlamarre targets Symfony 6.4 and 7.0, and t-merlin targets 7.x: expect wrong answers.
  Use the correction feature when an answer is wrong.

### Private packs

Put a pack that you may not publish in `banks-private/<name>/` (git-ignored). Its SOURCE file needs a `version` line
and a `format` line: `categories-yaml` (the format of `banks/cert-trainer/README.md`) or `choices-json` (a list of
`{id, type, stem, code, choices, correct, explanation, documentationUrl}`, one file per topic). The import keys them
`private:<name>:<id>` and skips the folder when it is missing. A question whose text an earlier sub-folder (in name
order) holds is left out and counted as a duplicate. A sub-folder that cannot be read (no SOURCE, an unknown format,
an unknown topic file, no data file of its format, a broken or unreadable file, a SOURCE or data file over 2 MB, a
text that is not valid UTF-8, a `:`, `\` or file pattern character in its name, an id with `:` or `#`, an id that is
there twice) is skipped and named in the import output with the reason;
its stored questions stay as they are. `bin/deploy` copies `banks-private/` from the working copy into the build, so
the server gets it; a pack removed locally is deleted on the server (the dry run lists it).

## Licence

cert-trainer is free software under the GNU General Public License, version 3 or later (GPL-3.0-or-later), because
it ships the GPL simulator bank. See `LICENSE` for the licence text and the copyright holder. The MIT banks
(certificationy, sf8, manonlamarre, t-merlin) keep their MIT licence.

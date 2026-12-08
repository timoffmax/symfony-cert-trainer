# cert-trainer: original design note

This is the original design note of the app. It is kept for the reasons behind the design. Where it and the code
differ, the code and README.md are correct. The site values (the address, the LAN and the app folder) come from
`deploy/site.env`; this note writes them as `<BIND_ADDRESS>`, `<LAN_CIDR>` and `<APP_ROOT>`.

## Summary

cert-trainer is a small Symfony 8.2 web app on a small Linux server. It drills the owner for the Symfony 8 exam with both community question banks. It runs training and exam modes, a timed 75-question / 90-minute exam, per-topic history with re-drill, and owner corrections that rescore past answers at once. One FrankenPHP 1.14.1 binary serves it on the LAN only, behind a login, under a hardened systemd unit that cannot open outbound connections.

## Packages

Symfony components (named by this plan):
- `symfony/flex`, `framework-bundle`, `runtime` (native FrankenPHP support), `dotenv`, `console` and `yaml` (config and the certificationy banks), all 8.2.*.
- `twig-bundle` (brings twig/twig).
- `security-bundle` (brings security-csrf and password-hasher).
- `rate-limiter` (login throttling).
- `clock` (deadline checks, MockClock in tests).
- dev: `browser-kit` and `css-selector` (WebTestCase).

These need your OK (they are not Symfony components):
- `doctrine/orm` ^3, `doctrine/doctrine-bundle` ^3 and `doctrine/doctrine-migrations-bundle` ^4;
- dev: `phpunit/phpunit` (the current major).

The CSS (2026-12-08: the owner asked for Tailwind CSS):
- `symfony/asset` and `symfony/asset-mapper` 8.2.* (versioned asset paths, `public/assets` built by `asset-map:compile`; asset-mapper brings `composer/semver`);
- `symfonycasts/tailwind-bundle` ^1.0 (`tailwind:build`; brings `symfony/http-client` and `symfony/process`). It runs the pinned binary of `tools/fetch-tailwind` (sha256 in `deploy/tailwind.sha256sums`) and never downloads one. The CSS is built in `bin/deploy`; the server never runs the binary, and the app makes no outbound connection.

The link checker (2026-12-08: the owner asked for checked Symfony 8.2 doc links):
- dev: `symfony/http-client` 8.2.* for `app:docs:check-links --online`, a command of the dev and test environments only. Production still installs the package through `symfonycasts/tailwind-bundle`, but no production code uses it.

Not used: form, validator, serializer, monolog (the kernel logger writes to stderr, which journald collects), maker, Turbo/Stimulus, JS libraries.

## Data model

SQLite file `data/db/cert.sqlite`. A DBAL middleware sets these PRAGMAs: WAL, `foreign_keys=ON`, `busy_timeout=5000` and `synchronous=NORMAL`. All times are UTC. Enums are backed PHP enums.

- **question**:
  - `stable_key` UNIQUE, `bank`, `track` (symfony|php) and `category` (the raw label);
  - `exam_topic` (one of 14 cases) and `relevance` (current|legacy|outdated);
  - `text`;
  - `answers` (JSON: `{key, label, text, correct}`; the key is a 12-hex sha1 of the normalised text with its case kept (case can decide the verdict), with `#n` for a repeat inside one question);
  - `doc_path`, `doc_url` and `help`;
  - `content_hash` and `retired_at`.
- **question_fix**: one row per question.
  - `status`: disputed|overridden|excluded;
  - `correct_keys`, `note`, `doc_url` (http(s) only);
  - `based_on_hash` and `updated_at`.
  - A fix is stale when `based_on_hash` ≠ `content_hash`.
- **attempt**:
  - `mode` (training|exam|timed_exam|drill), `source`, `scope` and `category_keys`;
  - `length`, `question_ids`, `seed` and `status`;
  - `started_at`, `deadline_at` and `finished_at`;
  - `scored_count` and `correct_count`.
- **attempt_item**:
  - `position`, `question_id` and `answer_order`;
  - `selected_keys`, `flagged` and `answered_at`;
  - `is_correct`, `was_scored` and `correct_keys_at_grading`.
- **bank_import**: `pack`, `version`, `files_hash` and the counts.

## Import and owner fixes

1. Commit the banks under `banks/`, with each LICENSE (GPL-3.0-or-later, MIT) and a SOURCE file (repo, version, commit, licence).
2. Run `app:bank:convert-simulator` once on the PC. It parses the PHP arrays with a `token_get_all` allowlist and writes JSON. Nothing includes the PHP files.
3. `app:bank:import [--if-changed] [--dry-run]` reads JSON and YAML, then upserts by `stable_key` in one transaction per pack.
   - `stable_key` = `<bank>:<track>:` + a sha1 of the normalised text (NFC, trim, whitespace collapsed, lowercase), with `#n` for duplicates.
   - The import retires missing rows and revives returning rows. It never deletes a row.
   - It never writes `question_fix`.
   - Two runs on the same files give 0 changes.
4. CategoryTopicMap is a constant map. A test fails on any unmapped category.
   - HTTP Cache and cache-http become `legacy`.
   - Symfony3 and Bundles become `outdated`.
5. DocLinkMapper maps doc paths:
   - `sf-doc/x.rst` goes to `symfony.com/doc/8.0/x.html`;
   - `php-doc/...` goes to php.net rule by rule, with a manual-lookup fallback.
6. A fix save runs in one transaction. It writes the fix, then the Regrader updates every item of that question and the totals of the attempts that hold it.
   - "Disputed" and "excluded" items stop counting.
   - The Questions page lists stale fixes under "Needs review".
   - The scorer does not apply a stale fix: the bank keys grade the item, and the item is not scored until the owner reviews the fix.
7. `app:fixes:export` and `app:fixes:import` keep a JSON copy, keyed by `stable_key` and by answer text.

## Quiz and exam flow

The app uses server-rendered Twig and plain forms with Post/Redirect/Get. Every POST carries a token that `#[IsCsrfTokenValid]` checks. The session holds the active attempt id, never the URL. Each answer, finish and abandon form also posts the id of the attempt that its page shows. The controller refuses the post, with no write, when that id is not the session's attempt. Read-only result pages take an id. The attempts list shows no score for an open attempt.

Routes:
- `GET /`;
- `GET /quiz/new` and `POST /quiz`;
- `GET|POST /quiz/q/{position}`;
- `GET /quiz/q/{position}/feedback`;
- `POST /quiz/finish` and `POST /quiz/abandon`;
- `GET /attempts` and `GET /attempts/{id}`;
- `GET /questions`, `GET /questions/{id}` and `POST /questions/{id}/fix`;
- `GET /stats`, `GET /weak` and `POST /drill`.

The setup:
- Source: simulator, certificationy or both. "Both" removes duplicate texts.
- Simulator scope: Symfony, PHP or mixed. Mixed takes `php = round(n*10/75)` from the PHP track, so 75 gives 10+65 and 20 gives 3+17.
- Certificationy: training or exam, with one or more categories. Outdated categories are unticked by default.
- Length: 1-200. The default is 10, or 75 for exam and mixed runs. (2026-12-08: the new-quiz wizard offers only the presets 5, 10, 20, 40 and 75; the drill keeps 1-200.)

QuestionPicker is pure and seeded. It shuffles the answers per item and prefers unseen questions in exam runs. A question is seen when an attempt holds an answer to it; a picked question with no answer stays unseen. Every question shows checkboxes with no answer count. Scoring is all or nothing on the exact key set.

The timed exam uses 75 mixed questions. `deadline_at` = start + 90 min. A late answer POST (after deadline + 5 s) is refused and closes the attempt. A GET never writes:
- Pages derive "expired" from the clock.
- `timer.js` only shows the countdown and posts Finish at 0.
- If the tab closed, the dashboard shows a "Save expired result" POST.
- The next start also closes the old attempt first.

## Stats and re-drill

StatsRepository holds read-only SQL. It counts only scored items of closed attempts. PHP puts the rows into ISO weeks in `APP_TIMEZONE`. Inline SVG bars come from a Twig macro.

The stats page shows:
- accuracy per topic: all time, the last 30 days and the trend;
- a topic × week grid;
- timed-exam scores with a `PASS_MARK_PERCENT` line;
- accuracy per bank and per category;
- single-answer vs multi-answer accuracy;
- coverage per topic (questions seen of the pool).

A question is weak until you answer it right `DRILL_EXIT_STREAK` times in a row after its last wrong answer. `POST /drill` starts a training-style attempt over the weak questions. A topic filter is optional, and the default length is 20.

## Login and security

- **User:** OwnerUserProvider returns one InMemoryUser. The name comes from `OWNER_USERNAME`. The hash comes from `%env(trim:file:OWNER_PASSWORD_HASH_FILE)%`. The committed `.env.prod` points that variable into `${CREDENTIALS_DIRECTORY}`. APP_SECRET works the same way. The hasher is `auto`.
  - 2026-12-08: user accounts (`app_user`, sign-up, a forced first password change, per-user attempts) replaced the single owner; README "Accounts".
- **Login:** form_login with `enable_csrf`. Throttling allows 5 attempts per 15 min, on a filesystem pool in the share dir. Logout is a POST with CSRF.
  - The throttling runs without a lock, because `symfony/lock` is not an approved package. The limit therefore holds only for sequential attempts: parallel login posts can pass it, and a fixed window allows 5 attempts at its end and 5 more at the start of the next. The real defence is the 12-character password minimum. A flock store with `login_throttling.lock_factory: lock.factory` needs your OK.
- **Session:** files in `data/var/share/sessions`, with httponly and SameSite=Strict cookies, and `trusted_hosts` set to the server IP and host name.
- **Output:** Twig autoescape, no `|raw`, and doc links only after an http(s) check.
- **Headers:** a strict CSP with `'self'` only, nosniff, Referrer-Policy no-referrer, and no Server header. PHP sets `expose_php=0` and `allow_url_fopen=0`.

## Server runtime and unit

Port **8790**. The app folder is `<APP_ROOT>`:
- `bin/frankenphp` (0:0, sha256 checked);
- `app/` (0:0);
- `etc/` (0:0);
- `credentials/` (0:0 0700, files 0600);
- `data/` (owned by `certtrainer`, 0700).

The app runs in classic mode. Worker mode is a one-line change later. `etc/php.d/app.ini` sets:
- `opcache.enable=1`, `opcache.validate_timestamps=0`;
- `opcache.jit=disable`, `opcache.jit_buffer_size=0`, `pcre.jit=0` (both JITs off, for MemoryDenyWriteExecute);
- `memory_limit=128M`, `date.timezone=UTC`.

```
{
	admin off
	auto_https off
	persist_config off
	skip_install_trust
	servers {
		protocols h1
	}
	frankenphp {
		num_threads 4
	}
}
http://:8790 {
	bind <BIND_ADDRESS>
	@outside not remote_ip <LAN_CIDR>
	respond @outside 403
	root * <APP_ROOT>/app/public
	encode zstd gzip
	header {
		-Server
		Content-Security-Policy "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'"
		X-Content-Type-Options nosniff
		Referrer-Policy no-referrer
	}
	php_server
}
```

Unit `cert-trainer.service`:
- **Start:**
  - `Type=exec`, `User=`/`Group=certtrainer`;
  - `Environment=` with APP_ENV, APP_CACHE_DIR, APP_SHARE_DIR, APP_LOG_DIR, DATABASE_URL, PHP_INI_SCAN_DIR, HOME, XDG_*, `GOMEMLIMIT=300MiB` and OWNER_USERNAME;
  - two `LoadCredential=` lines;
  - `ExecStartPre=` lines that run `app:db:backup`, `cache:clear`, `doctrine:migrations:migrate --no-interaction --allow-no-migration` and `app:bank:import --if-changed`.
- **Hardening:**
  - `UMask=0077`, `PrivateTmp=yes`, `ProtectSystem=strict`, `ProtectHome=yes`;
  - `TemporaryFileSystem=/run:ro`, `ReadWritePaths=.../data`;
  - `InaccessiblePaths=.../credentials`, plus the folders of other apps on the server;
  - `NoNewPrivileges=yes`, `CapabilityBoundingSet=`, `PrivateDevices=yes`;
  - `ProtectKernelModules=yes`, `ProtectKernelLogs=yes`, `ProtectClock=yes`, `ProtectHostname=yes`;
  - `RestrictAddressFamilies=AF_INET AF_UNIX`, `RestrictNamespaces=yes`, `RestrictRealtime=yes`, `RestrictSUIDSGID=yes`, `LockPersonality=yes`;
  - `MemoryDenyWriteExecute=yes`, `SystemCallArchitectures=native`;
  - `SystemCallFilter=@system-service`, then `SystemCallFilter=~@privileged @resources connect`, with `SystemCallErrorNumber=EPERM`;
  - `IPAddressAllow=<LAN_CIDR>`, `IPAddressDeny=any`;
  - `LimitNOFILE=4096`, `MemoryMax=384M`, `TasksMax=64`, `Restart=on-failure`.
- **Never use:** ProtectProc, ProtectKernelTunables, ProtectControlGroups or LoadCredentialEncrypted.

Also:
- `cert-trainer-backup.timer` runs a daily oneshot: `VACUUM INTO`, then `integrity_check`, then the export. It keeps 14 copies.
- `ensure-running` is a root cron. It starts the units after a late mount of the data volume.
- `bin/deploy` runs `git archive` and `composer --no-dev`, then an rsync dry run. It stops on any `*deleting` (2026-12-08: except the old content-hashed files under `app/public/assets/`, `tools/blocking-deletions`), then rsyncs with `--chown=0:0` and restarts. You can pull the backups to the PC with rsync.

## Dev setup

- Run Composer on the host PHP, with `config.platform.ext-pdo_sqlite` faked.
- Run DB code through `tools/frankenphp php-cli` (git-ignored): `make console`, `make test` and `make serve` on 127.0.0.1:8790. (2026-12-08: dev now uses the host PHP and `symfony serve` on port 8000; README "Quick start".)
- Run `make test-unit` on the host PHP with Xdebug (picker, scorer, readers, mappers).
- Tests use SQLite in a temp file, MockClock and no network.

## Milestones

1. **Runtime proof (PC):** fetch the binary and check `php-cli -v` and `-m`. Expect pdo_sqlite and JIT off. Make the skeleton, the login and logout, and WebTestCase tests for access control and CSRF.
2. **Server sandbox proof (your OK):** create the user and the folders. Run a hello app under the exact unit. Record the journal for SIGSYS and EPERM. Prove that the other interfaces and loopback are refused.
3. **Data and import:** the entities, the converter, the import and the maps. Tests cover idempotence, retirement and reordering. Expect 671 simulator rows and 320 certificationy rows.
4. **Quiz:** setup, picker ratios, training and exam, scorer, resume and abandon.
5. **Timed exam:** deadline, late-POST refusal, grid and flags, timer.js, MockClock tests.
6. **Fixes:** fix form, Regrader, stale list, export and import.
7. **Stats and drill:** the charts, the weak list and POST /drill.
8. **Operations and first deploy (your OK):** backups, ensure-running, deploy dry run, LAN check.

## Risks

- **PHP version in the binary:** the PHP version (8.5 or 8.6) and the libc are not confirmed. Check them before you pin `platform.php`.
- **Go and seccomp:** Go may react badly to EPERM on setrlimit, on IPv6 probes or on netlink. Change one directive at a time, and only with journal evidence.
- **Fixed address:** `bind <BIND_ADDRESS>` fails if DHCP gives the server another address.
- **Upstream text edits:** an edited question text gets a new key and retires the old row, so its fix goes stale. Re-apply it from the export.
- **Bank quality:** early stats will be noisy until you fix the bad answers. Messenger has only 4 questions.
- **Plain http:** the password crosses the LAN in clear.

## Decisions needed

1. **Packages:** may the plan add Doctrine (orm, bundle, migrations) and phpunit? Recommended: yes.
2. **Exam version:** which exam do you take? Recommended: Symfony 8 (14 topics, docs 8.0). HTTP Cache questions are legacy and stay out of exam runs.
3. **Disputed questions:** ask them without a score, or hide them? Recommended: ask them, without a score.
4. **Weak-spot exit streak:** recommended: 2 right answers in a row.
5. **Exam navigation:** may you go back and flag questions in the exam? Recommended: yes.
6. **Pass mark:** recommended: 70% (not official).
7. **Address and port:** is the server address reserved? Is port 8790 OK? Recommended: reserve the address, and confirm the port with a read-only `ss -ltn`.
8. **TLS:** plain http, or Caddy `tls internal`? Recommended: http now.
9. **Downloads and server setup:** may the binary be downloaded, and the `certtrainer` user and the root cron be created on the server later? Each step needs your OK.

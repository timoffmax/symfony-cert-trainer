# cert-trainer

[![CI](https://github.com/timoffmax/symfony-cert-trainer/actions/workflows/ci.yml/badge.svg)](https://github.com/timoffmax/symfony-cert-trainer/actions/workflows/ci.yml)

cert-trainer is a self-hosted web app that prepares you for the Symfony 8 certification exam. Each user account keeps
its own progress. The app runs on your own computer or on a small Linux server (for example a NAS) in your LAN.

What the app is not:

- It is **unofficial**. SensioLabs and the Symfony project do not support it.
- It is not a source of truth. The questions come from community banks, and some answers are wrong or out of date.
  Examine each doubtful answer in the Symfony documentation.
- It is not for the internet. Use it on a trusted LAN only.

![A wrong answer with its marks, the explanation and the AI-checked panel](docs/images/feedback.png)

## Features

- Training and exam runs over 3,127 Symfony and PHP questions from seven public banks.
- A timed exam: 75 questions in 90 minutes, with flags and a question grid.
- Clear feedback: each answer shows if you picked it and if it is correct.
- Explanations from the banks, with links to the Symfony 8.2 documentation.
- An "AI-checked" panel: how sure an offline check is that the bank's marked answer is right.
- A list of your weak questions, and a drill over them.
- Statistics per topic and per week, and your exam scores against a 70% pass mark (not official).
- Fixes of bad bank answers, shared by all accounts, with a JSON export and import.
- User accounts, each with its own attempts, statistics and weak questions.
- Daily backups of the database and the fixes on a server.
- A light and a dark theme, and a layout for phones.

<img src="docs/images/mobile-dark.png" alt="A quiz question on a phone in the dark theme" width="320">

## Quick start

You need:

- PHP 8.4.1 or later and Composer 2;
- `make`;
- `curl`, and `sha256sum` or `shasum`, for `tools/fetch-tailwind` (it downloads the pinned Tailwind CSS binary).

[Install](docs/install.md) lists the PHP extensions and the other ways to run the app. Its
[Quick start](docs/install.md#quick-start) shows the plain commands without `make`.

```bash
git clone https://github.com/timoffmax/symfony-cert-trainer.git
cd symfony-cert-trainer
make setup
make serve
```

1. Open the address that `make serve` shows.
2. Log in as `admin` with the password `change-me-now`.
3. Set a new password. The app shows only the "Change password" page until you do.

[Install](docs/install.md) explains each step and the Docker setup. [Deploy](docs/deploy.md) puts the app on a
Linux server with HTTPS. The server uses a certificate from its own local certificate authority. Install its root
certificate one time on each device (see [Trust the certificate](docs/deploy.md#trust-the-certificate)).

## Documentation

- [User guide](docs/user-guide.md): start a quiz, read the feedback, drill weak questions, read the statistics.
- [Accounts](docs/accounts.md): the first login, sign-up, passwords, roles and the fixes export.
- [Install](docs/install.md): run the app on your computer, with or without Docker, and the configuration.
- [Deploy](docs/deploy.md): run the app on a Linux server with HTTPS, backups and the production runtime.
- [Question banks](docs/question-banks.md): the banks, their credits and licences, and private packs.
- [Answer checks](docs/answer-checks.md): the doc links on Symfony 8.2 and the answer check files.
- [Development](docs/development.md): tests, quality checks, CI, releases and the project layout.
- [Architecture plan](docs/plan.md): the original design of the app.
- [Docs index](docs/README.md): every docs file on one page.

## Credits

The questions come from community banks. [Question banks](docs/question-banks.md) credits each author and licence.

## Licence

cert-trainer is free software under the GNU General Public License, version 3 or later (GPL-3.0-or-later), because
it ships the GPL simulator bank. See `LICENSE` for the licence text and the copyright holder. The MIT banks
(certificationy, sf8, manonlamarre, t-merlin) keep their MIT licence.

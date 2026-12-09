# Question banks and credits

This page tells you where the questions come from, who wrote them and under which licence. It also explains how
the import reads the banks and how to add a private pack.

The questions come from community banks. Some answers in these banks are wrong or out of date. An admin can
save a fix for such an answer (see [Fixes](user-guide.md#fixes)). Examine each doubtful answer in the Symfony
documentation.

## The banks

| Folder | Source | Licence |
|---|---|---|
| `banks/simulator/` | [raffaelecarelle/symfony-certification-simulator](https://github.com/raffaelecarelle/symfony-certification-simulator) | GPL-3.0-or-later |
| `banks/certificationy-symfony/` | [certificationy/symfony-pack](https://github.com/certificationy/symfony-pack) | MIT |
| `banks/certificationy-php/` | [certificationy/php-pack](https://github.com/certificationy/php-pack) | MIT |
| `banks/sf8/` | [jasseryah-mazars/Sf-8.0](https://github.com/jasseryah-mazars/Sf-8.0) (Thomas Berends and the Symfony 8 Expert Certification Prep contributors) | MIT |
| `banks/manonlamarre/` | [Manonlamarre/certification-symfony](https://github.com/Manonlamarre/certification-symfony) (Louis-Arnaud) | MIT |
| `banks/t-merlin/` | [t-merlin/symfony-certification-training](https://github.com/t-merlin/symfony-certification-training) (questions credited to t-merlin) | MIT: the repository's LICENSE file, the Symfony skeleton's MIT text |
| `banks/cert-trainer/` | 313 questions written for this project from the Symfony 8.0 documentation, each checked against its doc page (format in its README) | GPL-3.0-or-later (its LICENSE points to the root LICENSE) |

Each folder keeps the LICENSE of its authors and a SOURCE file with the version and the commit. The cert-trainer
bank lives in this repository, so its SOURCE has no commit.

The app runs on [Symfony](https://symfony.com) and [FrankenPHP](https://frankenphp.dev) (both MIT).

cert-trainer itself is free software under the GPL-3.0-or-later, because it ships the GPL simulator bank. The MIT
banks (certificationy, sf8, manonlamarre, t-merlin) keep their MIT licence.

## Quality of the banks

Expect wrong answers in these banks:

- sf8 is machine-written.
- manonlamarre targets Symfony 6.4 and 7.0.
- t-merlin targets Symfony 7.x.

When an answer is wrong, an admin can save a fix. The [answer checks](answer-checks.md) also flag many doubtful
answers.

## How the import reads the banks

The import reads the packs in the order of the table, then the private packs. It follows these rules.

### Stable keys

- The first three packs key a question by its normalised text.
- The sf8, manonlamarre, cert-trainer and private packs use the bank's own id (`sf8:<id>`, `manonlamarre:<uuid>`).
- t-merlin has no ids, so its key is `t-merlin:<track>:<sha1 of the normalised text>`, code block included. An
  edited text is a new question.

### Duplicates

The import and the quiz picker both remove duplicates. The packs that a quiz picks by track are simulator, sf8 and
the packs after it.

- The import skips and counts a question of sf8 or a later pack when an earlier track-picked pack has the same
  normalised text.
- Certificationy does not count for the import. A quiz draws it by ticked category (or as a weak question in a
  drill), never in the timed exam.
- The picker keeps a text only in the first track-picked pack in import order that holds it. It skips every
  other copy, the certificationy copies included.
- Inside the private packs, the picker keeps only the copy of the earliest pack folder in name order, then the
  lowest id. This rule includes the stored rows of a skipped private folder.
- Repeats inside one public pack stay.
- A kept copy counts as seen when you answered a dropped copy of the same text.

### Other questions that the import skips

The import skips and counts these questions:

- questions that the bank marks `out_of_scope` (sf8);
- questions with no correct answer.

### Topics

- The file, folder or component name gives the exam topic (`src/Bank/SourceTopicMap.php`).
- HTTP caching is legacy: exam runs skip it.
- The import removes the t-merlin `<info>` tags and puts its code snippet below the question.
- A manonlamarre question links its first help link. Its help text keeps every link.

## Private packs

A private pack is a question pack that you may not publish. The app reads it like a public bank, but git never
tracks it.

1. Put the pack in `banks-private/<name>/` (git-ignored).
2. Add a SOURCE file with a `version` line and a `format` line.
3. Run the import.

The `format` line takes one of two values:

- `categories-yaml`: the format of `banks/cert-trainer/README.md`.
- `choices-json`: a list of `{id, type, stem, code, choices, correct, explanation, documentationUrl}`, one file per
  topic.

The import keys the questions `private:<name>:<id>`. Without a `banks-private/` folder, it reads no private pack.
The import skips and counts as a duplicate each question whose text an earlier pack folder (in name order) holds.

The import skips a pack folder that it cannot read, and names it in its output with the reason. The stored questions
of that folder stay as they are. A pack folder cannot be read when it has one of these problems:

- no SOURCE file, or an unknown format;
- an unknown topic file, or no data file of its format;
- a broken or unreadable file, or a SOURCE or data file over 2 MB;
- a text that is not valid UTF-8;
- a `:`, `\` or file pattern character in its name;
- an id with `:` or `#`, or an id that is there twice.

`bin/deploy` copies `banks-private/` from the working copy into the build, so the server gets it.

> **Warning:** a pack that you remove locally is deleted on the server at the next deploy. The dry run lists it.

Two names are reserved. Both stay git-ignored with the packs:

- `banks-private/doc-links.json`: the doc link map of the links that only private packs have.
- `banks-private/<name>/checks.json`: the answer checks of that pack (never a topic file). A `checks.json` that is
  no JSON object skips its folder, like a broken data file.

See [Doc links and answer checks](answer-checks.md) for the format of both files.

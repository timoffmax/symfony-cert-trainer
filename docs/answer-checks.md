# Doc links and answer checks

This page is for maintainers. It explains two data sets that you make offline and commit as data:

- the doc link maps, which map the banks' links to older Symfony docs to Symfony 8.2 links;
- the answer checks, which show how sure a review is that a bank's marked answer is right.

The web app only reads these files. It never connects to a site and never calls an AI service. Only the dev
command `app:docs:check-links --online` connects, to symfony.com and www.php.net.

## Doc links on Symfony 8.2

The banks link to many versions of the Symfony docs (`sf-doc/x.rst` paths, `symfony.com/doc/current/...`,
`/doc/2.3/...`, `/doc/8.0/...`). The import gives a question an 8.2 link only through a checked map.

There are two maps:

- `banks/doc-links.json` (tracked): the links of the public packs and of their answer checks.
- `banks-private/doc-links.json` (git-ignored): the links that only the private packs have.

### The map format

Each map is one JSON object. The key is the link or doc path as the bank (or an answer check) gives it:

```json
{
    "https://symfony.com/doc/current/routing.html#debugging-routes": {
        "url": "https://symfony.com/doc/8.2/routing.html#debugging-routes",
        "status": "ok",
        "checked": "2026-12-08"
    }
}
```

| Status | What the check found | The link the pages show |
|---|---|---|
| `ok` | The 8.2 page and its anchor exist. | `url` |
| `redirected` | The page moved: the docs' own redirect (`_build/redirection_map`) names the 8.2 page. | `url` |
| `anchor-missing` | The page exists, but not the anchor. | `url` (the page without the anchor) |
| `page-missing` | No 8.2 page. | The bank's link |
| `unknown` | Not checked (php.net links in an offline run). | The bank's link |

`checked` is the date of the run that found this result. A run that finds the same result keeps the date.

### Check the links

Run the check after a bank adds or changes links:

```bash
git clone --branch 8.2 --depth 1 https://github.com/symfony/symfony-docs.git ../symfony-docs-8.2
php bin/console app:docs:check-links --docs-dir=../symfony-docs-8.2
php bin/console app:bank:import --if-changed
```

The command is registered in the dev and test environments only. It reads the packs without the maps, then writes
new maps. It drops each malformed entry of the earlier map (or the whole map when it is no JSON object) and names
it.

The offline check always runs:

- The page must exist as `<page>.rst` in the checkout.
- The anchor must be an explicit label (`.. _label:`) or a title id of that page or of a file that it includes.
- Like Sphinx, an id is the text in lower case, with each run of other characters as one dash and no dash at either
  end.
- A repeated title id gets `-1`, `-2` in document order, with each included file read in place. For example,
  `#retry-strategy-1` is the second `retry_strategy` title.
- An anchor in another form (`routing_debugging`) gets the id form (`routing-debugging`).
- After a docs redirect, the link's own anchor comes first, then the anchor of the redirect.

The online check (`--online`) runs only when you ask for it, never in the web app:

- It asks for each page one time with a GET, at most one request per second, as `cert-trainer-link-check/1.0`.
- It follows at most three redirects one by one, each only to symfony.com or www.php.net.
- It searches for `id="<anchor>"` in the HTML, or for the id form of the anchor.
- A 404 or 410 is `page-missing`. Any other failure keeps the offline result.
- php.net links get a status only online. An offline run keeps their last online result, else `unknown`.

### How the import uses the maps

- The import reads the maps and never connects.
- The input hash of the import includes the map, so `--if-changed` imports again after a map change.
- A malformed map stops the import. Run `app:docs:check-links` again to repair it.

### The last results

The maps of 2026-12-08 (symfony-docs 8.2 branch) hold these results:

- public links: 2,009 (1,445 ok, 102 redirected, 69 anchor-missing, 1 page-missing, 392 unknown);
- private links: 239 (201 ok, 15 redirected, 4 anchor-missing, 1 page-missing, 18 unknown).

## Answer checks ("AI-checked")

An answer check says how sure a review is that the bank's marked answer set is exactly right. You make the check
data offline, outside the app, and commit it as data. The app never calls an AI service.

The check files are in two places:

- public packs: `banks/checks/<pack>.json`, named after the pack folder (for example `banks/checks/sf8.json`);
- private packs: `banks-private/<name>/checks.json` (git-ignored; never commit it).

### The check format

Each file is one JSON object, keyed by the stable key of the question (see
[Question banks and credits](question-banks.md)):

```json
{
    "sf8:ROUT-CONFIG-01": {
        "content_hash": "<question.content_hash at the time of the check>",
        "trust": 92,
        "verdict": "correct",
        "suggested_keys": [],
        "explanation": "The attribute is `#[Route]` of the Attribute namespace.",
        "evidence": [
            {"kind": "symfony-docs", "url": "https://symfony.com/doc/8.2/routing.html#creating-routes-as-attributes", "label": "Routing: Creating Routes as Attributes"},
            {"kind": "symfony-source", "url": "https://github.com/symfony/symfony/blob/v8.2.0/src/Symfony/Component/Routing/Attribute/Route.php#L20-L30", "label": "Route attribute"}
        ],
        "checked": "2026-12-08"
    }
}
```

| Field | Rule |
|---|---|
| `content_hash` | The `question.content_hash` of the checked question (sha256 of its text and answers; the database has it after an import). |
| `trust` | A whole number from 0 to 100: how sure the check is that the marked answer set is exactly right. |
| `verdict` | `correct`, `wrong` or `unsure`. |
| `suggested_keys` | Optional. Answer keys of the right set, only with `wrong` and only when a clear right set exists. |
| `explanation` | 1 to 1,000 characters of plain text (1 to 3 sentences); `` `code` `` shows as inline code. |
| `evidence` | Up to 10 entries of `kind`, `url` and `label` (1 to 160 characters). |
| `checked` | The date of the check, `YYYY-MM-DD`. |

### Evidence links

Evidence URLs are https on symfony.com, www.php.net or github.com only, with no query. Each `kind` has its own rule:

- `symfony-docs` ("Symfony docs"): a `symfony.com/doc/8.2/` page that the doc link map holds with the status `ok`.
  Run `app:docs:check-links` after you add one.
- `php-docs` ("PHP manual"): a `www.php.net/manual/en/` page.
- `symfony-source` ("Symfony source"): a permalink into symfony/symfony at the tag `v8.2.0` with `#L12` or
  `#L12-L20`.
- `project-source` ("Project source"): a permalink into timoffmax/symfony-cert-trainer at a full commit sha with
  `#L12` or `#L12-L20`.

### Validate the checks

Run this command after a check file changes:

```bash
php bin/console app:checks:validate --source-dir=<symfony v8.2.0 checkout>
```

The command names these problems:

- each refused entry;
- each key that no question of the pack has;
- each suggested key that the question does not have;
- each source link whose file or lines the checkout does not have.

An outdated entry is counted, not refused. The command reads the packs as the import does. It names an entry of a
question that the import skips as a duplicate. A private folder that the import skips gets one problem with
the reason.

### How the import uses the checks

- The import attaches each check to its question (one `question_check` row).
- It skips a malformed entry and names it in its output (`refused the check of <key>: <reason>`). The summary
  line counts the checks.
- It does not attach a current check with a suggested key that is no answer of its question. The summary line
  counts it ("with an unknown suggested key").
- A public check file that is no JSON object stops the import.
- The input hash includes the check files, so `--if-changed` imports again after a change.

### What the pages show

The pages show a check under the explanation: the feedback, the attempt review and the question page. A timed exam
shows nothing of it before its review.

- The trust shows as text ("AI-checked: 92% sure the marked answer is right"), as a band name and as a bar
  (`role="meter"`). The bands are high from 80, medium from 50 and low below 50, each with its own colour.
- A `wrong` verdict shows a warning with the letters of the suggested answers, as this page shows them. When a
  suggested key is no answer of the page, the warning shows no letters and says so.
- An admin's fix can override the answers. When the question did not change after that fix, a note says that the
  check is about the bank's original answer.
- When the question changed after the check (another content hash), the check is outdated. The page shows only a
  short note, because the trust, the reason and the letters are about other answers and could mislead.

The [user guide](user-guide.md) explains the panel for a learner.

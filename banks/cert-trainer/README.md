# cert-trainer questions

Questions written for cert-trainer from the Symfony 8.0 documentation. A question about a later 8.x change names its
version in its text. They are GPL-3.0-or-later, like the project.
SensioLabs did not review them. The folder may be empty: the import accepts it.

## Files

Put one YAML file per exam topic in this folder (`*.yml` or `*.yaml`). The file name gives the track and the exam
topic. Use one of these names: `php`, `php-web-security`, `http`, `architecture`, `controllers`, `routing`, `twig`,
`forms`, `validation`, `dependency-injection`, `security`, `messenger`, `console`, `testing` (or `automated-tests`),
`miscellaneous` and `http-caching` (legacy: kept out of exam runs). The list is `SourceTopicMap::FILE_TOPICS` in
`src/Bank/SourceTopicMap.php`.

## Format

```yaml
categories:
  - name: "Routing — Configuration"      # the category that the pages show
    questions:
      - id: "CT-ROUT-01"                  # unique and stable: the stable key is "cert-trainer:<id>"
        type: "single"                    # optional; "true-false" keeps the answer order
        question: "Which attribute class defines a route in Symfony 8?"
        answers:
          - { value: "Symfony\\Component\\Routing\\Attribute\\Route", correct: true }
          - { value: "Symfony\\Component\\Routing\\Annotation\\Route", correct: false }
        explanation: >-
          Plain text. A blank line starts a new paragraph; `inline code` shows as code.
        documentation: "https://symfony.com/doc/8.0/routing.html"
        # out_of_scope: true              # optional: the import skips the question
```

Rules:

- Mark one or more answers `correct: true`. The import skips a question without a correct answer.
- Never change the `id` of a published question: a new id is a new question, and the old one is retired.
- The import skips a question whose text an earlier pack picked by track already holds (see docs/question-banks.md
  "Question banks and credits").
- Set the SOURCE `version` line to the date of the change when you edit a file.

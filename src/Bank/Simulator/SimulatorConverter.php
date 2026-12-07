<?php

declare(strict_types=1);

namespace App\Bank\Simulator;

use UnexpectedValueException;

/**
 * Converts one simulator PHP question file into the JSON that the import reads, checking the shape of each entry.
 */
final readonly class SimulatorConverter
{
    public const string KEY_SOURCE = 'source';

    public const string KEY_SOURCE_SHA256 = 'sourceSha256';

    public const string KEY_QUESTIONS = 'questions';

    public const string KEY_TEXT = 'text';

    public const string KEY_ANSWERS = 'answers';

    public const string KEY_CORRECT = 'correctAnswers';

    public const string KEY_DOC = 'linkAtDocumentation';

    public const string KEY_HELP = 'help';

    private const array REQUIRED_KEYS = [self::KEY_TEXT, self::KEY_ANSWERS, self::KEY_CORRECT];

    private const array OPTIONAL_KEYS = [self::KEY_DOC, self::KEY_HELP];

    private const string HASH_ALGORITHM = 'sha256';

    private const int JSON_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    private const string LINE_FEED = "\n";

    private const string LIST_SEPARATOR = ', ';

    /**
     * Takes the token allowlist parser.
     *
     * @param PhpArrayParser $parser
     */
    public function __construct(
        private PhpArrayParser $parser,
    ) {
    }

    /**
     * Returns the JSON document for the PHP file, with a trailing newline.
     *
     * @param string $phpPath
     *
     * @return string
     */
    public function convert(string $phpPath): string
    {
        $code = file_get_contents($phpPath);

        if (false === $code) {
            throw new UnexpectedValueException("Cannot read {$phpPath}.");
        }

        $entries = $this->parser->parse($code);
        $questions = $this->questions($entries, $phpPath);
        $document = [
            self::KEY_SOURCE => basename($phpPath),
            self::KEY_SOURCE_SHA256 => hash(self::HASH_ALGORITHM, $code),
            self::KEY_QUESTIONS => $questions,
        ];
        $json = json_encode($document, self::JSON_FLAGS);
        $lineFeed = self::LINE_FEED;

        return "{$json}{$lineFeed}";
    }

    /**
     * Checks that the file returns a list of question entries and returns them, the correct labels as a list.
     *
     * @param mixed $entries
     * @param string $phpPath
     *
     * @return list<array<mixed>>
     */
    private function questions(mixed $entries, string $phpPath): array
    {
        $result = [];
        $isList = (is_array($entries) && array_is_list($entries));

        if (false === $isList) {
            throw new UnexpectedValueException("{$phpPath} must return a list of questions.");
        }

        foreach ($entries as $index => $entry) {
            $place = "{$phpPath}, question {$index}";

            if (false === is_array($entry)) {
                throw new UnexpectedValueException("{$place}: an entry must be an array.");
            }

            $problem = $this->entryProblem($entry);

            if (null !== $problem) {
                throw new UnexpectedValueException("{$place}: {$problem}");
            }

            $entry[self::KEY_CORRECT] = $this->correctLabels($entry);
            $result[] = $entry;
        }

        return $result;
    }

    /**
     * Returns what is wrong with one entry, or null when its shape is right.
     *
     * @param array<mixed> $entry
     *
     * @return string|null
     */
    private function entryProblem(array $entry): ?string
    {
        $entryKeys = array_keys($entry);
        $missingKeys = array_diff(self::REQUIRED_KEYS, $entryKeys);
        $knownKeys = [...self::REQUIRED_KEYS, ...self::OPTIONAL_KEYS];
        $unknownKeys = array_diff($entryKeys, $knownKeys);
        $missingList = implode(self::LIST_SEPARATOR, $missingKeys);
        $unknownList = implode(self::LIST_SEPARATOR, $unknownKeys);

        return match (true) {
            ([] !== $missingKeys) => "it lacks {$missingList}.",
            ([] !== $unknownKeys) => "it has unknown keys {$unknownList}.",
            default => $this->valueProblem($entry),
        };
    }

    /**
     * Returns what is wrong with the values of an entry that has the right keys, or null.
     *
     * @param array<mixed> $entry
     *
     * @return string|null
     */
    private function valueProblem(array $entry): ?string
    {
        $answers = $entry[self::KEY_ANSWERS];
        $correctLabels = $this->correctLabels($entry);
        $isText = is_string($entry[self::KEY_TEXT]);
        $areAnswers = (is_array($answers) && ([] !== $answers) && $this->isStringMap($answers));
        $areCorrect = (null !== $correctLabels);
        $answerLabels = (true === $areAnswers) ? array_keys($answers) : [];
        $knownLabels = $correctLabels ?? [];
        $unknownLabels = array_diff($knownLabels, $answerLabels);
        $isDocUsable = $this->isOptionalString($entry, self::KEY_DOC);
        $isHelpUsable = $this->isOptionalString($entry, self::KEY_HELP);

        return match (true) {
            (false === $isText) => 'the text must be a string.',
            (false === $areAnswers) => 'the answers must map string labels to string texts.',
            (false === $areCorrect) => 'the correct answers must be an array of labels.',
            ([] !== $unknownLabels) => 'a correct answer names a label that does not exist.',
            (false === $isDocUsable) => 'the doc link must be a string.',
            (false === $isHelpUsable) => 'the help must be a string.',
            default => null,
        };
    }

    /**
     * Tells whether every key and every value of the array is a string.
     *
     * @param array<mixed> $values
     *
     * @return bool
     */
    private function isStringMap(array $values): bool
    {
        $result = true;

        foreach ($values as $key => $value) {
            $result = $result && is_string($key) && is_string($value);
        }

        return $result;
    }

    /**
     * Returns the correct labels as a list, or null when they are no array of strings; some files give sparse keys.
     *
     * @param array<mixed> $entry
     *
     * @return list<string>|null
     */
    private function correctLabels(array $entry): ?array
    {
        $result = null;
        $labels = $entry[self::KEY_CORRECT] ?? null;

        if (true === is_array($labels)) {
            $result = $this->stringValues($labels);
        }

        return $result;
    }

    /**
     * Returns the values of the array as a list, or null when one of them is no string.
     *
     * @param array<mixed> $values
     *
     * @return list<string>|null
     */
    private function stringValues(array $values): ?array
    {
        $strings = [];
        $areStrings = true;

        foreach ($values as $value) {
            $areStrings = $areStrings && is_string($value);

            if (true === is_string($value)) {
                $strings[] = $value;
            }
        }

        $result = (true === $areStrings) ? $strings : null;

        return $result;
    }

    /**
     * Tells whether the key is absent or holds a string.
     *
     * @param array<mixed> $entry
     * @param string $key
     *
     * @return bool
     */
    private function isOptionalString(array $entry, string $key): bool
    {
        $value = $entry[$key] ?? null;

        return ((null === $value) || is_string($value));
    }
}

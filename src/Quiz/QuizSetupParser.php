<?php

declare(strict_types=1);

namespace App\Quiz;

use App\Enum\AttemptMode;
use App\Enum\AttemptScope;
use App\Enum\AttemptSource;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * Checks the posted setup form: known source, scope, mode and categories, and a length of 1-200 or empty; each error
 * is keyed by its field, so the setup page shows it in the wizard step of that field. An empty length waits for a mode.
 */
final readonly class QuizSetupParser
{
    public const string FIELD_SOURCE = 'source';

    public const string FIELD_SCOPE = 'scope';

    public const string FIELD_MODE = 'mode';

    public const string FIELD_CATEGORIES = 'categories';

    public const string FIELD_LENGTH = 'length';

    /** The error key of a problem with the whole setup (no matching question, for example), not one field. */
    public const string FIELD_SETUP = 'setup';

    public const string ERROR_SOURCE = 'Choose a source.';

    public const string ERROR_SCOPE = 'Choose a simulator scope.';

    public const string ERROR_MODE = 'Choose training or exam.';

    public const string ERROR_CATEGORIES = 'Tick at least one certificationy category.';

    private const string ERROR_UNKNOWN_CATEGORY = 'A ticked category does not exist.';

    public const string ERROR_LENGTH = 'The length must be a whole number from 1 to 200, or empty for the default.';

    private const string DIGITS_PATTERN = '/^\d{1,3}$/';

    /**
     * Returns the checked setup, or every error by field with the submitted values; the timed exam ignores the rest.
     *
     * @param InputBag<string> $input
     * @param list<CategoryOption> $categories
     *
     * @return QuizSetupResult
     */
    public function parse(InputBag $input, array $categories): QuizSetupResult
    {
        $values = $this->values($input);
        $mode = AttemptMode::tryFrom($values[self::FIELD_MODE]);

        return match ($mode) {
            AttemptMode::TimedExam => $this->timedExamSetup($values),
            default => $this->parseChosenSetup($values, $categories),
        };
    }

    /**
     * Reads the submitted values as strings; a field sent as a list or missing reads as empty.
     *
     * @param InputBag<string> $input
     *
     * @return array{source: string, scope: string, mode: string, categories: list<string>, length: string}
     */
    private function values(InputBag $input): array
    {
        $categories = $input->all(self::FIELD_CATEGORIES);
        $categoryKeys = array_values(array_filter($categories, 'is_string'));
        $length = $input->getString(self::FIELD_LENGTH);

        return [
            self::FIELD_SOURCE => $input->getString(self::FIELD_SOURCE),
            self::FIELD_SCOPE => $input->getString(self::FIELD_SCOPE),
            self::FIELD_MODE => $input->getString(self::FIELD_MODE),
            self::FIELD_CATEGORIES => array_values(array_unique($categoryKeys)),
            self::FIELD_LENGTH => trim($length),
        ];
    }

    /**
     * Returns the fixed timed-exam setup with no error.
     *
     * @param array{source: string, scope: string, mode: string, categories: list<string>, length: string} $values
     *
     * @return QuizSetupResult
     */
    private function timedExamSetup(array $values): QuizSetupResult
    {
        $setup = QuizSetup::timedExam();

        return new QuizSetupResult($setup, [], $values);
    }

    /**
     * Checks the setup the owner chose on the form: training or exam with its source, scope, categories and length.
     *
     * @param array{source: string, scope: string, mode: string, categories: list<string>, length: string} $values
     * @param list<CategoryOption> $categories
     *
     * @return QuizSetupResult
     */
    private function parseChosenSetup(array $values, array $categories): QuizSetupResult
    {
        $errors = [];
        $source = AttemptSource::tryFrom($values[self::FIELD_SOURCE]);
        $mode = $this->mode($values[self::FIELD_MODE]);
        $scope = null;
        $categoryKeys = [];

        $errors = $this->withError($errors, self::FIELD_SOURCE, (null === $source), self::ERROR_SOURCE);
        $errors = $this->withError($errors, self::FIELD_MODE, (null === $mode), self::ERROR_MODE);

        if ((null !== $source) && $source->includesSimulator()) {
            $scope = AttemptScope::tryFrom($values[self::FIELD_SCOPE]);
            $errors = $this->withError($errors, self::FIELD_SCOPE, (null === $scope), self::ERROR_SCOPE);
        }

        if ((null !== $source) && $source->includesCertificationy()) {
            $categoryKeys = $values[self::FIELD_CATEGORIES];
            $isMissing = (([] === $categoryKeys) && $source->requiresCategories());
            $errors = $this->withError($errors, self::FIELD_CATEGORIES, $isMissing, self::ERROR_CATEGORIES);
            $hasUnknown = $this->hasUnknownCategory($categoryKeys, $categories);
            $errors = $this->withError($errors, self::FIELD_CATEGORIES, $hasUnknown, self::ERROR_UNKNOWN_CATEGORY);
        }

        $length = $this->length($values[self::FIELD_LENGTH], $mode, $scope);
        $isLengthTyped = ('' !== $values[self::FIELD_LENGTH]);
        $hasLengthError = ((null === $length) && ($isLengthTyped || (null !== $mode)));
        $errors = $this->withError($errors, self::FIELD_LENGTH, $hasLengthError, self::ERROR_LENGTH);
        $setup = null;
        $isComplete = (([] === $errors) && (null !== $source) && (null !== $mode) && (null !== $length));

        if (true === $isComplete) {
            $setup = new QuizSetup($source, $scope, $mode, $categoryKeys, $length);
        }

        return new QuizSetupResult($setup, $errors, $values);
    }

    /**
     * Returns the mode when the setup page offers it, else null.
     *
     * @param string $value
     *
     * @return AttemptMode|null
     */
    private function mode(string $value): ?AttemptMode
    {
        $result = null;
        $mode = AttemptMode::tryFrom($value);

        if (in_array($mode, QuizSetupOptions::MODES, strict: true)) {
            $result = $mode;
        }

        return $result;
    }

    /**
     * Adds the message to the field's errors when the condition holds.
     *
     * @param array<string, list<string>> $errors
     * @param string $field
     * @param bool $condition
     * @param string $message
     *
     * @return array<string, list<string>>
     */
    private function withError(array $errors, string $field, bool $condition, string $message): array
    {
        $result = $errors;

        if ($condition) {
            $result[$field][] = $message;
        }

        return $result;
    }

    /**
     * Tells whether any ticked key is not a live certificationy category.
     *
     * @param list<string> $categoryKeys
     * @param list<CategoryOption> $categories
     *
     * @return bool
     */
    private function hasUnknownCategory(array $categoryKeys, array $categories): bool
    {
        $knownKeys = array_map(static fn (CategoryOption $category): string => $category->key, $categories);
        $unknownKeys = array_diff($categoryKeys, $knownKeys);

        return ([] !== $unknownKeys);
    }

    /**
     * Returns the length, the default for an empty field, or null when it is out of range or not a number.
     *
     * @param string $value
     * @param AttemptMode|null $mode
     * @param AttemptScope|null $scope
     *
     * @return int|null
     */
    private function length(string $value, ?AttemptMode $mode, ?AttemptScope $scope): ?int
    {
        $result = null;
        $isNumber = (1 === preg_match(self::DIGITS_PATTERN, $value));
        $length = (int)$value;
        $isInRange = $isNumber && (QuizSetup::MIN_LENGTH <= $length) && (QuizSetup::MAX_LENGTH >= $length);

        if ($isInRange) {
            $result = $length;
        }

        if (('' === $value) && (null !== $mode)) {
            $result = QuizSetup::defaultLength($mode, $scope);
        }

        return $result;
    }
}

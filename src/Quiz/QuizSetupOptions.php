<?php

declare(strict_types=1);

namespace App\Quiz;

use App\Entity\Attempt;
use App\Enum\AttemptMode;
use App\Enum\AttemptScope;
use App\Enum\AttemptSource;
use App\Enum\Relevance;
use App\Enum\Track;
use App\Repository\QuestionRepository;

/**
 * Lists the choices of the setup page and its starting values.
 */
final readonly class QuizSetupOptions
{
    /** The modes of the setup form's radios; the timed exam has its own button, the drill starts elsewhere. */
    public const array MODES = [AttemptMode::Training, AttemptMode::Exam];

    /** The sources in the order of the setup page: all banks (the default) first, then a choice of one bank or two. */
    public const array SOURCES = [AttemptSource::All, AttemptSource::Simulator, AttemptSource::Certificationy, AttemptSource::Both];

    /** The wizard's first step (the mode). */
    public const int FIRST_STEP = 1;

    /** The wizard's step of the source and its certificationy categories. */
    public const int SOURCE_STEP = 2;

    /** The wizard's step of the simulator scope. */
    public const int SCOPE_STEP = 3;

    /** The wizard's last step: the length and the summary. */
    public const int SUMMARY_STEP = 4;

    /** The wizard step of each error field (QuizSetupParser::FIELD_*), as numbered in templates/quiz/new.html.twig. */
    public const array FIELD_STEPS = [
        QuizSetupParser::FIELD_MODE => self::FIRST_STEP,
        QuizSetupParser::FIELD_SOURCE => self::SOURCE_STEP,
        QuizSetupParser::FIELD_CATEGORIES => self::SOURCE_STEP,
        QuizSetupParser::FIELD_SCOPE => self::SCOPE_STEP,
        QuizSetupParser::FIELD_LENGTH => self::SUMMARY_STEP,
        QuizSetupParser::FIELD_SETUP => self::SUMMARY_STEP,
    ];

    /** An empty length field: the setup takes the default length of its mode and scope. */
    private const string DEFAULT_LENGTH_VALUE = '';

    /**
     * Takes the question repository.
     *
     * @param QuestionRepository $questionRepository
     */
    public function __construct(
        private QuestionRepository $questionRepository,
    ) {
    }

    /**
     * Returns the live certificationy categories, Symfony track first.
     *
     * @return list<CategoryOption>
     */
    public function categories(): array
    {
        $result = [];
        $rows = $this->questionRepository->findCertificationyCategories();

        foreach ($rows as $row) {
            $track = Track::from($row['track']);
            $relevance = Relevance::from($row['relevance']);
            $key = $this->categoryKey($track, $row['category']);
            $result[] = new CategoryOption($key, $track, $row['category'], $relevance, $row['total']);
        }

        return $result;
    }

    /**
     * Returns the form values of a fresh setup page: outdated categories unticked, the length left to its default.
     *
     * @param list<CategoryOption> $categories
     *
     * @return array{source: string, scope: string, mode: string, categories: list<string>, length: string}
     */
    public function defaults(array $categories): array
    {
        $tickedKeys = [];

        foreach ($categories as $category) {
            if ($category->isTickedByDefault()) {
                $tickedKeys[] = $category->key;
            }
        }

        $result = [
            QuizSetupParser::FIELD_SOURCE => AttemptSource::All->value,
            QuizSetupParser::FIELD_SCOPE => AttemptScope::Symfony->value,
            QuizSetupParser::FIELD_MODE => AttemptMode::Training->value,
            QuizSetupParser::FIELD_CATEGORIES => $tickedKeys,
            QuizSetupParser::FIELD_LENGTH => self::DEFAULT_LENGTH_VALUE,
        ];

        return $result;
    }

    /**
     * Returns the form values of the attempt's setup, or null when it is no setup of this page or needs a gone category.
     * The length is the picked count, so only a count above the default shows: a smaller pool may have cut the run short.
     *
     * @param Attempt $attempt
     * @param list<CategoryOption> $categories
     *
     * @return array{source: string, scope: string, mode: string, categories: list<string>, length: string}|null
     */
    public function valuesOf(Attempt $attempt, array $categories): ?array
    {
        $result = null;
        $values = $this->defaults($categories);
        $mode = $attempt->getMode();
        $source = $attempt->getSource();
        $scope = $attempt->getScope();
        $categoryKeys = $this->liveCategoryKeys($attempt, $categories);
        $length = $attempt->getLength();
        $defaultLength = QuizSetup::defaultLength($mode, $scope);
        $isOffered = in_array($mode, self::MODES, strict: true);
        $hasCategories = (([] !== $categoryKeys) || (false === $source->requiresCategories()));

        if ($source->includesCertificationy()) {
            $values[QuizSetupParser::FIELD_CATEGORIES] = $categoryKeys;
        }

        if (null !== $scope) {
            $values[QuizSetupParser::FIELD_SCOPE] = $scope->value;
        }

        if ($defaultLength < $length) {
            $values[QuizSetupParser::FIELD_LENGTH] = (string)$length;
        }

        if ($isOffered && $hasCategories) {
            $values[QuizSetupParser::FIELD_SOURCE] = $source->value;
            $values[QuizSetupParser::FIELD_MODE] = $mode->value;
            $result = $values;
        }

        return $result;
    }

    /**
     * Returns the wizard step the setup page opens at: the first step with an error, else the summary for the user's
     * last setup, else the first step.
     *
     * @param array<string, list<string>> $errors
     * @param bool $isLastSetup
     *
     * @return int
     */
    public function firstStep(array $errors, bool $isLastSetup): int
    {
        $result = self::FIRST_STEP;
        $steps = [];
        $fields = array_keys($errors);

        foreach ($fields as $field) {
            $steps[] = self::FIELD_STEPS[$field] ?? self::FIRST_STEP;
        }

        if ([] !== $steps) {
            $result = min($steps);
        }

        if (([] === $steps) && $isLastSetup) {
            $result = self::SUMMARY_STEP;
        }

        return $result;
    }

    /**
     * Returns the values of the modes whose own default length is the long one (QuizSetup::defaultLength).
     *
     * @return list<string>
     */
    public function longDefaultModes(): array
    {
        $result = [];

        foreach (self::MODES as $mode) {
            $length = QuizSetup::defaultLength($mode, null);

            if (QuizSetup::DEFAULT_LONG_LENGTH === $length) {
                $result[] = $mode->value;
            }
        }

        return $result;
    }

    /**
     * Returns the values of the scopes that make a training run take the long default length (QuizSetup::defaultLength).
     *
     * @return list<string>
     */
    public function longDefaultScopes(): array
    {
        $result = [];
        $scopes = AttemptScope::cases();

        foreach ($scopes as $scope) {
            $length = QuizSetup::defaultLength(AttemptMode::Training, $scope);

            if (QuizSetup::DEFAULT_LONG_LENGTH === $length) {
                $result[] = $scope->value;
            }
        }

        return $result;
    }

    /**
     * Returns the attempt's category keys that are still live categories.
     *
     * @param Attempt $attempt
     * @param list<CategoryOption> $categories
     *
     * @return list<string>
     */
    private function liveCategoryKeys(Attempt $attempt, array $categories): array
    {
        $liveKeys = array_map(static fn (CategoryOption $category): string => $category->key, $categories);
        $attemptKeys = $attempt->getCategoryKeys();

        return array_values(array_intersect($attemptKeys, $liveKeys));
    }

    /**
     * Returns the "<track>:<category>" key of a category.
     *
     * @param Track $track
     * @param string $category
     *
     * @return string
     */
    private function categoryKey(Track $track, string $category): string
    {
        $separator = QuestionRepository::CATEGORY_KEY_SEPARATOR;

        return "{$track->value}{$separator}{$category}";
    }
}

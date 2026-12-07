<?php

declare(strict_types=1);

namespace App\Quiz;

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
            QuizSetupParser::FIELD_SOURCE => AttemptSource::Simulator->value,
            QuizSetupParser::FIELD_SCOPE => AttemptScope::Symfony->value,
            QuizSetupParser::FIELD_MODE => AttemptMode::Training->value,
            QuizSetupParser::FIELD_CATEGORIES => $tickedKeys,
            QuizSetupParser::FIELD_LENGTH => self::DEFAULT_LENGTH_VALUE,
        ];

        return $result;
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

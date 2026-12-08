<?php

declare(strict_types=1);

namespace App\Bank;

use App\Enum\Track;

/**
 * Holds one question as a bank reader gives it, before keys, topics and links are added.
 */
final readonly class SourceQuestion
{
    /**
     * Takes the question values in source form; a bank id makes the key (else the text does), and a given assignment
     * replaces the category map.
     *
     * @param Track $track
     * @param string $category
     * @param string $text
     * @param list<SourceAnswer> $answers
     * @param bool $shuffleAnswers
     * @param string|null $docPath
     * @param string|null $help
     * @param string|null $sourceId
     * @param TopicAssignment|null $assignment
     * @param string|null $explanation
     */
    public function __construct(
        public Track $track,
        public string $category,
        public string $text,
        public array $answers,
        public bool $shuffleAnswers,
        public ?string $docPath,
        public ?string $help,
        public ?string $sourceId = null,
        public ?TopicAssignment $assignment = null,
        public ?string $explanation = null,
    ) {
    }
}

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
     * Takes the question values in source form.
     *
     * @param Track $track
     * @param string $category
     * @param string $text
     * @param list<SourceAnswer> $answers
     * @param bool $shuffleAnswers
     * @param string|null $docPath
     * @param string|null $help
     */
    public function __construct(
        public Track $track,
        public string $category,
        public string $text,
        public array $answers,
        public bool $shuffleAnswers,
        public ?string $docPath,
        public ?string $help,
    ) {
    }
}

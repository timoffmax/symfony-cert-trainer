<?php

declare(strict_types=1);

namespace App\Quiz;

use App\Enum\Bank;
use App\Enum\Track;

/**
 * Holds what the picker needs to know about one question of the pool.
 */
final readonly class PickCandidate
{
    /**
     * Takes the question's id and stable key, origin, normalised text and answer keys in source order.
     *
     * @param int $questionId
     * @param string $stableKey
     * @param Bank $bank
     * @param Track $track
     * @param string $textKey
     * @param list<string> $answerKeys
     * @param bool $shuffleAnswers
     */
    public function __construct(
        public int $questionId,
        public string $stableKey,
        public Bank $bank,
        public Track $track,
        public string $textKey,
        public array $answerKeys,
        public bool $shuffleAnswers,
    ) {
    }
}

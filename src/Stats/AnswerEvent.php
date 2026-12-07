<?php

declare(strict_types=1);

namespace App\Stats;

/**
 * Holds one scored, answered item of a closed attempt: its question, its verdict and when it was answered (UTC).
 */
final readonly class AnswerEvent
{
    /**
     * Takes the item's values.
     *
     * @param int $questionId
     * @param bool $isCorrect
     * @param string $answeredAt
     */
    public function __construct(
        public int $questionId,
        public bool $isCorrect,
        public string $answeredAt,
    ) {
    }
}

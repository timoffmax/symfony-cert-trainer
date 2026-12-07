<?php

declare(strict_types=1);

namespace App\Quiz;

/**
 * Holds one pick: the pool, the wanted length, the mixed-scope and unseen-first rules, and the seed.
 */
final readonly class PickRequest
{
    /**
     * Takes the pick input; the seed makes the pick repeatable.
     *
     * @param list<PickCandidate> $candidates
     * @param int $length
     * @param bool $isMixed
     * @param bool $prefersUnseen
     * @param list<int> $seenQuestionIds
     * @param int $seed
     */
    public function __construct(
        public array $candidates,
        public int $length,
        public bool $isMixed,
        public bool $prefersUnseen,
        public array $seenQuestionIds,
        public int $seed,
    ) {
    }
}

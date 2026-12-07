<?php

declare(strict_types=1);

namespace App\Quiz;

use App\Enum\Relevance;
use App\Enum\Track;

/**
 * Holds one certificationy category checkbox of the setup page.
 */
final readonly class CategoryOption
{
    /**
     * Takes the category's key, track, label, relevance and live question count.
     *
     * @param string $key
     * @param Track $track
     * @param string $label
     * @param Relevance $relevance
     * @param int $questionCount
     */
    public function __construct(
        public string $key,
        public Track $track,
        public string $label,
        public Relevance $relevance,
        public int $questionCount,
    ) {
    }

    /**
     * Tells whether the box starts ticked: every category but the outdated ones.
     *
     * @return bool
     */
    public function isTickedByDefault(): bool
    {
        return (Relevance::Outdated !== $this->relevance);
    }
}

<?php

declare(strict_types=1);

namespace App\Bank;

use App\Enum\Track;

/**
 * Holds the track and the topic assignment that a bank file or folder name maps to.
 */
final readonly class SourceTopic
{
    /**
     * Takes the mapped track and assignment.
     *
     * @param Track $track
     * @param TopicAssignment $assignment
     */
    public function __construct(
        public Track $track,
        public TopicAssignment $assignment,
    ) {
    }
}

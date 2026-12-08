<?php

declare(strict_types=1);

namespace App\Bank\Reader;

use App\Bank\SourceTopic;

/**
 * Holds what every question of one categories YAML file shares: the id prefix and the topic of the file name.
 */
final readonly class CategoriesYamlContext
{
    /**
     * Takes the shared values.
     *
     * @param string $idPrefix
     * @param SourceTopic $topic
     */
    public function __construct(
        public string $idPrefix,
        public SourceTopic $topic,
    ) {
    }
}

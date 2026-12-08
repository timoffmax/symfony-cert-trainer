<?php

declare(strict_types=1);

namespace App\DocLink;

/**
 * Holds the doc links the link check handles: those of the public packs, and those only the private packs have.
 */
final readonly class DocLinkSources
{
    /**
     * Takes both lists, each sorted and without repeats.
     *
     * @param list<string> $publicSources
     * @param list<string> $privateSources
     */
    public function __construct(
        public array $publicSources,
        public array $privateSources,
    ) {
    }
}

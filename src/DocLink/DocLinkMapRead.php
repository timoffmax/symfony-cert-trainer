<?php

declare(strict_types=1);

namespace App\DocLink;

/**
 * Holds a doc link map read leniently: the usable entries and a reason for each entry (or whole file) it dropped.
 */
final readonly class DocLinkMapRead
{
    /**
     * Takes the map of the usable entries and the reasons of the dropped ones.
     *
     * @param DocLinkMap $map
     * @param list<string> $dropped
     */
    public function __construct(
        public DocLinkMap $map,
        public array $dropped,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Bank;

use App\Enum\Pack;

/**
 * Holds what a pack's files say: the version from its SOURCE file, the input hash and the questions in file order.
 */
final readonly class PackContents
{
    /**
     * Takes the read pack.
     *
     * @param Pack $pack
     * @param string $version
     * @param string $filesHash
     * @param list<SourceQuestion> $questions
     */
    public function __construct(
        public Pack $pack,
        public string $version,
        public string $filesHash,
        public array $questions,
    ) {
    }
}

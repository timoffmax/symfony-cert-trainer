<?php

declare(strict_types=1);

namespace App\Bank;

use App\Enum\Pack;

/**
 * Holds what a pack's files say: the version from its SOURCE file, the input hash, the questions in file order, the
 * counts of the entries left out and the private folders skipped.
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
     * @param int $outOfScopeCount
     * @param int $invalidCount
     * @param int $duplicateCount questions left out because an earlier track-picked pack holds the same text
     * @param list<SkippedFolder> $skippedFolders private pack folders that could not be read
     */
    public function __construct(
        public Pack $pack,
        public string $version,
        public string $filesHash,
        public array $questions,
        public int $outOfScopeCount,
        public int $invalidCount,
        public int $duplicateCount,
        public array $skippedFolders = [],
    ) {
    }
}

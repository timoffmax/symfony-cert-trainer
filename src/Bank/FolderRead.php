<?php

declare(strict_types=1);

namespace App\Bank;

/**
 * Holds what one private pack folder gave: its questions, its version, its input files and, when unreadable, why.
 */
final readonly class FolderRead
{
    /**
     * Takes the folder's outcome.
     *
     * @param ReaderResult $read
     * @param string $version
     * @param list<string> $files
     * @param SkippedFolder|null $skipped
     */
    public function __construct(
        public ReaderResult $read,
        public string $version,
        public array $files,
        public ?SkippedFolder $skipped,
    ) {
    }
}

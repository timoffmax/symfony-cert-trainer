<?php

declare(strict_types=1);

namespace App\Check;

/**
 * Holds the file and the line range that a source permalink points at.
 */
final readonly class SourceLines
{
    /**
     * Takes the path inside the repository and the first and last line (one line: both the same).
     *
     * @param string $path
     * @param int $firstLine
     * @param int $lastLine
     */
    public function __construct(
        public string $path,
        public int $firstLine,
        public int $lastLine,
    ) {
    }
}

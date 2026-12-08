<?php

declare(strict_types=1);

namespace App\Check;

/**
 * Checks a source permalink against a local checkout of its repository: the file exists inside it and has the lines.
 */
final readonly class SourceLineChecker
{
    private const string PATH_SEPARATOR = '/';

    private const string LINE_FEED = "\n";

    /**
     * Returns what is wrong with the file and lines in the checkout, or null when both exist.
     *
     * @param SourceLines $lines
     * @param string $sourceDirectory
     *
     * @return string|null
     */
    public function problem(SourceLines $lines, string $sourceDirectory): ?string
    {
        $result = null;
        $realDirectory = realpath($sourceDirectory);
        $realFile = realpath("{$sourceDirectory}/{$lines->path}");
        $separator = self::PATH_SEPARATOR;
        $isInside = (false !== $realDirectory) && (false !== $realFile) && str_starts_with($realFile, "{$realDirectory}{$separator}");
        $text = ($isInside && is_file($realFile)) ? file_get_contents($realFile) : false;

        if (false === $text) {
            $result = "{$lines->path} is not in the source checkout";
        }

        if (false !== $text) {
            $lineCount = $this->lineCount($text);
            $isInRange = ($lineCount >= $lines->lastLine);
            $result = $isInRange ? null : "{$lines->path} has {$lineCount} lines, fewer than line {$lines->lastLine}";
        }

        return $result;
    }

    /**
     * Returns the number of lines of a text; a last line without a line feed counts too.
     *
     * @param string $text
     *
     * @return int
     */
    private function lineCount(string $text): int
    {
        $lineFeeds = substr_count($text, self::LINE_FEED);
        $hasOpenLine = ('' !== $text) && (false === str_ends_with($text, self::LINE_FEED));

        return $lineFeeds + (int)$hasOpenLine;
    }
}

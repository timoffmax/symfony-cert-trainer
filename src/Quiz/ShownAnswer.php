<?php

declare(strict_types=1);

namespace App\Quiz;

/**
 * Holds one answer as an item shows it: its letter in the shown order, its key and text, and its marks.
 */
final readonly class ShownAnswer
{
    /**
     * Takes the shown values; isCorrect is false whenever the page may not reveal the answers.
     *
     * @param string $letter
     * @param string $key
     * @param string $text
     * @param bool $isSelected
     * @param bool $isCorrect
     */
    public function __construct(
        public string $letter,
        public string $key,
        public string $text,
        public bool $isSelected,
        public bool $isCorrect,
    ) {
    }
}

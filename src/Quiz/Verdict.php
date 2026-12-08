<?php

declare(strict_types=1);

namespace App\Quiz;

/**
 * Names how an item ended: correct, wrong, unanswered, or not graded yet.
 */
enum Verdict: string
{
    case Correct = 'correct';
    case Wrong = 'wrong';
    case Unanswered = 'unanswered';
    case NotGraded = 'not_graded';

    /**
     * Returns the name the pages show.
     *
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Correct => 'Correct',
            self::Wrong => 'Wrong',
            self::Unanswered => 'Not answered',
            self::NotGraded => 'Not graded',
        };
    }

    /**
     * Returns the symbol the verdict banner shows before the name; the name carries its meaning for screen readers.
     *
     * @return string
     */
    public function symbol(): string
    {
        return match ($this) {
            self::Correct => '✓',
            self::Wrong => '✗',
            self::Unanswered => '–',
            self::NotGraded => '',
        };
    }
}

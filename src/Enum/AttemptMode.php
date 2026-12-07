<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Names how an attempt runs: training (feedback after each answer), exam, the timed exam or a weak-spot drill.
 */
enum AttemptMode: string
{
    case Training = 'training';
    case Exam = 'exam';
    case TimedExam = 'timed_exam';
    case Drill = 'drill';

    /**
     * Tells whether the run hides every verdict until it ends; exam runs also prefer unseen questions.
     *
     * @return bool
     */
    public function isExamRun(): bool
    {
        return match ($this) {
            self::Exam, self::TimedExam => true,
            self::Training, self::Drill => false,
        };
    }

    /**
     * Returns the name the pages show.
     *
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Training => 'Training',
            self::Exam => 'Exam',
            self::TimedExam => 'Timed exam',
            self::Drill => 'Drill',
        };
    }
}

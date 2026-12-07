<?php

declare(strict_types=1);

namespace App\Quiz;

/**
 * Holds the exam numbers: the timed exam's length, time and late-post grace, and the owner's (unofficial) pass line.
 */
final readonly class ExamRules
{
    /** Unofficial: Symfony does not publish the pass mark. */
    public const int PASS_MARK_PERCENT = 70;

    /** The length of the real exam. */
    public const int TIMED_EXAM_LENGTH = 75;

    public const int TIMED_EXAM_MINUTES = 90;

    /** A post this many seconds past the deadline still counts (network delay and the timer's own Finish post). */
    public const int LATE_POST_GRACE_SECONDS = 5;
}

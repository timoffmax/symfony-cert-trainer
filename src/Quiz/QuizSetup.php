<?php

declare(strict_types=1);

namespace App\Quiz;

use App\Enum\AttemptMode;
use App\Enum\AttemptScope;
use App\Enum\AttemptSource;

/**
 * Holds a checked quiz setup: source, simulator scope, mode, certificationy categories and length.
 */
final readonly class QuizSetup
{
    public const int MIN_LENGTH = 1;

    public const int MAX_LENGTH = 200;

    public const int DEFAULT_LENGTH = 10;

    /** The default for exam and mixed runs: the length of the real exam. */
    public const int DEFAULT_LONG_LENGTH = 75;

    /**
     * Takes the checked values; the scope is null without the simulator, the categories empty without certificationy.
     *
     * @param AttemptSource $source
     * @param AttemptScope|null $scope
     * @param AttemptMode $mode
     * @param list<string> $categoryKeys
     * @param int $length
     */
    public function __construct(
        public AttemptSource $source,
        public ?AttemptScope $scope,
        public AttemptMode $mode,
        public array $categoryKeys,
        public int $length,
    ) {
    }

    /**
     * Returns the length a setup gets when the owner leaves the field empty: 10, or 75 for exam and mixed runs.
     *
     * @param AttemptMode $mode
     * @param AttemptScope|null $scope
     *
     * @return int
     */
    public static function defaultLength(AttemptMode $mode, ?AttemptScope $scope): int
    {
        $isLong = ($mode->isExamRun() || (AttemptScope::Mixed === $scope));

        return match ($isLong) {
            true => self::DEFAULT_LONG_LENGTH,
            false => self::DEFAULT_LENGTH,
        };
    }

    /**
     * Returns the fixed setup of the timed exam: 75 mixed questions of every bank picked by track.
     *
     * @return self
     */
    public static function timedExam(): self
    {
        return new self(
            AttemptSource::All,
            AttemptScope::Mixed,
            AttemptMode::TimedExam,
            [],
            ExamRules::TIMED_EXAM_LENGTH,
        );
    }

    /**
     * Returns the setup of a weak-spot drill: training-style feedback over weak questions of any bank.
     *
     * @param int $length
     *
     * @return self
     */
    public static function drill(int $length): self
    {
        return new self(AttemptSource::All, null, AttemptMode::Drill, [], $length);
    }

    /**
     * Tells whether the mixed PHP share applies.
     *
     * @return bool
     */
    public function isMixed(): bool
    {
        return (AttemptScope::Mixed === $this->scope);
    }
}

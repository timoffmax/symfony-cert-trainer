<?php

declare(strict_types=1);

namespace App\Quiz;

/**
 * Holds the outcome of a setup form: the checked setup, or the errors and the values to show the form again with.
 */
final readonly class QuizSetupResult
{
    /**
     * Takes the setup (null on any error), the error messages and the submitted values.
     *
     * @param QuizSetup|null $setup
     * @param list<string> $errors
     * @param array{source: string, scope: string, mode: string, categories: list<string>, length: string} $values
     */
    public function __construct(
        public ?QuizSetup $setup,
        public array $errors,
        public array $values,
    ) {
    }
}

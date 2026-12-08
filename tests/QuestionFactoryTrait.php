<?php

declare(strict_types=1);

namespace App\Tests;

use App\Bank\ImportedQuestion;
use App\Entity\Question;
use App\Enum\Bank;
use App\Enum\ExamTopic;
use App\Enum\Relevance;
use App\Enum\Track;

/**
 * Builds Question entities for tests; answer keys are "<text key>-a", "<text key>-b"... in source order.
 */
trait QuestionFactoryTrait
{
    private const array LETTERS = ['a', 'b', 'c', 'd', 'e', 'f'];

    /**
     * @param list<bool> $correctFlags one entry per answer, true for a correct one
     */
    private function makeQuestion(
        string $textKey,
        array $correctFlags = [true, false, false, false],
        Bank $bank = Bank::Simulator,
        Track $track = Track::Symfony,
        string $category = 'Forms',
        Relevance $relevance = Relevance::Current,
        ?string $docUrl = null,
        ?string $text = null,
        bool $shuffleAnswers = true,
        ExamTopic $examTopic = ExamTopic::Forms,
        ?string $explanation = null,
    ): Question {
        $answers = [];

        foreach ($correctFlags as $index => $isCorrect) {
            $letter = self::LETTERS[$index];
            $answers[] = [
                'key' => "{$textKey}-{$letter}",
                'label' => strtoupper($letter),
                'text' => "Answer {$letter} of {$textKey}",
                'correct' => $isCorrect,
            ];
        }

        $imported = new ImportedQuestion(
            "{$bank->value}:{$track->value}:{$textKey}",
            $bank,
            $track,
            $category,
            $examTopic,
            $relevance,
            $text ?? "Question {$textKey}?",
            $answers,
            $shuffleAnswers,
            null,
            $docUrl,
            null,
            hash('sha256', $textKey),
            $explanation,
        );

        return new Question($imported);
    }
}

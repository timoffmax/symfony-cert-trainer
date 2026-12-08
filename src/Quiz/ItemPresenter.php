<?php

declare(strict_types=1);

namespace App\Quiz;

use App\Entity\AttemptItem;
use App\Entity\QuestionFix;

/**
 * Builds the item views; a view that hides the answers carries no correct key, verdict, help, explanation or fix.
 */
final readonly class ItemPresenter
{
    private const string LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /**
     * Takes the formatter of the bank explanations.
     *
     * @param ExplanationFormatter $explanationFormatter
     */
    public function __construct(
        private ExplanationFormatter $explanationFormatter = new ExplanationFormatter(),
    ) {
    }

    /**
     * Returns the view of one item; revealsAnswers is false on the question page of a running attempt.
     *
     * @param AttemptItem $item
     * @param QuestionFix|null $fix
     * @param bool $revealsAnswers
     *
     * @return ItemView
     */
    public function present(AttemptItem $item, ?QuestionFix $fix, bool $revealsAnswers): ItemView
    {
        $question = $item->getQuestion();
        $answers = $this->shownAnswers($item, $revealsAnswers);
        $verdict = Verdict::NotGraded;
        $wasScored = false;
        $docUrl = null;
        $help = null;
        $explanation = [];
        $isOriginalExplanation = false;
        $fixStatus = null;
        $fixNote = null;

        if ($revealsAnswers) {
            $verdict = $this->verdict($item);
            $wasScored = $item->wasScored();
            $fixDocUrl = $fix?->getDocUrl();
            $questionDocUrl = $question->getDocUrl();
            $docUrl = $this->safeUrl($fixDocUrl ?? $questionDocUrl);
            $help = $question->getHelp();
            $explanationText = $question->getExplanation();
            $explanation = $this->explanationFormatter->format($explanationText);
            $isOriginalExplanation = (true === $fix?->replacesBankAnswers());
            $fixStatus = $fix?->getStatus();
            $fixNote = $fix?->getNote();
        }

        $text = $question->getText();
        $topic = $question->getExamTopic();
        $topicLabel = $topic->label();
        $position = $item->getPosition();
        $isFlagged = $item->isFlagged();

        return new ItemView(
            $position,
            $text,
            $topicLabel,
            $answers,
            $isFlagged,
            $revealsAnswers,
            $verdict,
            $wasScored,
            $docUrl,
            $help,
            $fixStatus,
            $fixNote,
            $explanation,
            $isOriginalExplanation,
        );
    }

    /**
     * Lists the answers in the shown order, marked with the owner's choice and, when revealed, the graded keys.
     *
     * @param AttemptItem $item
     * @param bool $revealsAnswers
     *
     * @return list<ShownAnswer>
     */
    private function shownAnswers(AttemptItem $item, bool $revealsAnswers): array
    {
        $result = [];
        $question = $item->getQuestion();
        $answers = $question->getAnswers();
        $answersByKey = array_column($answers, null, 'key');
        $selectedKeys = $item->getSelectedKeys() ?? [];
        $correctKeys = $item->getCorrectKeysAtGrading() ?? [];
        $answerOrder = $item->getAnswerOrder();
        $isGraded = $revealsAnswers && $item->isGraded();

        foreach ($answerOrder as $index => $key) {
            $letter = substr(self::LETTERS, $index, 1);
            $text = $answersByKey[$key]['text'] ?? '';
            $isSelected = in_array($key, $selectedKeys, strict: true);
            $isCorrect = $revealsAnswers && in_array($key, $correctKeys, strict: true);
            $mark = $this->mark($isSelected, $isCorrect, $isGraded);
            $result[] = new ShownAnswer($letter, $key, $text, $isSelected, $mark);
        }

        return $result;
    }

    /**
     * Returns the answer's mark; with no grade shown, a picked answer is only the owner's choice.
     *
     * @param bool $isSelected
     * @param bool $isCorrect
     * @param bool $isGraded
     *
     * @return AnswerMark
     */
    private function mark(bool $isSelected, bool $isCorrect, bool $isGraded): AnswerMark
    {
        return match (true) {
            ($isSelected && $isCorrect) => AnswerMark::PickedCorrect,
            ($isSelected && $isGraded) => AnswerMark::PickedWrong,
            $isSelected => AnswerMark::Picked,
            $isCorrect => AnswerMark::Missed,
            default => AnswerMark::NotPicked,
        };
    }

    /**
     * Returns the item's verdict from its stored grade.
     *
     * @param AttemptItem $item
     *
     * @return Verdict
     */
    private function verdict(AttemptItem $item): Verdict
    {
        $isCorrect = $item->isCorrect();
        $isAnswered = $item->isAnswered();

        return match (true) {
            (true === $isCorrect) => Verdict::Correct,
            ((false === $isCorrect) && $isAnswered) => Verdict::Wrong,
            (false === $isAnswered) => Verdict::Unanswered,
            default => Verdict::NotGraded,
        };
    }

    /**
     * Returns the URL when it is a plain http(s) link, else null.
     *
     * @param string|null $url
     *
     * @return string|null
     */
    private function safeUrl(?string $url): ?string
    {
        $result = null;

        if ((null !== $url) && (1 === preg_match(QuestionFix::DOC_URL_PATTERN, $url))) {
            $result = $url;
        }

        return $result;
    }
}

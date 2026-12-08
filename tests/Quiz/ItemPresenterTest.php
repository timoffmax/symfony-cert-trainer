<?php

declare(strict_types=1);

namespace App\Tests\Quiz;

use App\Bank\ImportedQuestion;
use App\Check\CheckEntry;
use App\Entity\Attempt;
use App\Entity\AttemptItem;
use App\Entity\Question;
use App\Entity\QuestionCheck;
use App\Entity\QuestionFix;
use App\Entity\User;
use App\Enum\AttemptMode;
use App\Enum\AttemptSource;
use App\Enum\Bank;
use App\Enum\CheckVerdict;
use App\Enum\ExamTopic;
use App\Enum\FixStatus;
use App\Enum\Relevance;
use App\Enum\Track;
use App\Quiz\AnswerMark;
use App\Quiz\ItemGrader;
use App\Quiz\ItemPresenter;
use App\Quiz\Scorer;
use App\Quiz\ShownAnswer;
use App\Quiz\Verdict;
use App\Tests\QuestionFactoryTrait;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ItemPresenterTest extends TestCase
{
    use QuestionFactoryTrait;

    private const string QUESTION_DOC_URL = 'https://symfony.com/doc/current/forms.html';

    private const string FIX_DOC_URL = 'https://symfony.com/doc/current/form/data_transformers.html';

    private const string NOTE = 'The bank marks B wrongly.';

    private DateTimeImmutable $now;

    private ItemPresenter $presenter;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-12-07 12:00:00');
        $this->presenter = new ItemPresenter();
    }

    public function testHiddenAnswersShowTheChoiceButNoVerdictCorrectMarkNoteOrDocLink(): void
    {
        $question = $this->makeQuestion('q', [true, false, false, false], docUrl: self::QUESTION_DOC_URL, explanation: 'Because `x`.');
        $item = $this->gradedItem($question, ['q-b']);
        $fix = $this->fix($question, FixStatus::Disputed, []);

        $view = $this->presenter->present($item, $fix, null, revealsAnswers: false);

        self::assertSame([], $view->explanation);
        $revealed = $this->presenter->present($item, $fix, null, revealsAnswers: true);
        self::assertCount(1, $revealed->explanation);
        self::assertSame('x', $revealed->explanation[0][1]->text);

        self::assertSame(Verdict::NotGraded, $view->verdict);
        self::assertSame([false, false, false, false], $this->correctMarks($view->answers));
        self::assertSame([false, true, false, false], $this->selectedMarks($view->answers));
        self::assertSame([AnswerMark::NotPicked, AnswerMark::Picked, AnswerMark::NotPicked, AnswerMark::NotPicked], $this->marks($view->answers));
        self::assertNull($view->docUrl);
        self::assertNull($view->fixStatus);
        self::assertNull($view->fixNote);
    }

    public function testTheCheckShowsOnlyWithTheAnswersAndNamesTheSuggestedAnswersByTheirShownLetters(): void
    {
        $question = $this->makeQuestion('q', [true, false, false, false]);
        $item = $this->gradedItem($question, ['q-a']);
        $entry = new CheckEntry($question->getStableKey(), $question->getContentHash(), 9, CheckVerdict::Wrong, ['q-c'], 'No.', [], '2026-12-08');
        $check = new QuestionCheck($question, $entry);
        $override = $this->fix($question, FixStatus::Overridden, ['q-c']);

        $hidden = $this->presenter->present($item, null, $check, revealsAnswers: false);
        $revealed = $this->presenter->present($item, $override, $check, revealsAnswers: true);

        self::assertNull($hidden->check);
        self::assertNotNull($revealed->check);
        $letterOfC = array_values(array_filter($revealed->answers, static fn (ShownAnswer $answer): bool => 'q-c' === $answer->key))[0]->letter;
        self::assertSame([$letterOfC], $revealed->check->suggestedLetters);
        self::assertTrue($revealed->check->isAboutBankAnswers);
    }

    public function testRevealedWrongItemMarksTheKeysItWasGradedAgainst(): void
    {
        $question = $this->makeQuestion('q', [true, false, true, false]);
        $item = $this->gradedItem($question, ['q-a']);

        $view = $this->presenter->present($item, null, null, revealsAnswers: true);

        self::assertSame(Verdict::Wrong, $view->verdict);
        self::assertTrue($view->wasScored);
        self::assertSame([true, false, true, false], $this->correctMarks($view->answers));
        self::assertSame([AnswerMark::PickedCorrect, AnswerMark::NotPicked, AnswerMark::Missed, AnswerMark::NotPicked], $this->marks($view->answers));
    }

    public function testRevealedPickOfAWrongAnswerIsMarkedWrong(): void
    {
        $question = $this->makeQuestion('q', [true, false, false, false]);
        $item = $this->gradedItem($question, ['q-b']);

        $view = $this->presenter->present($item, null, null, revealsAnswers: true);

        self::assertSame([AnswerMark::Missed, AnswerMark::PickedWrong, AnswerMark::NotPicked, AnswerMark::NotPicked], $this->marks($view->answers));
    }

    public function testLettersFollowTheShownAnswerOrder(): void
    {
        $question = $this->makeQuestion('q', [true, false, false]);
        $item = new AttemptItem($this->trainingAttempt(), 1, $question, ['q-c', 'q-a', 'q-b']);

        $view = $this->presenter->present($item, null, null, revealsAnswers: true);

        $lettersAndKeys = array_map(static fn (ShownAnswer $answer): string => "{$answer->letter}:{$answer->key}", $view->answers);
        self::assertSame(['A:q-c', 'B:q-a', 'C:q-b'], $lettersAndKeys);
        self::assertSame('Answer c of q', $view->answers[0]->text);
    }

    public function testRevealedItemShowsTheFixStatusNoteAndTheFixDocLinkOverTheQuestionDocLink(): void
    {
        $question = $this->makeQuestion('q', [true, false, false, false], docUrl: self::QUESTION_DOC_URL);
        $fix = $this->fix($question, FixStatus::Overridden, ['q-b'], self::FIX_DOC_URL);
        $item = $this->gradedItem($question, ['q-b'], $fix);

        $view = $this->presenter->present($item, $fix, null, revealsAnswers: true);

        self::assertSame(Verdict::Correct, $view->verdict);
        self::assertSame(FixStatus::Overridden, $view->fixStatus);
        self::assertSame(self::NOTE, $view->fixNote);
        self::assertSame(self::FIX_DOC_URL, $view->docUrl);
        self::assertSame([false, true, false, false], $this->correctMarks($view->answers));
    }

    public function testExplanationIsMarkedAsTheBanksOriginalOnlyUnderAnOverride(): void
    {
        $question = $this->makeQuestion('q', [true, false, false, false], explanation: 'Because A.');
        $override = $this->fix($question, FixStatus::Overridden, ['q-b']);
        $disputed = $this->fix($question, FixStatus::Disputed, []);
        $item = $this->gradedItem($question, ['q-b'], $override);

        $overridden = $this->presenter->present($item, $override, null, revealsAnswers: true);
        $disputedView = $this->presenter->present($item, $disputed, null, revealsAnswers: true);
        $withoutFix = $this->presenter->present($item, null, null, revealsAnswers: true);

        self::assertTrue($overridden->isOriginalExplanation);
        self::assertCount(1, $overridden->explanation);
        self::assertFalse($disputedView->isOriginalExplanation);
        self::assertFalse($withoutFix->isOriginalExplanation);
    }

    public function testExplanationOfAStaleOverrideIsNotMarkedAsTheBanksOriginal(): void
    {
        $question = $this->makeQuestion('q', [true, false, false, false], explanation: 'Because A.');
        $override = $this->fix($question, FixStatus::Overridden, ['q-b']);
        $item = $this->gradedItem($question, ['q-a'], $override);
        $question->applyImport(new ImportedQuestion('simulator:symfony:q', Bank::Simulator, Track::Symfony, 'Forms', ExamTopic::Forms, Relevance::Current, 'Question q?', $question->getAnswers(), shuffleAnswers: true, docPath: null, docUrl: null, help: null, contentHash: hash('sha256', 'edited'), explanation: 'Because A.'));
        self::assertTrue($override->isStale());

        $view = $this->presenter->present($item, $override, null, revealsAnswers: true);

        self::assertFalse($view->isOriginalExplanation);
        self::assertCount(1, $view->explanation);
    }

    public function testDocLinkThatIsNotHttpIsLeftOut(): void
    {
        $question = $this->makeQuestion('q', docUrl: 'javascript:alert(1)');
        $item = $this->gradedItem($question, ['q-a']);

        $view = $this->presenter->present($item, null, null, revealsAnswers: true);

        self::assertNull($view->docUrl);
    }

    public function testDisputedItemIsShownAsNotScored(): void
    {
        $question = $this->makeQuestion('q');
        $fix = $this->fix($question, FixStatus::Disputed, []);
        $item = $this->gradedItem($question, ['q-a'], $fix);

        $view = $this->presenter->present($item, $fix, null, revealsAnswers: true);

        self::assertFalse($view->wasScored);
        self::assertSame(FixStatus::Disputed, $view->fixStatus);
    }

    public function testUnansweredExamItemIsUnanswered(): void
    {
        $question = $this->makeQuestion('q');
        $item = new AttemptItem($this->trainingAttempt(), 1, $question, ['q-a', 'q-b', 'q-c', 'q-d']);
        new ItemGrader(new Scorer())->grade($item, null, countsUnanswered: true);

        $view = $this->presenter->present($item, null, null, revealsAnswers: true);

        self::assertSame(Verdict::Unanswered, $view->verdict);
        self::assertSame([false, false, false, false], $this->selectedMarks($view->answers));
    }

    public function testAnsweredItemWithoutAGradeIsNotGraded(): void
    {
        $question = $this->makeQuestion('q');
        $item = new AttemptItem($this->trainingAttempt(), 1, $question, ['q-a', 'q-b', 'q-c', 'q-d']);
        $item->answer(['q-a'], $this->now);

        $view = $this->presenter->present($item, null, null, revealsAnswers: true);

        self::assertSame(Verdict::NotGraded, $view->verdict);
        self::assertSame([false, false, false, false], $this->correctMarks($view->answers));
        self::assertSame([AnswerMark::Picked, AnswerMark::NotPicked, AnswerMark::NotPicked, AnswerMark::NotPicked], $this->marks($view->answers));
    }

    /**
     * @param list<string> $selectedKeys
     */
    private function gradedItem(Question $question, array $selectedKeys, ?QuestionFix $fix = null): AttemptItem
    {
        $answerKeys = array_column($question->getAnswers(), 'key');
        $item = new AttemptItem($this->trainingAttempt(), 1, $question, $answerKeys);
        $item->answer($selectedKeys, $this->now);
        new ItemGrader(new Scorer())->grade($item, $fix, countsUnanswered: false);

        return $item;
    }

    private function trainingAttempt(): Attempt
    {
        return new Attempt(new User('tester', 'hash', mustChangePassword: false, createdAt: $this->now), AttemptMode::Training, AttemptSource::Simulator, null, [], [1], 1, $this->now, null);
    }

    /**
     * @param list<string> $correctKeys
     */
    private function fix(Question $question, FixStatus $status, array $correctKeys, ?string $docUrl = null): QuestionFix
    {
        return new QuestionFix($question, $status, $correctKeys, self::NOTE, $docUrl, $this->now);
    }

    /**
     * @param list<ShownAnswer> $answers
     *
     * @return list<bool>
     */
    private function correctMarks(array $answers): array
    {
        return array_map(static fn (ShownAnswer $answer): bool => in_array($answer->mark, [AnswerMark::PickedCorrect, AnswerMark::Missed], strict: true), $answers);
    }

    /**
     * @param list<ShownAnswer> $answers
     *
     * @return list<AnswerMark>
     */
    private function marks(array $answers): array
    {
        return array_map(static fn (ShownAnswer $answer): AnswerMark => $answer->mark, $answers);
    }

    /**
     * @param list<ShownAnswer> $answers
     *
     * @return list<bool>
     */
    private function selectedMarks(array $answers): array
    {
        return array_map(static fn (ShownAnswer $answer): bool => $answer->isSelected, $answers);
    }
}

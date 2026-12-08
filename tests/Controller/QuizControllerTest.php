<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Attempt;
use App\Entity\AttemptItem;
use App\Entity\Question;
use App\Entity\QuestionFix;
use App\Enum\AttemptMode;
use App\Enum\AttemptSource;
use App\Enum\Bank;
use App\Enum\FixStatus;
use App\Enum\Relevance;
use App\Enum\Track;
use App\Tests\MigratedDatabaseTrait;
use App\Tests\QuestionFactoryTrait;
use App\Tests\QuizBrowserTrait;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

final class QuizControllerTest extends WebTestCase
{
    use MigratedDatabaseTrait;
    use QuestionFactoryTrait;
    use QuizBrowserTrait;

    private const string DOC_URL = 'https://symfony.com/doc/8.0/forms.html';

    private const string SHARED_TEXT = 'Which class builds a form?';

    private const string EXPLANATION = "Use `<b>FormBuilder</b>` here.\n\nThe <i>old</i> way is gone.";

    /** The marks test needs a question with this many correct and this many wrong answers. */
    private const int MARKS_TEST_KEYS = 2;

    private const array TRAINING_SYMFONY = ['source' => 'simulator', 'scope' => 'symfony', 'mode' => 'training'];

    private const array EXAM_SYMFONY = ['source' => 'simulator', 'scope' => 'symfony', 'mode' => 'exam'];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->connection = $this->resetDatabase($this->client->getKernel());
        $this->seedQuestions();
        $this->logIn();
    }

    public function testSetupPageOffersTheChoicesSelectsAllBanksAndLeavesOutdatedCategoriesUnticked(): void
    {
        $crawler = $this->client->request('GET', '/quiz/new');

        self::assertResponseIsSuccessful();
        self::assertCount(4, $crawler->filter('input[type="radio"][name="source"]'));
        self::assertCount(1, $crawler->filter('input[name="source"][value="all"][checked]'));
        self::assertCount(3, $crawler->filter('input[type="radio"][name="scope"]'));
        self::assertCount(2, $crawler->filter('input[type="radio"][name="mode"]'));
        self::assertCount(1, $crawler->filter('input[name="categories[]"][value="symfony:Forms"][checked]'));
        self::assertCount(1, $crawler->filter('input[name="categories[]"][value="symfony:Bundles"]'));
        self::assertCount(0, $crawler->filter('input[name="categories[]"][value="symfony:Bundles"][checked]'));
        self::assertSame('', $crawler->filter('input[name="length"]')->attr('value'));
    }

    public function testQuestionShowsCheckboxesWithNoAnswerCountAndNoVerdict(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);

        $crawler = $this->client->request('GET', '/quiz/q/1');

        self::assertResponseIsSuccessful();
        self::assertCount(4, $crawler->filter('form.question-form input[type="checkbox"][name="answers[]"]'));
        self::assertCount(0, $crawler->filter('input[type="radio"]'));
        $html = (string)$this->client->getResponse()->getContent();
        self::assertStringNotContainsString('correct', strtolower($crawler->filter('form.question-form')->text()));
        self::assertStringNotContainsString('is-correct', $html);
        self::assertDoesNotMatchRegularExpression('/\b(choose|select|pick) (\d|one|two|three)\b/i', $html);
    }

    public function testTrainingShowsFeedbackWithTheDocLinkAfterACorrectAnswer(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);

        $this->answer(1, $this->correctKeys(1));

        self::assertResponseRedirects('/quiz/q/1/feedback');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.verdict', 'Correct');
        self::assertSame(self::DOC_URL, $crawler->filter('.doc-link a')->attr('href'));
        self::assertCount(count($this->correctKeys(1)), $crawler->filter('.mark-picked-correct'));
        self::assertCount(0, $crawler->filter('.mark-picked-wrong, .mark-missed'));
        self::assertSame('✓', $crawler->filter('.verdict-banner .verdict-symbol[aria-hidden="true"]')->text());
        self::assertSame('Your answer, correct', $crawler->filter('.mark-picked-correct .mark-label')->first()->text());
        self::assertSame(1, $this->itemRow(1)['is_correct']);
        self::assertSame(1, $this->itemRow(1)['was_scored']);
    }

    public function testTrainingFeedbackMarksTheWrongPickTheMissedAnswerAndTheRightPick(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);
        $position = $this->firstPositionWithTwoCorrectAnswers(3);

        for ($earlier = 1; $earlier < $position; ++$earlier) {
            $this->answer($earlier, $this->correctKeys($earlier));
        }

        [$picked, $missed] = $this->correctKeys($position);
        [$wrong, $neutral] = $this->wrongKeys($position);

        $this->answer($position, [$picked, $wrong]);

        $crawler = $this->client->followRedirect();
        self::assertSame('Wrong', $crawler->filter('.verdict-banner .verdict')->text());
        self::assertSame('✗', $crawler->filter('.verdict-banner .verdict-symbol[aria-hidden="true"]')->text());
        self::assertCount(1, $crawler->filter('article.verdict-wrong'));
        $expected = [
            $this->answerText($picked) => 'picked-correct: Your answer, correct',
            $this->answerText($missed) => 'missed: Correct answer, you missed it',
            $this->answerText($wrong) => 'picked-wrong: Your answer, wrong',
            $this->answerText($neutral) => 'not-picked: ',
        ];
        $marks = $this->answerMarks($crawler);
        ksort($expected);
        ksort($marks);
        self::assertSame($expected, $marks);
        self::assertSame('✗', $crawler->filter('.mark-picked-wrong .mark-symbol[aria-hidden="true"]')->text());
        self::assertSame('✓', $crawler->filter('.mark-missed .mark-symbol[aria-hidden="true"]')->text());
        self::assertSame('', $crawler->filter('.mark-not-picked .mark-symbol')->text());
    }

    public function testFeedbackShowsTheExplanationAsEscapedParagraphsWithCode(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '1']);
        $this->answer(1, $this->wrongKeys(1));

        $crawler = $this->client->followRedirect();

        self::assertCount(2, $crawler->filter('.explanation p'));
        self::assertSame('<b>FormBuilder</b>', $crawler->filter('.explanation code')->text());
        $html = (string)$this->client->getResponse()->getContent();
        self::assertStringContainsString('<code>&lt;b&gt;FormBuilder&lt;/b&gt;</code>', $html);
        self::assertStringContainsString('The &lt;i&gt;old&lt;/i&gt; way is gone.', $html);
        self::assertStringNotContainsString('<i>old</i>', $html);
    }

    public function testFeedbackLabelsTheBanksOriginalExplanationUnderAnOverride(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '1']);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $questionId = $this->fetchInt($this->connection, 'SELECT question_id FROM attempt_item WHERE position = 1');
        $question = $entityManager->find(Question::class, $questionId);
        self::assertInstanceOf(Question::class, $question);
        $entityManager->persist(new QuestionFix($question, FixStatus::Overridden, $this->wrongKeys(1), null, null, new DateTimeImmutable()));
        $entityManager->flush();
        $this->answer(1, $this->wrongKeys(1));

        $crawler = $this->client->followRedirect();

        self::assertSame("The bank's original explanation", $crawler->filter('.explanation-title')->text());
        self::assertSelectorTextContains('.explanation-original', 'may not match your correction');
        self::assertCount(2, $crawler->filter('.explanation > p:not(.explanation-original)'));
    }

    public function testFeedbackShowsThePlainExplanationUnderAStaleOverride(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '1']);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $questionId = $this->fetchInt($this->connection, 'SELECT question_id FROM attempt_item WHERE position = 1');
        $question = $entityManager->find(Question::class, $questionId);
        self::assertInstanceOf(Question::class, $question);
        $entityManager->persist(new QuestionFix($question, FixStatus::Overridden, $this->wrongKeys(1), null, null, new DateTimeImmutable()));
        $entityManager->flush();
        $this->connection->executeStatement("UPDATE question_fix SET based_on_hash = 'old' WHERE question_id = ?", [$questionId]);
        $this->answer(1, $this->wrongKeys(1));

        $crawler = $this->client->followRedirect();

        self::assertSame('Explanation', $crawler->filter('.explanation-title')->text());
        self::assertSelectorNotExists('.explanation-original');
    }

    public function testQuestionPageHidesTheExplanationUntilTheAnswer(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '1']);

        $crawler = $this->client->request('GET', '/quiz/q/1');

        self::assertCount(0, $crawler->filter('.explanation'));
    }

    public function testAllBanksTakeEveryBankByScopeAndTheTickedCategories(): void
    {
        $symfony = $this->startQuiz(['source' => 'all', 'scope' => 'symfony', 'mode' => 'training', 'categories' => ['symfony:Forms'], 'length' => '200']);
        $banks = $this->connection->fetchFirstColumn('SELECT q.bank FROM attempt_item i JOIN question q ON q.id = i.question_id WHERE i.attempt_id = ?', [$symfony]);

        self::assertCount(14 + 3 + 2, $banks);
        self::assertCount(2, array_keys($banks, Bank::Sf8->value, strict: true));
        self::assertCount(0, array_keys($banks, Bank::Private->value, strict: true));

        $php = $this->startQuiz(['source' => 'all', 'scope' => 'php', 'mode' => 'training', 'categories' => ['symfony:Forms'], 'length' => '200']);
        $phpBanks = $this->connection->fetchFirstColumn('SELECT q.bank FROM attempt_item i JOIN question q ON q.id = i.question_id WHERE i.attempt_id = ?', [$php]);

        self::assertCount(3 + 1 + 4, $phpBanks);
        self::assertCount(1, array_keys($phpBanks, Bank::Private->value, strict: true));
    }

    public function testTrainingAnswerCannotBeChangedOnceGiven(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);
        $this->answer(1, $this->wrongKeys(1));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.verdict', 'Wrong');

        $this->answer(1, $this->correctKeys(1), tokenPosition: 2);

        self::assertResponseRedirects('/quiz/q/1/feedback');
        self::assertSame(0, $this->itemRow(1)['is_correct']);
        $this->client->request('GET', '/quiz/q/1');
        self::assertResponseRedirects('/quiz/q/1/feedback');
    }

    public function testTrainingRefusesAnEmptyAnswer(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);

        $this->answer(1, []);

        self::assertResponseRedirects('/quiz/q/1');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Tick at least one answer.');
        self::assertNull($this->itemRow(1)['selected_keys']);
    }

    public function testAnswerKeyOfAnotherQuestionIsRefused(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);

        $this->answer(1, $this->correctKeys(2));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertNull($this->itemRow(1)['selected_keys']);
    }

    public function testTrainingFinishCountsOnlyTheAnsweredItemsAndOpensTheReview(): void
    {
        $attemptId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);
        $this->answer(1, $this->correctKeys(1));
        $crawler = $this->client->followRedirect();

        $this->client->submit($crawler->filter('.quiz-controls form')->first()->form());

        self::assertResponseRedirects("/attempts/{$attemptId}");
        $attempt = $this->attemptRow($attemptId);
        self::assertSame('finished', $attempt['status']);
        self::assertSame(1, $attempt['scored_count']);
        self::assertSame(1, $attempt['correct_count']);
        $review = $this->client->followRedirect();
        self::assertCount(3, $review->filter('.item-review'));
        self::assertSame(0, $this->countActive());
        $this->client->request('GET', '/quiz/q/1');
        self::assertResponseRedirects('/quiz/new');
    }

    public function testExamHidesVerdictsKeepsFlagsAndCountsUnansweredAsWrong(): void
    {
        $attemptId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '3']);

        $this->client->request('GET', '/quiz/q/1/feedback');
        self::assertResponseRedirects('/quiz/q/1');

        $this->answer(1, $this->correctKeys(1), ['go' => 'next', 'flagged' => '1']);
        self::assertResponseRedirects('/quiz/q/2');
        $page = $this->client->followRedirect();
        self::assertCount(0, $page->filter('.verdict'));
        self::assertCount(0, $page->filter('.verdict-banner, .answer-mark, .mark-label, .mark-symbol'));
        self::assertCount(1, $page->filter('.position-grid a.is-flagged'));
        self::assertSame('1⚑, answered, flagged', $page->filter('.position-grid a')->eq(0)->text());
        self::assertSame('2', $page->filter('.position-grid a[aria-current="page"]')->text());

        $this->answer(2, $this->wrongKeys(2), ['go' => 'previous']);
        self::assertResponseRedirects('/quiz/q/1');
        $back = $this->client->followRedirect();
        self::assertCount(count($this->correctKeys(1)), $back->filter('input[name="answers[]"][checked]'));
        self::assertCount(1, $back->filter('input[name="flagged"][checked]'));

        $this->answer(3, [], ['go' => 'finish']);

        self::assertResponseRedirects("/attempts/{$attemptId}");
        $attempt = $this->attemptRow($attemptId);
        self::assertSame('finished', $attempt['status']);
        self::assertSame(3, $attempt['scored_count']);
        self::assertSame(1, $attempt['correct_count']);
        $review = $this->client->followRedirect();
        self::assertSelectorTextContains('.pass-line', 'Pass line 70% (unofficial)');
        self::assertSame(['Correct', 'Wrong', 'Not answered'], $review->filter('.verdict')->each(static fn (Crawler $node): string => $node->text()));
        self::assertCount(count($this->correctKeys(3)), $review->filter('article.verdict-unanswered .mark-missed'));
        self::assertCount(1, $review->filter('.flag-mark'));
    }

    public function testExamClearsAnAnswerWhenNoBoxIsTicked(): void
    {
        $this->startQuiz(self::EXAM_SYMFONY + ['length' => '3']);
        $this->answer(1, $this->correctKeys(1), ['go' => 'stay']);
        self::assertNotNull($this->itemRow(1)['selected_keys']);

        $this->answer(1, [], ['go' => 'stay']);

        self::assertResponseRedirects('/quiz/q/1');
        self::assertNull($this->itemRow(1)['selected_keys']);
    }

    public function testExamLeavesLegacyQuestionsOutAndTrainingKeepsThem(): void
    {
        $examId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '200']);
        $trainingId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '200']);

        self::assertSame(12, $this->attemptRow($examId)['length']);
        self::assertSame(14, $this->attemptRow($trainingId)['length']);
        self::assertSame('abandoned', $this->attemptRow($examId)['status']);
    }

    public function testExamPrefersQuestionsNoAttemptHasAnswered(): void
    {
        $firstId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '12']);

        for ($position = 1; $position <= 10; ++$position) {
            $this->answer($position, $this->wrongKeys($position), ['go' => 'next']);
        }

        $unanswered = $this->connection->fetchFirstColumn('SELECT question_id FROM attempt_item WHERE attempt_id = ? AND answered_at IS NULL ORDER BY question_id', [$firstId]);
        $secondId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '2']);
        $picked = $this->connection->fetchFirstColumn('SELECT question_id FROM attempt_item WHERE attempt_id = ? ORDER BY question_id', [$secondId]);

        self::assertSame('abandoned', $this->attemptRow($firstId)['status']);
        self::assertCount(2, $unanswered);
        self::assertSame($unanswered, $picked);
    }

    public function testAttemptListHidesTheScoreOfAnOpenExam(): void
    {
        $examId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '3']);
        $this->answer(1, $this->correctKeys(1), ['go' => 'next']);
        self::assertSame(1, $this->attemptRow($examId)['correct_count']);

        $crawler = $this->client->request('GET', '/attempts');

        self::assertResponseIsSuccessful();
        self::assertSame('–', $crawler->filter('tr.attempt-row .attempt-score')->text());
    }

    public function testFormsOfAReplacedAttemptChangeNothing(): void
    {
        $oldId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '3']);
        $oldPage = $this->client->request('GET', '/quiz/q/1');
        $answerFields = $this->hiddenFields($oldPage, 'form.question-form');
        $abandonFields = $this->hiddenFields($oldPage, 'form[action="/quiz/abandon"]');
        $newId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);
        $this->answer(1, $this->correctKeys(1));
        $feedback = $this->client->followRedirect();
        $finishFields = $this->hiddenFields($feedback, 'form[action="/quiz/finish"]');
        self::assertSame((string)$newId, $finishFields['active_attempt_id']);
        $newFinishFields = ['_token' => $finishFields['_token'], 'active_attempt_id' => (string)$oldId];
        $before = $this->snapshot();

        $this->client->request('POST', '/quiz/q/2', $answerFields + ['go' => 'finish']);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'no longer active');
        $this->client->request('POST', '/quiz/finish', $newFinishFields);
        self::assertResponseRedirects('/');
        $this->client->request('POST', '/quiz/abandon', $abandonFields);
        self::assertResponseRedirects('/');
        $this->client->request('POST', '/quiz/abandon', ['_token' => $abandonFields['_token']]);
        self::assertResponseRedirects('/');

        self::assertSame($before, $this->snapshot());
        self::assertSame('active', $this->attemptRow($newId)['status']);
        $this->client->request('GET', '/quiz/q/2');
        self::assertResponseIsSuccessful();
    }

    public function testMixedScopeTakesThePhpShare(): void
    {
        $attemptId = $this->startQuiz(['source' => 'simulator', 'scope' => 'mixed', 'mode' => 'training', 'length' => '10']);

        $tracks = $this->connection->fetchFirstColumn('SELECT q.track FROM attempt_item i JOIN question q ON q.id = i.question_id WHERE i.attempt_id = ?', [$attemptId]);

        self::assertCount(10, $tracks);
        self::assertCount(1, array_keys($tracks, Track::Php->value, strict: true));
    }

    public function testMixedDefaultLengthIs75(): void
    {
        $attemptId = $this->startQuiz(['source' => 'simulator', 'scope' => 'mixed', 'mode' => 'training', 'length' => '']);

        self::assertSame(17, $this->attemptRow($attemptId)['length']);
    }

    public function testBothBanksDropTheCertificationyCopyOfASimulatorText(): void
    {
        $attemptId = $this->startQuiz(['source' => 'both', 'scope' => 'symfony', 'mode' => 'training', 'categories' => ['symfony:Forms'], 'length' => '200']);

        $texts = $this->connection->fetchFirstColumn('SELECT q.text FROM attempt_item i JOIN question q ON q.id = i.question_id WHERE i.attempt_id = ?', [$attemptId]);

        self::assertCount(14 + 3, $texts);
        self::assertCount(1, array_keys($texts, self::SHARED_TEXT, strict: true));
    }

    public function testCertificationyTakesOnlyTheTickedCategories(): void
    {
        $formsOnly = $this->startQuiz(['source' => 'certificationy', 'mode' => 'training', 'categories' => ['symfony:Forms'], 'length' => '200']);
        $withBundles = $this->startQuiz(['source' => 'certificationy', 'mode' => 'training', 'categories' => ['symfony:Forms', 'symfony:Bundles'], 'length' => '200']);

        self::assertSame(4, $this->attemptRow($formsOnly)['length']);
        self::assertSame(6, $this->attemptRow($withBundles)['length']);
    }

    public function testInvalidSetupShowsTheFormAgainAndStartsNothing(): void
    {
        $crawler = $this->client->request('GET', '/quiz/new');
        $token = $crawler->filter('form.setup-form input[name="_token"]')->attr('value');

        $this->client->request('POST', '/quiz', ['_token' => $token, 'source' => 'certificationy', 'mode' => 'training', 'length' => '500']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('.alert-error', 'Tick at least one certificationy category.');
        self::assertSame('500', $this->client->getCrawler()->filter('input[name="length"]')->attr('value'));
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM attempt'));
    }

    public function testAbandonClosesTheAttemptAndForgetsIt(): void
    {
        $attemptId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);
        $crawler = $this->client->request('GET', '/quiz/q/1');

        $this->client->submit($crawler->selectButton('Abandon')->form());

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-notice', 'abandoned');
        self::assertSame('abandoned', $this->attemptRow($attemptId)['status']);
        $this->client->request('GET', '/quiz/q/1');
        self::assertResponseRedirects('/quiz/new');
    }

    public function testResumeBringsTheOpenAttemptIntoANewSession(): void
    {
        $attemptId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);
        $this->answer(1, $this->correctKeys(1));
        $this->client->restart();
        $this->logIn();

        $this->client->request('GET', '/quiz/q/2');
        self::assertResponseRedirects('/quiz/new');
        $dashboard = $this->client->request('GET', '/');
        $this->client->submit($dashboard->selectButton('Resume')->form());

        self::assertResponseRedirects('/quiz/q/2');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame('active', $this->attemptRow($attemptId)['status']);
    }

    public function testRequestNeverChoosesTheAttempt(): void
    {
        $ownId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);
        $otherId = $this->createOtherActiveAttempt();
        $otherBefore = $this->connection->fetchAllAssociative('SELECT * FROM attempt_item WHERE attempt_id = ? ORDER BY id', [$otherId]);

        $crawler = $this->client->request('GET', "/quiz/q/1?attempt={$otherId}&id={$otherId}");
        $fields = $this->hiddenFields($crawler, 'form.question-form');
        self::assertSame((string)$ownId, $fields['active_attempt_id']);
        $this->client->request('POST', "/quiz/q/1?attempt={$otherId}", $fields + ['attempt' => $otherId, 'id' => $otherId, 'answers' => $this->correctKeys(1)]);

        self::assertResponseRedirects('/quiz/q/1/feedback');
        self::assertNotNull($this->itemRow(1)['selected_keys']);
        self::assertSame($otherBefore, $this->connection->fetchAllAssociative('SELECT * FROM attempt_item WHERE attempt_id = ? ORDER BY id', [$otherId]));
        $this->client->request('GET', "/attempts/{$otherId}");
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->client->request('GET', "/attempts/{$ownId}");
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testEveryPostNeedsItsCsrfToken(): void
    {
        $this->client->request('POST', '/quiz', self::TRAINING_SYMFONY + ['length' => '3']);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM attempt'));

        $attemptId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);
        $before = $this->snapshot();

        foreach (['/quiz/q/1', '/quiz/finish', '/quiz/abandon', '/quiz/resume'] as $path) {
            $this->client->request('POST', $path, ['_token' => 'not-the-token', 'answers' => $this->correctKeys(1)]);
            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN, $path);
        }

        self::assertSame($before, $this->snapshot());
        self::assertSame('active', $this->attemptRow($attemptId)['status']);
    }

    public function testStateChangesRefuseGet(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);

        foreach (['/quiz', '/quiz/finish', '/quiz/abandon', '/quiz/resume'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED, $path);
        }
    }

    public function testGetNeverWrites(): void
    {
        $finishedId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '3']);
        $this->answer(1, $this->correctKeys(1), ['go' => 'finish']);
        $activeId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);
        $this->answer(1, $this->wrongKeys(1));
        $before = $this->snapshot();
        $paths = ['/', '/quiz/new', '/quiz/q/1', '/quiz/q/1/feedback', '/quiz/q/2', '/quiz/q/2/feedback', '/quiz/q/3', '/quiz/q/99', '/attempts', "/attempts/{$finishedId}", "/attempts/{$activeId}"];

        foreach ($paths as $path) {
            $this->client->request('GET', $path);
            self::assertLessThan(Response::HTTP_INTERNAL_SERVER_ERROR, $this->client->getResponse()->getStatusCode(), $path);
        }

        self::assertSame($before, $this->snapshot());
    }

    public function testAttemptListLinksOnlyClosedAttempts(): void
    {
        $finishedId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '3']);
        $controls = $this->client->request('GET', '/quiz/q/1');
        $this->client->request('POST', '/quiz/finish', $this->hiddenFields($controls, 'form[action="/quiz/finish"]'));
        $activeId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '3']);

        $crawler = $this->client->request('GET', '/attempts');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('tr.attempt-row'));
        self::assertCount(1, $crawler->filter("a[href=\"/attempts/{$finishedId}\"]"));
        self::assertCount(0, $crawler->filter("a[href=\"/attempts/{$activeId}\"]"));
        $this->client->request('GET', "/attempts/{$finishedId}");
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/attempts/999999');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    private function seedQuestions(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $questions = [];

        for ($index = 1; $index <= 12; ++$index) {
            $text = (1 === $index) ? self::SHARED_TEXT : null;
            $questions[] = $this->makeQuestion("sf{$index}", [true, false, true, false], docUrl: self::DOC_URL, text: $text, explanation: self::EXPLANATION);
        }

        for ($index = 1; $index <= 2; ++$index) {
            $questions[] = $this->makeQuestion("cache{$index}", category: 'HTTP Cache', relevance: Relevance::Legacy, docUrl: self::DOC_URL, explanation: self::EXPLANATION);
        }

        for ($index = 1; $index <= 3; ++$index) {
            $questions[] = $this->makeQuestion("php{$index}", track: Track::Php, category: 'Arrays');
        }

        for ($index = 1; $index <= 3; ++$index) {
            $questions[] = $this->makeQuestion("cf{$index}", bank: Bank::Certificationy);
        }

        $questions[] = $this->makeQuestion('cf-shared', bank: Bank::Certificationy, text: '  which class builds a FORM? ');

        for ($index = 1; $index <= 2; ++$index) {
            $questions[] = $this->makeQuestion("newer{$index}", bank: Bank::Sf8);
        }

        $questions[] = $this->makeQuestion('newer-php', bank: Bank::Private, track: Track::Php, category: 'PHP');

        for ($index = 1; $index <= 2; ++$index) {
            $questions[] = $this->makeQuestion("bundle{$index}", bank: Bank::Certificationy, category: 'Bundles', relevance: Relevance::Outdated);
        }

        foreach ($questions as $question) {
            $entityManager->persist($question);
        }

        $entityManager->flush();
    }

    // The pool also holds legacy questions with one correct answer.
    private function firstPositionWithTwoCorrectAnswers(int $length): int
    {
        $result = 0;

        for ($position = $length; 1 <= $position; --$position) {
            if ((self::MARKS_TEST_KEYS === count($this->correctKeys($position))) && (self::MARKS_TEST_KEYS === count($this->wrongKeys($position)))) {
                $result = $position;
            }
        }

        self::assertNotSame(0, $result);

        return $result;
    }

    private function answerText(string $key): string
    {
        $separator = (int)strrpos($key, '-');
        $name = substr($key, 0, $separator);
        $letter = substr($key, $separator + 1);

        return "Answer {$letter} of {$name}";
    }

    private function countActive(): int
    {
        return $this->fetchInt($this->connection, "SELECT COUNT(*) FROM attempt WHERE status = 'active'");
    }

    private function createOtherActiveAttempt(): int
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $question = $entityManager->getRepository(Question::class)->findOneBy(['stableKey' => 'simulator:symfony:sf5']);
        self::assertNotNull($question);
        $attempt = new Attempt($this->testUser($entityManager), AttemptMode::Training, AttemptSource::Simulator, null, [], [(int)$question->getId()], 7, new DateTimeImmutable(), null);
        new AttemptItem($attempt, 1, $question, array_column($question->getAnswers(), 'key'));
        $entityManager->persist($attempt);
        $entityManager->flush();

        return (int)$attempt->getId();
    }
}

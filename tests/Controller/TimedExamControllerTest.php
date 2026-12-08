<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Enum\Bank;
use App\Enum\Track;
use App\Tests\MigratedDatabaseTrait;
use App\Tests\QuestionFactoryTrait;
use App\Tests\QuizBrowserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;

final class TimedExamControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use MigratedDatabaseTrait;
    use QuestionFactoryTrait;
    use QuizBrowserTrait;

    private const string STARTED_AT = '2026-12-07 10:00:00';

    private const string DEADLINE = '2026-12-07 11:30:00';

    private const array TIMED_EXAM = ['mode' => 'timed_exam'];

    private const array TRAINING = ['source' => 'simulator', 'scope' => 'symfony', 'mode' => 'training', 'length' => '5'];

    private const int SYMFONY_QUESTION_COUNT = 5;

    private MockClock $clock;

    protected function setUp(): void
    {
        $clock = self::mockTime(self::STARTED_AT);
        self::assertInstanceOf(MockClock::class, $clock);
        $this->clock = $clock;
        $this->client = self::createClient();
        $this->connection = $this->resetDatabase($this->client->getKernel());
        $this->seedQuestions();
        $this->logIn();
    }

    public function testStartTakesTheFixedSetupAndSetsTheDeadlineNinetyMinutesAhead(): void
    {
        $attemptId = $this->startQuiz(self::TIMED_EXAM + ['source' => 'certificationy', 'length' => '5']);

        $attempt = $this->attemptRow($attemptId);
        self::assertSame('timed_exam', $attempt['mode']);
        self::assertSame('all', $attempt['source']);
        self::assertSame('mixed', $attempt['scope']);
        self::assertSame(self::DEADLINE, $attempt['deadline_at']);
        self::assertSame(6, $attempt['length']);
        self::assertSame(['php', 'symfony'], $this->connection->fetchFirstColumn('SELECT DISTINCT q.track FROM attempt_item i JOIN question q ON q.id = i.question_id WHERE i.attempt_id = ? ORDER BY q.track', [$attemptId]));
    }

    public function testTimedExamDrawsFromEveryBankPickedByTrack(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($this->makeQuestion('sf8-1', [true, false, false, false], Bank::Sf8));
        $entityManager->persist($this->makeQuestion('ct-1', [true, false, false, false], Bank::CertTrainer));
        $entityManager->flush();

        $attemptId = $this->startQuiz(self::TIMED_EXAM);

        self::assertSame(['cert-trainer', 'sf8', 'simulator'], $this->connection->fetchFirstColumn('SELECT DISTINCT q.bank FROM attempt_item i JOIN question q ON q.id = i.question_id WHERE i.attempt_id = ? ORDER BY q.bank', [$attemptId]));
    }

    public function testQuestionPageShowsTheTimeLeftTheGridAndTheFinishButtonTheTimerPosts(): void
    {
        $this->startQuiz(self::TIMED_EXAM);

        $crawler = $this->client->request('GET', '/quiz/q/1');

        self::assertResponseIsSuccessful();
        self::assertSame('5400', $crawler->filter('.exam-timer')->attr('data-seconds-left'));
        self::assertSame('90:00', $crawler->filter('.exam-timer-value')->text());
        self::assertCount(1, $crawler->filter('script[src^="/assets/js/timer-"]'));
        self::assertCount(6, $crawler->filter('.position-grid a'));
        self::assertCount(1, $crawler->filter('form.question-form button[name="go"][value="finish"]'));
        self::assertCount(1, $crawler->filter('form.question-form input[name="_token"]'));
        self::assertCount(1, $crawler->filter('form.question-form input[name="flagged"]'));
    }

    public function testDashboardWarnsThatAStartAbandonsTheOpenQuizOnlyWhileOneIsOpen(): void
    {
        $empty = $this->client->request('GET', '/');
        self::assertCount(0, $empty->filter('.start-warning'));
        $this->startQuiz(self::TIMED_EXAM);

        $running = $this->client->request('GET', '/');
        self::assertStringContainsString('Starting a new one abandons it', $running->filter('.start-warning')->text());
        $this->client->restart();
        $this->logIn();
        $resumable = $this->client->request('GET', '/');
        self::assertCount(1, $resumable->selectButton('Resume'));
        self::assertCount(1, $resumable->filter('.start-warning'));
    }

    public function testUntimedRunsHaveNoDeadlineAndNoTimer(): void
    {
        $attemptId = $this->startQuiz(['source' => 'simulator', 'scope' => 'symfony', 'mode' => 'exam', 'length' => '5']);
        $this->clock->modify('+10 years');

        $crawler = $this->client->request('GET', '/quiz/q/1');

        self::assertResponseIsSuccessful();
        self::assertNull($this->attemptRow($attemptId)['deadline_at']);
        self::assertCount(0, $crawler->filter('.exam-timer'));
        self::assertCount(0, $crawler->filter('script[src^="/assets/js/timer-"]'));
        $this->answer(1, $this->correctKeys(1), ['go' => 'next']);
        self::assertResponseRedirects('/quiz/q/2');
    }

    public function testOneSecondBeforeTheDeadlineThePageStillAsks(): void
    {
        $this->startQuiz(self::TIMED_EXAM);
        $this->clock->modify('2026-12-07 11:29:59');

        $crawler = $this->client->request('GET', '/quiz/q/1');

        self::assertResponseIsSuccessful();
        self::assertSame('1', $crawler->filter('.exam-timer')->attr('data-seconds-left'));
        self::assertSame('0:01', $crawler->filter('.exam-timer-value')->text());
        self::assertCount(1, $crawler->filter('form.question-form'));
    }

    public function testAtTheDeadlineEveryGetDerivesExpiryAndWritesNothing(): void
    {
        $attemptId = $this->startQuiz(self::TIMED_EXAM);
        $this->answer(1, $this->correctKeys(1), ['go' => 'next']);
        $this->clock->modify(self::DEADLINE);
        $before = $this->snapshot();

        $page = $this->client->request('GET', '/quiz/q/2');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Time is up');
        self::assertCount(0, $page->filter('form.question-form'));
        self::assertSame((string)$attemptId, $this->hiddenFields($page, 'form[action="/quiz/expired"]')['active_attempt_id']);

        $dashboard = $this->client->request('GET', '/');
        self::assertCount(1, $dashboard->selectButton('Save expired result'));
        self::assertCount(0, $dashboard->selectButton('Abandon'));
        self::assertCount(0, $dashboard->filter('.start-warning'));
        $list = $this->client->request('GET', '/attempts');
        self::assertSame('Expired (not saved yet)', $list->filter('tr.attempt-row td')->eq(5)->text());
        self::assertSame('–', $list->filter('tr.attempt-row .attempt-score')->text());

        foreach (['/quiz/q/1', '/quiz/q/1/feedback', '/quiz/q/99', '/quiz/new', "/attempts/{$attemptId}"] as $path) {
            $this->client->request('GET', $path);
            self::assertLessThan(Response::HTTP_INTERNAL_SERVER_ERROR, $this->client->getResponse()->getStatusCode(), $path);
        }

        self::assertSame($before, $this->snapshot());
        self::assertSame('active', $this->attemptRow($attemptId)['status']);
    }

    public function testAnswerOneSecondBeforeTheDeadlineKeepsTheExamOpen(): void
    {
        $attemptId = $this->startQuiz(self::TIMED_EXAM);
        $this->clock->modify('2026-12-07 11:29:59');

        $this->answer(1, $this->correctKeys(1), ['go' => 'next']);

        self::assertResponseRedirects('/quiz/q/2');
        self::assertSame('active', $this->attemptRow($attemptId)['status']);
        self::assertNotNull($this->itemRow(1)['selected_keys']);
    }

    public function testFinishBeforeTheDeadlineClosesTheExamAsFinished(): void
    {
        $attemptId = $this->startQuiz(self::TIMED_EXAM);
        $this->clock->modify('2026-12-07 11:29:59');

        $this->answer(1, $this->correctKeys(1), ['go' => 'finish']);

        self::assertResponseRedirects("/attempts/{$attemptId}");
        $attempt = $this->attemptRow($attemptId);
        self::assertSame('finished', $attempt['status']);
        self::assertSame(6, $attempt['scored_count']);
        self::assertSame(1, $attempt['correct_count']);
    }

    public function testTimerFinishAtZeroSavesTheOpenAnswerAndClosesTheExamAsExpired(): void
    {
        $attemptId = $this->startQuiz(self::TIMED_EXAM);
        $page = $this->client->request('GET', '/quiz/q/2');
        $fields = $this->hiddenFields($page, 'form.question-form');
        $this->clock->modify(self::DEADLINE);

        $this->client->request('POST', '/quiz/q/2', $fields + ['answers' => $this->correctKeys(2), 'go' => 'finish']);

        self::assertResponseRedirects("/attempts/{$attemptId}");
        $attempt = $this->attemptRow($attemptId);
        self::assertSame('expired', $attempt['status']);
        self::assertSame(self::DEADLINE, $attempt['finished_at']);
        self::assertSame(6, $attempt['scored_count']);
        self::assertSame(1, $attempt['correct_count']);
        self::assertNotNull($this->itemRow(2)['selected_keys']);
    }

    public function testAnswerAtTheLastSecondOfTheGraceIsSavedAndClosesTheExam(): void
    {
        $attemptId = $this->startQuiz(self::TIMED_EXAM);
        $page = $this->client->request('GET', '/quiz/q/1');
        $fields = $this->hiddenFields($page, 'form.question-form');
        $this->clock->modify('2026-12-07 11:30:05');

        $this->client->request('POST', '/quiz/q/1', $fields + ['answers' => $this->correctKeys(1), 'go' => 'next']);

        self::assertResponseRedirects("/attempts/{$attemptId}");
        $attempt = $this->attemptRow($attemptId);
        self::assertSame('expired', $attempt['status']);
        self::assertSame(1, $attempt['correct_count']);
        self::assertNotNull($this->itemRow(1)['selected_keys']);
    }

    public function testAnswerAfterTheGraceIsRefusedAndClosesTheExamWithTheAnswersSavedInTime(): void
    {
        $attemptId = $this->startQuiz(self::TIMED_EXAM);
        $this->answer(1, $this->correctKeys(1), ['go' => 'next']);
        $page = $this->client->request('GET', '/quiz/q/2');
        $fields = $this->hiddenFields($page, 'form.question-form');
        $this->clock->modify('2026-12-07 11:30:05.000001');

        $this->client->request('POST', '/quiz/q/2', $fields + ['answers' => $this->correctKeys(2), 'go' => 'next']);

        self::assertResponseRedirects("/attempts/{$attemptId}");
        $attempt = $this->attemptRow($attemptId);
        self::assertSame('expired', $attempt['status']);
        self::assertSame(self::DEADLINE, $attempt['finished_at']);
        self::assertSame(6, $attempt['scored_count']);
        self::assertSame(1, $attempt['correct_count']);
        self::assertNull($this->itemRow(2)['selected_keys']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'was not saved');
        $this->client->request('GET', '/quiz/q/2');
        self::assertResponseRedirects('/quiz/new');
    }

    public function testLatePostWithAnUnknownPositionStillClosesTheExam(): void
    {
        $attemptId = $this->startQuiz(self::TIMED_EXAM);
        $page = $this->client->request('GET', '/quiz/q/1');
        $fields = $this->hiddenFields($page, 'form.question-form');
        $this->clock->modify('2026-12-07 11:31:00');

        $this->client->request('POST', '/quiz/q/99', $fields + ['go' => 'next']);

        self::assertResponseRedirects("/attempts/{$attemptId}");
        self::assertSame('expired', $this->attemptRow($attemptId)['status']);
    }

    public function testLateFormOfAnotherAttemptChangesNothing(): void
    {
        $this->startQuiz(self::TIMED_EXAM);
        $oldPage = $this->client->request('GET', '/quiz/q/1');
        $oldFields = $this->hiddenFields($oldPage, 'form.question-form');
        $newId = $this->startQuiz(self::TIMED_EXAM);
        $this->clock->modify('2026-12-07 11:31:00');
        $before = $this->snapshot();

        $this->client->request('POST', '/quiz/q/1', $oldFields + ['go' => 'next']);

        self::assertResponseRedirects('/');
        self::assertSame($before, $this->snapshot());
        self::assertSame('active', $this->attemptRow($newId)['status']);
    }

    public function testFinishRouteAtTheDeadlineClosesTheExamAsExpiredWithNoLateNotice(): void
    {
        $fields = $this->finishFieldsOfATimedExam();
        $this->answer(1, $this->correctKeys(1), ['go' => 'next']);
        $this->clock->modify(self::DEADLINE);

        $this->client->request('POST', '/quiz/finish', $fields);

        self::assertResponseRedirects("/attempts/{$this->attemptId}");
        $attempt = $this->attemptRow($this->attemptId);
        self::assertSame('expired', $attempt['status']);
        self::assertSame(self::DEADLINE, $attempt['finished_at']);
        self::assertSame(1, $attempt['correct_count']);
        $this->client->followRedirect();
        self::assertSelectorNotExists('.alert-error');
    }

    public function testFinishRouteAtTheLastSecondOfTheGraceClosesTheExamAsExpired(): void
    {
        $fields = $this->finishFieldsOfATimedExam();
        $this->answer(1, $this->correctKeys(1), ['go' => 'next']);
        $this->clock->modify('2026-12-07 11:30:05');

        $this->client->request('POST', '/quiz/finish', $fields);

        self::assertResponseRedirects("/attempts/{$this->attemptId}");
        $attempt = $this->attemptRow($this->attemptId);
        self::assertSame('expired', $attempt['status']);
        self::assertSame(self::DEADLINE, $attempt['finished_at']);
        self::assertSame(6, $attempt['scored_count']);
        self::assertSame(1, $attempt['correct_count']);
        $this->client->followRedirect();
        self::assertSelectorNotExists('.alert-error');
    }

    public function testFinishRouteAfterTheGraceIsRefusedAndClosesTheExamWithTheAnswersSavedInTime(): void
    {
        $fields = $this->finishFieldsOfATimedExam();
        $this->answer(1, $this->correctKeys(1), ['go' => 'next']);
        $this->clock->modify('2026-12-07 11:30:05.000001');

        $this->client->request('POST', '/quiz/finish', $fields);

        self::assertResponseRedirects("/attempts/{$this->attemptId}");
        $attempt = $this->attemptRow($this->attemptId);
        self::assertSame('expired', $attempt['status']);
        self::assertSame(self::DEADLINE, $attempt['finished_at']);
        self::assertSame(6, $attempt['scored_count']);
        self::assertSame(1, $attempt['correct_count']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'was not saved');
    }

    public function testAbandonOneSecondBeforeTheDeadlineAbandons(): void
    {
        $attemptId = $this->startQuiz(self::TIMED_EXAM);
        $page = $this->client->request('GET', '/quiz/q/1');
        $this->clock->modify('2026-12-07 11:29:59');

        $this->client->submit($page->selectButton('Abandon')->form());

        self::assertResponseRedirects('/');
        self::assertSame('abandoned', $this->attemptRow($attemptId)['status']);
    }

    public function testAbandonAtTheDeadlineKeepsTheResultAsExpired(): void
    {
        $attemptId = $this->startQuiz(self::TIMED_EXAM);
        $this->answer(1, $this->correctKeys(1), ['go' => 'next']);
        $page = $this->client->request('GET', '/quiz/q/2');
        $this->clock->modify(self::DEADLINE);

        $this->client->submit($page->selectButton('Abandon')->form());

        self::assertResponseRedirects("/attempts/{$attemptId}");
        $attempt = $this->attemptRow($attemptId);
        self::assertSame('expired', $attempt['status']);
        self::assertSame(1, $attempt['correct_count']);
        $this->client->followRedirect();
        self::assertSelectorNotExists('.alert-error');
        self::assertAnySelectorTextContains('.alert', 'Time ran out before the abandon');
    }

    public function testSaveExpiredResultIsRefusedWhileTimeIsLeftAndSavesAtTheDeadline(): void
    {
        $attemptId = $this->startQuiz(self::TIMED_EXAM);
        $this->answer(1, $this->correctKeys(1), ['go' => 'next']);
        $this->clock->modify(self::DEADLINE);
        $dashboard = $this->client->request('GET', '/');
        $fields = $this->hiddenFields($dashboard, 'form[action="/quiz/expired"]');
        $this->clock->modify('2026-12-07 11:29:59');
        $before = $this->snapshot();

        $this->client->request('POST', '/quiz/expired', $fields);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'still has time left');
        $this->client->request('POST', '/quiz/expired', ['active_attempt_id' => '999999'] + $fields);
        self::assertResponseRedirects('/');
        self::assertSame($before, $this->snapshot());

        $this->clock->modify(self::DEADLINE);
        $this->client->request('POST', '/quiz/expired', $fields);

        self::assertResponseRedirects("/attempts/{$attemptId}");
        $attempt = $this->attemptRow($attemptId);
        self::assertSame('expired', $attempt['status']);
        self::assertSame(self::DEADLINE, $attempt['finished_at']);
        self::assertSame(6, $attempt['scored_count']);
        self::assertSame(1, $attempt['correct_count']);
        $review = $this->client->followRedirect();
        self::assertSame('Expired', $review->filter('.attempt-summary dd')->eq(4)->text());
    }

    public function testSaveExpiredResultWorksFromANewSession(): void
    {
        $attemptId = $this->startQuiz(self::TIMED_EXAM);
        $this->client->restart();
        $this->logIn();
        $this->clock->modify('2026-12-07 12:00:00');

        $dashboard = $this->client->request('GET', '/');
        self::assertCount(0, $dashboard->selectButton('Resume'));
        $this->client->submit($dashboard->selectButton('Save expired result')->form());

        self::assertResponseRedirects("/attempts/{$attemptId}");
        $attempt = $this->attemptRow($attemptId);
        self::assertSame('expired', $attempt['status']);
        self::assertSame(self::DEADLINE, $attempt['finished_at']);
    }

    public function testNewStartClosesAnExpiredExamWithItsResult(): void
    {
        $examId = $this->startQuiz(self::TIMED_EXAM);
        $this->answer(1, $this->correctKeys(1), ['go' => 'next']);
        $this->clock->modify('2026-12-07 13:00:00');

        $this->startQuiz(self::TRAINING);

        $exam = $this->attemptRow($examId);
        self::assertSame('expired', $exam['status']);
        self::assertSame(6, $exam['scored_count']);
        self::assertSame(1, $exam['correct_count']);
        self::assertSame(self::DEADLINE, $exam['finished_at']);
    }

    public function testNewStartBeforeTheDeadlineAbandonsTheExam(): void
    {
        $examId = $this->startQuiz(self::TIMED_EXAM);
        $this->clock->modify('2026-12-07 11:29:59');

        $this->startQuiz(self::TRAINING);

        self::assertSame('abandoned', $this->attemptRow($examId)['status']);
    }

    public function testSaveExpiredResultNeedsAPostWithItsCsrfToken(): void
    {
        $this->startQuiz(self::TIMED_EXAM);
        $this->clock->modify(self::DEADLINE);
        $before = $this->snapshot();

        $this->client->request('GET', '/quiz/expired');
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        $this->client->request('POST', '/quiz/expired', ['_token' => 'not-the-token']);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        self::assertSame($before, $this->snapshot());
    }

    /**
     * @return array<string, string>
     */
    private function finishFieldsOfATimedExam(): array
    {
        $this->startQuiz(self::TRAINING);
        $page = $this->client->request('GET', '/quiz/q/1');
        $fields = $this->hiddenFields($page, 'form[action="/quiz/finish"]');
        $examId = $this->startQuiz(self::TIMED_EXAM);

        return ['active_attempt_id' => (string)$examId] + $fields;
    }

    private function seedQuestions(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $questions = [];

        for ($index = 1; self::SYMFONY_QUESTION_COUNT >= $index; ++$index) {
            $questions[] = $this->makeQuestion("sf{$index}", [true, false, true, false]);
        }

        $questions[] = $this->makeQuestion('php1', track: Track::Php, category: 'Arrays');

        foreach ($questions as $question) {
            $entityManager->persist($question);
        }

        $entityManager->flush();
    }
}

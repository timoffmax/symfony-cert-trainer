<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Question;
use App\Enum\AttemptMode;
use App\Enum\AttemptStatus;
use App\Enum\ExamTopic;
use App\Tests\AttemptFactoryTrait;
use App\Tests\MigratedDatabaseTrait;
use App\Tests\QuestionFactoryTrait;
use App\Tests\QuizBrowserTrait;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;

final class StatsControllerTest extends WebTestCase
{
    use AttemptFactoryTrait;
    use ClockSensitiveTrait;
    use MigratedDatabaseTrait;
    use QuestionFactoryTrait;
    use QuizBrowserTrait;

    private EntityManagerInterface $entityManager;

    /** @var array<string, Question> */
    private array $questions = [];

    protected function setUp(): void
    {
        self::mockTime('2026-12-07 12:00:00');
        $this->client = self::createClient();
        $this->connection = $this->resetDatabase($this->client->getKernel());
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->questions = [
            'forms' => $this->makeQuestion('forms'),
            'twig' => $this->makeQuestion('twig', examTopic: ExamTopic::Twig),
            'known' => $this->makeQuestion('known'),
        ];

        foreach ($this->questions as $question) {
            $this->entityManager->persist($question);
        }

        $this->entityManager->flush();
    }

    public function testPagesNeedTheLogin(): void
    {
        foreach (['/stats', '/weak'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseRedirects('/login', Response::HTTP_FOUND, $path);
        }
    }

    public function testTheMenuMarksTheCurrentPageAndTheSkipLinkTargetsTheMain(): void
    {
        $this->logIn();

        $crawler = $this->client->request('GET', '/weak');

        self::assertResponseIsSuccessful();
        self::assertSame(['Weak'], $crawler->filter('.site-nav a[aria-current]')->each(static fn ($link): string => $link->text()));
        self::assertSame('page', $crawler->filter('.site-nav a[aria-current]')->attr('aria-current'));
        self::assertSelectorExists('a.skip-link[href="#main"]');
        self::assertSelectorExists('main#main');
    }

    public function testStatsPageShowsTopicsGridExamsAndCoverageAndWritesNothing(): void
    {
        $this->logIn();
        $this->storeWrongAnswers();
        $this->storeAttempt($this->entityManager, [[$this->questions['known'], ['known-a']]], AttemptMode::TimedExam);
        $before = $this->snapshot();

        $crawler = $this->client->request('GET', '/stats');

        self::assertResponseIsSuccessful();
        self::assertSame($before, $this->snapshot());
        self::assertSame('2/3 (66%)', $crawler->filter('.topic-forms .all-time')->text());
        self::assertSame('0/1 (0%)', $crawler->filter('.topic-twig .all-time')->text());
        self::assertCount(14, $crawler->filter('.stats-topics .topic-row'));
        self::assertCount(2, $crawler->filter('.week-cell[data-week="2026-W50"].is-failing'));
        self::assertCount(1, $crawler->filter('.exam-score'));
        self::assertCount(1, $crawler->filter('.stats-exams svg.columns line.bar-mark'));
        self::assertSame('2/2 (100%)', $crawler->filter('.coverage-forms .coverage')->text());
        self::assertCount(0, $crawler->filter('script:not([src^="/assets/js/"])'));
    }

    public function testWeakListAndItsTopicFilter(): void
    {
        $this->logIn();
        $this->storeWrongAnswers();

        $all = $this->client->request('GET', '/weak');
        $twig = $this->client->request('GET', '/weak?topic=twig');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $all->filter('.weak-row'));
        self::assertCount(1, $twig->filter('.weak-row'));
        self::assertSame('twig', $twig->filter('form.drill-form input[name="topic"]')->attr('value'));
    }

    public function testDrillStartsATrainingStyleAttemptOverTheWeakQuestionsOfTheTopic(): void
    {
        $this->logIn();
        $this->storeWrongAnswers();
        $token = $this->tokenFromPage('/weak', 'form.drill-form input[name="_token"]');

        $this->client->request('POST', '/drill', ['_token' => $token, 'topic' => 'twig', 'length' => '']);

        self::assertResponseRedirects('/quiz/q/1');
        $attemptId = $this->fetchInt($this->connection, 'SELECT MAX(id) FROM attempt');
        $attempt = $this->attemptRow($attemptId);
        self::assertSame([AttemptMode::Drill->value, AttemptStatus::Active->value, 1], [$attempt['mode'], $attempt['status'], $attempt['length']]);
        self::assertSame([$this->questions['twig']->getId()], $this->connection->fetchFirstColumn('SELECT question_id FROM attempt_item WHERE attempt_id = ?', [$attemptId]));
        $this->client->request('GET', '/quiz/q/1');
        self::assertResponseIsSuccessful();
    }

    public function testDrillTakesAllTopicsAndTheGivenLength(): void
    {
        $this->logIn();
        $this->storeWrongAnswers();
        $token = $this->tokenFromPage('/weak', 'form.drill-form input[name="_token"]');

        $this->client->request('POST', '/drill', ['_token' => $token, 'topic' => '', 'length' => '1']);
        $length = $this->attemptRow($this->fetchInt($this->connection, 'SELECT MAX(id) FROM attempt'))['length'];
        $this->client->request('POST', '/drill', ['_token' => $token, 'topic' => '']);
        $defaultLength = $this->attemptRow($this->fetchInt($this->connection, 'SELECT MAX(id) FROM attempt'))['length'];

        self::assertSame([1, 2], [$length, $defaultLength]);
    }

    public function testDrillIsRefusedWithoutWeakQuestionsWithABadFieldOrWithoutToken(): void
    {
        $this->logIn();
        $token = $this->tokenFromPage('/weak', 'form.drill-form input[name="_token"]');
        $cases = [
            'no weak question' => ['_token' => $token],
            'unknown topic' => ['_token' => $token, 'topic' => 'cooking'],
            'length too long' => ['_token' => $token, 'length' => '201'],
            'length not a number' => ['_token' => $token, 'length' => '1e1'],
        ];

        foreach ($cases as $case => $fields) {
            $this->client->request('POST', '/drill', $fields);
            self::assertResponseRedirects('/weak', Response::HTTP_FOUND, $case);
        }

        $this->client->request('POST', '/drill', []);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM attempt'));
    }

    public function testDrillGetIsNotAllowed(): void
    {
        $this->logIn();

        $this->client->request('GET', '/drill');

        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    private function storeWrongAnswers(): void
    {
        $this->storeAttempt(
            $this->entityManager,
            [[$this->questions['forms'], ['forms-b']], [$this->questions['twig'], ['twig-b']], [$this->questions['known'], ['known-a']]],
            AttemptMode::Training,
            at: new DateTimeImmutable('2026-12-06 22:30:00'),
        );
    }
}

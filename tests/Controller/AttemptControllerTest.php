<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Question;
use App\Enum\AttemptMode;
use App\Enum\AttemptStatus;
use App\Enum\FixStatus;
use App\Fix\FixInput;
use App\Fix\FixSaver;
use App\Tests\AttemptFactoryTrait;
use App\Tests\DatabaseReadTrait;
use App\Tests\MigratedDatabaseTrait;
use App\Tests\QuestionFactoryTrait;
use App\Tests\QuizBrowserTrait;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

final class AttemptControllerTest extends WebTestCase
{
    use AttemptFactoryTrait;
    use ClockSensitiveTrait;
    use DatabaseReadTrait;
    use MigratedDatabaseTrait;
    use QuestionFactoryTrait;
    use QuizBrowserTrait;

    private const string NOTE = 'The bank marks this answer wrongly.';

    private const string FIX_DOC_URL = 'https://symfony.com/doc/current/forms.html';

    private EntityManagerInterface $entityManager;

    /** @var array<string, Question> */
    private array $questions = [];

    protected function setUp(): void
    {
        self::mockTime('2026-12-07 12:00:00');
        $this->client = self::createClient();
        $this->connection = $this->resetDatabase($this->client->getKernel());
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);

        foreach (['first', 'second'] as $name) {
            $this->questions[$name] = $this->makeQuestion($name);
            $this->entityManager->persist($this->questions[$name]);
        }

        $this->entityManager->flush();
        $this->logIn();
    }

    public function testReviewShowsTheOwnerNoteStatusAndDocLinkOfAFixedQuestion(): void
    {
        $attempt = $this->storeAttempt($this->entityManager, [[$this->questions['first'], ['first-b']]]);
        $saver = self::getContainer()->get(FixSaver::class);
        $saver->save($this->questions['first'], new FixInput(FixStatus::Disputed, [], self::NOTE, self::FIX_DOC_URL));
        $attemptId = (int)$attempt->getId();

        $crawler = $this->client->request('GET', "/attempts/{$attemptId}");

        self::assertResponseIsSuccessful();
        $note = self::NOTE;
        self::assertSame("Your note: {$note}", $crawler->filter('.fix-note')->text());
        self::assertSame('not scored (disputed)', $crawler->filter('.not-scored')->text());
        self::assertSame(self::FIX_DOC_URL, $crawler->filter('.doc-link a')->attr('href'));
    }

    public function testReviewMarksTheWrongPickAndTheMissedAnswer(): void
    {
        $attempt = $this->storeAttempt($this->entityManager, [[$this->questions['first'], ['first-b']]]);
        $attemptId = (int)$attempt->getId();

        $crawler = $this->client->request('GET', "/attempts/{$attemptId}");

        self::assertResponseIsSuccessful();
        self::assertSame('Wrong', $crawler->filter('article.verdict-wrong .verdict-banner .verdict')->text());
        $marks = $this->answerMarks($crawler);
        ksort($marks);
        self::assertSame(
            [
                'Answer a of first' => 'missed: Correct answer, you missed it',
                'Answer b of first' => 'picked-wrong: Your answer, wrong',
                'Answer c of first' => 'not-picked: ',
                'Answer d of first' => 'not-picked: ',
            ],
            $marks,
        );
    }

    public function testReviewOfAnOpenAttemptIsNotFound(): void
    {
        $attempt = $this->storeAttempt($this->entityManager, [[$this->questions['first'], ['first-a']]], status: AttemptStatus::Active);
        $attemptId = (int)$attempt->getId();

        $this->client->request('GET', "/attempts/{$attemptId}");

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testExamReviewSaysWhetherTheScoreReachesThePassLine(): void
    {
        $passed = $this->storeAttempt($this->entityManager, [[$this->questions['first'], ['first-a']], [$this->questions['second'], ['second-a']]]);
        $failed = $this->storeAttempt($this->entityManager, [[$this->questions['first'], ['first-a']], [$this->questions['second'], ['second-b']]]);
        $passedId = (int)$passed->getId();
        $failedId = (int)$failed->getId();

        $passedPage = $this->client->request('GET', "/attempts/{$passedId}");
        $failedPage = $this->client->request('GET', "/attempts/{$failedId}");

        self::assertStringContainsString('at or above the line', $passedPage->filter('.pass-line')->text());
        self::assertStringContainsString('below the line', $failedPage->filter('.pass-line')->text());
    }

    public function testTrainingReviewHasNoPassLine(): void
    {
        $attempt = $this->storeAttempt($this->entityManager, [[$this->questions['first'], ['first-a']]], AttemptMode::Training);
        $attemptId = (int)$attempt->getId();

        $crawler = $this->client->request('GET', "/attempts/{$attemptId}");

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.pass-line'));
    }

    public function testListShowsTheNewestAttemptFirst(): void
    {
        $older = $this->storeAttempt($this->entityManager, [[$this->questions['first'], ['first-a']]], at: new DateTimeImmutable('2026-12-06 09:00:00'));
        $newer = $this->storeAttempt($this->entityManager, [[$this->questions['second'], ['second-a']]], at: new DateTimeImmutable('2026-12-07 09:00:00'));

        $crawler = $this->client->request('GET', '/attempts');

        $ids = $crawler->filter('tr.attempt-row td:first-child')->each(static fn (Crawler $cell): string => trim($cell->text()));
        self::assertSame([(string)$newer->getId(), (string)$older->getId()], $ids);
    }

    public function testEmptyListOffersToStartAQuiz(): void
    {
        $crawler = $this->client->request('GET', '/attempts');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.placeholder a[href="/quiz/new"]'));
    }
}

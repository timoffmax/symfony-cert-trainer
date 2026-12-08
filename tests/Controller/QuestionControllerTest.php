<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\QuestionController;
use App\Entity\Question;
use App\Entity\QuestionFix;
use App\Entity\User;
use App\Enum\Bank;
use App\Enum\FixStatus;
use App\Enum\Relevance;
use App\Enum\Track;
use App\Tests\AttemptFactoryTrait;
use App\Tests\DatabaseReadTrait;
use App\Tests\MigratedDatabaseTrait;
use App\Tests\QuestionFactoryTrait;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class QuestionControllerTest extends WebTestCase
{
    use AttemptFactoryTrait;
    use DatabaseReadTrait;
    use MigratedDatabaseTrait;
    use QuestionFactoryTrait;

    private KernelBrowser $client;

    private Connection $connection;

    private EntityManagerInterface $entityManager;

    /** @var array<string, Question> */
    private array $questions = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->connection = $this->resetDatabase($this->client->getKernel());
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->questions = [
            'form' => $this->makeQuestion('form', text: 'Which class builds a form?'),
            'percent' => $this->makeQuestion('percent', text: 'What does 100% coverage mean?'),
            'cache' => $this->makeQuestion('cache', bank: Bank::Certificationy, category: 'HTTP Cache', relevance: Relevance::Legacy, text: 'Which header caches?'),
            'php' => $this->makeQuestion('php', track: Track::Php, text: 'What is a closure?', explanation: 'A `Closure` object <b>binds</b> scope.'),
        ];

        foreach ($this->questions as $question) {
            $this->entityManager->persist($question);
        }

        $this->entityManager->flush();
        $this->client->loginUser($this->testUser($this->entityManager, roles: [User::ROLE_ADMIN]));
    }

    public function testPagesNeedTheLogin(): void
    {
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', '/questions');
        self::assertResponseRedirects('/login');
        $this->client->request('GET', "/questions/{$this->id('form')}");
        self::assertResponseRedirects('/login');
    }

    public function testListFiltersByBankRelevanceAndSearch(): void
    {
        self::assertSame(['form', 'percent', 'cache', 'php'], $this->listedKeys('/questions'));
        self::assertSame(['cache'], $this->listedKeys('/questions?bank=certificationy'));
        self::assertSame(['cache'], $this->listedKeys('/questions?relevance=legacy'));
        self::assertSame(['form'], $this->listedKeys('/questions?q=builds'));
        self::assertSame(['percent'], $this->listedKeys('/questions?q=100%25'));
        self::assertSame([], $this->listedKeys('/questions?q=_'));
        self::assertSame(['form', 'percent', 'cache', 'php'], $this->listedKeys('/questions?bank=nonsense&page=999'));
    }

    public function testListFiltersByFixStatusAndHidesRetiredQuestions(): void
    {
        $this->storeFix('form', FixStatus::Overridden, ['form-b']);
        $this->storeFix('cache', FixStatus::Excluded, []);
        $this->questions['php']->retire(new DateTimeImmutable());
        $this->entityManager->flush();

        self::assertSame(['percent'], $this->listedKeys('/questions?fix=none'));
        self::assertSame(['form', 'cache'], $this->listedKeys('/questions?fix=any'));
        self::assertSame(['cache'], $this->listedKeys('/questions?fix=excluded'));
        self::assertSame([], $this->listedKeys('/questions?fix=stale'));
        self::assertSame(['form', 'percent', 'cache', 'php'], $this->listedKeys('/questions?retired=1'));
        self::assertSame(['form', 'percent', 'cache'], $this->listedKeys('/questions?retired=maybe'));
    }

    public function testStaleFixIsListedUnderNeedsReview(): void
    {
        $this->storeFix('form', FixStatus::Disputed, []);
        $this->storeFix('cache', FixStatus::Disputed, []);
        $this->connection->executeStatement("UPDATE question_fix SET based_on_hash = 'old' WHERE question_id = ?", [$this->id('form')]);

        $crawler = $this->client->request('GET', '/questions');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.needs-review .stale-fixes li'));
        self::assertStringContainsString('Which class builds a form?', $crawler->filter('.needs-review')->text());
        self::assertSame(['form'], $this->listedKeys('/questions?fix=stale'));
        $this->client->request('GET', "/questions/{$this->id('form')}");
        self::assertSelectorExists('.stale-warning');
    }

    public function testSavingAnOverrideRegradesPastAnswers(): void
    {
        $attempt = $this->storeAttempt($this->entityManager, [[$this->questions['form'], ['form-b']]]);

        $this->postFix('form', ['status' => 'overridden', 'correct_keys' => ['form-b'], 'note' => ' B is right ', 'doc_url' => 'https://symfony.com/doc/8.0/forms.html']);

        self::assertResponseRedirects("/questions/{$this->id('form')}");
        $fix = $this->connection->fetchAssociative('SELECT status, correct_keys, note, doc_url FROM question_fix');
        self::assertIsArray($fix);
        self::assertSame(['overridden', '["form-b"]', 'B is right', 'https://symfony.com/doc/8.0/forms.html'], array_values($fix));
        self::assertSame(1, $this->fetchInt($this->connection, 'SELECT correct_count FROM attempt WHERE id = ?', [$attempt->getId()]));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-notice', 'graded again');
        self::assertSelectorExists('input[name="correct_keys[]"][value="form-b"][checked]');
    }

    public function testDisputedStoresNoKeysAndNoFixRemovesTheRow(): void
    {
        $this->postFix('form', ['status' => 'disputed', 'correct_keys' => ['form-b']]);
        self::assertSame('[]', $this->connection->fetchOne('SELECT correct_keys FROM question_fix'));

        $this->postFix('form', ['status' => 'none']);

        self::assertResponseRedirects();
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM question_fix'));
    }

    /**
     * @return iterable<string, array{array<string, string|list<string>>, string}>
     */
    public static function invalidForms(): iterable
    {
        yield 'no status' => [['status' => 'maybe'], 'Choose what the fix does.'];
        yield 'override without keys' => [['status' => 'overridden'], 'Tick at least one correct answer'];
        yield 'key of another question' => [['status' => 'overridden', 'correct_keys' => ['percent-a']], 'does not belong'];
        yield 'javascript link' => [['status' => 'disputed', 'doc_url' => 'javascript:alert(1)'], 'http(s) URL'];
        yield 'relative link' => [['status' => 'disputed', 'doc_url' => '/doc/8.0/forms.html'], 'http(s) URL'];
        yield 'long note' => [['status' => 'disputed', 'note' => str_repeat('x', 2001)], 'at most 2000'];
    }

    /**
     * @param array<string, string|list<string>> $fields
     */
    #[DataProvider('invalidForms')]
    public function testInvalidFormIsShownAgainAndWritesNothing(array $fields, string $error): void
    {
        $this->postFix('form', $fields);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('.fix-panel .alert-error', $error);
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM question_fix'));
    }

    public function testFixPostNeedsItsCsrfToken(): void
    {
        $this->client->request('POST', "/questions/{$this->id('form')}/fix", ['status' => 'excluded']);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM question_fix'));
        $this->client->request('GET', "/questions/{$this->id('form')}/fix");
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    public function testUserWithoutTheAdminRoleSeesNoFixFormAndCannotSaveAFix(): void
    {
        $attempt = $this->storeAttempt($this->entityManager, [[$this->questions['form'], ['form-a']]]);
        $correctBefore = $this->fetchInt($this->connection, 'SELECT correct_count FROM attempt WHERE id = ?', [$attempt->getId()]);
        $this->client->disableReboot();
        $this->client->loginUser($this->testUser($this->entityManager, 'stranger'));
        $this->client->request('GET', "/questions/{$this->id('form')}");
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form.fix-form');
        self::assertSelectorExists('.fix-admin-only');
        $token = $this->sessionCsrfToken(QuestionController::CSRF_FIX);

        $this->client->request('POST', "/questions/{$this->id('form')}/fix", ['_token' => $token, 'status' => 'overridden', 'correct_keys' => ['form-b']]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM question_fix'));
        self::assertSame($correctBefore, $this->fetchInt($this->connection, 'SELECT correct_count FROM attempt WHERE id = ?', [$attempt->getId()]));
    }

    public function testQuestionPageShowsTheEscapedExplanation(): void
    {
        $crawler = $this->client->request('GET', "/questions/{$this->id('php')}");

        self::assertResponseIsSuccessful();
        self::assertSame('Closure', $crawler->filter('.explanation code')->text());
        self::assertStringContainsString('&lt;b&gt;binds&lt;/b&gt;', (string)$this->client->getResponse()->getContent());
        $this->client->request('GET', "/questions/{$this->id('form')}");
        self::assertSelectorNotExists('.explanation');
    }

    public function testOverriddenQuestionLabelsTheBanksOriginalExplanationAlsoWhenStale(): void
    {
        $crawler = $this->client->request('GET', "/questions/{$this->id('php')}");

        self::assertSame('Explanation', $crawler->filter('.explanation-title')->text());
        self::assertSelectorNotExists('.explanation-original');

        $this->storeFix('php', FixStatus::Overridden, ['php-b']);
        $crawler = $this->client->request('GET', "/questions/{$this->id('php')}");

        self::assertSame("The bank's original explanation", $crawler->filter('.explanation-title')->text());
        self::assertSelectorTextContains('.explanation-original', 'may not match your correction');
        self::assertSame('Closure', $crawler->filter('.explanation code')->text());

        $this->connection->executeStatement("UPDATE question_fix SET based_on_hash = 'old' WHERE question_id = ?", [$this->id('php')]);
        $crawler = $this->client->request('GET', "/questions/{$this->id('php')}");

        self::assertSame("The bank's original explanation", $crawler->filter('.explanation-title')->text());
    }

    public function testUnknownQuestionIsNotFound(): void
    {
        $this->client->request('GET', '/questions/99999');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /**
     * @param array<string, string|list<string>> $fields
     */
    private function postFix(string $name, array $fields): void
    {
        $crawler = $this->client->request('GET', "/questions/{$this->id($name)}");
        $token = (string)$crawler->filter('form.fix-form input[name="_token"]')->attr('value');
        $this->client->request('POST', "/questions/{$this->id($name)}/fix", ['_token' => $token] + $fields);
    }

    /**
     * Stores a CSRF token in the session of the browser's last request, as a page with that form would.
     */
    private function sessionCsrfToken(string $tokenId): string
    {
        $request = $this->client->getRequest();
        $requestStack = self::getContainer()->get('request_stack');
        $requestStack->push($request);
        $token = self::getContainer()->get('security.csrf.token_manager')->getToken($tokenId)->getValue();
        $request->getSession()->save();
        $requestStack->pop();

        return $token;
    }

    /**
     * @param list<string> $keys
     */
    private function storeFix(string $name, FixStatus $status, array $keys): void
    {
        $fix = new QuestionFix($this->questions[$name], $status, $keys, null, null, new DateTimeImmutable());
        $this->entityManager->persist($fix);
        $this->entityManager->flush();
    }

    /**
     * @return list<string>
     */
    private function listedKeys(string $url): array
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $namesById = [];

        foreach ($this->questions as $name => $question) {
            $namesById[(string)$question->getId()] = $name;
        }

        return $crawler->filter('table.questions tbody tr td:first-child')->each(
            static fn ($cell): string => $namesById[trim($cell->text())],
        );
    }

    private function id(string $name): int
    {
        return (int)$this->questions[$name]->getId();
    }
}

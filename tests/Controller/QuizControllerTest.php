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
use App\Quiz\QuizSetupOptions;
use App\Tests\MigratedDatabaseTrait;
use App\Tests\QuestionFactoryTrait;
use App\Tests\QuizBrowserTrait;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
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
        self::assertSame(['5', '10', '20', '40', '75'], $crawler->filter('input[type="radio"][name="length"]')->extract(['value']));
        self::assertSame('10', $this->checkedLength($crawler));
        self::assertSame('false', $crawler->filter('[data-wizard-length]')->attr('data-length-picked'));
    }

    public function testSetupPageIsOneFormOfFourWizardStepsThatWorksWithoutTheScript(): void
    {
        $crawler = $this->client->request('GET', '/quiz/new');
        $form = $crawler->filter('form.setup-form');

        self::assertCount(1, $form);
        self::assertSame('post', $form->attr('method'));
        self::assertSame('/quiz', $form->attr('action'));
        self::assertNotNull($form->attr('data-wizard'));
        self::assertStringNotContainsString('is-wizard', (string)$form->attr('class'));
        self::assertCount(1, $crawler->filter('script[src*="quiz-wizard"][defer]'));
        self::assertCount(4, $form->filter('section[data-wizard-step]'));
        self::assertSame(['Mode', 'Banks', 'Scope', 'Start'], $form->filter('[data-wizard-indicator-item] [data-wizard-indicator-link]')->extract(['_text']));
        self::assertCount(0, $form->filter('[data-wizard-indicator-link][href]'));
        self::assertCount(2, $form->filter('#setup-step-1 input[type="radio"][name="mode"]'));
        self::assertSame(['all', 'simulator', 'certificationy', 'both'], $form->filter('#setup-step-2 input[name="source"]')->extract(['value']));
        self::assertSame('true', $form->filter('#setup-step-2 input[name="source"][value="both"]')->attr('data-requires-categories'));
        self::assertSame('false', $form->filter('#setup-step-2 input[name="source"][value="all"]')->attr('data-requires-categories'));
        self::assertCount(1, $form->filter('#setup-step-2 details[data-wizard-categories][open]'));
        self::assertSame(['symfony:Bundles', 'symfony:Forms'], $form->filter('#setup-step-2 [data-wizard-categories] input[name="categories[]"]')->extract(['value']));
        self::assertSame(['outdated', 'current'], $form->filter('input[name="categories[]"]')->extract(['data-relevance']));
        self::assertCount(3, $form->filter('[data-wizard-tick][data-track="symfony"]'));
        self::assertSame('(1 ticked)', $form->filter('[data-wizard-category-count]')->text());
        self::assertCount(3, $form->filter('#setup-step-3[data-wizard-needs-simulator] input[type="radio"][name="scope"]'));
        self::assertCount(5, $form->filter('#setup-step-4 fieldset[data-wizard-length] label.option.length-preset input[type="radio"][name="length"]'));
        self::assertSame('10', $form->filter('[data-wizard-length]')->attr('data-default-length'));
        self::assertSame('75', $form->filter('[data-wizard-length]')->attr('data-long-default-length'));
        self::assertCount(0, $form->filter('input[type="number"]'));
        self::assertCount(5, $form->filter('#setup-step-4 [data-wizard-summary] [data-wizard-summary-row]'));
        self::assertSame(['1', '2', '2', '3'], $form->filter('[data-wizard-summary] [data-wizard-goto][data-wizard-return]')->extract(['data-wizard-goto']));
        self::assertSame(['setup-mode-error', 'setup-source-error', 'setup-categories-error', 'setup-scope-error', 'setup-length-error length-hint'], $form->filter('fieldset[data-wizard-required]')->extract(['aria-describedby']));
        self::assertSame('Choose one of the offered lengths.', $form->filter('#setup-step-4 fieldset[data-wizard-required]')->attr('data-wizard-required'));
        self::assertSame('Step 2 of 4: Which question banks?', $form->filter('#setup-step-2-title')->text());
        self::assertSame('true', $form->filter('input[name="mode"][value="exam"]')->attr('data-current-only'));
        self::assertSame('1', $form->attr('data-wizard-first-step'));
        self::assertSame(['setup-step-1'], $form->filter('section.wizard-step.is-current-step')->extract(['id']));
        self::assertSame('true', $form->filter('input[name="mode"][value="exam"]')->attr('data-long-length'));
        self::assertSame('true', $form->filter('input[name="scope"][value="mixed"]')->attr('data-long-length'));
        self::assertSame('false', $form->filter('input[name="scope"][value="php"]')->attr('data-long-length'));
        self::assertCount(4, $form->filter('[data-wizard-heading][tabindex="-1"]'));
        self::assertSame(['button', 'button'], $form->filter('[data-wizard-back], [data-wizard-next]')->extract(['type']));
        self::assertSame('Back to summary', $form->filter('[data-wizard-next]')->attr('data-return-label'));
        self::assertCount(2, $form->filter('[data-wizard-back][hidden], [data-wizard-next][hidden]'));
        self::assertCount(1, $form->filter('button[type="submit"][data-wizard-start]:not([hidden])'));
        self::assertCount(0, $form->filter('[data-wizard-server-error]'));
    }

    public function testTimedExamButtonSitsBelowTheWizardInItsOwnForm(): void
    {
        $crawler = $this->client->request('GET', '/quiz/new');
        $button = $crawler->filter('form.setup-form ~ .timed-offer form.timed-start button[type="submit"]');

        self::assertCount(1, $button);
        self::assertCount(0, $crawler->filter('form.setup-form button[form]'));
        self::assertSame(['_token', 'mode'], $crawler->filter('.timed-offer form.timed-start input')->extract(['name']));

        $this->client->submit($button->form());

        self::assertResponseRedirects('/quiz/q/1');
        $attemptId = $this->fetchInt($this->connection, 'SELECT MAX(id) FROM attempt');
        self::assertSame(AttemptMode::TimedExam->value, $this->attemptRow($attemptId)['mode']);
    }

    #[DataProvider('validSetups')]
    public function testTheSetupFormStartsEveryValidCombination(string $mode, string $scope, string $source): void
    {
        $crawler = $this->client->request('GET', '/quiz/new');
        $form = $crawler->filter('form.setup-form')->form();
        $values = ['mode' => $mode, 'scope' => $scope, 'source' => $source] + $form->getPhpValues();

        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects('/quiz/q/1');
        $row = $this->attemptRow($this->fetchInt($this->connection, 'SELECT MAX(id) FROM attempt'));
        $expectedScope = ('certificationy' === $source) ? null : $scope;
        self::assertSame([$mode, $source, $expectedScope], [$row['mode'], $row['source'], $row['scope']]);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function validSetups(): iterable
    {
        foreach (['training', 'exam'] as $mode) {
            foreach (['symfony', 'php', 'mixed'] as $scope) {
                foreach (['all', 'simulator', 'certificationy', 'both'] as $source) {
                    yield "{$mode} {$scope} {$source}" => [$mode, $scope, $source];
                }
            }
        }
    }

    public function testErrorsShowInsideTheStepOfTheirField(): void
    {
        $token = $this->tokenFromPage('/quiz/new', 'form.setup-form input[name="_token"]');

        $crawler = $this->client->request('POST', '/quiz', ['_token' => $token, 'source' => 'both', 'mode' => 'drill', 'length' => 'ten']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(['Choose training or exam.'], $crawler->filter('#setup-step-1 [data-wizard-server-error]')->extract(['_text']));
        self::assertSame(['Choose a simulator scope.'], $crawler->filter('#setup-step-3 fieldset[data-wizard-required] [data-wizard-server-error]')->extract(['_text']));
        self::assertSame(['Tick at least one certificationy category.'], $crawler->filter('#setup-step-2 [data-wizard-categories] fieldset [data-wizard-server-error]')->extract(['_text']));
        self::assertSame(['Choose one of the offered lengths.'], $crawler->filter('#setup-step-4 [data-wizard-server-error]')->extract(['_text']));
        self::assertCount(4, $crawler->filter('[data-wizard-server-error][tabindex="-1"]'));
        self::assertCount(5, $crawler->filter('input[name="length"][aria-invalid="true"]'));
        self::assertNull($this->checkedLength($crawler));
        self::assertSame('true', $crawler->filter('[data-wizard-length]')->attr('data-length-picked'));
        self::assertSame('both', $crawler->filter('input[name="source"][checked]')->attr('value'));
        self::assertStringNotContainsString('is-wizard', (string)$crawler->filter('form.setup-form')->attr('class'));
    }

    public function testAnEmptyPoolShowsInTheLastStep(): void
    {
        $token = $this->tokenFromPage('/quiz/new', 'form.setup-form input[name="_token"]');

        $crawler = $this->client->request('POST', '/quiz', ['_token' => $token, 'source' => 'certificationy', 'mode' => 'exam', 'categories' => ['symfony:Bundles']]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertCount(1, $crawler->filter('[data-wizard-server-error]'));
        self::assertCount(1, $crawler->filter('#setup-step-4 [data-wizard-server-error]'));
        self::assertStringStartsWith('An exam leaves out legacy and outdated questions.', $crawler->filter('[data-wizard-setup-hint]')->text());
        self::assertSame(['1', '2'], $crawler->filter('[data-wizard-setup-hint] a[data-wizard-return]')->extract(['data-wizard-goto']));
        self::assertSame('4', $crawler->filter('form.setup-form')->attr('data-wizard-first-step'));
        self::assertCount(0, $crawler->filter('[data-timed-error]'));
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM attempt'));
    }

    public function testTheSetupPageOpensWithTheLastTrainingOrExamSetup(): void
    {
        $this->startQuiz(['source' => 'certificationy', 'mode' => 'exam', 'categories' => ['symfony:Forms'], 'length' => '5']);
        $this->startQuiz(['mode' => 'timed_exam']);

        $crawler = $this->client->request('GET', '/quiz/new');
        $form = $crawler->filter('form.setup-form');

        self::assertSame('4', $form->attr('data-wizard-first-step'));
        self::assertSame(['setup-step-4'], $form->filter('section.wizard-step.is-current-step')->extract(['id']));
        self::assertCount(1, $form->filter('[data-wizard-summary] [data-wizard-last-setup]'));
        self::assertSame('exam', $form->filter('input[name="mode"][checked]')->attr('value'));
        self::assertSame('certificationy', $form->filter('input[name="source"][checked]')->attr('value'));
        self::assertSame(['symfony:Forms'], $form->filter('input[name="categories[]"][checked]')->extract(['value']));
        self::assertSame('symfony', $form->filter('input[name="scope"][checked]')->attr('value'));
        self::assertSame('75', $this->checkedLength($form));
        self::assertSame('false', $form->filter('[data-wizard-length]')->attr('data-length-picked'));
    }

    public function testALastSetupWhoseCategoriesAreGoneFallsBackToTheDefaults(): void
    {
        $this->startQuiz(['source' => 'certificationy', 'mode' => 'exam', 'categories' => ['symfony:Forms'], 'length' => '5']);
        $this->connection->executeStatement("UPDATE question SET retired_at = '2026-01-01 00:00:00' WHERE category = 'Forms'");

        $crawler = $this->client->request('GET', '/quiz/new');
        $form = $crawler->filter('form.setup-form');

        self::assertSame('1', $form->attr('data-wizard-first-step'));
        self::assertCount(0, $form->filter('[data-wizard-last-setup]'));
        self::assertSame('training', $form->filter('input[name="mode"][checked]')->attr('value'));
        self::assertSame('all', $form->filter('input[name="source"][checked]')->attr('value'));
    }

    public function testTheLastSetupLetsADefaultLengthFollowTheSetup(): void
    {
        $attemptId = $this->startQuiz(['source' => 'all', 'scope' => 'symfony', 'mode' => 'training', 'categories' => ['symfony:Forms'], 'length' => '10']);

        $crawler = $this->client->request('GET', '/quiz/new');

        self::assertSame(10, $this->attemptRow($attemptId)['length']);
        self::assertSame('all', $crawler->filter('input[name="source"][checked]')->attr('value'));
        self::assertSame('10', $this->checkedLength($crawler));
        self::assertSame('false', $crawler->filter('[data-wizard-length]')->attr('data-length-picked'));
    }

    public function testATimedExamThatCannotStartShowsItsErrorAtTheTimedExamWithTheDefaultSetup(): void
    {
        $token = $this->tokenFromPage('/quiz/new', '.timed-offer form.timed-start input[name="_token"]');
        $this->connection->executeStatement("UPDATE question SET retired_at = '2026-01-01 00:00:00'");

        $crawler = $this->client->request('POST', '/quiz', ['_token' => $token, 'mode' => 'timed_exam']);
        $form = $crawler->filter('form.setup-form');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(['No question matches this setup.'], $crawler->filter('.timed-offer [data-timed-error]')->extract(['_text']));
        self::assertSame(['-1'], $crawler->filter('.timed-offer [data-timed-error]')->extract(['tabindex']));
        self::assertCount(0, $form->filter('[data-wizard-server-error]'));
        self::assertCount(0, $form->filter('[data-wizard-setup-hint]'));
        self::assertSame('1', $form->attr('data-wizard-first-step'));
        self::assertSame('training', $form->filter('input[name="mode"][checked]')->attr('value'));
        self::assertSame('all', $form->filter('input[name="source"][checked]')->attr('value'));
        self::assertSame('symfony', $form->filter('input[name="scope"][checked]')->attr('value'));
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM attempt'));
    }

    public function testATimedExamThatCannotStartKeepsTheLastSetupInTheWizard(): void
    {
        $this->startQuiz(self::EXAM_SYMFONY + ['length' => '5']);
        $token = $this->tokenFromPage('/quiz/new', '.timed-offer form.timed-start input[name="_token"]');
        $this->connection->executeStatement("UPDATE question SET retired_at = '2026-01-01 00:00:00'");

        $crawler = $this->client->request('POST', '/quiz', ['_token' => $token, 'mode' => 'timed_exam']);
        $form = $crawler->filter('form.setup-form');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertCount(1, $crawler->filter('.timed-offer [data-timed-error]'));
        self::assertSame('4', $form->attr('data-wizard-first-step'));
        self::assertCount(1, $form->filter('[data-wizard-last-setup]'));
        self::assertSame('exam', $form->filter('input[name="mode"][checked]')->attr('value'));
        self::assertSame('simulator', $form->filter('input[name="source"][checked]')->attr('value'));
    }

    /**
     * @param array<string, string|list<string>> $fields
     */
    #[DataProvider('firstStepsOfErrors')]
    public function testTheWizardOpensAtTheFirstStepWithAnError(array $fields, string $expected): void
    {
        $token = $this->tokenFromPage('/quiz/new', 'form.setup-form input[name="_token"]');

        $crawler = $this->client->request('POST', '/quiz', ['_token' => $token] + $fields);
        $form = $crawler->filter('form.setup-form');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame($expected, $form->attr('data-wizard-first-step'));
        self::assertSame(["setup-step-{$expected}"], $form->filter('section.wizard-step.is-current-step')->extract(['id']));
    }

    /**
     * @return iterable<string, array{array<string, string|list<string>>, string}>
     */
    public static function firstStepsOfErrors(): iterable
    {
        $firstStep = (string)QuizSetupOptions::FIRST_STEP;
        $sourceStep = (string)QuizSetupOptions::SOURCE_STEP;
        $scopeStep = (string)QuizSetupOptions::SCOPE_STEP;
        $summaryStep = (string)QuizSetupOptions::SUMMARY_STEP;

        yield 'mode and length' => [['source' => 'simulator', 'scope' => 'symfony', 'length' => 'ten'], $firstStep];
        yield 'categories' => [['source' => 'certificationy', 'mode' => 'training'], $sourceStep];
        yield 'scope' => [['source' => 'simulator', 'mode' => 'training'], $scopeStep];
        yield 'length' => [['source' => 'simulator', 'scope' => 'symfony', 'mode' => 'training', 'length' => '500'], $summaryStep];
    }

    public function testTheLastSetupPrefillsTheDefaultLength(): void
    {
        $this->seedSimulatorForms(30);
        $attemptId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '40']);

        $crawler = $this->client->request('GET', '/quiz/new');

        self::assertSame(40, $this->attemptRow($attemptId)['length']);
        self::assertSame('simulator', $crawler->filter('input[name="source"][checked]')->attr('value'));
        self::assertSame('10', $this->checkedLength($crawler));
        self::assertSame('false', $crawler->filter('[data-wizard-length]')->attr('data-length-picked'));
    }

    #[DataProvider('lengthsOfRefusedSetups')]
    public function testARefusedSetupKeepsOnlyAPresetOtherThanItsDefault(string $length, string $expected, string $isPicked): void
    {
        $token = $this->tokenFromPage('/quiz/new', 'form.setup-form input[name="_token"]');
        $fields = ['_token' => $token, 'source' => 'certificationy', 'mode' => 'exam', 'length' => $length];

        $crawler = $this->client->request('POST', '/quiz', $fields);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(['Tick at least one certificationy category.'], $crawler->filter('[data-wizard-server-error]')->extract(['_text']));
        self::assertSame($expected, $this->checkedLength($crawler));
        self::assertSame($isPicked, $crawler->filter('[data-wizard-length]')->attr('data-length-picked'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function lengthsOfRefusedSetups(): iterable
    {
        yield 'another preset' => ['40', '40', 'true'];
        yield 'the training default' => ['10', '10', 'true'];
        yield 'the exam default' => ['75', '75', 'false'];
        yield 'none' => ['', '75', 'false'];
    }

    public function testTheLastSetupIgnoresAnotherUsersNewerAttempt(): void
    {
        $this->startQuiz(['source' => 'certificationy', 'mode' => 'exam', 'categories' => ['symfony:Forms']]);
        $this->logIn('other');
        $this->startQuiz(self::TRAINING_SYMFONY);
        $this->logIn();

        $crawler = $this->client->request('GET', '/quiz/new');

        self::assertSame('exam', $crawler->filter('input[name="mode"][checked]')->attr('value'));
        self::assertSame('certificationy', $crawler->filter('input[name="source"][checked]')->attr('value'));
    }

    public function testQuestionShowsCheckboxesWithNoAnswerCountAndNoVerdict(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);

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
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);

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
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);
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
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);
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
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);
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
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);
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
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);

        $crawler = $this->client->request('GET', '/quiz/q/1');

        self::assertCount(0, $crawler->filter('.explanation'));
    }

    public function testAllBanksTakeEveryBankByScopeAndTheTickedCategories(): void
    {
        $symfony = $this->startQuiz(['source' => 'all', 'scope' => 'symfony', 'mode' => 'training', 'categories' => ['symfony:Forms'], 'length' => '75']);
        $banks = $this->connection->fetchFirstColumn('SELECT q.bank FROM attempt_item i JOIN question q ON q.id = i.question_id WHERE i.attempt_id = ?', [$symfony]);

        self::assertCount(14 + 3 + 2, $banks);
        self::assertCount(2, array_keys($banks, Bank::Sf8->value, strict: true));
        self::assertCount(0, array_keys($banks, Bank::Private->value, strict: true));

        $php = $this->startQuiz(['source' => 'all', 'scope' => 'php', 'mode' => 'training', 'categories' => ['symfony:Forms'], 'length' => '75']);
        $phpBanks = $this->connection->fetchFirstColumn('SELECT q.bank FROM attempt_item i JOIN question q ON q.id = i.question_id WHERE i.attempt_id = ?', [$php]);

        self::assertCount(3 + 1 + 4, $phpBanks);
        self::assertCount(1, array_keys($phpBanks, Bank::Private->value, strict: true));
    }

    public function testTrainingAnswerCannotBeChangedOnceGiven(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);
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
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);

        $this->answer(1, []);

        self::assertResponseRedirects('/quiz/q/1');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Tick at least one answer.');
        self::assertNull($this->itemRow(1)['selected_keys']);
    }

    public function testAnswerKeyOfAnotherQuestionIsRefused(): void
    {
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);

        $this->answer(1, $this->correctKeys(2));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertNull($this->itemRow(1)['selected_keys']);
    }

    public function testTrainingFinishCountsOnlyTheAnsweredItemsAndOpensTheReview(): void
    {
        $attemptId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);
        $this->answer(1, $this->correctKeys(1));
        $crawler = $this->client->followRedirect();

        $this->client->submit($crawler->filter('.quiz-controls form')->first()->form());

        self::assertResponseRedirects("/attempts/{$attemptId}");
        $attempt = $this->attemptRow($attemptId);
        self::assertSame('finished', $attempt['status']);
        self::assertSame(1, $attempt['scored_count']);
        self::assertSame(1, $attempt['correct_count']);
        $review = $this->client->followRedirect();
        self::assertCount(5, $review->filter('.item-review'));
        self::assertSame(0, $this->countActive());
        $this->client->request('GET', '/quiz/q/1');
        self::assertResponseRedirects('/quiz/new');
    }

    public function testExamHidesVerdictsKeepsFlagsAndCountsUnansweredAsWrong(): void
    {
        $attemptId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '5']);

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
        self::assertSame(5, $attempt['scored_count']);
        self::assertSame(1, $attempt['correct_count']);
        $review = $this->client->followRedirect();
        self::assertSelectorTextContains('.pass-line', 'Pass line 70% (unofficial)');
        self::assertSame(['Correct', 'Wrong', 'Not answered', 'Not answered', 'Not answered'], $review->filter('.verdict')->each(static fn (Crawler $node): string => $node->text()));
        self::assertCount(count($this->correctKeys(3)), $review->filter('article.verdict-unanswered')->eq(0)->filter('.mark-missed'));
        self::assertCount(1, $review->filter('.flag-mark'));
    }

    public function testExamClearsAnAnswerWhenNoBoxIsTicked(): void
    {
        $this->startQuiz(self::EXAM_SYMFONY + ['length' => '5']);
        $this->answer(1, $this->correctKeys(1), ['go' => 'stay']);
        self::assertNotNull($this->itemRow(1)['selected_keys']);

        $this->answer(1, [], ['go' => 'stay']);

        self::assertResponseRedirects('/quiz/q/1');
        self::assertNull($this->itemRow(1)['selected_keys']);
    }

    public function testExamLeavesLegacyQuestionsOutAndTrainingKeepsThem(): void
    {
        $examId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '75']);
        $trainingId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '75']);

        self::assertSame(12, $this->attemptRow($examId)['length']);
        self::assertSame(14, $this->attemptRow($trainingId)['length']);
        self::assertSame('abandoned', $this->attemptRow($examId)['status']);
    }

    public function testExamPrefersQuestionsNoAttemptHasAnswered(): void
    {
        $firstId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '20']);

        for ($position = 1; $position <= 10; ++$position) {
            $this->answer($position, $this->wrongKeys($position), ['go' => 'next']);
        }

        $unanswered = $this->connection->fetchFirstColumn('SELECT question_id FROM attempt_item WHERE attempt_id = ? AND answered_at IS NULL ORDER BY question_id', [$firstId]);
        $secondId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '5']);
        $picked = $this->connection->fetchFirstColumn('SELECT question_id FROM attempt_item WHERE attempt_id = ? ORDER BY question_id', [$secondId]);

        self::assertSame('abandoned', $this->attemptRow($firstId)['status']);
        self::assertCount(2, $unanswered);
        self::assertCount(5, $picked);

        foreach ($unanswered as $questionId) {
            self::assertContains($questionId, $picked);
        }
    }

    public function testAttemptListHidesTheScoreOfAnOpenExam(): void
    {
        $examId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '5']);
        $this->answer(1, $this->correctKeys(1), ['go' => 'next']);
        self::assertSame(1, $this->attemptRow($examId)['correct_count']);

        $crawler = $this->client->request('GET', '/attempts');

        self::assertResponseIsSuccessful();
        self::assertSame('–', $crawler->filter('tr.attempt-row .attempt-score')->text());
    }

    public function testFormsOfAReplacedAttemptChangeNothing(): void
    {
        $oldId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '5']);
        $oldPage = $this->client->request('GET', '/quiz/q/1');
        $answerFields = $this->hiddenFields($oldPage, 'form.question-form');
        $abandonFields = $this->hiddenFields($oldPage, 'form[action="/quiz/abandon"]');
        $newId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);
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
        $attemptId = $this->startQuiz(['source' => 'both', 'scope' => 'symfony', 'mode' => 'training', 'categories' => ['symfony:Forms'], 'length' => '75']);

        $texts = $this->connection->fetchFirstColumn('SELECT q.text FROM attempt_item i JOIN question q ON q.id = i.question_id WHERE i.attempt_id = ?', [$attemptId]);

        self::assertCount(14 + 3, $texts);
        self::assertCount(1, array_keys($texts, self::SHARED_TEXT, strict: true));
    }

    public function testCertificationyTakesOnlyTheTickedCategories(): void
    {
        $formsOnly = $this->startQuiz(['source' => 'certificationy', 'mode' => 'training', 'categories' => ['symfony:Forms'], 'length' => '75']);
        $withBundles = $this->startQuiz(['source' => 'certificationy', 'mode' => 'training', 'categories' => ['symfony:Forms', 'symfony:Bundles'], 'length' => '75']);

        self::assertSame(4, $this->attemptRow($formsOnly)['length']);
        self::assertSame(6, $this->attemptRow($withBundles)['length']);
    }

    public function testInvalidSetupShowsTheFormAgainAndStartsNothing(): void
    {
        $crawler = $this->client->request('GET', '/quiz/new');
        $token = $crawler->filter('form.setup-form input[name="_token"]')->attr('value');

        $this->client->request('POST', '/quiz', ['_token' => $token, 'source' => 'certificationy', 'mode' => 'training', 'length' => '500']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#setup-step-2 .alert-error', 'Tick at least one certificationy category.');
        self::assertSelectorTextContains('#setup-step-4 .alert-error', 'Choose one of the offered lengths.');
        self::assertNull($this->checkedLength($this->client->getCrawler()));
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM attempt'));
    }

    #[DataProvider('lengthsThatAreNoPreset')]
    public function testTheSetupFormRefusesALengthThatIsNoPreset(string $length): void
    {
        $token = $this->tokenFromPage('/quiz/new', 'form.setup-form input[name="_token"]');

        $crawler = $this->client->request('POST', '/quiz', ['_token' => $token] + self::TRAINING_SYMFONY + ['length' => $length]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(['Choose one of the offered lengths.'], $crawler->filter('#setup-step-4 fieldset[data-wizard-length] [data-wizard-server-error]')->extract(['_text']));
        self::assertCount(1, $crawler->filter('[data-wizard-server-error]'));
        self::assertSame('4', $crawler->filter('form.setup-form')->attr('data-wizard-first-step'));
        self::assertSame('training', $crawler->filter('input[name="mode"][checked]')->attr('value'));
        self::assertNull($this->checkedLength($crawler));
        self::assertSame('true', $crawler->filter('[data-wizard-length]')->attr('data-length-picked'));
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM attempt'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function lengthsThatAreNoPreset(): iterable
    {
        yield 'between two presets' => ['17'];
        yield 'above every preset' => ['500'];
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('defaultPresetsOfRefusedSetups')]
    public function testARefusedSetupWithNoLengthChecksItsDefaultPreset(array $fields, string $expected): void
    {
        $token = $this->tokenFromPage('/quiz/new', 'form.setup-form input[name="_token"]');

        $crawler = $this->client->request('POST', '/quiz', ['_token' => $token, 'length' => ''] + $fields);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame($expected, $this->checkedLength($crawler));
        self::assertSame('false', $crawler->filter('[data-wizard-length]')->attr('data-length-picked'));
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function defaultPresetsOfRefusedSetups(): iterable
    {
        yield 'training' => [['source' => 'simulator', 'mode' => 'training'], '10'];
        yield 'exam' => [['source' => 'simulator', 'mode' => 'exam'], '75'];
        yield 'mixed with the simulator and no mode' => [['source' => 'simulator', 'scope' => 'mixed'], '75'];
        yield 'mixed without the simulator' => [['source' => 'certificationy', 'scope' => 'mixed', 'mode' => 'training'], '10'];
    }

    public function testAnEmptyLengthStartsTheDefault(): void
    {
        $attemptId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '']);

        self::assertSame(10, $this->attemptRow($attemptId)['length']);
    }

    public function testAbandonClosesTheAttemptAndForgetsIt(): void
    {
        $attemptId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);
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
        $attemptId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);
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
        $ownId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);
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
        $this->client->request('POST', '/quiz', self::TRAINING_SYMFONY + ['length' => '5']);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM attempt'));

        $attemptId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);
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
        $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);

        foreach (['/quiz', '/quiz/finish', '/quiz/abandon', '/quiz/resume'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED, $path);
        }
    }

    public function testGetNeverWrites(): void
    {
        $finishedId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '5']);
        $this->answer(1, $this->correctKeys(1), ['go' => 'finish']);
        $activeId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);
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
        $finishedId = $this->startQuiz(self::TRAINING_SYMFONY + ['length' => '5']);
        $controls = $this->client->request('GET', '/quiz/q/1');
        $this->client->request('POST', '/quiz/finish', $this->hiddenFields($controls, 'form[action="/quiz/finish"]'));
        $activeId = $this->startQuiz(self::EXAM_SYMFONY + ['length' => '5']);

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

    private function seedSimulatorForms(int $count): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        for ($index = 1; $index <= $count; ++$index) {
            $entityManager->persist($this->makeQuestion("sf-extra{$index}", bank: Bank::Simulator));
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

    private function checkedLength(Crawler $crawler): ?string
    {
        $checked = $crawler->filter('input[name="length"][checked]');

        return (0 === $checked->count()) ? null : $checked->attr('value');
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

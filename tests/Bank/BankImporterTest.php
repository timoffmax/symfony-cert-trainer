<?php

declare(strict_types=1);

namespace App\Tests\Bank;

use App\Bank\BankFolders;
use App\Bank\BankImporter;
use App\Bank\ImportReport;
use App\Entity\Question;
use App\Entity\QuestionFix;
use App\Enum\Bank;
use App\Enum\FixStatus;
use App\Enum\Pack;
use App\Enum\Track;
use App\Fix\FixInput;
use App\Fix\FixSaver;
use App\Repository\QuestionRepository;
use App\Tests\AttemptFactoryTrait;
use App\Tests\DatabaseReadTrait;
use App\Tests\MigratedDatabaseTrait;
use App\Tests\TempDirectoryTrait;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use UnexpectedValueException;

final class BankImporterTest extends KernelTestCase
{
    use AttemptFactoryTrait;
    use ClockSensitiveTrait;
    use DatabaseReadTrait;
    use MigratedDatabaseTrait;
    use TempDirectoryTrait;

    private const string REAL_BANKS = __DIR__ . '/../../banks';

    private const string NO_PRIVATE_BANKS = __DIR__ . '/../Fixtures/no-private-banks';

    private const string NOW = '2026-12-07 10:00:00';

    private Connection $connection;

    private string $fixtureBanks;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->connection = $this->resetDatabase($kernel);
        self::mockTime(new DateTimeImmutable(self::NOW));
        $this->fixtureBanks = $this->createTempDirectory('banks');
        mkdir("{$this->fixtureBanks}/certificationy-symfony");
        file_put_contents("{$this->fixtureBanks}/certificationy-symfony/SOURCE", "repo x\nversion 9.9\n");
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory($this->fixtureBanks);
        parent::tearDown();
    }

    public function testImportsTheCommittedBanks(): void
    {
        $reports = $this->importRealBanks();

        self::assertSame(671, $reports[Pack::Simulator->value]->insertedCount);
        self::assertSame(233, $reports[Pack::CertificationySymfony->value]->insertedCount);
        self::assertSame(87, $reports[Pack::CertificationyPhp->value]->insertedCount);
        self::assertSame(1268, $reports[Pack::Sf8->value]->insertedCount);
        self::assertSame(24, $reports[Pack::Sf8->value]->outOfScopeCount);
        self::assertSame(421, $reports[Pack::Manonlamarre->value]->insertedCount);
        self::assertSame(0, $reports[Pack::Manonlamarre->value]->duplicateCount);
        self::assertSame(2, $reports[Pack::Manonlamarre->value]->invalidCount);
        self::assertSame(134, $reports[Pack::Merlin->value]->insertedCount);
        self::assertSame(1, $reports[Pack::Merlin->value]->invalidCount);
        self::assertSame(313, $reports[Pack::CertTrainer->value]->insertedCount);
        self::assertArrayNotHasKey(Pack::Private->value, $reports);
        self::assertSame(402, $this->countRows(Bank::Simulator, Track::Symfony));
        self::assertSame(269, $this->countRows(Bank::Simulator, Track::Php));
        self::assertSame(320, $this->countRows(Bank::Certificationy, Track::Symfony) + $this->countRows(Bank::Certificationy, Track::Php));
        self::assertSame(7, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM bank_import'));
        $explained = $this->fetchInt($this->connection, "SELECT COUNT(*) FROM question WHERE bank = 'sf8' AND explanation IS NOT NULL");
        self::assertSame(1268, $explained);
        self::assertSame(1, $this->fetchInt($this->connection, "SELECT COUNT(*) FROM question WHERE stable_key = 'sf8:ROUT-CONFIG-01'"));
    }

    public function testSecondImportOfTheSameFilesChangesNothing(): void
    {
        $this->importRealBanks();
        $before = $this->snapshot();
        $this->entityManager()->clear();

        $reports = $this->importRealBanks();

        foreach ($reports as $report) {
            self::assertSame(0, $report->changeCount(), $report->pack->value);
            self::assertSame($report->questionCount, $report->unchangedCount);
        }

        self::assertSame($before, $this->snapshot());
    }

    public function testIfChangedSkipsAPackWhoseFilesDidNotChange(): void
    {
        $this->writeYaml('a.yml', 'Forms', [['Q one?', [['Yes', true], ['No', false]]]]);
        $this->importFixture();

        $skipped = $this->importFixture(ifChanged: true);

        self::assertTrue($skipped->isSkipped);
        $this->writeYaml('a.yml', 'Forms', [['Q one?', [['Yes', true], ['No', false]]], ['Q two?', [['A', true]]]]);
        $changed = $this->importFixture(ifChanged: true);
        self::assertFalse($changed->isSkipped);
        self::assertSame(1, $changed->insertedCount);
    }

    public function testDryRunWritesNothing(): void
    {
        $reports = self::getContainer()->get(BankImporter::class)->import([Pack::Simulator], $this->folders(self::REAL_BANKS), ifChanged: false, dryRun: true);
        $report = $reports[0];

        self::assertTrue($report->isDryRun);
        self::assertSame(671, $report->insertedCount);
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM question'));
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM bank_import'));
    }

    public function testRetiresAMissingQuestionAndRevivesItWhenItReturns(): void
    {
        $both = [['Q one?', [['Yes', true], ['No', false]]], ['Q two?', [['A', true], ['B', false]]]];
        $this->writeYaml('a.yml', 'Forms', $both);
        $this->importFixture();
        $idBefore = $this->questionByText('Q two?')->getId();

        $this->writeYaml('a.yml', 'Forms', [$both[0]]);
        $retireReport = $this->importFixture();

        self::assertSame(1, $retireReport->retiredCount);
        self::assertSame(1, $retireReport->changeCount());
        $retired = $this->questionByText('Q two?');
        self::assertSame($idBefore, $retired->getId());
        self::assertSame(self::NOW, $retired->getRetiredAt()?->format('Y-m-d H:i:s'));
        self::assertFalse($this->questionByText('Q one?')->isRetired());

        $this->writeYaml('a.yml', 'Forms', $both);
        $reviveReport = $this->importFixture();

        self::assertSame(1, $reviveReport->revivedCount);
        self::assertSame(1, $reviveReport->changeCount());
        $revived = $this->questionByText('Q two?');
        self::assertSame($idBefore, $revived->getId());
        self::assertFalse($revived->isRetired());
        self::assertSame(2, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM question'));
    }

    public function testAnswerReorderKeepsKeysContentHashAndFix(): void
    {
        $this->writeYaml('a.yml', 'Forms', [['Pick?', [['Alpha', true], ['Beta', false], ['Gamma', true]]]]);
        $this->importFixture();
        $question = $this->questionByText('Pick?');
        $keysBefore = $this->keysByText($question);
        $hashBefore = $question->getContentHash();
        $fix = new QuestionFix($question, FixStatus::Overridden, [$keysBefore['Beta']], note: 'Beta is right', docUrl: null, now: new DateTimeImmutable(self::NOW));
        $this->entityManager()->persist($fix);
        $this->entityManager()->flush();
        $fixRowBefore = $this->connection->fetchAssociative('SELECT * FROM question_fix');

        $this->writeYaml('a.yml', 'Forms', [['Pick?', [['Gamma', true], ['Alpha', true], ['Beta', false]]]]);
        $report = $this->importFixture();

        self::assertSame(1, $report->updatedCount);
        $reordered = $this->questionByText('Pick?');
        self::assertSame($keysBefore, $this->keysByText($reordered));
        self::assertSame(['A', 'B', 'C'], array_column($reordered->getAnswers(), 'label'));
        self::assertSame(['Gamma', 'Alpha', 'Beta'], array_column($reordered->getAnswers(), 'text'));
        self::assertSame($hashBefore, $reordered->getContentHash());
        self::assertSame($fixRowBefore, $this->connection->fetchAssociative('SELECT * FROM question_fix'));
        $storedFix = $this->entityManager()->getRepository(QuestionFix::class)->findOneBy([]);
        self::assertFalse($storedFix?->isStale());
    }

    public function testAnswersThatDifferOnlyInCaseKeepTheirKeysWhenReordered(): void
    {
        $this->writeYaml('a.yml', 'Forms', [['Valid?', [['myMethod();', true], ['MyMethod();', false]]]]);
        $this->importFixture();
        $question = $this->questionByText('Valid?');
        $keysBefore = $this->keysByText($question);
        $hashBefore = $question->getContentHash();

        $this->writeYaml('a.yml', 'Forms', [['Valid?', [['MyMethod();', false], ['myMethod();', true]]]]);
        $this->importFixture();

        $reordered = $this->questionByText('Valid?');
        self::assertNotSame($keysBefore['myMethod();'], $keysBefore['MyMethod();']);
        self::assertSame($keysBefore, $this->keysByText($reordered));
        self::assertSame($hashBefore, $reordered->getContentHash());
        $correctKeys = array_column(array_filter($reordered->getAnswers(), static fn (array $answer): bool => $answer['correct']), 'key');
        self::assertSame([$keysBefore['myMethod();']], $correctKeys);
    }

    public function testEditedQuestionTextRetiresTheOldRowAndListsItsFixUnderNeedsReview(): void
    {
        $this->writeYaml('a.yml', 'Forms', [['Pick?', [['Alpha', true], ['Beta', false]]]]);
        $this->importFixture();
        $question = $this->questionByText('Pick?');
        $fix = new QuestionFix($question, FixStatus::Excluded, [], note: null, docUrl: null, now: new DateTimeImmutable(self::NOW));
        $this->entityManager()->persist($fix);
        $this->entityManager()->flush();
        $fixRepository = $this->entityManager()->getRepository(QuestionFix::class);
        self::assertSame([], $fixRepository->findNeedsReview());

        $this->writeYaml('a.yml', 'Forms', [['Pick one?', [['Alpha', true], ['Beta', false]]]]);
        $this->importFixture();
        $this->entityManager()->clear();
        $fixRepository = $this->entityManager()->getRepository(QuestionFix::class);

        $needsReview = $fixRepository->findNeedsReview();
        self::assertCount(1, $needsReview);
        self::assertTrue($needsReview[0]->getQuestion()->isRetired());
        self::assertSame('Pick?', $needsReview[0]->getQuestion()->getText());
        self::assertSame([], $fixRepository->findStale());
    }

    public function testChangedAnswerTextMakesTheFixStale(): void
    {
        $this->writeYaml('a.yml', 'Forms', [['Pick?', [['Alpha', true], ['Beta', false]]]]);
        $this->importFixture();
        $question = $this->questionByText('Pick?');
        $fix = new QuestionFix($question, FixStatus::Disputed, [], note: null, docUrl: null, now: new DateTimeImmutable(self::NOW));
        $this->entityManager()->persist($fix);
        $this->entityManager()->flush();

        $this->writeYaml('a.yml', 'Forms', [['Pick?', [['Alpha', true], ['Beta!', false]]]]);
        $this->importFixture();

        $storedFix = $this->entityManager()->getRepository(QuestionFix::class)->findOneBy([]);
        self::assertTrue($storedFix?->isStale());
    }

    public function testFixGoneStaleStopsCountingInPastAttemptsAndCountsAgainOnceSaved(): void
    {
        $this->writeYaml('a.yml', 'Forms', [['Pick?', [['Alpha', true], ['Beta', false]]]]);
        $this->importFixture();
        $question = $this->questionByText('Pick?');
        $keys = $this->keysByText($question);
        $attempt = $this->storeAttempt($this->entityManager(), [[$question, [$keys['Beta']]]]);
        self::getContainer()->get(FixSaver::class)->save($question, new FixInput(FixStatus::Overridden, [$keys['Beta']], null, null));
        self::assertSame(['1', '1'], $this->attemptTotals($attempt->getId()));

        $this->writeYaml('a.yml', 'Forms', [['Pick?', [['Alpha', true], ['Beta', false], ['Gamma', false]]]]);
        $this->importFixture();

        self::assertSame(['0', '0'], $this->attemptTotals($attempt->getId()));
        $item = $this->fetchRow($this->connection, 'SELECT is_correct, was_scored FROM attempt_item');
        self::assertSame([0, 0], [$this->intCell($item, 'is_correct'), $this->intCell($item, 'was_scored')]);

        $question = $this->questionByText('Pick?');
        self::getContainer()->get(FixSaver::class)->save($question, new FixInput(FixStatus::Overridden, [$keys['Beta']], null, null));

        self::assertSame(['1', '1'], $this->attemptTotals($attempt->getId()));
    }

    public function testRepeatedTextsGetNumberedKeys(): void
    {
        $this->writeYaml('a.yml', 'Forms', [
            ['Same?', [['Yes', true], ['  Yes ', false], ['YES', false], ['No', false]]],
            ['same?', [['A', true]]],
        ]);

        $report = $this->importFixture();

        self::assertSame(2, $report->insertedCount);
        $rows = $this->connection->fetchFirstColumn('SELECT stable_key FROM question ORDER BY id');
        $firstKey = $rows[0] ?? null;
        self::assertIsString($firstKey);
        self::assertMatchesRegularExpression('/^certificationy:symfony:[0-9a-f]{40}$/', $firstKey);
        self::assertSame("{$firstKey}#2", $rows[1] ?? null);
        $keys = array_column($this->questionByKey($firstKey)->getAnswers(), 'key');
        self::assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $keys[0]);
        self::assertSame(["{$keys[0]}#2"], [$keys[1]]);
        self::assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $keys[2]);
        self::assertNotSame($keys[0], $keys[2]);
        self::assertNotSame($keys[0], $keys[3]);
        $this->entityManager()->clear();
        self::assertSame(0, $this->importFixture()->changeCount());
    }

    public function testUnmappedCategoryWritesNothing(): void
    {
        $this->writeYaml('a.yml', 'Forms', [['Fine?', [['Yes', true]]]]);
        $this->writeYaml('b.yml', 'Cooking', [['Soup?', [['Yes', true]]]]);

        try {
            $this->importFixture();
            self::fail('The import accepted an unmapped category.');
        } catch (UnexpectedValueException $exception) {
            self::assertStringContainsString('"Cooking"', $exception->getMessage());
        }

        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM question'));
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM bank_import'));
    }

    public function testKeepsShuffleFlagAndMapsTopic(): void
    {
        $this->writeYaml('a.yml', 'HTTP Cache', [['Cache?', [['Yes', true]]]], shuffle: false);

        $this->importFixture();

        $question = $this->questionByText('Cache?');
        self::assertFalse($question->isShuffleAnswers());
        self::assertSame('legacy', $question->getRelevance()->value);
        self::assertSame('miscellaneous', $question->getExamTopic()->value);
    }

    /**
     * @return array<string, ImportReport>
     */
    private function importRealBanks(): array
    {
        $reports = self::getContainer()->get(BankImporter::class)->import(Pack::cases(), $this->folders(self::REAL_BANKS), ifChanged: false, dryRun: false);
        $result = [];

        foreach ($reports as $report) {
            $result[$report->pack->value] = $report;
        }

        return $result;
    }

    private function importFixture(bool $ifChanged = false): ImportReport
    {
        $this->entityManager()->clear();

        $reports = self::getContainer()->get(BankImporter::class)->import(
            [Pack::CertificationySymfony],
            $this->folders($this->fixtureBanks),
            ifChanged: $ifChanged,
            dryRun: false,
        );

        return $reports[0];
    }

    private function folders(string $publicDirectory): BankFolders
    {
        return new BankFolders($publicDirectory, self::NO_PRIVATE_BANKS);
    }

    /**
     * @param list<array{string, list<array{string, bool}>}> $questions
     */
    private function writeYaml(string $file, string $category, array $questions, bool $shuffle = true): void
    {
        $lines = ["category: '{$category}'", 'questions:'];

        foreach ($questions as [$text, $answers]) {
            $lines[] = '    -';
            $lines[] = "        question: '{$text}'";

            if (false === $shuffle) {
                $lines[] = '        shuffle: false';
            }

            $lines[] = '        answers:';

            foreach ($answers as [$value, $correct]) {
                $correctText = $correct ? 'true' : 'false';
                $lines[] = "            - {value: '{$value}', correct: {$correctText}}";
            }
        }

        $yaml = implode("\n", $lines);
        file_put_contents("{$this->fixtureBanks}/certificationy-symfony/{$file}", "{$yaml}\n");
    }

    private function questionByText(string $text): Question
    {
        $this->entityManager()->clear();
        $question = self::getContainer()->get(QuestionRepository::class)->findOneBy(['text' => $text]);
        self::assertInstanceOf(Question::class, $question);

        return $question;
    }

    private function questionByKey(string $stableKey): Question
    {
        $question = self::getContainer()->get(QuestionRepository::class)->findOneBy(['stableKey' => $stableKey]);
        self::assertInstanceOf(Question::class, $question);

        return $question;
    }

    /**
     * @return array<string, string>
     */
    private function keysByText(Question $question): array
    {
        $result = array_column($question->getAnswers(), 'key', 'text');
        ksort($result);

        return $result;
    }

    private function countRows(Bank $bank, Track $track): int
    {
        return $this->fetchInt(
            $this->connection,
            'SELECT COUNT(*) FROM question WHERE bank = ? AND track = ? AND retired_at IS NULL',
            [$bank->value, $track->value],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function snapshot(): array
    {
        return $this->connection->fetchAllAssociative('SELECT * FROM question ORDER BY id');
    }

    /**
     * @return array{string, string} scored and correct counts as SQLite returns them
     */
    private function attemptTotals(?int $attemptId): array
    {
        $row = $this->fetchRow($this->connection, 'SELECT scored_count, correct_count FROM attempt WHERE id = ?', [$attemptId]);
        $scoredCount = $this->intCell($row, 'scored_count');
        $correctCount = $this->intCell($row, 'correct_count');

        return ["{$scoredCount}", "{$correctCount}"];
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Bank;

use App\Bank\BankFolders;
use App\Bank\BankImporter;
use App\Bank\ImportReport;
use App\Bank\SkippedFolder;
use App\Entity\Question;
use App\Enum\Bank;
use App\Enum\ExamTopic;
use App\Enum\Pack;
use App\Enum\Track;
use App\Repository\QuestionRepository;
use App\Tests\DatabaseReadTrait;
use App\Tests\MigratedDatabaseTrait;
use App\Tests\TempDirectoryTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class BankImporterPacksTest extends KernelTestCase
{
    use DatabaseReadTrait;
    use MigratedDatabaseTrait;
    use TempDirectoryTrait;

    private const string FIXTURES = __DIR__ . '/../Fixtures/banks';

    private const array PACKS = [Pack::CertificationySymfony, Pack::Sf8, Pack::Private];

    private Connection $connection;

    private string $banks;

    private string $private;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->connection = $this->resetDatabase($kernel);
        $this->banks = $this->createTempDirectory('banks');
        $this->private = $this->createTempDirectory('private');
        mkdir("{$this->banks}/certificationy-symfony");
        file_put_contents("{$this->banks}/certificationy-symfony/SOURCE", "version 1\n");
        $this->writeCertificationy('Which class is the route attribute?');
        mkdir("{$this->banks}/sf8");
        file_put_contents("{$this->banks}/sf8/SOURCE", "version 2026-08-29\n");
        copy(self::FIXTURES . '/categories/routing.yml', "{$this->banks}/sf8/routing.yml");
        mkdir("{$this->private}/mine");
        file_put_contents("{$this->private}/mine/SOURCE", "version 3\nformat choices-json\n");
        copy(self::FIXTURES . '/choices/routing.json', "{$this->private}/mine/routing.json");
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory($this->banks);
        $this->removeTempDirectory($this->private);
        parent::tearDown();
    }

    public function testCertificationyCopyIsKeptByANewerPack(): void
    {
        $reports = $this->import();

        self::assertSame(0, $reports[Pack::Sf8->value]->duplicateCount);
        self::assertSame(2, $reports[Pack::Sf8->value]->insertedCount);
        self::assertSame(1, $reports[Pack::Sf8->value]->outOfScopeCount);
        self::assertSame(1, $reports[Pack::Sf8->value]->invalidCount);
        self::assertSame(['sf8:ROUT-01', 'sf8:ROUT-03'], $this->stableKeys(Bank::Sf8));
        self::assertSame(1, $this->fetchInt($this->connection, "SELECT COUNT(*) FROM question WHERE bank = 'certificationy'"));
    }

    public function testQuestionOfAnEarlierTrackPickedPackIsLeftOutAndCounted(): void
    {
        $this->copySf8TextIntoPrivate();

        $reports = $this->import();

        self::assertSame(1, $reports[Pack::Private->value]->duplicateCount);
        self::assertSame(1, $reports[Pack::Private->value]->insertedCount);
        self::assertSame(['private:mine:routing-02'], $this->stableKeys(Bank::Private));
    }

    public function testChangedEarlierPackImportsTheLaterPackAgainWithIfChanged(): void
    {
        $this->copySf8TextIntoPrivate();
        $this->import();
        $unchanged = $this->import(ifChanged: true);

        self::assertTrue($unchanged[Pack::Private->value]->isSkipped);

        $this->writeCertificationy('Another question?');
        $afterCertificationy = $this->import(ifChanged: true);

        self::assertTrue($afterCertificationy[Pack::Sf8->value]->isSkipped);
        self::assertTrue($afterCertificationy[Pack::Private->value]->isSkipped);

        $yaml = (string)file_get_contents("{$this->banks}/sf8/routing.yml");
        file_put_contents("{$this->banks}/sf8/routing.yml", str_replace('The first matching route wins.', 'The last route wins.', $yaml));
        $reports = $this->import(ifChanged: true);

        self::assertFalse($reports[Pack::Private->value]->isSkipped);
        self::assertSame(1, $reports[Pack::Private->value]->insertedCount);
        self::assertSame(0, $reports[Pack::Private->value]->duplicateCount);
        self::assertSame(['private:mine:routing-01', 'private:mine:routing-02'], $this->stableKeys(Bank::Private));
    }

    public function testStoresTheExplanationAndTheDocLinkWithItsFragment(): void
    {
        $this->writeCertificationy('Another question?');
        $this->import();

        $question = $this->question('sf8:ROUT-01');
        self::assertSame("The attribute is `#[Route]` in the Attribute namespace.\nThe <b>Annotation</b> alias is gone.", $question->getExplanation());
        self::assertSame('https://symfony.com/doc/8.0/routing.html#creating-routes-as-attributes', $question->getDocUrl());
        self::assertSame(ExamTopic::Routing, $question->getExamTopic());
        self::assertNull($this->question('sf8:ROUT-03')->getHelp());
    }

    public function testChangedExplanationUpdatesTheRow(): void
    {
        $this->import();
        $yaml = (string)file_get_contents("{$this->banks}/sf8/routing.yml");
        file_put_contents("{$this->banks}/sf8/routing.yml", str_replace('Routes match in order.', 'Routes match in declaration order.', $yaml));

        $reports = $this->import();

        self::assertSame(1, $reports[Pack::Sf8->value]->updatedCount);
        self::assertSame('Routes match in declaration order.', $this->question('sf8:ROUT-03')->getExplanation());
    }

    public function testImportsThePrivatePackUnderItsFolderName(): void
    {
        $reports = $this->import();

        $report = $reports[Pack::Private->value];
        self::assertSame('mine 3', $report->version);
        self::assertSame(2, $report->insertedCount);
        self::assertSame(1, $report->invalidCount);
        self::assertSame(['private:mine:routing-01', 'private:mine:routing-02'], $this->stableKeys(Bank::Private));
        self::assertSame('Attributes are enough.', $this->question('private:mine:routing-01')->getExplanation());
    }

    public function testTopicFileMovedToAnotherTrackUpdatesTheRowsOnce(): void
    {
        $this->import();
        rename("{$this->private}/mine/routing.json", "{$this->private}/mine/php.json");

        $moved = $this->import();
        $again = $this->import();

        self::assertSame(2, $moved[Pack::Private->value]->updatedCount);
        self::assertSame(0, $again[Pack::Private->value]->updatedCount);
        self::assertSame(2, $again[Pack::Private->value]->unchangedCount);
        $question = $this->question('private:mine:routing-01');
        self::assertSame(Track::Php, $question->getTrack());
        self::assertSame(ExamTopic::Php, $question->getExamTopic());
    }

    public function testUnreadablePrivateFolderIsReportedAndKeepsItsRows(): void
    {
        $this->import();
        file_put_contents("{$this->private}/mine/SOURCE", "version 4\nformat xml\n");

        $reports = $this->import();

        $report = $reports[Pack::Private->value];
        self::assertSame('mine skipped', $report->version);
        self::assertCount(1, $report->skippedFolders);
        self::assertSame('mine', $report->skippedFolders[0]->name);
        self::assertSame(0, $report->retiredCount);
        self::assertSame(['private:mine:routing-01', 'private:mine:routing-02'], $this->stableKeys(Bank::Private));
    }

    public function testPrivateFolderWithATextThatIsNotUtf8IsSkippedAndTheImportGoesOn(): void
    {
        mkdir("{$this->private}/binary");
        file_put_contents("{$this->private}/binary/SOURCE", "version 1\nformat categories-yaml\n");
        $yaml = "categories:\n  - name: 'Routing'\n    questions:\n      - id: 'BIN-01'\n        question: !!binary /w==\n        answers:\n          - { value: 'One', correct: true }\n";
        file_put_contents("{$this->private}/binary/routing.yml", $yaml);

        $reports = $this->import();

        $report = $reports[Pack::Private->value];
        self::assertSame('binary skipped, mine 3', $report->version);
        self::assertSame('binary', $report->skippedFolders[0]->name);
        self::assertSame(2, $report->insertedCount);
        self::assertSame(['private:mine:routing-01', 'private:mine:routing-02'], $this->stableKeys(Bank::Private));
    }

    public function testPrivateFolderWithAnUnreadableFileIsSkippedAndTheImportGoesOn(): void
    {
        $this->copyMineTo('locked');
        chmod("{$this->private}/locked/routing.json", 0o000);

        if (is_readable("{$this->private}/locked/routing.json")) {
            self::markTestSkipped('This user reads every file (root).');
        }

        try {
            $reports = $this->import();
        } finally {
            chmod("{$this->private}/locked/routing.json", 0o600);
        }

        $report = $reports[Pack::Private->value];
        self::assertSame('locked skipped, mine 3', $report->version);
        self::assertStringContainsString('Cannot read', $report->skippedFolders[0]->reason);
        self::assertSame(['private:mine:routing-01', 'private:mine:routing-02'], $this->stableKeys(Bank::Private));
    }

    public function testPrivateIdsThatCouldGiveTheSameKeyAreSkippedInsteadOfFailingTheInsert(): void
    {
        $this->writePrivateChoices('a', ['b:c']);
        $this->writePrivateChoices('a:b', ['c']);
        $this->writePrivateChoices('twice', ['x', 'x']);
        $this->writePrivateChoices('marked', ['x', 'x#2']);

        $reports = $this->import();

        $report = $reports[Pack::Private->value];
        $skipped = array_map(static fn (SkippedFolder $folder): string => $folder->name, $report->skippedFolders);
        self::assertSame(['a', 'a:b', 'marked', 'twice'], $skipped);
        self::assertSame(['private:mine:routing-01', 'private:mine:routing-02'], $this->stableKeys(Bank::Private));
    }

    public function testPrivateFolderCopyOfAnEarlierFolderIsLeftOutAndCounted(): void
    {
        $this->copyMineTo('zz-copy');

        $reports = $this->import();

        $report = $reports[Pack::Private->value];
        self::assertSame('mine 3, zz-copy 3', $report->version);
        self::assertSame(2, $report->duplicateCount);
        self::assertSame(2, $report->insertedCount);
        self::assertSame(['private:mine:routing-01', 'private:mine:routing-02'], $this->stableKeys(Bank::Private));
    }

    public function testMissingPrivateFolderIsSkippedAndKeepsTheImportedRows(): void
    {
        $this->import();

        $reports = $this->import(privateDirectory: "{$this->private}/gone");

        self::assertArrayNotHasKey(Pack::Private->value, $reports);
        self::assertCount(2, $reports);
        $live = $this->fetchInt($this->connection, "SELECT COUNT(*) FROM question WHERE bank = 'private' AND retired_at IS NULL");
        self::assertSame(2, $live);
    }

    public function testDryRunCountsTheLeftOutQuestionsToo(): void
    {
        $this->copySf8TextIntoPrivate();

        $reports = $this->import(dryRun: true);

        self::assertTrue($reports[Pack::Private->value]->isDryRun);
        self::assertSame(1, $reports[Pack::Private->value]->duplicateCount);
        self::assertSame(0, $this->fetchInt($this->connection, 'SELECT COUNT(*) FROM question'));
    }

    /**
     * @return array<string, ImportReport>
     */
    private function import(bool $ifChanged = false, bool $dryRun = false, ?string $privateDirectory = null): array
    {
        $this->entityManager()->clear();
        $folders = new BankFolders($this->banks, $privateDirectory ?? $this->private);
        $reports = self::getContainer()->get(BankImporter::class)->import(self::PACKS, $folders, ifChanged: $ifChanged, dryRun: $dryRun);
        $result = [];

        foreach ($reports as $report) {
            $result[$report->pack->value] = $report;
        }

        return $result;
    }

    private function writeCertificationy(string $text): void
    {
        $yaml = "category: 'Routing'\nquestions:\n    -\n        question: '{$text}'\n        answers:\n            - {value: 'Route', correct: true}\n";
        file_put_contents("{$this->banks}/certificationy-symfony/routing.yml", $yaml);
    }

    private function copySf8TextIntoPrivate(): void
    {
        $json = (string)file_get_contents("{$this->private}/mine/routing.json");
        file_put_contents("{$this->private}/mine/routing.json", str_replace('Attribute routes need a YAML copy.', 'The first matching route wins.', $json));
    }

    private function copyMineTo(string $folder): void
    {
        mkdir("{$this->private}/{$folder}");
        copy("{$this->private}/mine/SOURCE", "{$this->private}/{$folder}/SOURCE");
        copy("{$this->private}/mine/routing.json", "{$this->private}/{$folder}/routing.json");
    }

    /**
     * @param list<string> $ids
     */
    private function writePrivateChoices(string $folder, array $ids): void
    {
        $entries = [];

        foreach ($ids as $index => $id) {
            $entries[] = ['id' => $id, 'type' => 'single', 'stem' => "Question {$index} of {$folder}?", 'choices' => ['Yes', 'No'], 'correct' => [0]];
        }

        mkdir("{$this->private}/{$folder}");
        file_put_contents("{$this->private}/{$folder}/SOURCE", "version 1\nformat choices-json\n");
        file_put_contents("{$this->private}/{$folder}/routing.json", json_encode($entries, JSON_THROW_ON_ERROR));
    }

    /**
     * @return list<string>
     */
    private function stableKeys(Bank $bank): array
    {
        $keys = $this->connection->fetchFirstColumn('SELECT stable_key FROM question WHERE bank = ? AND retired_at IS NULL ORDER BY stable_key', [$bank->value]);

        return array_values(array_filter($keys, is_string(...)));
    }

    private function question(string $stableKey): Question
    {
        $this->entityManager()->clear();
        $question = self::getContainer()->get(QuestionRepository::class)->findOneBy(['stableKey' => $stableKey]);
        self::assertInstanceOf(Question::class, $question);

        return $question;
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}

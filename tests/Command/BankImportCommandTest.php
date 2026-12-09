<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Bank\BankImporter;
use App\Command\BankImportCommand;
use App\Tests\MigratedDatabaseTrait;
use App\Tests\TempDirectoryTrait;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;

final class BankImportCommandTest extends KernelTestCase
{
    use MigratedDatabaseTrait;
    use TempDirectoryTrait;

    private const string BANKS = __DIR__ . '/../../banks';

    public function testImportsThenSkipsWithIfChanged(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        $display = $tester->getDisplay();
        self::assertStringContainsString('simulator 0.0.1: 671 questions, 671 inserted, 0 updated, 0 retired, 0 revived', $display);
        self::assertStringContainsString('certificationy-symfony 1.6.1: 233 questions, 233 inserted', $display);
        self::assertStringContainsString('certificationy-php 1.5: 87 questions, 87 inserted', $display);
        self::assertStringContainsString('sf8 2026-08-29: 1268 questions, 1268 inserted, 0 updated, 0 retired, 0 revived; left out: 0 duplicate, 24 out of scope, 0 invalid', $display);
        self::assertStringContainsString('manonlamarre 2024-05-13: 421 questions, 421 inserted, 0 updated, 0 retired, 0 revived; left out: 0 duplicate, 0 out of scope, 2 invalid', $display);
        self::assertStringContainsString('t-merlin 2025-04-15: 134 questions, 134 inserted', $display);
        self::assertStringContainsString('cert-trainer 2026-12-09: 313 questions, 313 inserted', $display);
        self::assertStringNotContainsString('private', $display);

        self::assertSame(Command::SUCCESS, $tester->execute(['--if-changed' => true]));
        self::assertSame(7, substr_count($tester->getDisplay(), 'unchanged since the last import: skipped'));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame(7, substr_count($tester->getDisplay(), '0 inserted, 0 updated, 0 retired, 0 revived'));
    }

    public function testDryRunSaysSoAndWritesNothing(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['--dry-run' => true]));

        self::assertSame(7, substr_count($tester->getDisplay(), '(dry run, nothing written)'));
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $count = $connection->fetchOne('SELECT COUNT(*) FROM question');
        self::assertIsNumeric($count);
        self::assertSame(0, (int)$count);
    }

    public function testNamesAPrivateFolderItSkipped(): void
    {
        $this->tester();
        $private = $this->createTempDirectory('private');
        mkdir("{$private}/broken");
        file_put_contents("{$private}/broken/SOURCE", "version 1\nformat xml\n");
        $command = new BankImportCommand(self::getContainer()->get(BankImporter::class), self::BANKS, $private);
        $output = new BufferedOutput();

        try {
            $exitCode = $command($output, ifChanged: false, dryRun: true);
        } finally {
            $this->removeTempDirectory($private);
        }

        self::assertSame(Command::SUCCESS, $exitCode);
        $display = $output->fetch();
        self::assertStringContainsString('private broken skipped: 0 questions', $display);
        self::assertStringContainsString('private: skipped the folder broken: ', $display);
        self::assertStringContainsString('names the unknown format "xml"', $display);
    }

    public function testASkipReasonWithConsoleMarkupIsPrintedAsText(): void
    {
        $this->tester();
        $private = $this->createTempDirectory('private');
        mkdir("{$private}/broken");
        file_put_contents("{$private}/broken/SOURCE", "version 1\nformat <fg=nope>\n");
        $command = new BankImportCommand(self::getContainer()->get(BankImporter::class), self::BANKS, $private);
        $output = new BufferedOutput();

        try {
            $exitCode = $command($output, ifChanged: false, dryRun: true);
        } finally {
            $this->removeTempDirectory($private);
        }

        self::assertSame(Command::SUCCESS, $exitCode);
        $display = $output->fetch();
        self::assertStringContainsString('<fg=nope>', $display);
        self::assertStringNotContainsString('\\<fg=nope>', $display);
    }

    private function tester(): CommandTester
    {
        $kernel = self::bootKernel();
        $this->resetDatabase($kernel);
        $application = new Application($kernel);

        return new CommandTester($application->find('app:bank:import'));
    }
}

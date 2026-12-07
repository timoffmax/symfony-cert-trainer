<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Tests\MigratedDatabaseTrait;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class BankImportCommandTest extends KernelTestCase
{
    use MigratedDatabaseTrait;

    public function testImportsThenSkipsWithIfChanged(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        $display = $tester->getDisplay();
        self::assertStringContainsString('simulator 0.0.1: 671 questions, 671 inserted, 0 updated, 0 retired, 0 revived', $display);
        self::assertStringContainsString('certificationy-symfony 1.6.1: 233 questions, 233 inserted', $display);
        self::assertStringContainsString('certificationy-php 1.5: 87 questions, 87 inserted', $display);

        self::assertSame(Command::SUCCESS, $tester->execute(['--if-changed' => true]));
        self::assertSame(3, substr_count($tester->getDisplay(), 'unchanged since the last import: skipped'));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame(3, substr_count($tester->getDisplay(), '0 inserted, 0 updated, 0 retired, 0 revived'));
    }

    public function testDryRunSaysSoAndWritesNothing(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['--dry-run' => true]));

        self::assertSame(3, substr_count($tester->getDisplay(), '(dry run, nothing written)'));
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $count = $connection->fetchOne('SELECT COUNT(*) FROM question');
        self::assertIsNumeric($count);
        self::assertSame(0, (int)$count);
    }

    private function tester(): CommandTester
    {
        $kernel = self::bootKernel();
        $this->resetDatabase($kernel);
        $application = new Application($kernel);

        return new CommandTester($application->find('app:bank:import'));
    }
}

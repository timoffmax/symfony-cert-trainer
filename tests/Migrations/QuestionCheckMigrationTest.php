<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use App\Doctrine\DbValue;
use App\Migrations\Version20261208113321;
use App\Tests\DatabaseReadTrait;
use App\Tests\TempDirectoryTrait;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Runs the question_check migration up and down on its own SQLite file that holds a question and an attempt.
 */
final class QuestionCheckMigrationTest extends KernelTestCase
{
    use DatabaseReadTrait;
    use MigrationRunnerTrait;
    use TempDirectoryTrait;

    private const string DATABASE_URL = 'DATABASE_URL';

    private const string BEFORE = Version20261208113321::class;

    private const string QUESTION_SQL = "INSERT INTO question (stable_key, bank, track, category, exam_topic, relevance, text, answers, shuffle_answers, content_hash) VALUES ('simulator:symfony:one', 'simulator', 'symfony', 'Forms', 'forms', 'current', 'Text', '[]', 1, 'hash')";

    private const string CHECK_SQL = "INSERT INTO question_check (content_hash, trust, verdict, suggested_keys, explanation, evidence, checked_on, question_id) VALUES ('hash', 90, 'correct', '[]', 'Fine.', '[]', '2026-12-08', ?)";

    private string $savedUrl = '';

    private string $directory = '';

    protected function setUp(): void
    {
        $this->savedUrl = DbValue::toString($_SERVER[self::DATABASE_URL]);
        $this->directory = $this->createTempDirectory('checks-migration');
        $url = "sqlite:///{$this->directory}/checks.sqlite";
        $_SERVER[self::DATABASE_URL] = $url;
        $_ENV[self::DATABASE_URL] = $url;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $_SERVER[self::DATABASE_URL] = $this->savedUrl;
        $_ENV[self::DATABASE_URL] = $this->savedUrl;
        $this->removeTempDirectory($this->directory);
    }

    public function testAddsTheTableBesideTheStoredRowsAndDropsItAgain(): void
    {
        $kernel = self::bootKernel();
        $this->migrate($kernel, self::BEFORE);
        $connection = $this->connection($kernel);
        $connection->executeStatement(self::QUESTION_SQL);
        $questionsBefore = $connection->fetchAllAssociative('SELECT * FROM question');

        $this->migrate($kernel, 'latest');

        self::assertSame($questionsBefore, $connection->fetchAllAssociative('SELECT * FROM question'));
        $connection->executeStatement(self::CHECK_SQL, [1]);
        self::assertSame(1, $this->fetchInt($connection, 'SELECT COUNT(*) FROM question_check'));
        $secondCheckError = '';

        try {
            $connection->executeStatement(self::CHECK_SQL, [1]);
        } catch (UniqueConstraintViolationException $exception) {
            $secondCheckError = $exception->getMessage();
        }

        self::assertStringContainsString('UNIQUE', $secondCheckError);
        self::ensureKernelShutdown();
        $downKernel = self::bootKernel();
        $this->migrate($downKernel, self::BEFORE);
        $downConnection = $this->connection($downKernel);
        self::assertSame([], $downConnection->fetchAllAssociative("SELECT name FROM sqlite_master WHERE name = 'question_check'"));
        self::assertSame($questionsBefore, $downConnection->fetchAllAssociative('SELECT * FROM question'));
    }
}

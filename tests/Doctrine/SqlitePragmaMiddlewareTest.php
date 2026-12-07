<?php

declare(strict_types=1);

namespace App\Tests\Doctrine;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SqlitePragmaMiddlewareTest extends KernelTestCase
{
    private const int SYNCHRONOUS_NORMAL = 1;

    public function testConnectionHasThePragmas(): void
    {
        static::bootKernel();
        $connection = static::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        self::assertSame('wal', $connection->fetchOne('PRAGMA journal_mode'));
        self::assertSame(1, (int)$connection->fetchOne('PRAGMA foreign_keys'));
        self::assertSame(5000, (int)$connection->fetchOne('PRAGMA busy_timeout'));
        self::assertSame(self::SYNCHRONOUS_NORMAL, (int)$connection->fetchOne('PRAGMA synchronous'));
    }

    public function testTestDatabaseIsATempFile(): void
    {
        static::bootKernel();
        $connection = static::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        $path = (string)$connection->fetchOne('SELECT file FROM pragma_database_list WHERE name = ?', ['main']);

        self::assertStringStartsWith(sys_get_temp_dir(), $path);
    }
}

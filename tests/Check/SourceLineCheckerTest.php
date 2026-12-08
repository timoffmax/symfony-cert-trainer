<?php

declare(strict_types=1);

namespace App\Tests\Check;

use App\Check\SourceLineChecker;
use App\Check\SourceLines;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SourceLineCheckerTest extends TestCase
{
    private const string SOURCE = __DIR__ . '/../Fixtures/symfony-source';

    private const string README = 'src/Symfony/Component/Clock/README.md';

    /**
     * @return iterable<string, array{SourceLines, string|null}>
     */
    public static function lines(): iterable
    {
        yield 'first lines' => [new SourceLines(self::README, 1, 3), null];
        yield 'the open last line' => [new SourceLines(self::README, 6, 6), null];
        yield 'past the end' => [new SourceLines(self::README, 5, 7), 'src/Symfony/Component/Clock/README.md has 6 lines, fewer than line 7'];
        yield 'missing file' => [new SourceLines('src/Symfony/Component/Clock/Clock.php', 1, 1), 'src/Symfony/Component/Clock/Clock.php is not in the source checkout'];
        yield 'a folder' => [new SourceLines('src/Symfony/Component/Clock', 1, 1), 'src/Symfony/Component/Clock is not in the source checkout'];
        yield 'outside the checkout' => [new SourceLines('../symfony-docs/index.rst', 1, 1), '../symfony-docs/index.rst is not in the source checkout'];
    }

    #[DataProvider('lines')]
    public function testChecksTheFileAndTheLinesInTheCheckout(SourceLines $lines, ?string $problem): void
    {
        self::assertSame($problem, new SourceLineChecker()->problem($lines, self::SOURCE));
    }
}

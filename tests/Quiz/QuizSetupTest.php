<?php

declare(strict_types=1);

namespace App\Tests\Quiz;

use App\Quiz\QuizSetup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuizSetupTest extends TestCase
{
    #[DataProvider('postedLengths')]
    public function testPresetOfReturnsOnlyAnOfferedPreset(string $value, ?int $expected): void
    {
        self::assertSame($expected, QuizSetup::presetOf($value));
    }

    /**
     * @return iterable<string, array{string, int|null}>
     */
    public static function postedLengths(): iterable
    {
        yield 'the smallest preset' => ['5', 5];
        yield 'the long default' => ['75', 75];
        yield 'empty' => ['', null];
        yield 'between two presets' => ['17', null];
        yield 'a preset with a leading zero' => ['05', null];
        yield 'a preset with a space' => [' 10', null];
        yield 'a word' => ['ten', null];
    }
}

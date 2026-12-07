<?php

declare(strict_types=1);

namespace App\Tests\Bank;

use App\Bank\Simulator\PhpArrayParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class PhpArrayParserTest extends TestCase
{
    public function testParsesNestedArraysWithKeysAndTrailingCommas(): void
    {
        $code = <<<'PHP'
            <?php
            // a comment
            return [
                [
                    'text' => 'Which one?',
                    'answers' => ['A' => 'one', 'B' => 'two',],
                    'correctAnswers' => [0 => 'A', 3 => 'B'],
                    'flag' => true,
                    'none' => null,
                    'count' => 42,
                ],
                [],
            ];
            PHP;

        $result = new PhpArrayParser()->parse($code);

        self::assertSame(
            [
                [
                    'text' => 'Which one?',
                    'answers' => ['A' => 'one', 'B' => 'two'],
                    'correctAnswers' => [0 => 'A', 3 => 'B'],
                    'flag' => true,
                    'none' => null,
                    'count' => 42,
                ],
                [],
            ],
            $result,
        );
    }

    public function testDecodesSingleQuotedEscapes(): void
    {
        $code = <<<'PHP'
            <?php return ['use My\\Full\\fn;', 'it\'s', 'C:\path\n'];
            PHP;

        $result = new PhpArrayParser()->parse($code);

        self::assertSame(['use My\Full\fn;', "it's", 'C:\path\n'], $result);
    }

    public function testDecodesDoubleQuotedEscapes(): void
    {
        $code = <<<'PHP'
            <?php return ["a\tb\nc", "\"q\" \\ \$x", "\x41\101\u{e9}", "\d stays"];
            PHP;

        $result = new PhpArrayParser()->parse($code);

        self::assertSame(["a\tb\nc", '"q" \ $x', 'AAé', '\d stays'], $result);
    }

    public function testClosingTagAfterTheReturnIsAccepted(): void
    {
        $result = new PhpArrayParser()->parse("<?php return ['a'];\n?>\n");

        self::assertSame(['a'], $result);
    }

    public function testLeadingZerosOfACodePointAreAllowed(): void
    {
        self::assertSame(['A'], new PhpArrayParser()->parse('<?php return ["\\u{0000000041}"];'));
    }

    public function testHighestCodePointIsDecoded(): void
    {
        $code = <<<'PHP'
            <?php return ["\u{10FFFF}"];
            PHP;

        $result = new PhpArrayParser()->parse($code);

        self::assertSame(["\u{10FFFF}"], $result);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedCode(): iterable
    {
        yield 'include' => ["<?php return include 'x.php';"];
        yield 'function call' => ["<?php return [system('id')];"];
        yield 'variable' => ['<?php return [$x];'];
        yield 'interpolation' => ['<?php return ["a $x"];'];
        yield 'concatenation' => ["<?php return ['a' . 'b'];"];
        yield 'object' => ['<?php return [new Foo()];'];
        yield 'constant' => ['<?php return [PHP_VERSION];'];
        yield 'heredoc' => ["<?php return [<<<EOT\nx\nEOT];"];
        yield 'long array syntax' => ["<?php return array('a');"];
        yield 'code after return' => ["<?php return []; echo 'x';"];
        yield 'inline html first' => ['hi <?php return [];'];
        yield 'no return' => ["<?php ['a'];"];
        yield 'repeated key' => ["<?php return ['a' => 1, 'a' => 2];"];
        yield 'array key' => ['<?php return [[1] => 2];'];
        yield 'missing comma' => ["<?php return ['a' 'b'];"];
        yield 'unclosed array' => ["<?php return ['a',"];
        yield 'negative number' => ['<?php return [-1];'];
        yield 'missing semicolon' => ['<?php return []'];
        yield 'surrogate code point' => ['<?php return ["\\u{D800}"];'];
        yield 'code point above Unicode' => ['<?php return ["\\u{110000}"];'];
        yield 'code point too long for hexdec' => ['<?php return ["\\u{10000000000000041}"];'];
    }

    #[DataProvider('refusedCode')]
    public function testRefusesAnythingOutsideTheAllowlist(string $code): void
    {
        $this->expectException(UnexpectedValueException::class);

        new PhpArrayParser()->parse($code);
    }
}

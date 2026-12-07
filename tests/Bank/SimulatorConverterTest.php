<?php

declare(strict_types=1);

namespace App\Tests\Bank;

use App\Bank\Simulator\PhpArrayParser;
use App\Bank\Simulator\SimulatorConverter;
use App\Tests\TempDirectoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class SimulatorConverterTest extends TestCase
{
    use TempDirectoryTrait;

    private const string SIMULATOR_DIR = __DIR__ . '/../../banks/simulator';

    private string $workDirectory;

    protected function setUp(): void
    {
        $this->workDirectory = $this->createTempDirectory('converter');
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory($this->workDirectory);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function simulatorFiles(): iterable
    {
        yield 'symfony track' => ['sf-questions', 402];
        yield 'php track' => ['php-questions', 269];
    }

    #[DataProvider('simulatorFiles')]
    public function testCommittedJsonMatchesTheConverterOutput(string $name, int $questionCount): void
    {
        $converter = new SimulatorConverter(new PhpArrayParser());
        $directory = self::SIMULATOR_DIR;

        $json = $converter->convert("{$directory}/{$name}.php");

        self::assertSame(file_get_contents("{$directory}/{$name}.json"), $json);
        $document = json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR);
        self::assertCount($questionCount, $document['questions']);
        self::assertSame(hash_file('sha256', "{$directory}/{$name}.php"), $document['sourceSha256']);
    }

    public function testSparseCorrectLabelsBecomeAList(): void
    {
        $path = $this->writePhp(
            "<?php return [['text' => 'T: q', 'answers' => ['A' => 'a', 'B' => 'b', 'C' => 'c'], 'correctAnswers' => [0 => 'A', 2 => 'C']]];",
        );

        $json = (new SimulatorConverter(new PhpArrayParser()))->convert($path);

        $document = json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['A', 'C'], $document['questions'][0]['correctAnswers']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badEntries(): iterable
    {
        yield 'not a list' => ["<?php return ['a' => []];"];
        yield 'missing answers' => ["<?php return [['text' => 'q', 'correctAnswers' => []]];"];
        yield 'unknown key' => ["<?php return [['text' => 'q', 'answers' => ['A' => 'a'], 'correctAnswers' => ['A'], 'x' => 1]];"];
        yield 'unknown correct label' => ["<?php return [['text' => 'q', 'answers' => ['A' => 'a'], 'correctAnswers' => ['B']]];"];
        yield 'list of answers' => ["<?php return [['text' => 'q', 'answers' => ['a'], 'correctAnswers' => []]];"];
        yield 'numeric text' => ["<?php return [['text' => 1, 'answers' => ['A' => 'a'], 'correctAnswers' => []]];"];
    }

    #[DataProvider('badEntries')]
    public function testRefusesAnEntryOfTheWrongShape(string $code): void
    {
        $path = $this->writePhp($code);

        $this->expectException(UnexpectedValueException::class);

        (new SimulatorConverter(new PhpArrayParser()))->convert($path);
    }

    private function writePhp(string $code): string
    {
        $path = "{$this->workDirectory}/questions.php";
        file_put_contents($path, $code);

        return $path;
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Bank;

use App\Bank\Reader\SimulatorJsonReader;
use App\Bank\SourceAnswer;
use App\Bank\SourceQuestion;
use App\Enum\Track;
use App\Tests\TempDirectoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class SimulatorJsonReaderTest extends TestCase
{
    use TempDirectoryTrait;

    private const string SYMFONY_FILE = 'sf-questions.json';

    private const string PHP_FILE = 'php-questions.json';

    private string $directory;

    private SimulatorJsonReader $reader;

    protected function setUp(): void
    {
        $this->directory = $this->createTempDirectory('json-reader');
        $this->reader = new SimulatorJsonReader();
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory($this->directory);
    }

    public function testFilesAreTheSymfonyThenThePhpFile(): void
    {
        $files = $this->reader->files($this->directory);

        self::assertSame(["{$this->directory}/sf-questions.json", "{$this->directory}/php-questions.json"], $files);
    }

    public function testSymfonyQuestionsComeFirstWithTheirTrack(): void
    {
        $this->writeQuestions(self::SYMFONY_FILE, [$this->entry('Forms: sf?')]);
        $this->writeQuestions(self::PHP_FILE, [$this->entry('Arrays: php?')]);

        $questions = $this->reader->read($this->directory);

        $tracks = array_map(static fn (SourceQuestion $question): Track => $question->track, $questions);
        self::assertSame([Track::Symfony, Track::Php], $tracks);
        self::assertTrue($questions[0]->shuffleAnswers);
    }

    public function testCategoryIsTheTopicPrefixOfTheText(): void
    {
        $this->writeQuestions(self::SYMFONY_FILE, [$this->entry('HTTP Cache (ESI): which header?', 'sf-doc/forms.rst')]);
        $this->writeQuestions(self::PHP_FILE, []);

        $questions = $this->reader->read($this->directory);

        self::assertSame('HTTP Cache (ESI)', $questions[0]->category);
        self::assertSame('sf-doc/forms.rst', $questions[0]->docPath);
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function docPathCategories(): iterable
    {
        yield 'forms page' => ['sf-doc/forms.rst', 'Forms'];
        yield 'templates page' => ['sf-doc/templates.rst', 'Twig'];
        yield 'container page' => ['sf-doc/service_container.rst', 'Dependency Injection'];
        yield 'other page' => ['sf-doc/routing.rst', ''];
        yield 'no page' => [null, ''];
    }

    #[DataProvider('docPathCategories')]
    public function testTextWithoutPrefixTakesTheCategoryOfItsDocPage(?string $docPath, string $category): void
    {
        $this->writeQuestions(self::SYMFONY_FILE, [$this->entry('which one is right?', $docPath)]);
        $this->writeQuestions(self::PHP_FILE, []);

        $questions = $this->reader->read($this->directory);

        self::assertSame($category, $questions[0]->category);
    }

    public function testAnswersKeepFileOrderAndAreCorrectByLabel(): void
    {
        $entry = [
            'text' => 'Types: what is it?',
            'answers' => ['A' => 'text', 'B' => 7, 'C' => null, 'D' => 'last'],
            'correctAnswers' => ['D', 'B'],
            'help' => 'Read the manual.',
        ];
        $this->writeQuestions(self::SYMFONY_FILE, [$entry]);
        $this->writeQuestions(self::PHP_FILE, []);

        $questions = $this->reader->read($this->directory);

        $answers = array_map(
            static fn (SourceAnswer $answer): array => [$answer->label, $answer->text, $answer->correct],
            $questions[0]->answers,
        );
        self::assertSame([['A', 'text', false], ['B', '7', true], ['C', '', false], ['D', 'last', true]], $answers);
        self::assertSame('Read the manual.', $questions[0]->help);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenFiles(): iterable
    {
        yield 'no question list' => ['{"source": "sf-questions.php"}', 'has no question list'];
        yield 'questions as an object' => ['{"questions": {"a": 1}}', 'has no question list'];
        yield 'entry not an object' => ['{"questions": ["text"]}', 'holds an entry of the wrong shape'];
        yield 'no text' => ['{"questions": [{"answers": {"A": "a"}, "correctAnswers": ["A"]}]}', 'holds an entry of the wrong shape'];
        yield 'answers as text' => ['{"questions": [{"text": "q", "answers": "a", "correctAnswers": ["A"]}]}', 'holds an entry of the wrong shape'];
        yield 'doc path not text' => ['{"questions": [{"text": "q", "answers": {"A": "a"}, "correctAnswers": ["A"], "linkAtDocumentation": 1}]}', 'holds an entry of the wrong shape'];
        yield 'help not text' => ['{"questions": [{"text": "q", "answers": {"A": "a"}, "correctAnswers": ["A"], "help": []}]}', 'holds an entry of the wrong shape'];
        yield 'answer not text' => ['{"questions": [{"text": "q", "answers": {"A": ["a"]}, "correctAnswers": ["A"]}]}', 'holds an answer that is not text'];
    }

    #[DataProvider('brokenFiles')]
    public function testBrokenFileIsRefusedWithItsPath(string $json, string $message): void
    {
        file_put_contents("{$this->directory}/sf-questions.json", $json);
        $this->writeQuestions(self::PHP_FILE, []);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains("{$this->directory}/sf-questions.json {$message}");

        $this->reader->read($this->directory);
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(string $text, ?string $docPath = null): array
    {
        return [
            'text' => $text,
            'answers' => ['A' => 'yes', 'B' => 'no'],
            'correctAnswers' => ['A'],
            'linkAtDocumentation' => $docPath,
        ];
    }

    /**
     * @param list<array<string, mixed>> $entries
     */
    private function writeQuestions(string $name, array $entries): void
    {
        $json = json_encode(['questions' => $entries], JSON_THROW_ON_ERROR);
        file_put_contents("{$this->directory}/{$name}", $json);
    }
}

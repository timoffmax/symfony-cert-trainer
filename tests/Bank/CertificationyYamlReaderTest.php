<?php

declare(strict_types=1);

namespace App\Tests\Bank;

use App\Bank\Reader\CertificationyYamlReader;
use App\Bank\SourceAnswer;
use App\Enum\Track;
use App\Tests\TempDirectoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class CertificationyYamlReaderTest extends TestCase
{
    use TempDirectoryTrait;

    private const string ONE_QUESTION = <<<'YAML'
        category: Forms
        questions:
            -
                question: 'Which class builds a form?'
                answers:
                    - {value: FormBuilder, correct: true}
                    - {value: FormFactory, correct: false}
                    - {value: FormView, correct: true}
        YAML;

    private string $directory;

    private CertificationyYamlReader $reader;

    protected function setUp(): void
    {
        $this->directory = $this->createTempDirectory('yaml-reader');
        $this->reader = new CertificationyYamlReader();
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory($this->directory);
    }

    public function testFilesAreTheYamlFilesInNameOrder(): void
    {
        $this->writeFile('twig.yml', self::ONE_QUESTION);
        $this->writeFile('forms.yml', self::ONE_QUESTION);
        $this->writeFile('notes.txt', 'not a bank file');

        $files = $this->reader->files($this->directory);

        self::assertSame(["{$this->directory}/forms.yml", "{$this->directory}/twig.yml"], $files);
    }

    public function testQuestionTakesTheTrackAndTheCategoryOfItsFile(): void
    {
        $this->writeFile('forms.yml', self::ONE_QUESTION);

        $questions = $this->reader->read($this->directory, Track::Php);

        self::assertCount(1, $questions);
        self::assertSame(Track::Php, $questions[0]->track);
        self::assertSame('Forms', $questions[0]->category);
        self::assertSame('Which class builds a form?', $questions[0]->text);
        self::assertNull($questions[0]->docPath);
        self::assertNull($questions[0]->help);
    }

    public function testAnswersAreLabelledFromAInFileOrder(): void
    {
        $this->writeFile('forms.yml', self::ONE_QUESTION);

        $questions = $this->reader->read($this->directory, Track::Symfony);

        $answers = array_map(
            static fn (SourceAnswer $answer): array => [$answer->label, $answer->text, $answer->correct],
            $questions[0]->answers,
        );
        self::assertSame([['A', 'FormBuilder', true], ['B', 'FormFactory', false], ['C', 'FormView', true]], $answers);
    }

    public function testUnquotedNumbersAndBooleansBecomeText(): void
    {
        $this->writeFile('numbers.yml', <<<'YAML'
            category: PHP
            questions:
                -
                    question: 'What does it print?'
                    answers:
                        - {value: 42, correct: true}
                        - {value: 1.5, correct: false}
                        - {value: true, correct: false}
                        - {value: false, correct: false}
            YAML);

        $questions = $this->reader->read($this->directory, Track::Php);

        $texts = array_map(static fn (SourceAnswer $answer): string => $answer->text, $questions[0]->answers);
        self::assertSame(['42', '1.5', 'true', 'false'], $texts);
    }

    public function testShuffleIsOnUnlessTheEntryTurnsItOffAndHelpIsKept(): void
    {
        $this->writeFile('forms.yml', <<<'YAML'
            category: Forms
            questions:
                -
                    question: 'First?'
                    answers:
                        - {value: a, correct: true}
                -
                    question: 'Second?'
                    shuffle: false
                    help: 'https://symfony.com/doc/current/forms.html'
                    answers:
                        - {value: a, correct: true}
            YAML);

        $questions = $this->reader->read($this->directory, Track::Symfony);

        self::assertTrue($questions[0]->shuffleAnswers);
        self::assertFalse($questions[1]->shuffleAnswers);
        self::assertSame('https://symfony.com/doc/current/forms.html', $questions[1]->help);
    }

    public function testQuestionsOfEveryFileAreReadInFileNameOrder(): void
    {
        $this->writeFile('b.yml', str_replace('Forms', 'Second', self::ONE_QUESTION));
        $this->writeFile('a.yml', str_replace('Forms', 'First', self::ONE_QUESTION));

        $questions = $this->reader->read($this->directory, Track::Symfony);

        self::assertSame(['First', 'Second'], [$questions[0]->category, $questions[1]->category]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenFiles(): iterable
    {
        yield 'no category' => ["questions: []\n", 'needs a category and a question list'];
        yield 'questions as a mapping' => ["category: Forms\nquestions: {a: 1}\n", 'needs a category and a question list'];
        yield 'not a mapping' => ["- one\n- two\n", 'needs a category and a question list'];
        yield 'no question text' => ["category: Forms\nquestions:\n    - {answers: [{value: a, correct: true}]}\n", 'question 0 has the wrong shape'];
        yield 'no answers' => ["category: Forms\nquestions:\n    - {question: q, answers: []}\n", 'question 0 has the wrong shape'];
        yield 'shuffle not a boolean' => ["category: Forms\nquestions:\n    - {question: q, shuffle: 'no', answers: [{value: a, correct: true}]}\n", 'question 0 has the wrong shape'];
        yield 'help not text' => ["category: Forms\nquestions:\n    - {question: q, help: [1], answers: [{value: a, correct: true}]}\n", 'question 0 has the wrong shape'];
        yield 'correct not a boolean' => ["category: Forms\nquestions:\n    - {question: q, answers: [{value: a, correct: 'yes'}]}\n", 'every answer needs a true or false "correct"'];
        yield 'answer value a list' => ["category: Forms\nquestions:\n    - {question: q, answers: [{value: [a], correct: true}]}\n", 'an answer value must be a scalar'];
        yield 'answer value missing' => ["category: Forms\nquestions:\n    - {question: q, answers: [{correct: true}]}\n", 'an answer value must be a scalar'];
    }

    #[DataProvider('brokenFiles')]
    public function testBrokenFileIsRefusedWithItsPlace(string $yaml, string $message): void
    {
        $this->writeFile('forms.yml', $yaml);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->reader->read($this->directory, Track::Symfony);
    }

    private function writeFile(string $name, string $content): void
    {
        file_put_contents("{$this->directory}/{$name}", $content);
    }
}

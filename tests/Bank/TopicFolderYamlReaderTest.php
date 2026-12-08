<?php

declare(strict_types=1);

namespace App\Tests\Bank;

use App\Bank\Reader\ReaderSupport;
use App\Bank\Reader\TopicFolderYamlReader;
use App\Bank\SourceAnswer;
use App\Bank\SourceTopicMap;
use App\Enum\ExamTopic;
use App\Enum\Track;
use App\Tests\TempDirectoryTrait;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class TopicFolderYamlReaderTest extends TestCase
{
    use TempDirectoryTrait;

    private const string FIXTURE = __DIR__ . '/../Fixtures/banks/topic-folder';

    private TopicFolderYamlReader $reader;

    protected function setUp(): void
    {
        $this->reader = new TopicFolderYamlReader(new ReaderSupport(), new SourceTopicMap());
    }

    public function testFolderGivesTheTopicFileTheCategoryAndUuidTheId(): void
    {
        $result = $this->reader->read(self::FIXTURE);

        self::assertCount(2, $result->questions);
        [$console, $routing] = $result->questions;
        self::assertSame('00000000-0000-0000-0000-000000000003', $console->sourceId);
        self::assertSame(ExamTopic::Console, $console->assignment?->topic);
        self::assertSame('Verbosity levels', $console->category);
        self::assertSame('https://symfony.com/doc/current/console/verbosity.html', $console->docPath);
        self::assertSame('https://symfony.com/doc/current/console/verbosity.html https://symfony.com/doc/current/console.html', $console->help);
        self::assertSame([true, true, false], array_map(static fn (SourceAnswer $answer): bool => $answer->correct, $console->answers));
        self::assertSame(Track::Symfony, $routing->track);
        self::assertSame(ExamTopic::Routing, $routing->assignment?->topic);
        self::assertSame('Router debugging', $routing->category);
        self::assertSame('https://symfony.com/doc/current/routing.html#debugging-routes', $routing->docPath);
        self::assertNull($routing->help);
        self::assertNull($routing->explanation);
    }

    public function testSkipsAndCountsAQuestionWithoutACorrectAnswer(): void
    {
        $result = $this->reader->read(self::FIXTURE);

        self::assertSame(1, $result->invalidCount);
        self::assertSame(0, $result->outOfScopeCount);
    }

    public function testGluedHelpLinksAreSplit(): void
    {
        $directory = $this->createTempDirectory('topic-folder');
        mkdir("{$directory}/templating_with_twig");
        $help = 'https://twig.symfony.com/doc/3.x/tags/if.htmlhttp://php.net/operators';
        file_put_contents("{$directory}/templating_with_twig/twig_syntax.yaml", "questions:\n  - uuid: u1\n    question: 'If?'\n    answers: [{value: a, correct: true}]\n    help: '{$help}'\n");

        try {
            $result = $this->reader->read($directory);
        } finally {
            $this->removeTempDirectory($directory);
        }

        self::assertCount(1, $result->questions);
        self::assertSame('https://twig.symfony.com/doc/3.x/tags/if.html', $result->questions[0]->docPath);
        self::assertSame('https://twig.symfony.com/doc/3.x/tags/if.html http://php.net/operators', $result->questions[0]->help);
    }

    public function testSchemeAfterASlashIsNotSplitAndAnUpperCaseGluedSchemeIs(): void
    {
        $directory = $this->createTempDirectory('topic-folder');
        mkdir("{$directory}/templating_with_twig");
        $help = 'https://web.archive.org/web/2020/https://symfony.com/doc/x.htmlHTTP://php.net/operators';
        file_put_contents("{$directory}/templating_with_twig/twig_syntax.yaml", "questions:\n  - uuid: u1\n    question: 'If?'\n    answers: [{value: a, correct: true}]\n    help: '{$help}'\n");

        try {
            $result = $this->reader->read($directory);
        } finally {
            $this->removeTempDirectory($directory);
        }

        self::assertSame('https://web.archive.org/web/2020/https://symfony.com/doc/x.html', $result->questions[0]->docPath);
        self::assertSame('https://web.archive.org/web/2020/https://symfony.com/doc/x.html HTTP://php.net/operators', $result->questions[0]->help);
    }

    public function testFileWithoutQuestionListFails(): void
    {
        $directory = $this->createTempDirectory('topic-folder');
        mkdir("{$directory}/forms");
        file_put_contents("{$directory}/forms/form_types.yaml", "category: Forms\n");

        try {
            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionMessageIsOrContains('needs a "questions" list');
            $this->reader->read($directory);
        } finally {
            $this->removeTempDirectory($directory);
        }
    }

    public function testEntryWithoutUuidFails(): void
    {
        $directory = $this->createTempDirectory('topic-folder');
        mkdir("{$directory}/forms");
        file_put_contents("{$directory}/forms/form_types.yaml", "questions:\n  - question: 'No uuid?'\n    answers: [{value: a, correct: true}]\n");

        try {
            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionMessageIsOrContains('needs a string uuid and question');
            $this->reader->read($directory);
        } finally {
            $this->removeTempDirectory($directory);
        }
    }
}

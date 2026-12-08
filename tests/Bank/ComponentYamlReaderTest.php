<?php

declare(strict_types=1);

namespace App\Tests\Bank;

use App\Bank\Reader\ComponentYamlReader;
use App\Bank\Reader\ReaderSupport;
use App\Bank\SourceAnswer;
use App\Bank\SourceTopicMap;
use App\Enum\ExamTopic;
use App\Enum\Track;
use App\Tests\TempDirectoryTrait;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class ComponentYamlReaderTest extends TestCase
{
    use TempDirectoryTrait;

    private const string FIXTURE = __DIR__ . '/../Fixtures/banks/component';

    private ComponentYamlReader $reader;

    protected function setUp(): void
    {
        $this->reader = new ComponentYamlReader(new ReaderSupport(), new SourceTopicMap());
    }

    public function testStripsInfoTagsAndPutsTheCodeBelowTheQuestion(): void
    {
        $result = $this->reader->read(self::FIXTURE);

        self::assertCount(2, $result->questions);
        [$interface, $code] = $result->questions;
        self::assertSame('What is the main interface of the Clock component?', $interface->text);
        self::assertSame(['ClockInterface', 'TimeInterface'], array_map(static fn (SourceAnswer $answer): string => $answer->text, $interface->answers));
        self::assertSame("What does this code print?\n\n\$clock = new MockClock('2024-01-01');\necho \$clock->now()->format('Y');", $code->text);
        self::assertSame(['2024', 'An error'], array_map(static fn (SourceAnswer $answer): string => $answer->text, $code->answers));
    }

    public function testComponentGivesTheTopicAndTheFirstLinkTheDoc(): void
    {
        $result = $this->reader->read(self::FIXTURE);

        [$interface, $code] = $result->questions;
        self::assertNull($interface->sourceId);
        self::assertSame(Track::Symfony, $interface->track);
        self::assertSame(ExamTopic::Miscellaneous, $interface->assignment?->topic);
        self::assertSame('Clock', $interface->category);
        self::assertSame('https://symfony.com/doc/current/components/clock.html', $interface->docPath);
        self::assertNull($code->docPath);
    }

    public function testSkipsAndCountsAnEntryWithoutAnswers(): void
    {
        $result = $this->reader->read(self::FIXTURE);

        self::assertSame(1, $result->invalidCount);
    }

    public function testFileThatIsNoListFails(): void
    {
        $directory = $this->createTempDirectory('component');
        mkdir("{$directory}/symfony");
        file_put_contents("{$directory}/symfony/yaml.yaml", "question: 'Not in a list?'\n");

        try {
            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionMessageIsOrContains('needs a question list');
            $this->reader->read($directory);
        } finally {
            $this->removeTempDirectory($directory);
        }
    }

    public function testEntryWithoutQuestionFails(): void
    {
        $directory = $this->createTempDirectory('component');
        mkdir("{$directory}/symfony");
        file_put_contents("{$directory}/symfony/yaml.yaml", "- answers: [{value: a, correct: true}]\n");

        try {
            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionMessageIsOrContains('needs a string question');
            $this->reader->read($directory);
        } finally {
            $this->removeTempDirectory($directory);
        }
    }

    public function testUnknownComponentFails(): void
    {
        $directory = $this->createTempDirectory('component');
        mkdir("{$directory}/symfony");
        file_put_contents("{$directory}/symfony/cooking.yaml", "[]\n");

        try {
            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionMessageIsOrContains('The topic component "symfony/cooking" has no exam topic.');
            $this->reader->read($directory);
        } finally {
            $this->removeTempDirectory($directory);
        }
    }
}

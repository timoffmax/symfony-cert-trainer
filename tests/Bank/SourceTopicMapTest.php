<?php

declare(strict_types=1);

namespace App\Tests\Bank;

use App\Bank\SourceTopicMap;
use App\Enum\ExamTopic;
use App\Enum\Relevance;
use App\Enum\Track;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class SourceTopicMapTest extends TestCase
{
    private const string BANKS = __DIR__ . '/../../banks';

    public function testEveryTopicFileOfTheCommittedBanksIsMapped(): void
    {
        $map = new SourceTopicMap();
        $files = $this->globbed(self::BANKS . '/sf8/*.yml');

        self::assertCount(15, $files);

        foreach ($files as $file) {
            $name = pathinfo($file, PATHINFO_FILENAME);
            self::assertArrayHasKey($name, SourceTopicMap::FILE_TOPICS, $name);
        }

        self::assertSame(ExamTopic::Messenger, $map->fileTopic('messenger')->assignment->topic);
        self::assertSame(Track::Php, $map->fileTopic('php-web-security')->track);
        self::assertSame(Relevance::Legacy, $map->fileTopic('http-caching')->assignment->relevance);
    }

    public function testEveryTopicFolderOfTheCommittedBanksIsMapped(): void
    {
        $folders = $this->globbed(self::BANKS . '/manonlamarre/*', GLOB_ONLYDIR);

        self::assertCount(14, $folders);

        foreach ($folders as $folder) {
            self::assertArrayHasKey(basename($folder), SourceTopicMap::FOLDER_TOPICS, $folder);
        }

        self::assertSame(ExamTopic::Twig, new SourceTopicMap()->folderTopic('templating_with_twig')->assignment->topic);
    }

    public function testEveryComponentOfTheCommittedBanksIsMapped(): void
    {
        $files = $this->globbed(self::BANKS . '/t-merlin/*/*.yaml');

        self::assertCount(38, $files);

        foreach ($files as $file) {
            $name = basename(dirname($file)) . '/' . pathinfo($file, PATHINFO_FILENAME);
            self::assertArrayHasKey($name, SourceTopicMap::COMPONENT_TOPICS, $name);
        }

        self::assertSame(ExamTopic::Messenger, new SourceTopicMap()->componentTopic('symfony/messenger')->assignment->topic);
        self::assertSame(Track::Php, new SourceTopicMap()->componentTopic('php/arrays')->track);
    }

    public function testUnknownFolderFails(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('The topic folder "cooking" has no exam topic.');

        new SourceTopicMap()->folderTopic('cooking');
    }

    public function testFingerprintIsAStableHash(): void
    {
        self::assertSame(new SourceTopicMap()->fingerprint(), new SourceTopicMap()->fingerprint());
        self::assertSame(64, strlen(new SourceTopicMap()->fingerprint()));
    }

    /**
     * @return list<string>
     */
    private function globbed(string $pattern, int $flags = 0): array
    {
        $paths = glob($pattern, $flags);

        return (false === $paths) ? [] : $paths;
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\DocLink;

use App\DocLink\DocLinkEntry;
use App\DocLink\DocLinkMap;
use App\DocLink\DocLinkMapFile;
use App\Enum\DocLinkStatus;
use App\File\AtomicFileWriter;
use App\Tests\TempDirectoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class DocLinkMapFileTest extends TestCase
{
    use TempDirectoryTrait;

    private string $directory;

    private DocLinkMapFile $mapFile;

    protected function setUp(): void
    {
        $this->directory = $this->createTempDirectory('doc-links');
        $this->mapFile = new DocLinkMapFile(new AtomicFileWriter());
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory($this->directory);
    }

    public function testAMissingFileIsAnEmptyMap(): void
    {
        $map = $this->mapFile->load("{$this->directory}/doc-links.json");

        self::assertSame([], $map->entries);
    }

    public function testSaveWritesSortedBlocksWithAFinalLineFeedAndLoadReadsThemBack(): void
    {
        $file = $this->mapFile->path($this->directory);
        $map = new DocLinkMap([
            'sf-doc/routing.rst' => new DocLinkEntry('https://symfony.com/doc/8.2/routing.html', DocLinkStatus::Ok, '2026-12-08'),
            'http://php.net/manual/en/book.json.php' => new DocLinkEntry(null, DocLinkStatus::Unknown, '2026-12-07'),
        ]);

        $this->mapFile->save($file, $map);

        $expected = <<<'JSON'
            {
                "http://php.net/manual/en/book.json.php": {
                    "url": null,
                    "status": "unknown",
                    "checked": "2026-12-07"
                },
                "sf-doc/routing.rst": {
                    "url": "https://symfony.com/doc/8.2/routing.html",
                    "status": "ok",
                    "checked": "2026-12-08"
                }
            }

            JSON;
        self::assertSame("{$this->directory}/doc-links.json", $file);
        self::assertSame($expected, file_get_contents($file));
        self::assertEquals($map->entries['sf-doc/routing.rst'], $this->mapFile->load($file)->find('sf-doc/routing.rst'));
        self::assertSame($map->fingerprint(), $this->mapFile->load($file)->fingerprint());
    }

    public function testAnEmptyMapIsSavedAsAnObject(): void
    {
        $file = $this->mapFile->path($this->directory);

        $this->mapFile->save($file, new DocLinkMap());

        self::assertSame("{}\n", file_get_contents($file));
        self::assertSame([], $this->mapFile->load($file)->entries);
    }

    public function testSaveIntoAMissingFolderFails(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->mapFile->save("{$this->directory}/missing/doc-links.json", new DocLinkMap());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedFiles(): iterable
    {
        yield 'no json' => ['{not json'];
        yield 'a list' => ['[1, 2]'];
        yield 'a missing status' => ['{"a": {"url": null, "checked": "2026-12-08"}}'];
        yield 'an unknown status' => ['{"a": {"url": null, "status": "fine", "checked": "2026-12-08"}}'];
        yield 'an extra field' => ['{"a": {"url": null, "status": "ok", "checked": "2026-12-08", "note": "x"}}'];
        yield 'an http url' => ['{"a": {"url": "http://symfony.com/doc/8.2/x.html", "status": "ok", "checked": "2026-12-08"}}'];
        yield 'another host' => ['{"a": {"url": "https://example.com/x.html", "status": "ok", "checked": "2026-12-08"}}'];
        yield 'a quote in the url' => ['{"a": {"url": "https://symfony.com/doc/8.2/x.html#a\"b", "status": "ok", "checked": "2026-12-08"}}'];
        yield 'a final line feed in the url' => ['{"a": {"url": "https://symfony.com/doc/8.2/x.html\\n", "status": "ok", "checked": "2026-12-08"}}'];
        yield 'no real date' => ['{"a": {"url": null, "status": "ok", "checked": "2026-02-30"}}'];
        yield 'an empty key' => ['{"": {"url": null, "status": "ok", "checked": "2026-12-08"}}'];
    }

    #[DataProvider('malformedFiles')]
    public function testAMalformedFileFails(string $json): void
    {
        $file = "{$this->directory}/doc-links.json";
        file_put_contents($file, $json);

        $this->expectException(UnexpectedValueException::class);

        $this->mapFile->load($file);
    }

    public function testAnUnreadableFileFails(): void
    {
        $file = "{$this->directory}/doc-links.json";
        file_put_contents($file, '{}');
        chmod($file, 0o000);

        try {
            if (is_readable($file)) {
                self::markTestSkipped('This user reads every file (root).');
            }

            $this->expectException(UnexpectedValueException::class);
            $this->mapFile->load($file);
        } finally {
            chmod($file, 0o600);
        }
    }
}

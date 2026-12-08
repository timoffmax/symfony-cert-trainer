<?php

declare(strict_types=1);

namespace App\Tests\Check;

use App\Bank\BankFolders;
use App\Check\CheckEntryParser;
use App\Check\CheckFileReader;
use App\Check\EvidenceUrlRules;
use App\Check\RefusedCheck;
use App\Enum\Pack;
use App\Tests\CheckDataTrait;
use App\Tests\TempDirectoryTrait;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class CheckFileReaderTest extends TestCase
{
    use CheckDataTrait;
    use TempDirectoryTrait;

    private const string HASH = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private string $directory;

    private CheckFileReader $reader;

    protected function setUp(): void
    {
        $this->directory = $this->createTempDirectory('checks');
        $this->reader = new CheckFileReader(new CheckEntryParser(new EvidenceUrlRules()));
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory($this->directory);
    }

    public function testReadsTheUsableEntriesAndNamesTheRefusedOnes(): void
    {
        $file = "{$this->directory}/sf8.json";
        $this->writeChecks($file, [
            'sf8:ROUT-01' => $this->checkEntry(self::HASH),
            'sf8:ROUT-03' => $this->checkEntry(self::HASH, ['trust' => 200]),
            'other:x' => $this->checkEntry(self::HASH),
        ]);

        $checks = $this->reader->read($file, 'sf8:', $this->evidenceDocLinks());

        self::assertSame(['sf8:ROUT-01'], array_keys($checks->entries));
        self::assertSame(['sf8:ROUT-03', 'other:x'], array_map(static fn (RefusedCheck $refused): string => $refused->stableKey, $checks->refused));
        self::assertSame('trust must be a whole number from 0 to 100', $checks->refused[0]->reason);
        self::assertSame(hash_file('sha256', $file), $checks->fingerprint);
    }

    public function testAMissingFileHoldsNoChecksAndAnEmptyObjectIsFine(): void
    {
        $missing = $this->reader->read("{$this->directory}/none.json", 'sf8:', $this->evidenceDocLinks());
        file_put_contents("{$this->directory}/empty.json", '{}');
        $empty = $this->reader->read("{$this->directory}/empty.json", 'sf8:', $this->evidenceDocLinks());

        self::assertSame([], $missing->entries);
        self::assertSame('none', $missing->fingerprint);
        self::assertSame([], $empty->entries);
        self::assertSame([], $this->reader->docEvidenceUrls("{$this->directory}/none.json"));
    }

    public function testAFileThatIsNoJsonObjectFails(): void
    {
        file_put_contents("{$this->directory}/list.json", '[{"a": 1}]');

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('must hold one JSON object of checks by stable key');

        $this->reader->read("{$this->directory}/list.json", 'sf8:', $this->evidenceDocLinks());
    }

    public function testAFileThatIsNoJsonFails(): void
    {
        file_put_contents("{$this->directory}/broken.json", '{"a":');

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('is no valid JSON');

        $this->reader->docEvidenceUrls("{$this->directory}/broken.json");
    }

    public function testAFileAboveTheSizeLimitFailsBeforeItIsRead(): void
    {
        $file = "{$this->directory}/large.json";
        file_put_contents($file, str_repeat(' ', CheckFileReader::MAX_FILE_BYTES + 1));

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('more than the 8388608 that a check file may hold');

        $this->reader->read($file, 'sf8:', $this->evidenceDocLinks());
    }

    public function testAnUnreadableFileFails(): void
    {
        $file = "{$this->directory}/locked.json";
        file_put_contents($file, '{}');
        chmod($file, 0o000);

        try {
            if (is_readable($file)) {
                self::markTestSkipped('This user reads every file (root).');
            }

            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionMessageIsOrContains("Cannot read {$file}.");
            $this->reader->read($file, 'sf8:', $this->evidenceDocLinks());
        } finally {
            chmod($file, 0o600);
        }
    }

    public function testNamesTheCheckFilesOfThePacks(): void
    {
        mkdir("{$this->directory}/mine");
        mkdir("{$this->directory}/.hidden");
        file_put_contents("{$this->directory}/doc-links.json", '{}');
        $folders = new BankFolders('/banks', $this->directory);

        self::assertSame('/banks/checks/sf8.json', $this->reader->publicFile($folders, Pack::Sf8));
        self::assertSame(["{$this->directory}/mine/checks.json" => 'private:mine:'], $this->reader->privateFiles($this->directory));
        self::assertSame([], $this->reader->privateFiles("{$this->directory}/missing"));
    }

    public function testListsTheDocsEvidenceUrlsOfEveryEntryEvenARefusedOne(): void
    {
        $file = "{$this->directory}/sf8.json";
        $this->writeChecks($file, [
            'sf8:ROUT-01' => $this->checkEntry(self::HASH),
            'sf8:ROUT-03' => $this->checkEntry(self::HASH, ['trust' => -1, 'evidence' => [['kind' => 'symfony-docs', 'url' => 'https://symfony.com/doc/8.2/console.html'], ['kind' => 'php-docs', 'url' => 7]]]),
        ]);

        self::assertSame(
            [self::DOCS_EVIDENCE_URL, 'https://www.php.net/manual/en/language.attributes.php', 'https://symfony.com/doc/8.2/console.html'],
            $this->reader->docEvidenceUrls($file),
        );
    }
}

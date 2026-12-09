<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Bank\BankFolders;
use App\Command\DocsCheckLinksCommand;
use App\DocLink\DocLinkChecker;
use App\DocLink\DocLinkCollector;
use App\DocLink\DocLinkMapFile;
use App\DocLink\RstAnchors;
use App\Tests\BankFixtureTrait;
use App\Tests\TempDirectoryTrait;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

final class DocsCheckLinksCommandTest extends KernelTestCase
{
    use BankFixtureTrait;
    use TempDirectoryTrait;

    private const string DOCS = __DIR__ . '/../Fixtures/symfony-docs';

    private const string REAL_MAP = __DIR__ . '/../../banks/doc-links.json';

    private KernelInterface $bootedKernel;

    private BankFolders $folders;

    protected function setUp(): void
    {
        $this->bootedKernel = self::bootKernel();
        $this->folders = $this->createFixtureBanks();
    }

    protected function tearDown(): void
    {
        $this->removeFixtureBanks($this->folders);
        parent::tearDown();
    }

    public function testWritesThePublicAndThePrivateMapAndPrintsTheCounts(): void
    {
        $output = new BufferedOutput();

        $exitCode = $this->command()($output, docsDir: self::DOCS);

        self::assertSame(Command::SUCCESS, $exitCode);
        $publicFile = "{$this->folders->publicDirectory}/doc-links.json";
        $privateFile = "{$this->folders->privateDirectory}/doc-links.json";
        self::assertSame(
            "{$publicFile}: 2 links: 2 ok, 0 redirected, 0 anchor-missing, 0 page-missing, 0 unknown; written\n"
            . "{$privateFile}: 1 links: 0 ok, 0 redirected, 1 anchor-missing, 0 page-missing, 0 unknown; written\n",
            $output->fetch(),
        );
        $public = json_decode((string)file_get_contents($publicFile), associative: true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(
            [
                'https://symfony.com/doc/8.0/routing.html' => ['url' => 'https://symfony.com/doc/8.2/routing.html', 'status' => 'ok', 'checked' => '2026-12-08'],
                'https://symfony.com/doc/8.0/routing.html#creating-routes-as-attributes' => ['url' => 'https://symfony.com/doc/8.2/routing.html#creating-routes-as-attributes', 'status' => 'ok', 'checked' => '2026-12-08'],
            ],
            $public,
        );
        $private = json_decode((string)file_get_contents($privateFile), associative: true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['https://symfony.com/doc/8.0/routing.html#parameters-validation'], array_keys((array)$private));
    }

    public function testAMalformedEarlierMapIsRepairedAndItsDroppedEntriesAreNamed(): void
    {
        $publicFile = "{$this->folders->publicDirectory}/doc-links.json";
        $privateFile = "{$this->folders->privateDirectory}/doc-links.json";
        file_put_contents($publicFile, json_encode([
            'https://symfony.com/doc/8.0/routing.html' => ['url' => 'https://symfony.com/doc/8.2/routing.html', 'status' => 'ok', 'checked' => '2026-11-01'],
            'https://symfony.com/doc/8.0/old.html' => ['url' => 'https://example.com/old', 'status' => 'ok', 'checked' => '2026-11-01'],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        file_put_contents($privateFile, '{"broken": ');
        $output = new BufferedOutput();

        $exitCode = $this->command()($output, docsDir: self::DOCS);

        self::assertSame(Command::SUCCESS, $exitCode);
        $display = $output->fetch();
        self::assertStringContainsString("Dropped from the earlier map: {$publicFile}: the entry of \"https://symfony.com/doc/8.0/old.html\" needs a url", $display);
        self::assertStringContainsString("Dropped from the earlier map: {$privateFile} is no valid JSON", $display);
        self::assertStringContainsString("{$publicFile}: 2 links: 2 ok, 0 redirected, 0 anchor-missing, 0 page-missing, 0 unknown; written", $display);
        self::assertStringContainsString("{$privateFile}: 1 links: ", $display);
        $public = json_decode((string)file_get_contents($publicFile), associative: true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($public);
        self::assertIsArray($public['https://symfony.com/doc/8.0/routing.html']);
        self::assertSame('2026-11-01', $public['https://symfony.com/doc/8.0/routing.html']['checked']);
        self::assertArrayNotHasKey('https://symfony.com/doc/8.0/old.html', $public);
        $private = json_decode((string)file_get_contents($privateFile), associative: true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['https://symfony.com/doc/8.0/routing.html#parameters-validation'], array_keys((array)$private));
    }

    public function testADroppedReasonWithConsoleMarkupIsPrintedAsText(): void
    {
        $publicFile = "{$this->folders->publicDirectory}/doc-links.json";
        file_put_contents($publicFile, json_encode([
            'https://symfony.com/doc/8.0/<fg=nope>.html' => ['url' => 'nope', 'status' => 'ok', 'checked' => '2026-11-01'],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $output = new BufferedOutput();

        $exitCode = $this->command()($output, docsDir: self::DOCS);

        self::assertSame(Command::SUCCESS, $exitCode);
        $display = $output->fetch();
        self::assertStringContainsString('<fg=nope>', $display);
        self::assertStringNotContainsString('\\<fg=nope>', $display);
    }

    public function testDryRunWritesNothingAndAMissingPrivateFolderIsSkipped(): void
    {
        $this->removeTempDirectory($this->folders->privateDirectory);
        $output = new BufferedOutput();

        $exitCode = $this->command()($output, docsDir: self::DOCS, dryRun: true);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringEndsWith("(dry run, nothing written)\n", $output->fetch());
        self::assertFileDoesNotExist("{$this->folders->publicDirectory}/doc-links.json");
        mkdir($this->folders->privateDirectory);
    }

    public function testAFolderThatIsNoDocsCheckoutFails(): void
    {
        $output = new BufferedOutput();

        $exitCode = $this->command()($output, docsDir: $this->folders->publicDirectory);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('is no symfony-docs checkout (no index.rst)', $output->fetch());
    }

    public function testTheConsoleRunsItInTheTestEnvironmentWithoutWritingTheCommittedMap(): void
    {
        $before = hash_file('sha256', self::REAL_MAP);
        $tester = new CommandTester(new Application($this->bootedKernel)->find('app:docs:check-links'));

        $exitCode = $tester->execute(['--docs-dir' => self::DOCS, '--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('banks/doc-links.json: ', $tester->getDisplay());
        self::assertSame($before, hash_file('sha256', self::REAL_MAP));
    }

    private function command(): DocsCheckLinksCommand
    {
        $container = self::getContainer();

        return new DocsCheckLinksCommand(
            $container->get(DocLinkCollector::class),
            $container->get(DocLinkChecker::class),
            $container->get(DocLinkMapFile::class),
            $container->get(RstAnchors::class),
            new MockClock(new DateTimeImmutable('2026-12-08 23:30:00')),
            $this->folders->publicDirectory,
            $this->folders->privateDirectory,
        );
    }
}

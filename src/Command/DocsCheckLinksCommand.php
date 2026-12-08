<?php

declare(strict_types=1);

namespace App\Command;

use App\Bank\BankFolders;
use App\DocLink\DocLinkChecker;
use App\DocLink\DocLinkCollector;
use App\DocLink\DocLinkMap;
use App\DocLink\DocLinkMapFile;
use App\DocLink\DocsCheckout;
use App\DocLink\RstAnchors;
use App\Enum\Pack;
use App\Kernel;
use App\Support\IsoDate;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;
use UnexpectedValueException;

/**
 * Checks every doc link of the packs and their answer checks against the symfony-docs 8.2 checkout (and with
 * --online on the live sites) and writes the doc link maps: banks/doc-links.json, and the git-ignored
 * banks-private/doc-links.json for the links only private packs have. A dev command: the web app never runs it.
 */
#[AsCommand(
    name: 'app:docs:check-links',
    description: 'Check the doc links against the Symfony 8.2 docs and write the doc link maps',
)]
#[When('dev')]
#[When('test')]
final readonly class DocsCheckLinksCommand
{
    private const string COUNT_SEPARATOR = ', ';

    private const string DRY_RUN_NOTE = '(dry run, nothing written)';

    private const string WRITTEN_NOTE = 'written';

    /**
     * Takes the collector, the checker, the map file, the RST rules, the clock and the two bank folders.
     *
     * @param DocLinkCollector $collector
     * @param DocLinkChecker $checker
     * @param DocLinkMapFile $mapFile
     * @param RstAnchors $rstAnchors
     * @param ClockInterface $clock
     * @param string $banksDirectory
     * @param string $privateBanksDirectory
     */
    public function __construct(
        private DocLinkCollector $collector,
        private DocLinkChecker $checker,
        private DocLinkMapFile $mapFile,
        private RstAnchors $rstAnchors,
        private ClockInterface $clock,
        #[Autowire(param: 'app.banks_dir')]
        private string $banksDirectory,
        #[Autowire(param: 'app.private_banks_dir')]
        private string $privateBanksDirectory,
    ) {
    }

    /**
     * Checks the links and writes both maps (the private one only when banks-private/ exists); prints the counts.
     *
     * @param OutputInterface $output
     * @param string $docsDir
     * @param bool $online
     * @param bool $dryRun
     *
     * @return int
     */
    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'The symfony-docs checkout of the 8.2 branch', name: 'docs-dir')]
        string $docsDir = '',
        #[Option(description: 'Also check each link on symfony.com and www.php.net (one request per second)')]
        bool $online = false,
        #[Option(description: 'Print the counts without writing the maps', name: 'dry-run')]
        bool $dryRun = false,
    ): int {
        $result = Command::SUCCESS;

        try {
            $docs = new DocsCheckout($docsDir, $this->rstAnchors);
            $this->checkAll($output, $docs, $online, $dryRun);
        } catch (UnexpectedValueException $exception) {
            $rawMessage = $exception->getMessage();
            $message = OutputFormatter::escape($rawMessage);
            $output->writeln("<error>{$message}</error>");
            $result = Command::FAILURE;
        }

        return $result;
    }

    /**
     * Collects the links, then checks and writes the public map and, with a private folder, the private map.
     *
     * @param OutputInterface $output
     * @param DocsCheckout $docs
     * @param bool $isOnline
     * @param bool $isDryRun
     *
     * @return void
     */
    private function checkAll(OutputInterface $output, DocsCheckout $docs, bool $isOnline, bool $isDryRun): void
    {
        $packs = Pack::cases();
        $folders = new BankFolders($this->banksDirectory, $this->privateBanksDirectory);
        $sources = $this->collector->collect($packs, $folders);
        $today = $this->today();
        $publicFile = $this->mapFile->path($this->banksDirectory);
        $this->checkMap($output, $publicFile, $sources->publicSources, $docs, $isOnline, $isDryRun, $today);

        if (true === is_dir($this->privateBanksDirectory)) {
            $privateFile = $this->mapFile->path($this->privateBanksDirectory);
            $this->checkMap($output, $privateFile, $sources->privateSources, $docs, $isOnline, $isDryRun, $today);
        }
    }

    /**
     * Returns today's date in UTC as "YYYY-MM-DD".
     *
     * @return string
     */
    private function today(): string
    {
        $utc = new DateTimeZone(Kernel::TIME_ZONE);
        $now = $this->clock->now();
        $utcNow = $now->setTimezone($utc);

        return $utcNow->format(IsoDate::FORMAT);
    }

    /**
     * Checks the links of one map file, writes it (not in a dry run) and prints its counts by status; a malformed entry
     * of the earlier map is dropped and named.
     *
     * @param OutputInterface $output
     * @param string $file
     * @param list<string> $sources
     * @param DocsCheckout $docs
     * @param bool $isOnline
     * @param bool $isDryRun
     * @param string $today
     *
     * @return void
     */
    private function checkMap(
        OutputInterface $output,
        string $file,
        array $sources,
        DocsCheckout $docs,
        bool $isOnline,
        bool $isDryRun,
        string $today,
    ): void {
        $previous = $this->mapFile->loadLenient($file);

        foreach ($previous->dropped as $reason) {
            $shownReason = OutputFormatter::escape($reason);
            $output->writeln("<comment>Dropped from the earlier map: {$shownReason}</comment>");
        }

        $map = $this->checker->check($sources, $previous->map, $docs, $isOnline, $today);

        if (false === $isDryRun) {
            $this->mapFile->save($file, $map);
        }

        $line = $this->countsLine($file, $map, $isDryRun);
        $output->writeln($line);
    }

    /**
     * Returns the line with the map's link count and its counts by status.
     *
     * @param string $file
     * @param DocLinkMap $map
     * @param bool $isDryRun
     *
     * @return string
     */
    private function countsLine(string $file, DocLinkMap $map, bool $isDryRun): string
    {
        $parts = [];
        $statusCounts = $map->statusCounts();
        $total = count($map->entries);

        foreach ($statusCounts as $status => $count) {
            $parts[] = "{$count} {$status}";
        }

        $counts = implode(self::COUNT_SEPARATOR, $parts);
        $outcome = $isDryRun ? self::DRY_RUN_NOTE : self::WRITTEN_NOTE;

        $line = "{$file}: {$total} links: {$counts}; {$outcome}";

        return OutputFormatter::escape($line);
    }
}

<?php

declare(strict_types=1);

namespace App\Command;

use App\Bank\BankImporter;
use App\Bank\ImportReport;
use App\Enum\Pack;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Imports the simulator JSON and the certificationy YAML packs into the question table, one transaction per pack.
 */
#[AsCommand(
    name: 'app:bank:import',
    description: 'Import the question banks (simulator JSON, certificationy YAML) by stable key',
)]
final readonly class BankImportCommand
{
    /**
     * Takes the importer and the banks folder.
     *
     * @param BankImporter $importer
     * @param string $banksDirectory
     */
    public function __construct(
        private BankImporter $importer,
        #[Autowire(param: 'app.banks_dir')]
        private string $banksDirectory,
    ) {
    }

    /**
     * Imports every pack and prints one line of counts per pack.
     *
     * @param OutputInterface $output
     * @param bool $ifChanged
     * @param bool $dryRun
     *
     * @return int
     */
    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'Skip a pack whose files and import rules match its last import', name: 'if-changed')]
        bool $ifChanged = false,
        #[Option(description: 'Count the changes without writing them', name: 'dry-run')]
        bool $dryRun = false,
    ): int {
        $packs = Pack::cases();

        foreach ($packs as $pack) {
            $report = $this->importer->import($pack, $this->banksDirectory, $ifChanged, $dryRun);
            $line = $this->reportLine($report);
            $output->writeln($line);
        }

        return Command::SUCCESS;
    }

    /**
     * Returns the summary line of one pack.
     *
     * @param ImportReport $report
     *
     * @return string
     */
    private function reportLine(ImportReport $report): string
    {
        $summary = "{$report->pack->value} {$report->version}: {$report->questionCount} questions";
        $writes = "{$report->insertedCount} inserted, {$report->updatedCount} updated";
        $lifecycle = "{$report->retiredCount} retired, {$report->revivedCount} revived";

        return match (true) {
            $report->isSkipped => "{$summary}, unchanged since the last import: skipped",
            $report->isDryRun => "{$summary}, {$writes}, {$lifecycle} (dry run, nothing written)",
            default => "{$summary}, {$writes}, {$lifecycle}",
        };
    }
}

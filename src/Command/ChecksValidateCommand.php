<?php

declare(strict_types=1);

namespace App\Command;

use App\Bank\BankFolders;
use App\Check\CheckFileReport;
use App\Check\CheckValidator;
use App\Enum\Pack;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use UnexpectedValueException;

/**
 * Validates the answer check files (banks/checks/ and each banks-private/<folder>/checks.json) and names every
 * problem; with --source-dir it also checks the file and lines of each Symfony source link. It never connects.
 */
#[AsCommand(
    name: 'app:checks:validate',
    description: 'Validate the answer check files against their packs',
)]
final readonly class ChecksValidateCommand
{
    /**
     * Takes the validator and the two bank folders.
     *
     * @param CheckValidator $validator
     * @param string $banksDirectory
     * @param string $privateBanksDirectory
     */
    public function __construct(
        private CheckValidator $validator,
        #[Autowire(param: 'app.banks_dir')]
        private string $banksDirectory,
        #[Autowire(param: 'app.private_banks_dir')]
        private string $privateBanksDirectory,
    ) {
    }

    /**
     * Prints one line per check file and one per problem; fails when any file has a problem.
     *
     * @param OutputInterface $output
     * @param string $sourceDir
     *
     * @return int
     */
    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'A symfony/symfony checkout at v8.2.0: check the file and lines of each Symfony source link', name: 'source-dir')]
        string $sourceDir = '',
    ): int {
        $result = Command::SUCCESS;
        $sourceDirectory = ('' === $sourceDir) ? null : $sourceDir;

        try {
            $this->checkSourceDirectory($sourceDirectory);
            $packs = Pack::cases();
            $folders = new BankFolders($this->banksDirectory, $this->privateBanksDirectory);
            $reports = $this->validator->validate($packs, $folders, $sourceDirectory);
            $result = $this->printReports($output, $reports);
        } catch (UnexpectedValueException $exception) {
            $rawMessage = $exception->getMessage();
            $message = OutputFormatter::escape($rawMessage);
            $output->writeln("<error>{$message}</error>");
            $result = Command::FAILURE;
        }

        return $result;
    }

    /**
     * Fails when a source folder is given but is no folder.
     *
     * @param string|null $sourceDirectory
     *
     * @return void
     */
    private function checkSourceDirectory(?string $sourceDirectory): void
    {
        if ((null !== $sourceDirectory) && (false === is_dir($sourceDirectory))) {
            throw new UnexpectedValueException("{$sourceDirectory} is no folder.");
        }
    }

    /**
     * Prints the reports and returns the exit code: a failure when any report has a problem.
     *
     * @param OutputInterface $output
     * @param list<CheckFileReport> $reports
     *
     * @return int
     */
    private function printReports(OutputInterface $output, array $reports): int
    {
        $result = Command::SUCCESS;

        if ([] === $reports) {
            $output->writeln('No answer check files.');
        }

        foreach ($reports as $report) {
            $problemCount = count($report->problems);
            $shownFile = OutputFormatter::escape($report->file);
            $output->writeln("{$shownFile}: {$report->entryCount} entries, {$report->staleCount} outdated, {$problemCount} problems");

            foreach ($report->problems as $problem) {
                $shownProblem = OutputFormatter::escape($problem);
                $output->writeln("  {$shownProblem}");
            }

            if (0 < $problemCount) {
                $result = Command::FAILURE;
            }
        }

        return $result;
    }
}

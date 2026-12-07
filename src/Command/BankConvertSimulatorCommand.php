<?php

declare(strict_types=1);

namespace App\Command;

use App\Bank\Simulator\SimulatorConverter;
use App\Bank\Simulator\SimulatorFiles;
use App\Enum\Pack;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use UnexpectedValueException;

/**
 * Writes banks/simulator/*.json from the simulator's PHP question files; the PHP files are parsed, never included.
 */
#[AsCommand(
    name: 'app:bank:convert-simulator',
    description: 'Convert the simulator PHP question files into the JSON files that app:bank:import reads',
)]
final readonly class BankConvertSimulatorCommand
{
    private const string TEMP_SUFFIX = '.tmp';

    private const int FILE_MODE = 0o644;

    /**
     * Takes the converter and the banks folder.
     *
     * @param SimulatorConverter $converter
     * @param string $banksDirectory
     */
    public function __construct(
        private SimulatorConverter $converter,
        #[Autowire(param: 'app.banks_dir')]
        private string $banksDirectory,
    ) {
    }

    /**
     * Converts each simulator file and replaces its JSON file in one rename.
     *
     * @param OutputInterface $output
     *
     * @return int
     */
    public function __invoke(OutputInterface $output): int
    {
        $packName = Pack::Simulator->value;
        $directory = "{$this->banksDirectory}/{$packName}";
        $phpExtension = SimulatorFiles::PHP_EXTENSION;
        $jsonExtension = SimulatorFiles::JSON_EXTENSION;

        foreach (SimulatorFiles::TRACKS as $name => $track) {
            $phpPath = "{$directory}/{$name}{$phpExtension}";
            $jsonPath = "{$directory}/{$name}{$jsonExtension}";
            $json = $this->converter->convert($phpPath);
            $this->writeFile($jsonPath, $json);
            $output->writeln("Wrote {$jsonPath} ({$track->value} track).");
        }

        return Command::SUCCESS;
    }

    /**
     * Writes the file next to its target first, so that a failed write never leaves half a file.
     *
     * @param string $path
     * @param string $contents
     *
     * @return void
     */
    private function writeFile(string $path, string $contents): void
    {
        $tempSuffix = self::TEMP_SUFFIX;
        $tempPath = "{$path}{$tempSuffix}";
        $written = file_put_contents($tempPath, $contents);

        if (false === $written) {
            throw new UnexpectedValueException("Cannot write {$tempPath}.");
        }

        chmod($tempPath, self::FILE_MODE);
        rename($tempPath, $path);
    }
}

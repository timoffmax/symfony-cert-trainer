<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Bank\Simulator\PhpArrayParser;
use App\Bank\Simulator\SimulatorConverter;
use App\Command\BankConvertSimulatorCommand;
use App\Tests\TempDirectoryTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;
use UnexpectedValueException;

final class BankConvertSimulatorCommandTest extends TestCase
{
    use TempDirectoryTrait;

    private const string SYMFONY_CODE = "<?php return [['text' => 'Forms: q?', 'answers' => ['A' => 'a', 'B' => 'b'], 'correctAnswers' => ['A']]];";

    private const string PHP_CODE = "<?php return [['text' => 'Arrays: q?', 'answers' => ['A' => 'a', 'B' => 'b'], 'correctAnswers' => ['B']]];";

    private const int FILE_MODE = 0o644;

    private const int PERMISSION_BITS = 0o777;

    private const int OWNER_ONLY_MODE = 0o600;

    private string $banksDirectory;

    private string $simulatorDirectory;

    private SimulatorConverter $converter;

    protected function setUp(): void
    {
        $this->banksDirectory = $this->createTempDirectory('convert');
        $this->simulatorDirectory = "{$this->banksDirectory}/simulator";
        mkdir($this->simulatorDirectory);
        $this->converter = new SimulatorConverter(new PhpArrayParser());
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory($this->banksDirectory);
    }

    public function testWritesTheConverterOutputOfBothFilesAndNamesEachTrack(): void
    {
        $this->writeSources(self::SYMFONY_CODE, self::PHP_CODE);
        $output = new BufferedOutput();

        $exitCode = new BankConvertSimulatorCommand($this->converter, $this->banksDirectory)($output);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertSame($this->converter->convert("{$this->simulatorDirectory}/sf-questions.php"), file_get_contents("{$this->simulatorDirectory}/sf-questions.json"));
        self::assertSame($this->converter->convert("{$this->simulatorDirectory}/php-questions.php"), file_get_contents("{$this->simulatorDirectory}/php-questions.json"));
        $expected = "Wrote {$this->simulatorDirectory}/sf-questions.json (symfony track).\nWrote {$this->simulatorDirectory}/php-questions.json (php track).\n";
        self::assertSame($expected, $output->fetch());
    }

    public function testReplacesTheJsonFileReadableByAllAndLeavesNoTempFile(): void
    {
        $this->writeSources(self::SYMFONY_CODE, self::PHP_CODE);
        $jsonFile = "{$this->simulatorDirectory}/sf-questions.json";
        file_put_contents($jsonFile, 'old');
        chmod($jsonFile, self::OWNER_ONLY_MODE);

        new BankConvertSimulatorCommand($this->converter, $this->banksDirectory)(new BufferedOutput());

        self::assertNotSame('old', file_get_contents($jsonFile));
        clearstatcache();
        self::assertSame(self::FILE_MODE, fileperms($jsonFile) & self::PERMISSION_BITS);
        self::assertFileDoesNotExist("{$jsonFile}.tmp");
    }

    public function testRefusedSourceStopsBeforeItsJsonFileIsWritten(): void
    {
        $this->writeSources(self::SYMFONY_CODE, "<?php return [system('id')];");

        try {
            new BankConvertSimulatorCommand($this->converter, $this->banksDirectory)(new BufferedOutput());
            self::fail('The converter accepted a function call.');
        } catch (UnexpectedValueException) {
            self::assertFileExists("{$this->simulatorDirectory}/sf-questions.json");
            self::assertFileDoesNotExist("{$this->simulatorDirectory}/php-questions.json");
            self::assertFileDoesNotExist("{$this->simulatorDirectory}/php-questions.json.tmp");
        }
    }

    private function writeSources(string $symfonyCode, string $phpCode): void
    {
        file_put_contents("{$this->simulatorDirectory}/sf-questions.php", $symfonyCode);
        file_put_contents("{$this->simulatorDirectory}/php-questions.php", $phpCode);
    }
}

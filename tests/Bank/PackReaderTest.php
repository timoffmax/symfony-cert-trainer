<?php

declare(strict_types=1);

namespace App\Tests\Bank;

use App\Bank\CategoryTopicMap;
use App\Bank\DocLinkMapper;
use App\Bank\PackReader;
use App\Bank\QuestionBuilder;
use App\Bank\Reader\CertificationyYamlReader;
use App\Bank\Reader\SimulatorJsonReader;
use App\Enum\Pack;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class PackReaderTest extends KernelTestCase
{
    private const string REAL_BANKS = __DIR__ . '/../../banks';

    /**
     * @return iterable<string, array{Pack}>
     */
    public static function packs(): iterable
    {
        foreach (Pack::cases() as $pack) {
            yield $pack->value => [$pack];
        }
    }

    #[DataProvider('packs')]
    public function testFilesHashCoversTheFilesAndEveryRuleFingerprint(Pack $pack): void
    {
        static::bootKernel();
        $container = static::getContainer();
        $banks = self::REAL_BANKS;
        $directory = "{$banks}/{$pack->value}";
        $format = QuestionBuilder::FORMAT_VERSION;
        $map = $container->get(CategoryTopicMap::class)->fingerprint();
        $docs = $container->get(DocLinkMapper::class)->fingerprint();
        $readerFingerprint = match ($pack) {
            Pack::Simulator => $container->get(SimulatorJsonReader::class)->fingerprint(),
            default => $container->get(CertificationyYamlReader::class)->fingerprint(),
        };
        $files = match ($pack) {
            Pack::Simulator => $container->get(SimulatorJsonReader::class)->files($directory),
            default => $container->get(CertificationyYamlReader::class)->files($directory),
        };
        $lines = ["format {$format}", "reader {$readerFingerprint}", "map {$map}", "docs {$docs}"];

        foreach ($files as $file) {
            $name = basename($file);
            $fileHash = hash_file('sha256', $file);
            $lines[] = "{$name} {$fileHash}";
        }

        $contents = $container->get(PackReader::class)->read($pack, self::REAL_BANKS);

        self::assertSame(hash('sha256', implode("\n", $lines)), $contents->filesHash);
    }

    public function testReaderFingerprintsDifferPerReader(): void
    {
        self::assertNotSame((new SimulatorJsonReader())->fingerprint(), (new CertificationyYamlReader())->fingerprint());
        self::assertSame(64, strlen((new SimulatorJsonReader())->fingerprint()));
    }
}

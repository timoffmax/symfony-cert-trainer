<?php

declare(strict_types=1);

namespace App\Bank;

use App\Bank\Reader\CertificationyYamlReader;
use App\Bank\Reader\SimulatorJsonReader;
use App\Enum\Pack;
use App\Enum\Track;
use UnexpectedValueException;

/**
 * Reads one pack folder under banks/: its questions, the version from its SOURCE file and its input hash.
 */
final readonly class PackReader
{
    private const string SOURCE_FILE = 'SOURCE';

    private const string VERSION_PATTERN = '/^version\s+(\S+)\s*$/m';

    private const string HASH_ALGORITHM = 'sha256';

    private const string LINE_FEED = "\n";

    /**
     * Takes the two bank readers and the maps whose rules feed the input hash.
     *
     * @param SimulatorJsonReader $simulatorReader
     * @param CertificationyYamlReader $certificationyReader
     * @param CategoryTopicMap $categoryTopicMap
     * @param DocLinkMapper $docLinkMapper
     */
    public function __construct(
        private SimulatorJsonReader $simulatorReader,
        private CertificationyYamlReader $certificationyReader,
        private CategoryTopicMap $categoryTopicMap,
        private DocLinkMapper $docLinkMapper,
    ) {
    }

    /**
     * Reads the pack from its folder below the banks folder.
     *
     * @param Pack $pack
     * @param string $banksDirectory
     *
     * @return PackContents
     */
    public function read(Pack $pack, string $banksDirectory): PackContents
    {
        $directory = "{$banksDirectory}/{$pack->value}";
        $files = $this->files($pack, $directory);
        $questions = $this->questions($pack, $directory);
        $version = $this->version($directory);
        $filesHash = $this->filesHash($pack, $files);

        return new PackContents($pack, $version, $filesHash, $questions);
    }

    /**
     * Returns the input files of the pack.
     *
     * @param Pack $pack
     * @param string $directory
     *
     * @return list<string>
     */
    private function files(Pack $pack, string $directory): array
    {
        return match ($pack) {
            Pack::Simulator => $this->simulatorReader->files($directory),
            Pack::CertificationySymfony, Pack::CertificationyPhp => $this->certificationyReader->files($directory),
        };
    }

    /**
     * Returns the questions of the pack in file order.
     *
     * @param Pack $pack
     * @param string $directory
     *
     * @return list<SourceQuestion>
     */
    private function questions(Pack $pack, string $directory): array
    {
        return match ($pack) {
            Pack::Simulator => $this->simulatorReader->read($directory),
            Pack::CertificationySymfony => $this->certificationyReader->read($directory, Track::Symfony),
            Pack::CertificationyPhp => $this->certificationyReader->read($directory, Track::Php),
        };
    }

    /**
     * Returns the "version" line of the pack's SOURCE file.
     *
     * @param string $directory
     *
     * @return string
     */
    private function version(string $directory): string
    {
        $sourceFile = self::SOURCE_FILE;
        $path = "{$directory}/{$sourceFile}";
        $source = is_file($path) ? file_get_contents($path) : false;
        $matches = [];
        $hasVersion = ((false !== $source) && (1 === preg_match(self::VERSION_PATTERN, $source, $matches)));

        if (false === $hasVersion) {
            throw new UnexpectedValueException("{$path} needs a \"version\" line.");
        }

        return $matches[1];
    }

    /**
     * Hashes the file names and contents together with the import rules (key format, reader, topic map, doc links).
     *
     * @param Pack $pack
     * @param list<string> $files
     *
     * @return string
     */
    private function filesHash(Pack $pack, array $files): string
    {
        $reader = $this->readerFingerprint($pack);
        $map = $this->categoryTopicMap->fingerprint();
        $docs = $this->docLinkMapper->fingerprint();
        $format = QuestionBuilder::FORMAT_VERSION;
        $lineFeed = self::LINE_FEED;
        $lines = ["format {$format}", "reader {$reader}", "map {$map}", "docs {$docs}"];

        foreach ($files as $file) {
            $fileHash = hash_file(self::HASH_ALGORITHM, $file);

            if (false === $fileHash) {
                throw new UnexpectedValueException("Cannot read {$file}.");
            }

            $name = basename($file);
            $lines[] = "{$name} {$fileHash}";
        }

        $listing = implode($lineFeed, $lines);

        return hash(self::HASH_ALGORITHM, $listing);
    }

    /**
     * Returns the rule hash of the pack's reader.
     *
     * @param Pack $pack
     *
     * @return string
     */
    private function readerFingerprint(Pack $pack): string
    {
        return match ($pack) {
            Pack::Simulator => $this->simulatorReader->fingerprint(),
            Pack::CertificationySymfony, Pack::CertificationyPhp => $this->certificationyReader->fingerprint(),
        };
    }
}

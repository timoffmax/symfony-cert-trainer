<?php

declare(strict_types=1);

namespace App\Bank;

use App\Bank\Reader\CategoriesYamlReader;
use App\Bank\Reader\CertificationyYamlReader;
use App\Bank\Reader\ChoicesJsonReader;
use App\Bank\Reader\ComponentYamlReader;
use App\Bank\Reader\SimulatorJsonReader;
use App\Bank\Reader\TopicFolderYamlReader;
use App\Enum\BankFormat;
use App\Enum\Pack;
use App\Enum\Track;
use JsonException;
use RuntimeException;
use UnexpectedValueException;

/**
 * Reads one pack folder: its questions, its SOURCE version and its input hash; a public pack fails loudly, while an
 * unreadable private sub-folder is skipped and named.
 */
final readonly class PackReader
{
    private const string SOURCE_FILE = 'SOURCE';

    private const string VERSION_PATTERN = '/^version\s+(\S+)\s*$/m';

    private const string FORMAT_PATTERN = '/^format\s+(\S+)\s*$/m';

    private const string VERSION_LINE = 'version';

    private const string FORMAT_LINE = 'format';

    /** Separates the folder name from the id in a private question's id, and the parts of a stable key. */
    public const string ID_SEPARATOR = ':';

    /** A private pack file (SOURCE or data) above this size skips its folder before it is read (far below the memory limit). */
    public const int MAX_PRIVATE_FILE_BYTES = 2 * 1024 * 1024;

    /** Characters that glob() reads as a pattern or an escape: a folder name with one could not list its own files. */
    private const string GLOB_CHARACTERS = '*?[]{}\\';

    private const string VERSION_SEPARATOR = ', ';

    /** scandir() also lists ".", ".." and hidden entries; like glob("*"), the listing leaves them out. */
    private const string HIDDEN_PREFIX = '.';

    private const string SKIPPED_MARK = 'skipped';

    private const string HASH_ALGORITHM = 'sha256';

    /** Stands in the input hash for a file that cannot be read, so that a skipped folder never stops the import. */
    private const string UNREADABLE_MARK = 'unreadable';

    private const string LINE_FEED = "\n";

    /**
     * Takes the bank readers, the maps whose rules feed the input hash, and the row builder and normaliser that check
     * a private folder.
     *
     * @param SimulatorJsonReader $simulatorReader
     * @param CertificationyYamlReader $certificationyReader
     * @param CategoriesYamlReader $categoriesReader
     * @param TopicFolderYamlReader $topicFolderReader
     * @param ComponentYamlReader $componentReader
     * @param ChoicesJsonReader $choicesReader
     * @param CategoryTopicMap $categoryTopicMap
     * @param DocLinkMapper $docLinkMapper
     * @param QuestionBuilder $questionBuilder
     * @param TextNormalizer $normalizer
     */
    public function __construct(
        private SimulatorJsonReader $simulatorReader,
        private CertificationyYamlReader $certificationyReader,
        private CategoriesYamlReader $categoriesReader,
        private TopicFolderYamlReader $topicFolderReader,
        private ComponentYamlReader $componentReader,
        private ChoicesJsonReader $choicesReader,
        private CategoryTopicMap $categoryTopicMap,
        private DocLinkMapper $docLinkMapper,
        private QuestionBuilder $questionBuilder,
        private TextNormalizer $normalizer,
    ) {
    }

    /**
     * Reads the pack from its folder; null for the private pack when the private folder holds no pack.
     *
     * @param Pack $pack
     * @param BankFolders $folders
     *
     * @return PackContents|null
     */
    public function read(Pack $pack, BankFolders $folders): ?PackContents
    {
        $directory = $pack->directory($folders);

        return match ($pack) {
            Pack::Private => $this->readPrivate($directory),
            default => $this->readPublic($pack, $directory),
        };
    }

    /**
     * Reads every sub-folder of the private folder into one pack, ids prefixed with the sub-folder name; a folder that
     * cannot be read is skipped and named, never fatal.
     *
     * @param string $directory
     *
     * @return PackContents|null
     */
    private function readPrivate(string $directory): ?PackContents
    {
        $result = null;
        $read = new ReaderResult([], outOfScopeCount: 0, invalidCount: 0);
        $versions = [];
        $files = [];
        $skippedFolders = [];
        $isFolder = is_dir(...);
        $folders = $this->entries($directory, $isFolder);

        foreach ($folders as $folder) {
            $folderRead = $this->readFolder($folder);
            $read = $read->merge($folderRead->read);
            $versions[] = $folderRead->version;
            array_push($files, ...$folderRead->files);

            if (null !== $folderRead->skipped) {
                $skippedFolders[] = $folderRead->skipped;
            }
        }

        if ([] !== $folders) {
            $reader = $this->privateReaderFingerprint();
            $filesHash = $this->filesHash($reader, $directory, $files);
            $version = implode(self::VERSION_SEPARATOR, $versions);
            $result = new PackContents(
                Pack::Private,
                $version,
                $filesHash,
                $read->questions,
                $read->outOfScopeCount,
                $read->invalidCount,
                duplicateCount: 0,
                skippedFolders: $skippedFolders,
            );
        }

        return $result;
    }

    /**
     * Returns the entries of a folder that pass the check (a folder or a file test), in name order, without a glob
     * pattern (a folder name may hold pattern characters); none when missing or not readable.
     *
     * @param string $directory
     * @param callable(string): bool $isWanted
     *
     * @return list<string>
     */
    private function entries(string $directory, callable $isWanted): array
    {
        $result = [];
        $isListable = (is_dir($directory) && is_readable($directory));
        $names = $isListable ? scandir($directory) : false;
        $entryNames = (false === $names) ? [] : $names;
        sort($entryNames, SORT_STRING);

        foreach ($entryNames as $name) {
            $entry = "{$directory}/{$name}";
            $isVisible = (false === str_starts_with($name, self::HIDDEN_PREFIX));

            if ($isVisible && $isWanted($entry)) {
                $result[] = $entry;
            }
        }

        return $result;
    }

    /**
     * Reads one private pack folder in the format its SOURCE file names and runs the import's checks on it; any error
     * skips the folder.
     *
     * @param string $folder
     *
     * @return FolderRead
     */
    private function readFolder(string $folder): FolderRead
    {
        $name = basename($folder);
        $idSeparator = self::ID_SEPARATOR;
        $idPrefix = "{$name}{$idSeparator}";
        $sourceFile = self::SOURCE_FILE;

        try {
            $this->checkFolderName($name);
            $this->checkFolderReadable($folder);
            $this->checkSourceFile("{$folder}/{$sourceFile}");
            $format = $this->format($folder);
            $formatFiles = $this->formatFiles($format, $folder);
            $this->checkHasDataFiles($formatFiles, $format, $name);
            $this->checkDataFiles($formatFiles);
            $read = $this->formatQuestions($format, $folder, $idPrefix);
            $this->checkIds($read, $idPrefix);
            $this->checkImportable($read);
            $version = $this->sourceValue($folder, self::VERSION_PATTERN, self::VERSION_LINE);
            $files = ["{$folder}/{$sourceFile}", ...$formatFiles];
            $result = new FolderRead($read, "{$name} {$version}", $files, skipped: null);
        } catch (RuntimeException|JsonException $exception) {
            $reason = $exception->getMessage();
            $skipped = new SkippedFolder($name, $idPrefix, $reason);
            $empty = new ReaderResult([], outOfScopeCount: 0, invalidCount: 0);
            $isFile = is_file(...);
            $folderFiles = $this->entries($folder, $isFile);
            $skippedMark = self::SKIPPED_MARK;
            $result = new FolderRead($empty, "{$name} {$skippedMark}", $folderFiles, $skipped);
        }

        return $result;
    }

    /**
     * Fails when the folder name holds the key separator, so that no two folders can give the same stable key.
     *
     * @param string $name
     *
     * @return void
     */
    private function checkFolderName(string $name): void
    {
        $separator = self::ID_SEPARATOR;

        if (str_contains($name, $separator)) {
            throw new UnexpectedValueException("The folder name \"{$name}\" holds \"{$separator}\", which separates the parts of a question key.");
        }

        $patternCharacters = self::GLOB_CHARACTERS;
        $foundCharacters = strpbrk($name, $patternCharacters);

        if (false !== $foundCharacters) {
            throw new UnexpectedValueException("The folder name \"{$name}\" holds a file pattern or escape character (one of \"{$patternCharacters}\").");
        }
    }

    /**
     * Fails when the folder cannot be listed or entered, so that the reason names the folder, not its SOURCE file.
     *
     * @param string $folder
     *
     * @return void
     */
    private function checkFolderReadable(string $folder): void
    {
        $isReadable = (is_readable($folder) && is_executable($folder));

        if (false === $isReadable) {
            throw new UnexpectedValueException("Cannot read {$folder}.");
        }
    }

    /**
     * Fails when a SOURCE file is there but cannot be read or is too large; a missing one fails at its format line.
     *
     * @param string $file
     *
     * @return void
     */
    private function checkSourceFile(string $file): void
    {
        if (true === file_exists($file)) {
            $this->checkDataFile($file);
        }
    }

    /**
     * Returns the format that the "format" line of a private pack's SOURCE file names.
     *
     * @param string $folder
     *
     * @return BankFormat
     */
    private function format(string $folder): BankFormat
    {
        $value = $this->sourceValue($folder, self::FORMAT_PATTERN, self::FORMAT_LINE);
        $result = BankFormat::tryFrom($value);

        if (null === $result) {
            throw new UnexpectedValueException("{$folder}/SOURCE names the unknown format \"{$value}\".");
        }

        return $result;
    }

    /**
     * Returns the value of one line of the folder's SOURCE file, or fails when the line is missing.
     *
     * @param string $directory
     * @param string $pattern
     * @param string $line
     *
     * @return string
     */
    private function sourceValue(string $directory, string $pattern, string $line): string
    {
        $sourceFile = self::SOURCE_FILE;
        $path = "{$directory}/{$sourceFile}";
        $isFile = is_file($path);
        $isReadable = is_readable($path);

        if ($isFile && (false === $isReadable)) {
            throw new UnexpectedValueException("Cannot read {$path}.");
        }

        $source = $isFile ? file_get_contents($path) : false;
        $matches = [];
        $hasValue = ((false !== $source) && (1 === preg_match($pattern, $source, $matches)));

        if (false === $hasValue) {
            throw new UnexpectedValueException("{$path} needs a \"{$line}\" line.");
        }

        return $matches[1];
    }

    /**
     * Returns the input files of a private pack folder in its format.
     *
     * @param BankFormat $format
     * @param string $folder
     *
     * @return list<string>
     */
    private function formatFiles(BankFormat $format, string $folder): array
    {
        return match ($format) {
            BankFormat::CategoriesYaml => $this->categoriesReader->files($folder),
            BankFormat::ChoicesJson => $this->choicesReader->files($folder),
        };
    }

    /**
     * Fails when the folder holds no data file of its format, so that a wrong format line never retires its questions.
     *
     * @param list<string> $files
     * @param BankFormat $format
     * @param string $name
     *
     * @return void
     */
    private function checkHasDataFiles(array $files, BankFormat $format, string $name): void
    {
        if ([] === $files) {
            throw new UnexpectedValueException("The folder \"{$name}\" holds no data file of the format \"{$format->value}\".");
        }
    }

    /**
     * Fails when a data file cannot be read or is larger than a private pack file may be; checked before reading.
     *
     * @param list<string> $files
     *
     * @return void
     */
    private function checkDataFiles(array $files): void
    {
        foreach ($files as $file) {
            $this->checkDataFile($file);
        }
    }

    /**
     * Fails when a private pack file (SOURCE or data) cannot be read or is larger than MAX_PRIVATE_FILE_BYTES.
     *
     * @param string $file
     *
     * @return void
     */
    private function checkDataFile(string $file): void
    {
        $limit = self::MAX_PRIVATE_FILE_BYTES;
        $size = is_readable($file) ? filesize($file) : false;

        if (false === $size) {
            throw new UnexpectedValueException("Cannot read {$file}.");
        }

        if ($limit < $size) {
            throw new UnexpectedValueException("{$file} holds {$size} bytes, more than the {$limit} that a private pack file may hold.");
        }
    }

    /**
     * Returns the questions of a private pack folder in its format.
     *
     * @param BankFormat $format
     * @param string $folder
     * @param string $idPrefix
     *
     * @return ReaderResult
     */
    private function formatQuestions(BankFormat $format, string $folder, string $idPrefix): ReaderResult
    {
        return match ($format) {
            BankFormat::CategoriesYaml => $this->categoriesReader->read($folder, $idPrefix),
            BankFormat::ChoicesJson => $this->choicesReader->read($folder, $idPrefix),
        };
    }

    /**
     * Fails when an id holds a key separator or the repeat mark, or is there twice: either could give two questions
     * the same stable key.
     *
     * @param ReaderResult $read
     * @param string $idPrefix
     *
     * @return void
     */
    private function checkIds(ReaderResult $read, string $idPrefix): void
    {
        $seen = [];
        $prefixLength = strlen($idPrefix);
        $separator = self::ID_SEPARATOR;
        $repeatMark = QuestionBuilder::REPEAT_MARK;

        foreach ($read->questions as $question) {
            $id = substr((string)$question->sourceId, $prefixLength);
            $hasMark = (str_contains($id, $separator) || str_contains($id, $repeatMark));

            if ($hasMark) {
                throw new UnexpectedValueException("The id \"{$id}\" holds \"{$separator}\" or \"{$repeatMark}\", which a private pack id may not hold.");
            }

            if (isset($seen[$id])) {
                throw new UnexpectedValueException("The id \"{$id}\" is there twice.");
            }

            $seen[$id] = true;
        }
    }

    /**
     * Runs what the import later does with the questions (normalising every text, building the rows), so that a
     * failure skips the folder here instead of stopping the import.
     *
     * @param ReaderResult $read
     *
     * @return void
     */
    private function checkImportable(ReaderResult $read): void
    {
        foreach ($read->questions as $question) {
            $this->checkTexts($question);
        }

        $bank = Pack::Private->bank();
        $this->questionBuilder->buildQuestions($bank, $read->questions);
    }

    /**
     * Normalises the question's text, answers, explanation and help, which fails on a text that is not valid UTF-8.
     *
     * @param SourceQuestion $question
     *
     * @return void
     */
    private function checkTexts(SourceQuestion $question): void
    {
        $texts = [$question->text, $question->explanation, $question->help];

        foreach ($question->answers as $answer) {
            $texts[] = $answer->label;
            $texts[] = $answer->text;
        }

        foreach ($texts as $text) {
            if (null !== $text) {
                $this->normalizer->normalize($text);
            }
        }
    }

    /**
     * Returns the rule hash of the readers that private packs may use.
     *
     * @return string
     */
    private function privateReaderFingerprint(): string
    {
        $categories = $this->categoriesReader->fingerprint();
        $choices = $this->choicesReader->fingerprint();

        return hash(self::HASH_ALGORITHM, "{$categories} {$choices}");
    }

    /**
     * Hashes the file paths (relative to the pack folder) and contents (or the unreadable mark) together with the import rules (key format,
     * reader, topic map, doc links).
     *
     * @param string $reader
     * @param string $directory
     * @param list<string> $files
     *
     * @return string
     */
    private function filesHash(string $reader, string $directory, array $files): string
    {
        $map = $this->categoryTopicMap->fingerprint();
        $docs = $this->docLinkMapper->fingerprint();
        $format = QuestionBuilder::FORMAT_VERSION;
        $lineFeed = self::LINE_FEED;
        $lines = ["format {$format}", "reader {$reader}", "map {$map}", "docs {$docs}"];
        $prefixLength = strlen($directory) + 1;

        foreach ($files as $file) {
            $fileHash = $this->fileHash($file);
            $name = substr($file, $prefixLength);
            $lines[] = "{$name} {$fileHash}";
        }

        $listing = implode($lineFeed, $lines);

        return hash(self::HASH_ALGORITHM, $listing);
    }

    /**
     * Returns the hash of a file's contents, or a mark for a file that cannot be read (such a file skips its folder).
     *
     * @param string $file
     *
     * @return string
     */
    private function fileHash(string $file): string
    {
        $result = self::UNREADABLE_MARK;

        if (is_readable($file)) {
            $fileHash = hash_file(self::HASH_ALGORITHM, $file);

            if (false === $fileHash) {
                throw new UnexpectedValueException("Cannot read {$file}.");
            }

            $result = $fileHash;
        }

        return $result;
    }

    /**
     * Reads a pack of the banks folder.
     *
     * @param Pack $pack
     * @param string $directory
     *
     * @return PackContents
     */
    private function readPublic(Pack $pack, string $directory): PackContents
    {
        $files = $this->files($pack, $directory);
        $read = $this->questions($pack, $directory);
        $version = $this->sourceValue($directory, self::VERSION_PATTERN, self::VERSION_LINE);
        $reader = $this->readerFingerprint($pack);
        $filesHash = $this->filesHash($reader, $directory, $files);

        return new PackContents(
            $pack,
            $version,
            $filesHash,
            $read->questions,
            $read->outOfScopeCount,
            $read->invalidCount,
            duplicateCount: 0,
        );
    }

    /**
     * Returns the input files of a public pack.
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
            Pack::Sf8, Pack::CertTrainer, Pack::Private => $this->categoriesReader->files($directory),
            Pack::Manonlamarre => $this->topicFolderReader->files($directory),
            Pack::Merlin => $this->componentReader->files($directory),
        };
    }

    /**
     * Returns the questions of a public pack in file order.
     *
     * @param Pack $pack
     * @param string $directory
     *
     * @return ReaderResult
     */
    private function questions(Pack $pack, string $directory): ReaderResult
    {
        return match ($pack) {
            Pack::Simulator, Pack::CertificationySymfony, Pack::CertificationyPhp => $this->legacyResult($pack, $directory),
            Pack::Sf8, Pack::CertTrainer, Pack::Private => $this->categoriesReader->read($directory),
            Pack::Manonlamarre => $this->topicFolderReader->read($directory),
            Pack::Merlin => $this->componentReader->read($directory),
        };
    }

    /**
     * Returns the questions of a first-generation pack, whose readers skip nothing.
     *
     * @param Pack $pack
     * @param string $directory
     *
     * @return ReaderResult
     */
    private function legacyResult(Pack $pack, string $directory): ReaderResult
    {
        $questions = match ($pack) {
            Pack::Simulator => $this->simulatorReader->read($directory),
            Pack::CertificationyPhp => $this->certificationyReader->read($directory, Track::Php),
            default => $this->certificationyReader->read($directory, Track::Symfony),
        };

        return new ReaderResult($questions, outOfScopeCount: 0, invalidCount: 0);
    }

    /**
     * Returns the rule hash of a public pack's reader.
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
            Pack::Sf8, Pack::CertTrainer => $this->categoriesReader->fingerprint(),
            Pack::Manonlamarre => $this->topicFolderReader->fingerprint(),
            Pack::Merlin => $this->componentReader->fingerprint(),
            Pack::Private => $this->privateReaderFingerprint(),
        };
    }
}

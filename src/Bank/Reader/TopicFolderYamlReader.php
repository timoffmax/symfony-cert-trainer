<?php

declare(strict_types=1);

namespace App\Bank\Reader;

use App\Bank\ReaderResult;
use App\Bank\SourceQuestion;
use App\Bank\SourceTopic;
use App\Bank\SourceTopicMap;
use App\Support\RawData;
use Symfony\Component\Yaml\Yaml;
use UnexpectedValueException;

/**
 * Reads "<topic folder>/<sub-topic>.yaml" files of "{uuid, question, answers, help}" entries: the folder gives the
 * topic, the file the category and the first help link the doc link.
 */
final readonly class TopicFolderYamlReader
{
    private const array FILE_PATTERNS = ['*/*.yaml'];

    private const string KEY_QUESTIONS = 'questions';

    private const string KEY_UUID = 'uuid';

    private const string KEY_QUESTION = 'question';

    private const string KEY_ANSWERS = 'answers';

    private const string KEY_HELP = 'help';

    /** Splits at blanks and before an "http(s)://" glued to a link (any case); a scheme after "=", "/", "?" or "&" stays. */
    private const string LINK_SPLIT_PATTERN = '#\s+|(?<=[^\s=/?&])(?=https?://)#i';

    private const string LINK_SEPARATOR = ' ';

    private const int ONE_LINK = 1;

    private const string HASH_ALGORITHM = 'sha256';

    /**
     * Takes the shared reader rules and the topic map.
     *
     * @param ReaderSupport $support
     * @param SourceTopicMap $topicMap
     */
    public function __construct(
        private ReaderSupport $support,
        private SourceTopicMap $topicMap,
    ) {
    }

    /**
     * Returns the input files of the folder in read order.
     *
     * @param string $directory
     *
     * @return list<string>
     */
    public function files(string $directory): array
    {
        return $this->support->files($directory, self::FILE_PATTERNS);
    }

    /**
     * Returns a hash of the reading rules and the topic map, so that a rule change makes "--if-changed" import again.
     *
     * @return string
     */
    public function fingerprint(): string
    {
        $topics = $this->topicMap->fingerprint();
        $rules = [self::class, self::LINK_SPLIT_PATTERN, ReaderSupport::FIRST_LABEL, $topics];
        $json = json_encode($rules, JSON_THROW_ON_ERROR);

        return hash(self::HASH_ALGORITHM, $json);
    }

    /**
     * Returns the questions of every file of the folder.
     *
     * @param string $directory
     *
     * @return ReaderResult
     */
    public function read(string $directory): ReaderResult
    {
        $result = new ReaderResult([], outOfScopeCount: 0, invalidCount: 0);
        $paths = $this->files($directory);

        foreach ($paths as $path) {
            $fileResult = $this->fileQuestions($path);
            $result = $result->merge($fileResult);
        }

        return $result;
    }

    /**
     * Returns the questions of one file under the topic of its folder and the category of its name.
     *
     * @param string $path
     *
     * @return ReaderResult
     */
    private function fileQuestions(string $path): ReaderResult
    {
        $questions = [];
        $invalidCount = 0;
        $document = Yaml::parseFile($path);
        $fields = RawData::fields($document);
        $entries = $fields[self::KEY_QUESTIONS] ?? null;
        $isList = (is_array($entries) && array_is_list($entries));

        if (false === $isList) {
            throw new UnexpectedValueException("{$path} needs a \"questions\" list.");
        }

        $folderPath = dirname($path);
        $folder = basename($folderPath);
        $topic = $this->topicMap->folderTopic($folder);
        $fileName = pathinfo($path, PATHINFO_FILENAME);
        $category = $this->support->humanize($fileName);

        foreach ($entries as $index => $entry) {
            $entryFields = RawData::fields($entry);
            $question = $this->question($topic, $category, $entryFields, "{$path}, question {$index}");
            $invalidCount += (int)(null === $question);

            if (null !== $question) {
                $questions[] = $question;
            }
        }

        return new ReaderResult($questions, outOfScopeCount: 0, invalidCount: $invalidCount);
    }

    /**
     * Turns one entry into a source question, or null when it has no correct answer.
     *
     * @param SourceTopic $topic
     * @param string $category
     * @param array<mixed> $fields
     * @param string $place
     *
     * @return SourceQuestion|null
     */
    private function question(SourceTopic $topic, string $category, array $fields, string $place): ?SourceQuestion
    {
        $result = null;
        $uuid = $fields[self::KEY_UUID] ?? null;
        $text = $fields[self::KEY_QUESTION] ?? null;

        if ((false === is_string($uuid)) || (false === is_string($text))) {
            throw new UnexpectedValueException("{$place} needs a string uuid and question.");
        }

        $answers = $this->support->answers($fields[self::KEY_ANSWERS] ?? null, $place);
        $help = $this->support->optionalText($fields[self::KEY_HELP] ?? null, $place);
        $links = $this->links($help);
        $moreLinks = (self::ONE_LINK < count($links));
        $allLinks = implode(self::LINK_SEPARATOR, $links);

        if ($this->support->isUsable($answers)) {
            $result = new SourceQuestion(
                $topic->track,
                $category,
                $text,
                $answers,
                shuffleAnswers: true,
                docPath: $links[0] ?? null,
                help: ($moreLinks ? $allLinks : null),
                sourceId: $uuid,
                assignment: $topic->assignment,
            );
        }

        return $result;
    }

    /**
     * Returns the links of the help field; some entries list several, separated by blanks or glued together.
     *
     * @param string|null $help
     *
     * @return list<string>
     */
    private function links(?string $help): array
    {
        $text = (string)$help;
        $parts = preg_split(self::LINK_SPLIT_PATTERN, $text, flags: PREG_SPLIT_NO_EMPTY);

        return (false === $parts) ? [] : $parts;
    }
}

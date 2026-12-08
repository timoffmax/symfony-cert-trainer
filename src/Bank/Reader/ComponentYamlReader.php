<?php

declare(strict_types=1);

namespace App\Bank\Reader;

use App\Bank\ReaderResult;
use App\Bank\SourceAnswer;
use App\Bank\SourceQuestion;
use App\Bank\SourceTopic;
use App\Bank\SourceTopicMap;
use App\Support\RawData;
use Symfony\Component\Yaml\Yaml;
use UnexpectedValueException;

/**
 * Reads the component YAML format: "<group>/<component>.yaml" files holding a list of "{question, code_snippet,
 * correction_help, answers}" entries. It has no ids, so the key comes from the normalised text (code included).
 */
final readonly class ComponentYamlReader
{
    private const array FILE_PATTERNS = ['*/*.yaml'];

    private const string KEY_QUESTION = 'question';

    private const string KEY_CODE = 'code_snippet';

    private const string KEY_HELP_LINKS = 'correction_help';

    private const string KEY_ANSWERS = 'answers';

    /** The console highlight tags of the texts; the pages show plain text. */
    private const string INFO_TAG_PATTERN = '#</?info>#';

    private const string NO_TEXT = '';

    private const string GROUP_SEPARATOR = '/';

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
        $rules = [self::class, self::INFO_TAG_PATTERN, ReaderSupport::FIRST_LABEL, $topics];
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
     * Returns the questions of one component file.
     *
     * @param string $path
     *
     * @return ReaderResult
     */
    private function fileQuestions(string $path): ReaderResult
    {
        $questions = [];
        $invalidCount = 0;
        $entries = Yaml::parseFile($path);
        $isList = (is_array($entries) && array_is_list($entries));

        if (false === $isList) {
            throw new UnexpectedValueException("{$path} needs a question list.");
        }

        $topic = $this->topic($path);
        $component = pathinfo($path, PATHINFO_FILENAME);
        $category = $this->support->humanize($component);

        foreach ($entries as $index => $entry) {
            $fields = RawData::fields($entry);
            $question = $this->question($topic, $category, $fields, "{$path}, question {$index}");
            $invalidCount += (int)(null === $question);

            if (null !== $question) {
                $questions[] = $question;
            }
        }

        return new ReaderResult($questions, outOfScopeCount: 0, invalidCount: $invalidCount);
    }

    /**
     * Returns the topic of the "<group>/<component>" name of the file.
     *
     * @param string $path
     *
     * @return SourceTopic
     */
    private function topic(string $path): SourceTopic
    {
        $folderPath = dirname($path);
        $group = basename($folderPath);
        $component = pathinfo($path, PATHINFO_FILENAME);
        $separator = self::GROUP_SEPARATOR;

        return $this->topicMap->componentTopic("{$group}{$separator}{$component}");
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
        $text = $fields[self::KEY_QUESTION] ?? null;

        if (false === is_string($text)) {
            throw new UnexpectedValueException("{$place} needs a string question.");
        }

        $code = $this->support->optionalText($fields[self::KEY_CODE] ?? null, $place);
        $plainText = $this->plain($text);
        $fullText = $this->support->withCode($plainText, $code);
        $answers = $this->support->answers($fields[self::KEY_ANSWERS] ?? null, $place);
        $plainAnswers = $this->plainAnswers($answers);
        $docPath = $this->firstLink($fields[self::KEY_HELP_LINKS] ?? null, $place);

        if ($this->support->isUsable($plainAnswers)) {
            $result = new SourceQuestion(
                $topic->track,
                $category,
                $fullText,
                $plainAnswers,
                shuffleAnswers: true,
                docPath: $docPath,
                help: null,
                assignment: $topic->assignment,
            );
        }

        return $result;
    }

    /**
     * Returns the text without its console highlight tags.
     *
     * @param string $text
     *
     * @return string
     */
    private function plain(string $text): string
    {
        return (string)preg_replace(self::INFO_TAG_PATTERN, self::NO_TEXT, $text);
    }

    /**
     * Returns the answers with plain texts.
     *
     * @param list<SourceAnswer> $answers
     *
     * @return list<SourceAnswer>
     */
    private function plainAnswers(array $answers): array
    {
        $result = [];

        foreach ($answers as $answer) {
            $text = $this->plain($answer->text);
            $result[] = new SourceAnswer($answer->label, $text, $answer->correct);
        }

        return $result;
    }

    /**
     * Returns the first link of the correction help list (the pages show one doc link), or null.
     *
     * @param mixed $links
     * @param string $place
     *
     * @return string|null
     */
    private function firstLink(mixed $links, string $place): ?string
    {
        $fields = RawData::fields($links);
        $entries = array_values($fields);
        $first = $entries[0] ?? null;

        return $this->support->optionalText($first, $place);
    }
}

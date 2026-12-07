<?php

declare(strict_types=1);

namespace App\Bank\Reader;

use App\Bank\SourceAnswer;
use App\Bank\SourceQuestion;
use App\Enum\Track;
use App\Support\RawData;
use Symfony\Component\Yaml\Yaml;
use UnexpectedValueException;

/**
 * Reads the certificationy YAML files of one pack folder into source questions, files in name order.
 */
final readonly class CertificationyYamlReader
{
    private const string FILE_PATTERN = '*.yml';

    private const string KEY_CATEGORY = 'category';

    private const string KEY_QUESTIONS = 'questions';

    private const string KEY_QUESTION = 'question';

    private const string KEY_ANSWERS = 'answers';

    private const string KEY_VALUE = 'value';

    private const string KEY_CORRECT = 'correct';

    private const string KEY_SHUFFLE = 'shuffle';

    private const string KEY_HELP = 'help';

    private const string FIRST_LABEL = 'A';

    private const string TRUE_TEXT = 'true';

    private const string FALSE_TEXT = 'false';

    private const bool DEFAULT_SHUFFLE = true;

    private const string HASH_ALGORITHM = 'sha256';

    /**
     * Returns the input files of the pack in read order.
     *
     * @param string $directory
     *
     * @return list<string>
     */
    public function files(string $directory): array
    {
        $filePattern = self::FILE_PATTERN;
        $paths = glob("{$directory}/{$filePattern}");
        $result = (false === $paths) ? [] : $paths;
        sort($result);

        return $result;
    }

    /**
     * Returns a hash of the reading rules (shuffle default, labels, scalar texts), so that a rule change makes
     * "--if-changed" import again.
     *
     * @return string
     */
    public function fingerprint(): string
    {
        $rules = [self::DEFAULT_SHUFFLE, self::FIRST_LABEL, self::TRUE_TEXT, self::FALSE_TEXT];
        $json = json_encode($rules, JSON_THROW_ON_ERROR);

        return hash(self::HASH_ALGORITHM, $json);
    }

    /**
     * Returns the questions of every YAML file of the folder.
     *
     * @param string $directory
     * @param Track $track
     *
     * @return list<SourceQuestion>
     */
    public function read(string $directory, Track $track): array
    {
        $result = [];
        $paths = $this->files($directory);

        foreach ($paths as $path) {
            $questions = $this->fileQuestions($path, $track);
            array_push($result, ...$questions);
        }

        return $result;
    }

    /**
     * Returns the questions of one YAML file under its category.
     *
     * @param string $path
     * @param Track $track
     *
     * @return list<SourceQuestion>
     */
    private function fileQuestions(string $path, Track $track): array
    {
        $result = [];
        $document = Yaml::parseFile($path);
        $fields = RawData::fields($document);
        $category = $fields[self::KEY_CATEGORY] ?? null;
        $entries = $fields[self::KEY_QUESTIONS] ?? null;
        $isUsable = (is_string($category) && is_array($entries) && array_is_list($entries));

        if (false === $isUsable) {
            throw new UnexpectedValueException("{$path} needs a category and a question list.");
        }

        foreach ($entries as $index => $entry) {
            $result[] = $this->question($track, $category, $entry, "{$path}, question {$index}");
        }

        return $result;
    }

    /**
     * Turns one YAML entry into a source question.
     *
     * @param Track $track
     * @param string $category
     * @param mixed $entry
     * @param string $place
     *
     * @return SourceQuestion
     */
    private function question(Track $track, string $category, mixed $entry, string $place): SourceQuestion
    {
        $fields = RawData::fields($entry);
        $text = $fields[self::KEY_QUESTION] ?? null;
        $answers = $fields[self::KEY_ANSWERS] ?? null;
        $shuffle = $fields[self::KEY_SHUFFLE] ?? self::DEFAULT_SHUFFLE;
        $help = $fields[self::KEY_HELP] ?? null;
        $hasShape = (is_string($text) && is_array($answers) && array_is_list($answers) && is_bool($shuffle));
        $hasContent = (([] !== $answers) && ((null === $help) || is_string($help)));

        if ((false === $hasShape) || (false === $hasContent)) {
            throw new UnexpectedValueException("{$place} has the wrong shape.");
        }

        $sourceAnswers = $this->answers($answers, $place);

        return new SourceQuestion(
            $track,
            $category,
            $text,
            $sourceAnswers,
            shuffleAnswers: $shuffle,
            docPath: null,
            help: $help,
        );
    }

    /**
     * Returns the answers in file order, labelled A, B, C...
     *
     * @param list<mixed> $answers
     * @param string $place
     *
     * @return list<SourceAnswer>
     */
    private function answers(array $answers, string $place): array
    {
        $result = [];
        $label = self::FIRST_LABEL;

        foreach ($answers as $answer) {
            $fields = RawData::fields($answer);
            $value = $fields[self::KEY_VALUE] ?? null;
            $isCorrect = $fields[self::KEY_CORRECT] ?? null;

            if (false === is_bool($isCorrect)) {
                throw new UnexpectedValueException("{$place}: every answer needs a true or false \"correct\".");
            }

            $answerText = $this->scalarText($value, $place);
            $result[] = new SourceAnswer($label, $answerText, $isCorrect);
            $label = str_increment($label);
        }

        return $result;
    }

    /**
     * Returns an answer value as text; YAML reads some unquoted values as numbers or booleans.
     *
     * @param mixed $value
     * @param string $place
     *
     * @return string
     */
    private function scalarText(mixed $value, string $place): string
    {
        $isNumber = (is_int($value) || is_float($value));

        return match (true) {
            is_string($value) => $value,
            $isNumber => (string)$value,
            (true === $value) => self::TRUE_TEXT,
            (false === $value) => self::FALSE_TEXT,
            default => throw new UnexpectedValueException("{$place}: an answer value must be a scalar."),
        };
    }
}

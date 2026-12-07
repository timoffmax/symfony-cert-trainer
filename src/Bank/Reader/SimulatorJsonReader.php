<?php

declare(strict_types=1);

namespace App\Bank\Reader;

use App\Bank\Simulator\SimulatorConverter;
use App\Bank\Simulator\SimulatorFiles;
use App\Bank\SourceAnswer;
use App\Bank\SourceQuestion;
use App\Enum\Track;
use UnexpectedValueException;

/**
 * Reads the simulator JSON files (written by app:bank:convert-simulator) into source questions.
 */
final readonly class SimulatorJsonReader
{
    /** The category is the text's "Topic: " prefix. */
    private const string CATEGORY_PATTERN = '/^([A-Za-z][A-Za-z0-9 .()+]*): /';

    /** The category of the few questions without a prefix, by their doc page. */
    private const array DOC_PATH_CATEGORIES = [
        'sf-doc/forms.rst' => 'Forms',
        'sf-doc/templates.rst' => 'Twig',
        'sf-doc/service_container.rst' => 'Dependency Injection',
    ];

    private const string NO_CATEGORY = '';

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
        $result = [];
        $extension = SimulatorFiles::JSON_EXTENSION;
        $names = array_keys(SimulatorFiles::TRACKS);

        foreach ($names as $name) {
            $result[] = "{$directory}/{$name}{$extension}";
        }

        return $result;
    }

    /**
     * Returns a hash of the category rules, so that a rule change makes "--if-changed" import again.
     *
     * @return string
     */
    public function fingerprint(): string
    {
        $rules = [self::CATEGORY_PATTERN, self::DOC_PATH_CATEGORIES, self::NO_CATEGORY];
        $json = json_encode($rules, JSON_THROW_ON_ERROR);

        return hash(self::HASH_ALGORITHM, $json);
    }

    /**
     * Returns the questions of both files, Symfony track first.
     *
     * @param string $directory
     *
     * @return list<SourceQuestion>
     */
    public function read(string $directory): array
    {
        $result = [];
        $extension = SimulatorFiles::JSON_EXTENSION;

        foreach (SimulatorFiles::TRACKS as $name => $track) {
            $path = "{$directory}/{$name}{$extension}";
            $entries = $this->entries($path);

            foreach ($entries as $entry) {
                $result[] = $this->question($track, $entry, $path);
            }
        }

        return $result;
    }

    /**
     * Returns the question entries of one JSON file.
     *
     * @param string $path
     *
     * @return list<mixed>
     */
    private function entries(string $path): array
    {
        $json = file_get_contents($path);

        if (false === $json) {
            throw new UnexpectedValueException("Cannot read {$path}.");
        }

        $document = json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR);
        $result = $document[SimulatorConverter::KEY_QUESTIONS] ?? null;
        $isList = (is_array($result) && array_is_list($result));

        if (false === $isList) {
            throw new UnexpectedValueException("{$path} has no question list.");
        }

        return $result;
    }

    /**
     * Turns one entry into a source question; the bank marks correct answers by label.
     *
     * @param Track $track
     * @param mixed $entry
     * @param string $path
     *
     * @return SourceQuestion
     */
    private function question(Track $track, mixed $entry, string $path): SourceQuestion
    {
        $text = $entry[SimulatorConverter::KEY_TEXT] ?? null;
        $answers = $entry[SimulatorConverter::KEY_ANSWERS] ?? null;
        $correctLabels = $entry[SimulatorConverter::KEY_CORRECT] ?? null;
        $docPath = $entry[SimulatorConverter::KEY_DOC] ?? null;
        $help = $entry[SimulatorConverter::KEY_HELP] ?? null;
        $isUsable = (is_string($text) && is_array($answers) && is_array($correctLabels));
        $isUsable = $isUsable && ((null === $docPath) || is_string($docPath)) && ((null === $help) || is_string($help));

        if (false === $isUsable) {
            throw new UnexpectedValueException("{$path} holds an entry of the wrong shape.");
        }

        $sourceAnswers = $this->answers($answers, $correctLabels);
        $category = $this->category($text, $docPath);

        return new SourceQuestion(
            $track,
            $category,
            $text,
            $sourceAnswers,
            shuffleAnswers: true,
            docPath: $docPath,
            help: $help,
        );
    }

    /**
     * Returns the answers in file order.
     *
     * @param array<mixed> $answers
     * @param array<mixed> $correctLabels
     *
     * @return list<SourceAnswer>
     */
    private function answers(array $answers, array $correctLabels): array
    {
        $result = [];

        foreach ($answers as $label => $answerText) {
            $labelText = (string)$label;
            $isCorrect = in_array($labelText, $correctLabels, strict: true);
            $result[] = new SourceAnswer($labelText, (string)$answerText, $isCorrect);
        }

        return $result;
    }

    /**
     * Returns the "Topic: " prefix of the text, else the category of its doc page, else an empty label.
     *
     * @param string $text
     * @param string|null $docPath
     *
     * @return string
     */
    private function category(string $text, ?string $docPath): string
    {
        $matches = [];
        $hasPrefix = (1 === preg_match(self::CATEGORY_PATTERN, $text, $matches));
        $docCategory = self::DOC_PATH_CATEGORIES[(string)$docPath] ?? self::NO_CATEGORY;

        return match ($hasPrefix) {
            true => $matches[1],
            false => $docCategory,
        };
    }
}

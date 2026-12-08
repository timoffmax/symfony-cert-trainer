<?php

declare(strict_types=1);

namespace App\Bank;

use App\Enum\ExamTopic;
use App\Enum\Relevance;
use App\Enum\Track;
use UnexpectedValueException;

/**
 * Maps the topic names that the newer packs give as file, folder or component names to a track, an exam topic and a
 * relevance; an unknown name fails.
 */
final readonly class SourceTopicMap
{
    private const string HASH_ALGORITHM = 'sha256';

    private const string KIND_FILE = 'file';

    private const string KIND_FOLDER = 'folder';

    private const string KIND_COMPONENT = 'component';

    /** Topic file names (without the extension) of the categories YAML and choices JSON formats. */
    public const array FILE_TOPICS = [
        'architecture' => [Track::Symfony, ExamTopic::SymfonyArchitecture, Relevance::Current],
        'automated-tests' => [Track::Symfony, ExamTopic::AutomatedTests, Relevance::Current],
        'console' => [Track::Symfony, ExamTopic::Console, Relevance::Current],
        'controllers' => [Track::Symfony, ExamTopic::Controllers, Relevance::Current],
        'dependency-injection' => [Track::Symfony, ExamTopic::DependencyInjection, Relevance::Current],
        'forms' => [Track::Symfony, ExamTopic::Forms, Relevance::Current],
        'http' => [Track::Symfony, ExamTopic::Http, Relevance::Current],
        'http-caching' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Legacy],
        'messenger' => [Track::Symfony, ExamTopic::Messenger, Relevance::Current],
        'miscellaneous' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'php' => [Track::Php, ExamTopic::Php, Relevance::Current],
        'php-web-security' => [Track::Php, ExamTopic::Php, Relevance::Current],
        'routing' => [Track::Symfony, ExamTopic::Routing, Relevance::Current],
        'security' => [Track::Symfony, ExamTopic::Security, Relevance::Current],
        'testing' => [Track::Symfony, ExamTopic::AutomatedTests, Relevance::Current],
        'twig' => [Track::Symfony, ExamTopic::Twig, Relevance::Current],
        'validation' => [Track::Symfony, ExamTopic::DataValidation, Relevance::Current],
    ];

    /** Topic folder names of the topic-folder YAML format. */
    public const array FOLDER_TOPICS = [
        'Console' => [Track::Symfony, ExamTopic::Console, Relevance::Current],
        'automated_tests' => [Track::Symfony, ExamTopic::AutomatedTests, Relevance::Current],
        'controllers' => [Track::Symfony, ExamTopic::Controllers, Relevance::Current],
        'data_validation' => [Track::Symfony, ExamTopic::DataValidation, Relevance::Current],
        'dependency_injection' => [Track::Symfony, ExamTopic::DependencyInjection, Relevance::Current],
        'forms' => [Track::Symfony, ExamTopic::Forms, Relevance::Current],
        'http' => [Track::Symfony, ExamTopic::Http, Relevance::Current],
        'http_caching' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Legacy],
        'miscellaneous' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'php_and_web_security' => [Track::Php, ExamTopic::Php, Relevance::Current],
        'routing' => [Track::Symfony, ExamTopic::Routing, Relevance::Current],
        'security' => [Track::Symfony, ExamTopic::Security, Relevance::Current],
        'symfony_architecture' => [Track::Symfony, ExamTopic::SymfonyArchitecture, Relevance::Current],
        'templating_with_twig' => [Track::Symfony, ExamTopic::Twig, Relevance::Current],
    ];

    /** "<group>/<component>" names of the component YAML format. */
    public const array COMPONENT_TOPICS = [
        'php/arrays' => [Track::Php, ExamTopic::Php, Relevance::Current],
        'php/basics' => [Track::Php, ExamTopic::Php, Relevance::Current],
        'php/data_format_and_types' => [Track::Php, ExamTopic::Php, Relevance::Current],
        'php/object_oriented_programming' => [Track::Php, ExamTopic::Php, Relevance::Current],
        'php/psr' => [Track::Symfony, ExamTopic::SymfonyArchitecture, Relevance::Current],
        'twig/twig' => [Track::Symfony, ExamTopic::Twig, Relevance::Current],
        'symfony/browser_kit' => [Track::Symfony, ExamTopic::AutomatedTests, Relevance::Current],
        'symfony/cache' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/clock' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/config' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/console' => [Track::Symfony, ExamTopic::Console, Relevance::Current],
        'symfony/dependency_injection' => [Track::Symfony, ExamTopic::DependencyInjection, Relevance::Current],
        'symfony/dom_crawler' => [Track::Symfony, ExamTopic::AutomatedTests, Relevance::Current],
        'symfony/dotenv' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/event_dispatcher' => [Track::Symfony, ExamTopic::SymfonyArchitecture, Relevance::Current],
        'symfony/expression_language' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/filesystem' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/form' => [Track::Symfony, ExamTopic::Forms, Relevance::Current],
        'symfony/http_client' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/http_foundation' => [Track::Symfony, ExamTopic::Http, Relevance::Current],
        'symfony/http_kernel' => [Track::Symfony, ExamTopic::SymfonyArchitecture, Relevance::Current],
        'symfony/intl' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/lock' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/messenger' => [Track::Symfony, ExamTopic::Messenger, Relevance::Current],
        'symfony/options_resolver' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/password_hasher' => [Track::Symfony, ExamTopic::Security, Relevance::Current],
        'symfony/process' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/property_access' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/property_info' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/routing' => [Track::Symfony, ExamTopic::Routing, Relevance::Current],
        'symfony/runtime' => [Track::Symfony, ExamTopic::SymfonyArchitecture, Relevance::Current],
        'symfony/security' => [Track::Symfony, ExamTopic::Security, Relevance::Current],
        'symfony/serializer' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/translation' => [Track::Symfony, ExamTopic::Twig, Relevance::Current],
        'symfony/validator' => [Track::Symfony, ExamTopic::DataValidation, Relevance::Current],
        'symfony/var_dumper' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/var_exporter' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
        'symfony/yaml' => [Track::Symfony, ExamTopic::Miscellaneous, Relevance::Current],
    ];

    /**
     * Returns the topic of a topic file name, or fails when the map does not know it.
     *
     * @param string $name
     *
     * @return SourceTopic
     */
    public function fileTopic(string $name): SourceTopic
    {
        return $this->topic(self::FILE_TOPICS, $name, self::KIND_FILE);
    }

    /**
     * Returns the topic of a topic folder name, or fails when the map does not know it.
     *
     * @param string $name
     *
     * @return SourceTopic
     */
    public function folderTopic(string $name): SourceTopic
    {
        return $this->topic(self::FOLDER_TOPICS, $name, self::KIND_FOLDER);
    }

    /**
     * Returns the topic of a "<group>/<component>" name, or fails when the map does not know it.
     *
     * @param string $name
     *
     * @return SourceTopic
     */
    public function componentTopic(string $name): SourceTopic
    {
        return $this->topic(self::COMPONENT_TOPICS, $name, self::KIND_COMPONENT);
    }

    /**
     * Returns a hash of the three maps, so that a map change makes "--if-changed" import again.
     *
     * @return string
     */
    public function fingerprint(): string
    {
        $maps = [self::FILE_TOPICS, self::FOLDER_TOPICS, self::COMPONENT_TOPICS];
        $json = json_encode($maps, JSON_THROW_ON_ERROR);

        return hash(self::HASH_ALGORITHM, $json);
    }

    /**
     * Looks the name up in one map.
     *
     * @param array<string, array{Track, ExamTopic, Relevance}> $map
     * @param string $name
     * @param string $kind
     *
     * @return SourceTopic
     */
    private function topic(array $map, string $name, string $kind): SourceTopic
    {
        $entry = $map[$name] ?? null;

        if (null === $entry) {
            throw new UnexpectedValueException("The topic {$kind} \"{$name}\" has no exam topic.");
        }

        [$track, $topic, $relevance] = $entry;
        $assignment = new TopicAssignment($topic, $relevance);

        return new SourceTopic($track, $assignment);
    }
}

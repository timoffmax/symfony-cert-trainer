<?php

declare(strict_types=1);

namespace App\Bank;

use App\Enum\ExamTopic;
use App\Enum\Relevance;
use App\Enum\Track;
use UnexpectedValueException;

/**
 * Maps each raw bank category, per track, to a Symfony 8 exam topic and a relevance; an unknown category fails.
 */
final readonly class CategoryTopicMap
{
    private const string HASH_ALGORITHM = 'sha256';

    /** Track value => raw category label => [topic, relevance]. Both banks share the labels of one track. */
    public const array MAP = [
        Track::Symfony->value => [
            'Architecture' => [ExamTopic::SymfonyArchitecture, Relevance::Current],
            'Automated tests' => [ExamTopic::AutomatedTests, Relevance::Current],
            'Bundles' => [ExamTopic::SymfonyArchitecture, Relevance::Outdated],
            'Configuration' => [ExamTopic::Miscellaneous, Relevance::Current],
            'Console' => [ExamTopic::Console, Relevance::Current],
            'Controllers' => [ExamTopic::Controllers, Relevance::Current],
            'Dependency Injection' => [ExamTopic::DependencyInjection, Relevance::Current],
            'Forms' => [ExamTopic::Forms, Relevance::Current],
            'HTTP' => [ExamTopic::Http, Relevance::Current],
            'HTTP Cache' => [ExamTopic::Miscellaneous, Relevance::Legacy],
            'MapQueryParameter' => [ExamTopic::Controllers, Relevance::Current],
            'MapQueryString' => [ExamTopic::Controllers, Relevance::Current],
            'MapRequestPayload' => [ExamTopic::Controllers, Relevance::Current],
            'Messenger' => [ExamTopic::Messenger, Relevance::Current],
            'Miscellaneous' => [ExamTopic::Miscellaneous, Relevance::Current],
            'PHP' => [ExamTopic::Php, Relevance::Current],
            'PHP Standards Recommendations' => [ExamTopic::SymfonyArchitecture, Relevance::Current],
            'Routing' => [ExamTopic::Routing, Relevance::Current],
            'Security' => [ExamTopic::Security, Relevance::Current],
            'Serializer' => [ExamTopic::Miscellaneous, Relevance::Current],
            'Standardization' => [ExamTopic::SymfonyArchitecture, Relevance::Current],
            'Symfony3' => [ExamTopic::Miscellaneous, Relevance::Outdated],
            'Templating' => [ExamTopic::Twig, Relevance::Current],
            'Testing' => [ExamTopic::AutomatedTests, Relevance::Current],
            'The Command Line' => [ExamTopic::Console, Relevance::Current],
            'Twig' => [ExamTopic::Twig, Relevance::Current],
            'Validation' => [ExamTopic::DataValidation, Relevance::Current],
        ],
        Track::Php->value => [
            'Abstract classes' => [ExamTopic::Php, Relevance::Current],
            'Abstract Classes' => [ExamTopic::Php, Relevance::Current],
            'Anonymous Classes' => [ExamTopic::Php, Relevance::Current],
            'Arrays' => [ExamTopic::Php, Relevance::Current],
            'Arrow Functions (PHP 7.4+)' => [ExamTopic::Php, Relevance::Current],
            'Attributes' => [ExamTopic::Php, Relevance::Current],
            'Basics' => [ExamTopic::Php, Relevance::Current],
            'Closures' => [ExamTopic::Php, Relevance::Current],
            'Covariance and Contravariance' => [ExamTopic::Php, Relevance::Current],
            'Data Formats' => [ExamTopic::Php, Relevance::Current],
            'Databases' => [ExamTopic::Php, Relevance::Current],
            'Enumerations' => [ExamTopic::Php, Relevance::Current],
            'Error handling' => [ExamTopic::Php, Relevance::Current],
            'Error Handling' => [ExamTopic::Php, Relevance::Current],
            'Errors' => [ExamTopic::Php, Relevance::Current],
            'Exceptions' => [ExamTopic::Php, Relevance::Current],
            'Extensions' => [ExamTopic::Php, Relevance::Current],
            'Fibers' => [ExamTopic::Php, Relevance::Current],
            'Function Handling' => [ExamTopic::Php, Relevance::Current],
            'Functions' => [ExamTopic::Php, Relevance::Current],
            'Generators' => [ExamTopic::Php, Relevance::Current],
            'HTTP' => [ExamTopic::Http, Relevance::Current],
            'Input/Output' => [ExamTopic::Php, Relevance::Current],
            'Interfaces' => [ExamTopic::Php, Relevance::Current],
            'Late Static Bindings' => [ExamTopic::Php, Relevance::Current],
            'Magic Methods' => [ExamTopic::Php, Relevance::Current],
            'Namespaces' => [ExamTopic::Php, Relevance::Current],
            'OOP' => [ExamTopic::Php, Relevance::Current],
            'OOP Final' => [ExamTopic::Php, Relevance::Current],
            'OOP Iterations' => [ExamTopic::Php, Relevance::Current],
            'OOP Late Static Bindings' => [ExamTopic::Php, Relevance::Current],
            'OOP Overloading' => [ExamTopic::Php, Relevance::Current],
            'OOP Scope Resolution' => [ExamTopic::Php, Relevance::Current],
            'OOP Static' => [ExamTopic::Php, Relevance::Current],
            'OOP Variance' => [ExamTopic::Php, Relevance::Current],
            'OOP Visibility' => [ExamTopic::Php, Relevance::Current],
            'PHP 8.0' => [ExamTopic::Php, Relevance::Current],
            'PHP 8.1' => [ExamTopic::Php, Relevance::Current],
            'PHP 8.2' => [ExamTopic::Php, Relevance::Current],
            'Security' => [ExamTopic::Php, Relevance::Current],
            'SPL' => [ExamTopic::Php, Relevance::Current],
            'SPL Data Structures' => [ExamTopic::Php, Relevance::Current],
            'SPL Exceptions' => [ExamTopic::Php, Relevance::Current],
            'SPL Iterators' => [ExamTopic::Php, Relevance::Current],
            'Strings and Patterns' => [ExamTopic::Php, Relevance::Current],
            'Tokens' => [ExamTopic::Php, Relevance::Current],
            'Traits' => [ExamTopic::Php, Relevance::Current],
            'Type System' => [ExamTopic::Php, Relevance::Current],
            'Web Features' => [ExamTopic::Php, Relevance::Current],
        ],
    ];

    /**
     * Returns the topic and relevance of a category, or fails when the map does not know it.
     *
     * @param Track $track
     * @param string $category
     *
     * @return TopicAssignment
     */
    public function assign(Track $track, string $category): TopicAssignment
    {
        $entry = self::MAP[$track->value][$category] ?? null;

        if (null === $entry) {
            throw new UnexpectedValueException("The {$track->value} category \"{$category}\" has no exam topic.");
        }

        [$topic, $relevance] = $entry;

        return new TopicAssignment($topic, $relevance);
    }

    /**
     * Tells whether the map knows the category of that track.
     *
     * @param Track $track
     * @param string $category
     *
     * @return bool
     */
    public function knows(Track $track, string $category): bool
    {
        return isset(self::MAP[$track->value][$category]);
    }

    /**
     * Returns a hash of the map, so that a map change makes "--if-changed" import again.
     *
     * @return string
     */
    public function fingerprint(): string
    {
        $json = json_encode(self::MAP, JSON_THROW_ON_ERROR);

        return hash(self::HASH_ALGORITHM, $json);
    }
}

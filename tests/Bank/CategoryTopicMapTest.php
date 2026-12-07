<?php

declare(strict_types=1);

namespace App\Tests\Bank;

use App\Bank\CategoryTopicMap;
use App\Bank\Reader\CertificationyYamlReader;
use App\Bank\Reader\SimulatorJsonReader;
use App\Enum\ExamTopic;
use App\Enum\Relevance;
use App\Enum\Track;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class CategoryTopicMapTest extends TestCase
{
    private const string BANKS_DIR = __DIR__ . '/../../banks';

    public function testEveryCategoryOfTheCommittedBanksIsMapped(): void
    {
        $banksDirectory = self::BANKS_DIR;
        $questions = [
            ...new SimulatorJsonReader()->read("{$banksDirectory}/simulator"),
            ...new CertificationyYamlReader()->read("{$banksDirectory}/certificationy-symfony", Track::Symfony),
            ...new CertificationyYamlReader()->read("{$banksDirectory}/certificationy-php", Track::Php),
        ];
        $map = new CategoryTopicMap();
        $unmapped = [];

        foreach ($questions as $question) {
            if (false === $map->knows($question->track, $question->category)) {
                $unmapped["{$question->track->value}: {$question->category}"] = true;
            }
        }

        self::assertCount(991, $questions);
        self::assertSame([], array_keys($unmapped));
    }

    public function testTheExamHasFourteenTopicsNamedAsTheExamPageWritesThem(): void
    {
        $labels = array_map(static fn (ExamTopic $topic): string => $topic->label(), ExamTopic::cases());

        self::assertSame(['PHP', 'HTTP', 'Symfony Architecture', 'Controllers', 'Routing', 'Templating with Twig', 'Forms', 'Data Validation', 'Dependency Injection', 'Security', 'Messenger', 'Console', 'Automated Tests', 'Miscellaneous'], $labels);
    }

    /**
     * @return iterable<string, array{Track, string, ExamTopic, Relevance}>
     */
    public static function specialCategories(): iterable
    {
        yield 'simulator http cache' => [Track::Symfony, 'HTTP Cache', ExamTopic::Miscellaneous, Relevance::Legacy];
        yield 'symfony3' => [Track::Symfony, 'Symfony3', ExamTopic::Miscellaneous, Relevance::Outdated];
        yield 'bundles' => [Track::Symfony, 'Bundles', ExamTopic::SymfonyArchitecture, Relevance::Outdated];
        yield 'messenger' => [Track::Symfony, 'Messenger', ExamTopic::Messenger, Relevance::Current];
        yield 'twig' => [Track::Symfony, 'Templating', ExamTopic::Twig, Relevance::Current];
        yield 'php http' => [Track::Php, 'HTTP', ExamTopic::Http, Relevance::Current];
        yield 'php security' => [Track::Php, 'Security', ExamTopic::Php, Relevance::Current];
    }

    #[DataProvider('specialCategories')]
    public function testMapsCategoryToTopicAndRelevance(
        Track $track,
        string $category,
        ExamTopic $topic,
        Relevance $relevance,
    ): void {
        $assignment = new CategoryTopicMap()->assign($track, $category);

        self::assertSame($topic, $assignment->topic);
        self::assertSame($relevance, $assignment->relevance);
    }

    public function testCertificationyHttpCacheFileIsLegacy(): void
    {
        $banksDirectory = self::BANKS_DIR;
        $questions = new CertificationyYamlReader()->read("{$banksDirectory}/certificationy-symfony", Track::Symfony);
        $map = new CategoryTopicMap();
        $cacheQuestions = 0;

        foreach ($questions as $question) {
            if ('HTTP Cache' === $question->category) {
                ++$cacheQuestions;
                self::assertSame(Relevance::Legacy, $map->assign($question->track, $question->category)->relevance);
            }
        }

        self::assertSame(9, $cacheQuestions);
    }

    public function testUnknownCategoryFails(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('"Cooking"');

        new CategoryTopicMap()->assign(Track::Symfony, 'Cooking');
    }
}

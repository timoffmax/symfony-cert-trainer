<?php

declare(strict_types=1);

namespace App\Tests\Quiz;

use App\Enum\AttemptMode;
use App\Enum\AttemptScope;
use App\Enum\AttemptSource;
use App\Enum\Relevance;
use App\Enum\Track;
use App\Quiz\CategoryOption;
use App\Quiz\QuizSetup;
use App\Quiz\QuizSetupParser;
use App\Quiz\QuizSetupResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class QuizSetupParserTest extends TestCase
{
    private const string FORMS = 'symfony:Forms';

    private const string BUNDLES = 'symfony:Bundles';

    public function testEmptyLengthDefaultsToTenForTraining(): void
    {
        $result = $this->parse(['source' => 'simulator', 'scope' => 'symfony', 'mode' => 'training', 'length' => '']);

        self::assertSame([], $result->messages());
        self::assertSame(10, $result->setup?->length);
        self::assertSame(AttemptScope::Symfony, $result->setup->scope);
        self::assertSame([], $result->setup->categoryKeys);
    }

    public function testEmptyLengthDefaultsTo75ForExamAndMixedRuns(): void
    {
        $exam = $this->parse(['source' => 'simulator', 'scope' => 'symfony', 'mode' => 'exam']);
        $mixed = $this->parse(['source' => 'simulator', 'scope' => 'mixed', 'mode' => 'training']);

        self::assertSame(75, $exam->setup?->length);
        self::assertSame(75, $mixed->setup?->length);
        self::assertTrue($mixed->setup->isMixed());
    }

    public function testCertificationyTakesTheTickedCategoriesAndNoScope(): void
    {
        $result = $this->parse(['source' => 'certificationy', 'scope' => 'mixed', 'mode' => 'exam', 'categories' => [self::FORMS], 'length' => '20']);

        self::assertSame(AttemptSource::Certificationy, $result->setup?->source);
        self::assertNull($result->setup->scope);
        self::assertSame(AttemptMode::Exam, $result->setup->mode);
        self::assertSame([self::FORMS], $result->setup->categoryKeys);
        self::assertSame(20, $result->setup->length);
    }

    public function testBothBanksNeedAScopeAndACategory(): void
    {
        $result = $this->parse(['source' => 'both', 'mode' => 'training']);

        self::assertNull($result->setup);
        self::assertContains('Choose a simulator scope.', $result->messages());
        self::assertContains('Tick at least one certificationy category.', $result->messages());
    }

    public function testKeysEachErrorByItsField(): void
    {
        $result = $this->parse(['source' => 'both', 'mode' => 'drill', 'categories' => ['symfony:Nope'], 'length' => 'ten']);

        self::assertSame([
            'mode' => ['Choose training or exam.'],
            'scope' => ['Choose a simulator scope.'],
            'categories' => ['A ticked category does not exist.'],
            'length' => ['Choose one of the offered lengths.'],
        ], $result->errors);

        $missing = $this->parse(['mode' => 'training']);

        self::assertSame(['source' => ['Choose a source.']], $missing->errors);
    }

    public function testAnEmptyLengthWithNoModeIsNoLengthError(): void
    {
        $empty = $this->parse(['source' => 'simulator', 'scope' => 'symfony', 'length' => '']);
        $typed = $this->parse(['source' => 'simulator', 'scope' => 'symfony', 'length' => 'abc']);

        self::assertSame(['mode' => ['Choose training or exam.']], $empty->errors);
        self::assertArrayHasKey('length', $typed->errors);
    }

    public function testAllBanksNeedNoCategory(): void
    {
        $result = $this->parse(['source' => 'all', 'scope' => 'symfony', 'mode' => 'training']);

        self::assertSame([], $result->messages());
        self::assertSame(AttemptSource::All, $result->setup?->source);
        self::assertSame([], $result->setup->categoryKeys);
    }

    public function testRefusesUnknownValues(): void
    {
        $result = $this->parse(['source' => 'other', 'mode' => 'drill', 'length' => '201']);

        self::assertNull($result->setup);
        self::assertSame(['Choose a source.', 'Choose training or exam.', 'Choose one of the offered lengths.'], $result->messages());
    }

    public function testTimedExamTakesItsFixedSetupWhateverElseIsPosted(): void
    {
        $result = $this->parse(['source' => 'certificationy', 'scope' => 'symfony', 'mode' => 'timed_exam', 'categories' => ['symfony:Nope'], 'length' => '500']);

        self::assertSame([], $result->messages());
        self::assertSame(AttemptMode::TimedExam, $result->setup?->mode);
        self::assertSame(AttemptSource::All, $result->setup->source);
        self::assertSame(AttemptScope::Mixed, $result->setup->scope);
        self::assertSame([], $result->setup->categoryKeys);
        self::assertSame(75, $result->setup->length);
    }

    public function testRefusesAnUnknownCategory(): void
    {
        $result = $this->parse(['source' => 'certificationy', 'mode' => 'training', 'categories' => ['symfony:Nope']]);

        self::assertSame(['A ticked category does not exist.'], $result->messages());
    }

    #[DataProvider('refusedLengths')]
    public function testRefusesALengthThatIsNoPreset(string $length): void
    {
        $result = $this->parse(['source' => 'simulator', 'scope' => 'php', 'mode' => 'training', 'length' => $length]);

        self::assertNull($result->setup);
        self::assertSame(['length' => ['Choose one of the offered lengths.']], $result->errors);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedLengths(): iterable
    {
        yield 'between two presets' => ['17'];
        yield 'above the longest preset' => ['500'];
        yield 'the old minimum' => ['1'];
        yield 'the old maximum' => ['200'];
        yield 'zero' => ['0'];
        yield 'negative' => ['-5'];
        yield 'not whole' => ['2.5'];
        yield 'a preset with a leading zero' => ['05'];
        yield 'not a number' => ['ten'];
    }

    public function testAcceptsEveryPreset(): void
    {
        foreach (QuizSetup::LENGTH_PRESETS as $preset) {
            $result = $this->parse(['source' => 'simulator', 'scope' => 'php', 'mode' => 'training', 'length' => (string)$preset]);

            self::assertSame($preset, $result->setup?->length);
        }
    }

    public function testAnEmptyOrMissingLengthTakesTheDefault(): void
    {
        $empty = $this->parse(['source' => 'simulator', 'scope' => 'php', 'mode' => 'training', 'length' => '']);
        $missing = $this->parse(['source' => 'simulator', 'scope' => 'php', 'mode' => 'training']);
        $exam = $this->parse(['source' => 'simulator', 'scope' => 'php', 'mode' => 'exam']);

        self::assertSame(10, $empty->setup?->length);
        self::assertSame(10, $missing->setup?->length);
        self::assertSame(75, $exam->setup?->length);
    }

    public function testOnlyOutdatedCategoriesStartUnticked(): void
    {
        $categories = $this->categories();

        self::assertTrue($categories[0]->isTickedByDefault());
        self::assertFalse($categories[1]->isTickedByDefault());
    }

    /**
     * @param array<string, string|list<string>> $fields
     */
    private function parse(array $fields): QuizSetupResult
    {
        return new QuizSetupParser()->parse(Request::create('/', Request::METHOD_POST, $fields)->request, $this->categories());
    }

    /**
     * @return list<CategoryOption>
     */
    private function categories(): array
    {
        return [
            new CategoryOption(self::FORMS, Track::Symfony, 'Forms', Relevance::Current, 27),
            new CategoryOption(self::BUNDLES, Track::Symfony, 'Bundles', Relevance::Outdated, 11),
        ];
    }
}

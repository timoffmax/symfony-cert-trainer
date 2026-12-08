<?php

declare(strict_types=1);

namespace App\Tests\Check;

use App\Check\CheckEntryParser;
use App\Check\Evidence;
use App\Check\EvidenceUrlRules;
use App\Enum\CheckVerdict;
use App\Enum\EvidenceKind;
use App\Tests\CheckDataTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class CheckEntryParserTest extends TestCase
{
    use CheckDataTrait;

    private const string KEY = 'sf8:ROUT-01';

    private const string HASH = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function testReadsAValidEntry(): void
    {
        $entry = $this->parser()->parse(self::KEY, $this->checkEntry(self::HASH), 'sf8:', $this->evidenceDocLinks());

        self::assertSame(self::KEY, $entry->stableKey);
        self::assertSame(self::HASH, $entry->contentHash);
        self::assertSame(92, $entry->trust);
        self::assertSame(CheckVerdict::Correct, $entry->verdict);
        self::assertSame([], $entry->suggestedKeys);
        self::assertSame('2026-12-08', $entry->checked);
        self::assertSame([EvidenceKind::SymfonyDocs, EvidenceKind::SymfonySource, EvidenceKind::PhpDocs, EvidenceKind::ProjectSource], array_map(static fn (Evidence $evidence): EvidenceKind => $evidence->kind, $entry->evidence));
        self::assertSame('Routing: Creating Routes as Attributes', $entry->evidence[0]->label);
    }

    public function testAWrongVerdictMayNameTheRightAnswersAndTheOptionalFieldsMayBeLeftOut(): void
    {
        $raw = $this->checkEntry(self::HASH, ['verdict' => 'wrong', 'trust' => 5, 'suggested_keys' => ['0123456789ab', 'abcdef012345#2']]);
        $minimal = $this->checkEntry(self::HASH, ['suggested_keys' => null, 'evidence' => [], 'verdict' => 'unsure', 'trust' => 0]);

        self::assertSame(['0123456789ab', 'abcdef012345#2'], $this->parser()->parse(self::KEY, $raw, 'sf8:', $this->evidenceDocLinks())->suggestedKeys);
        self::assertSame([], $this->parser()->parse(self::KEY, $minimal, 'sf8:', $this->evidenceDocLinks())->evidence);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function malformedFields(): iterable
    {
        yield 'short hash' => [['content_hash' => 'abc'], 'content_hash must be'];
        yield 'upper case hash' => [['content_hash' => str_repeat('A', 64)], 'content_hash must be'];
        yield 'hash with a final line feed' => [['content_hash' => str_repeat('a', 64) . "\n"], 'content_hash must be'];
        yield 'trust above 100' => [['trust' => 101], 'trust must be a whole number from 0 to 100'];
        yield 'trust as text' => [['trust' => '90'], 'trust must be'];
        yield 'trust as a fraction' => [['trust' => 0.9], 'trust must be'];
        yield 'unknown verdict' => [['verdict' => 'maybe'], 'verdict must be'];
        yield 'suggestion without a wrong verdict' => [['suggested_keys' => ['0123456789ab']], 'only for a "wrong" verdict'];
        yield 'repeated suggestion' => [['verdict' => 'wrong', 'suggested_keys' => ['0123456789ab', '0123456789ab']], 'different answer keys'];
        yield 'letter as suggestion' => [['verdict' => 'wrong', 'suggested_keys' => ['B']], 'different answer keys'];
        yield 'suggestions as an object' => [['verdict' => 'wrong', 'suggested_keys' => ['a' => '0123456789ab']], 'different answer keys'];
        yield 'empty explanation' => [['explanation' => '   '], 'explanation must be a text of 1 to 1000'];
        yield 'long explanation' => [['explanation' => str_repeat('x', 1001)], 'explanation must be'];
        yield 'evidence as an object' => [['evidence' => ['kind' => 'php-docs']], 'evidence must be a list'];
        yield 'too much evidence' => [['evidence' => array_fill(0, 11, ['kind' => 'php-docs', 'url' => 'https://www.php.net/manual/en/x.php', 'label' => 'x'])], 'at most 10'];
        yield 'evidence without a label' => [['evidence' => [['kind' => 'php-docs', 'url' => 'https://www.php.net/manual/en/x.php']]], 'needs a known kind, a url and a label'];
        yield 'evidence of an unknown kind' => [['evidence' => [['kind' => 'blog', 'url' => 'https://www.php.net/manual/en/x.php', 'label' => 'x']]], 'needs a known kind'];
        yield 'evidence with an empty label' => [['evidence' => [['kind' => 'php-docs', 'url' => 'https://www.php.net/manual/en/x.php', 'label' => '']]], 'label must be a text'];
        yield 'http evidence' => [['evidence' => [['kind' => 'php-docs', 'url' => 'http://www.php.net/manual/en/x.php', 'label' => 'x']]], 'must be https on symfony.com, www.php.net or github.com'];
        yield 'evidence on another host' => [['evidence' => [['kind' => 'php-docs', 'url' => 'https://example.com/x', 'label' => 'x']]], 'must be https on'];
        yield 'evidence with a final line feed' => [['evidence' => [['kind' => 'php-docs', 'url' => "https://www.php.net/manual/en/x.php\n", 'label' => 'x']]], 'must be https on'];
        yield 'evidence with a query' => [['evidence' => [['kind' => 'php-docs', 'url' => 'https://www.php.net/manual-lookup.php?pattern=x', 'label' => 'x']]], 'with no query'];
        yield 'php docs off the manual' => [['evidence' => [['kind' => 'php-docs', 'url' => 'https://www.php.net/downloads', 'label' => 'x']]], 'www.php.net/manual/en/ page'];
        yield 'symfony docs of 8.0' => [['evidence' => [['kind' => 'symfony-docs', 'url' => 'https://symfony.com/doc/8.0/routing.html', 'label' => 'x']]], 'symfony.com/doc/8.2/ page'];
        yield 'symfony docs not in the map' => [['evidence' => [['kind' => 'symfony-docs', 'url' => 'https://symfony.com/doc/8.2/console.html', 'label' => 'x']]], 'run app:docs:check-links'];
        yield 'symfony source of another tag' => [['evidence' => [['kind' => 'symfony-source', 'url' => 'https://github.com/symfony/symfony/blob/v8.1.0/src/x.php#L1', 'label' => 'x']]], 'GitHub permalink'];
        yield 'symfony source without lines' => [['evidence' => [['kind' => 'symfony-source', 'url' => 'https://github.com/symfony/symfony/blob/v8.2.0/src/x.php', 'label' => 'x']]], 'GitHub permalink'];
        yield 'symfony source with a backward range' => [['evidence' => [['kind' => 'symfony-source', 'url' => 'https://github.com/symfony/symfony/blob/v8.2.0/src/x.php#L9-L3', 'label' => 'x']]], 'GitHub permalink'];
        yield 'symfony source leaving the repository' => [['evidence' => [['kind' => 'symfony-source', 'url' => 'https://github.com/symfony/symfony/blob/v8.2.0/src/../x.php#L1', 'label' => 'x']]], 'GitHub permalink'];
        yield 'project source at a branch' => [['evidence' => [['kind' => 'project-source', 'url' => 'https://github.com/timoffmax/symfony-cert-trainer/blob/main/src/Kernel.php#L5', 'label' => 'x']]], 'GitHub permalink'];
        yield 'no real date' => [['checked' => '2026-13-01'], 'checked must be a YYYY-MM-DD date'];
        yield 'missing date' => [['checked' => null], 'checked must be'];
        yield 'unknown field' => [['note' => 'x'], 'only these fields'];
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('malformedFields')]
    public function testRefusesAMalformedField(array $changes, string $message): void
    {
        $raw = $this->checkEntry(self::HASH, $changes);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->parser()->parse(self::KEY, $raw, 'sf8:', $this->evidenceDocLinks());
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function malformedEntries(): iterable
    {
        yield 'key of another pack' => ['manonlamarre:x', []];
        yield 'bare prefix' => ['sf8:', []];
        yield 'key longer than a stable key' => ['sf8:' . str_repeat('x', 80), []];
        yield 'a list' => [self::KEY, [1, 2]];
        yield 'a text' => [self::KEY, 'correct'];
    }

    #[DataProvider('malformedEntries')]
    public function testRefusesAKeyOfAnotherPackOrAnEntryThatIsNoObject(string $key, mixed $raw): void
    {
        $entry = ([] === $raw) ? $this->checkEntry(self::HASH) : $raw;

        $this->expectException(UnexpectedValueException::class);

        $this->parser()->parse($key, $entry, 'sf8:', $this->evidenceDocLinks());
    }

    public function testReadsTheLinesOfASymfonySourcePermalink(): void
    {
        $rules = new EvidenceUrlRules();

        $range = $rules->symfonySourceLines(self::SOURCE_EVIDENCE_URL);
        $line = $rules->symfonySourceLines('https://github.com/symfony/symfony/blob/v8.2.0/src/x.php#L7');

        self::assertNotNull($range);
        self::assertSame(['src/Symfony/Component/Clock/README.md', 1, 3], [$range->path, $range->firstLine, $range->lastLine]);
        self::assertNotNull($line);
        self::assertSame([7, 7], [$line->firstLine, $line->lastLine]);
        self::assertNull($rules->symfonySourceLines('https://github.com/symfony/symfony/blob/v8.2.0//x.php#L7'));
    }

    private function parser(): CheckEntryParser
    {
        return new CheckEntryParser(new EvidenceUrlRules());
    }
}

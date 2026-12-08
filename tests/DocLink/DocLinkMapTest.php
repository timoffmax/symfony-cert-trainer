<?php

declare(strict_types=1);

namespace App\Tests\DocLink;

use App\DocLink\DocLinkEntry;
use App\DocLink\DocLinkMap;
use App\Enum\DocLinkStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DocLinkMapTest extends TestCase
{
    private const string SOURCE = 'sf-doc/routing.rst';

    private const string URL = 'https://symfony.com/doc/8.2/routing.html';

    /**
     * @return iterable<string, array{DocLinkStatus, string|null}>
     */
    public static function statuses(): iterable
    {
        yield 'ok' => [DocLinkStatus::Ok, self::URL];
        yield 'redirected' => [DocLinkStatus::Redirected, self::URL];
        yield 'anchor missing' => [DocLinkStatus::AnchorMissing, self::URL];
        yield 'page missing' => [DocLinkStatus::PageMissing, null];
        yield 'unknown' => [DocLinkStatus::Unknown, null];
    }

    #[DataProvider('statuses')]
    public function testOnlyACheckedPageReplacesTheLink(DocLinkStatus $status, ?string $expected): void
    {
        $map = new DocLinkMap([self::SOURCE => new DocLinkEntry(self::URL, $status, '2026-12-08')]);

        self::assertSame($expected, $map->replacementUrl(self::SOURCE));
        self::assertNull($map->replacementUrl('sf-doc/other.rst'));
    }

    public function testAUrlIsVerifiedOnlyByAnOkEntryOfTheSameUrl(): void
    {
        $withAnchor = self::URL . '#debugging-routes';
        $map = new DocLinkMap([
            $withAnchor => new DocLinkEntry($withAnchor, DocLinkStatus::Ok, '2026-12-08'),
            self::URL => new DocLinkEntry(self::URL, DocLinkStatus::Redirected, '2026-12-08'),
            'https://symfony.com/doc/8.2/a.html#x' => new DocLinkEntry('https://symfony.com/doc/8.2/a.html', DocLinkStatus::AnchorMissing, '2026-12-08'),
        ]);

        self::assertTrue($map->isVerified($withAnchor));
        self::assertFalse($map->isVerified(self::URL));
        self::assertFalse($map->isVerified('https://symfony.com/doc/8.2/a.html#x'));
        self::assertFalse($map->isVerified('https://symfony.com/doc/8.2/none.html'));
    }

    public function testWithKeepsItsOwnEntryOverTheOthers(): void
    {
        $own = new DocLinkEntry(self::URL, DocLinkStatus::Ok, '2026-12-08');
        $other = new DocLinkEntry(null, DocLinkStatus::PageMissing, '2026-12-01');
        $extra = new DocLinkEntry(null, DocLinkStatus::Unknown, '2026-12-01');

        $map = new DocLinkMap([self::SOURCE => $own])->with(new DocLinkMap([self::SOURCE => $other, 'php-doc/x.xml' => $extra]));

        self::assertSame($own, $map->find(self::SOURCE));
        self::assertSame($extra, $map->find('php-doc/x.xml'));
    }

    public function testTheFingerprintFollowsTheEntriesNotTheirOrder(): void
    {
        $first = new DocLinkEntry(self::URL, DocLinkStatus::Ok, '2026-12-08');
        $second = new DocLinkEntry(null, DocLinkStatus::Unknown, '2026-12-08');

        $fingerprint = new DocLinkMap(['a' => $first, 'b' => $second])->fingerprint();

        self::assertSame($fingerprint, new DocLinkMap(['b' => $second, 'a' => $first])->fingerprint());
        self::assertNotSame($fingerprint, new DocLinkMap(['a' => $first])->fingerprint());
        self::assertSame(64, strlen($fingerprint));
    }

    public function testStatusCountsListEveryStatus(): void
    {
        $map = new DocLinkMap([
            'a' => new DocLinkEntry(self::URL, DocLinkStatus::Ok, '2026-12-08'),
            'b' => new DocLinkEntry(self::URL, DocLinkStatus::Ok, '2026-12-08'),
            'c' => new DocLinkEntry(null, DocLinkStatus::Unknown, '2026-12-08'),
        ]);

        self::assertSame(['ok' => 2, 'redirected' => 0, 'anchor-missing' => 0, 'page-missing' => 0, 'unknown' => 1], $map->statusCounts());
    }

    public function testEntriesWithTheSameUrlAndStatusHaveTheSameResultWhateverTheDate(): void
    {
        $entry = new DocLinkEntry(self::URL, DocLinkStatus::Ok, '2026-12-08');

        self::assertTrue($entry->hasSameResult(new DocLinkEntry(self::URL, DocLinkStatus::Ok, '2025-01-01')));
        self::assertFalse($entry->hasSameResult(new DocLinkEntry(self::URL, DocLinkStatus::Redirected, '2026-12-08')));
        self::assertFalse($entry->hasSameResult(new DocLinkEntry(null, DocLinkStatus::Ok, '2026-12-08')));
    }
}

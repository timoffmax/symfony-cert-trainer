<?php

declare(strict_types=1);

namespace App\Tests\DocLink;

use App\Bank\DocLinkMapper;
use App\DocLink\DocLinkChecker;
use App\DocLink\DocLinkEntry;
use App\DocLink\DocLinkMap;
use App\DocLink\DocLinkSource;
use App\DocLink\DocsCheckout;
use App\DocLink\OfflineDocChecker;
use App\DocLink\OnlineDocChecker;
use App\DocLink\RstAnchors;
use App\Enum\DocLinkStatus;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DocLinkCheckerTest extends TestCase
{
    private const string DOCS = __DIR__ . '/../Fixtures/symfony-docs';

    private const string TODAY = '2026-12-08';

    private const string EARLIER = '2026-11-01';

    private const string ROUTING_SOURCE = 'https://symfony.com/doc/8.0/routing.html#debugging-routes';

    private const string ROUTING_URL = 'https://symfony.com/doc/8.2/routing.html#debugging-routes';

    private const string PHP_SOURCE = 'php-doc/reference/array/functions/array-map.xml';

    private const string PHP_URL = 'https://www.php.net/manual/en/function.array-map.php';

    /** @var list<string> */
    private array $requestedUrls = [];

    public function testChecksSymfonyLinksOfflineAndKeepsPhpLinksAsTheLastOnlineCheckLeftThem(): void
    {
        $previous = new DocLinkMap([
            self::ROUTING_SOURCE => new DocLinkEntry(self::ROUTING_URL, DocLinkStatus::Ok, self::EARLIER),
            'sf-doc/console.rst' => new DocLinkEntry(null, DocLinkStatus::PageMissing, self::EARLIER),
            self::PHP_SOURCE => new DocLinkEntry(self::PHP_URL, DocLinkStatus::Ok, self::EARLIER),
            'sf-doc/gone_from_the_banks.rst' => new DocLinkEntry(null, DocLinkStatus::PageMissing, self::EARLIER),
        ]);
        $sources = [self::ROUTING_SOURCE, 'sf-doc/console.rst', self::PHP_SOURCE, 'https://php.net/operators', 'https://example.com/x'];

        $map = $this->checker([])->check($sources, $previous, $this->docs(), isOnline: false, today: self::TODAY);

        self::assertSame([self::ROUTING_SOURCE, 'sf-doc/console.rst', self::PHP_SOURCE, 'https://php.net/operators'], array_keys($map->entries));
        self::assertSame($previous->find(self::ROUTING_SOURCE), $map->find(self::ROUTING_SOURCE));
        self::assertEquals(new DocLinkEntry('https://symfony.com/doc/8.2/console.html', DocLinkStatus::Ok, self::TODAY), $map->find('sf-doc/console.rst'));
        self::assertSame($previous->find(self::PHP_SOURCE), $map->find(self::PHP_SOURCE));
        self::assertEquals(new DocLinkEntry(null, DocLinkStatus::Unknown, self::TODAY), $map->find('https://php.net/operators'));
        self::assertSame([], $this->requestedUrls);
    }

    public function testOnlineChecksEveryLinkOnTheLiveSite(): void
    {
        $checker = $this->checker([
            new MockResponse('<p>no such anchor</p>'),
            new MockResponse('<h1 id="function.array-map">array_map</h1>'),
        ]);

        $map = $checker->check([self::ROUTING_SOURCE, self::PHP_SOURCE], new DocLinkMap(), $this->docs(), isOnline: true, today: self::TODAY);

        self::assertEquals(new DocLinkEntry('https://symfony.com/doc/8.2/routing.html', DocLinkStatus::AnchorMissing, self::TODAY), $map->find(self::ROUTING_SOURCE));
        self::assertEquals(new DocLinkEntry(self::PHP_URL, DocLinkStatus::Ok, self::TODAY), $map->find(self::PHP_SOURCE));
        self::assertSame(['https://symfony.com/doc/8.2/routing.html', self::PHP_URL], $this->requestedUrls);
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function checker(array $responses): DocLinkChecker
    {
        $docLinkSource = new DocLinkSource(new DocLinkMapper());
        $factory = function (string $method, string $url) use (&$responses): MockResponse {
            $this->requestedUrls[] = $url;
            $next = array_shift($responses);
            self::assertNotNull($next);

            return $next;
        };
        $online = new OnlineDocChecker(new MockHttpClient($factory), new MockClock(new DateTimeImmutable()), $docLinkSource, new RstAnchors());

        return new DocLinkChecker($docLinkSource, new OfflineDocChecker($docLinkSource, new RstAnchors()), $online);
    }

    private function docs(): DocsCheckout
    {
        return new DocsCheckout(self::DOCS, new RstAnchors());
    }
}

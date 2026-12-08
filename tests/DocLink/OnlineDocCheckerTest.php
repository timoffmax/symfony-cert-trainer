<?php

declare(strict_types=1);

namespace App\Tests\DocLink;

use App\Bank\DocLinkMapper;
use App\DocLink\DocLinkEntry;
use App\DocLink\DocLinkSource;
use App\DocLink\DocTarget;
use App\DocLink\OnlineDocChecker;
use App\DocLink\RstAnchors;
use App\Enum\DocLinkStatus;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OnlineDocCheckerTest extends TestCase
{
    private const string TODAY = '2026-12-08';

    private const string ROUTING = 'https://symfony.com/doc/8.2/routing.html';

    private const string PAGE_HTML = '<h2 id="debugging-routes">Debugging Routes</h2><h3 id=\'route-groups\'>Groups</h3>';

    private DocLinkSource $docLinkSource;

    private MockClock $clock;

    /** @var list<array{string, string, array<mixed>}> */
    private array $requests = [];

    protected function setUp(): void
    {
        $this->docLinkSource = new DocLinkSource(new DocLinkMapper());
        $this->clock = new MockClock(new DateTimeImmutable('2026-12-08 10:00:00'));
    }

    public function testTheAnchorFoundInTheHtmlKeepsTheOfflineStatus(): void
    {
        $checker = $this->checker([new MockResponse(self::PAGE_HTML)]);
        $target = $this->target('https://symfony.com/doc/8.0/routing.html#debugging-routes');
        $offline = new DocLinkEntry(self::ROUTING . '#debugging-routes', DocLinkStatus::Ok, '2026-12-01');

        $entry = $checker->check($target, $offline, self::TODAY);

        self::assertSame(DocLinkStatus::Ok, $entry->status);
        self::assertSame(self::ROUTING . '#debugging-routes', $entry->url);
        self::assertSame(self::TODAY, $entry->checked);
        self::assertSame('GET', $this->requests[0][0]);
        self::assertSame(self::ROUTING, $this->requests[0][1]);
        $headers = $this->requests[0][2]['headers'] ?? [];
        self::assertIsArray($headers);
        self::assertContains('User-Agent: cert-trainer-link-check/1.0', $headers);
    }

    public function testAnAnchorTheOfflineCheckMissedIsFoundInSingleQuotes(): void
    {
        $checker = $this->checker([new MockResponse(self::PAGE_HTML)]);
        $target = $this->target('https://symfony.com/doc/8.0/routing.html#route-groups');
        $offline = new DocLinkEntry(self::ROUTING, DocLinkStatus::AnchorMissing, self::TODAY);

        $entry = $checker->check($target, $offline, self::TODAY);

        self::assertSame(DocLinkStatus::Ok, $entry->status);
        self::assertSame(self::ROUTING . '#route-groups', $entry->url);
    }

    public function testAnAnchorTheOfflineCheckMissedIsFoundInItsIdForm(): void
    {
        $checker = $this->checker([new MockResponse('<h2 id="routing-debugging">Debugging</h2>')]);
        $target = $this->target('https://symfony.com/doc/8.0/routing.html#routing_debugging');
        $offline = new DocLinkEntry(self::ROUTING, DocLinkStatus::AnchorMissing, self::TODAY);

        $entry = $checker->check($target, $offline, self::TODAY);

        self::assertSame(DocLinkStatus::Ok, $entry->status);
        self::assertSame(self::ROUTING . '#routing-debugging', $entry->url);
    }

    public function testARedirectedPageStaysRedirectedAndAMissingAnchorFallsBackToThePage(): void
    {
        $checker = $this->checker([new MockResponse(self::PAGE_HTML)]);
        $target = $this->target('https://symfony.com/doc/4.4/routing/old.html#gone');
        $offline = new DocLinkEntry(self::ROUTING . '#gone', DocLinkStatus::Redirected, self::TODAY);

        $entry = $checker->check($target, $offline, self::TODAY);

        self::assertSame(DocLinkStatus::AnchorMissing, $entry->status);
        self::assertSame(self::ROUTING, $entry->url);

        $redirected = $checker->check($this->target('https://symfony.com/doc/4.4/routing/old.html'), new DocLinkEntry(self::ROUTING, DocLinkStatus::Redirected, self::TODAY), self::TODAY);

        self::assertSame(DocLinkStatus::Redirected, $redirected->status);
        self::assertCount(1, $this->requests);
    }

    public function testAGonePageIsPageMissingAndAServerErrorKeepsTheOfflineEntry(): void
    {
        $checker = $this->checker([
            new MockResponse('', ['http_code' => 404]),
            new MockResponse('', ['http_code' => 503]),
        ]);
        $offline = new DocLinkEntry(null, DocLinkStatus::PageMissing, self::TODAY);
        $unknown = new DocLinkEntry(null, DocLinkStatus::Unknown, self::TODAY);

        $gone = $checker->check($this->target('https://symfony.com/doc/8.0/gone.html'), $offline, self::TODAY);
        $failed = $checker->check($this->target('https://www.php.net/manual/en/function.explode.php'), $unknown, self::TODAY);

        self::assertSame(DocLinkStatus::PageMissing, $gone->status);
        self::assertNull($gone->url);
        self::assertSame($unknown, $failed);
        self::assertSame('https://symfony.com/doc/8.2/gone.html', $this->requests[0][1]);
    }

    public function testAPhpShortLinkTakesTheManualPageItRedirectsTo(): void
    {
        $checker = $this->checker([
            $this->redirect('/manual/en/language.oop5.interfaces.php'),
            new MockResponse('<div id="language.oop5.interfaces.constants"></div>'),
        ]);
        $target = $this->target('https://php.net/interfaces#language.oop5.interfaces.constants');

        $entry = $checker->check($target, new DocLinkEntry(null, DocLinkStatus::Unknown, self::TODAY), self::TODAY);

        self::assertSame(DocLinkStatus::Ok, $entry->status);
        self::assertSame('https://www.php.net/manual/en/language.oop5.interfaces.php#language.oop5.interfaces.constants', $entry->url);
        self::assertSame(['https://www.php.net/interfaces', 'https://www.php.net/manual/en/language.oop5.interfaces.php'], array_column($this->requests, 1));
        self::assertSame([0, 0], array_map(static fn (array $request): mixed => $request[2]['max_redirects'] ?? null, $this->requests));
    }

    public function testARedirectToAnotherHostIsNeverFollowed(): void
    {
        $checker = $this->checker([$this->redirect('https://example.com/elsewhere')]);
        $offline = new DocLinkEntry(null, DocLinkStatus::Unknown, self::TODAY);

        self::assertSame($offline, $checker->check($this->target('https://php.net/operators'), $offline, self::TODAY));
        self::assertSame(['https://www.php.net/operators'], array_column($this->requests, 1));
    }

    public function testMoreThanThreeRedirectsGiveNoAnswer(): void
    {
        $checker = $this->checker([
            $this->redirect('/a'),
            $this->redirect('/b'),
            $this->redirect('https://www.php.net/c'),
            $this->redirect('/d'),
        ]);
        $offline = new DocLinkEntry(null, DocLinkStatus::Unknown, self::TODAY);

        self::assertSame($offline, $checker->check($this->target('https://php.net/operators'), $offline, self::TODAY));
        self::assertCount(4, $this->requests);
    }

    public function testAPageThatEndsOnAnotherHostOrFailsGivesNoAnswer(): void
    {
        $checker = $this->checker([
            $this->redirect('//example.com/elsewhere'),
            static fn (): MockResponse => throw new TransportException('offline'),
        ]);
        $offline = new DocLinkEntry(null, DocLinkStatus::Unknown, self::TODAY);

        $moved = $checker->check($this->target('https://php.net/operators'), $offline, self::TODAY);
        $failed = $checker->check($this->target('https://php.net/closures'), $offline, self::TODAY);

        self::assertSame($offline, $moved);
        self::assertSame($offline, $failed);
    }

    public function testATargetOutsideTheTwoSitesIsNeverAsked(): void
    {
        $checker = $this->checker([]);
        $offline = new DocLinkEntry(null, DocLinkStatus::Unknown, self::TODAY);
        $target = new DocTarget($this->target('https://php.net/operators')->site, 'https://example.com/x', null, 'https://example.com/x');

        self::assertSame($offline, $checker->check($target, $offline, self::TODAY));
        self::assertSame([], $this->requests);
    }

    public function testWaitsOneSecondBeforeEachRequestButTheFirst(): void
    {
        $checker = $this->checker([new MockResponse(self::PAGE_HTML), new MockResponse(self::PAGE_HTML)]);
        $offline = new DocLinkEntry(null, DocLinkStatus::Unknown, self::TODAY);
        $start = $this->clock->now();

        $checker->check($this->target('https://php.net/operators'), $offline, self::TODAY);
        self::assertEquals($start, $this->clock->now());
        $checker->check($this->target('https://php.net/closures'), $offline, self::TODAY);

        self::assertEquals($start->modify('+1 second'), $this->clock->now());
        self::assertCount(2, $this->requests);
    }

    /**
     * @param list<MockResponse|callable(): MockResponse> $responses
     */
    private function checker(array $responses): OnlineDocChecker
    {
        $factory = function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = [$method, $url, $options];
            $next = array_shift($responses);
            self::assertNotNull($next, "Unexpected request to {$url}");

            return ($next instanceof MockResponse) ? $next : $next();
        };

        return new OnlineDocChecker(new MockHttpClient($factory), $this->clock, $this->docLinkSource, new RstAnchors());
    }

    private function redirect(string $location): MockResponse
    {
        return new MockResponse('', ['http_code' => 301, 'response_headers' => ["Location: {$location}"]]);
    }

    private function target(string $source): DocTarget
    {
        $target = $this->docLinkSource->target($source);
        self::assertNotNull($target);

        return $target;
    }
}

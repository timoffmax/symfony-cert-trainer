<?php

declare(strict_types=1);

namespace App\DocLink;

use App\Enum\DocLinkStatus;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Checks a doc link on the live site for app:docs:check-links --online (a dev command, never the web app): one GET
 * per page, one request per second, a generic client name, and the anchor as an id in the HTML.
 */
#[When('dev')]
#[When('test')]
final class OnlineDocChecker
{
    public const string USER_AGENT = 'cert-trainer-link-check/1.0';

    public const float REQUEST_GAP_SECONDS = 1.0;

    private const string METHOD_GET = 'GET';

    /** Redirects are followed one by one, each hop only to the two docs sites. */
    private const int MAX_REDIRECTS = 3;

    /** The client never follows a redirect by itself: fetch() checks the host of each hop first. */
    private const int CLIENT_MAX_REDIRECTS = 0;

    private const array REDIRECT_STATUSES = [301, 302, 303, 307, 308];

    private const string LOCATION_HEADER = 'location';

    private const string HTTPS_PREFIX = 'https://';

    private const string PATH_PREFIX = '/';

    private const string NETWORK_PATH_PREFIX = '//';

    private const float TIMEOUT_SECONDS = 20.0;

    private const int STATUS_OK = 200;

    private const array STATUSES_GONE = [404, 410];

    /** Stands for a request that got no answer. */
    private const int NO_STATUS = 0;

    private const string ANCHOR_MARK = '#';

    /** The only hosts this checker asks. */
    private const string ALLOWED_URL_PATTERN = '#^https://(?:symfony\.com|www\.php\.net)/#';

    /** @var array<string, array{status: int, html: string, url: string}> */
    private array $pages = [];

    private bool $hasRequested = false;

    /**
     * Takes the HTTP client, the clock that waits between requests, the source reader and the anchor id rules.
     *
     * @param HttpClientInterface $httpClient
     * @param ClockInterface $clock
     * @param DocLinkSource $docLinkSource
     * @param RstAnchors $rstAnchors
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ClockInterface $clock,
        private readonly DocLinkSource $docLinkSource,
        private readonly RstAnchors $rstAnchors,
    ) {
    }

    /**
     * Returns the entry the live page gives; the offline entry stays when the page gives no clear answer.
     *
     * @param DocTarget $target
     * @param DocLinkEntry $offline
     * @param string $today
     *
     * @return DocLinkEntry
     */
    public function check(DocTarget $target, DocLinkEntry $offline, string $today): DocLinkEntry
    {
        $offlineUrl = (DocSite::Symfony === $target->site) ? $offline->url : null;
        $offlineParts = explode(self::ANCHOR_MARK, (string)$offlineUrl, limit: 2);
        $targetParts = explode(self::ANCHOR_MARK, $target->url, limit: 2);
        $pageUrl = (null === $offlineUrl) ? $targetParts[0] : $offlineParts[0];
        $anchor = $offlineParts[1] ?? $target->anchor;
        $page = $this->page($pageUrl);
        $foundStatus = match ($offline->status) {
            DocLinkStatus::Redirected => DocLinkStatus::Redirected,
            default => DocLinkStatus::Ok,
        };
        $isFound = (self::STATUS_OK === $page['status']) && (1 === preg_match(DocLinkMapFile::CHECKED_URL_PATTERN, $page['url']));
        $isGone = in_array($page['status'], self::STATUSES_GONE, strict: true);

        return match (true) {
            $isFound => $this->foundEntry($page, $anchor, $foundStatus, $today),
            $isGone => new DocLinkEntry(null, DocLinkStatus::PageMissing, $today),
            default => $offline,
        };
    }

    /**
     * Returns the answer for a page URL, asked once per run and at most one request per second.
     *
     * @param string $url
     *
     * @return array{status: int, html: string, url: string}
     */
    private function page(string $url): array
    {
        $result = $this->pages[$url] ?? null;

        if (null === $result) {
            $result = $this->fetch($url);
            $this->pages[$url] = $result;
        }

        return $result;
    }

    /**
     * Asks the page with a GET and follows its redirects one by one; a hop outside the two docs sites, too many
     * redirects or a failed request gives no status.
     *
     * @param string $url
     *
     * @return array{status: int, html: string, url: string}
     */
    private function fetch(string $url): array
    {
        $result = ['status' => self::NO_STATUS, 'html' => '', 'url' => $url];
        $nextUrl = $url;
        $requestCount = 0;

        while ((null !== $nextUrl) && (self::MAX_REDIRECTS >= $requestCount)) {
            $answer = ['status' => self::NO_STATUS, 'html' => '', 'url' => $nextUrl, 'location' => null];
            $isAllowed = (1 === preg_match(self::ALLOWED_URL_PATTERN, $nextUrl));

            if (true === $isAllowed) {
                $answer = $this->request($nextUrl);
            }

            ++$requestCount;
            $isRedirect = in_array($answer['status'], self::REDIRECT_STATUSES, strict: true);
            $status = $isRedirect ? self::NO_STATUS : $answer['status'];
            $result = ['status' => $status, 'html' => $answer['html'], 'url' => $answer['url']];
            $nextUrl = $isRedirect ? $this->redirectUrl($answer['url'], $answer['location']) : null;
        }

        return $result;
    }

    /**
     * Sends one GET after the polite wait (no redirect followed) and reads the status, the HTML and the Location.
     *
     * @param string $url
     *
     * @return array{status: int, html: string, url: string, location: string|null}
     */
    private function request(string $url): array
    {
        $result = ['status' => self::NO_STATUS, 'html' => '', 'url' => $url, 'location' => null];

        if (true === $this->hasRequested) {
            $this->clock->sleep(self::REQUEST_GAP_SECONDS);
        }

        $this->hasRequested = true;
        $options = [
            'headers' => ['User-Agent' => self::USER_AGENT],
            'max_redirects' => self::CLIENT_MAX_REDIRECTS,
            'timeout' => self::TIMEOUT_SECONDS,
        ];

        try {
            $response = $this->httpClient->request(self::METHOD_GET, $url, $options);
            $status = $response->getStatusCode();
            $html = $response->getContent(throw: false);
            $headers = $response->getHeaders(throw: false);
            $location = $headers[self::LOCATION_HEADER][0] ?? null;
            $result = ['status' => $status, 'html' => $html, 'url' => $url, 'location' => $location];
        } catch (ExceptionInterface) {
            $result = ['status' => self::NO_STATUS, 'html' => '', 'url' => $url, 'location' => null];
        }

        return $result;
    }

    /**
     * Returns the absolute URL of a redirect: an https URL as given, a path on the host of the page; null otherwise.
     *
     * @param string $pageUrl
     * @param string|null $location
     *
     * @return string|null
     */
    private function redirectUrl(string $pageUrl, ?string $location): ?string
    {
        $target = (string)$location;
        $host = parse_url($pageUrl, PHP_URL_HOST);
        $isAbsolute = str_starts_with($target, self::HTTPS_PREFIX);
        $isPath = str_starts_with($target, self::PATH_PREFIX) && (false === str_starts_with($target, self::NETWORK_PATH_PREFIX));
        $prefix = self::HTTPS_PREFIX;

        return match (true) {
            $isAbsolute => $target,
            $isPath && is_string($host) => "{$prefix}{$host}{$target}",
            default => null,
        };
    }

    /**
     * Returns the entry of a page that answered: with the anchor's id when the HTML has it, else the page alone.
     *
     * @param array{status: int, html: string, url: string} $page
     * @param string|null $anchor
     * @param DocLinkStatus $foundStatus
     * @param string $today
     *
     * @return DocLinkEntry
     */
    private function foundEntry(array $page, ?string $anchor, DocLinkStatus $foundStatus, string $today): DocLinkEntry
    {
        $result = new DocLinkEntry($page['url'], $foundStatus, $today);

        if (null !== $anchor) {
            $id = $this->htmlId($page['html'], $anchor);
            $url = $this->docLinkSource->withAnchor($page['url'], $id);
            $result = match (null === $id) {
                false => new DocLinkEntry($url, $foundStatus, $today),
                true => new DocLinkEntry($page['url'], DocLinkStatus::AnchorMissing, $today),
            };
        }

        return $result;
    }

    /**
     * Returns the id the HTML has for the anchor: the anchor itself, else its id form ("routing_debugging" =>
     * "routing-debugging"); null when it has neither.
     *
     * @param string $html
     * @param string $anchor
     *
     * @return string|null
     */
    private function htmlId(string $html, string $anchor): ?string
    {
        $decoded = rawurldecode($anchor);
        $normalized = $this->rstAnchors->normalize($decoded);

        return match (true) {
            $this->hasId($html, $anchor) => $anchor,
            ('' !== $normalized) && $this->hasId($html, $normalized) => $normalized,
            default => null,
        };
    }

    /**
     * Tells whether the HTML has the id, in double or single quotes.
     *
     * @param string $html
     * @param string $id
     *
     * @return bool
     */
    private function hasId(string $html, string $id): bool
    {
        return str_contains($html, "id=\"{$id}\"") || str_contains($html, "id='{$id}'");
    }
}

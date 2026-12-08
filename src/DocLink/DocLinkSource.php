<?php

declare(strict_types=1);

namespace App\DocLink;

use App\Bank\DocLinkMapper;

/**
 * Reads a doc link as a bank or an answer check gives it ("sf-doc/x.rst", any symfony.com/doc/<version>/ page,
 * "php-doc/x.xml" or a php.net manual page) into the target that the link check looks for; null for other links.
 */
final readonly class DocLinkSource
{
    public const string SYMFONY_VERSION = '8.2';

    private const string SYMFONY_BASE = 'https://symfony.com/doc/';

    private const string PHP_BASE = 'https://www.php.net/';

    private const string PHP_MANUAL_PATH = 'manual/en/';

    private const string HTML_SUFFIX = '.html';

    private const string PHP_SUFFIX = '.php';

    private const string ANCHOR_MARK = '#';

    private const string SF_DOC_PATTERN = '#^sf-doc/([a-z0-9_-]+(?:/[a-z0-9_-]+)*)\.rst$#D';

    /** A Symfony docs page of any version (or "current"), http or https, with an optional anchor. */
    private const string SYMFONY_URL_PATTERN = '#^https?://(?:www\.)?symfony\.com/doc/(?:current|master|main|[0-9]+\.[0-9x]+)/([A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*)\.html(?:\#([A-Za-z0-9._~%-]*))?$#D';

    private const string PHP_DOC_PREFIX = 'php-doc/';

    /** A php.net manual page in any language, on any php.net host, with an optional anchor. */
    private const string PHP_MANUAL_PATTERN = '#^https?://(?:[a-z0-9]+\.)?php\.net/manual/[a-z]{2}(?:_[A-Za-z]{2})?/([A-Za-z0-9._-]+)\.php(?:\#([A-Za-z0-9._~%-]*))?$#D';

    /** A php.net short link ("php.net/operators"), which php.net redirects to a manual page. */
    private const string PHP_SHORT_PATTERN = '#^https?://(?:www\.)?php\.net/([a-z0-9_-]+)(?:\#([A-Za-z0-9._~%-]*))?$#D';

    /** The php.net lookup URL that the bank mapper gives a php-doc path with no page rule. */
    private const string PHP_LOOKUP_PATTERN = '#^https://www\.php\.net/manual-lookup\.php\?scope=quickref&pattern=[A-Za-z0-9._%-]+$#D';

    private const int PAGE_GROUP = 1;

    private const int ANCHOR_GROUP = 2;

    /**
     * Takes the bank mapper that turns a php-doc path into its php.net URL.
     *
     * @param DocLinkMapper $docLinkMapper
     */
    public function __construct(
        private DocLinkMapper $docLinkMapper,
    ) {
    }

    /**
     * Returns the target of the link, or null when the link check does not handle it.
     *
     * @param string $source
     *
     * @return DocTarget|null
     */
    public function target(string $source): ?DocTarget
    {
        $matches = [];

        return match (true) {
            (1 === preg_match(self::SF_DOC_PATTERN, $source, $matches)) => $this->symfonyTarget($matches[self::PAGE_GROUP], null),
            (1 === preg_match(self::SYMFONY_URL_PATTERN, $source, $matches)) => $this->symfonyTarget($matches[self::PAGE_GROUP], $matches[self::ANCHOR_GROUP] ?? null),
            str_starts_with($source, self::PHP_DOC_PREFIX) => $this->phpDocTarget($source),
            default => $this->phpUrlTarget($source),
        };
    }

    /**
     * Returns the 8.2 target of a Symfony docs page.
     *
     * @param string $page
     * @param string|null $anchor
     *
     * @return DocTarget
     */
    public function symfonyTarget(string $page, ?string $anchor): DocTarget
    {
        $base = self::SYMFONY_BASE;
        $version = self::SYMFONY_VERSION;
        $suffix = self::HTML_SUFFIX;
        $pageUrl = "{$base}{$version}/{$page}{$suffix}";
        $anchorOrNull = ('' === $anchor) ? null : $anchor;
        $url = $this->withAnchor($pageUrl, $anchorOrNull);

        return new DocTarget(DocSite::Symfony, $page, $anchorOrNull, $url);
    }

    /**
     * Returns the URL with "#anchor" added, or as it is without an anchor.
     *
     * @param string $url
     * @param string|null $anchor
     *
     * @return string
     */
    public function withAnchor(string $url, ?string $anchor): string
    {
        $mark = self::ANCHOR_MARK;

        return (null === $anchor) ? $url : "{$url}{$mark}{$anchor}";
    }

    /**
     * Returns the php.net target of a php-doc path: its manual page, or its lookup URL.
     *
     * @param string $source
     *
     * @return DocTarget|null
     */
    private function phpDocTarget(string $source): ?DocTarget
    {
        $result = null;
        $url = $this->docLinkMapper->bankUrl($source);
        $isLookup = (null !== $url) && (1 === preg_match(self::PHP_LOOKUP_PATTERN, $url));

        if (true === $isLookup) {
            $result = new DocTarget(DocSite::Php, $url, null, $url);
        }

        if ((null !== $url) && (false === $isLookup)) {
            $result = $this->phpUrlTarget($url);
        }

        return $result;
    }

    /**
     * Returns the www.php.net target of a php.net manual page or short link, or null for any other link.
     *
     * @param string $source
     *
     * @return DocTarget|null
     */
    private function phpUrlTarget(string $source): ?DocTarget
    {
        $result = null;
        $base = self::PHP_BASE;
        $manualMatches = [];
        $shortMatches = [];
        $isManual = (1 === preg_match(self::PHP_MANUAL_PATTERN, $source, $manualMatches));
        $isShort = (1 === preg_match(self::PHP_SHORT_PATTERN, $source, $shortMatches));

        if (true === $isManual) {
            $manualPath = self::PHP_MANUAL_PATH;
            $suffix = self::PHP_SUFFIX;
            $page = "{$base}{$manualPath}{$manualMatches[self::PAGE_GROUP]}{$suffix}";
            $result = $this->phpTarget($page, $manualMatches[self::ANCHOR_GROUP] ?? null);
        }

        if ((false === $isManual) && $isShort) {
            $page = "{$base}{$shortMatches[self::PAGE_GROUP]}";
            $result = $this->phpTarget($page, $shortMatches[self::ANCHOR_GROUP] ?? null);
        }

        return $result;
    }

    /**
     * Returns the php.net target of a page URL and an optional anchor.
     *
     * @param string $page
     * @param string|null $anchor
     *
     * @return DocTarget
     */
    private function phpTarget(string $page, ?string $anchor): DocTarget
    {
        $anchorOrNull = ('' === $anchor) ? null : $anchor;
        $url = $this->withAnchor($page, $anchorOrNull);

        return new DocTarget(DocSite::Php, $page, $anchorOrNull, $url);
    }
}

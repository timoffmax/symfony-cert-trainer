<?php

declare(strict_types=1);

namespace App\Bank;

use App\DocLink\DocLinkMap;
use App\DocLink\DocLinkMapFile;

/**
 * Turns a bank doc path into a public doc URL: the checked URL of the doc link map when it has one, else the bank's
 * link (Symfony 8.0 docs, php.net rule by rule, or an http(s) link as given).
 */
final readonly class DocLinkMapper
{
    /** The docs version of the "sf-doc/" paths, kept when the doc link map has no checked 8.2 page for a path. */
    public const string SYMFONY_DOC_VERSION = '8.0';

    private const string SYMFONY_PREFIX = 'sf-doc/';

    private const string SYMFONY_SUFFIX = '.rst';

    private const string PHP_PREFIX = 'php-doc/';

    private const string PHP_SUFFIX = '.xml';

    private const string SYMFONY_DOC_BASE = 'https://symfony.com/doc/';

    private const string PHP_MANUAL_BASE = 'https://www.php.net/manual/en/';

    private const string PHP_LOOKUP_BASE = 'https://www.php.net/manual-lookup.php?scope=quickref&pattern=';

    private const string HTML_SUFFIX = '.html';

    private const string PHP_PAGE_SUFFIX = '.php';

    /** A plain http(s) link: host, path and an optional fragment, nothing that could leave the attribute. */
    private const string ABSOLUTE_URL_PATTERN = '#^https?://[A-Za-z0-9.-]+(/[A-Za-z0-9._~/%-]*)?(\\#[A-Za-z0-9._~%-]*)?$#D';

    private const string SAFE_PATH_PATTERN = '#^[a-z0-9_-]+(/[a-z0-9_-]+)*$#D';

    private const string PATH_SEPARATOR = '/';

    private const string PAGE_SEPARATOR = '.';

    /**
     * php.net page rules, first match wins: pattern on the path without "php-doc/" and ".xml" => page id; the
     * slashes left in the page id become dots.
     */
    private const array PHP_RULES = [
        '#^reference/[a-z0-9_-]+/functions/([a-z0-9_-]+)$#' => 'function.$1',
        '#^reference/[a-z0-9_-]+/([a-z0-9_]+)/([a-z0-9_-]+)$#' => '$1.$2',
        '#^reference/[a-z0-9_-]+/([a-z0-9_]+)$#' => 'class.$1',
        '#^language/predefined/([a-z0-9_]+)/([a-z0-9_-]+)$#' => '$1.$2',
        '#^language/context/([a-z0-9_-]+)$#' => 'context.$1',
        '#^appendices/(.+)$#' => '$1',
        '#^((language|features)/.+)$#' => '$1',
    ];

    /**
     * Returns the URL for the doc path: the map's checked URL, else the bank's link; null when there is none.
     *
     * @param string|null $docPath
     * @param DocLinkMap $docLinks
     *
     * @return string|null
     */
    public function map(?string $docPath, DocLinkMap $docLinks): ?string
    {
        $result = $this->bankUrl($docPath);
        $replacement = (null === $result) ? null : $docLinks->replacementUrl((string)$docPath);
        $isCheckedUrl = (null !== $replacement) && (1 === preg_match(DocLinkMapFile::CHECKED_URL_PATTERN, $replacement));

        if (true === $isCheckedUrl) {
            $result = $replacement;
        }

        return $result;
    }

    /**
     * Returns the bank's own URL for the doc path, or null when there is none or it cannot be read.
     *
     * @param string|null $docPath
     *
     * @return string|null
     */
    public function bankUrl(?string $docPath): ?string
    {
        $path = (string)$docPath;
        $isSymfony = str_starts_with($path, self::SYMFONY_PREFIX);
        $isPhp = str_starts_with($path, self::PHP_PREFIX);
        $isAbsolute = (1 === preg_match(self::ABSOLUTE_URL_PATTERN, $path));

        return match (true) {
            $isSymfony => $this->symfonyUrl($path),
            $isPhp => $this->phpUrl($path),
            $isAbsolute => $path,
            default => null,
        };
    }

    /**
     * Returns a hash of the rules and the map, so that a rule or map change makes "--if-changed" import again.
     *
     * @param DocLinkMap $docLinks
     *
     * @return string
     */
    public function fingerprint(DocLinkMap $docLinks): string
    {
        $parts = [self::SYMFONY_DOC_VERSION, self::SYMFONY_DOC_BASE, self::PHP_MANUAL_BASE, self::PHP_LOOKUP_BASE];
        $parts[] = self::ABSOLUTE_URL_PATTERN;
        $parts[] = self::PHP_RULES;
        $parts[] = DocLinkMapFile::CHECKED_URL_PATTERN;
        $parts[] = $docLinks->fingerprint();
        $json = json_encode($parts, JSON_THROW_ON_ERROR);

        return sha1($json);
    }

    /**
     * Maps "sf-doc/x/y.rst" to the 8.0 page "x/y.html".
     *
     * @param string $path
     *
     * @return string|null
     */
    private function symfonyUrl(string $path): ?string
    {
        $result = null;
        $page = $this->innerPath($path, self::SYMFONY_PREFIX, self::SYMFONY_SUFFIX);

        if (null !== $page) {
            $base = self::SYMFONY_DOC_BASE;
            $version = self::SYMFONY_DOC_VERSION;
            $suffix = self::HTML_SUFFIX;
            $result = "{$base}{$version}/{$page}{$suffix}";
        }

        return $result;
    }

    /**
     * Returns the path between prefix and suffix when it is a plain lowercase path, else null.
     *
     * @param string $path
     * @param string $prefix
     * @param string $suffix
     *
     * @return string|null
     */
    private function innerPath(string $path, string $prefix, string $suffix): ?string
    {
        $result = null;
        $hasSuffix = str_ends_with($path, $suffix);
        $innerLength = strlen($path) - strlen($prefix) - strlen($suffix);
        $inner = substr($path, strlen($prefix), $innerLength);
        $isSafe = (1 === preg_match(self::SAFE_PATH_PATTERN, $inner));

        if ($hasSuffix && $isSafe) {
            $result = $inner;
        }

        return $result;
    }

    /**
     * Maps a php-doc source path to its php.net page, or to the manual lookup when no rule fits.
     *
     * @param string $path
     *
     * @return string|null
     */
    private function phpUrl(string $path): ?string
    {
        $result = null;
        $page = $this->innerPath($path, self::PHP_PREFIX, self::PHP_SUFFIX);

        if (null !== $page) {
            $result = $this->phpRuleUrl($page);
        }

        if ((null !== $page) && (null === $result)) {
            $segments = explode(self::PATH_SEPARATOR, $page);
            $lastSegment = end($segments);
            $pattern = rawurlencode($lastSegment);
            $lookupBase = self::PHP_LOOKUP_BASE;
            $result = "{$lookupBase}{$pattern}";
        }

        return $result;
    }

    /**
     * Returns the php.net page of the first rule that matches, or null.
     *
     * @param string $page
     *
     * @return string|null
     */
    private function phpRuleUrl(string $page): ?string
    {
        $result = null;

        foreach (self::PHP_RULES as $pattern => $replacement) {
            $isMatch = ((null === $result) && (1 === preg_match($pattern, $page)));

            if (true === $isMatch) {
                $pageId = (string)preg_replace($pattern, $replacement, $page);
                $dottedId = str_replace(self::PATH_SEPARATOR, self::PAGE_SEPARATOR, $pageId);
                $manualBase = self::PHP_MANUAL_BASE;
                $pageSuffix = self::PHP_PAGE_SUFFIX;
                $result = "{$manualBase}{$dottedId}{$pageSuffix}";
            }
        }

        return $result;
    }
}

<?php

declare(strict_types=1);

namespace App\Check;

use App\DocLink\DocLinkMap;
use App\Enum\EvidenceKind;

/**
 * Checks an evidence URL against the rules of its kind: https on symfony.com, www.php.net or github.com only,
 * Symfony docs links on 8.2 and verified in the doc link map, source links as permalinks with a line range.
 */
final readonly class EvidenceUrlRules
{
    /** Any evidence URL: https on one of the three hosts, a plain path and an optional anchor, no query. */
    public const string ALLOWED_URL_PATTERN = '#^https://(?:symfony\.com|www\.php\.net|github\.com)/[A-Za-z0-9._~/%+-]*(?:\#[A-Za-z0-9._~%-]+)?$#D';

    public const string SYMFONY_SOURCE_TAG = 'v8.2.0';

    private const string SYMFONY_DOCS_PATTERN = '#^https://symfony\.com/doc/8\.2/[A-Za-z0-9_/-]+\.html(?:\#[A-Za-z0-9._~%-]+)?$#D';

    private const string PHP_DOCS_PATTERN = '#^https://www\.php\.net/manual/en/[A-Za-z0-9._-]+\.php(?:\#[A-Za-z0-9._~%-]+)?$#D';

    /** A file of symfony/symfony at the v8.2.0 tag with "#L12" or "#L12-L20". */
    private const string SYMFONY_SOURCE_PATTERN = '#^https://github\.com/symfony/symfony/blob/v8\.2\.0/([A-Za-z0-9_./-]+)\#L([1-9][0-9]*)(?:-L([1-9][0-9]*))?$#D';

    /** A file of this project at a full commit sha with "#L12" or "#L12-L20". */
    private const string PROJECT_SOURCE_PATTERN = '#^https://github\.com/timoffmax/symfony-cert-trainer/blob/[0-9a-f]{40}/([A-Za-z0-9_./-]+)\#L([1-9][0-9]*)(?:-L([1-9][0-9]*))?$#D';

    private const string SOURCE_PROBLEM = 'a source URL must be a GitHub permalink (symfony/symfony at v8.2.0, or this project at a commit sha) with #Lnn or #Lnn-Lmm';

    private const string PATH_SEPARATOR = '/';

    /** Path segments that could leave the repository folder or name nothing. */
    private const array UNSAFE_SEGMENTS = ['', '.', '..'];

    private const int PATH_GROUP = 1;

    private const int FIRST_LINE_GROUP = 2;

    private const int LAST_LINE_GROUP = 3;

    /**
     * Returns what is wrong with the evidence URL for its kind, or null when it passes.
     *
     * @param EvidenceKind $kind
     * @param string $url
     * @param DocLinkMap $docLinks
     *
     * @return string|null
     */
    public function problem(EvidenceKind $kind, string $url, DocLinkMap $docLinks): ?string
    {
        $isAllowed = (1 === preg_match(self::ALLOWED_URL_PATTERN, $url));

        return match (true) {
            (false === $isAllowed) => 'an evidence URL must be https on symfony.com, www.php.net or github.com, with no query',
            (EvidenceKind::SymfonyDocs === $kind) => $this->symfonyDocsProblem($url, $docLinks),
            (EvidenceKind::PhpDocs === $kind) => $this->patternProblem($url, self::PHP_DOCS_PATTERN, 'a php-docs URL must be a www.php.net/manual/en/ page'),
            (EvidenceKind::SymfonySource === $kind) => $this->sourceProblem($url, self::SYMFONY_SOURCE_PATTERN),
            default => $this->sourceProblem($url, self::PROJECT_SOURCE_PATTERN),
        };
    }

    /**
     * Returns the file and lines of a symfony-source permalink, or null when the URL is no such permalink.
     *
     * @param string $url
     *
     * @return SourceLines|null
     */
    public function symfonySourceLines(string $url): ?SourceLines
    {
        return $this->sourceLines($url, self::SYMFONY_SOURCE_PATTERN);
    }

    /**
     * Returns the problem of a Symfony docs URL: not on 8.2, or not verified with its anchor in the map.
     *
     * @param string $url
     * @param DocLinkMap $docLinks
     *
     * @return string|null
     */
    private function symfonyDocsProblem(string $url, DocLinkMap $docLinks): ?string
    {
        $result = $this->patternProblem($url, self::SYMFONY_DOCS_PATTERN, 'a symfony-docs URL must be a symfony.com/doc/8.2/ page');
        $isVerified = $docLinks->isVerified($url);

        if ((null === $result) && (false === $isVerified)) {
            $result = "the doc link map has no \"ok\" entry for {$url}: run app:docs:check-links";
        }

        return $result;
    }

    /**
     * Returns the problem text when the URL does not match the pattern, else null.
     *
     * @param string $url
     * @param string $pattern
     * @param string $problem
     *
     * @return string|null
     */
    private function patternProblem(string $url, string $pattern, string $problem): ?string
    {
        $isMatch = (1 === preg_match($pattern, $url));

        return $isMatch ? null : $problem;
    }

    /**
     * Returns the problem of a source permalink: no permalink of its repository, or no line range.
     *
     * @param string $url
     * @param string $pattern
     *
     * @return string|null
     */
    private function sourceProblem(string $url, string $pattern): ?string
    {
        $lines = $this->sourceLines($url, $pattern);
        $problem = self::SOURCE_PROBLEM;

        return (null === $lines) ? $problem : null;
    }

    /**
     * Returns the file and lines of a permalink that matches the pattern, or null (also for a range that runs backwards).
     *
     * @param string $url
     * @param string $pattern
     *
     * @return SourceLines|null
     */
    private function sourceLines(string $url, string $pattern): ?SourceLines
    {
        $result = null;
        $matches = [];
        $isMatch = (1 === preg_match($pattern, $url, $matches));
        $path = $matches[self::PATH_GROUP] ?? '';
        $firstLine = (int)($matches[self::FIRST_LINE_GROUP] ?? 0);
        $lastLineText = $matches[self::LAST_LINE_GROUP] ?? '';
        $lastLine = ('' === $lastLineText) ? $firstLine : (int)$lastLineText;
        $isRange = ($firstLine <= $lastLine);

        if ($isMatch && $isRange && $this->isSafePath($path)) {
            $result = new SourceLines($path, $firstLine, $lastLine);
        }

        return $result;
    }

    /**
     * Tells whether the path has no empty, "." or ".." segment.
     *
     * @param string $path
     *
     * @return bool
     */
    private function isSafePath(string $path): bool
    {
        $segments = explode(self::PATH_SEPARATOR, $path);
        $unsafe = array_intersect($segments, self::UNSAFE_SEGMENTS);

        return ([] === $unsafe);
    }
}

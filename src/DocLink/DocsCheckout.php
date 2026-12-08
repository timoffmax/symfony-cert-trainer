<?php

declare(strict_types=1);

namespace App\DocLink;

use UnexpectedValueException;

/**
 * Reads a symfony-docs checkout for the offline link check: which pages exist, their anchor ids (with included files)
 * and the docs' own redirects (_build/redirection_map); it remembers what it read.
 */
final class DocsCheckout
{
    public const string PAGE_SUFFIX = '.rst';

    private const string INDEX_PAGE = 'index';

    private const string REDIRECTION_MAP = '_build/redirection_map';

    private const string REDIRECT_LINE_PATTERN = '#^/(\S+)\s+(\S+)\s*$#';

    /** A redirect target inside the docs: "/path" or "/path#anchor" (an http link leaves the docs). */
    private const string INTERNAL_TARGET_PATTERN = '#^/([A-Za-z0-9_/-]+?)(?:\.html)?(?:\#([A-Za-z0-9._~%-]+))?$#';

    private const string PATH_SEPARATOR = '/';

    private const string LINE_FEED = "\n";

    /** A redirect chain longer than this is a loop. */
    private const int MAX_REDIRECTS = 5;

    /** Includes inside included files are read this deep. */
    private const int MAX_INCLUDE_DEPTH = 3;

    private const int PAGE_GROUP = 1;

    private const int ANCHOR_GROUP = 2;

    /** @var array<string, array<string, true>> */
    private array $idsByFile = [];

    /** @var array<string, string|null> */
    private array $textByFile = [];

    /** @var array<string, string>|null */
    private ?array $redirects = null;

    private readonly string $realDirectory;

    /**
     * Takes the checkout folder; fails when it holds no index.rst (no symfony-docs checkout).
     *
     * @param string $directory
     * @param RstAnchors $rstAnchors
     */
    public function __construct(
        private readonly string $directory,
        private readonly RstAnchors $rstAnchors,
    ) {
        $indexFile = $this->pageFile(self::INDEX_PAGE);
        $realDirectory = realpath($directory);

        if ((false === is_file($indexFile)) || (false === $realDirectory)) {
            throw new UnexpectedValueException("{$directory} is no symfony-docs checkout (no index.rst).");
        }

        $this->realDirectory = $realDirectory;
    }

    /**
     * Tells whether the page ("routing", "components/console") exists as an .rst file.
     *
     * @param string $page
     *
     * @return bool
     */
    public function hasPage(string $page): bool
    {
        $file = $this->pageFile($page);

        return is_file($file);
    }

    /**
     * Returns the anchor ids of a page, as keys; none for a missing page.
     *
     * @param string $page
     *
     * @return array<string, true>
     */
    public function anchorIds(string $page): array
    {
        $file = $this->pageFile($page);
        $result = $this->idsByFile[$file] ?? null;

        if (null === $result) {
            $text = $this->expandedText($file, depth: 0);
            $result = $this->rstAnchors->ids($text);
            $this->idsByFile[$file] = $result;
        }

        return $result;
    }

    /**
     * Returns the page and anchor that the docs redirect a missing page to, or null when no redirect ends on a page.
     *
     * @param string $page
     *
     * @return array{page: string, anchor: string|null}|null
     */
    public function redirect(string $page): ?array
    {
        $result = null;
        $redirects = $this->redirects();
        $current = $page;
        $hopCount = 0;
        $isFollowing = true;

        while (true === $isFollowing) {
            $target = $redirects[$current] ?? '';
            $matches = [];
            $isInternal = (1 === preg_match(self::INTERNAL_TARGET_PATTERN, $target, $matches));
            $current = $matches[self::PAGE_GROUP] ?? '';
            $anchor = $matches[self::ANCHOR_GROUP] ?? null;
            ++$hopCount;

            if ($isInternal && $this->hasPage($current)) {
                $result = ['page' => $current, 'anchor' => $anchor];
            }

            $isFollowing = $isInternal && (null === $result) && (self::MAX_REDIRECTS > $hopCount);
        }

        return $result;
    }

    /**
     * Returns the .rst file of a page.
     *
     * @param string $page
     *
     * @return string
     */
    private function pageFile(string $page): string
    {
        $suffix = self::PAGE_SUFFIX;

        return "{$this->directory}/{$page}{$suffix}";
    }

    /**
     * Returns the text of a file with its includes read in place; empty for a missing file or one outside the checkout.
     *
     * @param string $file
     * @param int $depth
     *
     * @return string
     */
    private function expandedText(string $file, int $depth): string
    {
        $result = '';
        $rst = $this->insideFile($file);

        if (null !== $rst) {
            $folder = dirname($file);
            $includedText = fn (string $include): string => $this->includedText($include, $folder, $depth);
            $result = $this->rstAnchors->withIncludes($rst, $includedText);
        }

        return $result;
    }

    /**
     * Returns the text of a file inside the checkout, or null when it is missing or outside.
     *
     * @param string $file
     *
     * @return string|null
     */
    private function insideFile(string $file): ?string
    {
        $isRead = array_key_exists($file, $this->textByFile);
        $result = $this->textByFile[$file] ?? null;

        if (false === $isRead) {
            $realFile = realpath($file);
            $separator = self::PATH_SEPARATOR;
            $isInside = (false !== $realFile) && str_starts_with($realFile, "{$this->realDirectory}{$separator}");
            $text = ($isInside && is_file($file)) ? file_get_contents($file) : false;
            $result = (false === $text) ? null : $text;
            $this->textByFile[$file] = $result;
        }

        return $result;
    }

    /**
     * Returns the text of an included file ("/x.rst.inc" from the checkout root, else beside the including file) with
     * its own includes; empty past the include depth.
     *
     * @param string $include
     * @param string $folder
     * @param int $depth
     *
     * @return string
     */
    private function includedText(string $include, string $folder, int $depth): string
    {
        $result = '';

        if ($depth < self::MAX_INCLUDE_DEPTH) {
            $isFromRoot = str_starts_with($include, self::PATH_SEPARATOR);
            $includedFile = $isFromRoot ? "{$this->directory}{$include}" : "{$folder}/{$include}";
            $result = $this->expandedText($includedFile, $depth + 1);
        }

        return $result;
    }

    /**
     * Returns the docs' redirects: old page => target ("/new/page", "/page#anchor" or an http link).
     *
     * @return array<string, string>
     */
    private function redirects(): array
    {
        $result = $this->redirects;

        if (null === $result) {
            $result = [];
            $redirectionMap = self::REDIRECTION_MAP;
            $file = "{$this->directory}/{$redirectionMap}";
            $text = is_file($file) ? file_get_contents($file) : false;
            $lines = (false === $text) ? [] : explode(self::LINE_FEED, $text);

            foreach ($lines as $line) {
                $matches = [];

                if (1 === preg_match(self::REDIRECT_LINE_PATTERN, $line, $matches)) {
                    $result[$matches[1]] = $matches[2];
                }
            }

            $this->redirects = $result;
        }

        return $result;
    }
}

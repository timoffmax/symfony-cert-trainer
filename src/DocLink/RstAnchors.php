<?php

declare(strict_types=1);

namespace App\DocLink;

/**
 * Finds the anchor ids of an RST page the way the docs make them: explicit labels (".. _label:") and section titles,
 * each lowercased with every run of other characters turned into one dash; a repeated title id gets "-1", "-2" in
 * document order, included files read in place.
 */
final readonly class RstAnchors
{
    /** An explicit target that names the next section (a target with a URL after the colon is an external link). */
    private const string LABEL_PATTERN = '/^\.\. _`?([^`:]+?)`?:\s*$/';

    /** A title underline (or overline): one punctuation character, three times or more. */
    private const string UNDERLINE_PATTERN = '/^([!-\/:-@\[-`{-~])\1{2,}\s*$/';

    private const string INCLUDE_PATTERN = '/^\.\. include::\s*(\S+)\s*$/';

    private const string DIRECTIVE_PREFIX = '..';

    /** An indented line belongs to a block (code, a directive body), never a title. */
    private const string INDENT_PATTERN = '/^\s/';

    /** A role with a target: ":ref:`Text <target>`" shows "Text". */
    private const string ROLE_WITH_TEXT_PATTERN = '/:[a-z:]+:`([^`<]*?)\s*<[^`>]*>`/';

    /** A role without a target: ":class:`Symfony\\Component\\Foo`" shows "Foo", ":method:`Foo::bar`" shows it all. */
    private const string ROLE_PATTERN = '/:[a-z:]+:`~?(?:[^`]*\\\\)?([^`\\\\]*)`/';

    /** A hyperlink reference: "`Text <url>`_" and "`Text`_" show "Text". */
    private const string LINK_PATTERN = '/`([^`<]*?)\s*(?:<[^`>]*>)?`__?/';

    private const string NOT_ALPHANUMERIC_PATTERN = '/[^a-z0-9]+/';

    private const string LINE_PATTERN = '/\R/';

    private const string LINE_FEED = "\n";

    private const string DASH = '-';

    private const string REPLACEMENT = '$1';

    private const string LITERAL_MARK = '``';

    /**
     * Returns the anchor ids of the page text, as keys.
     *
     * @param string $rst
     *
     * @return array<string, true>
     */
    public function ids(string $rst): array
    {
        $result = [];
        $lines = $this->lines($rst);
        $previous = '';
        $titleCounts = [];

        foreach ($lines as $index => $line) {
            $next = $lines[$index + 1] ?? '';
            $label = $this->label($line);
            $title = $this->title($previous, $line, $next);
            $previous = $line;
            $labelId = (null === $label) ? '' : $this->normalize($label);
            $titleId = (null === $title) ? '' : $this->normalize($title);

            if ('' !== $labelId) {
                $result[$labelId] = true;
            }

            if ('' !== $titleId) {
                $earlierCount = $titleCounts[$titleId] ?? 0;
                $titleCounts[$titleId] = $earlierCount + 1;
                $numberedId = $this->numberedId($titleId, $earlierCount);
                $result[$numberedId] = true;
            }
        }

        return $result;
    }

    /**
     * Returns the page text with each include directive replaced by the included text, so that a repeated title id is
     * numbered across the page and its included files in document order.
     *
     * @param string $rst
     * @param callable(string): string $includedText the text of an included file name as written ('' when unread)
     *
     * @return string
     */
    public function withIncludes(string $rst, callable $includedText): string
    {
        $result = [];
        $lines = $this->lines($rst);
        $lineFeed = self::LINE_FEED;

        foreach ($lines as $line) {
            $matches = [];
            $isInclude = (1 === preg_match(self::INCLUDE_PATTERN, $line, $matches));
            $text = $isInclude ? $includedText($matches[1]) : '';
            $result[] = $isInclude ? "{$lineFeed}{$text}{$lineFeed}" : $line;
        }

        return implode($lineFeed, $result);
    }

    /**
     * Returns the anchor id of a text: lowercased, every run of other characters one dash, no dash at either end.
     *
     * @param string $text
     *
     * @return string
     */
    public function normalize(string $text): string
    {
        $lowercase = mb_strtolower($text);
        $dashed = (string)preg_replace(self::NOT_ALPHANUMERIC_PATTERN, self::DASH, $lowercase);

        return trim($dashed, self::DASH);
    }

    /**
     * Returns the lines of the page text.
     *
     * @param string $rst
     *
     * @return list<string>
     */
    private function lines(string $rst): array
    {
        $result = preg_split(self::LINE_PATTERN, $rst);

        return (false === $result) ? [] : $result;
    }

    /**
     * Returns the label of an explicit target line, or null.
     *
     * @param string $line
     *
     * @return string|null
     */
    private function label(string $line): ?string
    {
        $matches = [];
        $isLabel = (1 === preg_match(self::LABEL_PATTERN, $line, $matches));

        return $isLabel ? $matches[1] : null;
    }

    /**
     * Returns the shown text of a section title line (a line after a blank line or an overline, above its
     * underline), or null.
     *
     * @param string $previous
     * @param string $line
     * @param string $next
     *
     * @return string|null
     */
    private function title(string $previous, string $line, string $next): ?string
    {
        $result = null;
        $title = rtrim($line);
        $startsBlock = ('' === trim($previous)) || (1 === preg_match(self::UNDERLINE_PATTERN, $previous));
        $isText = ('' !== $title) && (1 !== preg_match(self::INDENT_PATTERN, $title)) && (false === str_starts_with($title, self::DIRECTIVE_PREFIX));
        $isText = $isText && (1 !== preg_match(self::UNDERLINE_PATTERN, $title));
        $isUnderlined = (1 === preg_match(self::UNDERLINE_PATTERN, $next));

        if ($startsBlock && $isText && $isUnderlined) {
            $result = $this->shownText($title);
        }

        return $result;
    }

    /**
     * Returns the text a title shows: roles, links and literals reduced to their shown text.
     *
     * @param string $title
     *
     * @return string
     */
    private function shownText(string $title): string
    {
        $withRoleTexts = (string)preg_replace(self::ROLE_WITH_TEXT_PATTERN, self::REPLACEMENT, $title);
        $withRoles = (string)preg_replace(self::ROLE_PATTERN, self::REPLACEMENT, $withRoleTexts);
        $withLiterals = str_replace(self::LITERAL_MARK, '', $withRoles);

        return (string)preg_replace(self::LINK_PATTERN, self::REPLACEMENT, $withLiterals);
    }

    /**
     * Returns a title's id numbered by the earlier titles with that id: "foo", then "foo-1", "foo-2" in page order.
     *
     * @param string $titleId
     * @param int $earlierCount
     *
     * @return string
     */
    private function numberedId(string $titleId, int $earlierCount): string
    {
        $result = $titleId;

        if (0 < $earlierCount) {
            $dash = self::DASH;
            $result = "{$titleId}{$dash}{$earlierCount}";
        }

        return $result;
    }
}

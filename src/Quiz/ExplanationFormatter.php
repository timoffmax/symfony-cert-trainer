<?php

declare(strict_types=1);

namespace App\Quiz;

/**
 * Splits a bank explanation into paragraphs (at line breaks) and each paragraph into plain and `inline code`
 * segments; the template prints every segment through autoescape, so bank text never becomes markup.
 */
final readonly class ExplanationFormatter
{
    /** A folded YAML text turns a blank line into one line break, so every line break starts a paragraph. */
    private const string PARAGRAPH_PATTERN = '/\s*\R\s*/u';

    private const string CODE_MARK = '`';

    /** A paragraph with an odd number of marks has no clear code spans: it stays plain text. */
    private const int PAIRED = 0;

    private const int PAIR_SIZE = 2;

    /**
     * Returns the paragraphs of the explanation; none for an empty one.
     *
     * @param string|null $explanation
     *
     * @return list<list<TextSegment>>
     */
    public function format(?string $explanation): array
    {
        $result = [];
        $text = trim((string)$explanation);
        $paragraphs = preg_split(self::PARAGRAPH_PATTERN, $text);
        $paragraphTexts = (false === $paragraphs) ? [$text] : $paragraphs;

        foreach ($paragraphTexts as $paragraph) {
            $trimmed = trim($paragraph);

            if ('' !== $trimmed) {
                $result[] = $this->segments($trimmed);
            }
        }

        return $result;
    }

    /**
     * Returns the plain and code segments of one paragraph, in order; empty pieces are dropped.
     *
     * @param string $paragraph
     *
     * @return list<TextSegment>
     */
    private function segments(string $paragraph): array
    {
        $result = [];
        $pieces = explode(self::CODE_MARK, $paragraph);
        $markCount = count($pieces) - 1;
        $isPaired = (self::PAIRED === ($markCount % self::PAIR_SIZE));

        if (false === $isPaired) {
            $pieces = [$paragraph];
        }

        foreach ($pieces as $index => $piece) {
            $isCode = (self::PAIRED !== ($index % self::PAIR_SIZE));

            if ('' !== $piece) {
                $result[] = new TextSegment($piece, $isCode);
            }
        }

        return $result;
    }
}

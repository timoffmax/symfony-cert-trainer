<?php

declare(strict_types=1);

namespace App\Bank\Simulator;

use UnexpectedValueException;

/**
 * Reads a "<?php return [...];" data file through token_get_all with an allowlist: short arrays, plain string
 * literals, integers, true, false and null. Any other token fails, and the file is never included or evaluated.
 */
final readonly class PhpArrayParser
{
    private const string ARRAY_OPEN = '[';

    private const string ARRAY_CLOSE = ']';

    private const string ELEMENT_SEPARATOR = ',';

    private const string STATEMENT_END = ';';

    private const string SINGLE_QUOTE = "'";

    private const string DOUBLE_QUOTE = '"';

    private const array CONSTANT_NAMES = ['true' => true, 'false' => false, 'null' => null];

    private const string INTEGER_PATTERN = '/^(0|[1-9][0-9]*)$/';

    /** In a single-quoted literal only \\ and \' are escapes. */
    private const array SINGLE_QUOTE_ESCAPES = ['\\\\' => '\\', "\\'" => "'"];

    /** The escapes of a double-quoted literal: simple, octal, hex and \u{...}; any other backslash stays. */
    private const string DOUBLE_QUOTE_ESCAPE_PATTERN = '/\\\\(?:([nrtvef\\\\$"])|([0-7]{1,3})|x([0-9A-Fa-f]{1,2})|u\{([0-9A-Fa-f]+)\})/';

    private const array SIMPLE_ESCAPES = [
        'n' => "\n",
        'r' => "\r",
        't' => "\t",
        'v' => "\v",
        'e' => "\e",
        'f' => "\f",
        '\\' => '\\',
        '$' => '$',
        '"' => '"',
    ];

    private const int BYTE_MASK = 0xFF;

    private const int MAX_CODE_POINT = 0x10FFFF;

    private const int FIRST_SURROGATE = 0xD800;

    private const int LAST_SURROGATE = 0xDFFF;

    /** The most significant hex digits of a code point (0x10FFFF); a longer escape is out of range and is refused before hexdec. */
    private const int MAX_CODE_POINT_DIGITS = 6;

    private const string LEADING_ZEROS = '0';

    private const int INVALID_CODE_POINT = -1;

    /**
     * Returns the value that the file returns.
     *
     * @param string $code
     *
     * @return mixed
     */
    public function parse(string $code): mixed
    {
        $cursor = new TokenCursor($code);
        $this->expectToken($cursor, T_OPEN_TAG);
        $this->expectToken($cursor, T_RETURN);
        $result = $this->parseValue($cursor);
        $this->expectCharacter($cursor, self::STATEMENT_END);

        if (true === $cursor->isToken(T_CLOSE_TAG)) {
            $cursor->take();
        }

        if (false === $cursor->isAtEnd()) {
            $token = $cursor->take();
            throw new UnexpectedValueException("Line {$token[2]}: nothing may follow the return statement.");
        }

        return $result;
    }

    /**
     * Takes the current token when it has the given id, else fails.
     *
     * @param TokenCursor $cursor
     * @param int $tokenId
     *
     * @return void
     */
    private function expectToken(TokenCursor $cursor, int $tokenId): void
    {
        $token = $cursor->take();

        if ($tokenId !== $token[0]) {
            $expected = token_name($tokenId);
            throw new UnexpectedValueException("Line {$token[2]}: expected {$expected}, found \"{$token[1]}\".");
        }
    }

    /**
     * Reads one array or scalar value.
     *
     * @param TokenCursor $cursor
     *
     * @return mixed
     */
    private function parseValue(TokenCursor $cursor): mixed
    {
        $isArray = $cursor->isCharacter(self::ARRAY_OPEN);

        return match ($isArray) {
            true => $this->parseArray($cursor),
            false => $this->parseScalar($cursor),
        };
    }

    /**
     * Reads a short array, keyed or not, with an optional trailing comma.
     *
     * @param TokenCursor $cursor
     *
     * @return array<int|string, mixed>
     */
    private function parseArray(TokenCursor $cursor): array
    {
        $result = [];
        $cursor->take();
        $isClosed = $cursor->isCharacter(self::ARRAY_CLOSE);

        while (false === $isClosed) {
            $this->parseElement($cursor, $result);
            $isClosed = $this->finishElement($cursor);
        }

        $cursor->take();

        return $result;
    }

    /**
     * Reads "value" or "key => value" into the array.
     *
     * @param TokenCursor $cursor
     * @param array<int|string, mixed> $items
     *
     * @return void
     */
    private function parseElement(TokenCursor $cursor, array &$items): void
    {
        $first = $this->parseValue($cursor);
        $hasKey = $cursor->isToken(T_DOUBLE_ARROW);

        if (true === $hasKey) {
            $arrow = $cursor->take();
            $value = $this->parseValue($cursor);
            $this->addKeyed($items, $first, $value, $arrow[2]);
        }

        if (false === $hasKey) {
            $items[] = $first;
        }
    }

    /**
     * Adds a keyed element; the key must be a string or an integer and appear once.
     *
     * @param array<int|string, mixed> $items
     * @param mixed $key
     * @param mixed $value
     * @param int $line
     *
     * @return void
     */
    private function addKeyed(array &$items, mixed $key, mixed $value, int $line): void
    {
        $isUsableKey = (is_string($key) || is_int($key));

        if (false === $isUsableKey) {
            throw new UnexpectedValueException("Line {$line}: an array key must be a string or an integer.");
        }

        if (true === array_key_exists($key, $items)) {
            throw new UnexpectedValueException("Line {$line}: the array key \"{$key}\" repeats.");
        }

        $items[$key] = $value;
    }

    /**
     * Reads the comma after an element and tells whether the array closes next.
     *
     * @param TokenCursor $cursor
     *
     * @return bool
     */
    private function finishElement(TokenCursor $cursor): bool
    {
        $hasSeparator = $cursor->isCharacter(self::ELEMENT_SEPARATOR);

        if (true === $hasSeparator) {
            $cursor->take();
        }

        $result = $cursor->isCharacter(self::ARRAY_CLOSE);

        if ((false === $hasSeparator) && (false === $result)) {
            $token = $cursor->take();
            throw new UnexpectedValueException("Line {$token[2]}: expected \",\" or \"]\", found \"{$token[1]}\".");
        }

        return $result;
    }

    /**
     * Reads a string literal, a decimal integer, true, false or null.
     *
     * @param TokenCursor $cursor
     *
     * @return string|int|bool|null
     */
    private function parseScalar(TokenCursor $cursor): string|int|bool|null
    {
        [$tokenId, $text, $line] = $cursor->take();
        $lowerText = strtolower($text);
        $isString = (T_CONSTANT_ENCAPSED_STRING === $tokenId);
        $isInteger = ((T_LNUMBER === $tokenId) && (1 === preg_match(self::INTEGER_PATTERN, $text)));
        $isConstant = ((T_STRING === $tokenId) && array_key_exists($lowerText, self::CONSTANT_NAMES));

        return match (true) {
            $isString => $this->decodeString($text, $line),
            $isInteger => (int)$text,
            $isConstant => self::CONSTANT_NAMES[$lowerText],
            default => throw new UnexpectedValueException("Line {$line}: \"{$text}\" is not allowed in a bank file."),
        };
    }

    /**
     * Returns the value of a quoted literal without variables.
     *
     * @param string $literal
     * @param int $line
     *
     * @return string
     */
    private function decodeString(string $literal, int $line): string
    {
        $quote = $literal[0];
        $body = substr($literal, 1, -1);

        return match ($quote) {
            self::SINGLE_QUOTE => strtr($body, self::SINGLE_QUOTE_ESCAPES),
            self::DOUBLE_QUOTE => $this->decodeDoubleQuoted($body),
            default => throw new UnexpectedValueException("Line {$line}: a prefixed string literal is not allowed."),
        };
    }

    /**
     * Applies the escapes of a double-quoted literal.
     *
     * @param string $body
     *
     * @return string
     */
    private function decodeDoubleQuoted(string $body): string
    {
        $decoder = $this->decodeEscape(...);

        return (string)preg_replace_callback(
            self::DOUBLE_QUOTE_ESCAPE_PATTERN,
            $decoder,
            $body,
            flags: PREG_UNMATCHED_AS_NULL,
        );
    }

    /**
     * Returns the character of one matched escape sequence.
     *
     * @param array<string|null> $match
     *
     * @return string
     */
    private function decodeEscape(array $match): string
    {
        $simple = $match[1] ?? null;
        $octal = $match[2] ?? null;
        $hex = $match[3] ?? null;
        $codePoint = $match[4] ?? null;

        return match (true) {
            (null !== $simple) => self::SIMPLE_ESCAPES[$simple],
            (null !== $octal) => $this->octalByte($octal),
            (null !== $hex) => $this->hexByte($hex),
            default => $this->unicodeCharacter((string)$codePoint),
        };
    }

    /**
     * Returns the byte of an octal escape; PHP keeps only its low 8 bits.
     *
     * @param string $digits
     *
     * @return string
     */
    private function octalByte(string $digits): string
    {
        $value = (int)octdec($digits);
        $lowByte = ($value & self::BYTE_MASK);

        return chr($lowByte);
    }

    /**
     * Returns the byte of a \x escape; its at most two digits always fit in one byte.
     *
     * @param string $digits
     *
     * @return string
     */
    private function hexByte(string $digits): string
    {
        $value = (int)hexdec($digits);
        $byte = ($value & self::BYTE_MASK);

        return chr($byte);
    }

    /**
     * Returns the UTF-8 character of a \u{...} escape.
     *
     * @param string $hexCodePoint
     *
     * @return string
     */
    private function unicodeCharacter(string $hexCodePoint): string
    {
        $digits = ltrim($hexCodePoint, self::LEADING_ZEROS);
        $isShort = (self::MAX_CODE_POINT_DIGITS >= strlen($digits));
        $codePoint = $isShort ? (int)hexdec($hexCodePoint) : self::INVALID_CODE_POINT;
        $isValid = $this->isValidCodePoint($codePoint);

        if (false === $isValid) {
            throw new UnexpectedValueException("The escape \\u{{$hexCodePoint}} is not a valid code point.");
        }

        return mb_chr($codePoint);
    }

    /**
     * Tells whether UTF-8 can encode the code point: in the Unicode range and no surrogate, as mb_chr accepts.
     *
     * @param int $codePoint
     *
     * @return bool
     */
    private function isValidCodePoint(int $codePoint): bool
    {
        $isInRange = ((0 <= $codePoint) && (self::MAX_CODE_POINT >= $codePoint));
        $isSurrogate = ((self::FIRST_SURROGATE <= $codePoint) && (self::LAST_SURROGATE >= $codePoint));

        return ($isInRange && (false === $isSurrogate));
    }

    /**
     * Takes the current token when it is the given character, else fails.
     *
     * @param TokenCursor $cursor
     * @param string $character
     *
     * @return void
     */
    private function expectCharacter(TokenCursor $cursor, string $character): void
    {
        $token = $cursor->take();
        $isExpected = ((null === $token[0]) && ($character === $token[1]));

        if (false === $isExpected) {
            throw new UnexpectedValueException("Line {$token[2]}: expected \"{$character}\", found \"{$token[1]}\".");
        }
    }
}

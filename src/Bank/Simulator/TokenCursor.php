<?php

declare(strict_types=1);

namespace App\Bank\Simulator;

use UnexpectedValueException;

/**
 * Walks the significant tokens of one PHP file (whitespace and comments dropped) for the array parser.
 */
final class TokenCursor
{
    private const array SKIPPED_TOKENS = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

    private const string LINE_FEED = "\n";

    /** @var list<array{0: int|null, 1: string, 2: int}> */
    private array $tokens = [];

    private int $position = 0;

    /**
     * Tokenizes the code with token_get_all; nothing is evaluated.
     *
     * @param string $code
     */
    public function __construct(string $code)
    {
        $rawTokens = token_get_all($code);
        $line = 1;

        foreach ($rawTokens as $rawToken) {
            $token = $this->normalizeToken($rawToken, $line);
            $line = $token[2] + substr_count($token[1], self::LINE_FEED);
            $isSkipped = in_array($token[0], self::SKIPPED_TOKENS, strict: true);

            if (false === $isSkipped) {
                $this->tokens[] = $token;
            }
        }
    }

    /**
     * Returns the current token without moving on, or null at the end.
     *
     * @return array{0: int|null, 1: string, 2: int}|null
     */
    public function peek(): ?array
    {
        return $this->tokens[$this->position] ?? null;
    }

    /**
     * Returns the current token and moves on; fails at the end of the file.
     *
     * @return array{0: int|null, 1: string, 2: int}
     */
    public function take(): array
    {
        $result = $this->peek();

        if (null === $result) {
            throw new UnexpectedValueException('The file ends in the middle of the array.');
        }

        $this->position++;

        return $result;
    }

    /**
     * Tells whether the current token is the given character (such as "]" or ",").
     *
     * @param string $character
     *
     * @return bool
     */
    public function isCharacter(string $character): bool
    {
        $token = $this->peek();

        return ((null !== $token) && (null === $token[0]) && ($character === $token[1]));
    }

    /**
     * Tells whether the current token has the given token id (such as T_DOUBLE_ARROW).
     *
     * @param int $tokenId
     *
     * @return bool
     */
    public function isToken(int $tokenId): bool
    {
        $token = $this->peek();

        return ((null !== $token) && ($tokenId === $token[0]));
    }

    /**
     * Tells whether every token was read.
     *
     * @return bool
     */
    public function isAtEnd(): bool
    {
        return (null === $this->peek());
    }

    /**
     * Turns a token_get_all entry into [id or null for a character, text, line].
     *
     * @param array{0: int, 1: string, 2: int}|string $rawToken
     * @param int $line
     *
     * @return array{0: int|null, 1: string, 2: int}
     */
    private function normalizeToken(array|string $rawToken, int $line): array
    {
        $result = [null, $rawToken, $line];

        if (true === is_array($rawToken)) {
            $result = [$rawToken[0], $rawToken[1], $rawToken[2]];
        }

        return $result;
    }
}

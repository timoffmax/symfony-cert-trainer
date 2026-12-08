<?php

declare(strict_types=1);

namespace App\Tests\Css;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Checks public/css/app.css: every colour is a variable, both dark blocks match, and the pairs keep WCAG AA contrast. */
final class ThemeStylesheetTest extends TestCase
{
    private const string STYLESHEET = __DIR__ . '/../../public/css/app.css';

    private const string LIGHT = 'light';

    private const string DARK = 'dark';

    private const string DARK_BY_OS = 'dark by OS';

    private const array BLOCK_PATTERNS = [
        self::LIGHT => '/^:root \{(.*?)^\}/ms',
        self::DARK => '/^:root\[data-theme="dark"\] \{(.*?)^\}/ms',
        self::DARK_BY_OS => '/^@media \(prefers-color-scheme: dark\) \{\s*:root:not\(\[data-theme="light"\]\) \{(.*?)^    \}/ms',
    ];

    private const float TEXT_CONTRAST = 4.5;

    private const float GRAPHIC_CONTRAST = 3.0;

    public function testColoursAppearOnlyInCustomPropertyDeclarations(): void
    {
        $css = (string)file_get_contents(self::STYLESHEET);
        $lines = preg_grep('/#[0-9a-fA-F]{3,6}\b|rgba?\(|hsla?\(/', explode("\n", $css));
        $outside = preg_grep('/^\s*--[a-z-]+: /', (array)$lines, PREG_GREP_INVERT);

        self::assertSame([], array_values((array)$outside));
    }

    public function testBothDarkBlocksDefineTheSameValues(): void
    {
        self::assertSame($this->declarations(self::DARK), $this->declarations(self::DARK_BY_OS));
    }

    public function testEveryLightVariableHasADarkValue(): void
    {
        $light = array_keys($this->declarations(self::LIGHT));
        $dark = array_keys($this->declarations(self::DARK));

        $variables = array_filter($light, static fn (string $name): bool => str_starts_with($name, '--'));

        self::assertSame([], array_values(array_diff($variables, $dark)));
    }

    public function testEachThemeSetsItsColorScheme(): void
    {
        self::assertSame('light', $this->declarations(self::LIGHT)['color-scheme']);
        self::assertSame('dark', $this->declarations(self::DARK)['color-scheme']);
    }

    #[DataProvider('pairs')]
    public function testPairKeepsContrast(string $theme, string $foreground, string $background, float $minimum): void
    {
        $values = $this->declarations($theme) + $this->declarations(self::LIGHT);
        $ratio = $this->contrast($values[$foreground], $values[$background]);

        self::assertGreaterThanOrEqual($minimum, $ratio, "{$theme}: {$foreground} on {$background} is {$ratio}");
    }

    /**
     * @return iterable<string, array{string, string, string, float}>
     */
    public static function pairs(): iterable
    {
        $text = [
            ['--text', '--bg'], ['--text', '--surface'], ['--text', '--correct-bg'], ['--text', '--error-bg'],
            ['--text', '--badge-bg'], ['--text', '--overridden-bg'], ['--text', '--disputed-bg'],
            ['--text', '--excluded-bg'], ['--text', '--cell-pass-bg'], ['--text', '--cell-fail-bg'],
            ['--muted', '--bg'], ['--muted', '--surface'], ['--muted', '--correct-bg'], ['--muted', '--error-bg'],
            ['--accent', '--bg'], ['--accent', '--surface'], ['--on-accent', '--accent'],
            ['--error-text', '--bg'], ['--error-text', '--error-bg'],
            ['--warn-text', '--bg'], ['--warn-text', '--surface'], ['--stale-text', '--bg'],
            ['--correct-text', '--bg'], ['--correct-text', '--correct-bg'], ['--on-correct', '--correct-line'],
            ['--text', '--wrong-bg'], ['--error-text', '--wrong-bg'], ['--on-wrong', '--error-text'],
            ['--warn-text', '--correct-bg'], ['--warn-text', '--error-bg'],
        ];
        $graphics = [
            ['--focus', '--bg'], ['--focus', '--surface'], ['--correct-line', '--bg'], ['--error-text', '--bg'],
            ['--bar-fail', '--surface'], ['--bar-pass', '--surface'],
            ['--correct-line', '--correct-bg'],
        ];

        foreach ([self::LIGHT, self::DARK] as $theme) {
            foreach ($text as [$foreground, $background]) {
                yield "{$theme} text {$foreground} on {$background}" => [$theme, $foreground, $background, self::TEXT_CONTRAST];
            }

            foreach ($graphics as [$foreground, $background]) {
                yield "{$theme} graphic {$foreground} on {$background}" => [$theme, $foreground, $background, self::GRAPHIC_CONTRAST];
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function declarations(string $block): array
    {
        $css = (string)file_get_contents(self::STYLESHEET);
        self::assertSame(1, preg_match(self::BLOCK_PATTERNS[$block], $css, $match), "No {$block} block");
        preg_match_all('/^\s*([a-z-]+): ([^;]+);/m', $match[1], $found, PREG_SET_ORDER);
        $result = [];

        foreach ($found as [, $name, $value]) {
            $result[$name] = $value;
        }

        return $result;
    }

    private function contrast(string $first, string $second): float
    {
        $lighter = max($this->luminance($first), $this->luminance($second));
        $darker = min($this->luminance($first), $this->luminance($second));

        return round(($lighter + 0.05) / ($darker + 0.05), 2);
    }

    private function luminance(string $hex): float
    {
        $digits = ltrim($hex, '#');
        $digits = (3 === strlen($digits)) ? preg_replace('/(.)/', '$1$1', $digits) : $digits;
        self::assertMatchesRegularExpression('/^[0-9a-f]{6}$/i', (string)$digits, "Not a hex colour: {$hex}");
        $channels = array_map(
            static function (string $pair): float {
                $channel = hexdec($pair) / 255;

                return (0.03928 >= $channel) ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
            },
            str_split((string)$digits, 2),
        );

        return (0.2126 * $channels[0]) + (0.7152 * $channels[1]) + (0.0722 * $channels[2]);
    }
}

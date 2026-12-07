<?php

declare(strict_types=1);

namespace App\Tests\Js;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Runs public/js/theme.js under Node with a fake page and storage; skipped when no node binary is on the PATH. */
final class ThemeScriptTest extends TestCase
{
    private const string SCRIPT = __DIR__ . '/../../public/js/theme.js';

    private const string HARNESS = __DIR__ . '/theme-harness.js';

    private const string NOTHING_STORED = '-';

    private const string BLOCKED_STORAGE = 'blocked';

    protected function setUp(): void
    {
        exec('command -v node', $output, $exitCode);

        if (0 !== $exitCode) {
            self::markTestSkipped('No node binary on the PATH.');
        }
    }

    public function testWithoutAStoredChoiceThePageFollowsTheSystem(): void
    {
        $result = $this->runScript(self::NOTHING_STORED, 0);

        self::assertNull($result['themeBeforeReady']);
        self::assertNull($result['theme']);
        self::assertSame('Theme: System', $result['label']);
        self::assertSame('Theme: System (switch theme)', $result['ariaLabel']);
    }

    #[DataProvider('storedChoices')]
    public function testAStoredChoiceIsSetBeforeTheDomIsReady(string $stored): void
    {
        $result = $this->runScript($stored, 0);

        self::assertSame($stored, $result['themeBeforeReady']);
        self::assertSame($stored, $result['theme']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function storedChoices(): iterable
    {
        yield 'light' => ['light'];
        yield 'dark' => ['dark'];
    }

    public function testAnUnknownStoredValueFollowsTheSystem(): void
    {
        $result = $this->runScript('purple', 0);

        self::assertNull($result['themeBeforeReady']);
        self::assertSame('Theme: System', $result['label']);
    }

    public function testTheButtonIsShownOnlyOnceTheDomIsReady(): void
    {
        $result = $this->runScript(self::NOTHING_STORED, 0);

        self::assertTrue($result['wasHiddenBeforeReady']);
        self::assertFalse($result['hidden']);
    }

    /**
     * @param array{theme: ?string, stored: ?string, label: string} $expected
     */
    #[DataProvider('clickCycles')]
    public function testEachClickMovesToTheNextChoiceAndStoresIt(int $clicks, array $expected): void
    {
        $result = $this->runScript(self::NOTHING_STORED, $clicks);

        self::assertSame($expected, ['theme' => $result['theme'], 'stored' => $result['stored'], 'label' => $result['label']]);
    }

    /**
     * @return iterable<string, array{int, array{theme: ?string, stored: ?string, label: string}}>
     */
    public static function clickCycles(): iterable
    {
        yield 'one click: light' => [1, ['theme' => 'light', 'stored' => 'light', 'label' => 'Theme: Light']];
        yield 'two clicks: dark' => [2, ['theme' => 'dark', 'stored' => 'dark', 'label' => 'Theme: Dark']];
        yield 'three clicks: back to system' => [3, ['theme' => null, 'stored' => null, 'label' => 'Theme: System']];
    }

    public function testBlockedStorageStillSwitchesTheTheme(): void
    {
        $result = $this->runScript(self::BLOCKED_STORAGE, 2);

        self::assertNull($result['themeBeforeReady']);
        self::assertSame('dark', $result['theme']);
        self::assertSame('Theme: Dark', $result['label']);
        self::assertFalse($result['hidden']);
    }

    /**
     * @return array<mixed>
     */
    private function runScript(string $stored, int $clicks): array
    {
        $arguments = array_map('escapeshellarg', [self::HARNESS, self::SCRIPT, $stored, (string)$clicks]);
        $joined = implode(' ', $arguments);
        $command = "node {$joined}";
        exec($command, $output, $exitCode);
        self::assertSame(0, $exitCode, implode("\n", $output));

        $result = json_decode(implode('', $output), associative: true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($result);

        return $result;
    }
}

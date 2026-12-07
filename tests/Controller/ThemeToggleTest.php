<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ThemeToggleTest extends WebTestCase
{
    private const string THEME_SCRIPT = 'head script[src="/js/theme.js"]';

    public function testTheThemeScriptLoadsBlockingInTheHeadBeforeTheStylesheet(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        $script = $crawler->filter(self::THEME_SCRIPT);
        self::assertCount(1, $script);
        self::assertNull($script->attr('defer'));
        self::assertNull($script->attr('async'));
        $headTags = $crawler->filter('head script, head link[rel="stylesheet"]')->each(static fn ($node): string => $node->nodeName());
        self::assertSame('script', $headTags[0]);
    }

    public function testTheToggleIsAPlainButtonHiddenUntilTheScriptRuns(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        self::assertSelectorExists('header button[type="button"][data-theme-toggle][hidden]');
        self::assertSelectorNotExists('[style]');
        self::assertSelectorNotExists('[onclick]');
        self::assertSelectorNotExists('script:not([src])');
    }
}

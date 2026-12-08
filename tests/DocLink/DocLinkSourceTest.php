<?php

declare(strict_types=1);

namespace App\Tests\DocLink;

use App\Bank\DocLinkMapper;
use App\DocLink\DocLinkSource;
use App\DocLink\DocSite;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DocLinkSourceTest extends TestCase
{
    /**
     * @return iterable<string, array{string, DocSite, string, string|null, string}>
     */
    public static function handledLinks(): iterable
    {
        yield 'sf-doc path' => ['sf-doc/components/console.rst', DocSite::Symfony, 'components/console', null, 'https://symfony.com/doc/8.2/components/console.html'];
        yield '8.0 page with anchor' => ['https://symfony.com/doc/8.0/routing.html#debugging-routes', DocSite::Symfony, 'routing', 'debugging-routes', 'https://symfony.com/doc/8.2/routing.html#debugging-routes'];
        yield 'current over http' => ['http://symfony.com/doc/current/book/doctrine.html', DocSite::Symfony, 'book/doctrine', null, 'https://symfony.com/doc/8.2/book/doctrine.html'];
        yield 'old version on www' => ['https://www.symfony.com/doc/2.3/components/yaml.html#', DocSite::Symfony, 'components/yaml', null, 'https://symfony.com/doc/8.2/components/yaml.html'];
        yield '8.2 page' => ['https://symfony.com/doc/8.2/routing.html', DocSite::Symfony, 'routing', null, 'https://symfony.com/doc/8.2/routing.html'];
        yield 'php-doc path' => ['php-doc/reference/array/functions/array-map.xml', DocSite::Php, 'https://www.php.net/manual/en/function.array-map.php', null, 'https://www.php.net/manual/en/function.array-map.php'];
        yield 'php-doc lookup' => ['php-doc/install/unix.xml', DocSite::Php, 'https://www.php.net/manual-lookup.php?scope=quickref&pattern=unix', null, 'https://www.php.net/manual-lookup.php?scope=quickref&pattern=unix'];
        yield 'php.net manual over http' => ['http://php.net/manual/en/functions.arguments.php#functions.arguments.type-declaration', DocSite::Php, 'https://www.php.net/manual/en/functions.arguments.php', 'functions.arguments.type-declaration', 'https://www.php.net/manual/en/functions.arguments.php#functions.arguments.type-declaration'];
        yield 'php.net manual in french' => ['https://www.php.net/manual/fr/function.explode.php', DocSite::Php, 'https://www.php.net/manual/en/function.explode.php', null, 'https://www.php.net/manual/en/function.explode.php'];
        yield 'php.net short link' => ['https://php.net/interfaces', DocSite::Php, 'https://www.php.net/interfaces', null, 'https://www.php.net/interfaces'];
    }

    #[DataProvider('handledLinks')]
    public function testReadsAHandledLink(string $source, DocSite $site, string $page, ?string $anchor, string $url): void
    {
        $target = new DocLinkSource(new DocLinkMapper())->target($source);

        self::assertNotNull($target);
        self::assertSame($site, $target->site);
        self::assertSame($page, $target->page);
        self::assertSame($anchor, $target->anchor);
        self::assertSame($url, $target->url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherLinks(): iterable
    {
        yield 'twig docs' => ['https://twig.symfony.com/doc/3.x/tags/autoescape.html'];
        yield 'symfony bundles' => ['https://symfony.com/bundles/DoctrineFixturesBundle/current/index.html'];
        yield 'php wiki' => ['https://wiki.php.net/rfc/dnf_types'];
        yield 'mdn' => ['https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Vary'];
        yield 'symfony page with a query' => ['https://symfony.com/doc/8.0/routing.html?x=1'];
        yield 'symfony page with a final line feed' => ["https://symfony.com/doc/8.0/routing.html\n"];
        yield 'php.net page with a final line feed' => ["https://www.php.net/manual/en/function.explode.php\n"];
        yield 'broken php-doc path' => ['php-doc/../x.xml'];
        yield 'empty' => [''];
    }

    #[DataProvider('otherLinks')]
    public function testLeavesOtherLinksAlone(string $source): void
    {
        self::assertNull(new DocLinkSource(new DocLinkMapper())->target($source));
    }
}

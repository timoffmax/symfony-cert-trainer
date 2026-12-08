<?php

declare(strict_types=1);

namespace App\Tests\Bank;

use App\Bank\DocLinkMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DocLinkMapperTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function docPaths(): iterable
    {
        yield 'symfony page' => ['sf-doc/console.rst', 'https://symfony.com/doc/8.0/console.html'];
        yield 'symfony subpage' => ['sf-doc/service_container/tags.rst', 'https://symfony.com/doc/8.0/service_container/tags.html'];
        yield 'symfony reference' => ['sf-doc/reference/configuration/twig.rst', 'https://symfony.com/doc/8.0/reference/configuration/twig.html'];
        yield 'php function' => ['php-doc/reference/array/functions/array-map.xml', 'https://www.php.net/manual/en/function.array-map.php'];
        yield 'php class' => ['php-doc/reference/spl/arrayiterator.xml', 'https://www.php.net/manual/en/class.arrayiterator.php'];
        yield 'php method' => ['php-doc/reference/spl/splqueue/enqueue.xml', 'https://www.php.net/manual/en/splqueue.enqueue.php'];
        yield 'php predefined method' => ['php-doc/language/predefined/closure/bindto.xml', 'https://www.php.net/manual/en/closure.bindto.php'];
        yield 'php context' => ['php-doc/language/context/http.xml', 'https://www.php.net/manual/en/context.http.php'];
        yield 'php language' => ['php-doc/language/oop5/late-static-bindings.xml', 'https://www.php.net/manual/en/language.oop5.late-static-bindings.php'];
        yield 'php features' => ['php-doc/features/http-auth.xml', 'https://www.php.net/manual/en/features.http-auth.php'];
        yield 'php migration' => ['php-doc/appendices/migration81/new-features.xml', 'https://www.php.net/manual/en/migration81.new-features.php'];
        yield 'php appendix' => ['php-doc/appendices/tokens.xml', 'https://www.php.net/manual/en/tokens.php'];
        yield 'php fallback' => ['php-doc/install/unix.xml', 'https://www.php.net/manual-lookup.php?scope=quickref&pattern=unix'];
        yield 'absolute link' => ['https://wiki.php.net/rfc/dnf_types', 'https://wiki.php.net/rfc/dnf_types'];
        yield 'absolute link with fragment' => ['https://symfony.com/doc/8.0/routing.html#debugging-routes', 'https://symfony.com/doc/8.0/routing.html#debugging-routes'];
        yield 'fragment with a quote' => ['https://symfony.com/doc/8.0/routing.html#a"b', null];
        yield 'absolute link with query' => ['https://example.com/?tenant=acme', null];
        yield 'no path' => [null, null];
        yield 'unknown prefix' => ['other/x.rst', null];
        yield 'javascript link' => ['javascript:alert(1)', null];
        yield 'parent path' => ['sf-doc/../x.rst', null];
        yield 'wrong suffix' => ['sf-doc/console.xml', null];
        yield 'query in symfony path' => ['sf-doc/console.rst?x=1', null];
    }

    #[DataProvider('docPaths')]
    public function testMapsDocPaths(?string $docPath, ?string $expectedUrl): void
    {
        self::assertSame($expectedUrl, new DocLinkMapper()->map($docPath));
    }
}

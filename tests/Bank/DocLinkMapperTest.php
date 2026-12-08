<?php

declare(strict_types=1);

namespace App\Tests\Bank;

use App\Bank\DocLinkMapper;
use App\DocLink\DocLinkEntry;
use App\DocLink\DocLinkMap;
use App\Enum\DocLinkStatus;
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
        self::assertSame($expectedUrl, new DocLinkMapper()->map($docPath, new DocLinkMap()));
    }

    /**
     * @return iterable<string, array{string, DocLinkStatus, string|null, string}>
     */
    public static function checkedLinks(): iterable
    {
        $page = 'https://symfony.com/doc/8.2/console.html';
        $anchored = 'https://symfony.com/doc/8.0/routing.html#debugging-routes';

        yield 'ok path' => ['sf-doc/console.rst', DocLinkStatus::Ok, $page, $page];
        yield 'redirected link' => ['https://symfony.com/doc/2.8/old.html', DocLinkStatus::Redirected, $page, $page];
        yield 'anchor missing: the page' => [$anchored, DocLinkStatus::AnchorMissing, 'https://symfony.com/doc/8.2/routing.html', 'https://symfony.com/doc/8.2/routing.html'];
        yield 'page missing: the bank link' => [$anchored, DocLinkStatus::PageMissing, null, $anchored];
        yield 'unknown php link: the bank link' => ['php-doc/install/unix.xml', DocLinkStatus::Unknown, null, 'https://www.php.net/manual-lookup.php?scope=quickref&pattern=unix'];
        yield 'checked php link' => ['http://php.net/manual/en/book.json.php', DocLinkStatus::Ok, 'https://www.php.net/manual/en/book.json.php', 'https://www.php.net/manual/en/book.json.php'];
        yield 'a url the map may not hold: the bank link' => ['sf-doc/console.rst', DocLinkStatus::Ok, 'https://example.com/console.html', 'https://symfony.com/doc/8.0/console.html'];
    }

    #[DataProvider('checkedLinks')]
    public function testTheMapReplacesALinkOnlyWithACheckedPage(string $docPath, DocLinkStatus $status, ?string $checkedUrl, string $expectedUrl): void
    {
        $docLinks = new DocLinkMap([$docPath => new DocLinkEntry($checkedUrl, $status, '2026-12-08')]);

        self::assertSame($expectedUrl, new DocLinkMapper()->map($docPath, $docLinks));
    }

    public function testAPathWithoutABankLinkGetsNoMapUrl(): void
    {
        $docLinks = new DocLinkMap(['other/x.rst' => new DocLinkEntry('https://symfony.com/doc/8.2/x.html', DocLinkStatus::Ok, '2026-12-08')]);

        self::assertNull(new DocLinkMapper()->map('other/x.rst', $docLinks));
        self::assertNull(new DocLinkMapper()->map(null, $docLinks));
    }

    public function testTheFingerprintCoversTheMap(): void
    {
        $mapper = new DocLinkMapper();
        $docLinks = new DocLinkMap(['sf-doc/console.rst' => new DocLinkEntry(null, DocLinkStatus::PageMissing, '2026-12-08')]);

        self::assertNotSame($mapper->fingerprint(new DocLinkMap()), $mapper->fingerprint($docLinks));
    }
}

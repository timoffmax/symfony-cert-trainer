<?php

declare(strict_types=1);

namespace App\Tests\DocLink;

use App\Bank\DocLinkMapper;
use App\DocLink\DocLinkSource;
use App\DocLink\DocsCheckout;
use App\DocLink\OfflineDocChecker;
use App\DocLink\RstAnchors;
use App\Enum\DocLinkStatus;
use App\Tests\TempDirectoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class OfflineDocCheckerTest extends TestCase
{
    use TempDirectoryTrait;

    private const string DOCS = __DIR__ . '/../Fixtures/symfony-docs';

    private const string TODAY = '2026-12-08';

    /**
     * @return iterable<string, array{string, DocLinkStatus, string|null}>
     */
    public static function links(): iterable
    {
        yield 'page' => ['sf-doc/routing.rst', DocLinkStatus::Ok, 'https://symfony.com/doc/8.2/routing.html'];
        yield 'title anchor' => ['https://symfony.com/doc/8.0/routing.html#debugging-routes', DocLinkStatus::Ok, 'https://symfony.com/doc/8.2/routing.html#debugging-routes'];
        yield 'label anchor' => ['https://symfony.com/doc/current/routing.html#routing-creating-routes', DocLinkStatus::Ok, 'https://symfony.com/doc/8.2/routing.html#routing-creating-routes'];
        yield 'anchor in its Sphinx form' => ['https://symfony.com/doc/8.0/routing.html#routing_debugging', DocLinkStatus::Ok, 'https://symfony.com/doc/8.2/routing.html#routing-debugging'];
        yield 'anchor of an included file' => ['https://symfony.com/doc/8.0/routing.html#included-section', DocLinkStatus::Ok, 'https://symfony.com/doc/8.2/routing.html#included-section'];
        yield 'missing anchor' => ['https://symfony.com/doc/8.0/routing.html#matching-the-http-scheme', DocLinkStatus::AnchorMissing, 'https://symfony.com/doc/8.2/routing.html'];
        yield 'indented code is no title' => ['https://symfony.com/doc/8.0/routing.html#indented-code', DocLinkStatus::AnchorMissing, 'https://symfony.com/doc/8.2/routing.html'];
        yield 'missing page' => ['https://symfony.com/doc/8.0/no_such_page.html#x', DocLinkStatus::PageMissing, null];
        yield 'redirect keeps its anchor' => ['https://symfony.com/doc/4.4/components/console.html#console-events', DocLinkStatus::Redirected, 'https://symfony.com/doc/8.2/console.html#console-events'];
        yield 'redirect adds its anchor' => ['https://symfony.com/doc/4.4/components/console/events.html', DocLinkStatus::Redirected, 'https://symfony.com/doc/8.2/console.html#console-events'];
        yield 'redirect anchor after a lost one' => ['https://symfony.com/doc/4.4/components/console/events.html#the-old-event', DocLinkStatus::Redirected, 'https://symfony.com/doc/8.2/console.html#console-events'];
        yield 'redirect without the anchor' => ['https://symfony.com/doc/4.4/components/console.html#the-old-event', DocLinkStatus::AnchorMissing, 'https://symfony.com/doc/8.2/console.html'];
        yield 'redirect chain' => ['https://symfony.com/doc/2.8/old/chain.html', DocLinkStatus::Redirected, 'https://symfony.com/doc/8.2/console.html'];
        yield 'redirect out of the docs' => ['https://symfony.com/doc/2.8/gone/page.html', DocLinkStatus::PageMissing, null];
        yield 'redirect loop' => ['https://symfony.com/doc/2.8/loop/a.html', DocLinkStatus::PageMissing, null];
    }

    #[DataProvider('links')]
    public function testChecksTheLinkAgainstTheCheckout(string $source, DocLinkStatus $status, ?string $url): void
    {
        $docLinkSource = new DocLinkSource(new DocLinkMapper());
        $rstAnchors = new RstAnchors();
        $target = $docLinkSource->target($source);
        self::assertNotNull($target);

        $entry = new OfflineDocChecker($docLinkSource, $rstAnchors)->check($target, new DocsCheckout(self::DOCS, $rstAnchors), self::TODAY);

        self::assertSame($status, $entry->status);
        self::assertSame($url, $entry->url);
        self::assertSame(self::TODAY, $entry->checked);
    }

    public function testARepeatedTitleIdIsNumberedAcrossThePageAndItsIncludeInDocumentOrder(): void
    {
        $ids = new DocsCheckout(self::DOCS, new RstAnchors())->anchorIds('reference/options');

        self::assertSame(['options', 'retry-strategy', 'retry-strategy-1', 'retry-strategy-2'], array_keys($ids));
    }

    public function testAFolderWithoutAnIndexPageIsNoCheckout(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('is no symfony-docs checkout');

        new DocsCheckout(__DIR__, new RstAnchors());
    }

    public function testAnIncludeOutsideTheCheckoutAddsNoIds(): void
    {
        $directory = $this->createTempDirectory('docs');

        try {
            file_put_contents("{$directory}/index.rst", "Index\n=====\n\n.. include:: ../outside.rst.inc\n");
            file_put_contents(dirname($directory) . '/outside.rst.inc', "Outside\n-------\n");

            $ids = new DocsCheckout($directory, new RstAnchors())->anchorIds('index');

            self::assertSame(['index' => true], $ids);
            self::assertSame([], new DocsCheckout($directory, new RstAnchors())->anchorIds('missing'));
            self::assertNull(new DocsCheckout($directory, new RstAnchors())->redirect('missing'));
        } finally {
            unlink(dirname($directory) . '/outside.rst.inc');
            $this->removeTempDirectory($directory);
        }
    }
}

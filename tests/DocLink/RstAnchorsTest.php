<?php

declare(strict_types=1);

namespace App\Tests\DocLink;

use App\DocLink\RstAnchors;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RstAnchorsTest extends TestCase
{
    private const string FIXTURE = __DIR__ . '/../Fixtures/symfony-docs/routing.rst';

    public function testFindsTheLabelsAndTheTitleIdsOfAPage(): void
    {
        $ids = new RstAnchors()->ids((string)file_get_contents(self::FIXTURE));

        self::assertSame(
            [
                'routing',
                'routing-creating-routes',
                'creating-routes',
                'creating-routes-as-attributes',
                'the-route-attribute',
                'using-route',
                'read-the-routing-guide-here',
                'routing-debugging',
                'debugging-routes',
            ],
            array_keys($ids),
        );
    }

    public function testAnUnderlineNeedsABlankLineOrAnOverlineBeforeItsTitle(): void
    {
        $rst = "=========\nTitle\n=========\n\nSome text\nmore text\n---------\n\nTitle Two\n~~~\n";

        self::assertSame(['title', 'title-two'], array_keys(new RstAnchors()->ids($rst)));
    }

    public function testNumbersARepeatedTitleIdInPageOrder(): void
    {
        $rst = "retry_strategy\n~~~~~~~~~~~~~~\n\nOther\n~~~~~\n\nRetry Strategy\n~~~~~~~~~~~~~~\n\n``retry_strategy``\n~~~~~~~~~~~~~~~~~~\n";

        self::assertSame(['retry-strategy', 'other', 'retry-strategy-1', 'retry-strategy-2'], array_keys(new RstAnchors()->ids($rst)));
    }

    public function testReadsEachIncludedFileInPlace(): void
    {
        $rst = ".. include:: /_includes/extra.rst.inc\n\ntext\n.. include:: local.rst.inc\n";
        $read = [];

        $text = new RstAnchors()->withIncludes($rst, static function (string $include) use (&$read): string {
            $read[] = $include;

            return "<{$include}>";
        });

        self::assertSame(['/_includes/extra.rst.inc', 'local.rst.inc'], $read);
        self::assertSame("\n</_includes/extra.rst.inc>\n\n\ntext\n\n<local.rst.inc>\n\n", $text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function texts(): iterable
    {
        yield 'plain' => ['Debugging Routes', 'debugging-routes'];
        yield 'underscores' => ['routing_debugging', 'routing-debugging'];
        yield 'runs of signs' => ['Querying for Objects: Doctrine\'s Query Builder', 'querying-for-objects-doctrine-s-query-builder'];
        yield 'signs at both ends' => ['  -- #[Route] --  ', 'route'];
        yield 'digits' => ['1) Assigning the Error Level', '1-assigning-the-error-level'];
        yield 'nothing left' => ['---', ''];
    }

    #[DataProvider('texts')]
    public function testNormalizesATextIntoAnId(string $text, string $id): void
    {
        self::assertSame($id, new RstAnchors()->normalize($text));
    }
}

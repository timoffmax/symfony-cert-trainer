<?php

declare(strict_types=1);

namespace App\Tests\DocLink;

use App\Bank\BankFolders;
use App\DocLink\DocLinkCollector;
use App\Enum\Pack;
use App\Tests\BankFixtureTrait;
use App\Tests\TempDirectoryTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DocLinkCollectorTest extends KernelTestCase
{
    use BankFixtureTrait;
    use TempDirectoryTrait;

    private BankFolders $folders;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->folders = $this->createFixtureBanks();
    }

    protected function tearDown(): void
    {
        $this->removeFixtureBanks($this->folders);
        parent::tearDown();
    }

    public function testCollectsTheDocLinksOfThePacksAndTheDocsEvidenceOfTheirChecks(): void
    {
        $evidence = static fn (string $kind, string $url): array => ['kind' => $kind, 'url' => $url, 'label' => 'x'];
        file_put_contents("{$this->folders->publicDirectory}/checks/sf8.json", json_encode([
            'sf8:ROUT-01' => ['evidence' => [
                $evidence('symfony-docs', 'https://symfony.com/doc/8.2/routing.html#debugging-routes'),
                $evidence('symfony-source', 'https://github.com/symfony/symfony/blob/v8.2.0/src/x.php#L1'),
                $evidence('php-docs', 'https://www.php.net/manual/en/function.explode.php'),
            ]],
            'sf8:broken' => 'no object',
        ], JSON_THROW_ON_ERROR));
        file_put_contents("{$this->folders->privateDirectory}/mine/checks.json", json_encode([
            'private:mine:routing-01' => ['evidence' => [
                $evidence('symfony-docs', 'https://symfony.com/doc/8.2/routing.html#debugging-routes'),
                $evidence('symfony-docs', 'https://symfony.com/doc/8.2/console.html'),
            ]],
        ], JSON_THROW_ON_ERROR));

        $sources = self::getContainer()->get(DocLinkCollector::class)->collect(Pack::cases(), $this->folders);

        self::assertSame(
            [
                'https://symfony.com/doc/8.0/routing.html',
                'https://symfony.com/doc/8.0/routing.html#creating-routes-as-attributes',
                'https://symfony.com/doc/8.2/routing.html#debugging-routes',
                'https://www.php.net/manual/en/function.explode.php',
            ],
            $sources->publicSources,
        );
        self::assertSame(
            [
                'https://symfony.com/doc/8.0/routing.html#parameters-validation',
                'https://symfony.com/doc/8.2/console.html',
            ],
            $sources->privateSources,
        );
    }
}

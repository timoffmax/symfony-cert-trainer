<?php

declare(strict_types=1);

namespace App\Tests;

use App\Bank\BankFolders;
use App\Enum\Pack;

/**
 * Builds temp bank folders for the link check and answer check tests: every public pack with a SOURCE file, the sf8
 * routing fixture, and the private pack folder "mine" with the choices fixture. The class also uses TempDirectoryTrait.
 */
trait BankFixtureTrait
{
    private const string BANK_FIXTURES = __DIR__ . '/Fixtures/banks';

    private function createFixtureBanks(): BankFolders
    {
        $public = $this->createTempDirectory('banks');
        $private = $this->createTempDirectory('private');

        foreach (Pack::cases() as $pack) {
            if (Pack::Private !== $pack) {
                mkdir("{$public}/{$pack->value}");
                file_put_contents("{$public}/{$pack->value}/SOURCE", "version 1\n");
            }
        }

        file_put_contents("{$public}/simulator/sf-questions.json", '{"questions": []}');
        file_put_contents("{$public}/simulator/php-questions.json", '{"questions": []}');
        copy(self::BANK_FIXTURES . '/categories/routing.yml', "{$public}/sf8/routing.yml");
        mkdir("{$public}/checks");
        mkdir("{$private}/mine");
        file_put_contents("{$private}/mine/SOURCE", "version 3\nformat choices-json\n");
        copy(self::BANK_FIXTURES . '/choices/routing.json', "{$private}/mine/routing.json");

        return new BankFolders($public, $private);
    }

    private function removeFixtureBanks(BankFolders $folders): void
    {
        $this->removeTempDirectory($folders->publicDirectory);
        $this->removeTempDirectory($folders->privateDirectory);
    }
}

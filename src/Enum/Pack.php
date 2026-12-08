<?php

declare(strict_types=1);

namespace App\Enum;

use App\Bank\BankFolders;

/**
 * Names one imported question pack: its folder, its bank and the tracks it holds; the import reads them in case order.
 */
enum Pack: string
{
    case Simulator = 'simulator';
    case CertificationySymfony = 'certificationy-symfony';
    case CertificationyPhp = 'certificationy-php';
    case Sf8 = 'sf8';
    case Manonlamarre = 'manonlamarre';
    case Merlin = 't-merlin';
    case CertTrainer = 'cert-trainer';
    case Private = 'private';

    /**
     * Returns the bank whose questions this pack holds.
     *
     * @return Bank
     */
    public function bank(): Bank
    {
        return match ($this) {
            self::Simulator => Bank::Simulator,
            self::CertificationySymfony, self::CertificationyPhp => Bank::Certificationy,
            self::Sf8 => Bank::Sf8,
            self::Manonlamarre => Bank::Manonlamarre,
            self::Merlin => Bank::Merlin,
            self::CertTrainer => Bank::CertTrainer,
            self::Private => Bank::Private,
        };
    }

    /**
     * Returns the tracks this pack holds; the import retires missing rows only inside them.
     *
     * @return list<Track>
     */
    public function tracks(): array
    {
        return match ($this) {
            self::CertificationySymfony => [Track::Symfony],
            self::CertificationyPhp => [Track::Php],
            default => [Track::Symfony, Track::Php],
        };
    }

    /**
     * Tells whether the import skips a question whose text an earlier pack holds (the first three packs keep theirs).
     *
     * @return bool
     */
    public function skipsEarlierDuplicates(): bool
    {
        return match ($this) {
            self::Simulator, self::CertificationySymfony, self::CertificationyPhp => false,
            default => true,
        };
    }

    /**
     * Returns the pack's folder: banks/<pack> for a public pack, the private folder (one sub-folder per pack) for Private.
     *
     * @param BankFolders $folders
     *
     * @return string
     */
    public function directory(BankFolders $folders): string
    {
        return match ($this) {
            self::Private => $folders->privateDirectory,
            default => "{$folders->publicDirectory}/{$this->value}",
        };
    }
}

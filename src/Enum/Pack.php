<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Names one imported question pack: its folder under banks/, its bank and the tracks it holds.
 */
enum Pack: string
{
    case Simulator = 'simulator';
    case CertificationySymfony = 'certificationy-symfony';
    case CertificationyPhp = 'certificationy-php';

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
            self::Simulator => [Track::Symfony, Track::Php],
            self::CertificationySymfony => [Track::Symfony],
            self::CertificationyPhp => [Track::Php],
        };
    }
}

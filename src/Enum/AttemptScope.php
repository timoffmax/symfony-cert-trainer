<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Names the simulator tracks an attempt draws from; mixed takes about 10 of 75 questions from the PHP track.
 */
enum AttemptScope: string
{
    case Symfony = 'symfony';
    case Php = 'php';
    case Mixed = 'mixed';

    /**
     * Returns the tracks the scope draws from.
     *
     * @return list<Track>
     */
    public function tracks(): array
    {
        return match ($this) {
            self::Symfony => [Track::Symfony],
            self::Php => [Track::Php],
            self::Mixed => [Track::Symfony, Track::Php],
        };
    }

    /**
     * Returns the name the pages show.
     *
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Symfony => 'Symfony',
            self::Php => 'PHP',
            self::Mixed => 'Mixed',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Names the banks an attempt draws its questions from.
 */
enum AttemptSource: string
{
    case Simulator = 'simulator';
    case Certificationy = 'certificationy';
    case Both = 'both';

    /**
     * Tells whether the run draws from the simulator bank, so that the scope applies.
     *
     * @return bool
     */
    public function includesSimulator(): bool
    {
        return (self::Certificationy !== $this);
    }

    /**
     * Tells whether the run draws from the certificationy bank, so that the categories apply.
     *
     * @return bool
     */
    public function includesCertificationy(): bool
    {
        return (self::Simulator !== $this);
    }

    /**
     * Returns the name the pages show.
     *
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Simulator => 'Simulator',
            self::Certificationy => 'Certificationy',
            self::Both => 'Both banks',
        };
    }
}

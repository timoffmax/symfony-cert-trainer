<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Names the community question bank that a question comes from.
 */
enum Bank: string
{
    case Simulator = 'simulator';
    case Certificationy = 'certificationy';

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
        };
    }
}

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
    case All = 'all';

    /**
     * Tells whether the run draws from the simulator bank (and with All, from every bank picked by track), so that
     * the scope applies.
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
     * Tells whether the run needs a ticked category: All also draws from the banks picked by track, so it may have none.
     *
     * @return bool
     */
    public function requiresCategories(): bool
    {
        return match ($this) {
            self::Certificationy, self::Both => true,
            self::Simulator, self::All => false,
        };
    }

    /**
     * Returns the banks whose questions the run picks by scope; certificationy questions go by category.
     *
     * @return list<Bank>
     */
    public function trackBanks(): array
    {
        return match ($this) {
            self::Simulator, self::Both => [Bank::Simulator],
            self::Certificationy => [],
            self::All => Bank::trackPicked(),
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
            self::Simulator => 'Simulator',
            self::Certificationy => 'Certificationy',
            self::Both => 'Both banks',
            self::All => 'All banks',
        };
    }
}

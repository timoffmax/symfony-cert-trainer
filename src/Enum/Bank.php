<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Names the question bank that a question comes from; Private holds every private pack of banks-private/.
 */
enum Bank: string
{
    case Simulator = 'simulator';
    case Certificationy = 'certificationy';
    case Sf8 = 'sf8';
    case Manonlamarre = 'manonlamarre';
    case Merlin = 't-merlin';
    case CertTrainer = 'cert-trainer';
    case Private = 'private';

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
            self::Sf8 => 'Sf-8.0',
            self::Manonlamarre => 'Manonlamarre',
            self::Merlin => 't-merlin',
            self::CertTrainer => 'cert-trainer',
            self::Private => 'Private packs',
        };
    }

    /**
     * Returns the banks whose questions a quiz picks by track (every bank but certificationy, which goes by category).
     *
     * @return list<Bank>
     */
    public static function trackPicked(): array
    {
        $result = [];
        $banks = self::cases();

        foreach ($banks as $bank) {
            if ($bank->isTrackPicked()) {
                $result[] = $bank;
            }
        }

        return $result;
    }

    /**
     * Tells whether a quiz picks this bank's questions by track; certificationy questions go by category.
     *
     * @return bool
     */
    public function isTrackPicked(): bool
    {
        return (self::Certificationy !== $this);
    }
}

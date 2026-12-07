<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Says how well a question category fits the Symfony 8 exam: current, legacy (kept out of exam runs) or outdated.
 */
enum Relevance: string
{
    case Current = 'current';
    case Legacy = 'legacy';
    case Outdated = 'outdated';
}

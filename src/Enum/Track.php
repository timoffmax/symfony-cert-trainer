<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Names the part of a bank a question belongs to: the Symfony questions or the PHP questions.
 */
enum Track: string
{
    case Symfony = 'symfony';
    case Php = 'php';
}

<?php

declare(strict_types=1);

namespace App\Bank\Simulator;

use App\Enum\Track;

/**
 * Names the simulator question files (without extension) and the track each one holds.
 */
final class SimulatorFiles
{
    public const array TRACKS = [
        'sf-questions' => Track::Symfony,
        'php-questions' => Track::Php,
    ];

    public const string PHP_EXTENSION = '.php';

    public const string JSON_EXTENSION = '.json';
}

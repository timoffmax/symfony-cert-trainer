<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Says what an answer check concluded about the bank's marked answer set: right, wrong, or not sure.
 */
enum CheckVerdict: string
{
    case Correct = 'correct';
    case Wrong = 'wrong';
    case Unsure = 'unsure';
}

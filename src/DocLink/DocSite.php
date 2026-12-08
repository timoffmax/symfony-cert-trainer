<?php

declare(strict_types=1);

namespace App\DocLink;

/**
 * Names the docs site of a doc link that the link check handles: the Symfony docs or the PHP manual.
 */
enum DocSite: string
{
    case Symfony = 'symfony';
    case Php = 'php';
}

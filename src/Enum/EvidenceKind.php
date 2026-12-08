<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Names the source an answer check cites: the Symfony docs, the PHP manual, the Symfony source or this project.
 */
enum EvidenceKind: string
{
    case SymfonyDocs = 'symfony-docs';
    case PhpDocs = 'php-docs';
    case SymfonySource = 'symfony-source';
    case ProjectSource = 'project-source';

    /**
     * Returns the name the pages show before the evidence link.
     *
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::SymfonyDocs => 'Symfony docs',
            self::PhpDocs => 'PHP manual',
            self::SymfonySource => 'Symfony source',
            self::ProjectSource => 'Project source',
        };
    }
}

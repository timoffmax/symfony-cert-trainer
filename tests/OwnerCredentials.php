<?php

declare(strict_types=1);

namespace App\Tests;

/**
 * The test owner; tests/Fixtures/owner_password_hash holds the hash of PASSWORD.
 */
final class OwnerCredentials
{
    public const string USERNAME = 'owner';

    public const string PASSWORD = 'correct horse battery staple';

    public const string WRONG_PASSWORD = 'wrong horse battery staple';
}

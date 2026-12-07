<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Security\OwnerUserProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;

final class OwnerUserProviderTest extends TestCase
{
    private const string USERNAME = 'owner';

    private const string HASH = '$2y$04$hash';

    public function testLoadsOwnerWithHashAndRole(): void
    {
        $provider = new OwnerUserProvider(self::USERNAME, self::HASH);

        $user = $provider->loadUserByIdentifier(self::USERNAME);

        self::assertInstanceOf(InMemoryUser::class, $user);
        self::assertSame(self::USERNAME, $user->getUserIdentifier());
        self::assertSame(self::HASH, $user->getPassword());
        self::assertSame([OwnerUserProvider::ROLE_OWNER], $user->getRoles());
    }

    public function testUnknownNameIsNotFound(): void
    {
        $provider = new OwnerUserProvider(self::USERNAME, self::HASH);

        $this->expectException(UserNotFoundException::class);

        $provider->loadUserByIdentifier('Owner');
    }

    public function testEmptyConfiguredNameMatchesNothing(): void
    {
        $provider = new OwnerUserProvider('', self::HASH);

        $this->expectException(UserNotFoundException::class);

        $provider->loadUserByIdentifier('');
    }

    public function testRefreshReloadsCurrentHash(): void
    {
        $oldUser = new InMemoryUser(self::USERNAME, 'old-hash', [OwnerUserProvider::ROLE_OWNER]);
        $provider = new OwnerUserProvider(self::USERNAME, self::HASH);

        $user = $provider->refreshUser($oldUser);

        self::assertInstanceOf(InMemoryUser::class, $user);
        self::assertSame(self::HASH, $user->getPassword());
    }

    public function testRefreshRefusesOtherUserClasses(): void
    {
        $provider = new OwnerUserProvider(self::USERNAME, self::HASH);
        $user = $this->createStub(UserInterface::class);

        $this->expectException(UnsupportedUserException::class);

        $provider->refreshUser($user);
    }

    public function testSupportsOnlyInMemoryUser(): void
    {
        $provider = new OwnerUserProvider(self::USERNAME, self::HASH);

        self::assertTrue($provider->supportsClass(InMemoryUser::class));
        self::assertFalse($provider->supportsClass(UserInterface::class));
    }
}

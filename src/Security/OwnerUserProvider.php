<?php

declare(strict_types=1);

namespace App\Security;

use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The app's one user: the name from OWNER_USERNAME, the password hash from the file in OWNER_PASSWORD_HASH_FILE.
 *
 * @implements UserProviderInterface<InMemoryUser>
 */
final readonly class OwnerUserProvider implements UserProviderInterface
{
    public const string ROLE_OWNER = 'ROLE_OWNER';

    /**
     * Takes the owner's name and password hash from the environment.
     *
     * @param string $username
     * @param string $passwordHash
     */
    public function __construct(
        #[Autowire(env: 'OWNER_USERNAME')]
        private string $username,
        #[Autowire(env: 'trim:file:resolve:OWNER_PASSWORD_HASH_FILE')]
        #[SensitiveParameter]
        private string $passwordHash,
    ) {
    }

    /**
     * Returns the owner for the owner's name; any other name is an unknown user.
     *
     * @param string $identifier
     *
     * @return UserInterface
     *
     * @throws UserNotFoundException
     */
    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $isOwner = $this->isOwner($identifier);

        if (false === $isOwner) {
            $exception = new UserNotFoundException();
            $exception->setUserIdentifier($identifier);

            throw $exception;
        }

        return new InMemoryUser($this->username, $this->passwordHash, [self::ROLE_OWNER]);
    }

    /**
     * Reloads the owner, so that a changed password hash ends the old sessions.
     *
     * @param UserInterface $user
     *
     * @return UserInterface
     *
     * @throws UnsupportedUserException
     * @throws UserNotFoundException
     */
    public function refreshUser(UserInterface $user): UserInterface
    {
        $isSupported = ($user instanceof InMemoryUser);

        if (false === $isSupported) {
            $userClass = $user::class;

            throw new UnsupportedUserException("Users of class \"{$userClass}\" are not supported.");
        }

        $identifier = $user->getUserIdentifier();

        return $this->loadUserByIdentifier($identifier);
    }

    /**
     * Tells whether this provider loads users of the class.
     *
     * @param string $class
     *
     * @return bool
     */
    public function supportsClass(string $class): bool
    {
        return (InMemoryUser::class === $class);
    }

    /**
     * Tells whether the name is the configured owner name (an empty configured name matches nothing).
     *
     * @param string $identifier
     *
     * @return bool
     */
    private function isOwner(string $identifier): bool
    {
        return (('' !== $this->username) && ($this->username === $identifier));
    }
}

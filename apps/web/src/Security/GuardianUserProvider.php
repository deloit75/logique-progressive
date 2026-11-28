<?php

declare(strict_types=1);

namespace App\Security;

use App\Persistence\AccountRepository;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Seuls les comptes "guardian" actifs peuvent se connecter.
 * La relecture en base a chaque requete invalide les comptes desactives.
 *
 * @implements UserProviderInterface<GuardianUser>
 */
final class GuardianUserProvider implements UserProviderInterface
{
    public function __construct(private readonly AccountRepository $accounts)
    {
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $row = $this->accounts->findActiveGuardianByIdentifier($identifier);
        if ($row === null) {
            throw new UserNotFoundException();
        }

        return $this->hydrate($row);
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof GuardianUser) {
            throw new UnsupportedUserException('Type de compte non pris en charge.');
        }

        $row = $this->accounts->findActiveGuardianById($user->getId());
        if ($row === null) {
            throw new UserNotFoundException();
        }

        return $this->hydrate($row);
    }

    public function supportsClass(string $class): bool
    {
        return $class === GuardianUser::class || is_subclass_of($class, GuardianUser::class);
    }

    /** @param array<string,mixed> $row */
    private function hydrate(array $row): GuardianUser
    {
        return new GuardianUser(
            (int) $row['id'],
            (string) $row['login'],
            (string) $row['password_hash'],
        );
    }
}

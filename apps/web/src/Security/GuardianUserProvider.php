<?php

declare(strict_types=1);

namespace App\Security;

use App\Persistence\AccountRepository;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Un seul pare-feu, deux types d'identités au rôle explicitement distinct.
 * La relecture en base désactive immédiatement un compte suspendu.
 *
 * @implements UserProviderInterface<UserInterface>
 */
final class GuardianUserProvider implements UserProviderInterface
{
    public function __construct(private readonly AccountRepository $accounts)
    {
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $row = $this->accounts->findActiveLoginAccount($identifier);
        if ($row === null) {
            throw new UserNotFoundException();
        }

        return $this->hydrate($row);
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof GuardianUser && !$user instanceof StudentUser) {
            throw new UnsupportedUserException('Type de compte non pris en charge.');
        }

        $row = $this->accounts->findActiveLoginAccountById($user->getId());
        if ($row === null) {
            throw new UserNotFoundException();
        }

        // Empêcher de transformer un compte parent en compte élève, ou
        // de rattacher un compte élève à un autre enfant en conservant
        // une ancienne session valide.
        if ($user instanceof GuardianUser && $row['role'] !== 'guardian') {
            throw new UserNotFoundException();
        }
        if ($user instanceof StudentUser
            && ($row['role'] !== 'learner'
                || (int) $row['learner_id'] !== $user->getLearnerId())) {
            throw new UserNotFoundException();
        }

        return $this->hydrate($row);
    }

    public function supportsClass(string $class): bool
    {
        return $class === GuardianUser::class || $class === StudentUser::class
            || is_subclass_of($class, GuardianUser::class)
            || is_subclass_of($class, StudentUser::class);
    }

    /** @param array<string,mixed> $row */
    private function hydrate(array $row): UserInterface
    {
        if ($row['role'] === 'guardian') {
            return new GuardianUser(
                (int) $row['id'],
                (string) $row['login'],
                (string) $row['password_hash'],
            );
        }

        if ($row['role'] === 'learner'
            && $row['learner_id'] !== null && (int) $row['learner_id'] > 0) {
            return new StudentUser(
                (int) $row['id'],
                (string) $row['login'],
                (string) $row['password_hash'],
                (int) $row['learner_id'],
            );
        }

        throw new UserNotFoundException();
    }
}

<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Un eleve authentifie est lie a un seul profil. Il n'obtient aucun droit parent.
 */
final class StudentUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    public function __construct(
        private readonly int $id,
        private readonly string $login,
        private readonly string $passwordHash,
        private readonly int $learnerId,
    ) {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getLearnerId(): int
    {
        return $this->learnerId;
    }

    public function getUserIdentifier(): string
    {
        return $this->login;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return ['ROLE_ELEVE', 'ROLE_USER'];
    }

    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }

    public function eraseCredentials(): void
    {
    }
}

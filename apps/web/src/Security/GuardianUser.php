<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Identite de session d'un responsable. Aucun profil enfant n'est confondu
 * avec le compte connecte. La session ne contient pas le mot de passe brut.
 */
final class GuardianUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    public function __construct(
        private readonly int $id,
        private readonly string $login,
        private readonly string $passwordHash,
    ) {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getUserIdentifier(): string
    {
        return $this->login;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return ['ROLE_PARENT', 'ROLE_USER'];
    }

    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }

    public function eraseCredentials(): void
    {
        // Aucun mot de passe en clair n'est retenu dans cet objet.
    }
}

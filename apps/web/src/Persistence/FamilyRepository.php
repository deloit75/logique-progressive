<?php

declare(strict_types=1);

namespace App\Persistence;

use App\Infrastructure\Database\DatabaseConnection;
use PDO;

/**
 * Passage progressif de l'ancien lien parent/enfant vers les familles.
 * Tant que la migration 002 n'est pas appliquée, les anciens écrans restent actifs.
 */
final class FamilyRepository
{
    private ?bool $ready = null;

    public function __construct(private readonly DatabaseConnection $database)
    {
    }

    public function isReady(): bool
    {
        if ($this->ready !== null) {
            return $this->ready;
        }

        $statement = $this->database->connect()->prepare(
            'SELECT COUNT(*) FROM lp_schema_migration WHERE version = :version'
        );
        $statement->execute(['version' => '002_families_invitations']);

        return $this->ready = (int) $statement->fetchColumn() === 1;
    }

    public function forGuardian(int $guardianAccountId): ?int
    {
        if ($guardianAccountId < 1 || !$this->isReady()) {
            return null;
        }

        $statement = $this->database->connect()->prepare(
            "SELECT fm.family_id
             FROM lp_family_member fm
             JOIN lp_account a ON a.id = fm.account_id
             WHERE fm.account_id = :account_id
               AND a.role = 'guardian' AND a.enabled = 1"
        );
        $statement->execute(['account_id' => $guardianAccountId]);
        $id = $statement->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /**
     * @return list<array{login:string, joined_at:string}>
     */
    public function guardians(int $guardianAccountId): array
    {
        $familyId = $this->forGuardian($guardianAccountId);
        if ($familyId === null) {
            return [];
        }

        $statement = $this->database->connect()->prepare(
            "SELECT a.login, fm.joined_at
             FROM lp_family_member fm
             JOIN lp_account a ON a.id = fm.account_id
             WHERE fm.family_id = :family_id
               AND a.role = 'guardian' AND a.enabled = 1
             ORDER BY fm.joined_at, a.login"
        );
        $statement->execute(['family_id' => $familyId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}

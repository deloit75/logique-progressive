<?php

declare(strict_types=1);

namespace App\Persistence;

use App\Infrastructure\Database\DatabaseConnection;
use InvalidArgumentException;
use PDO;

/**
 * Backend uniquement : aucun utilisateur ne peut creer de profil par URL.
 * La future couche d'authentification determinera qui peut appeler ces methodes.
 */
final class LearnerRepository
{
    private const GRADES = [
        'CP', 'CE1', 'CE2', 'CM1', 'CM2', '6e', '5e', '4e', '3e', '2de', '1re', 'Tle',
    ];

    public function __construct(
        private readonly DatabaseConnection $database,
        private readonly FamilyRepository $families,
    )
    {
    }

    public function create(string $displayName, string $grade): int
    {
        $displayName = trim($displayName);

        if ($displayName === '' || strlen($displayName) > 80
            || !in_array($grade, self::GRADES, true)) {
            throw new InvalidArgumentException('Nom de profil ou niveau scolaire invalide.');
        }

        $statement = $this->database->connect()->prepare(
            'INSERT INTO lp_learner (display_name, grade_level)
             VALUES (:display_name, :grade_level)'
        );
        $statement->execute([
            'display_name' => $displayName,
            'grade_level' => $grade,
        ]);

        return (int) $this->database->connect()->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function find(int $learnerId): ?array
    {
        if ($learnerId < 1) {
            return null;
        }

        $statement = $this->database->connect()->prepare(
            'SELECT id, display_name, grade_level, linked_account_id
             FROM lp_learner WHERE id = :learner_id'
        );
        $statement->execute(['learner_id' => $learnerId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /** Un compte élève authentifié est rattaché à un seul profil. */
    public function findForAccount(int $accountId): ?array
    {
        if ($accountId < 1) {
            return null;
        }

        $statement = $this->database->connect()->prepare(
            "SELECT l.id, l.display_name, l.grade_level
             FROM lp_learner l
             JOIN lp_account a ON a.id = l.linked_account_id
             WHERE a.id = :account_id AND a.role = 'learner' AND a.enabled = 1"
        );
        $statement->execute(['account_id' => $accountId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /** Uniquement les profils accessibles au responsable connecte. */
    public function findForGuardian(int $guardianAccountId, int $learnerId): ?array
    {
        if ($guardianAccountId < 1 || $learnerId < 1) {
            return null;
        }

        $sql = $this->families->isReady()
            ? 'SELECT l.id, l.display_name, l.grade_level
               FROM lp_learner l
               JOIN lp_family_learner fl ON fl.learner_id = l.id
               JOIN lp_family_member fm ON fm.family_id = fl.family_id
               WHERE fm.account_id = :guardian_id AND l.id = :learner_id'
            : 'SELECT l.id, l.display_name, l.grade_level
               FROM lp_learner l
               JOIN lp_guardian_learner gl ON gl.learner_id = l.id
               WHERE gl.guardian_account_id = :guardian_id AND l.id = :learner_id';
        $statement = $this->database->connect()->prepare($sql);
        $statement->execute([
            'guardian_id' => $guardianAccountId,
            'learner_id' => $learnerId,
        ]);

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * Mise a jour bornee en SQL a la famille authentifiee.
     * Aucun ID de responsable ne doit etre accepte depuis un formulaire.
     */
    public function updateForGuardian(
        int $guardianAccountId,
        int $learnerId,
        string $displayName,
        string $grade,
    ): bool {
        $displayName = trim($displayName);
        if ($guardianAccountId < 1 || $learnerId < 1 || $displayName === ''
            || strlen($displayName) > 80 || !in_array($grade, self::GRADES, true)) {
            throw new InvalidArgumentException('Nom de profil ou niveau scolaire invalide.');
        }

        $db = $this->database->connect();

        // La jointure empêche toute modification d'un élève d'une autre famille.
        $sql = $this->families->isReady()
            ? 'UPDATE lp_learner l
               JOIN lp_family_learner fl ON fl.learner_id = l.id
               JOIN lp_family_member fm ON fm.family_id = fl.family_id
               SET l.display_name = :name, l.grade_level = :grade
               WHERE l.id = :learner_id AND fm.account_id = :guardian_id'
            : 'UPDATE lp_learner l
               JOIN lp_guardian_learner gl ON gl.learner_id = l.id
               SET l.display_name = :name, l.grade_level = :grade
               WHERE l.id = :learner_id AND gl.guardian_account_id = :guardian_id';
        $statement = $db->prepare($sql);
        $statement->execute([
            'name' => $displayName,
            'grade' => $grade,
            'learner_id' => $learnerId,
            'guardian_id' => $guardianAccountId,
        ]);

        // MySQL rowCount vaut 0 si l'enregistrement existe mais ne change pas.
        return $this->findForGuardian($guardianAccountId, $learnerId) !== null;
    }

    /**
     * Lecture bornee a un compte responsable authentifie et autorise.
     * L'identifiant doit etre celui de la session de securite, jamais du POST.
     *
     * @return list<array<string, mixed>>
     */
    public function forGuardian(int $guardianAccountId): array
    {
        if ($guardianAccountId < 1) {
            return [];
        }

        $sql = $this->families->isReady()
            ? 'SELECT l.id, l.display_name, l.grade_level
               FROM lp_learner l
               JOIN lp_family_learner fl ON fl.learner_id = l.id
               JOIN lp_family_member fm ON fm.family_id = fl.family_id
               WHERE fm.account_id = :guardian_id ORDER BY l.display_name, l.id'
            : 'SELECT l.id, l.display_name, l.grade_level
               FROM lp_learner l
               JOIN lp_guardian_learner gl ON gl.learner_id = l.id
               WHERE gl.guardian_account_id = :guardian_id
               ORDER BY l.display_name, l.id';
        $statement = $this->database->connect()->prepare($sql);
        $statement->execute(['guardian_id' => $guardianAccountId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}

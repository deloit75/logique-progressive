<?php

declare(strict_types=1);

namespace App\Persistence;

use App\Infrastructure\Database\DatabaseConnection;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Un responsable authentifie peut creer, reinitialiser ou suspendre
 * les acces autonomes des seuls enfants de sa famille.
 */
final class StudentAccountRepository
{
    public function __construct(private readonly DatabaseConnection $database)
    {
    }

    /** @return array{login:string,enabled:bool}|null */
    public function status(int $guardianId, int $learnerId): ?array
    {
        if ($guardianId < 1 || $learnerId < 1) {
            return null;
        }

        $statement = $this->database->connect()->prepare(
            "SELECT a.login, a.enabled
             FROM lp_learner l
             JOIN lp_family_learner fl ON fl.learner_id = l.id
             JOIN lp_family_member fm ON fm.family_id = fl.family_id
             JOIN lp_account g ON g.id = fm.account_id
             JOIN lp_account a ON a.id = l.linked_account_id AND a.role = 'learner'
             WHERE fm.account_id = :guardian AND l.id = :learner
               AND g.role = 'guardian' AND g.enabled = 1"
        );
        $statement->execute(['guardian' => $guardianId, 'learner' => $learnerId]);
        $result = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($result)
            ? ['login' => (string) $result['login'], 'enabled' => (bool) $result['enabled']]
            : null;
    }

    /**
     * L'identifiant ne peut etre modifie apres sa creation : reinitialiser
     * le mot de passe n'affecte pas l'historique de l'eleve.
     */
    public function createOrReset(
        int $guardianId,
        int $learnerId,
        string $login,
        string $password,
    ): bool {
        if ($guardianId < 1 || $learnerId < 1
            || strlen($password) < 12 || strlen($password) > 1024) {
            throw new InvalidArgumentException('Données du compte élève invalides.');
        }

        $hash = password_hash($password, PASSWORD_ARGON2ID);
        if (!is_string($hash)) {
            throw new RuntimeException('Hachage du mot de passe impossible.');
        }

        $db = $this->database->connect();
        $ownTransaction = !$db->inTransaction();
        if ($ownTransaction) {
            $db->beginTransaction();
        }

        try {
            $learner = $this->authorizedLearner($db, $guardianId, $learnerId);
            if ($learner === null) {
                throw new InvalidArgumentException('Profil élève non accessible.');
            }

            $accountId = $learner['linked_account_id'];
            $created = $accountId === null;
            if ($created) {
                $login = strtolower(trim($login));
                if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,39}$/D', $login)) {
                    throw new InvalidArgumentException('Identifiant de connexion invalide.');
                }

                $insert = $db->prepare(
                    "INSERT INTO lp_account (login, email, password_hash, role, enabled)
                     VALUES (:login, NULL, :hash, 'learner', 1)"
                );
                $insert->execute(['login' => $login, 'hash' => $hash]);
                $accountId = (int) $db->lastInsertId();

                $attach = $db->prepare(
                    'UPDATE lp_learner SET linked_account_id = :account WHERE id = :learner'
                );
                $attach->execute(['account' => $accountId, 'learner' => $learnerId]);
            } else {
                // Toute ancienne liaison est verifiee dans la transaction.
                $update = $db->prepare(
                    "UPDATE lp_account SET password_hash = :hash, enabled = 1
                     WHERE id = :id AND role = 'learner'"
                );
                $update->execute(['hash' => $hash, 'id' => $accountId]);
            }

            if ($ownTransaction) {
                $db->commit();
            }

            return $created;
        } catch (Throwable $exception) {
            if ($ownTransaction && $db->inTransaction()) {
                $db->rollBack();
            }

            throw $exception;
        }
    }

    public function setEnabled(int $guardianId, int $learnerId, bool $enabled): bool
    {
        if ($guardianId < 1 || $learnerId < 1) {
            return false;
        }

        $db = $this->database->connect();
        $ownTransaction = !$db->inTransaction();
        if ($ownTransaction) {
            $db->beginTransaction();
        }

        try {
            $learner = $this->authorizedLearner($db, $guardianId, $learnerId);
            if ($learner === null || $learner['linked_account_id'] === null) {
                if ($ownTransaction) {
                    $db->rollBack();
                }

                return false;
            }

            $stmt = $db->prepare(
                "UPDATE lp_account SET enabled = :enabled
                 WHERE id = :id AND role = 'learner'"
            );
            $stmt->execute([
                'enabled' => (int) $enabled,
                'id' => (int) $learner['linked_account_id'],
            ]);

            if ($ownTransaction) {
                $db->commit();
            }

            return true;
        } catch (Throwable $exception) {
            if ($ownTransaction && $db->inTransaction()) {
                $db->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * @return array{linked_account_id:int|null}|null
     */
    private function authorizedLearner(PDO $db, int $guardianId, int $learnerId): ?array
    {
        $statement = $db->prepare(
            "SELECT l.linked_account_id, a.role AS linked_role
             FROM lp_learner l
             JOIN lp_family_learner fl ON fl.learner_id = l.id
             JOIN lp_family_member fm ON fm.family_id = fl.family_id
             JOIN lp_account g ON g.id = fm.account_id
             LEFT JOIN lp_account a ON a.id = l.linked_account_id
             WHERE fm.account_id = :guardian AND l.id = :learner
               AND g.enabled = 1 AND g.role = 'guardian'
             FOR UPDATE"
        );
        $statement->execute(['guardian' => $guardianId, 'learner' => $learnerId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        if ($row['linked_account_id'] !== null && $row['linked_role'] !== 'learner') {
            throw new RuntimeException('Liaison de compte élève incohérente.');
        }

        return [
            'linked_account_id' => $row['linked_account_id'] === null
                ? null : (int) $row['linked_account_id'],
        ];
    }
}

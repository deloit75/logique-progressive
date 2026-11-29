<?php

declare(strict_types=1);

namespace App\Persistence;

use App\Infrastructure\Database\DatabaseConnection;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Ecritures de comptes reservees aux cas d'usage internes.
 * Aucune route publique de creation de comptes n'est exposee.
 * Les mots de passe sont hashes avec l'algorithme Argon2id si disponible.
 */
final class AccountRepository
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

    /** @return list<string> */
    public static function gradeLevels(): array
    {
        return self::GRADES;
    }

    /**
     * @throws InvalidArgumentException pour une saisie invalide
     */
    public function createGuardian(
        string $login,
        string $email,
        string $password,
        bool $independentFamily = true,
    ): int {
        $login = $this->normaliseLogin($login);
        $email = strtolower(trim($email));
        if ($email === '' || strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Adresse électronique invalide.');
        }

        $hash = $this->hashPassword($password);

        $db = $this->database->connect();
        $ownTransaction = !$db->inTransaction();
        if ($ownTransaction) {
            $db->beginTransaction();
        }

        try {
            $stmt = $db->prepare(
                "INSERT INTO lp_account (login, email, password_hash, role)
                 VALUES (:login, :email, :password_hash, 'guardian')"
            );
            $stmt->execute([
                'login' => $login,
                'email' => $email,
                'password_hash' => $hash,
            ]);
            $accountId = (int) $db->lastInsertId();

            // Après la migration 002, les responsables créés par la commande
            // CLI et les tests ont leur propre foyer, sans enfant associé.
            // Une invitation vers un foyer partagé demande independentFamily=false :
            // son rattachement n'a lieu qu'à l'approbation du parrain.
            if ($independentFamily && $this->families->isReady()) {
                $family = $db->prepare(
                    'INSERT INTO lp_family (created_by_account_id) VALUES (:id)'
                );
                $family->execute(['id' => $accountId]);
                $familyId = (int) $db->lastInsertId();

                $member = $db->prepare(
                    'INSERT INTO lp_family_member (family_id, account_id)
                     VALUES (:family, :account)'
                );
                $member->execute(['family' => $familyId, 'account' => $accountId]);
            }

            if ($ownTransaction) {
                $db->commit();
            }

            return $accountId;
        } catch (Throwable $exception) {
            if ($ownTransaction && $db->inTransaction()) {
                $db->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Crée un profil enfant lié à un responsable existant et actif.
     * L'enfant n'a pas encore de compte de connexion propre.
     * Aucun choix arbitraire d'ID de responsable ne doit venir du navigateur.
     */
    public function createLearnerForGuardian(
        int $guardianAccountId,
        string $displayName,
        string $gradeLevel,
    ): int {
        $displayName = trim($displayName);

        if ($guardianAccountId < 1
            || $displayName === ''
            || strlen($displayName) > 80
            || !in_array($gradeLevel, self::GRADES, true)) {
            throw new InvalidArgumentException('Profil élève invalide.');
        }

        $db = $this->database->connect();
        if ($db->inTransaction()) {
            return $this->insertLinkedLearner($db, $guardianAccountId, $displayName, $gradeLevel);
        }

        $db->beginTransaction();

        try {
            $id = $this->insertLinkedLearner($db, $guardianAccountId, $displayName, $gradeLevel);
            $db->commit();

            return $id;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $exception;
        }
    }

    /** @return array<string, mixed>|null */
    public function findActiveByLogin(string $login): ?array
    {
        $login = strtolower(trim($login));
        if ($login === '' || strlen($login) > 190) {
            return null;
        }

        $stmt = $this->database->connect()->prepare(
            'SELECT id, login, email, password_hash, role, enabled
             FROM lp_account WHERE login = :login AND enabled = 1'
        );
        $stmt->execute(['login' => $login]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findActiveLoginAccount(string $identifier): ?array
    {
        $identifier = strtolower(trim($identifier));
        if ($identifier === '' || strlen($identifier) > 190) {
            return null;
        }

        $statement = $this->database->connect()->prepare(
            "SELECT a.id, a.login, a.password_hash, a.role,
                    l.id AS learner_id
             FROM lp_account a
             LEFT JOIN lp_learner l ON l.linked_account_id = a.id
             WHERE (a.login = :login OR a.email = :email)
               AND a.enabled = 1 AND a.role IN ('guardian', 'learner')
             LIMIT 1"
        );
        $statement->execute(['login' => $identifier, 'email' => $identifier]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findActiveLoginAccountById(int $accountId): ?array
    {
        if ($accountId < 1) {
            return null;
        }

        $statement = $this->database->connect()->prepare(
            "SELECT a.id, a.login, a.password_hash, a.role,
                    l.id AS learner_id
             FROM lp_account a
             LEFT JOIN lp_learner l ON l.linked_account_id = a.id
             WHERE a.id = :id AND a.enabled = 1
               AND a.role IN ('guardian', 'learner')"
        );
        $statement->execute(['id' => $accountId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findActiveGuardianByIdentifier(string $identifier): ?array
    {
        $identifier = strtolower(trim($identifier));
        if ($identifier === '' || strlen($identifier) > 190) {
            return null;
        }

        $statement = $this->database->connect()->prepare(
            "SELECT id, login, password_hash
             FROM lp_account
             WHERE (login = :login OR email = :email)
               AND role = 'guardian' AND enabled = 1
             LIMIT 1"
        );
        $statement->execute(['login' => $identifier, 'email' => $identifier]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findActiveGuardianById(int $accountId): ?array
    {
        if ($accountId < 1) {
            return null;
        }

        $statement = $this->database->connect()->prepare(
            "SELECT id, login, password_hash
             FROM lp_account
             WHERE id = :id AND role = 'guardian' AND enabled = 1"
        );
        $statement->execute(['id' => $accountId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * Le droit de voir les enfants doit être fondé sur la relation SQL,
     * pas sur le seul identifiant du profil fourni dans une requête.
     */
    public function guardianCanAccess(int $guardianAccountId, int $learnerId): bool
    {
        if ($guardianAccountId < 1 || $learnerId < 1) {
            return false;
        }

        $stmt = $this->database->connect()->prepare(
            'SELECT COUNT(*) FROM lp_guardian_learner gl
             JOIN lp_account a ON a.id = gl.guardian_account_id
             WHERE gl.guardian_account_id = :guardian
               AND gl.learner_id = :learner
               AND a.role = :role AND a.enabled = 1'
        );
        $stmt->execute([
            'guardian' => $guardianAccountId,
            'learner' => $learnerId,
            'role' => 'guardian',
        ]);

        return (int) $stmt->fetchColumn() === 1;
    }

    public function verifyPassword(array $account, string $plainPassword): bool
    {
        $hash = $account['password_hash'] ?? null;

        return is_string($hash)
            && $hash !== ''
            && password_verify($plainPassword, $hash);
    }

    private function insertLinkedLearner(
        PDO $db,
        int $guardianAccountId,
        string $displayName,
        string $gradeLevel,
    ): int {
        $check = $db->prepare(
            "SELECT id FROM lp_account
             WHERE id = :id AND role = 'guardian' AND enabled = 1 FOR UPDATE"
        );
        $check->execute(['id' => $guardianAccountId]);

        if ($check->fetchColumn() === false) {
            throw new InvalidArgumentException('Compte responsable inexistant ou inactif.');
        }

        // Les anciens comptes continuent de fonctionner avant la migration 002.
        $familyId = $this->families->forGuardian($guardianAccountId);
        if ($this->families->isReady()) {
            if ($familyId === null) {
                throw new InvalidArgumentException('Le responsable n’appartient à aucune famille.');
            }
            // Verrou commun a tous les responsables de la famille.
            $lockFamily = $db->prepare('SELECT id FROM lp_family WHERE id = :id FOR UPDATE');
            $lockFamily->execute(['id' => $familyId]);
            $count = $db->prepare(
                'SELECT COUNT(*) FROM lp_family_learner WHERE family_id = :family_id'
            );
            $count->execute(['family_id' => $familyId]);
        } else {
            $count = $db->prepare(
                'SELECT COUNT(*) FROM lp_guardian_learner WHERE guardian_account_id = :guardian_id'
            );
            $count->execute(['guardian_id' => $guardianAccountId]);
        }
        if ((int) $count->fetchColumn() >= 20) {
            throw new InvalidArgumentException('Le nombre maximal de profils pour cette famille est atteint.');
        }

        $stmt = $db->prepare(
            'INSERT INTO lp_learner (display_name, grade_level)
             VALUES (:name, :grade)'
        );
        $stmt->execute(['name' => $displayName, 'grade' => $gradeLevel]);
        $learnerId = (int) $db->lastInsertId();

        $link = $db->prepare(
            'INSERT INTO lp_guardian_learner (guardian_account_id, learner_id)
             VALUES (:guardian, :learner)'
        );
        $link->execute(['guardian' => $guardianAccountId, 'learner' => $learnerId]);

        if ($familyId !== null) {
            $familyLink = $db->prepare(
                'INSERT INTO lp_family_learner (family_id, learner_id) VALUES (:family, :learner)'
            );
            $familyLink->execute(['family' => $familyId, 'learner' => $learnerId]);
        }

        return $learnerId;
    }

    private function normaliseLogin(string $login): string
    {
        $login = strtolower(trim($login));
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,39}$/D', $login)) {
            throw new InvalidArgumentException('Identifiant invalide.');
        }

        return $login;
    }

    private function hashPassword(string $plainPassword): string
    {
        // Au moins 12 caracteres ; aucun secret dans les arguments CLI.
        if (strlen($plainPassword) < 12 || strlen($plainPassword) > 1024) {
            throw new InvalidArgumentException('Le mot de passe doit contenir au moins 12 caractères.');
        }

        if (!defined('PASSWORD_ARGON2ID')) {
            throw new RuntimeException('Hachage Argon2id indisponible sur ce serveur PHP.');
        }

        $hash = password_hash($plainPassword, PASSWORD_ARGON2ID);
        if (!is_string($hash)) {
            throw new RuntimeException('Impossible de protéger le mot de passe.');
        }

        return $hash;
    }
}

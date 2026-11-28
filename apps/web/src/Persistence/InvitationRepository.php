<?php

declare(strict_types=1);

namespace App\Persistence;

use App\Infrastructure\Database\DatabaseConnection;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Parrainage a usage unique : seules des sessions parents peuvent creer et
 * approuver des invitations ; aucune inscription libre n'est ouverte.
 *
 * Le token aleatoire n'est JAMAIS stocke en clair : SHA-256 seulement.
 * Rejoindre une famille existante demande une approbation supplementaire.
 */
final class InvitationRepository
{
    private const MODES = ['shared', 'separate'];
    private const TOKEN_PATTERN = '/^[A-Za-z0-9_-]{43}$/D';

    public function __construct(
        private readonly DatabaseConnection $database,
        private readonly FamilyRepository $families,
        private readonly AccountRepository $accounts,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function create(int $inviterId, string $email, string $mode): string
    {
        $email = strtolower(trim($email));
        if (!$this->families->isReady()) {
            throw new RuntimeException('Les invitations ne sont pas encore disponibles.');
        }
        if (!in_array($mode, self::MODES, true)
            || $email === '' || strlen($email) > 190
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Adresse électronique ou type d’invitation invalide.');
        }

        $familyId = $this->families->forGuardian($inviterId);
        if ($familyId === null) {
            throw new InvalidArgumentException('Seul un responsable membre d’une famille peut inviter.');
        }

        $db = $this->database->connect();
        $db->beginTransaction();

        try {
            // Le verrou du responsable limite correctement les invitations simultanees.
            $lock = $db->prepare(
                "SELECT id FROM lp_account
                 WHERE id = :id AND enabled = 1 AND role = 'guardian' FOR UPDATE"
            );
            $lock->execute(['id' => $inviterId]);
            if ($lock->fetchColumn() === false) {
                throw new InvalidArgumentException('Compte responsable inactif.');
            }

            $limit = $db->prepare(
                'SELECT COUNT(*) FROM lp_guardian_invitation
                 WHERE inviter_account_id = :id
                   AND created_at >= DATE_SUB(UTC_TIMESTAMP(6), INTERVAL 1 DAY)'
            );
            $limit->execute(['id' => $inviterId]);
            if ((int) $limit->fetchColumn() >= 10) {
                throw new InvalidArgumentException('Limite d’invitations atteinte pour aujourd’hui.');
            }

            $duplicate = $db->prepare(
                "SELECT COUNT(*) FROM lp_guardian_invitation
                 WHERE invitee_email = :email AND status IN ('pending', 'registered')
                   AND expires_at > UTC_TIMESTAMP(6)"
            );
            $duplicate->execute(['email' => $email]);
            if ((int) $duplicate->fetchColumn() > 0) {
                throw new InvalidArgumentException('Cette adresse possède déjà une invitation en attente.');
            }

            $account = $db->prepare('SELECT COUNT(*) FROM lp_account WHERE email = :email');
            $account->execute(['email' => $email]);
            if ((int) $account->fetchColumn() > 0) {
                throw new InvalidArgumentException(
                    'Cette adresse possède déjà un compte ; le rattachement de comptes existants est à venir.'
                );
            }

            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $stmt = $db->prepare(
                "INSERT INTO lp_guardian_invitation
                    (inviter_account_id, inviter_family_id, invitee_email,
                     join_mode, token_hash, status, expires_at)
                 VALUES (:inviter, :family, :email, :mode, :hash,
                         'pending', DATE_ADD(UTC_TIMESTAMP(6), INTERVAL 7 DAY))"
            );
            $stmt->execute([
                'inviter' => $inviterId,
                'family' => $familyId,
                'email' => $email,
                'mode' => $mode,
                'hash' => hash('sha256', $token),
            ]);
            $db->commit();

            return $token;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $exception;
        }
    }

    /** @return array<string,mixed>|null */
    public function pendingByToken(string $token): ?array
    {
        if (!preg_match(self::TOKEN_PATTERN, $token) || !$this->families->isReady()) {
            return null;
        }

        $query = $this->database->connect()->prepare(
            "SELECT join_mode, expires_at
             FROM lp_guardian_invitation
             WHERE token_hash = :hash AND status = 'pending'
               AND expires_at > UTC_TIMESTAMP(6)"
        );
        $query->execute(['hash' => hash('sha256', $token)]);
        $result = $query->fetch(PDO::FETCH_ASSOC);

        return is_array($result) ? $result : null;
    }

    /**
     * Nouveau responsable distinct : foyer separe actif immédiatement,
     * foyer partage bloque jusqu'a approbation du parrain.
     *
     * @return array{needs_approval:bool}
     */
    public function register(string $token, string $login, string $password): array
    {
        if (!preg_match(self::TOKEN_PATTERN, $token) || !$this->families->isReady()) {
            throw new InvalidArgumentException('Invitation invalide ou expirée.');
        }

        $db = $this->database->connect();
        $db->beginTransaction();

        try {
            $stmt = $db->prepare(
                "SELECT id, inviter_account_id, inviter_family_id,
                        invitee_email, join_mode
                 FROM lp_guardian_invitation
                 WHERE token_hash = :hash AND status = 'pending'
                   AND expires_at > UTC_TIMESTAMP(6) FOR UPDATE"
            );
            $stmt->execute(['hash' => hash('sha256', $token)]);
            $invitation = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($invitation)) {
                throw new InvalidArgumentException('Invitation invalide, utilisée ou expirée.');
            }

            $sponsor = $db->prepare(
                "SELECT 1
                 FROM lp_family_member fm
                 JOIN lp_account a ON a.id = fm.account_id
                 WHERE fm.account_id = :inviter AND fm.family_id = :family
                   AND a.role = 'guardian' AND a.enabled = 1"
            );
            $sponsor->execute([
                'inviter' => $invitation['inviter_account_id'],
                'family' => $invitation['inviter_family_id'],
            ]);
            if ($sponsor->fetchColumn() === false) {
                throw new InvalidArgumentException('Le parrain n’est plus habilité.');
            }

            // L'adresse est celle de l'invitation ; le destinataire ne peut pas
            // changer de cible pour creer un compte avec une autre adresse.
            $candidateId = $this->accounts->createGuardian(
                $login, (string) $invitation['invitee_email'], $password, false,
            );

            $shared = $invitation['join_mode'] === 'shared';
            if ($shared) {
                $disable = $db->prepare('UPDATE lp_account SET enabled = 0 WHERE id = :id');
                $disable->execute(['id' => $candidateId]);
            } else {
                $family = $db->prepare(
                    'INSERT INTO lp_family (created_by_account_id) VALUES (:id)'
                );
                $family->execute(['id' => $candidateId]);
                $familyId = (int) $db->lastInsertId();

                $member = $db->prepare(
                    'INSERT INTO lp_family_member (family_id, account_id) VALUES (:family, :account)'
                );
                $member->execute(['family' => $familyId, 'account' => $candidateId]);
            }

            $complete = $db->prepare(
                'UPDATE lp_guardian_invitation
                 SET status = :status, candidate_account_id = :candidate,
                     registered_at = UTC_TIMESTAMP(6),
                     approved_at = :approved
                 WHERE id = :id'
            );
            $complete->execute([
                'status' => $shared ? 'registered' : 'approved',
                'candidate' => $candidateId,
                'approved' => $shared ? null : gmdate('Y-m-d H:i:s'),
                'id' => $invitation['id'],
            ]);
            $db->commit();

            return ['needs_approval' => $shared];
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $exception;
        }
    }

    /** @return list<array<string,mixed>> */
    public function forInviter(int $inviterId): array
    {
        if ($this->families->forGuardian($inviterId) === null) {
            return [];
        }

        $statement = $this->database->connect()->prepare(
            'SELECT i.id, i.invitee_email, i.join_mode, i.status,
                    i.created_at, i.expires_at, a.login AS candidate_login
             FROM lp_guardian_invitation i
             LEFT JOIN lp_account a ON a.id = i.candidate_account_id
             WHERE i.inviter_account_id = :id
             ORDER BY i.created_at DESC, i.id DESC LIMIT 50'
        );
        $statement->execute(['id' => $inviterId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function approve(int $inviterId, int $invitationId): bool
    {
        if ($inviterId < 1 || $invitationId < 1 || !$this->families->isReady()) {
            return false;
        }

        $db = $this->database->connect();
        $db->beginTransaction();

        try {
            $query = $db->prepare(
                "SELECT i.inviter_family_id, i.candidate_account_id
                 FROM lp_guardian_invitation i
                 WHERE i.id = :id AND i.inviter_account_id = :inviter
                   AND i.join_mode = 'shared' AND i.status = 'registered'
                 FOR UPDATE"
            );
            $query->execute(['id' => $invitationId, 'inviter' => $inviterId]);
            $invite = $query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($invite) || $invite['candidate_account_id'] === null) {
                $db->rollBack();

                return false;
            }

            $familyId = $this->families->forGuardian($inviterId);
            if ($familyId !== (int) $invite['inviter_family_id']) {
                $db->rollBack();

                return false;
            }

            $candidateId = (int) $invite['candidate_account_id'];
            $member = $db->prepare(
                'INSERT INTO lp_family_member (family_id, account_id)
                 VALUES (:family, :account)'
            );
            $member->execute(['family' => $familyId, 'account' => $candidateId]);

            $activate = $db->prepare('UPDATE lp_account SET enabled = 1 WHERE id = :id');
            $activate->execute(['id' => $candidateId]);

            $complete = $db->prepare(
                "UPDATE lp_guardian_invitation
                 SET status = 'approved', approved_at = UTC_TIMESTAMP(6)
                 WHERE id = :id"
            );
            $complete->execute(['id' => $invitationId]);
            $db->commit();

            return true;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $exception;
        }
    }
}

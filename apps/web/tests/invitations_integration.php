<?php

declare(strict_types=1);

/**
 * INTEGRATION CI UNIQUEMENT.
 * Refuse de s'executer sur une base autre que "ci_logique_progressive".
 * La migration SQL et les comptes de test sont volontairement permanents
 * dans cette base jetable, detruite avec le conteneur du job GitHub.
 */
require dirname(__DIR__) . '/vendor/autoload.php';

use App\Infrastructure\Database\DatabaseConnection;
use App\Persistence\AccountRepository;
use App\Persistence\FamilyRepository;
use App\Persistence\InvitationRepository;
use App\Persistence\LearnerRepository;

if (($_SERVER['LOGIQUE_CI_SCHEMA_TEST'] ?? getenv('LOGIQUE_CI_SCHEMA_TEST')) !== 'YES_TEST_DATABASE_ONLY'
    || ($_SERVER['LOGIQUE_DB_NAME'] ?? getenv('LOGIQUE_DB_NAME')) !== 'ci_logique_progressive') {
    throw new RuntimeException('Test de migration exclusivement réservé à la base CI jetable.');
}

function verify(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException('Echec test d’invitation : ' . $reason);
    }
}

$dbService = new DatabaseConnection();
$db = $dbService->connect();
$familiesBefore = new FamilyRepository($dbService);
$accountsBefore = new AccountRepository($dbService, $familiesBefore);
$learnersBefore = new LearnerRepository($dbService, $familiesBefore);

verify(!$familiesBefore->isReady(), 'la version 002 doit être absente initialement');
$secret = bin2hex(random_bytes(22));
$parentA = $accountsBefore->createGuardian('test-parent-a', 'a@example.invalid', $secret);
$parentB = $accountsBefore->createGuardian('test-parent-b', 'b@example.invalid', $secret);
$child = $accountsBefore->createLearnerForGuardian($parentA, 'Ancien profil', 'CM2');

verify(count($learnersBefore->forGuardian($parentA)) === 1,
    'l’ancien modèle doit voir son enfant avant migration');
verify(count($learnersBefore->forGuardian($parentB)) === 0,
    'l’ancien modèle doit isoler les comptes');

$sql = file_get_contents(dirname(__DIR__) . '/database/migrations/002_families_invitations.sql');
verify(is_string($sql) && $sql !== '', 'migration SQL absente');
$statements = preg_split('/;\s*(?:\r?\n|$)/', $sql);
verify(is_array($statements), 'migration illisible');
foreach ($statements as $statement) {
    if (trim($statement) !== '') {
        $db->exec($statement);
    }
}

$families = new FamilyRepository($dbService);
$accounts = new AccountRepository($dbService, $families);
$learners = new LearnerRepository($dbService, $families);
$invitations = new InvitationRepository($dbService, $families, $accounts);

verify($families->isReady(), 'migration 002 non reconnue');
$firstFamily = $families->forGuardian($parentA);
$otherFamily = $families->forGuardian($parentB);
verify($firstFamily !== null && $otherFamily !== null && $firstFamily !== $otherFamily,
    'les deux parents initiaux doivent avoir des familles distinctes');
verify(count($learners->forGuardian($parentA)) === 1 && count($learners->forGuardian($parentB)) === 0,
    'la migration doit conserver l’ancienne filiation sans partager les familles');

$sharedToken = $invitations->create($parentA, 'shared@example.invalid', 'shared');
verify(strlen($sharedToken) === 43
    && $invitations->pendingByToken($sharedToken) !== null,
    'lien d’invitation absent ou non aléatoire');
$stored = $db->prepare('SELECT token_hash FROM lp_guardian_invitation WHERE invitee_email = :email');
$stored->execute(['email' => 'shared@example.invalid']);
$hash = $stored->fetchColumn();
verify(is_string($hash) && $hash === hash('sha256', $sharedToken) && $hash !== $sharedToken,
    'le lien brut ne doit jamais être stocké');

$registered = $invitations->register($sharedToken, 'shared-parent', $secret);
verify($registered['needs_approval'], 'l’accès partagé doit demander une approbation');
verify($invitations->pendingByToken($sharedToken) === null,
    'le lien doit devenir inutilisable après inscription');

$pending = $db->prepare('SELECT id, enabled FROM lp_account WHERE email = :email');
$pending->execute(['email' => 'shared@example.invalid']);
$accountShared = $pending->fetch(PDO::FETCH_ASSOC);
verify(is_array($accountShared) && (int) $accountShared['enabled'] === 0,
    'le compte partagé doit être inactif avant validation');
$sharedId = (int) $accountShared['id'];

$inviteRow = $invitations->forInviter($parentA);
verify(count($inviteRow) === 1 && $inviteRow[0]['status'] === 'registered',
    'invitation inscrite et en attente absente');
$invitationId = (int) $inviteRow[0]['id'];
verify(!$invitations->approve($parentB, $invitationId),
    'un parent d’une autre famille ne peut pas approuver');
verify(count($learners->forGuardian($sharedId)) === 0,
    'le compte bloqué ne doit pas voir les enfants');

verify($invitations->approve($parentA, $invitationId),
    'le parrain doit pouvoir approuver');
verify(!$invitations->approve($parentA, $invitationId),
    'une invitation déjà approuvée ne peut pas être réapprouvée');
verify($families->forGuardian($sharedId) === $firstFamily,
    'le nouveau responsable doit rejoindre le foyer existant');
verify(count($learners->forGuardian($sharedId)) === 1,
    'le nouveau responsable doit voir les enfants de sa famille');
verify($learners->findForGuardian($sharedId, $child) !== null,
    'consultation du profil après approbation manquante');
verify($learners->findForGuardian($parentB, $child) === null,
    'fuite de données entre deux familles distinctes');
verify($learners->updateForGuardian($sharedId, $child, 'Profil partagé', '6e'),
    'modification par le second parent de la même famille impossible');
verify($learners->findForGuardian($parentA, $child)['display_name'] === 'Profil partagé',
    'la modification commune doit être visible par le premier parent');

$separateToken = $invitations->create($parentA, 'separate@example.invalid', 'separate');
$separate = $invitations->register($separateToken, 'separate-parent', $secret);
verify(!$separate['needs_approval'], 'la famille séparée doit être active immédiatement');
$accountSeparate = $accounts->findActiveGuardianByIdentifier('separate-parent');
verify(is_array($accountSeparate), 'le compte d’un foyer séparé doit être actif');
$separateId = (int) $accountSeparate['id'];
$separateFamily = $families->forGuardian($separateId);
verify($separateFamily !== null && $separateFamily !== $firstFamily
    && $separateFamily !== $otherFamily, 'le nouveau foyer doit être indépendant');
verify(count($learners->forGuardian($separateId)) === 0, 'le nouveau foyer doit commencer vide');

$otherChild = $accounts->createLearnerForGuardian($separateId, 'Enfant autre famille', '6e');
verify($learners->findForGuardian($parentA, $otherChild) === null
    && $learners->findForGuardian($sharedId, $otherChild) === null
    && $learners->findForGuardian($separateId, $otherChild) !== null,
    'isolation des nouveaux profils par foyer incorrecte');

echo "OK : migration existants, parrainage unique, approbation et isolation des familles.\n";

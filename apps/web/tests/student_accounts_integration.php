<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Infrastructure\Database\DatabaseConnection;
use App\Persistence\AccountRepository;
use App\Persistence\FamilyRepository;
use App\Persistence\LearnerRepository;
use App\Persistence\StudentAccountRepository;
use App\Security\ActiveLearnerContext;
use App\Security\GuardianUser;
use App\Security\GuardianUserProvider;
use App\Security\StudentUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

if ((getenv('LOGIQUE_CI_SCHEMA_TEST') ?: '') !== 'YES_TEST_DATABASE_ONLY'
    || (getenv('LOGIQUE_DB_NAME') ?: '') !== 'ci_logique_progressive') {
    throw new RuntimeException('Tests des comptes élèves réservés à MariaDB jetable CI.');
}

function assertStudent(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException('Sécurité des comptes élèves : '.$message);
    }
}

$dbService = new DatabaseConnection();
$db = $dbService->connect();
$families = new FamilyRepository($dbService);
$accounts = new AccountRepository($dbService, $families);
$learners = new LearnerRepository($dbService, $families);
$credentials = new StudentAccountRepository($dbService);
$provider = new GuardianUserProvider($accounts);
$active = new ActiveLearnerContext($learners);

$parentA = $accounts->findActiveGuardianByIdentifier('test-parent-a');
$parentB = $accounts->findActiveGuardianByIdentifier('test-parent-b');
assertStudent(is_array($parentA) && is_array($parentB), 'parents fictifs non disponibles');
$idA = (int) $parentA['id'];
$idB = (int) $parentB['id'];
$childrenA = $learners->forGuardian($idA);
assertStudent(count($childrenA) === 1, 'enfant fictif du premier parent non trouvé');
$learnerId = (int) $childrenA[0]['id'];
$password = 'Ci-only-passphrase-2026!';
$newPassword = 'Ci-only-replacement-2026!';

$db->beginTransaction();
try {
    assertStudent($credentials->status($idA, $learnerId) === null,
        'un enfant n’a pas de compte autonome par défaut');

    $refused = false;
    try {
        $credentials->createOrReset($idB, $learnerId, 'ci-other', $password);
    } catch (InvalidArgumentException) {
        $refused = true;
    }
    assertStudent($refused, 'un parent étranger ne peut pas créer le compte');

    assertStudent($credentials->createOrReset(
        $idA, $learnerId, 'ci-eleve-a', $password,
    ), 'création du compte autonome impossible');
    $status = $credentials->status($idA, $learnerId);
    assertStudent($status !== null && $status['login'] === 'ci-eleve-a'
        && $status['enabled'], 'statut de compte enfant incorrect');
    assertStudent($credentials->status($idB, $learnerId) === null,
        'le parent étranger découvre le login de l’enfant');

    $account = $accounts->findActiveLoginAccount('ci-eleve-a');
    assertStudent(is_array($account)
        && $account['role'] === 'learner'
        && (int) $account['learner_id'] === $learnerId
        && password_verify($password, (string) $account['password_hash']),
        'authentification de l’enfant incorrecte');

    $student = $provider->loadUserByIdentifier('ci-eleve-a');
    assertStudent($student instanceof StudentUser
        && $student->getLearnerId() === $learnerId
        && in_array('ROLE_ELEVE', $student->getRoles(), true)
        && !in_array('ROLE_PARENT', $student->getRoles(), true),
        'rôles ou rattachement du compte élève incorrects');

    $request = Request::create('/exercices', 'GET');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $request->getSession()->start();
    $request->getSession()->set(ActiveLearnerContext::SESSION_KEY, 99999999);
    $selected = $active->resolve($request, $student);
    assertStudent(is_array($selected) && (int) $selected['id'] === $learnerId,
        'un enfant doit ignorer tout identifiant de profil en session');

    assertStudent($provider->refreshUser($student) instanceof StudentUser,
        'session enfant non rafraîchie');
    assertStudent($provider->loadUserByIdentifier('test-parent-a') instanceof GuardianUser,
        'connexion parent toujours disponible');

    assertStudent($credentials->setEnabled($idB, $learnerId, false) === false,
        'un parent étranger ne peut pas suspendre l’enfant');
    assertStudent($credentials->setEnabled($idA, $learnerId, false),
        'suspension du compte impossible');

    assertStudent($accounts->findActiveLoginAccount('ci-eleve-a') === null,
        'compte désactivé encore accepté au login');
    $revoked = false;
    try {
        $provider->refreshUser($student);
    } catch (UserNotFoundException) {
        $revoked = true;
    }
    assertStudent($revoked, 'compte suspendu toujours authentifié');

    assertStudent(!$credentials->createOrReset($idA, $learnerId, '', $newPassword),
        'la modification du mot de passe ne doit pas créer un second compte');

    $account = $accounts->findActiveLoginAccount('ci-eleve-a');
    assertStudent(is_array($account)
        && password_verify($newPassword, (string) $account['password_hash'])
        && !password_verify($password, (string) $account['password_hash']),
        'réinitialisation du mot de passe incorrecte');

    assertStudent($credentials->setEnabled($idA, $learnerId, false)
        && $credentials->setEnabled($idA, $learnerId, true),
        'réactivation du compte impossible');

    $db->rollBack();
} catch (Throwable $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $exception;
}

assertStudent($accounts->findActiveLoginAccount('ci-eleve-a') === null,
    'compte fictif non annulé');

echo "OK : compte élève, mot de passe, interdiction parent, isolation, suspension, session et ROLLBACK.\n";

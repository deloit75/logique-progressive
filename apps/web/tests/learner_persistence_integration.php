<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Achievement\BadgeProgram;
use App\Achievement\BadgeRepository;
use App\Achievement\SchoolBadgeProgram;
use App\Achievement\SchoolBadgeRepository;
use App\Exercise\ExerciseGradeResolver;
use App\Exercise\ExerciseLibrary;
use App\Exercise\ExerciseScaffolder;
use App\Exercise\ExerciseScorer;
use App\Exercise\ExerciseToken;
use App\Exercise\ProgressTracker;
use App\Infrastructure\Database\DatabaseConnection;
use App\Persistence\AccountRepository;
use App\Persistence\AttemptRepository;
use App\Persistence\ScreenTimeRepository;
use App\Persistence\FamilyRepository;
use App\Persistence\LearnerRepository;
use App\Security\ActiveLearnerContext;
use App\Security\GuardianUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

if (($_SERVER['LOGIQUE_CI_SCHEMA_TEST'] ?? getenv('LOGIQUE_CI_SCHEMA_TEST')) !== 'YES_TEST_DATABASE_ONLY'
    || ($_SERVER['LOGIQUE_DB_NAME'] ?? getenv('LOGIQUE_DB_NAME')) !== 'ci_logique_progressive') {
    throw new RuntimeException('Test de progression réservé à la base CI jetable.');
}

function ensure(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException('Échec intégration élève : '.$reason);
    }
}

$database = new DatabaseConnection();
$db = $database->connect();
$family = new FamilyRepository($database);
$accounts = new AccountRepository($database, $family);
$learners = new LearnerRepository($database, $family);
$active = new ActiveLearnerContext($learners);

$parentA = $accounts->findActiveGuardianByIdentifier('test-parent-a');
$parentB = $accounts->findActiveGuardianByIdentifier('test-parent-b');
$shared = $accounts->findActiveGuardianByIdentifier('shared-parent');
ensure(is_array($parentA) && is_array($parentB) && is_array($shared),
    'responsables fictifs de l’étape parrainage absents');

$parentId = (int) $parentA['id'];
$outsiderId = (int) $parentB['id'];
$sharedId = (int) $shared['id'];
$children = $learners->forGuardian($parentId);
ensure(count($children) === 1, 'profil préexistant introuvable');
$learnerId = (int) $children[0]['id'];

$request = Request::create('/exercices', 'GET');
$request->setSession(new Session(new MockArraySessionStorage()));
$request->getSession()->start();

$guardian = new GuardianUser($parentId, 'test-parent-a', 'fakehash');
$outsider = new GuardianUser($outsiderId, 'test-parent-b', 'fakehash');
$sharedGuardian = new GuardianUser($sharedId, 'shared-parent', 'fakehash');

ensure(!$active->select($request, $outsider, $learnerId),
    'un responsable extérieur pourrait sélectionner un enfant');
ensure($active->resolve($request, $guardian) === null,
    'aucun enfant ne doit être sélectionné au départ');
ensure($active->select($request, $guardian, $learnerId),
    'le responsable légitime ne peut pas sélectionner son enfant');
ensure((int) $active->resolve($request, $guardian)['id'] === $learnerId,
    'le contexte de session doit identifier le bon enfant');
ensure((int) $active->resolve($request, $sharedGuardian)['id'] === $learnerId,
    'le second responsable de la famille doit retrouver le profil commun');
ensure($active->resolve($request, $outsider) === null,
    'un autre compte doit invalider la sélection dans la session');
ensure($active->resolve($request, $guardian) === null,
    'l’ancienne sélection doit être effacée après un changement de famille');

$library = new ExerciseLibrary();
$grades = new ExerciseGradeResolver($library);
ensure($grades->forChallenge('suite-numerique', '6e') === 'CM2',
    'un exercice CM2 ne peut pas attribuer un badge 6e');
ensure($grades->forChallenge('billets-musee', '6e') === '6e',
    'un exercice mixte doit attribuer la difficulté choisie');
ensure($grades->forChallenge('billets-musee', '5e') === '6e',
    'un exercice 6e ne peut pas attribuer un badge 5e');

$tracker = new ProgressTracker();
$tokenService = new ExerciseToken('ci-students-test-secret');
$scorer = new ExerciseScorer();
$scaffolder = new ExerciseScaffolder();
$attempts = new AttemptRepository($database, $library, $tokenService, $scorer, $scaffolder, $tracker,
    new ScreenTimeRepository($database, $learners));
$specialties = new BadgeRepository($database, new BadgeProgram($library, $tracker));
$schoolBadges = new SchoolBadgeRepository($database, new SchoolBadgeProgram($library, $tracker));

$before = $attempts->stateForLearner($learnerId);
$beforeCount = (int) $before['count'];

$db->beginTransaction();
try {
    for ($i = 0; $i < 3; ++$i) {
        $params = $library->generateParameters('suite-numerique', 1);
        $params['learner'] = $learnerId;
        $params['grade'] = $grades->forChallenge('suite-numerique', '6e');
        $meta = $library->find('suite-numerique');
        $token = $tokenService->issue('suite-numerique', (int) $meta['version'], $params);

        $verified = $tokenService->verify($token, 'suite-numerique', (int) $meta['version']);
        ensure($verified !== null && $verified['learner'] === $learnerId
            && $verified['grade'] === 'CM2', 'jeton élève/niveau mal signé');

        $exercise = $library->build('suite-numerique', $params);
        $steps = $scaffolder->select($exercise['steps'], 1);
        $answers = array_column($steps, 'expected', 'id');
        $first = $attempts->record($learnerId, 'suite-numerique', $token, $answers);
        ensure($first['recorded'] && $first['stars'] === 5, 'tentative non sauvegardée');

        if ($i === 0) {
            $duplicate = $attempts->record($learnerId, 'suite-numerique', $token, []);
            ensure(!$duplicate['recorded'] && $duplicate['stars'] === 5,
                'anti-rejeu persistant invalide');
        }
    }

    $after = $attempts->stateForLearner($learnerId);
    ensure($after['count'] === $beforeCount + 3,
        'les tentatives n’ont pas été comptabilisées pour ce seul élève');
    ensure($tracker->tier($after, 'suite-numerique') === 2,
        'la progression persistante doit passer au deuxième palier');

    $badgeCM2 = $schoolBadges->forLearner($learnerId, 'CM2');
    $badge6e = $schoolBadges->forLearner($learnerId, '6e');
    $find = static function (array $catalog, string $code): array {
        foreach ($catalog['specialties'] as $specialty) {
            if ($specialty['code'] === $code) {
                return $specialty;
            }
        }
        throw new RuntimeException('Spécialité absente : '.$code);
    };
    ensure($find($badgeCM2, 'raisonnement')['highest'] === 1,
        'le badge CM2 Éclaireur doit être obtenu avec trois réussites');
    ensure($find($badge6e, 'raisonnement')['highest'] === 0,
        'un badge CM2 ne doit jamais devenir un badge 6e');
    $collections = $schoolBadges->collectionsForLearner($learnerId, '6e');
    ensure(count($collections) >= 2 && $collections[0]['grade'] === 'CM2'
        && $find($collections[0], 'raisonnement')['highest'] === 1,
        'le badge CM2 doit rester visible pour un enfant en 6e');
    $global = $specialties->forLearner($learnerId);
    ensure(count($global) === 4, 'les badges généraux doivent être accessibles');

    // Vérifier qu'un modèle ajouté en 6e écrit et fait progresser la même
    // compétence sans réécrire les anciennes tentatives CM2.
    $newSlug = '6e-equation';
    $newParams = $library->generateParameters($newSlug, 1);
    $newParams['learner'] = $learnerId;
    $newParams['grade'] = $grades->forChallenge($newSlug, '6e');
    ensure($newParams['grade'] === '6e', 'niveau du défi ajouté incorrect');
    $newMeta = $library->find($newSlug);
    $newToken = $tokenService->issue($newSlug, (int) $newMeta['version'], $newParams);
    $newExercise = $library->build($newSlug, $newParams);
    $newAnswers = array_column($newExercise['steps'], 'expected', 'id');
    $newResult = $attempts->record($learnerId, $newSlug, $newToken, $newAnswers);
    ensure($newResult['recorded'] && $newResult['stars'] === 5,
        'nouveau modèle de 6e non enregistré');
    ensure($attempts->stateForLearner($learnerId)['count'] === $beforeCount + 4
        && $tracker->groupFor($newSlug) === 'calcul',
        'nouveau défi absent de l’historique ou de la compétence');
    ensure($find($schoolBadges->forLearner($learnerId, '6e'), 'calcul')['successes'] === 1,
        'réussite du nouveau défi absente des badges de 6e');

    $db->rollBack();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}

ensure($attempts->stateForLearner($learnerId)['count'] === $beforeCount,
    'la transaction ne doit laisser aucune tentative fictive');

echo "OK : profils autorisés, jetons signés, nouveautés 6e, paliers et badges CM2/6e.\n";

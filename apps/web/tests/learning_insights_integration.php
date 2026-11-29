<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use App\Exercise\DailyPathPlanner;
use App\Exercise\ExerciseLibrary;
use App\Exercise\ExerciseScaffolder;
use App\Exercise\ExerciseScorer;
use App\Exercise\ExerciseToken;
use App\Exercise\ExerciseGradeResolver;
use App\Exercise\GradeChallengeCatalog;
use App\Exercise\ProgressTracker;
use App\Infrastructure\Database\DatabaseConnection;
use App\Persistence\AccountRepository;
use App\Persistence\AttemptRepository;
use App\Persistence\ScreenTimeRepository;
use App\Persistence\FamilyRepository;
use App\Persistence\LearnerRepository;
use App\Persistence\LearningInsightsRepository;
use App\Security\ActiveLearnerContext;
use App\Security\GuardianUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

if (getenv('LOGIQUE_CI_SCHEMA_TEST') !== 'YES_TEST_DATABASE_ONLY'
    || getenv('LOGIQUE_DB_NAME') !== 'ci_logique_progressive') {
    throw new RuntimeException('Intégration du parcours réservée à MariaDB jetable CI.');
}

function verifyInsights(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException('Intégration parcours : '.$reason);
    }
}

$database = new DatabaseConnection();
$db = $database->connect();
$family = new FamilyRepository($database);
$accounts = new AccountRepository($database, $family);
$learners = new LearnerRepository($database, $family);
$parent = $accounts->findActiveGuardianByIdentifier('test-parent-a');
$other = $accounts->findActiveGuardianByIdentifier('test-parent-b');
verifyInsights(is_array($parent) && is_array($other), 'comptes de test parents absents');
$parentId = (int) $parent['id'];
$outsiderId = (int) $other['id'];
$children = $learners->forGuardian($parentId);
verifyInsights(count($children) === 1, 'profil élève de test manquant');
$learnerId = (int) $children[0]['id'];
$grade = (string) $children[0]['grade_level'];

$session = new Session(new MockArraySessionStorage());
$session->start();
$request = Request::create('/parcours', 'GET');
$request->setSession($session);
$active = new ActiveLearnerContext($learners);
$studentContext = new GuardianUser($parentId, 'test-parent-a', 'fakehash');
$otherContext = new GuardianUser($outsiderId, 'test-parent-b', 'fakehash');
verifyInsights($active->select($request, $studentContext, $learnerId),
    'le responsable ne peut pas sélectionner son enfant');
verifyInsights($active->resolve($request, $otherContext) === null,
    'l’autre famille pourrait accéder au parcours de cet enfant');
verifyInsights($learners->findForGuardian($outsiderId, $learnerId) === null,
    'l’autorisation familiale est cassée');

$library = new ExerciseLibrary();
$tracker = new ProgressTracker();
$tokens = new ExerciseToken('ci-only-daily-secret');
$scaffolder = new ExerciseScaffolder();
$scorer = new ExerciseScorer();
$attempts = new AttemptRepository($database, $library, $tokens, $scorer, $scaffolder, $tracker,
    new ScreenTimeRepository($database, $learners));
$insights = new LearningInsightsRepository($database, $library, $tracker);
$planner = new DailyPathPlanner($library, $tracker);
$resolver = new ExerciseGradeResolver($library);

$before = $insights->forLearner($learnerId);
$beforeTotal = $before['total'];
$now = new DateTimeImmutable('now', new DateTimeZone('Europe/Paris'));
$today = $now->format('Y-m-d');
$planned = $planner->create($grade, $before, $today, $learnerId);
verifyInsights($planned['total'] === 4, 'parcours de quatre domaines manquant');
$target = $planned['next'];
verifyInsights(is_array($target), 'aucune mission proposée');

$db->beginTransaction();
try {
    $slug = $target['slug'];
    $metadata = $library->find($slug);
    $params = $library->generateParameters($slug, (int) $target['tier']);
    $params['learner'] = $learnerId;
    $params['grade'] = $resolver->forChallenge($slug, $grade);
    $signed = $tokens->issue($slug, (int) $metadata['version'], $params);
    $exercise = $library->build($slug, $params);
    $steps = $scaffolder->select($exercise['steps'], (int) $target['tier']);
    $answers = array_column($steps, 'expected', 'id');
    $record = $attempts->record($learnerId, $slug, $signed, $answers);
    verifyInsights($record['recorded'] && $record['stars'] === 5,
        'résultat non enregistré');

    $snapshot = $insights->forLearner($learnerId, $now);
    verifyInsights($snapshot['total'] === $beforeTotal + 1,
        'tentative absente du rapport');
    $models = $snapshot['models'][$slug][$grade] ?? null;
    verifyInsights(is_array($models) && $models['attempts'] >= 1
        && $models['today'] >= 1 && $models['last7'] >= 1
        && $models['latest_stars'] === 5,
        'statistiques par modèle absentes');
    verifyInsights($snapshot['last7'] >= $before['last7'] + 1
        && $snapshot['last30'] >= $before['last30'] + 1,
        'bilan sur 7 et 30 jours absent');
    $updated = $planner->create($grade, $snapshot, $today, $learnerId);
    verifyInsights($updated['done'] >= $planned['done'] + 1,
        'mission enregistrée non reconnue');
    $group = $target['group'];
    $selected = array_values(array_filter($updated['slots'],
        static fn (array $item): bool => $item['group'] === $group));
    verifyInsights(count($selected) === 1 && $selected[0]['done']
        && $selected[0]['slug'] === $slug,
        'le modèle travaillé doit être reconnu comme terminé');
    $duplicate = $attempts->record($learnerId, $slug, $signed, []);
    verifyInsights(!$duplicate['recorded'], 'anti-doublon perdu');
    verifyInsights($insights->forLearner($learnerId, $now)['total'] === $beforeTotal + 1,
        'un rejeu a modifié les statistiques');

    $db->rollBack();
} catch (Throwable $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $exception;
}

verifyInsights($insights->forLearner($learnerId)['total'] === $beforeTotal,
    'la transaction ne doit laisser aucune tentative fictive');

echo "OK : famille isolée, parcours quotidien, réévaluation, anti-rejeu et bilan 7/30 jours. ROLLBACK confirmé.\n";

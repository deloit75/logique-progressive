<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use App\Exercise\ExerciseGradeResolver;
use App\Exercise\ExerciseLibrary;
use App\Exercise\ExerciseScaffolder;
use App\Exercise\ExerciseScorer;
use App\Exercise\ExerciseToken;
use App\Exercise\MultiplicationChallenges;
use App\Exercise\ProgressTracker;
use App\Infrastructure\Database\DatabaseConnection;
use App\Persistence\AccountRepository;
use App\Persistence\AttemptRepository;
use App\Persistence\FamilyRepository;
use App\Persistence\LearnerRepository;
use App\Persistence\ScreenTimeRepository;

if (($_SERVER['LOGIQUE_CI_SCHEMA_TEST'] ?? getenv('LOGIQUE_CI_SCHEMA_TEST')) !== 'YES_TEST_DATABASE_ONLY'
    || ($_SERVER['LOGIQUE_DB_NAME'] ?? getenv('LOGIQUE_DB_NAME')) !== 'ci_logique_progressive') {
    throw new RuntimeException('Migration et tests des minutes exclusivement réservés à MariaDB jetable CI.');
}

function assertMinutes(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException('Test minutes : '.$reason);
    }
}

$database = new DatabaseConnection();
$db = $database->connect();
$family = new FamilyRepository($database);
$learners = new LearnerRepository($database, $family);
$accounts = new AccountRepository($database, $family);
$screen = new ScreenTimeRepository($database, $learners);

$parentA = $accounts->findActiveGuardianByIdentifier('test-parent-a');
$parentB = $accounts->findActiveGuardianByIdentifier('test-parent-b');
$shared = $accounts->findActiveGuardianByIdentifier('shared-parent');
assertMinutes(is_array($parentA) && is_array($parentB) && is_array($shared),
    'comptes de test CI non créés');
$owner = (int) $parentA['id'];
$outsider = (int) $parentB['id'];
$coParent = (int) $shared['id'];
$children = $learners->forGuardian($owner);
assertMinutes(count($children) === 1, 'enfant fictif du parent CI manquant');
$learner = (int) $children[0]['id'];
$grade = (string) $children[0]['grade_level'];
assertMinutes($grade === '6e', 'le profil de référence doit être en 6e');
assertMinutes(!$screen->isReady()
    && !$screen->statusForLearner($learner)['ready'],
    'avant migration, la banque doit être indisponible');

$sql = file_get_contents(dirname(__DIR__).'/database/migrations/003_screen_minutes.sql');
assertMinutes(is_string($sql) && $sql !== '', 'migration 003 absente');
$statements = preg_split('/;\s*(?:\r?\n|$)/', $sql);
assertMinutes(is_array($statements), 'migration 003 illisible');
foreach ($statements as $statement) {
    if (trim($statement) !== '') {
        $db->exec($statement);
    }
}
assertMinutes($screen->isReady(), 'migration 003 non appliquée');
assertMinutes(!$screen->limitsReady(), 'migration 004 ne doit pas être présente avant application');
$upgrade = file_get_contents(dirname(__DIR__).'/database/migrations/004_unlimited_screen_minutes.sql');
assertMinutes(is_string($upgrade) && $upgrade !== '', 'migration 004 absente');
$statements = preg_split('/;\\s*(?:\\r?\\n|$)/', $upgrade);
assertMinutes(is_array($statements), 'migration 004 illisible');
foreach ($statements as $statement) {
    if (trim($statement) !== '') {
        $db->exec($statement);
    }
}
assertMinutes($screen->limitsReady(), 'migration 004 non appliquée');
$before = $screen->statusForLearner($learner);
assertMinutes($before['balance'] === 0 && !$before['rules']['enabled'],
    'le barème est actif sans intervention parentale');

$library = new ExerciseLibrary();
$tokens = new ExerciseToken('ci-only-screen-minutes-secret');
$scaffolder = new ExerciseScaffolder();
$attempts = new AttemptRepository(
    $database, $library, $tokens, new ExerciseScorer(), $scaffolder,
    new ProgressTracker(), $screen,
);
$grades = new ExerciseGradeResolver($library);

$record = static function (string $slug, int $miss = 0) use (
    $attempts, $library, $tokens, $scaffolder, $grades, $learner, $grade
): array {
    $metadata = $library->find($slug);
    if ($metadata === null) {
        throw new RuntimeException('Modèle de test inexistant : '.$slug);
    }
    $params = $library->generateParameters($slug, 1);
    $params['learner'] = $learner;
    $params['grade'] = $grades->forChallenge($slug, $grade);
    $token = $tokens->issue($slug, (int) $metadata['version'], $params);
    $exercise = $library->build($slug, $params);
    $steps = $scaffolder->select($exercise['steps'], 1);
    $answers = array_column($steps, 'expected', 'id');
    $omitted = 0;
    foreach ($steps as $step) {
        if ($omitted >= $miss) {
            break;
        }
        if ($step['weight'] === 1) {
            unset($answers[$step['id']]);
            ++$omitted;
        }
    }
    assertMinutes($omitted === $miss, 'score de test impossible');
    return [
        'result' => $attempts->record($learner, $slug, $token, $answers),
        'token' => $token,
    ];
};

$db->beginTransaction();
try {
    // Tentative avant barème : jamais créditée rétroactivement.
    $pre = $record('6e-suite');
    assertMinutes($pre['result']['recorded']
        && $pre['result']['earned_minutes'] === 0,
        'gains activés sans choix parental');

    $rules = ScreenTimeRepository::defaults();
    $rules['enabled'] = true;
    $rules['bonus_every'] = 2;
    $rules['bonus_minutes'] = 4;
    $rules['daily_minutes_cap'] = 15;
    // Champs hérités : ces anciennes limites ne doivent plus être appliquées.
    $rules['daily_exercise_cap'] = 3;
    $rules['balance_cap'] = 20;
    $screen->configureForGuardian($owner, $learner, $rules);
    assertMinutes($screen->rulesForLearner($learner)['enabled'],
        'activation parentale non prise en compte');
    assertMinutes($screen->rulesForLearner($learner)['daily_exercise_cap'] === 0
        && $screen->rulesForLearner($learner)['balance_cap'] === 0,
        'les anciens plafonds ne doivent plus etre appliques');

    $refused = false;
    try {
        $screen->configureForGuardian($outsider, $learner, $rules);
    } catch (InvalidArgumentException) {
        $refused = true;
    }
    assertMinutes($refused, 'un autre foyer peut modifier le barème');

    $first = $record('6e-code');
    assertMinutes($first['result']['recorded']
        && $first['result']['stars'] === 5
        && $first['result']['earned_minutes'] === 5,
        '5 étoiles doivent rapporter 5 minutes');
    $repeat = $record('6e-code');
    assertMinutes($repeat['result']['recorded']
        && $repeat['result']['earned_minutes'] === 0,
        'nouvelle instance du même modèle créditée deux fois');

    $low = $record('6e-equation', 2);
    assertMinutes($low['result']['stars'] === 3
        && $low['result']['earned_minutes'] === 1,
        'le barème à 3 étoiles ne rapporte pas une minute');

    $second = $record('6e-sondage');
    assertMinutes($second['result']['stars'] === 5
        && $second['result']['earned_minutes'] === 9,
        'la deuxième réussite à 4/5 étoiles doit apporter un bonus de 4 min');

    $cap = $record('6e-formes');
    assertMinutes($cap['result']['recorded']
        && $cap['result']['earned_minutes'] === 0,
        'plafond quotidien de trois modèles non respecté');
    $revision = $record('cp-suite');
    assertMinutes($revision['result']['recorded']
        && $revision['result']['earned_minutes'] === 0,
        'un défi CP ne doit pas rémunérer un profil de 6e par défaut');

    $status = $screen->statusForLearner($learner);
    assertMinutes($status['balance'] === 15 && $status['earned_today'] === 15
        && $status['credited_today'] === 3
        && $status['earned_total'] === 15,
        'plafonds, solde ou journal des gains incorrects');

    $refused = false;
    try {
        $screen->spendForGuardian($outsider, $learner, 1, 'test interdit');
    } catch (InvalidArgumentException) {
        $refused = true;
    }
    assertMinutes($refused, 'un parent étranger peut consommer le solde');

    assertMinutes($screen->spendForGuardian($owner, $learner, 6, 'Temps de jeu')
        === 9, 'débit de six minutes incorrect');
    $refused = false;
    try {
        $screen->spendForGuardian($owner, $learner, 10);
    } catch (InvalidArgumentException) {
        $refused = true;
    }
    assertMinutes($refused, 'un débit dépassant le solde est accepté');

    $after = $screen->statusForLearner($learner);
    assertMinutes($after['balance'] === 9
        && $after['earned_total'] === 15 && $after['spent_total'] === 6
        && count($after['entries']) === 4,
        'journal et conservation du solde après débit incorrects');

    $rules['enabled'] = false;
    $screen->configureForGuardian($coParent, $learner, $rules);
    assertMinutes($screen->statusForLearner($learner)['balance'] === 9
        && !$screen->rulesForLearner($learner)['enabled'],
        'le second parent ne peut pas suspendre les nouveaux gains');
    $paused = $record('6e-trajet');
    assertMinutes($paused['result']['earned_minutes'] === 0,
        'attribution non suspendue par le responsable');

    $db->rollBack();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}
$final = $screen->statusForLearner($learner);
assertMinutes(!$final['rules']['enabled'] && $final['balance'] === 0
    && $final['entries'] === [],
    'la transaction ne doit laisser aucun barème ou crédit fictif');

// Variante : un parent peut choisir de ne verser qu'un bonus après N réussites.
$db->beginTransaction();
try {
    $bonusOnly = ScreenTimeRepository::defaults();
    $bonusOnly['enabled'] = true;
    $bonusOnly['minutes_3'] = 0;
    $bonusOnly['minutes_4'] = 0;
    $bonusOnly['minutes_5'] = 0;
    $bonusOnly['bonus_every'] = 2;
    $bonusOnly['bonus_minutes'] = 7;
    $screen->configureForGuardian($owner, $learner, $bonusOnly);
    $zero = $record('6e-suite');
    $reward = $record('6e-code');
    assertMinutes($zero['result']['earned_minutes'] === 0
        && $reward['result']['earned_minutes'] === 7,
        'le barème bonus seulement ne fonctionne pas');
    $bonusStatus = $screen->statusForLearner($learner);
    assertMinutes($bonusStatus['credited_today'] === 2
        && $bonusStatus['balance'] === 7,
        'les réussites sans gain de base ne sont pas comptabilisées');
    $db->rollBack();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}
assertMinutes($screen->statusForLearner($learner)['balance'] === 0,
    'le test bonus ne doit laisser aucun crédit');

// Le parent peut offrir 3 h pour un defi et supprimer tous les plafonds.
$db->beginTransaction();
try {
    $free = ScreenTimeRepository::defaults();
    $free['enabled'] = true;
    $free['minutes_3'] = 30;
    $free['minutes_4'] = 60;
    $free['minutes_5'] = 180;
    $free['bonus_every'] = 2;
    $free['bonus_minutes'] = 180;
    $free['daily_minutes_cap'] = 0;
    $free['daily_exercise_cap'] = 1;
    $free['balance_cap'] = 1;
    $screen->configureForGuardian($owner, $learner, $free);

    // Reproduire un barème conservé en base depuis la migration 004
    // afin de vérifier qu'il n'impose plus les anciennes limites.
    $db->prepare('UPDATE lp_screen_rule
                 SET daily_exercise_cap=1,balance_cap=1 WHERE learner_id=:learner')
        ->execute(['learner' => $learner]);
    assertMinutes($screen->rulesForLearner($learner)['daily_exercise_cap'] === 0
        && $screen->rulesForLearner($learner)['balance_cap'] === 0,
        'les anciennes limites SQL doivent etre ignorees');

    $first = $record('6e-suite');
    $second = $record('6e-code');
    $third = $record('6e-formes');
    assertMinutes($first['result']['earned_minutes'] === 180
        && $second['result']['earned_minutes'] === 360
        && $third['result']['earned_minutes'] === 180,
        'les gains de 3 h ou un bonus de 3 h sont bloques');
    $status = $screen->statusForLearner($learner);
    assertMinutes($status['earned_today'] === 720
        && $status['balance'] === 720 && $status['credited_today'] === 3,
        'un plafond inattendu a reduit les gains du jour');
    assertMinutes($screen->spendForGuardian($owner, $learner, 300, 'Loisirs') === 420,
        'le debit parental de plus de 240 minutes est bloque');
    $db->rollBack();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}
assertMinutes($screen->statusForLearner($learner)['balance'] === 0,
    'le test sans plafond ne doit laisser aucun credit');

// Régression : le chrono est validé avant l'enregistrement du score et
// le crédit des minutes, jamais seulement dans le navigateur.
$db->beginTransaction();
try {
    $limits = ScreenTimeRepository::defaults();
    $limits['enabled'] = true;
    $limits['bonus_every'] = 0;
    $limits['daily_minutes_cap'] = 0;
    $screen->configureForGuardian($owner, $learner, $limits);

    $slug = 'tables-6e';
    $metadata = $library->find($slug);
    assertMinutes(is_array($metadata), 'défi de tables introuvable');
    $parameters = $library->generateParameters($slug, 1);
    $parameters['learner'] = $learner;
    $parameters['grade'] = $grades->forChallenge($slug, $grade);
    $signed = $tokens->issue($slug, (int) $metadata['version'], $parameters);
    $steps = $scaffolder->select($library->build($slug, $parameters)['steps'], 1);
    $answers = array_column($steps, 'expected', 'id');
    $lateAt = $parameters['start'] + MultiplicationChallenges::timeLimit($slug) + 10;
    $late = $attempts->record($learner, $slug, $signed, $answers, $lateAt);
    assertMinutes($late['recorded'] && $late['stars'] === 3
        && $late['earned_minutes'] === 1,
        'la persistance doit plafonner à 3 étoiles un chrono dépassé');

    $read = $db->prepare('SELECT stars, assessment_json FROM lp_attempt
        WHERE learner_id = :learner AND token_hash = :hash');
    $read->execute(['learner' => $learner, 'hash' => hash('sha256', $signed)]);
    $saved = $read->fetch(PDO::FETCH_ASSOC);
    $assessment = is_array($saved) ? json_decode((string) $saved['assessment_json'], true) : null;
    assertMinutes(is_array($saved) && (int) $saved['stars'] === 3
        && is_array($assessment) && $assessment['time_exceeded'] === true,
        'horodatage et score de rapidité non sauvegardés');

    $fresh = $library->generateParameters($slug, 1);
    $fresh['learner'] = $learner;
    $fresh['grade'] = $grade;
    $freshToken = $tokens->issue($slug, (int) $metadata['version'], $fresh);
    $freshAnswers = array_column(
        $scaffolder->select($library->build($slug, $fresh)['steps'], 1),
        'expected', 'id'
    );
    $fast = $attempts->record($learner, $slug, $freshToken, $freshAnswers,
        $fresh['start'] + 10);
    assertMinutes($fast['recorded'] && $fast['stars'] === 5
        && $fast['earned_minutes'] === 0,
        'une seconde version du même modèle ne doit pas générer de minutes');

    $db->rollBack();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}
assertMinutes($screen->statusForLearner($learner)['balance'] === 0,
    'le test de rapidité doit être sans conséquence dans la base');

echo "OK : migration 003, barèmes par enfant, bonus, plafonds, anti-rejeu, parents, dépenses et ROLLBACK.\n";

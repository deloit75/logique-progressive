<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use App\Exercise\DailyPathPlanner;
use App\Exercise\ExerciseLibrary;
use App\Exercise\ExerciseScaffolder;
use App\Exercise\ExerciseScorer;
use App\Exercise\ExerciseToken;
use App\Exercise\GradeChallengeCatalog;
use App\Exercise\MultiplicationChallenges;
use App\Exercise\ProgressTracker;

function checkTables(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new RuntimeException('Défis tables : '.$reason);
    }
}

$library = new ExerciseLibrary();
$catalog = $library->all();
$tables = MultiplicationChallenges::all();
$tracker = new ProgressTracker();
$scaffolder = new ExerciseScaffolder();
$scorer = new ExerciseScorer();
$tokens = new ExerciseToken('ci-tables-secret');

checkTables(count($tables) === 11 && count($catalog) === 163, '11 nouveaux modèles attendus');
checkTables(!isset($catalog['tables-cp']), 'les tables ne sont pas imposées en CP');

foreach (array_slice(GradeChallengeCatalog::GRADES, 1) as $grade) {
    $slug = 'tables-'.strtolower($grade);
    $metadata = $catalog[$slug] ?? null;
    checkTables(is_array($metadata) && $metadata['badge_grades'] === [$grade],
        'identifiant ou niveau incorrect : '.$grade);
    checkTables($tracker->groupFor($slug) === 'calcul', 'compétence calcul : '.$slug);
    $limit = MultiplicationChallenges::timeLimit($slug);
    // CE1, CE2 et CM1 libres ; CM2 et niveaux superieurs chronometres.
    $timed = array_search($grade, GradeChallengeCatalog::GRADES, true) >= 4;
    checkTables(($limit > 0) === $timed, 'chronomètre par niveau : '.$grade);
    checkTables(($metadata['supplementary'] ?? null) === $timed,
        'défi chronométré complémentaire : '.$grade);

    checkTables($metadata['version'] === ($grade === 'CM2' ? 3 : 2)
        && $metadata['question_count'] === MultiplicationChallenges::QUESTION_COUNT,
        'une série de dix calculs doit être versionnée');
    checkTables(($metadata['time_limit'] ?? -1) === $limit,
        'chronomètre incohérent dans le catalogue : '.$grade);
    if ($grade === 'CM2') {
        checkTables($limit === 240 && ($metadata['supplementary'] ?? null) === true,
            'CM2 doit proposer 10 calculs chronométrés en 4 minutes');
    } elseif ($grade === '5e') {
        checkTables($limit === 150, '5e doit conserver le chrono de 2 min 30');
    } elseif (in_array($grade, ['CE1','CE2','CM1'], true)) {
        checkTables($limit === 0 && ($metadata['supplementary'] ?? null) === false,
            'la version libre ne doit pas imposer de chrono en '.$grade);
    }
    $variants = [];
    for ($tier = 1; $tier <= 3; ++$tier) {
        for ($i = 0; $i < 25; ++$i) {
            $params = $library->generateParameters($slug, $tier);
            checkTables(($params['tier'] ?? 0) === $tier, 'palier manquant : '.$slug);
            checkTables($timed === isset($params['start']), 'début signé absent / superflu');
            $exercise = $library->build($slug, $params);
            $steps = $exercise['steps'];
            checkTables(count($steps) === 10
                && array_sum(array_column($steps, 'weight')) === 10
                && is_string($exercise['story'])
                && mb_strlen($exercise['story']) >= 70,
                'étapes invalides : '.$slug);

            $ids = array_column($steps, 'id');
            checkTables(count(array_unique($ids)) === 10, 'identifiants non uniques');
            $asked = $scaffolder->select($steps, $tier);
            checkTables(count($asked) === 10, 'un palier ne doit pas dispenser de calculs');
            $correct = array_column($asked, 'expected', 'id');
            $good = $scorer->grade($asked, $correct);
            $wrong = $scorer->grade($asked, []);
            checkTables($good['stars'] === 5 && $wrong['stars'] === 0
                && $good['correct_answers'] === 10
                && $good['total_answers'] === 10,
                'étoiles invalides : '.$slug);
            // 8 multiplications correctes = 4 étoiles, 6 = 3.
            $eight = $correct;
            unset($eight[$ids[0]], $eight[$ids[1]]);
            $six = $eight;
            unset($six[$ids[2]], $six[$ids[3]]);
            checkTables($scorer->grade($asked, $eight)['stars'] === 4
                && $scorer->grade($asked, $six)['stars'] === 3,
                'équivalence dix calculs / cinq étoiles incorrecte');

            $signed = $tokens->issue($slug, (int) $metadata['version'], $params);
            checkTables($tokens->verify($signed, $slug, (int) $metadata['version']) === $params,
                'jeton non vérifiable : '.$slug);
            checkTables($tokens->verify($signed.'x', $slug, (int) $metadata['version']) === null,
                'jeton modifié accepté');
            if ($timed) {
                $start = (int) $params['start'];
                $onTime = MultiplicationChallenges::assessTiming(
                    $good, $slug, $params, $start + $limit,
                );
                $late = MultiplicationChallenges::assessTiming(
                    $good, $slug, $params, $start + $limit + 10,
                );
                checkTables($onTime['stars'] === 5 && !$onTime['time_exceeded']
                    && $late['stars'] === 3 && $late['time_exceeded']
                    && array_sum(array_column($late['steps'], 'points')) === 10,
                    'exactitude et délai incompatibles : '.$slug);
                $tooLate = $params;
                unset($tooLate['start']);
                try {
                    MultiplicationChallenges::assessTiming($good, $slug, $tooLate, time());
                    throw new RuntimeException('absence de chronomètre acceptée');
                } catch (InvalidArgumentException) {
                    // L'heure de début doit toujours être signée.
                }
            } else {
                checkTables(MultiplicationChallenges::assessTiming($good, $slug, $params, time())
                    === $good, 'chronomètre imposé au primaire');
            }
            $variants[hash('sha256', $exercise['story'].json_encode($correct))] = true;
        }
    }
    checkTables(count($variants) >= 10, 'variantes trop peu nombreuses : '.$slug);
}

$planner = new DailyPathPlanner($library, $tracker);
$daily = $planner->create('6e', [], '2026-12-07', 1);
foreach ($daily['slots'] as $slot) {
    checkTables(!str_starts_with((string) $slot['slug'], 'tables-'),
        'le chrono ne doit pas être imposé au parcours quotidien');
}

echo "OK : 11 modèles de tables, dix calculs par défi, paliers, notes, chrono et sécurité.\n";

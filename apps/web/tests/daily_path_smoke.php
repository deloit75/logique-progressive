<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use App\Exercise\DailyPathPlanner;
use App\Exercise\ExerciseLibrary;
use App\Exercise\GradeChallengeCatalog;
use App\Exercise\ProgressTracker;

function checkDaily(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException('Parcours quotidien : '.$reason);
    }
}

$library = new ExerciseLibrary();
$planner = new DailyPathPlanner($library, new ProgressTracker());
$grades = GradeChallengeCatalog::GRADES;

foreach ($grades as $grade) {
    $signatures = [];
    for ($day = 1; $day <= 12; ++$day) {
        $date = sprintf('2026-11-%02d', $day);
        $plan = $planner->create($grade, ['models' => [], 'groups' => []], $date, 42);
        $again = $planner->create($grade, ['models' => [], 'groups' => []], $date, 42);
        checkDaily($plan === $again, 'le parcours change sans nouvel exercice ou date : '.$grade);
        checkDaily($plan['total'] === 4 && $plan['done'] === 0 && $plan['next'] !== null,
            'quatre missions différentes nécessaires : '.$grade);
        $groups = array_column($plan['slots'], 'group');
        checkDaily(count(array_unique($groups)) === 4,
            'deux défis de la même spécialité : '.$grade);

        $slugs = [];
        foreach ($plan['slots'] as $slot) {
            $metadata = $library->find($slot['slug']);
            $offered = $metadata['badge_grades'] ?? null;
            if (!is_array($offered)) {
                $offered = preg_split('/[–—-]/u', (string) ($metadata['level'] ?? ''));
            }
            checkDaily(is_array($offered)
                && in_array($grade, array_map('trim', $offered), true)
                && $slot['tier'] === 1 && !$slot['done'],
                'niveau, difficulté ou état incorrect : '.$grade);
            $slugs[] = $slot['slug'];
        }
        $signatures[implode(',', $slugs)] = true;
    }
    checkDaily(count($signatures) >= 3, 'rotation trop faible sur 12 jours : '.$grade);
}

$grade = '6e';
$date = '2026-11-28';
$initial = $planner->create($grade, ['models' => [], 'groups' => []], $date, 19);
$first = $initial['slots'][0];
$group = $first['group'];
$slug = $first['slug'];
$history = [
    'groups' => [$group => ['tier' => 2, 'last30' => 9]],
    'models' => [
        $slug => [
            $grade => [
                'attempts' => 2, 'today' => 1, 'last7' => 2, 'last30' => 2,
                'successes' => 1, 'difficulties' => 1, 'latest_stars' => 4,
            ],
        ],
    ],
];
$withProgress = $planner->create($grade, $history, $date, 19);
checkDaily($withProgress['done'] === 1 && $withProgress['total'] === 4,
    'un exercice fait aujourd’hui doit compter pour sa spécialité');
$matching = array_values(array_filter($withProgress['slots'],
    static fn (array $item): bool => $item['group'] === $group));
checkDaily(count($matching) === 1 && $matching[0]['slug'] === $slug
    && $matching[0]['done'] && $matching[0]['tier'] === 2,
    'le défi travaillé aujourd’hui ou son palier a changé');
checkDaily($withProgress['next']['slug'] !== $slug,
    'le prochain défi ne doit pas être celui déjà terminé');

$otherProfile = $planner->create($grade, ['models' => [], 'groups' => []], $date, 20);
checkDaily($otherProfile['done'] === 0,
    'l’historique d’un autre profil ne doit pas se mélanger');

$invalid = false;
try {
    $planner->create('inconnue', [], $date, 19);
} catch (InvalidArgumentException) {
    $invalid = true;
}
checkDaily($invalid, 'une classe non autorisée est acceptée');

echo "OK : 12 classes, quatre spécialités, rotation quotidienne, profil, palier et travail du jour.\n";

<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Achievement\SchoolBadgeProgram;
use App\Exercise\ExerciseLibrary;
use App\Exercise\ProgressTracker;

$program = new SchoolBadgeProgram(new ExerciseLibrary(), new ProgressTracker());

$find = static function (array $catalog, string $code): array {
    foreach ($catalog['specialties'] as $specialty) {
        if ($specialty['code'] === $code) {
            return $specialty;
        }
    }

    throw new RuntimeException("Spécialité absente : $code");
};

$levels = $program->levels();
if (count($levels) !== 12 || $levels[0]['grade'] !== 'CP'
    || $levels[4]['grade'] !== 'CM2' || $levels[5]['grade'] !== '6e'
    || $levels[11]['grade'] !== 'Tle') {
    throw new RuntimeException('Échelle scolaire incomplète.');
}
$active = array_values(array_map(
    static fn (array $l): string => $l['grade'],
    array_filter($levels, static fn (array $l): bool => $l['available']),
));
if ($active !== array_column($levels, 'grade')) {
    throw new RuntimeException('Les douze niveaux doivent maintenant proposer des exercices.');
}
foreach ($levels as $level) {
    if ($level['modelCount'] < 12) {
        throw new RuntimeException('Couverture insuffisante : '.$level['grade']);
    }
}

foreach (['CM2', '6e'] as $grade) {
    $catalog = $program->catalog($grade);
    if (count($catalog['specialties']) !== 4) {
        throw new RuntimeException('Quatre spécialités par niveau sont attendues.');
    }
    foreach ($catalog['specialties'] as $specialty) {
        if (!$specialty['available'] || $specialty['highest'] !== 0
            || count($specialty['badges']) !== 3) {
            throw new RuntimeException('Badges de niveau initialement indisponibles.');
        }
    }
}

$fifth = $program->catalog('5e');
if (!$find($fifth, 'calcul')['available']
    || $find($fifth, 'calcul')['badges'][0]['earned']) {
    throw new RuntimeException('Les exercices de 5e doivent exister sans badge offert au départ.');
}

$cm2First = $program->evaluate([
    ['template_slug' => 'suite-numerique', 'grade_level' => 'CM2',
        'practice_day' => '2026-10-01', 'difficulty_tier' => 1, 'successful' => 3],
], 'CM2');
if ($find($cm2First, 'raisonnement')['highest'] !== 1) {
    throw new RuntimeException('Badge Éclaireur CM2 incorrect.');
}
if ($find($cm2First, 'calcul')['highest'] !== 0) {
    throw new RuntimeException('Badge attribué à une mauvaise spécialité.');
}

$notAdvanced = $program->evaluate([
    ['template_slug' => 'suite-numerique', 'grade_level' => 'CM2',
        'practice_day' => '2026-10-01', 'difficulty_tier' => 1, 'successful' => 4],
    ['template_slug' => 'suite-numerique', 'grade_level' => 'CM2',
        'practice_day' => '2026-10-02', 'difficulty_tier' => 1, 'successful' => 4],
], 'CM2');
if ($find($notAdvanced, 'raisonnement')['highest'] !== 1) {
    throw new RuntimeException('Le palier 2 doit exiger des exercices de difficulté 2.');
}

$confirmed = $program->evaluate([
    ['template_slug' => 'suite-numerique', 'grade_level' => 'CM2',
        'practice_day' => '2026-10-01', 'difficulty_tier' => 1, 'successful' => 4],
    ['template_slug' => 'suite-numerique', 'grade_level' => 'CM2',
        'practice_day' => '2026-10-02', 'difficulty_tier' => 2, 'successful' => 4],
], 'CM2');
if ($find($confirmed, 'raisonnement')['highest'] !== 2) {
    throw new RuntimeException('Badge Confirmé : exigence de difficulté incorrecte.');
}

$expert = $program->evaluate([
    ['template_slug' => 'suite-numerique', 'grade_level' => 'CM2',
        'practice_day' => '2026-10-01', 'difficulty_tier' => 1, 'successful' => 5],
    ['template_slug' => 'suite-numerique', 'grade_level' => 'CM2',
        'practice_day' => '2026-10-02', 'difficulty_tier' => 2, 'successful' => 5],
    ['template_slug' => 'suite-numerique', 'grade_level' => 'CM2',
        'practice_day' => '2026-10-03', 'difficulty_tier' => 3, 'successful' => 5],
    ['template_slug' => 'cm2-suite', 'grade_level' => 'CM2',
        'practice_day' => '2026-10-03', 'difficulty_tier' => 3, 'successful' => 3],
], 'CM2');
$logic = $find($expert, 'raisonnement');
if ($logic['highest'] !== 3 || !$logic['suggestNextLevel']
    || !$logic['nextLevelAvailable'] || $expert['nextGrade'] !== '6e') {
    throw new RuntimeException('La maîtrise du CM2 doit suggérer les défis de 6e.');
}

// Les médailles acquises avec le seul modèle historique d'une spécialité
// ne sont pas supprimées par l'arrivée de trois nouveaux défis par classe.
$historicCM2 = $program->evaluate([
    ['template_slug' => 'suite-numerique', 'grade_level' => 'CM2',
        'practice_day' => '2026-10-01', 'difficulty_tier' => 1, 'successful' => 5],
    ['template_slug' => 'suite-numerique', 'grade_level' => 'CM2',
        'practice_day' => '2026-10-02', 'difficulty_tier' => 2, 'successful' => 5],
    ['template_slug' => 'suite-numerique', 'grade_level' => 'CM2',
        'practice_day' => '2026-10-03', 'difficulty_tier' => 3, 'successful' => 5],
], 'CM2');
if ($find($historicCM2, 'raisonnement')['highest'] !== 3) {
    throw new RuntimeException('Le badge Expert CM2 existant doit rester acquis.');
}

$historic6e = $program->evaluate([
    ['template_slug' => 'robot-grille', 'grade_level' => '6e',
        'practice_day' => '2026-10-01', 'difficulty_tier' => 1, 'successful' => 5],
    ['template_slug' => 'robot-grille', 'grade_level' => '6e',
        'practice_day' => '2026-10-02', 'difficulty_tier' => 2, 'successful' => 5],
    ['template_slug' => 'robot-grille', 'grade_level' => '6e',
        'practice_day' => '2026-10-03', 'difficulty_tier' => 3, 'successful' => 5],
], '6e');
if ($find($historic6e, 'espace')['highest'] !== 3) {
    throw new RuntimeException('Le badge Expert de repérage 6e existant doit rester acquis.');
}

$crossGrade = $program->evaluate([
    ['template_slug' => 'suite-numerique', 'grade_level' => 'CM2',
        'practice_day' => '2026-10-01', 'difficulty_tier' => 3, 'successful' => 99],
    ['template_slug' => 'suite-numerique', 'grade_level' => '6e',
        'practice_day' => '2026-10-02', 'difficulty_tier' => 3, 'successful' => 99],
], '6e');
if ($find($crossGrade, 'raisonnement')['highest'] !== 0) {
    throw new RuntimeException('Tentative hors niveau scolaire attribuée à tort.');
}

$sharedModel = $program->evaluate([
    ['template_slug' => 'billets-musee', 'grade_level' => '6e',
        'practice_day' => '2026-10-01', 'difficulty_tier' => 1, 'successful' => 3],
], '6e');
if ($find($sharedModel, 'calcul')['highest'] !== 1) {
    throw new RuntimeException('Un modèle CM2–6e doit accepter une tentative signée 6e.');
}

echo "OK : badges par niveau CP–Tle, disponibilité, difficulté et passage CM2→6e validés.\n";

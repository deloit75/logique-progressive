<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use App\Exercise\ExerciseLibrary;
use App\Exercise\ExerciseScaffolder;
use App\Exercise\ExerciseScorer;
use App\Exercise\ExerciseToken;
use App\Exercise\GradeChallengeCatalog;
use App\Exercise\ProgressTracker;
use App\Achievement\SchoolBadgeProgram;

$library = new ExerciseLibrary();
$scorer = new ExerciseScorer();
$scaffolder = new ExerciseScaffolder();
$token = new ExerciseToken('ci-only-math-secret');
$tracker = new ProgressTracker();
$badges = new SchoolBadgeProgram($library, $tracker);

$grades = GradeChallengeCatalog::GRADES;
$modes = GradeChallengeCatalog::MODES;
$catalog = $library->all();
$new = GradeChallengeCatalog::all();

if (count($grades) !== 12 || count($modes) !== 12 || count($new) !== 144
    || count($catalog) !== 163) {
    throw new RuntimeException('Bibliothèque : 144 défis scolaires, 8 anciens et 11 révisions des tables attendus.');
}

$groupCounts = [];
$tierCount = 0;
foreach ($grades as $grade) {
    $expectedModels = [];
    foreach ($new as $slug => $metadata) {
        if (($metadata['badge_grades'] ?? null) === [$grade]) {
            $expectedModels[$slug] = $metadata;
        }
    }
    if (count($expectedModels) !== 12) {
        throw new RuntimeException('Douze défis attendus pour '.$grade);
    }

    $byGroup = array_count_values(array_map(
        static fn (string $slug): ?string => GradeChallengeCatalog::identify($slug)['group'] ?? null,
        array_keys($expectedModels),
    ));
    foreach (['raisonnement','calcul','donnees','espace'] as $group) {
        if (($byGroup[$group] ?? 0) !== 3) {
            throw new RuntimeException("Répartition incorrecte de $group pour $grade.");
        }
    }

    $badgeCatalog = $badges->catalog($grade);
    foreach ($badgeCatalog['specialties'] as $specialty) {
        if (!$specialty['available'] || $specialty['modelCount'] < 3) {
            throw new RuntimeException('Badges indisponibles pour '.$grade.' / '.$specialty['code']);
        }
    }

    foreach ($expectedModels as $slug => $metadata) {
        if (($metadata['level'] ?? null) !== $grade
            || ($metadata['duration'] ?? 0) < 4
            || ($metadata['duration'] ?? 99) > 10
            || ($metadata['version'] ?? 0) < 1
            || strlen((string) ($metadata['skill'] ?? '')) < 12
            || strlen((string) ($metadata['title'] ?? '')) < 8
            || $tracker->groupFor($slug) === null) {
            throw new RuntimeException('Métadonnées pédagogiques invalides : '.$slug);
        }

        $variants = [];
        for ($tier = 1; $tier <= 3; ++$tier) {
            for ($n = 0; $n < 12; ++$n) {
                $params = $library->generateParameters($slug, $tier);
                if (($params['tier'] ?? 0) !== $tier) {
                    throw new RuntimeException('Palier non propagé : '.$slug);
                }
                $exercise = $library->build($slug, $params);
                if (!is_string($exercise['story']) || mb_strlen($exercise['story']) < 50
                    || !is_array($exercise['steps']) || count($exercise['steps']) !== 4
                    || array_sum(array_column($exercise['steps'], 'weight')) !== 5) {
                    throw new RuntimeException('Exercice incomplet : '.$slug.' / '.$tier);
                }

                $ids = array_column($exercise['steps'], 'id');
                if (count(array_unique($ids)) !== 4) {
                    throw new RuntimeException('Étapes intermédiaires non distinctes : '.$slug);
                }

                $asked = $scaffolder->select($exercise['steps'], $tier);
                $answers = array_column($exercise['steps'], 'expected', 'id');
                if ($scorer->grade($asked, $answers)['stars'] !== 5
                    || $scorer->grade($asked, [])['stars'] !== 0) {
                    throw new RuntimeException('Correction à cinq étoiles invalide : '.$slug.' / '.$tier);
                }
                $signed = $token->issue($slug, (int) $metadata['version'], $params);
                if ($token->verify($signed, $slug, (int) $metadata['version']) !== $params) {
                    throw new RuntimeException('Jeton signé incorrect : '.$slug);
                }
                // Le contenu doit varier au-delà du titre.
                $variants[hash('sha256', $exercise['story'] . json_encode($answers))] = true;
                ++$tierCount;
            }
        }
        if (count($variants) < 5) {
            throw new RuntimeException('Défi insuffisamment renouvelable : '.$slug);
        }
    }
}

$highGradeChecks = [
    '1re-code' => 'dérivée',
    'tle-suite' => 'géométrique',
    'tle-equation' => 'logarithme',
    'tle-cubes' => 'intégrale',
];
foreach ($highGradeChecks as $slug => $topic) {
    $exercise = $library->build($slug, $library->generateParameters($slug));
    if (!str_contains(mb_strtolower($exercise['story']), $topic)) {
        throw new RuntimeException('Notion lycée manquante : '.$slug);
    }
}

echo "OK : 144 défis sur 12 classes, quatre spécialités, $tierCount variantes corrigées, notes et badges.\n";

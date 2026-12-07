<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Exercise\ExerciseGradeResolver;
use App\Exercise\ExerciseLibrary;

$grades = new ExerciseGradeResolver(new ExerciseLibrary());
foreach ([
    ['suite-numerique', 'CM2', 'CM2'],
    ['suite-numerique', '6e', 'CM2'],
    ['billets-musee', 'CM2', 'CM2'],
    ['billets-musee', '6e', '6e'],
    ['billets-musee', '5e', '6e'],
    ['enquete-animaux', 'CM2', '6e'],
] as [$slug, $class, $expected]) {
    if ($grades->forChallenge($slug, $class) !== $expected) {
        throw new RuntimeException('Attribution du niveau du défi incorrecte.');
    }
}

$base = dirname(__DIR__);
$files = [
    'controller' => '/src/Controller/ExerciseController.php',
    'family' => '/src/Controller/FamilyController.php',
    'session' => '/src/Security/ActiveLearnerContext.php',
    'repository' => '/src/Persistence/AttemptRepository.php',
    'school' => '/src/Achievement/SchoolBadgeRepository.php',
    'exercise' => '/templates/exercise/atelier.html.twig',
    'familyForm' => '/templates/family/learner.html.twig',
];
$source = [];
foreach ($files as $key => $path) {
    $source[$key] = file_get_contents($base.$path);
    if (!is_string($source[$key]) || $source[$key] === '') {
        throw new RuntimeException('Fichier manquant : '.$key);
    }
}

$expected = [
    'controller' => [
        'ActiveLearnerContext',
        '$params[\'learner\'] = $learnerId',
        '$params[\'grade\'] = $gradeResolver->forChallenge(',
        '$signedLearner !== $learnerId',
        '$attempts->record($learnerId, $slug, $token, $answers, $assessedAt)',
        '$attempts->stateForLearner($learnerId)',
        "isCsrfTokenValid(",
    ],
    'family' => [
        "'activate_learner_'.\$learnerId",
        "'stop_learner'",
        '$activeLearner->select($request, $user, $learnerId)',
        'methods: [\'POST\']',
    ],
    'session' => [
        '$this->learners->findForGuardian($user->getId(), $selected)',
        '$this->learners->findForGuardian($guardian->getId(), $learnerId)',
    ],
    'repository' => ['SELECT template_slug, COUNT(*) AS attempts_count'],
    'school' => ["JSON_EXTRACT(parameters_json, '$.grade')", "stars >= 4"],
    'exercise' => ["csrf_token('exercise_' ~ slug)", 'activeLearner'],
    'familyForm' => ["csrf_token('activate_learner_' ~ learner.id)"],
];

foreach ($expected as $key => $patterns) {
    foreach ($patterns as $pattern) {
        if (!str_contains($source[$key], $pattern)) {
            throw new RuntimeException('Protection ou liaison manquante : '.$key.' / '.$pattern);
        }
    }
}

echo "OK : mode élève supervisé, CSRF, isolation par parent, grade signé et badges personnels.\n";

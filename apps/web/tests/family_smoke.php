<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Persistence\AccountRepository;

$grades = AccountRepository::gradeLevels();
if (count($grades) !== 12 || $grades[0] !== 'CP' || $grades[5] !== '6e'
    || $grades[11] !== 'Tle') {
    throw new RuntimeException('Liste des niveaux scolaires incomplète.');
}

$project = dirname(__DIR__);
$controller = file_get_contents($project . '/src/Controller/FamilyController.php');
$account = file_get_contents($project . '/src/Persistence/AccountRepository.php');
$learner = file_get_contents($project . '/src/Persistence/LearnerRepository.php');
$index = file_get_contents($project . '/templates/family/index.html.twig');
$profile = file_get_contents($project . '/templates/family/learner.html.twig');

foreach (compact('controller', 'account', 'learner', 'index', 'profile') as $name => $source) {
    if (!is_string($source) || $source === '') {
        throw new RuntimeException('Fichier de profil manquant : ' . $name);
    }
}

foreach ([
    "#[IsGranted('ROLE_PARENT')]",
    "isCsrfTokenValid('create_learner'",
    "'edit_learner_'.\$learnerId",
    'findForGuardian($user->getId(), $learnerId)',
    'updateForGuardian($user->getId(), $learnerId',
    "'Cache-Control', 'private, no-store'",
] as $required) {
    if (!str_contains($controller, $required)) {
        throw new RuntimeException('Protection absente du contrôleur : ' . $required);
    }
}

foreach ([
    'JOIN lp_guardian_learner gl',
    'gl.guardian_account_id = :guardian_id',
    'WHERE l.id = :learner_id',
] as $required) {
    if (!str_contains($learner, $required)) {
        throw new RuntimeException('Requête SQL de propriété incomplète : ' . $required);
    }
}

if (!str_contains($account, 'FOR UPDATE')
    || !str_contains($account, '>= 20')
    || !str_contains($index, "csrf_token('create_learner')")
    || !str_contains($profile, "csrf_token('edit_learner_' ~ learner.id)")) {
    throw new RuntimeException('Garde-fou de création/modification ou CSRF absent.');
}

echo "OK : routes famille, CSRF, niveau scolaire, isolation SQL et protection cache.\n";

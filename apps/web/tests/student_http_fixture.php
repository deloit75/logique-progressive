<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Infrastructure\Database\DatabaseConnection;
use App\Persistence\AccountRepository;
use App\Persistence\FamilyRepository;
use App\Persistence\LearnerRepository;
use App\Persistence\StudentAccountRepository;

if ((getenv('LOGIQUE_CI_SCHEMA_TEST') ?: '') !== 'YES_TEST_DATABASE_ONLY'
    || (getenv('LOGIQUE_DB_NAME') ?: '') !== 'ci_logique_progressive') {
    throw new RuntimeException('Fixture HTTP réservée à la base CI jetable.');
}

$db = new DatabaseConnection();
$family = new FamilyRepository($db);
$accounts = new AccountRepository($db, $family);
$learners = new LearnerRepository($db, $family);
$credentials = new StudentAccountRepository($db);
$parent = $accounts->findActiveGuardianByIdentifier('test-parent-a');
if (!is_array($parent)) {
    throw new RuntimeException('Compte parent CI manquant.');
}
$children = $learners->forGuardian((int) $parent['id']);
if (count($children) !== 1) {
    throw new RuntimeException('Un enfant CI attendu.');
}

$credentials->createOrReset(
    (int) $parent['id'],
    (int) $children[0]['id'],
    'ci-eleve-http',
    'Ci-only-passphrase-2026!',
);
echo "OK : compte de connexion HTTP créé dans la base éphémère.\n";

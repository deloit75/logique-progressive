<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$base = dirname(__DIR__);
$sql = file_get_contents($base . '/database/migrations/002_families_invitations.sql');
$preflight = file_get_contents($base . '/src/Command/PreflightInvitationsCommand.php');
$repository = file_get_contents($base . '/src/Persistence/InvitationRepository.php');
$controller = file_get_contents($base . '/src/Controller/FamilyInvitationController.php');
$signup = file_get_contents($base . '/src/Controller/InvitationRegistrationController.php');
$family = file_get_contents($base . '/templates/family/index.html.twig');
$form = file_get_contents($base . '/templates/security/invitation.html.twig');
$learner = file_get_contents($base . '/src/Persistence/LearnerRepository.php');

foreach (compact('sql', 'preflight', 'repository', 'controller', 'signup', 'family', 'form', 'learner')
         as $name => $source) {
    if (!is_string($source) || $source === '') {
        throw new RuntimeException('Fichier manquant : ' . $name);
    }
}

foreach (['lp_family', 'lp_family_member', 'lp_family_learner', 'lp_guardian_invitation'] as $table) {
    if (!str_contains($sql, 'CREATE TABLE ' . $table)) {
        throw new RuntimeException('Table manquante : ' . $table);
    }
}
foreach ([
    'UNIQUE KEY uniq_family_member_account',
    'UNIQUE KEY uniq_family_learner',
    'UNIQUE KEY uniq_invitation_token',
    "INSERT INTO lp_schema_migration (version) VALUES ('002_families_invitations')",
] as $required) {
    if (!str_contains($sql, $required)) {
        throw new RuntimeException('Protection de migration manquante : ' . $required);
    }
}
if (preg_match('/\b(DROP\s+TABLE|TRUNCATE|DELETE\s+FROM)\b/i', $sql)) {
    throw new RuntimeException('La migration 002 ne doit rien effacer.');
}

foreach ([
    'hash(\'sha256\', $token)',
    "random_bytes(32)",
    'FOR UPDATE',
    "status = 'pending'",
    "status = 'registered'",
    'enabled = 0',
    'enabled = 1',
] as $required) {
    if (!str_contains($repository, $required)) {
        throw new RuntimeException('Contrôle invitation manquant : ' . $required);
    }
}
foreach ([
    "isCsrfTokenValid(",
    'ROLE_PARENT',
    'app_family',
] as $required) {
    if (!str_contains($controller, $required) && $required !== 'ROLE_PARENT') {
        throw new RuntimeException('Contrôle parent manquant : ' . $required);
    }
}
if (!str_contains($controller, "#[IsGranted('ROLE_PARENT')]")
    || !str_contains($signup, 'isCsrfTokenValid(')
    || !str_contains($form, 'csrf_token(csrf_id)')
    || !str_contains($family, "csrf_token('create_family_invitation')")
    || !str_contains($signup, "'Referrer-Policy', 'no-referrer'")
    || !str_contains($learner, 'lp_family_member')) {
    throw new RuntimeException('Sécurité des formulaires ou isolation familiale manquante.');
}
if (!str_contains($preflight, 'eleves_plusieurs_responsables')
    || !str_contains($preflight, 'eleves_sans_responsable')) {
    throw new RuntimeException('Contrôle préalable à la migration incomplet.');
}

echo "OK : famille, parrainage, double approbation, CSRF, migration additive et confidentialité.\n";

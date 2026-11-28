<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Security\GuardianUser;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

$user = new GuardianUser(42, 'parent-demo', 'hash-fictif');
if (!$user instanceof UserInterface
    || !$user instanceof PasswordAuthenticatedUserInterface
    || $user->getId() !== 42
    || $user->getUserIdentifier() !== 'parent-demo'
    || $user->getPassword() !== 'hash-fictif'
    || !in_array('ROLE_PARENT', $user->getRoles(), true)
    || in_array('ROLE_ADMIN', $user->getRoles(), true)) {
    throw new RuntimeException('Identité responsable non conforme au contrat Symfony.');
}

$project = dirname(__DIR__);
$config = file_get_contents($project . '/config/packages/security.yaml');
$framework = file_get_contents($project . '/config/packages/framework.yaml');
$login = file_get_contents($project . '/templates/security/login.html.twig');
$family = file_get_contents($project . '/src/Controller/FamilyController.php');
if (!is_string($config) || !is_string($framework)
    || !is_string($login) || !is_string($family)) {
    throw new RuntimeException('Configuration ou template manquant.');
}

foreach ([
    'provider: app_guardians',
    'enable_csrf: true',
    'login_throttling:',
    'roles: ROLE_PARENT',
    'roles: ROLE_ADMIN',
    'max_attempts: 5',
] as $required) {
    if (!str_contains($config, $required)) {
        throw new RuntimeException('Garde-fou de sécurité absent : ' . $required);
    }
}
foreach ([
    "csrf_token('authenticate')",
    'method="post"',
    'autocomplete="current-password"',
] as $required) {
    if (!str_contains($login, $required)) {
        throw new RuntimeException('Formulaire de connexion incomplet : ' . $required);
    }
}
if (!str_contains($framework, 'csrf_protection: true')
    || !str_contains($framework, 'cookie_secure:')
    || !str_contains($family, "#[IsGranted('ROLE_PARENT')]")) {
    throw new RuntimeException('Protection de la session ou de la zone famille absente.');
}

echo "OK : compte parent, CSRF, limitation des connexions et espace famille protégé.\n";

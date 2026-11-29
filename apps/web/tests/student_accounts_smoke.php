<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Security\StudentUser;
use App\Security\GuardianUser;
use Symfony\Component\Security\Core\User\UserInterface;

$student = new StudentUser(31, 'eleve-demo', 'hash-fictif', 77);
$parent = new GuardianUser(11, 'parent-demo', 'hash-fictif');
if (!$student instanceof UserInterface
    || $student->getId() !== 31 || $student->getLearnerId() !== 77
    || in_array('ROLE_PARENT', $student->getRoles(), true)
    || in_array('ROLE_ADMIN', $student->getRoles(), true)
    || !in_array('ROLE_ELEVE', $student->getRoles(), true)
    || in_array('ROLE_ELEVE', $parent->getRoles(), true)) {
    throw new RuntimeException('Les identités parent et enfant doivent être séparées.');
}

$root = dirname(__DIR__);
$files = [
    'security' => 'config/packages/security.yaml',
    'provider' => 'src/Security/GuardianUserProvider.php',
    'guardian' => 'src/Controller/FamilyController.php',
    'student' => 'src/Controller/StudentController.php',
    'manage' => 'src/Controller/StudentCredentialsController.php',
    'credentials' => 'src/Persistence/StudentAccountRepository.php',
    'context' => 'src/Security/ActiveLearnerContext.php',
    'exercise' => 'src/Controller/ExerciseController.php',
    'login' => 'templates/security/login.html.twig',
    'profile' => 'templates/family/learner.html.twig',
    'dashboard' => 'templates/student/dashboard.html.twig',
    'siteHeader' => 'templates/components/_site_header.html.twig',
];
$sources = [];
foreach ($files as $key => $path) {
    $sources[$key] = file_get_contents($root.'/'.$path);
    if (!is_string($sources[$key])) {
        throw new RuntimeException('Fichier absent : '.$path);
    }
}
foreach ([
    'security' => ["roles: ROLE_PARENT", "roles: ROLE_ELEVE", "success_handler:"],
    'provider' => ['StudentUser', 'findActiveLoginAccount', 'refreshUser', 'getLearnerId()'],
    'guardian' => ["#[IsGranted('ROLE_PARENT')]"],
    'student' => ["#[IsGranted('ROLE_ELEVE')]", "findForAccount", "Cache-Control"],
    'manage' => ["#[IsGranted('ROLE_PARENT')]", 'isCsrfTokenValid', 'findForGuardian', 'setEnabled'],
    'credentials' => ['FOR UPDATE', 'lp_family_member', "password_hash(", "role = 'learner'"],
    'context' => ['StudentUser', 'findForAccount', 'findForGuardian'],
    'exercise' => ['StudentUser', '$this->practitioner()', '$attempts->record($learnerId'],
    'login' => ["csrf_token('authenticate')"],
    'profile' => ["csrf_token('student_credentials_' ~ learner.id)", "'student_status_' ~ learner.id"],
    'dashboard' => ['components/_site_header.html.twig', 'schoolCollections'],
    'siteHeader' => ["csrf_token('logout')", "path('app_logout')"],
] as $key => $needles) {
    foreach ($needles as $needle) {
        if (!str_contains($sources[$key], $needle)) {
            throw new RuntimeException('Protection manquante '.$key.' : '.$needle);
        }
    }
}

echo "OK : comptes enfants séparés, accès contrôlés, CSRF, session élève et suspension.\n";

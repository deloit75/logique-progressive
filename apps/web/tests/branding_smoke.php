<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root.'/public/assets/brand.css');
$logo = file_get_contents($root.'/public/assets/logique-mark.svg');
$header = file_get_contents($root.'/templates/components/_site_header.html.twig');
$footer = file_get_contents($root.'/templates/components/_site_footer.html.twig');
$medal = file_get_contents($root.'/templates/components/_badge.html.twig');

function brandCheck(bool $valid, string $message): void
{
    if (!$valid) {
        throw new RuntimeException('Charte graphique : '.$message);
    }
}

foreach (compact('css', 'logo', 'header', 'footer', 'medal') as $name => $source) {
    brandCheck(is_string($source) && $source !== '', 'fichier manquant '.$name);
}

foreach (['#1E2E5A', '#14B8A6', '#F59E0B', '#FF6B6B', '#10B981', '#3B82F6',
    '#8B5CF6', '@media(max-width:570px)', ':focus-visible',
    'prefers-reduced-motion', '.achievement.is-earned', '.achievement.is-locked'] as $keyword) {
    brandCheck(str_contains($css, $keyword), 'palette ou accessibilité manquante '.$keyword);
}
brandCheck(str_contains($logo, '<svg') && str_contains($logo, 'viewBox="0 0 96 96"'),
    'logo SVG invalide');
foreach (['raisonnement','calcul','donnees','espace'] as $specialty) {
    brandCheck(str_contains($medal, "subject == '".$specialty."'")
        || ($specialty === 'raisonnement' && str_contains($medal, '{% else %}')),
        'pictogramme de spécialité absent : '.$specialty);
}
foreach (["data-stage=", "data-rank=", 'achievement__stars', 'achievement__disk',
    "'CP','CE1','CE2','CM1','CM2'", "'6e','5e','4e','3e'",
    "'2de','1re','Tle'", 'earned|default(false)'] as $keyword) {
    brandCheck(str_contains($medal, $keyword), 'médailles ou niveaux manquants : '.$keyword);
}
brandCheck(str_contains($header, "path('app_logout')")
    && str_contains($header, "csrf_token('logout')")
    && str_contains($header, "is_granted('ROLE_ELEVE')")
    && str_contains($header, "is_granted('ROLE_PARENT')"),
    'navigation sécurisée ou déconnexion parent/enfant absente');

$templates = [
    'base.html.twig',
    'home/index.html.twig',
    'exercise/catalog.html.twig',
    'exercise/atelier.html.twig',
    'exercise/badges.html.twig',
    'exercise/crystals.html.twig',
    'exercise/progress.html.twig',
    'family/index.html.twig',
    'family/learner.html.twig',
    'security/login.html.twig',
    'security/invitation.html.twig',
    'security/invitation_done.html.twig',
    'student/dashboard.html.twig',
];
foreach ($templates as $name) {
    $source = file_get_contents($root.'/templates/'.$name);
    brandCheck(is_string($source)
        && str_contains($source, '/assets/brand.css')
        && str_contains($source, '/assets/logique-mark.svg')
        && str_contains($source, "components/_site_header.html.twig")
        && str_contains($source, "components/_site_footer.html.twig")
        && str_contains($source, 'id="contenu"'),
        'page non raccordée à la charte : '.$name);
    brandCheck(!preg_match('/<style\b/i', $source),
        'ancien style embarqué encore présent : '.$name);
}
foreach ([
    'exercise/badges.html.twig',
    'student/dashboard.html.twig',
    'family/learner.html.twig',
] as $name) {
    $source = file_get_contents($root.'/templates/'.$name);
    brandCheck(str_contains($source, "components/_badge.html.twig")
        && str_contains($source, 'earned: badge.earned') === ($name !== 'exercise/badges.html.twig'),
        'affichage graphique des badges incohérent : '.$name);
}
$student = file_get_contents($root.'/templates/student/dashboard.html.twig');
$parent = file_get_contents($root.'/templates/family/learner.html.twig');
$exercise = file_get_contents($root.'/templates/exercise/atelier.html.twig');
brandCheck(str_contains($student, 'schoolCollections')
    && str_contains($parent, 'schoolBadgeCollections')
    && str_contains($exercise, "csrf_token('exercise_' ~ slug)")
    && str_contains($parent, "csrf_token('student_credentials_' ~ learner.id)"),
    'données ou jetons CSRF manquants');

echo "OK : charte unifiée, 13 pages, couleurs scolaires, médailles et accès sécurisés.\n";

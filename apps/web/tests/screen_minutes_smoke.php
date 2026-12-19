<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use App\Persistence\ScreenTimeRepository;

function assertScreen(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new RuntimeException('Barème de minutes : '.$reason);
    }
}

$defaults = ScreenTimeRepository::defaults();
assertScreen($defaults['enabled'] === false
    && $defaults['daily_minutes_cap'] <= 60
    && $defaults['daily_exercise_cap'] === 0
    && $defaults['balance_cap'] === 0
    && $defaults['advanced_grade_bonus_minutes'] === 0
    && $defaults['minutes_3'] <= $defaults['minutes_4']
    && $defaults['minutes_4'] <= $defaults['minutes_5'],
    'barème inactif, cagnotte et nombre de défis sans plafond par défaut');

$validated = ScreenTimeRepository::validateSettings($defaults);
assertScreen($validated === $defaults, 'les réglages par défaut ne sont pas valides');

$unlimited = array_replace($defaults, [
    'enabled' => true,
    'minutes_3' => 30, 'minutes_4' => 60, 'minutes_5' => 180,
    'bonus_every' => 25, 'bonus_minutes' => 240,
    'daily_minutes_cap' => 0, 'daily_exercise_cap' => 0, 'balance_cap' => 0,
]);
assertScreen(ScreenTimeRepository::validateSettings($unlimited) === $unlimited,
    'un parent doit pouvoir definir 3 h, un bonus important et aucun plafond');

$largeDaily = array_replace($unlimited, [
    'daily_minutes_cap' => 10000,
    'balance_cap' => 50000,
    'advanced_grade_bonus_minutes' => 8,
]);
assertScreen(ScreenTimeRepository::validateSettings($largeDaily) === $largeDaily,
    'plafond quotidien choisi librement par le parent');

$invalid = [
    array_replace($defaults, ['minutes_3' => 6, 'minutes_4' => 4]),
    array_replace($defaults, ['minutes_5' => -1]),
    array_replace($defaults, ['bonus_every' => -1]),
    array_replace($defaults, ['daily_minutes_cap' => -1]),
    array_replace($defaults, ['daily_minutes_cap' => ScreenTimeRepository::MAX_MINUTES + 1]),
    array_replace($defaults, ['enabled' => 1]),
    array_replace($defaults, ['balance_cap' => -5]),
    array_replace($defaults, ['advanced_grade_bonus_minutes' => -1]),
    array_replace($defaults, ['advanced_grade_bonus_minutes' => ScreenTimeRepository::MAX_MINUTES + 1]),
];
foreach ($invalid as $i => $rules) {
    $rejected = false;
    try {
        ScreenTimeRepository::validateSettings($rules);
    } catch (InvalidArgumentException) {
        $rejected = true;
    }
    assertScreen($rejected, 'barème incorrect accepté : '.$i);
}

$sql = file_get_contents(dirname(__DIR__).'/database/migrations/003_screen_minutes.sql');
assertScreen(is_string($sql), 'migration 003 absente');
foreach (['lp_screen_rule','lp_screen_wallet','lp_screen_ledger',
    'uniq_screen_attempt','uniq_screen_daily_model','chk_screen_wallet_totals',
    "'003_screen_minutes'"] as $needle) {
    assertScreen(str_contains($sql, $needle), 'protection de base manquante : '.$needle);
}

$migration004 = file_get_contents(dirname(__DIR__).'/database/migrations/004_unlimited_screen_minutes.sql');
assertScreen(is_string($migration004)
    && str_contains($migration004, "'004_unlimited_screen_minutes'")
    && str_contains($migration004, 'DROP CONSTRAINT chk_screen_rule_caps')
    && str_contains($migration004, 'MODIFY COLUMN amount_minutes INT'),
    'migration 004 sans plafonds manquante');

$migration006 = file_get_contents(dirname(__DIR__).'/database/migrations/006_advanced_grade_bonus.sql');
assertScreen(is_string($migration006)
    && str_contains($migration006, "'006_advanced_grade_bonus'")
    && str_contains($migration006, 'ADD COLUMN advanced_grade_bonus_minutes')
    && str_contains($migration006, 'UPDATE lp_screen_rule SET balance_cap = 0'),
    'migration 006 et remise à zéro des anciens plafonds de cagnotte');

$controller = file_get_contents(dirname(__DIR__).'/src/Controller/ScreenMinutesController.php');
assertScreen(is_string($controller) && str_contains($controller, "ROLE_PARENT")
    && str_contains($controller, "allowedLearner(")
    && str_contains($controller, "isCsrfTokenValid("),
    'sécurité du contrôleur parent');

$twig = file_get_contents(dirname(__DIR__).'/templates/family/screen_minutes.html.twig');
assertScreen(is_string($twig)
    && str_contains($twig, "csrf_token('screen_rules_' ~ learner.id)")
    && str_contains($twig, "csrf_token('screen_spend_' ~ learner.id)")
    && str_contains($twig, 'screen.rules.enabled')
    && str_contains($twig, 'screen.balance')
    && str_contains($twig, 'screen.entries')
    && !str_contains($twig, 'name="daily_exercise_cap"')
    && str_contains($twig, 'name="balance_cap"')
    && str_contains($twig, 'name="advanced_grade_bonus_minutes"')
    && str_contains($twig, 'screen.advanced_bonus_ready')
    && str_contains($twig, 'screenGuard.daily_cap')
    && str_contains($twig, 'screen.limits_ready')
    && str_contains($twig, '0 = illimité'),
    'formulaires, CSRF ou bilan manquants');

$repository = file_get_contents(dirname(__DIR__).'/src/Persistence/ScreenTimeRepository.php');
assertScreen(is_string($repository)
    && str_contains($repository, "\$base['daily_exercise_cap'] = 0;")
    && str_contains($repository, "\$base['balance_cap'] = 0;")
    && str_contains($repository, "\$gradeGap * (int) \$rules['advanced_grade_bonus_minutes']")
    && !str_contains($repository, "Plafond d’exercices du jour"),
    'plafond facultatif et bonus progressif des classes supérieures');

$attempts = file_get_contents(dirname(__DIR__).'/src/Persistence/AttemptRepository.php');
assertScreen(is_string($attempts)
    && str_contains($attempts, 'creditAttempt(')
    && str_contains($attempts, 'earned_minutes')
    && str_contains($attempts, 'lastInsertId()')
    && str_contains($attempts, '$db->commit();'),
    'crédit non raccordé à la transaction de correction');

echo "OK : barèmes individuels, bonus progressif, cagnotte et ScreenGuard séparés ; migration 006.\n";

<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Achievement\BadgeProgram;
use App\Exercise\ExerciseLibrary;
use App\Exercise\ProgressTracker;

$program = new BadgeProgram(new ExerciseLibrary(), new ProgressTracker());

$get = static function (array $all, string $code): array {
    foreach ($all as $specialty) {
        if ($specialty['code'] === $code) {
            return $specialty;
        }
    }

    throw new RuntimeException("Spécialité absente : $code");
};

$empty = $program->evaluate([]);
if (count($empty) !== 4) {
    throw new RuntimeException('Quatre spécialités attendues.');
}

foreach ($empty as $specialty) {
    if ($specialty['highest'] !== 0 || count($specialty['badges']) !== 3
        || array_filter($specialty['badges'], static fn (array $b): bool => $b['earned'])) {
        throw new RuntimeException('Les badges initiaux ne doivent pas être acquis.');
    }
}

$oneDay = $program->evaluate([
    ['template_slug' => 'suite-numerique', 'practice_day' => '2026-10-01', 'successful' => 3],
    ['template_slug' => 'bibliotheque', 'practice_day' => '2026-10-01', 'successful' => 2],
]);
$logic = $get($oneDay, 'raisonnement');
if ($logic['highest'] !== 1 || !$logic['badges'][0]['earned']
    || $logic['badges'][1]['earned'] || $logic['badges'][2]['earned']) {
    throw new RuntimeException('Le premier badge de logique ne se débloque pas correctement.');
}
if ($get($oneDay, 'donnees')['highest'] !== 0) {
    throw new RuntimeException('Une autre spécialité ne doit pas recevoir un badge par erreur.');
}

$twoDays = $program->evaluate([
    ['template_slug' => 'suite-numerique', 'practice_day' => '2026-10-01', 'successful' => 4],
    ['template_slug' => 'suite-numerique', 'practice_day' => '2026-10-02', 'successful' => 4],
]);
if ($get($twoDays, 'raisonnement')['highest'] !== 2) {
    throw new RuntimeException('Badge Confirmé : nombre de jours ou réussites incorrect.');
}

$threeDays = $program->evaluate([
    ['template_slug' => 'suite-numerique', 'practice_day' => '2026-10-01', 'successful' => 4],
    ['template_slug' => 'suite-numerique', 'practice_day' => '2026-10-02', 'successful' => 5],
    ['template_slug' => 'enquete-animaux', 'practice_day' => '2026-10-03', 'successful' => 6],
]);
if ($get($threeDays, 'raisonnement')['highest'] !== 3) {
    throw new RuntimeException('Badge Expert : durée, diversité ou nombre de réussites incorrect.');
}

$onlyOneModel = $program->evaluate([
    ['template_slug' => 'bibliotheque', 'practice_day' => '2026-10-01', 'successful' => 5],
    ['template_slug' => 'bibliotheque', 'practice_day' => '2026-10-02', 'successful' => 5],
    ['template_slug' => 'bibliotheque', 'practice_day' => '2026-10-03', 'successful' => 5],
]);
if ($get($onlyOneModel, 'donnees')['highest'] !== 3
    || $get($onlyOneModel, 'donnees')['badges'][2]['requiredModels'] !== 1) {
    throw new RuntimeException('L’Expert historique de données ne doit pas être retiré après l’élargissement du catalogue.');
}

$diverseData = $program->evaluate([
    ['template_slug' => 'bibliotheque', 'practice_day' => '2026-10-01', 'successful' => 5],
    ['template_slug' => 'bibliotheque', 'practice_day' => '2026-10-02', 'successful' => 5],
    ['template_slug' => 'cp-sondage', 'practice_day' => '2026-10-03', 'successful' => 5],
]);
if ($get($diverseData, 'donnees')['highest'] !== 3) {
    throw new RuntimeException('Deux types de données distincts doivent permettre le rang Expert.');
}

$notDiverse = $program->evaluate([
    ['template_slug' => 'suite-numerique', 'practice_day' => '2026-10-01', 'successful' => 5],
    ['template_slug' => 'suite-numerique', 'practice_day' => '2026-10-02', 'successful' => 5],
    ['template_slug' => 'suite-numerique', 'practice_day' => '2026-10-03', 'successful' => 5],
]);
if ($get($notDiverse, 'raisonnement')['highest'] !== 2) {
    throw new RuntimeException('Le badge Expert doit exiger deux modèles quand ils existent.');
}

echo "OK : 4 spécialités et 3 badges successifs, seuils, jours et diversité validés.\n";

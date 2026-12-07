<?php

declare(strict_types=1);

namespace App\Exercise;

use InvalidArgumentException;

/**
 * Nouveaux défis complémentaires, par niveau scolaire, pour entretenir
 * les automatismes des tables. Le temps est calculé exclusivement côté serveur
 * depuis le début signé dans le jeton de l'exercice.
 */
final class MultiplicationChallenges
{
    private const GRADES = ['CE1','CE2','CM1','CM2','6e','5e','4e','3e','2de','1re','Tle'];
    private const CODES = ['ce1','ce2','cm1','cm2','6e','5e','4e','3e','2de','1re','tle'];

    /** Chronomètre facultatif à partir du CM2 ; CE1, CE2 et CM1 en version libre. */
    private const TIME_LIMITS = [
        'CM2' => 240, '6e' => 180, '5e' => 150, '4e' => 120, '3e' => 105,
        '2de' => 90, '1re' => 75, 'Tle' => 60,
    ];
    private const TIME_GRACE_SECONDS = 3;
    public const QUESTION_COUNT = 10;
    private const QUESTION_CODES = ['a','b','c','d','e','f','g','h','i','j'];

    /** @return array{grade:string,index:int}|null */
    public static function identify(string $slug): ?array
    {
        if (!str_starts_with($slug, 'tables-')) {
            return null;
        }
        $code = substr($slug, 7);
        $index = array_search($code, self::CODES, true);
        return $index === false ? null : ['grade' => self::GRADES[$index], 'index' => $index];
    }

    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        $items = [];
        foreach (self::GRADES as $index => $grade) {
            $slug = 'tables-'.self::CODES[$index];
            $timed = self::TIME_LIMITS[$grade] ?? 0;
            $items[$slug] = [
                'title' => $timed > 0
                    ? 'Défi chrono des tables — '.$grade
                    : 'Mission tables de multiplication — '.$grade,
                'level' => $grade,
                'badge_grades' => [$grade],
                'subject' => 'Tables de multiplication',
                'skill' => $timed > 0
                    ? 'Retrouver rapidement les produits et les facteurs des tables'
                    : 'Mémoriser et retrouver les produits des tables',
                'duration' => $timed > 0 ? 4 : 5,
                // Version 3 au CM2 : apparition du chrono signé. Les autres
                // niveaux conservent leurs jetons v2 à dix réponses.
                'version' => $grade === 'CM2' ? 3 : 2,
                'question_count' => self::QUESTION_COUNT,
                'icon' => $timed > 0 ? '⏱️' : '✖️',
                'time_limit' => $timed,
                // Hors du parcours quotidien imposé au collège et au lycée.
                'supplementary' => $timed > 0,
            ];
        }
        return $items;
    }

    public static function timeLimit(string $slug): int
    {
        $info = self::identify($slug);
        return $info === null ? 0 : (self::TIME_LIMITS[$info['grade']] ?? 0);
    }

    /** @return array<string,int> */
    public static function generate(string $slug, int $tier): array
    {
        $info = self::identify($slug);
        if ($info === null) {
            throw new InvalidArgumentException('Défi de tables inconnu.');
        }
        $tier = max(1, min(3, $tier));
        $rank = $info['index'];
        $tables = match ($info['grade']) {
            'CE1' => [2, 5, 10],
            'CE2' => [2, 3, 4, 5, 10],
            'CM1' => [2, 3, 4, 5, 6, 7, 8, 9],
            'CM2' => range(2, 12),
            default => range(6, 12),
        };
        $maxFactor = $rank <= 1 ? 10 : 12;
        $pairs = [];
        $seen = [];
        while (count($pairs) < self::QUESTION_COUNT) {
            $left = $tables[random_int(0, count($tables) - 1)];
            $right = random_int($tier === 3 ? 4 : 2, $maxFactor);
            $key = $left.'x'.$right;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $pairs[] = [$left, $right];
        }
        $parameters = ['variant' => random_int(0, 3), 'tier' => $tier];
        foreach ($pairs as $i => [$left, $right]) {
            $code = self::QUESTION_CODES[$i];
            $parameters['left'.$code] = $left;
            $parameters['right'.$code] = $right;
        }
        if (self::timeLimit($slug) > 0) {
            // Le début du chrono est signé par ExerciseToken, jamais saisi par le navigateur.
            $parameters['start'] = time();
        }
        return $parameters;
    }

    /**
     * @param array<string,int|string> $params
     * @return array{story:string,table:null,steps:list<array<string,mixed>>}
     */
    public static function build(string $slug, array $params): array
    {
        $info = self::identify($slug);
        if ($info === null) {
            throw new InvalidArgumentException('Défi de tables inconnu.');
        }
        foreach (self::QUESTION_CODES as $code) {
            foreach (['left'.$code, 'right'.$code] as $name) {
                if (!isset($params[$name]) || !is_int($params[$name])
                    || $params[$name] < 2 || $params[$name] > 12) {
                    throw new InvalidArgumentException('Facteur de multiplication invalide.');
                }
            }
        }
        if (!isset($params['variant']) || !is_int($params['variant'])
            || $params['variant'] < 0 || $params['variant'] > 3) {
            throw new InvalidArgumentException('Variante de tables invalide.');
        }
        if (self::timeLimit($slug) > 0
            && (!isset($params['start']) || !is_int($params['start']))) {
            throw new InvalidArgumentException('Chronomètre signé manquant.');
        }

        $reverse = $info['index'] >= 5; // facteurs manquants dès la 5e.
        $steps = [];
        foreach (self::QUESTION_CODES as $i => $code) {
            $left = $params['left'.$code];
            $right = $params['right'.$code];
            $product = $left * $right;
            $kind = $reverse ? ($i + $params['variant']) % 3 : 0;
            [$question, $answer, $why] = match ($kind) {
                1 => [
                    "Quel facteur manque ? ? × $right = $product",
                    $left,
                    "Car $left × $right = $product : le facteur cherché est $left.",
                ],
                2 => [
                    "Complète : $product ÷ $left = ?",
                    $right,
                    "La division retrouve un facteur : $product ÷ $left = $right.",
                ],
                default => [
                    "Calcule mentalement : $left × $right = ?",
                    $product,
                    "$left groupes de $right font $product.",
                ],
            };
            $steps[] = GradeSteps::number('table'.$code, $question, $answer, $why);
        }
        $limit = self::timeLimit($slug);
        $story = $limit > 0
            ? "Révision des tables, niveau {$info['grade']} : dix calculs ou facteurs à retrouver mentalement. "
              ."Pour obtenir les meilleures étoiles, réponds avec exactitude en moins de $limit secondes. "
              .'Le délai est vérifié sur le serveur et non sur ton appareil.'
            : "Révision des tables, niveau {$info['grade']} : dix produits à retrouver de tête. "
              .'Procède calmement et retrouve les multiplications qui te posent problème ; '
              .'la correction détaillera les produits et les facteurs. Aucun chronomètre imposé.';
        // Dix bonnes réponses valent cinq étoiles, comme un problème de logique.
        // Le Scaffolder conserve les dix questions à tous les paliers.
        return ['story' => $story, 'table' => null, 'steps' => $steps];
    }

    /**
     * Limite les étoiles au-delà du temps imparti ; conserve le détail
     * des réponses correctes et enregistre la durée pour audit.
     * @param array<string,mixed> $assessment
     * @param array<string,int|string> $params
     * @return array<string,mixed>
     */
    public static function assessTiming(array $assessment, string $slug, array $params, int $assessedAt): array
    {
        $limit = self::timeLimit($slug);
        if ($limit === 0) {
            return $assessment;
        }
        $start = $params['start'] ?? null;
        if (!is_int($start) || $start > $assessedAt + 1
            || $start < $assessedAt - 7200) {
            throw new InvalidArgumentException('Début du chronomètre invalide.');
        }
        $elapsed = max(0, $assessedAt - $start);
        $late = $elapsed > $limit + self::TIME_GRACE_SECONDS;
        $assessment['elapsed_seconds'] = $elapsed;
        $assessment['time_limit'] = $limit;
        $assessment['time_exceeded'] = $late;
        if ($late) {
            $assessment['stars'] = min(3, (int) $assessment['stars']);
        }
        return $assessment;
    }
}

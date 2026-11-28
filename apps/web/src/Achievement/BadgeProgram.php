<?php

declare(strict_types=1);

namespace App\Achievement;

use App\Exercise\ExerciseLibrary;
use App\Exercise\ProgressTracker;

/**
 * Badges derives des tentatives evaluees par le serveur :
 * aucune colonne client ne peut attribuer de badge.
 *
 * Pour chaque specialite : trois paliers cumulatifs.
 */
final class BadgeProgram
{
    private const SPECIALTIES = [
        'raisonnement' => ['title' => 'Logique et déduction', 'icon' => '🧩'],
        'calcul' => ['title' => 'Calcul et problèmes', 'icon' => '🔢'],
        'donnees' => ['title' => 'Lecture de données', 'icon' => '📊'],
        'espace' => ['title' => 'Géométrie et repérage', 'icon' => '📐'],
    ];

    // Les badges obtenus avant l'élargissement de la bibliothèque ne
    // doivent pas être perdus à cause du nombre de nouveaux modèles.
    private const LEGACY_MODEL_COUNTS = [
        'raisonnement' => 2, 'calcul' => 3, 'donnees' => 1, 'espace' => 2,
    ];

    private const LEVELS = [
        ['id' => 'decouverte', 'title' => 'Éclaireur', 'successes' => 3, 'days' => 1, 'models' => 1],
        ['id' => 'confirme', 'title' => 'Confirmé', 'successes' => 8, 'days' => 2, 'models' => 1],
        ['id' => 'expert', 'title' => 'Expert', 'successes' => 15, 'days' => 3, 'models' => 2],
    ];

    public function __construct(
        private readonly ExerciseLibrary $library,
        private readonly ProgressTracker $tracker,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $successfulRows
     *   Rows: template_slug, practice_day (YYYY-MM-DD), successful (int).
     * @return list<array<string, mixed>>
     */
    public function evaluate(array $successfulRows): array
    {
        $modelCounts = array_fill_keys(array_keys(self::SPECIALTIES), 0);
        foreach (array_keys($this->library->all()) as $slug) {
            $group = $this->tracker->groupFor($slug);
            if ($group !== null && isset($modelCounts[$group])) {
                ++$modelCounts[$group];
            }
        }

        $counters = [];
        foreach (self::SPECIALTIES as $group => $definition) {
            $counters[$group] = ['successes' => 0, 'days' => [], 'models' => []];
        }

        foreach ($successfulRows as $row) {
            $slug = $row['template_slug'] ?? null;
            $day = $row['practice_day'] ?? null;
            $number = $row['successful'] ?? null;
            if (!is_string($slug) || !is_string($day)
                || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day)
                || !is_numeric($number) || (int) $number <= 0) {
                continue;
            }

            $group = $this->tracker->groupFor($slug);
            if ($group === null || !isset($counters[$group])) {
                continue;
            }

            $counters[$group]['successes'] += (int) $number;
            $counters[$group]['days'][$day] = true;
            $counters[$group]['models'][$slug] = true;
        }

        $specialties = [];
        foreach (self::SPECIALTIES as $group => $definition) {
            $count = $counters[$group]['successes'];
            $days = count($counters[$group]['days']);
            $models = count($counters[$group]['models']);
            $badges = [];
            $highest = 0;

            foreach (self::LEVELS as $index => $level) {
                $requiredModels = min(
                    $level['models'],
                    max(1, min($modelCounts[$group], self::LEGACY_MODEL_COUNTS[$group])),
                );
                $earned = $count >= $level['successes']
                    && $days >= $level['days']
                    && $models >= $requiredModels;

                if ($earned) {
                    $highest = $index + 1;
                }

                $badges[] = [
                    'id' => $group . '-' . $level['id'],
                    'title' => $level['title'],
                    'rank' => $index + 1,
                    'earned' => $earned,
                    'requiredSuccesses' => $level['successes'],
                    'requiredDays' => $level['days'],
                    'requiredModels' => $requiredModels,
                    'remainingSuccesses' => max(0, $level['successes'] - $count),
                    'remainingDays' => max(0, $level['days'] - $days),
                    'remainingModels' => max(0, $requiredModels - $models),
                ];
            }

            $specialties[] = [
                'code' => $group,
                'title' => $definition['title'],
                'icon' => $definition['icon'],
                'successes' => $count,
                'days' => $days,
                'models' => $models,
                'highest' => $highest,
                'badges' => $badges,
            ];
        }

        return $specialties;
    }
}

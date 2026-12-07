<?php

declare(strict_types=1);

namespace App\Exercise;

use InvalidArgumentException;

/**
 * Un mini-parcours par jour, sans série punitive ni nouvelle table.
 * Quatre familles différentes ; choix déterministes par date et profil.
 * Le succès reste décidé par les tentatives enregistrées, pas par ce plan.
 */
final class DailyPathPlanner
{
    private const GROUPS = [
        'raisonnement' => ['title' => 'Déduire', 'icon' => '🧩'],
        'calcul' => ['title' => 'Calculer', 'icon' => '🔢'],
        'donnees' => ['title' => 'Observer', 'icon' => '📊'],
        'espace' => ['title' => 'Explorer', 'icon' => '📐'],
    ];

    public function __construct(
        private readonly ExerciseLibrary $library,
        private readonly ProgressTracker $progress,
    ) {
    }

    /**
     * @param array<string,mixed> $snapshot Résumé fourni uniquement pour le profil autorisé.
     * @return array{grade:string,date:string,personal:bool,done:int,total:int,
     *   slots:list<array<string,mixed>>,next:array<string,mixed>|null}
     */
    public function create(
        string $grade,
        array $snapshot,
        string $date,
        int $learnerSeed = 0,
    ): array {
        if (!in_array($grade, GradeChallengeCatalog::GRADES, true)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
            || !checkdate((int) substr($date, 5, 2),
                (int) substr($date, 8, 2), (int) substr($date, 0, 4))
            || $learnerSeed < 0) {
            throw new InvalidArgumentException('Date ou niveau scolaire invalide.');
        }

        $offered = [];
        foreach ($this->library->all() as $slug => $metadata) {
            if ($metadata['supplementary'] ?? false) {
                continue; // Les révisions chronométrées restent un choix de l'élève.
            }
            $grades = $metadata['badge_grades'] ?? null;
            if (!is_array($grades)) {
                $grades = preg_split('/[–—-]/u', (string) ($metadata['level'] ?? ''));
            }
            if (!is_array($grades) || !in_array($grade, array_map('trim', $grades), true)) {
                continue;
            }

            $group = $this->progress->groupFor($slug);
            if ($group === null || !isset(self::GROUPS[$group])) {
                continue;
            }
            $stats = $this->statsFor($snapshot, $slug, $grade);
            $offered[$group][] = [
                'slug' => $slug,
                'title' => (string) $metadata['title'],
                'icon' => (string) ($metadata['icon'] ?? '🧩'),
                'duration' => (int) ($metadata['duration'] ?? 8),
                'group' => $group,
                'attempts' => $stats['attempts'],
                'today' => $stats['today'],
                'last7' => $stats['last7'],
                'last30' => $stats['last30'],
                'last_stars' => $stats['latest_stars'],
                'difficulties' => $stats['difficulties'],
                'successes' => $stats['successes'],
                'tier' => (int) ($snapshot['groups'][$group]['tier'] ?? 1),
            ];
        }

        $slots = [];
        foreach (self::GROUPS as $group => $info) {
            $candidates = $offered[$group] ?? [];
            if ($candidates === []) {
                continue;
            }
            usort($candidates, function (array $a, array $b) use ($date, $learnerSeed): int {
                return $this->priority($a, $date, $learnerSeed)
                    <=> $this->priority($b, $date, $learnerSeed);
            });
            $chosen = $candidates[0];

            // Une activité déjà achevée aujourd'hui compte pour la spécialité,
            // même si elle n'était pas sur la fiche au début de la séance.
            $done = $chosen['today'] > 0;
            $review = $chosen['last_stars'] !== null && $chosen['last_stars'] <= 3
                && $chosen['attempts'] >= 2;

            $chosen['done'] = $done;
            $chosen['label'] = $info['title'];
            $chosen['group_icon'] = $info['icon'];
            $chosen['reason'] = $done ? 'Travaillé aujourd’hui'
                : ($review ? 'À consolider'
                : ($chosen['attempts'] === 0 ? 'Nouveau défi'
                : ($chosen['last7'] > 0 ? 'Varier ses méthodes' : 'À redécouvrir')));
            $slots[] = $chosen;
        }

        // Les spécialités moins travaillées passent en premier ; pour des
        // égalités, l'ordre change chaque jour mais reste stable à date donnée.
        usort($slots, function (array $a, array $b) use ($snapshot, $date, $learnerSeed): int {
            $countA = (int) ($snapshot['groups'][$a['group']]['last30'] ?? 0);
            $countB = (int) ($snapshot['groups'][$b['group']]['last30'] ?? 0);
            return [
                $a['done'] ? 1 : 0,
                $countA,
                $this->rotation($date, $learnerSeed, $a['group']),
            ] <=> [
                $b['done'] ? 1 : 0,
                $countB,
                $this->rotation($date, $learnerSeed, $b['group']),
            ];
        });

        $next = null;
        $done = 0;
        foreach ($slots as $slot) {
            if ($slot['done']) {
                ++$done;
            } elseif ($next === null) {
                $next = $slot;
            }
        }

        return [
            'grade' => $grade,
            'date' => $date,
            'personal' => $learnerSeed > 0,
            'done' => $done,
            'total' => count($slots),
            'slots' => $slots,
            'next' => $next,
        ];
    }

    /**
     * @param array<string,mixed> $snapshot
     * @return array{attempts:int,successes:int,difficulties:int,last7:int,last30:int,today:int,latest_stars:int|null}
     */
    private function statsFor(array $snapshot, string $slug, string $grade): array
    {
        $base = [
            'attempts' => 0, 'successes' => 0, 'difficulties' => 0,
            'last7' => 0, 'last30' => 0, 'today' => 0, 'latest_stars' => null,
        ];

        // La classe réellement signée prime. Les anciennes tentatives,
        // sans niveau signé, restent utilisables uniquement pour leur modèle.
        foreach ([$grade, ''] as $candidateGrade) {
            $stat = $snapshot['models'][$slug][$candidateGrade] ?? null;
            if (!is_array($stat)) {
                continue;
            }
            foreach (['attempts','successes','difficulties','last7','last30','today'] as $key) {
                $base[$key] += max(0, (int) ($stat[$key] ?? 0));
            }
            if ($base['latest_stars'] === null && isset($stat['latest_stars'])) {
                $base['latest_stars'] = (int) $stat['latest_stars'];
            }
        }

        return $base;
    }

    /**
     * Prioriser un travail déjà fait dans la journée pour stabiliser
     * la fiche, puis une reprise ciblée ou une découverte. Éviter les
     * modèles répétés récemment ; départager par une rotation quotidienne.
     * @param array<string,mixed> $item
     * @return array<int,int|string>
     */
    private function priority(array $item, string $date, int $learnerSeed): array
    {
        $review = $item['attempts'] >= 2
            && $item['last_stars'] !== null && $item['last_stars'] <= 3;
        return [
            $item['today'] > 0 ? 0 : 1,
            $item['today'] > 0 ? 0 : ($item['last7'] > 0 ? 1 : 0),
            $item['today'] > 0 ? 0 : ($review ? 0 : ($item['attempts'] === 0 ? 1 : 2)),
            min(1000, (int) $item['attempts']),
            $this->rotation($date, $learnerSeed, (string) $item['slug']),
        ];
    }

    private function rotation(string $date, int $seed, string $value): int
    {
        // Comparateur déterministe, sans fuite de l'ID en URL ni état partagé.
        return (int) hexdec(substr(hash('sha256', $date.'|'.$seed.'|'.$value), 0, 7));
    }
}

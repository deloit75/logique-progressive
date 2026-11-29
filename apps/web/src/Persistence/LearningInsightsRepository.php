<?php

declare(strict_types=1);

namespace App\Persistence;

use App\Exercise\ExerciseLibrary;
use App\Exercise\ProgressTracker;
use App\Infrastructure\Database\DatabaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

/**
 * Lecture agrégée, privée et sans écriture de l'historique pédagogique.
 * Les contrôleurs vérifient l'accès au profil AVANT d'appeler ce service.
 * Tous les seuils de dates sont calculés en Europe/Paris puis exprimés en UTC,
 * comme les timestamps des serveurs MariaDB de l'application.
 */
final class LearningInsightsRepository
{
    private const ZONE = 'Europe/Paris';
    private const GROUPS = [
        'raisonnement' => 'Logique et déduction',
        'calcul' => 'Calcul et problèmes',
        'donnees' => 'Données et observations',
        'espace' => 'Géométrie et repérage',
    ];

    public function __construct(
        private readonly DatabaseConnection $database,
        private readonly ExerciseLibrary $library,
        private readonly ProgressTracker $progress,
    ) {
    }

    /**
     * @return array{date:string,models:array<string,array<string,mixed>>,total:int,
     *   last7:int,last30:int,successes30:int,unique30:int,groups:array<string,array<string,mixed>>,
     *   recent:list<array<string,mixed>>}
     */
    public function forLearner(int $learnerId, ?DateTimeImmutable $now = null): array
    {
        if ($learnerId < 1) {
            throw new InvalidArgumentException('Profil élève invalide.');
        }

        $now = ($now ?? new DateTimeImmutable('now', new DateTimeZone(self::ZONE)))
            ->setTimezone(new DateTimeZone(self::ZONE));
        $today = $now->setTime(0, 0);
        $start7 = $today->modify('-6 days');
        $start30 = $today->modify('-29 days');
        $tomorrow = $today->modify('+1 day');
        $utc = new DateTimeZone('UTC');

        $bounds = [
            'start7' => $start7->setTimezone($utc)->format('Y-m-d H:i:s'),
            'start30' => $start30->setTimezone($utc)->format('Y-m-d H:i:s'),
            'today' => $today->setTimezone($utc)->format('Y-m-d H:i:s'),
            'tomorrow' => $tomorrow->setTimezone($utc)->format('Y-m-d H:i:s'),
        ];
        $pdo = $this->database->connect();
        $query = $pdo->prepare(
            "SELECT template_slug,
                    COALESCE(JSON_UNQUOTE(JSON_EXTRACT(parameters_json, '$.grade')), '') AS challenge_grade,
                    COUNT(*) AS attempts,
                    SUM(CASE WHEN stars >= 4 THEN 1 ELSE 0 END) AS successes,
                    SUM(CASE WHEN stars <= 2 THEN 1 ELSE 0 END) AS difficulties,
                    SUM(CASE WHEN assessed_at >= :start7 THEN 1 ELSE 0 END) AS last7,
                    SUM(CASE WHEN assessed_at >= :start30 THEN 1 ELSE 0 END) AS last30,
                    SUM(CASE WHEN assessed_at >= :start30success AND stars >= 4 THEN 1 ELSE 0 END) AS successes30,
                    SUM(CASE WHEN assessed_at >= :today AND assessed_at < :tomorrow THEN 1 ELSE 0 END) AS today,
                    MAX(assessed_at) AS last_at
             FROM lp_attempt
             WHERE learner_id = :learner
             GROUP BY template_slug, challenge_grade"
        );
        $query->execute([
            'learner' => $learnerId,
            'start7' => $bounds['start7'],
            'start30' => $bounds['start30'],
            'start30success' => $bounds['start30'],
            'today' => $bounds['today'],
            'tomorrow' => $bounds['tomorrow'],
        ]);

        $models = [];
        $groups = [];
        foreach (self::GROUPS as $code => $label) {
            $groups[$code] = [
                'code' => $code, 'label' => $label, 'last30' => 0, 'successes30' => 0,
                'difficulties30' => 0, 'distinct30' => 0, 'tier' => 1,
            ];
        }

        $total = 0;
        $last7 = 0;
        $last30 = 0;
        $successes30 = 0;
        $distinct30 = [];
        $groupDistinct = [];

        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $slug = (string) $row['template_slug'];
            $grade = (string) $row['challenge_grade'];
            $group = $this->progress->groupFor($slug);
            if ($group === null || !isset($groups[$group])) {
                continue;
            }

            $count = (int) $row['attempts'];
            $count30 = (int) $row['last30'];
            $success30 = (int) $row['successes30'];
            $last7Count = (int) $row['last7'];
            $total += $count;
            $last7 += $last7Count;
            $last30 += $count30;
            $successes30 += $success30;
            $groups[$group]['last30'] += $count30;
            $groups[$group]['successes30'] += $success30;
            if ($count30 > 0) {
                $distinct30[$slug] = true;
                $groupDistinct[$group][$slug] = true;
            }

            $models[$slug][$grade] = [
                'attempts' => $count,
                'successes' => (int) $row['successes'],
                'difficulties' => (int) $row['difficulties'],
                'today' => (int) $row['today'],
                'last7' => $last7Count,
                'last30' => $count30,
                'successes30' => $success30,
                'last_at' => (string) $row['last_at'],
                'latest_stars' => null,
            ];
        }

        // Les dernières notes servent seulement à orienter une reprise :
        // elles ne décident pas de la progression officielle.
        $recentQuery = $pdo->prepare(
            "SELECT template_slug, stars, difficulty_tier, assessed_at,
                    COALESCE(JSON_UNQUOTE(JSON_EXTRACT(parameters_json, '$.grade')), '') AS challenge_grade
             FROM lp_attempt
             WHERE learner_id = :learner
             ORDER BY assessed_at DESC, id DESC LIMIT 120"
        );
        $recentQuery->execute(['learner' => $learnerId]);
        $recent = [];
        foreach ($recentQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $slug = (string) $row['template_slug'];
            $grade = (string) $row['challenge_grade'];
            $stars = (int) $row['stars'];
            if (isset($models[$slug][$grade])
                && $models[$slug][$grade]['latest_stars'] === null) {
                $models[$slug][$grade]['latest_stars'] = $stars;
            }

            if (count($recent) >= 24) {
                continue;
            }
            $metadata = $this->library->find($slug);
            $recent[] = [
                'slug' => $slug,
                'title' => (string) ($metadata['title'] ?? $slug),
                'group' => $this->progress->groupFor($slug),
                'grade' => $grade !== '' ? $grade : (string) ($metadata['level'] ?? ''),
                'stars' => $stars,
                'tier' => (int) $row['difficulty_tier'],
                'at' => (string) $row['assessed_at'],
            ];
        }

        $tierQuery = $pdo->prepare(
            'SELECT group_code, difficulty_tier FROM lp_competency_progress WHERE learner_id = :learner'
        );
        $tierQuery->execute(['learner' => $learnerId]);
        foreach ($tierQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $code = (string) $row['group_code'];
            if (isset($groups[$code])) {
                $groups[$code]['tier'] = (int) $row['difficulty_tier'];
            }
        }
        foreach ($groups as $code => &$groupData) {
            $groupData['distinct30'] = count($groupDistinct[$code] ?? []);
        }
        unset($groupData);

        return [
            'date' => $today->format('Y-m-d'),
            'models' => $models,
            'total' => $total,
            'last7' => $last7,
            'last30' => $last30,
            'successes30' => $successes30,
            'unique30' => count($distinct30),
            'groups' => $groups,
            'recent' => $recent,
        ];
    }
}

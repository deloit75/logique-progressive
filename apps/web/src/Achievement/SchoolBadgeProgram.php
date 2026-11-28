<?php

declare(strict_types=1);

namespace App\Achievement;

use App\Exercise\ExerciseLibrary;
use App\Exercise\ProgressTracker;
use InvalidArgumentException;

/**
 * Badges de specialite *et* de niveau scolaire.
 *
 * Le niveau d'un essai devra provenir du defi signe, pas du profil scolaire
 * actuel : conserver un badge de CM2 ne doit pas le transformer en badge 6e
 * lors d'un changement de classe.
 *
 * Le catalogue est publiable sans connexion ; les resultats individuels ne le sont pas.
 */
final class SchoolBadgeProgram
{
    private const GRADES = [
        'CP', 'CE1', 'CE2', 'CM1', 'CM2', '6e', '5e', '4e', '3e', '2de', '1re', 'Tle',
    ];

    // Nombre de modèles réellement présents avant l'extension CP–Tle.
    // Les médailles antérieures ne sont jamais retirées par le seul ajout
    // de nouveaux types de défis.
    private const LEGACY_MODEL_COUNTS = [
        'CM2' => ['raisonnement' => 1, 'calcul' => 2, 'donnees' => 1, 'espace' => 2],
        '6e' => ['raisonnement' => 1, 'calcul' => 3, 'donnees' => 1, 'espace' => 1],
    ];

    private const SPECIALTIES = [
        'raisonnement' => ['title' => 'Logique et déduction', 'icon' => '🧩'],
        'calcul' => ['title' => 'Calcul et problèmes', 'icon' => '🔢'],
        'donnees' => ['title' => 'Lecture de données', 'icon' => '📊'],
        'espace' => ['title' => 'Géométrie et repérage', 'icon' => '📐'],
    ];

    private const RANKS = [
        ['id' => 'eclaireur', 'name' => 'Éclaireur', 'successes' => 3, 'days' => 1,
            'models' => 1, 'advanced' => 0, 'tier' => 1],
        ['id' => 'confirme', 'name' => 'Confirmé', 'successes' => 8, 'days' => 2,
            'models' => 1, 'advanced' => 2, 'tier' => 2],
        ['id' => 'expert', 'name' => 'Expert', 'successes' => 15, 'days' => 3,
            'models' => 2, 'advanced' => 3, 'tier' => 3],
    ];

    public function __construct(
        private readonly ExerciseLibrary $library,
        private readonly ProgressTracker $tracker,
    ) {
    }

    /** @return list<array{grade: string, available: bool, modelCount: int}> */
    public function levels(): array
    {
        $levels = [];
        foreach (self::GRADES as $grade) {
            $models = $this->modelsByGroup($grade);
            $levels[] = [
                'grade' => $grade,
                'available' => array_sum(array_map('count', $models)) > 0,
                'modelCount' => array_sum(array_map('count', $models)),
            ];
        }

        return $levels;
    }

    public function validGrade(string $grade): bool
    {
        return in_array($grade, self::GRADES, true);
    }

    /**
     * @return array{grade: string, nextGrade: string|null, specialties: list<array<string,mixed>>}
     */
    public function catalog(string $grade): array
    {
        return $this->evaluate([], $grade);
    }

    /**
     * Les tentatives reelles devront comprendre un grade_level fige et signe
     * ainsi que la difficulte pratiquee, sans deduction depuis la classe actuelle.
     *
     * @param list<array<string,mixed>> $attempts
     *   Chaque entree : template_slug, grade_level, practice_day (YYYY-MM-DD),
     *   difficulty_tier (1..3), successful (nombre de tentatives distinctes >= 4 etoiles).
     * @return array{grade: string, nextGrade: string|null, specialties: list<array<string,mixed>>}
     */
    public function evaluate(array $attempts, string $grade): array
    {
        if (!$this->validGrade($grade)) {
            throw new InvalidArgumentException('Niveau scolaire inconnu.');
        }

        $index = array_search($grade, self::GRADES, true);
        $nextGrade = $index !== false ? (self::GRADES[$index + 1] ?? null) : null;
        $available = $this->modelsByGroup($grade);
        $nextModels = $nextGrade !== null ? $this->modelsByGroup($nextGrade) : [];
        $counts = [];

        foreach (self::SPECIALTIES as $group => $definition) {
            $counts[$group] = ['successes' => 0, 'days' => [], 'models' => [],
                'tier2' => 0, 'tier3' => 0];
        }

        foreach ($attempts as $attempt) {
            $slug = $attempt['template_slug'] ?? null;
            $attemptGrade = $attempt['grade_level'] ?? null;
            $day = $attempt['practice_day'] ?? null;
            $tier = $attempt['difficulty_tier'] ?? null;
            $quantity = $attempt['successful'] ?? null;

            if (!is_string($slug) || $attemptGrade !== $grade
                || !is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day)
                || !is_numeric($tier) || !in_array((int) $tier, [1, 2, 3], true)
                || !is_numeric($quantity) || (int) $quantity <= 0) {
                continue;
            }

            $group = $this->tracker->groupFor($slug);
            if ($group === null || !in_array($slug, $available[$group] ?? [], true)) {
                // A model marked only CM2 cannot award a 6e badge.
                continue;
            }

            $counts[$group]['successes'] += (int) $quantity;
            $counts[$group]['days'][$day] = true;
            $counts[$group]['models'][$slug] = true;
            if ((int) $tier >= 2) {
                $counts[$group]['tier2'] += (int) $quantity;
            }
            if ((int) $tier === 3) {
                $counts[$group]['tier3'] += (int) $quantity;
            }
        }

        $specialties = [];
        foreach (self::SPECIALTIES as $group => $definition) {
            $modelCount = count($available[$group]);
            $data = $counts[$group];
            $days = count($data['days']);
            $variety = count($data['models']);
            $badges = [];
            $highest = 0;

            foreach (self::RANKS as $i => $rank) {
                $legacyCount = self::LEGACY_MODEL_COUNTS[$grade][$group] ?? $modelCount;
                $requiredModels = min($rank['models'], $modelCount, $legacyCount);
                $advanced = $rank['tier'] === 3 ? $data['tier3'] : $data['tier2'];
                $earned = $modelCount > 0
                    && $data['successes'] >= $rank['successes']
                    && $days >= $rank['days']
                    && $variety >= $requiredModels
                    && $advanced >= $rank['advanced'];
                if ($earned) {
                    $highest = $i + 1;
                }

                $badges[] = [
                    'id' => $grade . '-' . $group . '-' . $rank['id'],
                    'name' => $rank['name'],
                    'rank' => $i + 1,
                    'earned' => $earned,
                    'successes' => $rank['successes'],
                    'days' => $rank['days'],
                    'models' => $requiredModels,
                    'advanced' => $rank['advanced'],
                    'tier' => $rank['tier'],
                    'remainingSuccesses' => max(0, $rank['successes'] - $data['successes']),
                    'remainingDays' => max(0, $rank['days'] - $days),
                    'remainingModels' => max(0, $requiredModels - $variety),
                    'remainingAdvanced' => max(0, $rank['advanced'] - $advanced),
                ];
            }

            $specialties[] = [
                'code' => $group,
                'title' => $definition['title'],
                'icon' => $definition['icon'],
                'available' => $modelCount > 0,
                'modelCount' => $modelCount,
                'highest' => $highest,
                'successes' => $data['successes'],
                'days' => $days,
                'badges' => $badges,
                // On peut tenter un niveau superieur, sans promotion obligatoire.
                'nextLevelAvailable' => $nextGrade !== null
                    && count($nextModels[$group] ?? []) > 0,
                'suggestNextLevel' => $highest === 3
                    && $nextGrade !== null
                    && count($nextModels[$group] ?? []) > 0,
            ];
        }

        return ['grade' => $grade, 'nextGrade' => $nextGrade, 'specialties' => $specialties];
    }

    /** @return array<string,list<string>> */
    private function modelsByGroup(string $grade): array
    {
        $groups = array_fill_keys(array_keys(self::SPECIALTIES), []);
        foreach ($this->library->all() as $slug => $metadata) {
            // Les anciens modeles portent une etiquette unique ou un intervalle
            // explicite CM2–6e. Toute future extension devra fournir une
            // liste de niveaux autorises dans la metadata du modele.
            $grades = $metadata['badge_grades'] ?? null;
            if (!is_array($grades)) {
                $grades = preg_split('/[–—-]/u', (string) ($metadata['level'] ?? ''));
            }
            if (!is_array($grades) || !in_array($grade, array_map('trim', $grades), true)) {
                continue;
            }

            $group = $this->tracker->groupFor((string) $slug);
            if ($group !== null && isset($groups[$group])) {
                $groups[$group][] = (string) $slug;
            }
        }

        return $groups;
    }
}

<?php

declare(strict_types=1);

namespace App\Achievement;

use App\Infrastructure\Database\DatabaseConnection;
use InvalidArgumentException;
use PDO;

/**
 * Les badges scolaires viennent du niveau de défi signé dans les paramètres
 * déjà enregistrés en JSON. Aucune migration 003 n'est nécessaire.
 *
 * Le contrôleur ne doit appeler cette lecture qu'après autorisation du parent.
 */
final class SchoolBadgeRepository
{
    public function __construct(
        private readonly DatabaseConnection $database,
        private readonly SchoolBadgeProgram $program,
    ) {
    }

    /**
     * Conserver les collections des classes déjà pratiquées après passage
     * à une classe supérieure. Le catalogue ne requiert aucune table de badges.
     *
     * @return list<array<string,mixed>>
     */
    public function collectionsForLearner(int $learnerId, string $currentGrade): array
    {
        if ($learnerId < 1 || !$this->program->validGrade($currentGrade)) {
            throw new InvalidArgumentException('Élève ou niveau scolaire invalide.');
        }

        // Avec douze classes ouvertes, ne pas afficher plus de cent médailles
        // vierges : montrer la classe actuelle et les classes réellement pratiquées.
        $query = $this->database->connect()->prepare(
            "SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(parameters_json, '$.grade')) AS practiced
             FROM lp_attempt
             WHERE learner_id = :learner_id
               AND JSON_EXTRACT(parameters_json, '$.grade') IS NOT NULL"
        );
        $query->execute(['learner_id' => $learnerId]);
        $practiced = array_fill_keys(array_filter(
            $query->fetchAll(PDO::FETCH_COLUMN),
            static fn (mixed $grade): bool => is_string($grade) && $grade !== '',
        ), true);
        $practiced[$currentGrade] = true;

        $grades = [];
        foreach ($this->program->levels() as $item) {
            if (isset($practiced[$item['grade']])) {
                $grades[] = $item['grade'];
            }
        }

        return array_map(
            fn (string $grade): array => $this->forLearner($learnerId, $grade),
            $grades,
        );
    }

    /** @return array<string,mixed> */
    public function forLearner(int $learnerId, string $grade): array
    {
        if ($learnerId < 1 || !$this->program->validGrade($grade)) {
            throw new InvalidArgumentException('Élève ou niveau scolaire invalide.');
        }

        $statement = $this->database->connect()->prepare(
            "SELECT template_slug,
                    JSON_UNQUOTE(JSON_EXTRACT(parameters_json, '$.grade')) AS grade_level,
                    difficulty_tier,
                    DATE(assessed_at) AS practice_day,
                    COUNT(*) AS successful
             FROM lp_attempt
             WHERE learner_id = :learner_id
               AND stars >= 4
               AND JSON_UNQUOTE(JSON_EXTRACT(parameters_json, '$.grade')) = :grade
             GROUP BY template_slug, grade_level, difficulty_tier, DATE(assessed_at)"
        );
        $statement->execute(['learner_id' => $learnerId, 'grade' => $grade]);

        return $this->program->evaluate($statement->fetchAll(PDO::FETCH_ASSOC), $grade);
    }
}

<?php

declare(strict_types=1);

namespace App\Achievement;

use App\Infrastructure\Database\DatabaseConnection;
use InvalidArgumentException;
use PDO;

/**
 * Lecture des badges d'un profil deja autorise par le controle d'acces.
 * Ne jamais prendre l'identifiant eleve directement d'une URL publique.
 *
 * Les badges sont derives de l'historique durable et recalcules a la demande,
 * sans nouvelle table ni droit de modification du schema.
 */
final class BadgeRepository
{
    public function __construct(
        private readonly DatabaseConnection $database,
        private readonly BadgeProgram $program,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function forLearner(int $learnerId): array
    {
        if ($learnerId < 1) {
            throw new InvalidArgumentException('Profil élève invalide.');
        }

        $statement = $this->database->connect()->prepare(
            'SELECT template_slug, DATE(assessed_at) AS practice_day,
                    COUNT(*) AS successful
             FROM lp_attempt
             WHERE learner_id = :learner_id AND stars >= 4
             GROUP BY template_slug, DATE(assessed_at)'
        );
        $statement->execute(['learner_id' => $learnerId]);

        return $this->program->evaluate($statement->fetchAll(PDO::FETCH_ASSOC));
    }
}

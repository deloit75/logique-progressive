<?php

declare(strict_types=1);

namespace App\Persistence;

use App\Exercise\ExerciseLibrary;
use App\Exercise\MultiplicationChallenges;
use App\Exercise\ExerciseScaffolder;
use App\Exercise\ExerciseScorer;
use App\Exercise\ExerciseToken;
use App\Exercise\ProgressTracker;
use App\Infrastructure\Database\DatabaseConnection;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Historique permanent : seul un jeton verifie et recalcule cote serveur
 * peut produire une tentative. L'identite de l'eleve proviendra du controle
 * d'acces de l'application, jamais d'un champ HTML.
 *
 * Une transaction et un verrou par eleve protegent la progression contre
 * les double-soumissions et les corrections concurrentes.
 */
final class AttemptRepository
{
    public function __construct(
        private readonly DatabaseConnection $database,
        private readonly ExerciseLibrary $library,
        private readonly ExerciseToken $tokens,
        private readonly ExerciseScorer $scorer,
        private readonly ExerciseScaffolder $scaffolder,
        private readonly ProgressTracker $progress,
        private readonly ScreenTimeRepository $screenTime,
    ) {
    }

    /**
     * @param array<string, mixed> $answers
     * @return array{recorded: bool, stars: int, tier: int, earned_minutes: int, credit_reason: string}
     */
    public function record(int $learnerId, string $slug, string $signedToken, array $answers, ?int $assessedAt = null): array
    {
        $metadata = $this->library->find($slug);
        $group = $this->progress->groupFor($slug);
        if ($learnerId < 1 || $metadata === null || $group === null) {
            throw new InvalidArgumentException('Profil ou modèle inconnu.');
        }

        $parameters = $this->tokens->verify($signedToken, $slug, (int) $metadata['version']);
        if ($parameters === null) {
            throw new InvalidArgumentException('Exercice expiré ou signature invalide.');
        }

        $tier = (int) ($parameters['tier'] ?? 1);
        if ($tier < 1 || $tier > 3) {
            throw new InvalidArgumentException('Palier inconnu.');
        }

        // Ni les etoiles ni les explications ne viennent du navigateur.
        $exercise = $this->library->build($slug, $parameters);
        $askedSteps = $this->scaffolder->select($exercise['steps'], $tier);
        $assessment = MultiplicationChallenges::assessTiming(
            $this->scorer->grade($askedSteps, $answers),
            $slug, $parameters, $assessedAt ?? time(),
        );
        $stars = (int) $assessment['stars'];
        $hash = hash('sha256', $signedToken);

        $db = $this->database->connect();
        $ownTransaction = !$db->inTransaction();
        if ($ownTransaction) {
            $db->beginTransaction();
        }

        try {
            // Le verrou sur le profil serialise toutes ses tentatives.
            $lock = $db->prepare('SELECT id FROM lp_learner WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $learnerId]);
            if ($lock->fetchColumn() === false) {
                throw new InvalidArgumentException('Profil élève inexistant.');
            }

            $previous = $db->prepare(
                'SELECT stars, difficulty_tier FROM lp_attempt
                 WHERE learner_id = :learner_id AND token_hash = :token_hash
                 FOR UPDATE'
            );
            $previous->execute(['learner_id' => $learnerId, 'token_hash' => $hash]);
            $existing = $previous->fetch(PDO::FETCH_ASSOC);
            if (is_array($existing)) {
                if ($ownTransaction) {
                    $db->commit();
                }

                return [
                    'recorded' => false,
                    'stars' => (int) $existing['stars'],
                    'tier' => (int) $existing['difficulty_tier'],
                    'earned_minutes' => 0,
                    'credit_reason' => '',
                ];
            }

            $insert = $db->prepare(
                'INSERT INTO lp_attempt
                 (learner_id, token_hash, template_slug, template_version,
                  difficulty_tier, stars, parameters_json, answers_json, assessment_json)
                 VALUES (:learner_id, :token_hash, :slug, :version, :tier, :stars,
                         :parameters, :answers, :assessment)'
            );
            $insert->execute([
                'learner_id' => $learnerId,
                'token_hash' => $hash,
                'slug' => $slug,
                'version' => $metadata['version'],
                'tier' => $tier,
                'stars' => $stars,
                'parameters' => json_encode($parameters, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'answers' => json_encode($this->sanitiseAnswers($answers, $askedSteps),
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'assessment' => json_encode($assessment, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);

            $attemptId = (int) $db->lastInsertId();
            $this->updateProgress($db, $learnerId, $group, $stars);

            // Le solde est mis à jour dans la même transaction que le score.
            // La migration 003 est optionnelle et désactivée par défaut.
            $credited = $this->screenTime->creditAttempt(
                $db, $learnerId, $attemptId, $slug, $stars, $parameters,
            );
            $earnedMinutes = (int) ($credited['minutes'] ?? 0);
            $creditReason = (string) ($credited['reason'] ?? '');

            if ($ownTransaction) {
                $db->commit();
            }

            return [
                'recorded' => true,
                'stars' => $stars,
                'tier' => $tier,
                'earned_minutes' => $earnedMinutes,
                'credit_reason' => $creditReason,
            ];
        } catch (Throwable $exception) {
            if ($ownTransaction && $db->inTransaction()) {
                $db->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentForLearner(int $learnerId, int $limit = 20): array
    {
        if ($learnerId < 1) {
            return [];
        }

        $limit = max(1, min(100, $limit));
        $statement = $this->database->connect()->prepare(
            'SELECT id, template_slug, template_version, difficulty_tier, stars, assessed_at
             FROM lp_attempt
             WHERE learner_id = :learner_id
             ORDER BY assessed_at DESC, id DESC
             LIMIT :limit'
        );
        $statement->bindValue('learner_id', $learnerId, PDO::PARAM_INT);
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string, mixed>> */
    public function progressForLearner(int $learnerId): array
    {
        if ($learnerId < 1) {
            return [];
        }

        $statement = $this->database->connect()->prepare(
            'SELECT group_code, difficulty_tier, attempts_count, best_stars
             FROM lp_competency_progress
             WHERE learner_id = :learner_id ORDER BY group_code'
        );
        $statement->execute(['learner_id' => $learnerId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Vue des mêmes paliers que la progression en session, mais reconstruite
     * depuis les tentatives persistantes d'un seul élève.
     *
     * @return array<string,mixed>
     */
    public function stateForLearner(int $learnerId): array
    {
        if ($learnerId < 1) {
            return ['count' => 0, 'groups' => [], 'byModel' => []];
        }

        $state = ['count' => 0, 'groups' => [], 'byModel' => []];
        foreach ($this->progressForLearner($learnerId) as $row) {
            $count = (int) $row['attempts_count'];
            $state['count'] += $count;
            $state['groups'][(string) $row['group_code']] = [
                'count' => $count,
                'tier' => (int) $row['difficulty_tier'],
                'best' => (int) $row['best_stars'],
            ];
        }

        $query = $this->database->connect()->prepare(
            'SELECT template_slug, COUNT(*) AS attempts_count FROM lp_attempt
             WHERE learner_id = :learner_id GROUP BY template_slug'
        );
        $query->execute(['learner_id' => $learnerId]);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $state['byModel'][(string) $row['template_slug']] = (int) $row['attempts_count'];
        }

        return $state;
    }

    /**
     * L'utilisateur ne peut pas forcer l'enregistrement de donnees arbitraires
     * ou gigantesques par une question libre.
     *
     * @param array<string, mixed> $answers
     * @param list<array<string, mixed>> $askedSteps
     * @return array<string, string>
     */
    private function sanitiseAnswers(array $answers, array $askedSteps): array
    {
        $clean = [];
        foreach ($askedSteps as $step) {
            $value = $answers[$step['id']] ?? '';
            $clean[$step['id']] = is_scalar($value)
                ? substr(trim((string) $value), 0, 60)
                : '';
        }

        return $clean;
    }

    private function updateProgress(PDO $db, int $learnerId, string $group, int $stars): void
    {
        $query = $db->prepare(
            'SELECT difficulty_tier, attempts_count, best_stars, recent_scores_json
             FROM lp_competency_progress
             WHERE learner_id = :learner_id AND group_code = :group_code FOR UPDATE'
        );
        $query->execute(['learner_id' => $learnerId, 'group_code' => $group]);
        $previous = $query->fetch(PDO::FETCH_ASSOC);

        $tier = is_array($previous) ? (int) $previous['difficulty_tier'] : 1;
        $count = is_array($previous) ? (int) $previous['attempts_count'] : 0;
        $best = is_array($previous) ? (int) $previous['best_stars'] : 0;
        $recent = is_array($previous)
            ? json_decode((string) $previous['recent_scores_json'], true, 8, JSON_THROW_ON_ERROR)
            : [];

        if (!is_array($recent)) {
            throw new RuntimeException('Historique de compétence invalide.');
        }
        $recent[] = $stars;
        $recent = array_slice($recent, -3);

        if (count($recent) === 3 && min($recent) >= 4 && $tier < 3) {
            ++$tier;
            $recent = [];
        } elseif (count($recent) === 3
            && count(array_filter($recent, static fn (int $value): bool => $value <= 2)) >= 2
            && $tier > 1) {
            --$tier;
            $recent = [];
        }

        $upsert = $db->prepare(
            'INSERT INTO lp_competency_progress
                (learner_id, group_code, difficulty_tier, attempts_count,
                 best_stars, recent_scores_json)
             VALUES (:learner_id, :group_code, :difficulty_tier,
                     :attempts_count, :best_stars, :recent_scores)
             ON DUPLICATE KEY UPDATE
                difficulty_tier = VALUES(difficulty_tier),
                attempts_count = VALUES(attempts_count),
                best_stars = VALUES(best_stars),
                recent_scores_json = VALUES(recent_scores_json)'
        );
        $upsert->execute([
            'learner_id' => $learnerId,
            'group_code' => $group,
            'difficulty_tier' => $tier,
            'attempts_count' => $count + 1,
            'best_stars' => max($best, $stars),
            'recent_scores' => json_encode($recent, JSON_THROW_ON_ERROR),
        ]);
    }
}

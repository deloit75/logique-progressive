<?php

declare(strict_types=1);

namespace App\Command;

use App\Achievement\BadgeRepository;
use App\Exercise\ExerciseLibrary;
use App\Exercise\ExerciseToken;
use App\Infrastructure\Database\DatabaseConnection;
use App\Persistence\AttemptRepository;
use App\Persistence\LearnerRepository;
use PDO;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Test explicite sur une base reelle, integralement annule par ROLLBACK.
 * Aucune donnée fictive ne doit subsister.
 */
#[AsCommand(
    name: 'app:db:verify-storage',
    description: 'Vérifier le stockage des élèves et tentatives (lecture seule par défaut)'
)]
final class VerifyStorageCommand extends Command
{
    public function __construct(
        private readonly DatabaseConnection $database,
        private readonly LearnerRepository $learners,
        private readonly AttemptRepository $attempts,
        private readonly BadgeRepository $badges,
        private readonly ExerciseLibrary $exercises,
        private readonly ExerciseToken $tokens,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'transaction-test', null, InputOption::VALUE_NONE,
            'Créer des données fictives dans une transaction intégralement annulée.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $db = null;
        $started = false;

        try {
            $db = $this->database->connect();
            $existing = $db->query(
                "SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME IN ('lp_learner','lp_attempt','lp_competency_progress')"
            )->fetchColumn();

            if ((int) $existing !== 3) {
                $io->error('Tables de stockage absentes. Aucune écriture effectuée.');

                return Command::FAILURE;
            }
            $io->success('MariaDB : tables de profils, tentatives et progression accessibles.');

            if (!$input->getOption('transaction-test')) {
                $io->note('Lecture seule. Utiliser --transaction-test pour un essai annulé.');

                return Command::SUCCESS;
            }

            $db->beginTransaction();
            $started = true;
            $name = 'Contrôle-' . bin2hex(random_bytes(6));
            $learnerId = $this->learners->create($name, '6e');
            $learner = $this->learners->find($learnerId);
            if (!is_array($learner) || $learner['display_name'] !== $name) {
                throw new \RuntimeException('Impossible de relire le profil de test.');
            }

            $slug = 'suite-numerique';
            $meta = $this->exercises->find($slug);
            if (!is_array($meta)) {
                throw new \RuntimeException('Exercice de test introuvable.');
            }

            $parameters = $this->exercises->generateParameters($slug, 1);
            $token = $this->tokens->issue($slug, (int) $meta['version'], $parameters);
            $exercise = $this->exercises->build($slug, $parameters);
            $answers = array_column($exercise['steps'], 'expected', 'id');

            $first = $this->attempts->record($learnerId, $slug, $token, $answers);
            $duplicate = $this->attempts->record($learnerId, $slug, $token, []);

            if (!$first['recorded'] || $first['stars'] !== 5
                || $duplicate['recorded'] || $duplicate['stars'] !== 5) {
                throw new \RuntimeException('Contrôle anti-doublon ou notation échoué.');
            }

            $history = $this->attempts->recentForLearner($learnerId);
            $progress = $this->attempts->progressForLearner($learnerId);
            if (count($history) !== 1 || count($progress) !== 1
                || (int) $progress[0]['attempts_count'] !== 1) {
                throw new \RuntimeException('Historique ou progression incohérents.');
            }

            // Un seul exercice reussi ne debloque pas de badge.
            $initialBadges = $this->badges->forLearner($learnerId);
            $logic = array_values(array_filter(
                $initialBadges,
                static fn (array $specialty): bool => $specialty['code'] === 'raisonnement',
            ));
            if (count($logic) !== 1 || $logic[0]['highest'] !== 0) {
                throw new \RuntimeException('Badge obtenu prématurément.');
            }

            // Deux autres instances distinctes doivent debloquer Éclaireur.
            for ($round = 0; $round < 2; ++$round) {
                $nextParameters = $this->exercises->generateParameters($slug, 1);
                $nextToken = $this->tokens->issue($slug, (int) $meta['version'], $nextParameters);
                $nextExercise = $this->exercises->build($slug, $nextParameters);
                $nextAnswers = array_column($nextExercise['steps'], 'expected', 'id');
                $awarded = $this->attempts->record($learnerId, $slug, $nextToken, $nextAnswers);
                if (!$awarded['recorded'] || $awarded['stars'] !== 5) {
                    throw new \RuntimeException('Tentative de badge non enregistrée.');
                }
            }

            $newBadges = $this->badges->forLearner($learnerId);
            $logic = array_values(array_filter(
                $newBadges,
                static fn (array $specialty): bool => $specialty['code'] === 'raisonnement',
            ));
            if (count($logic) !== 1 || $logic[0]['highest'] !== 1
                || $logic[0]['successes'] !== 3) {
                throw new \RuntimeException('Attribution du badge Éclaireur incorrecte.');
            }

            // Ne jamais laisser le mode transaction-test valider les donnees.
            $db->rollBack();
            $started = false;

            $check = $db->prepare('SELECT COUNT(*) FROM lp_learner WHERE id = :id');
            $check->execute(['id' => $learnerId]);
            if ((int) $check->fetchColumn() !== 0) {
                throw new \RuntimeException('Test annulé mais profil encore présent.');
            }

            $io->success(
                'Test validé : profil, 5 étoiles, historique, anti-doublon et badges. ' .
                'ROLLBACK confirmé, aucune donnée fictive conservée.'
            );

            return Command::SUCCESS;
        } catch (Throwable) {
            if ($started && $db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            // Ne pas diffuser les details SQL et de l'infrastructure dans les logs web.
            $io->error('Test de stockage échoué. Transaction annulée si elle était active.');

            return Command::FAILURE;
        }
    }
}

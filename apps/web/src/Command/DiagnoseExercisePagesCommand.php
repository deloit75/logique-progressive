<?php

declare(strict_types=1);

namespace App\Command;

use App\Exercise\ExerciseLibrary;
use App\Exercise\ProgressTracker;
use App\Infrastructure\Database\DatabaseConnection;
use App\Persistence\AttemptRepository;
use App\Persistence\LearningInsightsRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Diagnostic sans aucune écriture de la chaîne commune aux pages
 * /exercices et /progression. Ne divulgue aucune donnée d'élève.
 */
#[AsCommand(
    name: 'app:diagnostic:exercise-pages',
    description: 'Diagnostiquer sans écriture le catalogue et la lecture de progression'
)]
final class DiagnoseExercisePagesCommand extends Command
{
    public function __construct(
        private readonly ExerciseLibrary $library,
        private readonly ProgressTracker $progress,
        private readonly DatabaseConnection $database,
        private readonly AttemptRepository $attempts,
        private readonly LearningInsightsRepository $insights,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $catalogue = $this->library->all();
            if ($catalogue === [] || $this->progress->recommend([], $catalogue) === null) {
                $io->error('Catalogue pédagogique vide ou incohérent.');

                return Command::FAILURE;
            }
            $io->writeln('Catalogue et moteur de progression : OK.');
        } catch (Throwable $exception) {
            $io->error('Erreur pendant la construction du catalogue (type : '
                .get_debug_type($exception).').');

            return Command::FAILURE;
        }

        try {
            $db = $this->database->connect();
            foreach (['lp_learner', 'lp_attempt', 'lp_competency_progress'] as $table) {
                // Noms constants, sans saisie utilisateur. Aucun verrou ni mutation.
                $db->query('SELECT 1 FROM '.$table.' LIMIT 0');
            }
            $learnerId = $db->query('SELECT id FROM lp_learner ORDER BY id LIMIT 1')->fetchColumn();
            if ($learnerId === false) {
                // Même en l'absence de profil, vérifier les requêtes des deux pages.
                $this->attempts->stateForLearner(0);
                $io->note('Aucun profil élève : structure vérifiée, lecture individuelle non testée.');

                return Command::SUCCESS;
            }

            $state = $this->attempts->stateForLearner((int) $learnerId);
            $this->progress->overview($state);
            $this->insights->forLearner((int) $learnerId);
            $io->success('Lecture de progression et statistiques : OK (aucune écriture).');

            return Command::SUCCESS;
        } catch (Throwable $exception) {
            $io->error('Lecture MariaDB ou progression impossible (type : '
                .get_debug_type($exception).'). Voir les logs PHP/Symfony pour la cause précise.');
            $io->note('Aucune migration ni modification n’a été exécutée.');

            return Command::FAILURE;
        }
    }
}

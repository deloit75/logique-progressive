<?php

declare(strict_types=1);

namespace App\Command;

use App\Infrastructure\Database\DatabaseConnection;
use PDO;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Contrôle strictement en lecture seule avant la migration 003.
 * Une DDL MariaDB interrompue ne doit jamais être relancée sans examen.
 */
#[AsCommand(
    name: 'app:db:preflight-screen-minutes',
    description: 'Vérifier sans écriture le futur barème de minutes et la migration 003'
)]
final class PreflightScreenMinutesCommand extends Command
{
    public function __construct(private readonly DatabaseConnection $database)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $db = $this->database->connect();
            $existing = $db->query(
                "SELECT version FROM lp_schema_migration
                 WHERE version IN ('002_families_invitations','003_screen_minutes')"
            )->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('002_families_invitations', $existing, true)) {
                $io->error('Migration 002 des familles absente : ne pas lancer la migration 003.');

                return Command::FAILURE;
            }
            $tables = $db->query(
                "SELECT TABLE_NAME FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
                 ('lp_screen_rule','lp_screen_wallet','lp_screen_ledger')"
            )->fetchAll(PDO::FETCH_COLUMN);
            if (in_array('003_screen_minutes', $existing, true)) {
                if (count($tables) !== 3) {
                    $io->error('Migration 003 marquée comme appliquée, tables incomplètes.');

                    return Command::FAILURE;
                }
                $io->success('Migration 003 déjà appliquée. Barèmes disponibles.');

                return Command::SUCCESS;
            }

            if ($tables !== []) {
                $io->error('Migration 003 partiellement présente : examen DBA indispensable avant toute reprise.');

                return Command::FAILURE;
            }

            $checks = [
                'eleves' => 'SELECT COUNT(*) FROM lp_learner',
                'eleves_sans_famille' => 'SELECT COUNT(*) FROM lp_learner l
                    LEFT JOIN lp_family_learner fl ON fl.learner_id=l.id
                    WHERE fl.learner_id IS NULL',
                'parents_sans_famille' => "SELECT COUNT(*) FROM lp_account a
                    LEFT JOIN lp_family_member fm ON fm.account_id=a.id
                    WHERE a.role='guardian' AND a.enabled=1 AND fm.account_id IS NULL",
            ];
            $counts = [];
            foreach ($checks as $key => $query) {
                $counts[$key] = (int) $db->query($query)->fetchColumn();
            }

            $io->definitionList(
                ['Profils élèves' => $counts['eleves']],
                ['Élèves sans foyer' => $counts['eleves_sans_famille']],
                ['Parents actifs sans foyer' => $counts['parents_sans_famille']],
            );
            if ($counts['eleves_sans_famille'] > 0 || $counts['parents_sans_famille'] > 0) {
                $io->error('Filiation incomplète : résoudre les anomalies avant migration.');

                return Command::FAILURE;
            }
            $io->success('Préparation OK : migration 003 possible APRÈS sauvegarde DBA vérifiée.');
            $io->note('Lecture seule ; aucun barème activé et aucun crédit rétroactif.');

            return Command::SUCCESS;
        } catch (Throwable) {
            $io->error('Impossible de vérifier le schéma (ne pas lancer la migration).');

            return Command::FAILURE;
        }
    }
}

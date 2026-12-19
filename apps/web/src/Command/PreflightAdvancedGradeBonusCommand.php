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
 * Contrôle en lecture seule du DDL 006. Une migration interrompue
 * exige une intervention DBA, sans rejeu automatique de ALTER TABLE.
 */
#[AsCommand(
    name: 'app:db:preflight-advanced-grade-bonus',
    description: 'Vérifier sans écriture le schéma du bonus pour classe supérieure',
)]
final class PreflightAdvancedGradeBonusCommand extends Command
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
            $versions = $db->query(
                "SELECT version FROM lp_schema_migration
                 WHERE version IN ('004_unlimited_screen_minutes','006_advanced_grade_bonus')"
            )->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('004_unlimited_screen_minutes', $versions, true)) {
                $io->error('Migration 004 absente : ne pas lancer la migration 006.');
                return Command::FAILURE;
            }
            $applied = in_array('006_advanced_grade_bonus', $versions, true);
            $query = $db->query(
                "SELECT DATA_TYPE,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'lp_screen_rule'
                   AND COLUMN_NAME = 'advanced_grade_bonus_minutes'"
            );
            $column = $query->fetch(PDO::FETCH_ASSOC);
            if (!$applied && $column !== false) {
                $io->error('Colonne 006 déjà présente, mais marqueur absent : migration partielle possible.');
                return Command::FAILURE;
            }
            if ($applied && (
                $column === false
                || $column['DATA_TYPE'] !== 'int'
                || !str_contains(strtolower((string) $column['COLUMN_TYPE']), 'unsigned')
                || $column['IS_NULLABLE'] !== 'NO'
                || (int) $column['COLUMN_DEFAULT'] !== 0
            )) {
                $io->error('Schéma de la migration 006 incomplet : examen DBA nécessaire.');
                return Command::FAILURE;
            }
            if ($applied) {
                $io->success('Migration 006 déjà appliquée. Bonus progressif par classe disponible.');
            } else {
                $io->success('Préparation OK : migration 006 possible après sauvegarde DBA vérifiée.');
                $io->note('Lecture seule : le bonus est désactivé par défaut pour tous les élèves.');
            }
            return Command::SUCCESS;
        } catch (Throwable) {
            $io->error('Contrôle 006 impossible. Ne pas lancer la migration.');
            return Command::FAILURE;
        }
    }
}

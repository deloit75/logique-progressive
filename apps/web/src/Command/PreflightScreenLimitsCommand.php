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
 * Lecture seule avant / apres migration 004.
 * Detecte une migration SQL interrompue sans en reparer silencieusement les DDL.
 */
#[AsCommand(
    name: 'app:db:preflight-screen-limits',
    description: 'Verifier sans ecriture la migration 004 des plafonds parentaux'
)]
final class PreflightScreenLimitsCommand extends Command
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
                 WHERE version IN ('003_screen_minutes','004_unlimited_screen_minutes')"
            )->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('003_screen_minutes', $versions, true)) {
                $io->error('Migration 003 absente : ne pas lancer la migration 004.');

                return Command::FAILURE;
            }
            $applied = in_array('004_unlimited_screen_minutes', $versions, true);

            $columns = $db->query(
                "SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND ((TABLE_NAME = 'lp_screen_rule' AND COLUMN_NAME IN
                       ('minutes_3','minutes_4','minutes_5','bonus_every','bonus_minutes',
                        'daily_minutes_cap','daily_exercise_cap','balance_cap'))
                    OR (TABLE_NAME = 'lp_screen_ledger' AND COLUMN_NAME IN
                       ('amount_minutes','base_minutes','bonus_minutes')))"
            )->fetchAll(PDO::FETCH_ASSOC);
            $found = [];
            foreach ($columns as $column) {
                $found[$column['TABLE_NAME'].'.'.$column['COLUMN_NAME']] = $column['DATA_TYPE'];
            }

            $oldTypes = [
                'minutes_3' => 'tinyint', 'minutes_4' => 'tinyint',
                'minutes_5' => 'tinyint', 'bonus_every' => 'tinyint',
                'bonus_minutes' => 'tinyint', 'daily_minutes_cap' => 'smallint',
                'daily_exercise_cap' => 'tinyint', 'balance_cap' => 'smallint',
            ];
            $expected = [];
            foreach ($oldTypes as $field => $oldType) {
                $expected['lp_screen_rule.'.$field] = $applied ? 'int' : $oldType;
            }
            foreach (['amount_minutes','base_minutes','bonus_minutes'] as $field) {
                $expected['lp_screen_ledger.'.$field] = $applied ? 'int' : 'smallint';
            }
            foreach ($expected as $field => $type) {
                if (($found[$field] ?? null) !== $type) {
                    $io->error('Schema 004 incomplet ou modifie : '.$field.'. Examen DBA necessaire.');

                    return Command::FAILURE;
                }
            }

            $checks = $db->query(
                "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
                 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='lp_screen_rule'
                   AND CONSTRAINT_TYPE='CHECK'
                   AND CONSTRAINT_NAME IN
                    ('chk_screen_rule_base','chk_screen_rule_bonus','chk_screen_rule_caps')"
            )->fetchAll(PDO::FETCH_COLUMN);
            if ($applied ? count($checks) !== 0 : count($checks) !== 3) {
                $io->error('Contraintes du bareme incoherentes : migration partielle possible.');

                return Command::FAILURE;
            }

            if ($applied) {
                $io->success('Migration 004 deja appliquee. Baremes sans plafond disponibles.');
            } else {
                $io->success('Preparation OK : migration 004 possible APRES sauvegarde DBA verifiee.');
                $io->note('Lecture seule : 0 pourra signifier sans plafond apres migration.');
            }

            return Command::SUCCESS;
        } catch (Throwable) {
            $io->error('Verification du schema 004 impossible. Ne pas lancer la migration.');

            return Command::FAILURE;
        }
    }
}

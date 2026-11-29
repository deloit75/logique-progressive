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
 * Obligatoire avant le SQL 002. Lecture seule : les tables initiales ne
 * permettent pas de deduire automatiquement une famille partagee.
 */
#[AsCommand(
    name: 'app:db:preflight-invitations',
    description: 'Vérifier sans écriture la migration de parrainage et les familles existantes'
)]
final class PreflightInvitationsCommand extends Command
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
                 WHERE version IN ('001_identity_progress','002_families_invitations')"
            )->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('001_identity_progress', $existing, true)) {
                $io->error('Migration initiale non validée.');

                return Command::FAILURE;
            }
            $tables = $db->query(
                "SELECT TABLE_NAME FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
                 ('lp_family','lp_family_member','lp_family_learner','lp_guardian_invitation')"
            )->fetchAll(PDO::FETCH_COLUMN);

            if (in_array('002_families_invitations', $existing, true)) {
                if (count($tables) !== 4) {
                    $io->error('Migration marquée appliquée, mais toutes les tables ne sont pas présentes.');

                    return Command::FAILURE;
                }
                $io->success('Migration 002 déjà appliquée. Aucune modification nécessaire.');

                return Command::SUCCESS;
            }

            if ($tables !== []) {
                $io->error('Migration 002 partiellement présente : examen manuel avant toute reprise.');

                return Command::FAILURE;
            }

            $checks = [
                'parents' => "SELECT COUNT(*) FROM lp_account WHERE role = 'guardian'",
                'eleves' => "SELECT COUNT(*) FROM lp_learner",
                'eleves_sans_responsable' => "SELECT COUNT(*) FROM lp_learner l
                    LEFT JOIN lp_guardian_learner gl ON gl.learner_id = l.id
                    WHERE gl.learner_id IS NULL",
                'eleves_plusieurs_responsables' => "SELECT COUNT(*) FROM (
                    SELECT learner_id FROM lp_guardian_learner
                    GROUP BY learner_id HAVING COUNT(*) > 1
                ) shared",
                'liens_responsable_non_parent' => "SELECT COUNT(*)
                    FROM lp_guardian_learner gl
                    JOIN lp_account a ON a.id = gl.guardian_account_id
                    WHERE a.role <> 'guardian'",
            ];

            $results = [];
            foreach ($checks as $key => $query) {
                $results[$key] = (int) $db->query($query)->fetchColumn();
            }

            $io->definitionList(
                ['Comptes responsables' => $results['parents']],
                ['Profils élèves' => $results['eleves']],
                ['Profils sans responsable' => $results['eleves_sans_responsable']],
                ['Profils déjà partagés' => $results['eleves_plusieurs_responsables']],
                ['Liens vers un non-parent' => $results['liens_responsable_non_parent']],
            );

            if ($results['eleves_sans_responsable'] !== 0
                || $results['eleves_plusieurs_responsables'] !== 0
                || $results['liens_responsable_non_parent'] !== 0) {
                $io->error('Relations ambiguës ou orphelines. Aucune migration à lancer avant correction.');

                return Command::FAILURE;
            }

            $io->success('Préparation OK : migration 002 applicable après sauvegarde de la base.');
            $io->note('La commande est strictement en lecture seule et ne modifie aucun droit SQL.');

            return Command::SUCCESS;
        } catch (Throwable) {
            $io->error('Impossible de vérifier le schéma (ne pas lancer la migration).');

            return Command::FAILURE;
        }
    }
}

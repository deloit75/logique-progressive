<?php

declare(strict_types=1);

namespace App\Command;

use App\Infrastructure\Database\DatabaseConnection;
use App\Persistence\AccountRepository;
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
 * Test d'isolation des parents, mots de passe et liens enfant.
 * Toute ecriture est annulee par ROLLBACK.
 */
#[AsCommand(
    name: 'app:accounts:verify',
    description: 'Vérifier le stockage des comptes sans créer de compte permanent'
)]
final class VerifyAccountsCommand extends Command
{
    public function __construct(
        private readonly DatabaseConnection $database,
        private readonly AccountRepository $accounts,
        private readonly LearnerRepository $learners,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('transaction-test', null, InputOption::VALUE_NONE,
            'Insérer des comptes fictifs en transaction puis tout annuler.');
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
                   AND TABLE_NAME IN ('lp_account','lp_learner','lp_guardian_learner')"
            )->fetchColumn();
            if ((int) $existing !== 3) {
                $io->error('Tables de comptes manquantes.');

                return Command::FAILURE;
            }
            $io->success('MariaDB : tables de comptes, élèves et responsables accessibles.');

            if (!$input->getOption('transaction-test')) {
                $io->note('Lecture seule. Ajouter --transaction-test pour un essai annulé.');

                return Command::SUCCESS;
            }

            $db->beginTransaction();
            $started = true;
            $nonce = bin2hex(random_bytes(6));
            $login = 'test-' . $nonce;
            $password = bin2hex(random_bytes(22));
            $guardianId = $this->accounts->createGuardian(
                $login, $login . '@example.invalid', $password,
            );
            $otherGuardianId = $this->accounts->createGuardian(
                'other-' . $nonce, 'other-' . $nonce . '@example.invalid', $password,
            );

            $account = $this->accounts->findActiveByLogin($login);
            if (!is_array($account)
                || (int) $account['id'] !== $guardianId
                || $account['role'] !== 'guardian'
                || !str_starts_with((string) $account['password_hash'], '$argon2id$')
                || !$this->accounts->verifyPassword($account, $password)
                || $this->accounts->verifyPassword($account, $password . 'incorrect')) {
                throw new \RuntimeException('Contrôle de compte ou hachage échoué.');
            }

            $byLogin = $this->accounts->findActiveGuardianByIdentifier($login);
            $byEmail = $this->accounts->findActiveGuardianByIdentifier($login . '@example.invalid');
            $byId = $this->accounts->findActiveGuardianById($guardianId);
            if (!is_array($byLogin) || !is_array($byEmail) || !is_array($byId)
                || (int) $byLogin['id'] !== $guardianId
                || (int) $byEmail['id'] !== $guardianId
                || (int) $byId['id'] !== $guardianId) {
                throw new \RuntimeException('Recherche du responsable par identifiant, email ou ID invalide.');
            }

            // Une suspension doit invalider le compte, même s'il est déjà connecté.
            $deactivate = $db->prepare('UPDATE lp_account SET enabled = 0 WHERE id = :id');
            $deactivate->execute(['id' => $guardianId]);
            if ($this->accounts->findActiveGuardianById($guardianId) !== null
                || $this->accounts->findActiveGuardianByIdentifier($login) !== null) {
                throw new \RuntimeException('Le compte suspendu reste authentifiable.');
            }

            $reactivate = $db->prepare('UPDATE lp_account SET enabled = 1 WHERE id = :id');
            $reactivate->execute(['id' => $guardianId]);

            $learnerId = $this->accounts->createLearnerForGuardian(
                $guardianId, 'Profil de contrôle', '6e',
            );

            $own = $this->learners->forGuardian($guardianId);
            $others = $this->learners->forGuardian($otherGuardianId);
            if (!$this->accounts->guardianCanAccess($guardianId, $learnerId)
                || $this->accounts->guardianCanAccess($otherGuardianId, $learnerId)
                || count($own) !== 1 || count($others) !== 0
                || (int) $own[0]['id'] !== $learnerId) {
                throw new \RuntimeException('Isolation entre responsables échouée.');
            }

            // Les fiches privees ne peuvent être lues par aucun autre responsable.
            $ownProfile = $this->learners->findForGuardian($guardianId, $learnerId);
            if (!is_array($ownProfile) || $ownProfile['display_name'] !== 'Profil de contrôle'
                || $this->learners->findForGuardian($otherGuardianId, $learnerId) !== null) {
                throw new \RuntimeException('Lecture privée des profils non isolée.');
            }

            // La modification doit être interdite à une autre famille, y compris via un ID connu.
            if ($this->learners->updateForGuardian(
                $otherGuardianId, $learnerId, 'Profil usurpé', 'CM2',
            )) {
                throw new \RuntimeException('Modification illégitime de profil acceptée.');
            }
            if (!$this->learners->updateForGuardian(
                $guardianId, $learnerId, 'Profil renommé', 'CM2',
            )) {
                throw new \RuntimeException('Modification légitime de profil refusée.');
            }
            $renamed = $this->learners->findForGuardian($guardianId, $learnerId);
            if (!is_array($renamed)
                || $renamed['display_name'] !== 'Profil renommé'
                || $renamed['grade_level'] !== 'CM2') {
                throw new \RuntimeException('Mise à jour du profil incorrecte.');
            }

            $db->rollBack();
            $started = false;
            $check = $db->prepare('SELECT COUNT(*) FROM lp_account WHERE id = :id');
            $check->execute(['id' => $guardianId]);
            if ((int) $check->fetchColumn() !== 0) {
                throw new \RuntimeException('Compte factice non annulé.');
            }

            $io->success(
                'Contrôle réussi : Argon2id, connexion, suspension, ajout/modification élève et isolation. ' .
                'ROLLBACK confirmé, aucun compte fictif conservé.'
            );

            return Command::SUCCESS;
        } catch (Throwable) {
            if ($started && $db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            $io->error('Contrôle des comptes échoué. Transaction annulée si elle était active.');

            return Command::FAILURE;
        }
    }
}

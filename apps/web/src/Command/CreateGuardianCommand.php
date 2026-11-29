<?php

declare(strict_types=1);

namespace App\Command;

use App\Persistence\AccountRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Provisionnement volontaire d'un responsable par un administrateur du terminal.
 * Pas de route d'inscription et jamais de mot de passe dans la ligne de commande.
 */
#[AsCommand(
    name: 'app:accounts:create-guardian',
    description: 'Créer un compte responsable depuis le terminal (saisie masquée)'
)]
final class CreateGuardianCommand extends Command
{
    public function __construct(private readonly AccountRepository $accounts)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$input->isInteractive()) {
            $io->error('Création réservée au terminal interactif ; aucun mot de passe en argument.');

            return Command::FAILURE;
        }

        $io->title('Création contrôlée d’un compte responsable');
        $io->note('Utiliser une adresse email que vous êtes autorisé à gérer.');

        $login = $io->ask('Identifiant (3 à 40 caractères, lettres, chiffres, point, tiret)');
        $email = $io->ask('Adresse électronique du responsable');

        if (!is_string($login) || !is_string($email)) {
            $io->error('Identifiant ou adresse électronique manquant.');

            return Command::FAILURE;
        }

        $helper = $this->getHelper('question');
        $passwordQuestion = new Question('Mot de passe (saisie masquée, 12 caractères minimum) : ');
        $passwordQuestion->setHidden(true);
        $passwordQuestion->setHiddenFallback(false);

        $confirmQuestion = new Question('Confirmer le mot de passe (saisie masquée) : ');
        $confirmQuestion->setHidden(true);
        $confirmQuestion->setHiddenFallback(false);

        try {
            $password = $helper->ask($input, $output, $passwordQuestion);
            $confirmation = $helper->ask($input, $output, $confirmQuestion);

            if (!is_string($password) || strlen($password) < 12
                || !is_string($confirmation)
                || !hash_equals($password, $confirmation)) {
                $io->error('Mots de passe différents ou trop courts : aucun compte créé.');

                return Command::FAILURE;
            }

            $id = $this->accounts->createGuardian($login, $email, $password);
            $io->success(sprintf('Compte responsable créé (identifiant interne : %d).', $id));

            return Command::SUCCESS;
        } catch (Throwable) {
            // Eviter de diffuser les erreurs SQL (adresses, utilisateurs, hôtes).
            $io->error('Création impossible. Vérifier la saisie ou l’unicité de l’identifiant et de l’email.');

            return Command::FAILURE;
        }
    }
}

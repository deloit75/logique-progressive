<?php

declare(strict_types=1);

namespace App\Controller;

use App\Persistence\LearnerRepository;
use App\Persistence\StudentAccountRepository;
use App\Security\GuardianUser;
use InvalidArgumentException;
use PDOException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Throwable;

#[IsGranted('ROLE_PARENT')]
final class StudentCredentialsController extends AbstractController
{
    #[Route(
        '/famille/eleves/{learnerId}/identifiants',
        name: 'app_student_credentials',
        requirements: ['learnerId' => '[1-9][0-9]*'],
        methods: ['POST']
    )]
    public function credentials(
        int $learnerId,
        Request $request,
        LearnerRepository $learners,
        StudentAccountRepository $students,
    ): Response {
        $guardian = $this->guardian();

        if (!$this->isCsrfTokenValid(
            'student_credentials_'.$learnerId,
            (string) $request->request->get('_csrf_token', ''),
        )) {
            throw $this->createAccessDeniedException('Formulaire non autorisé.');
        }

        if ($learners->findForGuardian($guardian->getId(), $learnerId) === null) {
            throw $this->createNotFoundException('Profil introuvable.');
        }

        $login = $request->request->get('login', '');
        $password = $request->request->get('password', '');
        $confirmation = $request->request->get('confirmation', '');

        if (!is_string($login) || !is_string($password) || !is_string($confirmation)
            || strlen($password) < 12 || strlen($password) > 1024
            || !hash_equals($password, $confirmation)) {
            $this->addFlash('error', 'Vérifiez les identifiants et la confirmation du mot de passe (12 caractères minimum).');

            return $this->redirectToRoute('app_family_learner', ['learnerId' => $learnerId]);
        }

        try {
            $created = $students->createOrReset($guardian->getId(), $learnerId, $login, $password);
            $this->addFlash('success', $created
                ? 'Compte élève créé. Il peut maintenant se connecter avec son identifiant.'
                : 'Mot de passe élève remplacé et accès réactivé.');
        } catch (InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        } catch (Throwable) {
            // Les détails SQL et les valeurs des formulaires ne doivent pas apparaître.
            $this->addFlash('error', 'Impossible de modifier l’accès. Cet identifiant est peut-être déjà utilisé.');
        }

        return $this->redirectToRoute('app_family_learner', ['learnerId' => $learnerId]);
    }

    #[Route(
        '/famille/eleves/{learnerId}/compte/{operation}',
        name: 'app_student_account_status',
        requirements: [
            'learnerId' => '[1-9][0-9]*',
            'operation' => 'suspendre|reactiver',
        ],
        methods: ['POST']
    )]
    public function status(
        int $learnerId,
        string $operation,
        Request $request,
        LearnerRepository $learners,
        StudentAccountRepository $students,
    ): Response {
        $guardian = $this->guardian();

        if (!$this->isCsrfTokenValid(
            'student_status_'.$learnerId.'_'.$operation,
            (string) $request->request->get('_csrf_token', ''),
        )) {
            throw $this->createAccessDeniedException('Formulaire non autorisé.');
        }
        if ($learners->findForGuardian($guardian->getId(), $learnerId) === null) {
            throw $this->createNotFoundException('Profil introuvable.');
        }

        if ($students->setEnabled($guardian->getId(), $learnerId, $operation === 'reactiver')) {
            $this->addFlash('success', $operation === 'reactiver'
                ? 'Connexion de cet élève réactivée.'
                : 'Connexion de cet élève suspendue (ses résultats sont conservés).');
        } else {
            $this->addFlash('error', 'Aucun compte élève n’est encore associé à ce profil.');
        }

        return $this->redirectToRoute('app_family_learner', ['learnerId' => $learnerId]);
    }

    private function guardian(): GuardianUser
    {
        $user = $this->getUser();
        if (!$user instanceof GuardianUser) {
            throw $this->createAccessDeniedException('Compte responsable requis.');
        }

        return $user;
    }
}

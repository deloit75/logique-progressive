<?php

declare(strict_types=1);

namespace App\Controller;

use App\Achievement\BadgeRepository;
use App\Achievement\SchoolBadgeRepository;
use App\Persistence\AccountRepository;
use App\Persistence\FamilyRepository;
use App\Persistence\InvitationRepository;
use App\Persistence\AttemptRepository;
use App\Persistence\LearnerRepository;
use App\Persistence\LearningInsightsRepository;
use App\Persistence\StudentAccountRepository;
use App\Persistence\ScreenTimeRepository;
use App\Security\GuardianUser;
use App\Security\ActiveLearnerContext;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_PARENT')]
final class FamilyController extends AbstractController
{
    #[Route('/famille', name: 'app_family', methods: ['GET'])]
    public function index(
        Request $request,
        ActiveLearnerContext $activeLearner,
        LearnerRepository $learners,
        FamilyRepository $families,
        InvitationRepository $invitations,
    ): Response
    {
        $user = $this->guardian();

        $response = $this->render('family/index.html.twig', [
            'login' => $user->getUserIdentifier(),
            'children' => $learners->forGuardian($user->getId()),
            'activeLearner' => $activeLearner->resolve($request, $user),
            'grades' => AccountRepository::gradeLevels(),
            'familiesReady' => $families->isReady(),
            'guardians' => $families->guardians($user->getId()),
            'invitations' => $invitations->forInviter($user->getId()),
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    #[Route('/famille/eleves/ajouter', name: 'app_family_learner_create', methods: ['POST'])]
    public function create(Request $request, AccountRepository $accounts): Response
    {
        $user = $this->guardian();

        if (!$this->isCsrfTokenValid('create_learner', (string) $request->request->get('_csrf_token', ''))) {
            throw $this->createAccessDeniedException('Formulaire expiré ou non autorisé.');
        }

        $name = $request->request->get('display_name', '');
        $grade = $request->request->get('grade_level', '');
        if (!is_string($name) || !is_string($grade)) {
            $this->addFlash('error', 'Les champs du profil sont invalides.');

            return $this->redirectToRoute('app_family');
        }

        try {
            $id = $accounts->createLearnerForGuardian($user->getId(), $name, $grade);
            $this->addFlash('success', 'Profil élève créé.');

            return $this->redirectToRoute('app_family_learner', ['learnerId' => $id]);
        } catch (InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('app_family');
        }
    }

    #[Route(
        '/famille/eleves/{learnerId}',
        name: 'app_family_learner',
        requirements: ['learnerId' => '[1-9][0-9]*'],
        methods: ['GET']
    )]
    public function learner(
        int $learnerId,
        LearnerRepository $learners,
        AttemptRepository $attempts,
        BadgeRepository $badges,
        SchoolBadgeRepository $schoolBadges,
        StudentAccountRepository $studentAccounts,
        LearningInsightsRepository $insights,
        ScreenTimeRepository $screenTime,
    ): Response {
        $user = $this->guardian();
        $learner = $learners->findForGuardian($user->getId(), $learnerId);
        if ($learner === null) {
            // Le meme code HTTP est rendu pour un profil absent et un profil d'une autre famille.
            throw $this->createNotFoundException('Profil introuvable.');
        }

        $response = $this->render('family/learner.html.twig', [
            'learner' => $learner,
            'grades' => AccountRepository::gradeLevels(),
            'studentAccount' => $studentAccounts->status($user->getId(), $learnerId),
            'screenWallet' => $screenTime->statusForLearner($learnerId),
            'learningInsights' => $insights->forLearner($learnerId),
            'history' => $attempts->recentForLearner($learnerId, 20),
            'progress' => $attempts->progressForLearner($learnerId),
            'badges' => $badges->forLearner($learnerId),
            'schoolBadgeCollections' => $schoolBadges->collectionsForLearner(
                $learnerId, (string) $learner['grade_level'],
            ),
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    #[Route(
        '/famille/eleves/{learnerId}/modifier',
        name: 'app_family_learner_update',
        requirements: ['learnerId' => '[1-9][0-9]*'],
        methods: ['POST']
    )]
    public function update(
        int $learnerId,
        Request $request,
        LearnerRepository $learners,
    ): Response {
        $user = $this->guardian();

        if (!$this->isCsrfTokenValid(
            'edit_learner_'.$learnerId,
            (string) $request->request->get('_csrf_token', ''),
        )) {
            throw $this->createAccessDeniedException('Formulaire expiré ou non autorisé.');
        }

        // L'autorisation est reverifiee apres le controle CSRF.
        if ($learners->findForGuardian($user->getId(), $learnerId) === null) {
            throw $this->createNotFoundException('Profil introuvable.');
        }

        $name = $request->request->get('display_name', '');
        $grade = $request->request->get('grade_level', '');
        if (!is_string($name) || !is_string($grade)) {
            $this->addFlash('error', 'Les champs du profil sont invalides.');

            return $this->redirectToRoute('app_family_learner', ['learnerId' => $learnerId]);
        }

        try {
            if (!$learners->updateForGuardian($user->getId(), $learnerId, $name, $grade)) {
                throw $this->createNotFoundException('Profil introuvable.');
            }
            $this->addFlash('success', 'Profil élève mis à jour.');
        } catch (InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_family_learner', ['learnerId' => $learnerId]);
    }

    #[Route(
        '/famille/eleves/{learnerId}/travailler',
        name: 'app_family_learner_activate',
        requirements: ['learnerId' => '[1-9][0-9]*'],
        methods: ['POST']
    )]
    public function activate(
        int $learnerId,
        Request $request,
        ActiveLearnerContext $activeLearner,
    ): Response {
        $user = $this->guardian();

        if (!$this->isCsrfTokenValid(
            'activate_learner_'.$learnerId,
            (string) $request->request->get('_csrf_token', ''),
        )) {
            throw $this->createAccessDeniedException('Formulaire non autorisé.');
        }

        if (!$activeLearner->select($request, $user, $learnerId)) {
            throw $this->createNotFoundException('Profil introuvable.');
        }

        return $this->redirectToRoute('exercise_catalog');
    }

    #[Route('/famille/eleves/arreter', name: 'app_family_learner_stop', methods: ['POST'])]
    public function stop(Request $request, ActiveLearnerContext $activeLearner): Response
    {
        $this->guardian();
        if (!$this->isCsrfTokenValid(
            'stop_learner',
            (string) $request->request->get('_csrf_token', ''),
        )) {
            throw $this->createAccessDeniedException('Formulaire non autorisé.');
        }

        $activeLearner->clear($request);

        return $this->redirectToRoute('app_family');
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

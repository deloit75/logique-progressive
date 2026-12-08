<?php

declare(strict_types=1);

namespace App\Controller;

use App\Achievement\BadgeRepository;
use App\Achievement\SchoolBadgeRepository;
use App\Persistence\AttemptRepository;
use App\Persistence\LearnerRepository;
use App\Persistence\LearningInsightsRepository;
use App\Persistence\ScreenTimeRepository;
use App\Security\StudentUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ELEVE')]
final class StudentController extends AbstractController
{
    #[Route('/eleve', name: 'app_student_dashboard', methods: ['GET'])]
    public function index(
        LearnerRepository $learners,
        AttemptRepository $attempts,
        BadgeRepository $badges,
        SchoolBadgeRepository $schoolBadges,
        LearningInsightsRepository $insights,
        ScreenTimeRepository $screenTime,
        \App\Persistence\ScreenGuardRepository $sg,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof StudentUser) {
            throw $this->createAccessDeniedException('Compte élève requis.');
        }

        $profile = $learners->findForAccount($user->getId());
        if ($profile === null || (int) $profile['id'] !== $user->getLearnerId()) {
            throw $this->createAccessDeniedException('Profil élève non disponible.');
        }

        $id = (int) $profile['id'];
        $response = $this->render('student/dashboard.html.twig', [
            'learner' => $profile,
            'sg' => $sg->studentStatus($id),
            'sgRequestId' => bin2hex(random_bytes(16)),
            'progress' => $attempts->progressForLearner($id),
            'learningInsights' => $insights->forLearner($id),
            'screenWallet' => $screenTime->statusForLearner($id),
            'history' => $attempts->recentForLearner($id, 10),
            'badges' => $badges->forLearner($id),
            'schoolCollections' => $schoolBadges->collectionsForLearner(
                $id, (string) $profile['grade_level'],
            ),
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}

<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exercise\DailyPathPlanner;
use App\Exercise\GradeChallengeCatalog;
use App\Persistence\LearningInsightsRepository;
use App\Security\ActiveLearnerContext;
use App\Security\GuardianUser;
use App\Security\StudentUser;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Le parcours ne prend jamais d'identifiant d'élève dans une URL :
 * le compte ou la sélection familiale autorisée définissent le profil.
 */
final class DailyPathController extends AbstractController
{
    #[Route('/parcours', name: 'exercise_daily', methods: ['GET'])]
    public function daily(
        Request $request,
        ActiveLearnerContext $activeLearner,
        LearningInsightsRepository $insights,
        DailyPathPlanner $planner,
    ): Response {
        $learner = $activeLearner->resolve($request, $this->practitioner());
        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Paris'));
        $date = $now->format('Y-m-d');

        $grade = $learner !== null ? (string) $learner['grade_level'] : '6e';
        if ($learner === null) {
            $requested = $request->query->get('niveau');
            if (is_string($requested) && in_array($requested, GradeChallengeCatalog::GRADES, true)) {
                $grade = $requested;
            }
        }

        $snapshot = $learner !== null
            ? $insights->forLearner((int) $learner['id'], $now)
            : ['models' => [], 'groups' => []];

        $plan = $planner->create(
            $grade, $snapshot, $date,
            $learner !== null ? (int) $learner['id'] : 0,
        );

        $response = $this->render('exercise/daily.html.twig', [
            'plan' => $plan,
            'learner' => $learner,
            'studentMode' => $this->getUser() instanceof StudentUser,
            'gradeLevels' => GradeChallengeCatalog::GRADES,
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    #[Route('/historique', name: 'exercise_history', methods: ['GET'])]
    public function history(
        Request $request,
        ActiveLearnerContext $activeLearner,
        LearningInsightsRepository $insights,
    ): Response {
        $learner = $activeLearner->resolve($request, $this->practitioner());
        $snapshot = $learner !== null
            ? $insights->forLearner((int) $learner['id'])
            : null;

        $response = $this->render('exercise/history.html.twig', [
            'learner' => $learner,
            'insights' => $snapshot,
            'studentMode' => $this->getUser() instanceof StudentUser,
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    private function practitioner(): GuardianUser|StudentUser|null
    {
        $user = $this->getUser();

        return $user instanceof GuardianUser || $user instanceof StudentUser
            ? $user : null;
    }
}

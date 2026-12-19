<?php

declare(strict_types=1);

namespace App\Controller;

use App\Persistence\LearnerRepository;
use App\Persistence\ScreenGuardRepository;
use App\Persistence\ScreenTimeRepository;
use App\Security\GuardianUser;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Les barèmes et les dépenses sont exclusivement pilotés par un parent autorisé. */
#[IsGranted('ROLE_PARENT')]
final class ScreenMinutesController extends AbstractController
{
    #[Route(
        '/famille/eleves/{learnerId}/minutes',
        name: 'app_family_screen_minutes',
        requirements: ['learnerId' => '[1-9][0-9]*'],
        methods: ['GET']
    )]
    public function index(
        int $learnerId,
        LearnerRepository $learners,
        ScreenTimeRepository $screen,
        ScreenGuardRepository $screenGuard,
    ): Response {
        $learner = $this->allowedLearner($learners, $learnerId);
        $response = $this->render('family/screen_minutes.html.twig', [
            'learner' => $learner,
            'screen' => $screen->statusForLearner($learnerId),
            'screenGuardReady' => $screenGuard->ready(),
            'screenGuard' => $screenGuard->ready()
                ? $screenGuard->transferOverviewForLearner($learnerId) : null,
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    #[Route(
        '/famille/eleves/{learnerId}/minutes/bareme',
        name: 'app_family_screen_rules',
        requirements: ['learnerId' => '[1-9][0-9]*'],
        methods: ['POST']
    )]
    public function configure(
        int $learnerId,
        Request $request,
        LearnerRepository $learners,
        ScreenTimeRepository $screen,
    ): Response {
        $this->allowedLearner($learners, $learnerId);
        if (!$this->isCsrfTokenValid(
            'screen_rules_'.$learnerId,
            (string) $request->request->get('_csrf_token', ''),
        )) {
            throw $this->createAccessDeniedException('Formulaire non autorisé.');
        }

        try {
            $input = $request->request->all();
            $rule = [];
            foreach ([
                'minutes_3', 'minutes_4', 'minutes_5', 'bonus_every',
                'bonus_minutes', 'advanced_grade_bonus_minutes',
                'daily_minutes_cap',
            ] as $field) {
                $value = $input[$field] ?? null;
                if (!is_string($value) || !preg_match('/^\d{1,10}$/D', $value)) {
                    throw new InvalidArgumentException('Valeur numérique incorrecte : '.$field);
                }
                $rule[$field] = (int) $value;
            }
            // Colonnes héritées du schéma 003, sans limite effective.
            // Le parent n'a pas à remplir ces champs.
            $rule['daily_exercise_cap'] = 0;
            $rule['balance_cap'] = 0;
            $rule['enabled'] = ($input['enabled'] ?? null) === '1';
            $rule['allow_lower_grades'] = ($input['allow_lower_grades'] ?? null) === '1';

            $screen->configureForGuardian($this->guardian()->getId(), $learnerId, $rule);
            $this->addFlash('success', 'Barème enregistré pour cet élève, sans effet rétroactif.');
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_family_screen_minutes', ['learnerId' => $learnerId]);
    }

    #[Route(
        '/famille/eleves/{learnerId}/minutes/utiliser',
        name: 'app_family_screen_spend',
        requirements: ['learnerId' => '[1-9][0-9]*'],
        methods: ['POST']
    )]
    public function spend(
        int $learnerId,
        Request $request,
        LearnerRepository $learners,
        ScreenTimeRepository $screen,
    ): Response {
        $this->allowedLearner($learners, $learnerId);
        if (!$this->isCsrfTokenValid(
            'screen_spend_'.$learnerId,
            (string) $request->request->get('_csrf_token', ''),
        )) {
            throw $this->createAccessDeniedException('Formulaire non autorisé.');
        }

        $raw = $request->request->get('minutes');
        $note = $request->request->get('note', '');
        if (!is_string($raw) || !preg_match('/^[1-9][0-9]{0,9}$/D', $raw)
            || !is_string($note)) {
            $this->addFlash('error', 'Indiquer un nombre de minutes et un motif valides.');

            return $this->redirectToRoute('app_family_screen_minutes', ['learnerId' => $learnerId]);
        }
        try {
            $balance = $screen->spendForGuardian(
                $this->guardian()->getId(), $learnerId, (int) $raw, $note,
            );
            $this->addFlash('success', 'Minutes utilisées enregistrées. Nouveau solde : '.$balance.' min.');
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_family_screen_minutes', ['learnerId' => $learnerId]);
    }

    /** @return array<string,mixed> */
    private function allowedLearner(LearnerRepository $learners, int $learnerId): array
    {
        $learner = $learners->findForGuardian($this->guardian()->getId(), $learnerId);
        if ($learner === null) {
            throw $this->createNotFoundException('Profil introuvable.');
        }

        return $learner;
    }

    private function guardian(): GuardianUser
    {
        $user = $this->getUser();
        if (!$user instanceof GuardianUser) {
            throw $this->createAccessDeniedException('Compte parent requis.');
        }

        return $user;
    }
}

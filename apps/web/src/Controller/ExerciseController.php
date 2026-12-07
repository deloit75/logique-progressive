<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exercise\ExerciseLibrary;
use App\Exercise\MultiplicationChallenges;
use App\Exercise\GradeChallengeCatalog;
use App\Exercise\ExerciseGradeResolver;
use App\Persistence\AttemptRepository;
use App\Persistence\LearningInsightsRepository;
use App\Security\ActiveLearnerContext;
use App\Security\GuardianUser;
use App\Security\StudentUser;
use Throwable;
use App\Exercise\ExerciseScorer;
use App\Exercise\ExerciseScaffolder;
use App\Exercise\ExerciseToken;
use App\Exercise\ProgressTracker;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ExerciseController extends AbstractController
{
    #[Route('/exercices', name: 'exercise_catalog', methods: ['GET'])]
    public function catalog(
        Request $request,
        ExerciseLibrary $library,
        ProgressTracker $progress,
        ActiveLearnerContext $activeLearner,
        AttemptRepository $attempts,
        LearningInsightsRepository $insights,
    ): Response {
        $contextUnavailable = false;
        try {
            $learner = $activeLearner->resolve($request, $this->practitioner());
        } catch (Throwable $exception) {
            error_log('[Logique Progressive] Consultation, résolution du profil : '.$exception->getMessage());
            $contextUnavailable = true;
            $learner = null;
        }
        $grades = GradeChallengeCatalog::GRADES;
        $validLevels = array_map('strtolower', $grades);
        $fallback = $learner !== null ? strtolower((string) $learner['grade_level']) : '6e';
        $requested = $request->query->all()['niveau'] ?? $fallback;
        $level = is_string($requested)
            && ($requested === 'tous' || in_array(strtolower($requested), $validLevels, true))
            ? strtolower($requested)
            : $fallback;

        $all = $library->all();
        $exercises = $this->forGrade($all, $level);

        $stored = $request->getSession()->get(ProgressTracker::SESSION_KEY, []);
        $progressUnavailable = $contextUnavailable;
        $insightsUnavailable = $contextUnavailable;
        $state = is_array($stored) ? $stored : [];
        if ($learner !== null) {
            try {
                $state = $attempts->stateForLearner((int) $learner['id']);
            } catch (Throwable $exception) {
                // Ne pas empêcher de choisir un défi si l'historique est indisponible.
                // Ne jamais présenter le repli vide comme une progression réelle.
                error_log('[Logique Progressive] Catalogue, lecture de progression : '.$exception->getMessage());
                $progressUnavailable = true;
                $insightsUnavailable = true;
                $state = [];
            }
        }
        $suggestedSlug = $progress->recommend($state, $exercises);
        $modelStates = [];
        if ($learner !== null && !$progressUnavailable) {
            try {
                $snapshot = $insights->forLearner((int) $learner['id']);
            } catch (Throwable $exception) {
                error_log('[Logique Progressive] Catalogue, lecture des statistiques : '.$exception->getMessage());
                $insightsUnavailable = true;
                $snapshot = ['models' => []];
            }
            $gradeFilter = null;
            foreach ($grades as $grade) {
                if (strtolower($grade) === $level) {
                    $gradeFilter = $grade;
                    break;
                }
            }

            foreach ($exercises as $slug => $_metadata) {
                $statistics = $snapshot['models'][$slug] ?? [];
                $count = 0;
                $successes = 0;
                $lastStars = null;
                $latestAt = '';
                foreach ($statistics as $grade => $stat) {
                    if ($gradeFilter !== null && $grade !== '' && $grade !== $gradeFilter) {
                        continue;
                    }
                    $count += (int) $stat['attempts'];
                    $successes += (int) $stat['successes'];
                    if ($stat['latest_stars'] !== null && (string) $stat['last_at'] >= $latestAt) {
                        $lastStars = (int) $stat['latest_stars'];
                        $latestAt = (string) $stat['last_at'];
                    }
                }
                $review = $count >= 2 && $lastStars !== null && $lastStars <= 3;
                $modelStates[$slug] = [
                    'state' => $count === 0 ? 'new' : ($review ? 'review' : ($successes > 0 ? 'success' : 'tried')),
                    'label' => $count === 0 ? 'Nouveau'
                        : ($review ? 'À consolider' : ($successes > 0 ? 'Déjà réussi' : 'Déjà essayé')),
                ];
            }
        }

        return $this->render('exercise/catalog.html.twig', [
            'exercises' => $exercises,
            'modelStates' => $modelStates,
            'selectedLevel' => $level,
            'gradeLevels' => $grades,
            'visibleCount' => count($exercises),
            'progress' => $progress->overview($state),
            'progressUnavailable' => $progressUnavailable,
            'insightsUnavailable' => $insightsUnavailable,
            'contextUnavailable' => $contextUnavailable,
            'suggestedSlug' => $suggestedSlug,
            'suggested' => $suggestedSlug === null ? null : $all[$suggestedSlug],
            'activeLearner' => $learner,
            'studentMode' => $this->getUser() instanceof StudentUser,
        ]);
    }

    #[Route('/progression', name: 'exercise_progress', methods: ['GET'])]
    public function progress(
        Request $request,
        ExerciseLibrary $library,
        ProgressTracker $tracker,
        ActiveLearnerContext $activeLearner,
        AttemptRepository $attempts,
    ): Response {
        $contextUnavailable = false;
        try {
            $learner = $activeLearner->resolve($request, $this->practitioner());
        } catch (Throwable $exception) {
            error_log('[Logique Progressive] Consultation, résolution du profil : '.$exception->getMessage());
            $contextUnavailable = true;
            $learner = null;
        }
        $stored = $request->getSession()->get(ProgressTracker::SESSION_KEY, []);
        $progressUnavailable = $contextUnavailable;
        $state = is_array($stored) ? $stored : [];
        if ($learner !== null) {
            try {
                $state = $attempts->stateForLearner((int) $learner['id']);
            } catch (Throwable $exception) {
                error_log('[Logique Progressive] Page progression, lecture : '.$exception->getMessage());
                $progressUnavailable = true;
                $state = [];
            }
        }
        $all = $library->all();
        $grade = $learner !== null ? strtolower((string) $learner['grade_level']) : '6e';
        $suggestedSlug = $tracker->recommend($state, $this->forGrade($all, $grade));

        return $this->render('exercise/progress.html.twig', [
            'progress' => $tracker->overview($state),
            'progressUnavailable' => $progressUnavailable,
            'contextUnavailable' => $contextUnavailable,
            'suggestedSlug' => $suggestedSlug,
            'suggested' => $suggestedSlug === null ? null : $all[$suggestedSlug],
            'activeLearner' => $learner,
            'studentMode' => $this->getUser() instanceof StudentUser,
        ]);
    }

    #[Route('/exercices/atelier/{slug}', name: 'exercise_play', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET', 'POST'])]
    public function play(
        string $slug,
        Request $request,
        ExerciseLibrary $library,
        ExerciseToken $tokens,
        ExerciseScorer $scorer,
        ExerciseScaffolder $scaffolder,
        ProgressTracker $progress,
        ExerciseGradeResolver $gradeResolver,
        ActiveLearnerContext $activeLearner,
        AttemptRepository $attempts,
    ): Response {
        $metadata = $library->find($slug);
        if ($metadata === null) {
            throw $this->createNotFoundException('Exercice inconnu.');
        }

        $session = $request->getSession();
        $stored = $session->get(ProgressTracker::SESSION_KEY, []);
        $learner = $activeLearner->resolve($request, $this->practitioner());
        $learnerId = $learner === null ? null : (int) $learner['id'];
        $state = $learnerId !== null ? $attempts->stateForLearner($learnerId)
            : (is_array($stored) ? $stored : []);

        $error = null;
        $results = null;
        $assessedAt = null;
        $progressMessage = null;
        $minutesMessage = null;
        $token = '';
        $params = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(
                'exercise_'.$slug,
                (string) $request->request->get('_csrf_token', ''),
            )) {
                throw $this->createAccessDeniedException('Formulaire non autorisé.');
            }

            $post = $request->request->all();
            $candidate = $post['token'] ?? null;
            $token = is_string($candidate) ? $candidate : '';
            $params = $tokens->verify($token, $slug, (int) $metadata['version']);

            // Le jeton du défi est signé pour un élève précis. Un changement
            // de profil entre l'ouverture et la soumission invalide le défi.
            if ($params !== null) {
                $signedLearner = $params['learner'] ?? null;
                if ($learnerId !== null && $signedLearner !== $learnerId
                    || $learnerId === null && $signedLearner !== null) {
                    $params = null;
                }
            }

            if ($params === null) {
                $error = 'Cet exercice a expiré, a été modifié ou appartient à un autre profil. Un nouveau défi est proposé.';
            }
        }

        if ($params === null) {
            $tier = $progress->tier($state, $slug);
            $params = $library->generateParameters($slug, $tier);
            if ($learnerId !== null) {
                $params['learner'] = $learnerId;
                $params['grade'] = $gradeResolver->forChallenge(
                    $slug, (string) $learner['grade_level'],
                );
            }
            $token = $tokens->issue($slug, (int) $metadata['version'], $params);
        }

        $exercise = $library->build($slug, $params);
        $askedSteps = $scaffolder->select($exercise['steps'], (int) ($params['tier'] ?? 1));

        if ($request->isMethod('POST') && $error === null) {
            $post = $request->request->all();
            $answers = is_array($post['answers'] ?? null) ? $post['answers'] : [];
            $assessedAt = time();
            $results = MultiplicationChallenges::assessTiming(
                $scorer->grade($askedSteps, $answers), $slug, $params, $assessedAt,
            );

            if ($learnerId !== null) {
                $previousTier = $progress->tier($state, $slug);
                try {
                    $record = $attempts->record($learnerId, $slug, $token, $answers, $assessedAt);
                    // Le score enregistré fait autorité, y compris si le jeton est renvoyé.
                    $results['stars'] = (int) $record['stars'];
                    $state = $attempts->stateForLearner($learnerId);
                    if ($record['recorded']) {
                        if ((int) ($record['earned_minutes'] ?? 0) > 0) {
                            $gain = (int) $record['earned_minutes'];
                            $minutesMessage = '🕹️ +'.$gain.' '.($gain === 1 ? 'minute gagnée' : 'minutes gagnées')
                                .' pour les loisirs !';
                        } elseif (($record['credit_reason'] ?? '') !== '') {
                            $minutesMessage = 'Réserve de minutes : '.$record['credit_reason'].'.';
                        }
                        $progressMessage = $previousTier !== $progress->tier($state, $slug)
                            ? 'Résultat sauvegardé pour '.$learner['display_name']
                                .' : ton palier évolue !'
                            : 'Résultat sauvegardé durablement pour '.$learner['display_name'].'.';
                    } else {
                        $progressMessage = 'Cette tentative avait déjà été enregistrée '
                            .'(score initial : '.$record['stars'].'/5 étoiles).';
                    }
                } catch (Throwable) {
                    // Ne jamais annoncer une sauvegarde si elle a échoué.
                    $error = 'La correction est disponible, mais la sauvegarde du résultat '
                        .'a échoué. Recommence le défi pour enregistrer ta progression.';
                }
            } else {
                $record = $progress->record($state, $slug, $results['stars'], $token);
                if ($record['recorded']) {
                    $state = $record['state'];
                    $session->set(ProgressTracker::SESSION_KEY, $state);
                    $progressMessage = $record['tierChanged']
                        ? 'Ton palier évolue pour les prochains exercices de cette compétence !'
                        : 'Cette tentative est prise en compte dans ta progression provisoire.';
                } else {
                    $progressMessage = 'Cette tentative a déjà été comptabilisée pour ta progression.';
                }
            }
        }

        // Les solutions ne sont communiquees au navigateur qu'apres correction.
        $visibleSteps = array_map(static function (array $step): array {
            unset($step['expected'], $step['explanation']);
            return $step;
        }, $askedSteps);

        $all = $library->all();
        $currentGrade = $learner !== null
            ? strtolower((string) $learner['grade_level'])
            : strtolower((string) explode('–', (string) $metadata['level'])[0]);
        $nextSlug = $results === null ? null : $progress->recommend(
            $state, $this->forGrade($all, $currentGrade), $slug,
        );

        return $this->render('exercise/atelier.html.twig', [
            'slug' => $slug,
            'metadata' => $metadata,
            'story' => $exercise['story'],
            'table' => $exercise['table'],
            'steps' => $visibleSteps,
            'correctionSteps' => $results === null ? [] : $exercise['steps'],
            'token' => $token,
            'results' => $results,
            'error' => $error,
            'tier' => (int) ($params['tier'] ?? 1),
            'progressMessage' => $progressMessage,
            'minutesMessage' => $minutesMessage,
            'nextSlug' => $nextSlug,
            'next' => $nextSlug === null ? null : $all[$nextSlug],
            'activeLearner' => $learner,
            'studentMode' => $this->getUser() instanceof StudentUser,
            'challengeGrade' => is_string($params['grade'] ?? null) ? $params['grade'] : null,
            'timeLimit' => MultiplicationChallenges::timeLimit($slug),
            'timeRemaining' => MultiplicationChallenges::timeLimit($slug) > 0
                ? max(0, MultiplicationChallenges::timeLimit($slug) - (time() - (int) ($params['start'] ?? time())))
                : 0,
        ]);
    }

    /**
     * @param array<string,array<string,mixed>> $catalog
     * @return array<string,array<string,mixed>>
     */
    private function forGrade(array $catalog, string $grade): array
    {
        if ($grade === 'tous') {
            return $catalog;
        }

        $target = strtoupper($grade);
        return array_filter($catalog, static function (array $metadata) use ($target): bool {
            $offered = $metadata['badge_grades'] ?? null;
            if (!is_array($offered)) {
                $offered = preg_split('/[–—-]/u', (string) ($metadata['level'] ?? ''));
            }

            return is_array($offered) && in_array(
                $target, array_map(static fn (string $x): string => strtoupper(trim($x)), $offered), true,
            );
        });
    }

    private function practitioner(): GuardianUser|StudentUser|null
    {
        $user = $this->getUser();

        return $user instanceof GuardianUser || $user instanceof StudentUser
            ? $user : null;
    }
}

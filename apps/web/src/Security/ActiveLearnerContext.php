<?php

declare(strict_types=1);

namespace App\Security;

use App\Persistence\LearnerRepository;
use Symfony\Component\HttpFoundation\Request;

/**
 * Le contexte élève est une préférence de session, PAS une autorisation.
 * Revalider le droit du parent en base à chaque lecture ou soumission.
 */
final class ActiveLearnerContext
{
    public const SESSION_KEY = 'lp.active_learner.v1';

    public function __construct(private readonly LearnerRepository $learners)
    {
    }

    /** @return array<string,mixed>|null */
    public function resolve(Request $request, GuardianUser|StudentUser|null $user): ?array
    {
        // La session de l'élève ne permet pas de choisir arbitrairement un
        // autre profil. Son compte lié fait foi à chaque requête.
        if ($user instanceof StudentUser) {
            $learner = $this->learners->findForAccount($user->getId());

            return $learner !== null && (int) $learner['id'] === $user->getLearnerId()
                ? $learner : null;
        }

        if (!$request->hasPreviousSession() && !$request->hasSession()) {
            return null;
        }

        $session = $request->getSession();
        $selected = $session->get(self::SESSION_KEY);

        if (!is_int($selected) || $selected < 1 || !$user instanceof GuardianUser) {
            if ($selected !== null) {
                $session->remove(self::SESSION_KEY);
            }

            return null;
        }

        $learner = $this->learners->findForGuardian($user->getId(), $selected);
        if ($learner === null) {
            $session->remove(self::SESSION_KEY);
        }

        return $learner;
    }

    public function select(Request $request, GuardianUser $guardian, int $learnerId): bool
    {
        $learner = $this->learners->findForGuardian($guardian->getId(), $learnerId);
        if ($learner === null) {
            return false;
        }

        $request->getSession()->set(self::SESSION_KEY, $learnerId);

        return true;
    }

    public function clear(Request $request): void
    {
        $request->getSession()->remove(self::SESSION_KEY);
    }
}

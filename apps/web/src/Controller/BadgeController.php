<?php

declare(strict_types=1);

namespace App\Controller;

use App\Achievement\BadgeProgram;
use App\Achievement\SchoolBadgeProgram;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Catalogue public de badges : aucune donnee individuelle n'y est affichee.
 */
final class BadgeController extends AbstractController
{
    #[Route('/badges', name: 'exercise_badges', methods: ['GET'])]
    public function index(
        Request $request,
        BadgeProgram $program,
        SchoolBadgeProgram $schoolProgram,
    ): Response {
        $requested = $request->query->get('niveau', '6e');
        if (!is_string($requested) || !$schoolProgram->validGrade($requested)) {
            throw $this->createNotFoundException('Niveau scolaire inconnu.');
        }

        return $this->render('exercise/badges.html.twig', [
            'specialties' => $program->evaluate([]),
            'gradeCatalog' => $schoolProgram->catalog($requested),
            'gradeLevels' => $schoolProgram->levels(),
        ]);
    }
}

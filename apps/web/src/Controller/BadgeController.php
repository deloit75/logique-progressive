<?php

declare(strict_types=1);

namespace App\Controller;

use App\Achievement\BadgeProgram;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Catalogue public de badges : aucune donnee individuelle n'y est affichee.
 */
final class BadgeController extends AbstractController
{
    #[Route('/badges', name: 'exercise_badges', methods: ['GET'])]
    public function index(BadgeProgram $program): Response
    {
        return $this->render('exercise/badges.html.twig', [
            'specialties' => $program->evaluate([]),
        ]);
    }
}

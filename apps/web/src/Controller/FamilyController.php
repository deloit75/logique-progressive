<?php

declare(strict_types=1);

namespace App\Controller;

use App\Persistence\LearnerRepository;
use App\Security\GuardianUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_PARENT')]
final class FamilyController extends AbstractController
{
    #[Route('/famille', name: 'app_family', methods: ['GET'])]
    public function index(LearnerRepository $learners): Response
    {
        $user = $this->getUser();

        if (!$user instanceof GuardianUser) {
            throw $this->createAccessDeniedException('Compte responsable requis.');
        }

        return $this->render('family/index.html.twig', [
            'login' => $user->getUserIdentifier(),
            'children' => $learners->forGuardian($user->getId()),
        ]);
    }
}

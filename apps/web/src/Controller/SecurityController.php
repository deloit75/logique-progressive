<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\GuardianUser;
use App\Security\StudentUser;
use LogicException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    #[Route('/connexion', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser() instanceof GuardianUser) {
            return $this->redirectToRoute('app_family');
        }
        if ($this->getUser() instanceof StudentUser) {
            return $this->redirectToRoute('app_student_dashboard');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            // Ne pas distinguer mot de passe errone, compte absent ou desactive.
            'has_error' => $authenticationUtils->getLastAuthenticationError() !== null,
        ]);
    }

    #[Route('/deconnexion', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        // L'action POST avec jeton CSRF est interceptee par le pare-feu Symfony.
        throw new LogicException('La déconnexion doit être gérée par Symfony Security.');
    }
}

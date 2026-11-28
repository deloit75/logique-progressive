<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

/**
 * Le rôle, pas un paramètre _target_path du navigateur, décide de la page
 * d'accueil. Les deux rôles restent isolés par les contrôles d'accès.
 */
final class AccountLoginSuccessHandler implements AuthenticationSuccessHandlerInterface
{
    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): Response
    {
        $route = $token->getUser() instanceof StudentUser
            ? 'app_student_dashboard'
            : 'app_family';

        return new RedirectResponse($this->urls->generate($route));
    }
}

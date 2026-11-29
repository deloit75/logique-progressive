<?php

declare(strict_types=1);

namespace App\Controller;

use App\Persistence\InvitationRepository;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

/**
 * Inscription exclusivement sur invitation ; aucune autre route de création
 * de compte n'est accessible aux visiteurs anonymes.
 */
final class InvitationRegistrationController extends AbstractController
{
    #[Route(
        '/invitation/{token}',
        name: 'app_invitation_registration',
        requirements: ['token' => '[A-Za-z0-9_-]{43}'],
        methods: ['GET', 'POST']
    )]
    public function register(
        string $token,
        Request $request,
        InvitationRepository $invitations,
    ): Response {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_family');
        }

        $invitation = $invitations->pendingByToken($token);
        if ($invitation === null) {
            throw $this->createNotFoundException('Invitation invalide, utilisée ou expirée.');
        }

        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(
                'register_invitation_'.hash('sha256', $token),
                (string) $request->request->get('_csrf_token', ''),
            )) {
                throw $this->createAccessDeniedException('Formulaire non autorisé.');
            }

            $login = $request->request->get('login', '');
            $password = $request->request->get('password', '');
            $confirmation = $request->request->get('password_confirmation', '');

            if (!is_string($login) || !is_string($password) || !is_string($confirmation)
                || strlen($password) < 12 || strlen($password) > 1024
                || !hash_equals($password, $confirmation)) {
                $error = 'Vérifiez votre identifiant et la confirmation du mot de passe (12 caractères minimum).';
            } else {
                try {
                    $result = $invitations->register($token, $login, $password);
                    $this->addFlash(
                        'registration_result',
                        $result['needs_approval']
                            ? 'Votre compte est enregistré. Il sera activé lorsque le responsable vous aura approuvé.'
                            : 'Votre compte est actif. Vous pouvez maintenant vous connecter.'
                    );

                    return $this->redirectToRoute('app_invitation_done');
                } catch (InvalidArgumentException $exception) {
                    $error = $exception->getMessage();
                } catch (Throwable) {
                    // N'afficher ni identifiants SQL ni détails techniques.
                    $error = 'Inscription impossible. Vérifiez que cette adresse et cet identifiant ne sont pas déjà utilisés.';
                }
            }
        }

        $response = $this->render('security/invitation.html.twig', [
            'token' => $token,
            'csrf_id' => 'register_invitation_'.hash('sha256', $token),
            'mode' => $invitation['join_mode'],
            'error' => $error,
        ]);
        $this->privateHeaders($response);

        return $response;
    }

    #[Route('/invitation/confirmation', name: 'app_invitation_done', methods: ['GET'])]
    public function done(): Response
    {
        $response = $this->render('security/invitation_done.html.twig');
        $this->privateHeaders($response);

        return $response;
    }

    private function privateHeaders(Response $response): void
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
    }
}

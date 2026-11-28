<?php

declare(strict_types=1);

namespace App\Controller;

use App\Persistence\FamilyRepository;
use App\Persistence\InvitationRepository;
use App\Security\GuardianUser;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_PARENT')]
final class FamilyInvitationController extends AbstractController
{
    public function __construct(
        #[Autowire('%env(DEFAULT_URI)%')]
        private readonly string $publicBaseUrl,
    ) {
    }

    #[Route('/famille/invitations/creer', name: 'app_family_invite_create', methods: ['POST'])]
    public function create(Request $request, InvitationRepository $invitations): Response
    {
        $user = $this->guardian();

        if (!$this->isCsrfTokenValid(
            'create_family_invitation',
            (string) $request->request->get('_csrf_token', ''),
        )) {
            throw $this->createAccessDeniedException('Formulaire non autorisé.');
        }

        $email = $request->request->get('invitee_email', '');
        $mode = $request->request->get('join_mode', '');
        if (!is_string($email) || !is_string($mode)) {
            $this->addFlash('error', 'Invitation invalide.');

            return $this->redirectToRoute('app_family');
        }

        try {
            // Le lien est construit sur une URI publique definie dans
            // la configuration locale, jamais sur un Host HTTP non verifie.
            $parts = parse_url($this->publicBaseUrl);
            if (!is_array($parts)
                || ($parts['scheme'] ?? '') !== 'https'
                || !is_string($parts['host'] ?? null)) {
                throw new RuntimeException('URI publique HTTPS indisponible.');
            }

            $token = $invitations->create($user->getId(), $email, $mode);
            $link = rtrim($this->publicBaseUrl, '/')
                . $this->generateUrl('app_invitation_registration', ['token' => $token]);

            // Ne jamais enregistrer l'URL brute en base : le flash est ephemere.
            $this->addFlash('invitation_link', $link);
            $this->addFlash('success', 'Invitation créée. Copiez le lien ci-dessous et transmettez-le de manière privée.');
        } catch (InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        } catch (RuntimeException) {
            $this->addFlash('error', 'Impossible de créer une invitation pour le moment.');
        }

        return $this->redirectToRoute('app_family');
    }

    #[Route(
        '/famille/invitations/{invitationId}/approuver',
        name: 'app_family_invite_approve',
        requirements: ['invitationId' => '[1-9][0-9]*'],
        methods: ['POST']
    )]
    public function approve(
        int $invitationId,
        Request $request,
        InvitationRepository $invitations,
    ): Response {
        $user = $this->guardian();

        if (!$this->isCsrfTokenValid(
            'approve_invitation_'.$invitationId,
            (string) $request->request->get('_csrf_token', ''),
        )) {
            throw $this->createAccessDeniedException('Formulaire non autorisé.');
        }

        if ($invitations->approve($user->getId(), $invitationId)) {
            $this->addFlash('success', 'Le nouveau responsable peut maintenant se connecter à la famille.');
        } else {
            $this->addFlash('error', 'Cette invitation ne peut pas être approuvée par votre compte.');
        }

        return $this->redirectToRoute('app_family');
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

<?php

namespace App\Controller\Admin;

use App\Entity\Compliance\PrivacyRequest;
use App\Enum\PrivacyRequestType;
use App\Service\AccountErasure;
use App\Service\PrivacyRequests;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Demandes des utilisateurs sur leurs données personnelles. */
#[Route('/admin/confidentialite', name: 'app_admin_privacy')]
final class PrivacyController extends AbstractController
{
    public function __construct(private readonly PrivacyRequests $requests)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function index(AccountErasure $erasure): Response
    {
        $open = $this->requests->findOpen();
        $obstacles = [];
        foreach ($open as $request) {
            if (PrivacyRequestType::Deletion === $request->type) {
                $obstacles[(string) $request->id] = $erasure->findObstacles($request->requester);
            }
        }

        return $this->render('admin/privacy.html.twig', ['open' => $open, 'obstacles' => $obstacles, 'closed' => $this->requests->findClosed()]);
    }

    #[Route('/{privacyRequest}/{action<repondre|refuser>}', name: '_answer', methods: ['POST'])]
    #[IsCsrfTokenValid('moderation', tokenKey: '_csrf_token')]
    public function answer(PrivacyRequest $privacyRequest, string $action, Request $request): Response
    {
        $decision = mb_substr(trim($request->request->getString('decision')), 0, 2000);
        $accepted = 'repondre' === $action;
        if ($accepted && PrivacyRequestType::Deletion === $privacyRequest->type) {
            throw $this->createNotFoundException('Une suppression acceptée efface le compte.');
        }
        if ('' === $decision) {
            $this->addFlash('error', 'Écrivez une réponse : elle est envoyée à l’utilisateur.');
        } elseif ($this->requests->answer($privacyRequest, $accepted, $decision, $this->getUser()->getUserIdentifier())) {
            $this->addFlash('success', 'La réponse est envoyée par e-mail.');
        } else {
            $this->addFlash('error', 'Cette demande est déjà close.');
        }

        return $this->redirectToRoute('app_admin_privacy', status: 303);
    }

    #[Route('/{privacyRequest}/effacer', name: '_erase', methods: ['POST'])]
    #[IsCsrfTokenValid('moderation', tokenKey: '_csrf_token')]
    public function erase(PrivacyRequest $privacyRequest, Request $request): Response
    {
        if (!$request->request->getBoolean('confirm')) {
            $this->addFlash('error', 'Cochez la case pour confirmer l’effacement.');
        } elseif ($this->requests->eraseAccount($privacyRequest, $this->getUser()->getUserIdentifier())) {
            $this->addFlash('success', 'Le compte est effacé. L’utilisateur est prévenu par e-mail.');
        } else {
            $this->addFlash('error', 'Le compte n’est pas effacé : la demande est close ou une réservation ou un abonnement est en cours.');
        }

        return $this->redirectToRoute('app_admin_privacy', status: 303);
    }
}

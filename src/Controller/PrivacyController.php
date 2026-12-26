<?php

namespace App\Controller;

use App\Entity\Account\User;
use App\Entity\Compliance\PrivacyRequest;
use App\Enum\PrivacyRequestType;
use App\Service\PersonalDataExport;
use App\Service\PrivacyRequests;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Droits de l'utilisateur sur ses données personnelles (RGPD). */
#[Route('/profil/donnees', name: 'app_privacy')]
#[IsGranted('ROLE_USER')]
final class PrivacyController extends AbstractController
{
    public function __construct(
        private readonly PrivacyRequests $requests,
        #[Target('privacy.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('account/privacy.html.twig', ['requests' => $this->requests->findByUser($user)]);
    }

    #[Route('/telecharger', name: '_export', methods: ['POST'])]
    #[IsCsrfTokenValid('profile', tokenKey: '_csrf_token')]
    public function export(#[CurrentUser] User $user, PersonalDataExport $export): Response
    {
        $this->consume($user);
        $this->requests->logExport($user);
        $response = $this->json($export->export($user), headers: ['Content-Disposition' => 'attachment; filename="mes-donnees.json"', 'Cache-Control' => 'no-store']);
        $response->setEncodingOptions(\JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);

        return $response;
    }

    #[Route('/demande', name: '_request', methods: ['POST'])]
    #[IsCsrfTokenValid('profile', tokenKey: '_csrf_token')]
    public function create(Request $request, #[CurrentUser] User $user, UserPasswordHasherInterface $hasher): Response
    {
        $this->consume($user);
        $type = PrivacyRequestType::tryFrom($request->request->getString('type'));
        $message = trim($request->request->getString('message'));
        $isDeletion = PrivacyRequestType::Deletion === $type;
        $error = match (true) {
            !$type || mb_strlen($message) > 2000 || ('' === $message && !$isDeletion) => 'Expliquez votre demande en 2000 caractères au maximum.',
            // Une session laissée ouverte ne suffit pas pour supprimer un compte.
            $isDeletion && !$hasher->isPasswordValid($user, $request->request->getString('password')) => 'Le mot de passe est incorrect.',
            !$this->requests->create($user, $type, $message ?: null) => 'Vous avez déjà une demande de ce type en cours.',
            default => null,
        };
        $this->addFlash($error ? 'error' : 'success', $error ?? 'Votre demande est enregistrée.');

        return $this->redirectToRoute('app_privacy', status: 303);
    }

    #[Route('/demande/{privacyRequest}/annuler', name: '_cancel', methods: ['POST'])]
    #[IsCsrfTokenValid('profile', tokenKey: '_csrf_token')]
    public function cancel(PrivacyRequest $privacyRequest, #[CurrentUser] User $user): Response
    {
        if ($privacyRequest->requester !== $user) {
            throw $this->createNotFoundException('Demande introuvable.');
        }
        $this->requests->cancel($privacyRequest, $user);

        return $this->redirectToRoute('app_privacy', status: 303);
    }

    private function consume(User $user): void
    {
        $limit = $this->limiter->create((string) $user->id)->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
        }
    }
}

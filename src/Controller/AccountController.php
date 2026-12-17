<?php

namespace App\Controller;

use App\Service\DemoAccount;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Connexion et espace voyageur (démonstration, voir DemoAccount). */
final class AccountController extends AbstractController
{
    public function __construct(private readonly DemoAccount $account)
    {
    }

    #[Route('/connexion', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(Request $request): Response
    {
        return $this->handleAccess('security/login.html.twig', $request);
    }

    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        return $this->handleAccess('security/register.html.twig', $request);
    }

    #[Route('/deconnexion', name: 'app_logout', methods: ['POST'])]
    public function logout(): Response
    {
        $this->account->logout();

        return $this->redirectToRoute('app_home');
    }

    #[Route('/voyages', name: 'app_trips', methods: ['GET'])]
    public function trips(Request $request): Response
    {
        return $this->renderPrivate('account/trips.html.twig', $request);
    }

    #[Route('/messages', name: 'app_messages', methods: ['GET'])]
    public function messages(Request $request): Response
    {
        return $this->renderPrivate('account/messages.html.twig', $request);
    }

    #[Route('/profil', name: 'app_profile', methods: ['GET', 'POST'])]
    public function profile(Request $request): Response
    {
        if (!$request->isMethod('POST') || !$this->account->getUser()) {
            return $this->renderPrivate('account/profile.html.twig', $request);
        }

        [$email, $firstname, $lastname] = self::readIdentity($request);
        if (!$email || '' === $firstname) {
            return $this->render('account/profile.html.twig', ['error' => 'Indiquez un prénom et une adresse e-mail valide.'], new Response(status: 422));
        }
        $this->account->update($email, $firstname, $lastname);
        $this->addFlash('success', 'Vos informations sont à jour.');

        return $this->redirectToRoute('app_profile');
    }

    private function handleAccess(string $template, Request $request): Response
    {
        // Uniquement un chemin interne, pour ne jamais rediriger vers un autre site.
        $target = $request->query->getString('vers');
        if (!preg_match('#^/(?![/\\\\])[^\s\\\\]*$#D', $target)) {
            $target = $this->generateUrl('app_home');
        }

        if ($this->account->getUser()) {
            return $this->redirect($target);
        }
        if (!$request->isMethod('POST')) {
            return $this->render($template);
        }

        [$email, $firstname, $lastname] = self::readIdentity($request);
        if (!$email) {
            return $this->render($template, ['error' => 'Cette adresse e-mail n’est pas valide.'], new Response(status: 422));
        }
        $this->account->login($email, $firstname, $lastname);

        return $this->redirect($target);
    }

    private function renderPrivate(string $template, Request $request): Response
    {
        return $this->account->getUser()
            ? $this->render($template)
            : $this->redirectToRoute('app_login', ['vers' => $request->getPathInfo()]);
    }

    /** @return array{string|false, string, string} e-mail (false si invalide), prénom, nom */
    private static function readIdentity(Request $request): array
    {
        $text = static fn (string $key): string => mb_substr(trim($request->request->getString($key)), 0, 60);

        return [filter_var(trim($request->request->getString('email')), \FILTER_VALIDATE_EMAIL), $text('firstname'), $text('lastname')];
    }
}

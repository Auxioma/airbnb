<?php

namespace App\Controller;

use App\Entity\Account\User;
use App\Service\EmailCodes;
use App\Service\Passwords;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Mot de passe oublié, et changement du mot de passe depuis le profil. */
final class PasswordController extends AbstractController
{
    public function __construct(
        private readonly Passwords $passwords,
        private readonly EmailCodes $codes,
    ) {
    }

    #[Route('/mot-de-passe-oublie', name: 'app_password_forgot', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('password', tokenKey: '_csrf_token', methods: ['POST'])]
    public function forgot(Request $request): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_profile');
        }
        if (!$request->isMethod('POST')) {
            return $this->render('security/forgot_password.html.twig');
        }

        $email = trim($request->request->getString('email'));
        $error = \strlen($email) > 254 || !filter_var($email, \FILTER_VALIDATE_EMAIL)
            ? 'Indiquez une adresse e-mail valide.'
            : $this->passwords->requestReset($email);

        return $error
            ? $this->render('security/forgot_password.html.twig', ['error' => $error], new Response(status: 422))
            : $this->redirectToRoute('app_password_reset');
    }

    #[Route('/mot-de-passe-oublie/verification', name: 'app_password_reset', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('password', tokenKey: '_csrf_token', methods: ['POST'])]
    public function reset(Request $request, Security $security): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_profile');
        }
        if (!$pending = $this->codes->find(Passwords::CODE_KEY)) {
            return $this->redirectToRoute('app_password_forgot');
        }
        if (!$request->isMethod('POST')) {
            return $this->render('security/reset_password.html.twig', ['email' => $pending['email']]);
        }

        $password = $request->request->getString('password');
        // La longueur passe en premier : un mot de passe trop court ne compte pas comme un essai du code.
        $error = Passwords::isLengthValid($password)
            ? $this->codes->check(Passwords::CODE_KEY, $request->request->getString('code'))
            : '8 caractères minimum.';
        if ($error) {
            return $this->render('security/reset_password.html.twig', ['email' => $pending['email'], 'error' => $error], new Response(status: 422));
        }
        if (!$user = $this->passwords->reset($password)) {
            // Le compte a été suspendu ou supprimé depuis l'envoi du code.
            return $this->redirectToRoute('app_login');
        }

        return $security->login($user, 'form_login', 'main') ?? $this->redirectToRoute('app_home');
    }

    #[Route('/mot-de-passe-oublie/code', name: 'app_password_resend', methods: ['POST'])]
    #[IsCsrfTokenValid('password', tokenKey: '_csrf_token')]
    public function resend(): Response
    {
        if (!$pending = $this->codes->find(Passwords::CODE_KEY)) {
            return $this->redirectToRoute('app_password_forgot');
        }
        if ($error = $this->passwords->requestReset($pending['email'])) {
            return $this->render('security/reset_password.html.twig', ['email' => $pending['email'], 'error' => $error], new Response(status: 422));
        }

        return $this->redirectToRoute('app_password_reset');
    }

    #[Route('/profil/mot-de-passe', name: 'app_profile_password', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    #[IsCsrfTokenValid('profile', tokenKey: '_csrf_token')]
    public function change(
        Request $request,
        #[CurrentUser] User $user,
        UserPasswordHasherInterface $hasher,
        #[Target('password.limiter')] RateLimiterFactoryInterface $limiter,
    ): Response {
        $password = $request->request->getString('new_password');
        $error = match (true) {
            !Passwords::isLengthValid($password) => '8 caractères minimum.',
            !$limiter->create((string) $user->id)->consume()->isAccepted() => 'Trop d’essais. Réessayez dans une heure.',
            // Une session laissée ouverte ne suffit pas pour prendre le compte.
            !$hasher->isPasswordValid($user, $request->request->getString('current_password')) => 'Le mot de passe est incorrect.',
            default => null,
        };
        if (!$error) {
            $this->passwords->change($user, $password);
        }
        $this->addFlash($error ? 'password_error' : 'success', $error ?? 'Votre mot de passe est modifié.');

        return $this->redirectToRoute('app_profile', ['_fragment' => $error ? 'mot-de-passe' : null], 303);
    }
}

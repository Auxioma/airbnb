<?php

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Modèles d’écrans de connexion, sans traitement (pages de démonstration du thème Vristo). */
#[Route('/admin', name: 'app_admin_', methods: ['GET'])]
final class AuthController extends AbstractController
{
    #[Route('/auth/boxed-signin', name: 'auth_boxed_signin')]
    public function authBoxedSignin(): Response
    {
        return $this->render('admin/auth/boxed-signin.html.twig');
    }

    #[Route('/auth/boxed-signup', name: 'auth_boxed_signup')]
    public function authBoxedSignup(): Response
    {
        return $this->render('admin/auth/boxed-signup.html.twig');
    }

    #[Route('/auth/boxed-lockscreen', name: 'auth_boxed_lockscreen')]
    public function authBoxedLockscreen(): Response
    {
        return $this->render('admin/auth/boxed-lockscreen.html.twig');
    }

    #[Route('/auth/boxed-password-reset', name: 'auth_boxed_password_reset')]
    public function authBoxedPasswordReset(): Response
    {
        return $this->render('admin/auth/boxed-password-reset.html.twig');
    }

    #[Route('/auth/cover-login', name: 'auth_cover_login')]
    public function authCoverLogin(): Response
    {
        return $this->render('admin/auth/cover-login.html.twig');
    }

    #[Route('/auth/cover-register', name: 'auth_cover_register')]
    public function authCoverRegister(): Response
    {
        return $this->render('admin/auth/cover-register.html.twig');
    }

    #[Route('/auth/cover-lockscreen', name: 'auth_cover_lockscreen')]
    public function authCoverLockscreen(): Response
    {
        return $this->render('admin/auth/cover-lockscreen.html.twig');
    }

    #[Route('/auth/cover-password-reset', name: 'auth_cover_password_reset')]
    public function authCoverPasswordReset(): Response
    {
        return $this->render('admin/auth/cover-password-reset.html.twig');
    }
}

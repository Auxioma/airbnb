<?php

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Utilisateurs (pages de démonstration du thème Vristo). */
#[Route('/admin', name: 'app_admin_', methods: ['GET'])]
final class UsersController extends AbstractController
{
    #[Route('/users/profile', name: 'users_profile')]
    public function usersProfile(): Response
    {
        return $this->render('admin/users/profile.html.twig');
    }

    #[Route('/users/user-account-settings', name: 'users_account_settings')]
    public function usersAccountSettings(): Response
    {
        return $this->render('admin/users/user-account-settings.html.twig');
    }
}

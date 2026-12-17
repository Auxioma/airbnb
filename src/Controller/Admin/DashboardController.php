<?php

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Tableaux de bord (pages de démonstration du thème Vristo). */
#[Route('/admin', name: 'app_admin_', methods: ['GET'])]
final class DashboardController extends AbstractController
{
    #[Route('', name: 'dashboard')]
    public function dashboard(): Response
    {
        return $this->render('admin/dashboard.html.twig');
    }

    #[Route('/analytics', name: 'analytics')]
    public function analytics(): Response
    {
        return $this->render('admin/analytics.html.twig');
    }

    #[Route('/finance', name: 'finance')]
    public function finance(): Response
    {
        return $this->render('admin/finance.html.twig');
    }

    #[Route('/crypto', name: 'crypto')]
    public function crypto(): Response
    {
        return $this->render('admin/crypto.html.twig');
    }
}

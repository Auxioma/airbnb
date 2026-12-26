<?php

namespace App\Controller\Admin;

use App\Service\AdminDashboard;
use App\Service\BookingDirectory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Tableau de bord. Les autres pages sont des démonstrations du thème Vristo. */
#[Route('/admin', name: 'app_admin_', methods: ['GET'])]
final class DashboardController extends AbstractController
{
    #[Route('', name: 'dashboard')]
    public function dashboard(AdminDashboard $dashboard, BookingDirectory $bookings): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'tasks' => $dashboard->getTasks(),
            'totals' => $dashboard->getTotals(),
            'rates' => $dashboard->getRates(),
            'bookings' => $dashboard->getBookings(),
            'revenue' => $dashboard->getRevenue(),
            'latest' => \array_slice($bookings->search('', null, 1), 0, 5),
        ]);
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

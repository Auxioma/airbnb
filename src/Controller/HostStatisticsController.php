<?php

namespace App\Controller;

use App\Entity\Account\User;
use App\Service\ListingStatistics;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class HostStatisticsController extends AbstractController
{
    #[Route('/hote/statistiques', name: 'app_host_statistics', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function __invoke(Request $request, ListingStatistics $statistics, #[CurrentUser] User $user): Response
    {
        $period = ListingStatistics::MONTHS === $request->query->getString('periode') ? ListingStatistics::MONTHS : ListingStatistics::WEEKS;

        return $this->render('host/statistics.html.twig', ['period' => $period] + $statistics->getReport($user, $period));
    }
}

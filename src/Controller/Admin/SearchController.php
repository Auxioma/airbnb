<?php

namespace App\Controller\Admin;

use App\Service\BookingDirectory;
use App\Service\ListingModeration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Recherche de l'en-tête, dans les annonces et les réservations. */
final class SearchController extends AbstractController
{
    private const LIMIT = 10;

    #[Route('/admin/recherche', name: 'app_admin_search', methods: ['GET'])]
    public function __invoke(Request $request, ListingModeration $listings, BookingDirectory $bookings): Response
    {
        $search = mb_substr(trim($request->query->getString('q')), 0, 100);
        // Une référence complète ouvre directement la fiche.
        $reference = mb_strtoupper($search);
        if ('' !== $search && $bookings->find($reference)) {
            return $this->redirectToRoute('app_admin_booking', ['reference' => $reference]);
        }
        if ('' !== $search && $listings->find($reference)) {
            return $this->redirectToRoute('app_admin_listing', ['reference' => $reference]);
        }

        return $this->render('admin/search.html.twig', [
            'search' => $search,
            'listing_count' => '' === $search ? 0 : array_sum($listings->countByStatus($search)),
            'booking_count' => '' === $search ? 0 : array_sum($bookings->countByStatus($search)),
            'listings' => '' === $search ? [] : \array_slice($listings->search($search, null, 1), 0, self::LIMIT),
            'bookings' => '' === $search ? [] : \array_slice($bookings->search($search, null, 1), 0, self::LIMIT),
        ]);
    }
}

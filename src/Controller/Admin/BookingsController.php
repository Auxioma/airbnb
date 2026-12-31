<?php

namespace App\Controller\Admin;

use App\Enum\BookingStatus;
use App\Payment\PaymentException;
use App\Service\BookingDirectory;
use App\Service\BookingException;
use App\Service\BookingManager;
use App\Service\BookingReports;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Suivi des réservations (section 11.4 du cahier des charges). */
#[Route('/admin/reservations', name: 'app_admin_booking')]
final class BookingsController extends AbstractController
{
    public function __construct(private readonly BookingDirectory $directory, private readonly BookingManager $manager, private readonly LoggerInterface $logger)
    {
    }

    #[Route('', name: 's', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $search = mb_substr(trim($request->query->getString('q')), 0, 100);
        $status = BookingStatus::tryFrom($request->query->getString('etat'));
        $counts = $this->directory->countByStatus($search);
        $total = $status ? $counts[$status->value] ?? 0 : array_sum($counts);
        $pages = max(1, (int) ceil($total / BookingDirectory::PAGE_SIZE));
        $page = min($pages, max(1, (int) $request->query->getString('page')));

        return $this->render('admin/bookings.html.twig', [
            'search' => $search,
            'status' => $status?->value,
            'counts' => $counts,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'bookings' => $this->directory->search($search, $status, $page),
        ]);
    }

    #[Route('/{reference}', name: '', methods: ['GET'])]
    public function show(string $reference, BookingReports $reports): Response
    {
        $booking = $this->directory->find($reference) ?? throw $this->createNotFoundException('Réservation introuvable.');

        return $this->render('admin/booking.html.twig', ['booking' => $booking, 'reports' => $reports->findAll($booking)] + $this->directory->getDetails($booking));
    }

    #[Route('/{reference}/annuler', name: '_cancel', methods: ['POST'])]
    #[IsCsrfTokenValid('admin_booking', tokenKey: '_csrf_token')]
    public function cancel(string $reference, Request $request): Response
    {
        $booking = $this->directory->find($reference) ?? throw $this->createNotFoundException('Réservation introuvable.');
        $reason = mb_substr(trim($request->request->getString('reason')), 0, 255);
        try {
            if ('' === $reason) {
                $this->addFlash('error', 'Indiquez le motif de l’annulation.');
            } else {
                $this->manager->cancelByModerator($booking, $this->getUser()->getUserIdentifier(), $reason);
                $this->addFlash('success', 'La réservation est annulée. Le voyageur et l’hôte sont prévenus par e-mail.');
            }
        } catch (BookingException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (PaymentException $e) {
            $this->logger->error($e->getMessage());
            $this->addFlash('error', 'Stripe n’a pas accepté l’opération. La réservation n’est pas annulée.');
        }

        return $this->redirectToRoute('app_admin_booking', ['reference' => $reference], 303);
    }
}

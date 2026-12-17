<?php

namespace App\Controller;

use App\Entity\Account\User;
use App\Entity\Booking\Booking;
use App\Payment\PaymentException;
use App\Service\BookingException;
use App\Service\BookingManager;
use App\Service\GuestTrips;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Une réservation, vue par le voyageur. */
#[Route('/voyages/{reference<TM-[0-9A-F]+>}')]
#[IsGranted('ROLE_USER')]
final class TripController extends AbstractController
{
    private const PAYMENT_ERROR = 'Le service de paiement ne répond pas. Réessayez dans quelques minutes.';

    public function __construct(
        private readonly GuestTrips $trips,
        private readonly BookingManager $bookings,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('', name: 'app_trip', methods: ['GET'])]
    public function show(string $reference, #[CurrentUser] User $user): Response
    {
        $booking = $this->findBooking($user, $reference);
        try {
            // Stripe peut renvoyer le voyageur ici avant d'envoyer le webhook.
            $this->bookings->synchronise($booking);
        } catch (PaymentException $e) {
            $this->logger->error($e->getMessage());
        }

        return $this->render('booking/trip.html.twig', ['trip' => $this->trips->toViews([$booking])[0]]);
    }

    #[Route('/payer', name: 'app_trip_pay', methods: ['POST'])]
    #[IsCsrfTokenValid('booking', tokenKey: '_csrf_token')]
    public function pay(string $reference, #[CurrentUser] User $user): Response
    {
        $booking = $this->findBooking($user, $reference);
        $title = $this->trips->toViews([$booking])[0]['listing']['title'];
        $url = $this->run(fn (): ?string => $this->bookings->startPayment($booking, $this->generateUrl('app_trip', ['reference' => $reference], UrlGeneratorInterface::ABSOLUTE_URL), $title));

        return $url ? $this->redirect($url, 303) : $this->redirectToRoute('app_trip', ['reference' => $reference], 303);
    }

    #[Route('/annuler', name: 'app_trip_cancel', methods: ['POST'])]
    #[IsCsrfTokenValid('booking', tokenKey: '_csrf_token')]
    public function cancel(string $reference, #[CurrentUser] User $user): Response
    {
        $booking = $this->findBooking($user, $reference);
        $this->run(fn () => $this->bookings->cancelByGuest($booking, $user));

        return $this->redirectToRoute('app_trip', ['reference' => $reference], 303);
    }

    private function findBooking(User $user, string $reference): Booking
    {
        return $this->trips->find($user, $reference) ?? throw $this->createNotFoundException('Réservation introuvable.');
    }

    private function run(callable $action): mixed
    {
        try {
            return $action();
        } catch (BookingException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (PaymentException $e) {
            $this->logger->error($e->getMessage());
            $this->addFlash('error', self::PAYMENT_ERROR);
        }

        return null;
    }
}

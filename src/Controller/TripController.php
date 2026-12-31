<?php

namespace App\Controller;

use App\Entity\Account\User;
use App\Entity\Booking\Booking;
use App\Enum\BookingReportReason;
use App\Payment\PaymentException;
use App\Service\BookingException;
use App\Service\BookingManager;
use App\Service\BookingReports;
use App\Service\GuestTrips;
use App\Service\Reviews;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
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
    public function show(string $reference, Reviews $reviews, BookingReports $reports, #[CurrentUser] User $user): Response
    {
        $booking = $this->findBooking($user, $reference);
        try {
            // Stripe peut renvoyer le voyageur ici avant d'envoyer le webhook.
            $this->bookings->synchronise($booking);
        } catch (PaymentException $e) {
            $this->logger->error($e->getMessage());
        }

        return $this->render('booking/trip.html.twig', [
            'trip' => $this->trips->toViews([$booking])[0],
            'review' => $reviews->find($booking),
            'deadline' => $reviews->getDeadline($booking),
            'reportable' => $reports->isReportable($booking),
            'report' => $reports->findAll($booking)[0] ?? null,
        ]);
    }

    #[Route('/avis', name: 'app_trip_review', methods: ['POST'])]
    #[IsCsrfTokenValid('booking', tokenKey: '_csrf_token')]
    public function review(string $reference, Request $request, Reviews $reviews, #[CurrentUser] User $user): Response
    {
        $booking = $this->findBooking($user, $reference);
        $rating = $request->request->getInt('rating');
        $body = trim($request->request->getString('body'));
        if ($rating < 1 || $rating > 5 || !Reviews::isValidText($body)) {
            $this->addFlash('review_error', 'Choisissez une note et écrivez entre 10 et 2000 caractères.');
            $this->addFlash('review_body', mb_substr($body, 0, Reviews::MAX_LENGTH));

            return $this->redirectToRoute('app_trip', ['reference' => $reference, '_fragment' => 'avis'], 303);
        }
        $reviews->submit($booking, $rating, $body, $request->getLocale());

        return $this->redirectToRoute('app_trip', ['reference' => $reference], 303);
    }

    #[Route('/signaler', name: 'app_trip_report', methods: ['POST'])]
    #[IsCsrfTokenValid('booking', tokenKey: '_csrf_token')]
    public function report(string $reference, Request $request, BookingReports $reports, #[CurrentUser] User $user, #[Target('report.limiter')] RateLimiterFactoryInterface $limiter): Response
    {
        $booking = $this->findBooking($user, $reference);
        if (!$reports->isReportable($booking)) {
            throw $this->createNotFoundException('Cette réservation n’a jamais été confirmée.');
        }
        $reason = BookingReportReason::tryFrom($request->request->getString('reason'));
        $details = trim($request->request->getString('details'));
        if (!$reason || mb_strlen($details) < 10 || mb_strlen($details) > 2000) {
            $this->addFlash('report_error', 'Choisissez un motif et expliquez le problème en 10 à 2000 caractères.');
            $this->addFlash('report_details', mb_substr($details, 0, 2000));

            return $this->redirectToRoute('app_trip', ['reference' => $reference, '_fragment' => 'signaler'], 303);
        }
        $limit = $limiter->create($user->getUserIdentifier())->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
        }
        $reports->create($booking, $reason, $details);

        return $this->redirectToRoute('app_trip', ['reference' => $reference, '_fragment' => 'signaler'], 303);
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

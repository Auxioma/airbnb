<?php

namespace App\MessageHandler;

use App\Entity\Account\User;
use App\Entity\Booking\Booking;
use App\Entity\Booking\BookingStatusHistory;
use App\Enum\BookingMode;
use App\Enum\BookingStatus as Status;
use App\Message\BookingStatusChanged;
use App\Service\HostBookings;
use App\Service\Notifier;
use App\Twig\LocaleExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Prévient le voyageur et les personnes qui gèrent l'annonce. */
#[AsMessageHandler]
final class BookingStatusChangedHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HostBookings $hosts,
        private readonly Notifier $notifier,
        private readonly LocaleExtension $format,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(BookingStatusChanged $message): void
    {
        $booking = $this->em->find(Booking::class, $message->bookingId);
        // Un état déjà dépassé a son propre message dans la file.
        if (!$booking || $booking->status !== $message->status) {
            return;
        }

        $this->toGuest($booking);
        foreach ($this->hosts->findManagers($booking->ownerProfile) as $manager) {
            $this->toHost($booking, $manager);
        }
    }

    private function toGuest(Booking $booking): void
    {
        $isRequest = BookingMode::Request === $booking->bookingMode;
        $content = match ($booking->status) {
            Status::AwaitingOwner => ['Demande envoyée', 'L’hôte répond avant le {date}. Vous ne payez rien pour l’instant.'],
            Status::Accepted => $isRequest ? ['Votre demande est acceptée', 'Vos dates sont bloquées jusqu’au {date}. Sans paiement, la réservation expire.'] : null,
            Status::Rejected => ['Demande refusée', 'Vous n’avez rien payé.'],
            Status::Confirmed => ['Votre séjour à {city} est réservé', null],
            Status::CancelledByOwner => ['Réservation annulée', $booking->confirmedAt ? 'L’hôte vous rembourse la totalité. Le délai dépend de votre moyen de paiement.' : 'Vous n’avez rien payé.'],
            // En réservation immédiate, le voyageur a quitté la page de paiement : il n'attend rien.
            Status::Expired => $isRequest ? ['Réservation expirée', 'Vous n’avez rien payé.'] : null,
            default => null,
        };
        if ($content) {
            $this->send($booking, $booking->guestUser, $content, Status::Accepted === $booking->status ? 'Confirmer et payer' : 'Voir mes voyages', 'app_trip', ['reference' => $booking->publicReference]);
        }
    }

    private function toHost(Booking $booking, User $manager): void
    {
        $isRequest = BookingMode::Request === $booking->bookingMode;
        $content = match ($booking->status) {
            Status::AwaitingOwner => ['Nouvelle demande de réservation', '{guest} attend votre réponse avant le {date}.'],
            Status::Confirmed => ['Nouvelle réservation confirmée', '{guest} a payé {amount} sur votre compte Stripe.'],
            // L'hôte ne connaît pas une réservation immédiate tant qu'elle n'est pas payée.
            Status::CancelledByGuest => $isRequest ? ['Réservation annulée', '{guest} a annulé avant de payer.'] : null,
            // L'hôte sait déjà ce qu'il a annulé lui-même.
            Status::CancelledByOwner => $this->isCancelledByModerator($booking) ? ['Réservation annulée', 'Notre équipe a annulé cette réservation. Si le voyageur avait payé, il est remboursé depuis votre compte Stripe.'] : null,
            Status::Expired => $isRequest ? ['Réservation expirée', $booking->acceptedAt ? '{guest} n’a pas payé à temps. Vos dates sont de nouveau libres.' : 'Vous n’avez pas répondu à temps.'] : null,
            default => null,
        };
        if ($content) {
            $this->send($booking, $manager, $content, 'Réservations', 'app_host_reservations', []);
        }
    }

    private function isCancelledByModerator(Booking $booking): bool
    {
        return null === $this->em->getRepository(BookingStatusHistory::class)->findOneBy(['booking' => $booking, 'toStatus' => Status::CancelledByOwner])?->changedBy;
    }

    /** @param array{string, ?string} $content titre et texte à traduire */
    private function send(Booking $booking, User $to, array $content, string $button, string $route, array $parameters): void
    {
        $this->notifier->send($to, function () use ($booking, $content, $button, $route, $parameters): array {
            $listing = $booking->listing;
            $amount = $this->format->formatMoney($booking->totalMinor / 10 ** $booking->currency->minorUnit, $booking->currency->code);
            $due = ($booking->paymentDueAt ?? $booking->ownerResponseDueAt)?->setTimezone(new \DateTimeZone($booking->listingTimezone));
            $values = [
                'guest' => $booking->guestUser->profile->firstName ?? $this->translator->trans('Voyageur'),
                'city' => $listing->property->address->city->canonicalName ?? '',
                'amount' => $amount,
                'date' => $due ? $this->format->formatDate($due, 'yMMMMdHm') : '',
            ];

            return [
                'title' => $this->translator->trans($content[0], $values),
                'text' => $content[1] ? $this->translator->trans($content[1], $values) : '',
                'rows' => [
                    $this->translator->trans('Logement') => $listing->translate($this->translator->getLocale())->title ?? $listing->publicReference,
                    $this->translator->trans('Arrivée') => $this->format->formatDate($booking->checkinDate, 'yMMMMd'),
                    $this->translator->trans('Départ') => $this->format->formatDate($booking->checkoutDate, 'yMMMMd'),
                    $this->translator->trans('Voyageurs') => (string) $booking->guestCount,
                    $this->translator->trans('Total') => $amount,
                ],
                'button' => $this->translator->trans($button),
                'route' => $route,
                'parameters' => $parameters,
            ];
        });
    }
}

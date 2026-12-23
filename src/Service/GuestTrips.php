<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Entity\Booking\Booking;
use App\Enum\BookingStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Réservations d'un voyageur, préparées pour les templates. */
final class GuestTrips
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ListingCatalog $catalog,
        private readonly ClockInterface $clock,
        private readonly HostEstablishments $establishments,
    ) {
    }

    /** @return list<array<string, mixed>> triées par date d'arrivée */
    public function findAll(User $guest): array
    {
        return $this->toViews($this->em->getRepository(Booking::class)->findBy(['guestUser' => $guest], ['checkinDate' => 'ASC', 'requestedAt' => 'ASC']));
    }

    public function find(User $guest, string $reference): ?Booking
    {
        return $this->em->getRepository(Booking::class)->findOneBy(['guestUser' => $guest, 'publicReference' => $reference]);
    }

    /**
     * @param list<Booking> $bookings
     *
     * @return list<array<string, mixed>>
     */
    public function toViews(array $bookings): array
    {
        $establishments = $this->establishments->findAll(array_map(static fn (Booking $b) => $b->listing->ownerProfile, $bookings));
        $listings = array_column($this->catalog->toViews(array_values(array_combine(array_map(static fn (Booking $b): string => (string) $b->listing->id, $bookings), array_map(static fn (Booking $b) => $b->listing, $bookings)))), null, 'id');

        return array_map(fn (Booking $b): array => [
            'reference' => $b->publicReference,
            'listing' => $listings[$b->listing->publicReference],
            'checkin' => $b->checkinDate,
            'checkout' => $b->checkoutDate,
            'guests' => $b->guestCount,
            'total' => $b->totalMinor / 10 ** $b->currency->minorUnit,
            'currency' => $b->currency->code,
            'state' => HostBookings::stateOf($b, $this->clock->now()),
            // Les coordonnées ne sont données qu'après la confirmation.
            'establishment' => \in_array($b->status, [BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::Disputed], true) ? $establishments[(string) $b->listing->ownerProfile->id] ?? null : null,
            'address' => $b->listing->property->address,
            'refunded' => BookingStatus::CancelledByOwner === $b->status && null !== $b->confirmedAt,
            'due' => ($b->paymentDueAt ?? $b->ownerResponseDueAt)?->setTimezone(new \DateTimeZone($b->listingTimezone)),
        ], $bookings);
    }
}

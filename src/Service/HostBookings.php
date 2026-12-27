<?php

namespace App\Service;

use App\Entity\Account\OrganizationMember;
use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\Booking\AvailabilityBlock;
use App\Entity\Booking\AvailabilityCalendar;
use App\Entity\Booking\Booking;
use App\Entity\Catalog\Listing;
use App\Entity\Catalog\ListingMedia;
use App\Enum\BlockType;
use App\Enum\BookingStatus;
use App\Enum\ListingStatus;
use App\Enum\OrganizationRole;
use App\Enum\UserStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Réservations, calendrier et revenus des logements qu'un utilisateur gère. */
final class HostBookings
{
    public const MANAGERS = [OrganizationRole::Admin, OrganizationRole::Manager, OrganizationRole::Agent];

    private const BLOCKED_TYPES = [BlockType::OwnerBlock, BlockType::Maintenance, BlockType::Unavailable];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
        private readonly ExchangeRates $rates,
    ) {
    }

    /**
     * @param list<OrganizationRole> $roles
     *
     * @return list<OwnerProfile>
     */
    public function findOwners(User $user, array $roles = self::MANAGERS): array
    {
        return $this->em->createQuery('SELECT o FROM '.OwnerProfile::class.' o WHERE o.user = :user OR o.organization IN (SELECT IDENTITY(m.organization) FROM '.OrganizationMember::class.' m WHERE m.user = :user AND m.revokedAt IS NULL AND m.role IN (:roles)) ORDER BY o.publicName')
            ->setParameter('user', $user)->setParameter('roles', $roles)->getResult();
    }

    /**
     * @param list<OwnerProfile> $owners
     *
     * @return list<string> ids des propriétaires qui ont une annonce en ligne
     */
    public function findPublishedOwners(array $owners): array
    {
        return array_map('strval', $this->em->createQuery('SELECT DISTINCT IDENTITY(l.ownerProfile) FROM '.Listing::class.' l WHERE l.ownerProfile IN (:owners) AND l.status = :status AND l.deletedAt IS NULL')
            ->setParameter('owners', $owners)->setParameter('status', ListingStatus::Published)->getSingleColumnResult());
    }

    /**
     * @param list<OrganizationRole> $roles
     *
     * @return list<User> personnes qui gèrent les annonces d'un propriétaire
     */
    public function findManagers(OwnerProfile $owner, array $roles = self::MANAGERS): array
    {
        return $this->em->createQuery('SELECT u FROM '.User::class.' u WHERE u.status = :active AND u.deletedAt IS NULL AND (u = :user OR u IN (SELECT IDENTITY(m.user) FROM '.OrganizationMember::class.' m WHERE m.organization = :organization AND m.revokedAt IS NULL AND m.role IN (:roles)))')
            ->setParameter('active', UserStatus::Active)->setParameter('user', $owner->user)
            ->setParameter('organization', $owner->organization)->setParameter('roles', $roles)->getResult();
    }

    /** @return array<string, array{id: string, entity: Listing, title: string, city: string, country: string, guests: int, status: string, price: float|int, currency: string, photo: ?string}> indexées par référence */
    public function getListings(User $user): array
    {
        $listings = $this->em->createQuery('SELECT l, t FROM '.Listing::class.' l LEFT JOIN l.translations t WHERE l.ownerProfile IN (:owners) AND l.deletedAt IS NULL ORDER BY l.publicReference')
            ->setParameter('owners', $this->findOwners($user))->getResult();
        $photos = [];
        foreach ($this->em->createQuery('SELECT m, a FROM '.ListingMedia::class.' m JOIN m.mediaAsset a WHERE m.listing IN (:listings) AND m.isCover = true')->setParameter('listings', $listings)->getResult() as $media) {
            $photos[(string) $media->listing->id] = $media->mediaAsset->storageKey;
        }

        $views = [];
        foreach ($listings as $listing) {
            $translation = $listing->translate($this->translator->getLocale());
            $views[$listing->publicReference] = [
                'id' => $listing->publicReference,
                'entity' => $listing,
                'title' => $translation->title ?? $listing->publicReference,
                'city' => $listing->property->address->city->canonicalName ?? '',
                'country' => $listing->country->iso2,
                'guests' => $listing->property->maxGuests ?? 1,
                'status' => ListingStatus::Published === $listing->status && $listing->expiresAt && $listing->expiresAt <= $this->clock->now() ? 'expired' : $listing->status->value,
                'price' => ($listing->priceAmountMinor ?? 0) / 10 ** ($listing->currency->minorUnit ?? 2),
                'currency' => $listing->currency->code ?? 'EUR',
                'photo' => $photos[(string) $listing->id] ?? null,
            ];
        }

        return $views;
    }

    public function findBooking(User $user, string $reference): ?Booking
    {
        return $this->em->getRepository(Booking::class)->findOneBy(['publicReference' => $reference, 'ownerProfile' => $this->findOwners($user)]);
    }

    public function hasBooked(User $guest, Listing $listing): bool
    {
        return 0 < $this->em->getRepository(Booking::class)->count(['guestUser' => $guest, 'listing' => $listing]);
    }

    /** @return list<array<string, mixed>> triées par date d'arrivée */
    public function getReservations(User $user): array
    {
        $listings = $this->getListings($user);
        $bookings = $this->em->createQuery('SELECT b, u, p, c FROM '.Booking::class.' b JOIN b.guestUser u LEFT JOIN u.profile p JOIN b.currency c WHERE b.listing IN (:listings) ORDER BY b.checkinDate, b.requestedAt')
            ->setParameter('listings', array_column($listings, 'entity'))->getResult();

        return array_map(fn (Booking $b): array => [
            'id' => $b->publicReference,
            'listing' => $listings[$b->listing->publicReference],
            'guest' => $b->guestUser->profile->firstName ?? $this->translator->trans('Voyageur'),
            'guests' => $b->guestCount,
            'checkin' => $b->checkinDate,
            'checkout' => $b->checkoutDate,
            'total' => $b->totalMinor / 10 ** $b->currency->minorUnit,
            'currency' => $b->currency->code,
            'state' => self::stateOf($b, $this->clock->now()),
        ], $bookings);
    }

    public static function stateOf(Booking $booking, \DateTimeImmutable $now): string
    {
        $today = $now->setTimezone(new \DateTimeZone($booking->listingTimezone))->format('Y-m-d');
        $checkin = $booking->checkinDate->format('Y-m-d');
        $checkout = $booking->checkoutDate->format('Y-m-d');

        return match ($booking->status) {
            BookingStatus::Draft, BookingStatus::Pending, BookingStatus::AwaitingOwner => 'pending',
            BookingStatus::Accepted => 'unpaid',
            BookingStatus::Rejected => 'declined',
            BookingStatus::Expired => 'expired',
            BookingStatus::CancelledByGuest, BookingStatus::CancelledByOwner => 'cancelled',
            BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::Disputed => match (true) {
                $checkout < $today => 'past',
                $checkout === $today => 'leaving',
                $checkin === $today => 'arriving',
                $checkin < $today => 'current',
                default => 'upcoming',
            },
        };
    }

    /**
     * Jours d'un mois : null pour les cases vides avant le 1er (semaine commençant le lundi).
     *
     * @return list<array{date: \DateTimeImmutable, state: string, guest: ?string}|null>
     */
    public function getCalendar(User $user, Listing $listing, \DateTimeImmutable $month): array
    {
        $reservations = array_filter($this->getReservations($user), static fn (array $r): bool => $r['listing']['entity'] === $listing && !\in_array($r['state'], ['declined', 'expired', 'cancelled'], true));
        // Une demande en attente ne doit pas cacher un séjour confirmé aux mêmes dates.
        usort($reservations, static fn (array $a, array $b): int => ('pending' === $b['state']) <=> ('pending' === $a['state']));
        $blocks = $this->em->createQuery('SELECT b FROM '.AvailabilityBlock::class.' b JOIN b.calendar c WHERE c.listing = :listing AND b.blockType IN (:types)')
            ->setParameter('listing', $listing)->setParameter('types', self::BLOCKED_TYPES)->getResult();
        $today = $this->clock->now()->format('Y-m-d');
        $days = array_fill(0, (int) $month->format('N') - 1, null);

        for ($day = $month; $day->format('Y-m') === $month->format('Y-m'); $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            $covers = static fn (\DateTimeImmutable $from, \DateTimeImmutable $to): bool => $from->format('Y-m-d') <= $date && $date < $to->format('Y-m-d');
            $blocked = array_any($blocks, static fn (AvailabilityBlock $b): bool => $covers($b->startDate, $b->endDate));
            $state = $date < $today ? 'past' : ($blocked ? 'blocked' : 'free');
            $guest = null;
            foreach ($reservations as $reservation) {
                if ($covers($reservation['checkin'], $reservation['checkout'])) {
                    $state = 'pending' === $reservation['state'] ? ($blocked ? 'blocked' : 'pending') : 'booked';
                    $guest = $reservation['guest'];
                }
            }
            $days[] = ['date' => $day, 'state' => $state, 'guest' => $guest];
        }

        return $days;
    }

    /** Bloque ou rouvre une nuit, sauf si elle est passée ou réservée. */
    public function toggleNight(User $user, Listing $listing, \DateTimeImmutable $date): void
    {
        if ($date->format('Y-m-d') < $this->clock->now()->format('Y-m-d')) {
            return;
        }
        $this->em->wrapInTransaction(function () use ($user, $listing, $date): void {
            // Même verrou que BookingManager : une réservation ne peut pas arriver pendant le blocage.
            $this->em->lock($listing, LockMode::PESSIMISTIC_WRITE);
            $next = $date->modify('+1 day');
            $block = $this->em->createQuery('SELECT b FROM '.AvailabilityBlock::class.' b JOIN b.calendar c WHERE c.listing = :listing AND b.startDate <= :date AND b.endDate > :date')
                ->setParameter('listing', $listing)->setParameter('date', $date->format('Y-m-d'))->getOneOrNullResult();
            if ($block) {
                if (!\in_array($block->blockType, self::BLOCKED_TYPES, true)) {
                    return;
                }
                // La période est coupée en deux autour de la nuit rouverte. Elle est supprimée
                // d'abord, sinon la base voit un chevauchement.
                $this->em->remove($block);
                $this->em->flush();
                if ($block->startDate < $date) {
                    $this->em->persist($this->createBlock($block->calendar, $block->startDate, $date, $block->blockType, $block->reason, $user));
                }
                if ($block->endDate > $next) {
                    $this->em->persist($this->createBlock($block->calendar, $next, $block->endDate, $block->blockType, $block->reason, $user));
                }

                return;
            }

            $booked = $this->em->createQuery('SELECT COUNT(b.id) FROM '.Booking::class.' b WHERE b.listing = :listing AND b.checkinDate <= :date AND b.checkoutDate > :date AND b.status IN (:statuses)')
                ->setParameter('listing', $listing)->setParameter('date', $date->format('Y-m-d'))->setParameter('statuses', StayQuote::BLOCKING_STATUSES)->getSingleScalarResult();
            if ($booked) {
                return;
            }
            $calendar = $this->em->getRepository(AvailabilityCalendar::class)->findOneBy(['listing' => $listing]);
            if (!$calendar) {
                $calendar = new AvailabilityCalendar();
                $calendar->listing = $listing;
                $calendar->timezoneName = $listing->property->address->timezoneName ?? $listing->country->defaultTimezone ?? 'UTC';
                $this->em->persist($calendar);
            }
            $this->em->persist($this->createBlock($calendar, $date, $next, BlockType::OwnerBlock, null, $user));
        });
    }

    /**
     * Séjours payés, rangés par mois d'arrivée. Le graphique n'a qu'une échelle : la devise la plus fréquente.
     * Les autres montants sont convertis au taux du jour, ou absents si leur taux manque.
     *
     * @param list<array<string, mixed>> $reservations
     *
     * @return array{currency: string, step: int, months: list<array{date: \DateTimeImmutable, amount: float|int}>, current: float|int, upcoming: float|int, year: float|int}
     */
    public function getEarnings(array $reservations): array
    {
        $current = $this->clock->now()->modify('first day of this month midnight');
        $paid = array_filter($reservations, static fn (array $r): bool => !\in_array($r['state'], ['pending', 'unpaid', 'declined', 'expired', 'cancelled'], true));
        $counts = array_count_values(array_column($paid, 'currency'));
        arsort($counts);
        $currency = array_key_first($counts) ?? 'EUR';
        $amounts = [];
        $upcoming = 0;
        foreach ($paid as $reservation) {
            if ($currency !== $reservation['currency']) {
                $converted = $this->rates->convert($reservation['total'], $reservation['currency'], $currency);
                if (null === $converted) {
                    continue;
                }
                $reservation['total'] = round($converted);
            }
            if ('upcoming' === $reservation['state']) {
                $upcoming += $reservation['total'];
            } else {
                $month = $reservation['checkin']->format('Y-m');
                $amounts[$month] = ($amounts[$month] ?? 0) + $reservation['total'];
            }
        }
        $months = [];
        for ($i = 11; $i >= 0; --$i) {
            $date = $current->modify(\sprintf('-%d months', $i));
            $months[] = ['date' => $date, 'amount' => $amounts[$date->format('Y-m')] ?? 0];
        }

        // Au plus dix lignes sur le graphique, quelle que soit la devise.
        $step = 2000;
        while (max(array_column($months, 'amount')) > 10 * $step) {
            $step *= 5;
        }

        return ['currency' => $currency, 'step' => $step, 'months' => $months, 'current' => $months[11]['amount'], 'upcoming' => $upcoming, 'year' => array_sum(array_column($months, 'amount'))];
    }

    private function createBlock(AvailabilityCalendar $calendar, \DateTimeImmutable $start, \DateTimeImmutable $end, BlockType $type, ?string $reason, User $user): AvailabilityBlock
    {
        $block = new AvailabilityBlock();
        $block->calendar = $calendar;
        $block->startDate = $start;
        $block->endDate = $end;
        $block->blockType = $type;
        $block->reason = $reason;
        $block->createdBy = $user;

        return $block;
    }
}

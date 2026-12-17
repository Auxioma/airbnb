<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Espace hôte de démonstration : les données de départ sont fictives et les
 * modifications restent en session. À remplacer par des repositories Doctrine.
 */
final class HostSpace
{
    private const LISTINGS = 'host_listings';
    private const DECISIONS = 'host_decisions';
    private const BLOCKED = 'host_blocked';

    public const PHOTOS = ['villa-piscine', 'appart', 'salon-bleu', 'loft', 'studio', 'maison', 'cabane', 'foret', 'maison-rouge', 'plage', 'resort', 'salon'];

    private const DEFAULT_LISTINGS = [
        1 => ['id' => 1, 'title' => 'Villa contemporaine avec piscine', 'city' => 'Marbella', 'country' => 'Espagne', 'price' => 320, 'guests' => 8, 'bedrooms' => 4, 'beds' => 5, 'baths' => 3, 'photo' => 'villa-piscine', 'description' => 'Villa lumineuse avec piscine privée et terrasse.', 'published' => true],
        8 => ['id' => 8, 'title' => 'Appartement végétal et cosy', 'city' => 'Lyon', 'country' => 'France', 'price' => 95, 'guests' => 3, 'bedrooms' => 1, 'beds' => 2, 'baths' => 1, 'photo' => 'appart', 'description' => 'Appartement calme, rempli de plantes.', 'published' => true],
        11 => ['id' => 11, 'title' => 'Appartement élégant près du port', 'city' => 'Nice', 'country' => 'France', 'price' => 150, 'guests' => 4, 'bedrooms' => 2, 'beds' => 2, 'baths' => 1, 'photo' => 'salon-bleu', 'description' => 'À cinq minutes à pied du port et de la plage.', 'published' => true],
    ];

    /** Arrivée et départ sont exprimés en jours par rapport à aujourd'hui. */
    private const RESERVATIONS = [
        ['id' => 1, 'listing' => 11, 'guest' => 'Julien', 'from' => -8, 'to' => -3, 'guests' => 2, 'price' => 150, 'status' => 'confirmed'],
        ['id' => 2, 'listing' => 8, 'guest' => 'Nora', 'from' => -7, 'to' => -2, 'guests' => 1, 'price' => 95, 'status' => 'confirmed'],
        ['id' => 3, 'listing' => 8, 'guest' => 'Camille', 'from' => -2, 'to' => 1, 'guests' => 2, 'price' => 95, 'status' => 'confirmed'],
        ['id' => 4, 'listing' => 1, 'guest' => 'Thomas', 'from' => 0, 'to' => 4, 'guests' => 6, 'price' => 320, 'status' => 'confirmed'],
        ['id' => 5, 'listing' => 11, 'guest' => 'Inès', 'from' => 3, 'to' => 7, 'guests' => 4, 'price' => 150, 'status' => 'pending'],
        ['id' => 6, 'listing' => 8, 'guest' => 'Marc', 'from' => 6, 'to' => 9, 'guests' => 2, 'price' => 95, 'status' => 'confirmed'],
        ['id' => 7, 'listing' => 1, 'guest' => 'Sofia', 'from' => 10, 'to' => 15, 'guests' => 7, 'price' => 320, 'status' => 'pending'],
        ['id' => 8, 'listing' => 1, 'guest' => 'Paul', 'from' => 20, 'to' => 24, 'guests' => 5, 'price' => 320, 'status' => 'confirmed'],
    ];

    /** Revenus des 11 mois précédents, du plus ancien au plus récent. */
    private const PAST_EARNINGS = [1840, 2110, 2460, 3120, 3890, 4750, 5980, 6240, 4310, 3050, 2280];

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function getListings(): array
    {
        return $this->session()->get(self::LISTINGS, self::DEFAULT_LISTINGS);
    }

    public function saveListing(?int $id, array $data): void
    {
        $listings = $this->getListings();
        $id ??= max(100, ...array_keys($listings)) + 1;
        $listings[$id] = ['id' => $id, 'published' => $listings[$id]['published'] ?? true, ...$data];
        $this->session()->set(self::LISTINGS, $listings);
    }

    public function togglePublished(int $id): void
    {
        $listings = $this->getListings();
        $listings[$id]['published'] = !$listings[$id]['published'];
        $this->session()->set(self::LISTINGS, $listings);
    }

    /** @return list<array<string, mixed>> Réservations triées par date d'arrivée */
    public function getReservations(): array
    {
        $today = new \DateTimeImmutable('today');
        $decisions = $this->session()->get(self::DECISIONS, []);
        $listings = $this->getListings();

        return array_map(static function (array $row) use ($today, $decisions, $listings): array {
            $status = $decisions[$row['id']] ?? $row['status'];

            return [
                'id' => $row['id'],
                'listing' => $listings[$row['listing']],
                'guest' => $row['guest'],
                'guests' => $row['guests'],
                'checkin' => $today->modify(\sprintf('%+d days', $row['from'])),
                'checkout' => $today->modify(\sprintf('%+d days', $row['to'])),
                'total' => ($row['to'] - $row['from']) * $row['price'],
                'state' => match (true) {
                    'confirmed' !== $status => $status,
                    $row['to'] < 0 => 'past',
                    0 === $row['to'] => 'leaving',
                    0 === $row['from'] => 'arriving',
                    $row['from'] < 0 => 'current',
                    default => 'upcoming',
                },
            ];
        }, self::RESERVATIONS);
    }

    /** Accepte ou refuse une demande encore en attente. */
    public function decide(int $reservationId, bool $accept): bool
    {
        foreach ($this->getReservations() as $reservation) {
            if ($reservation['id'] === $reservationId && 'pending' === $reservation['state']) {
                $decisions = $this->session()->get(self::DECISIONS, []);
                $decisions[$reservationId] = $accept ? 'confirmed' : 'declined';
                $this->session()->set(self::DECISIONS, $decisions);

                return true;
            }
        }

        return false;
    }

    /**
     * Jours d'un mois : null pour les cases vides avant le 1er (semaine commençant le lundi).
     *
     * @return list<array{date: \DateTimeImmutable, state: string, guest: ?string}|null>
     */
    public function getCalendar(int $listingId, \DateTimeImmutable $month): array
    {
        $today = new \DateTimeImmutable('today');
        $blocked = $this->session()->get(self::BLOCKED, [])[$listingId] ?? [];
        $reservations = array_filter($this->getReservations(), static fn (array $r): bool => $r['listing']['id'] === $listingId && 'declined' !== $r['state']);
        $days = array_fill(0, (int) $month->format('N') - 1, null);

        for ($day = $month; $day->format('Y-m') === $month->format('Y-m'); $day = $day->modify('+1 day')) {
            $state = $day < $today ? 'past' : (\in_array($day->format('Y-m-d'), $blocked, true) ? 'blocked' : 'free');
            $guest = null;
            foreach ($reservations as $reservation) {
                if ($day >= $reservation['checkin'] && $day < $reservation['checkout']) {
                    $state = 'pending' === $reservation['state'] ? 'pending' : 'booked';
                    $guest = $reservation['guest'];
                }
            }
            $days[] = ['date' => $day, 'state' => $state, 'guest' => $guest];
        }

        return $days;
    }

    /** Bloque ou rouvre une nuit, sauf si elle est passée ou réservée. */
    public function toggleNight(int $listingId, \DateTimeImmutable $date): void
    {
        $days = array_filter($this->getCalendar($listingId, $date->modify('first day of this month')));
        $state = array_column(array_map(static fn (array $d): array => [$d['date']->format('Y-m-d'), $d['state']], $days), 1, 0)[$date->format('Y-m-d')];
        if (!\in_array($state, ['free', 'blocked'], true)) {
            return;
        }

        $blocked = $this->session()->get(self::BLOCKED, []);
        $nights = $blocked[$listingId] ?? [];
        $night = $date->format('Y-m-d');
        $blocked[$listingId] = 'blocked' === $state ? array_values(array_diff($nights, [$night])) : [...$nights, $night];
        $this->session()->set(self::BLOCKED, $blocked);
    }

    /** @return array{months: list<array{date: \DateTimeImmutable, amount: int}>, current: int, upcoming: int, year: int} */
    public function getEarnings(): array
    {
        $month = new \DateTimeImmutable('first day of this month midnight');
        $current = $upcoming = 0;
        foreach ($this->getReservations() as $reservation) {
            if (\in_array($reservation['state'], ['pending', 'declined'], true)) {
                continue;
            }
            // Les séjours sont versés à l'arrivée.
            if ('upcoming' === $reservation['state']) {
                $upcoming += $reservation['total'];
            } elseif ($reservation['checkin'] >= $month) {
                $current += $reservation['total'];
            }
        }

        $months = [];
        foreach ([...self::PAST_EARNINGS, $current] as $i => $amount) {
            $months[] = ['date' => $month->modify(\sprintf('-%d months', 11 - $i)), 'amount' => $amount];
        }

        return ['months' => $months, 'current' => $current, 'upcoming' => $upcoming, 'year' => array_sum(array_column($months, 'amount'))];
    }

    private function session(): \Symfony\Component\HttpFoundation\Session\SessionInterface
    {
        return $this->requestStack->getSession();
    }
}

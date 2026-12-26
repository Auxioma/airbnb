<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Entity\Catalog\Listing;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;

/** Vues et réservations des annonces d'un hôte (section 9 du cahier des charges). */
final class ListingStatistics
{
    public const WEEKS = 'semaines';
    public const MONTHS = 'mois';

    private const BUCKETS = 12;
    private const ROBOTS = '/bot|crawl|spider|slurp|preview|headless|facebookexternalhit|curl|wget|python|java\/|^$/i';

    public function __construct(
        private readonly Connection $db,
        private readonly HostBookings $hosts,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Ne compte ni les robots, ni les pages chargées d'avance par le navigateur, ni les gestionnaires de l'annonce. */
    public function recordView(Listing $listing, Request $request, ?User $user): void
    {
        if (preg_match(self::ROBOTS, $request->headers->get('User-Agent', '')) || str_contains($request->headers->get('Sec-Purpose', $request->headers->get('Purpose', '')), 'prefetch')) {
            return;
        }
        if ($user && \in_array($listing->ownerProfile, $this->hosts->findOwners($user), true)) {
            return;
        }
        $this->db->executeStatement(
            'INSERT INTO listing_daily_views (id, listing_id, day, views) VALUES (gen_random_uuid(), ?, ?, 1) ON CONFLICT (listing_id, day) DO UPDATE SET views = listing_daily_views.views + 1',
            [(string) $listing->id, $this->today()->format('Y-m-d')],
        );
    }

    /**
     * @return array{
     *     since: ?\DateTimeImmutable,
     *     buckets: list<array{date: \DateTimeImmutable, views: int}>,
     *     listings: list<array{id: string, title: string, city: string, views: int, requests: int, confirmed: int, rate: ?float}>,
     *     totals: array{views: int, requests: int, confirmed: int, rate: ?float},
     * } since : premier jour compté. rate : part des vues suivies d'une demande
     */
    public function getReport(User $user, string $period): array
    {
        $listings = $this->hosts->getListings($user);
        $ids = array_map(static fn (array $l): string => (string) $l['entity']->id, array_values($listings));
        $starts = $this->getStarts($period);
        $types = ['ids' => ArrayParameterType::STRING];
        $parameters = ['ids' => $ids, 'start' => $starts[0]->format('Y-m-d')];

        $views = array_fill_keys($ids, 0);
        $buckets = array_map(static fn (\DateTimeImmutable $date): array => ['date' => $date, 'views' => 0], $starts);
        foreach ($this->db->fetchAllAssociative('SELECT listing_id, day, views FROM listing_daily_views WHERE listing_id IN (:ids) AND day >= :start', $parameters, $types) as $row) {
            $views[$row['listing_id']] += $row['views'];
            foreach (array_reverse($buckets, true) as $i => $bucket) {
                if ($row['day'] >= $bucket['date']->format('Y-m-d')) {
                    $buckets[$i]['views'] += $row['views'];
                    break;
                }
            }
        }
        $since = $this->db->fetchOne('SELECT MIN(day) FROM listing_daily_views WHERE listing_id IN (:ids)', $parameters, $types) ?: null;
        // Une demande plus ancienne que le comptage des vues fausserait le taux.
        $bookings = $this->db->fetchAllAssociativeIndexed(<<<'SQL'
            SELECT listing_id, COUNT(*) AS requests, COUNT(confirmed_at) AS confirmed, COUNT(*) FILTER (WHERE requested_at >= :since) AS counted
            FROM bookings WHERE listing_id IN (:ids) AND status <> 'draft' AND requested_at >= :start GROUP BY listing_id
            SQL, $parameters + ['since' => $since ?? '9999-12-31'], $types);

        $rows = [];
        $counted = 0;
        foreach (array_values($listings) as $i => $listing) {
            $booking = $bookings[$ids[$i]] ?? ['requests' => 0, 'confirmed' => 0, 'counted' => 0];
            $counted += $booking['counted'];
            $rows[] = [
                'id' => $listing['id'], 'title' => $listing['title'], 'city' => $listing['city'], 'views' => $views[$ids[$i]],
                'requests' => $booking['requests'], 'confirmed' => $booking['confirmed'], 'rate' => self::rate($booking['counted'], $views[$ids[$i]]),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => [$b['views'], $b['requests']] <=> [$a['views'], $a['requests']]);
        $total = array_sum($views);

        return [
            'since' => $since ? new \DateTimeImmutable($since) : null,
            'buckets' => $buckets,
            'listings' => $rows,
            'totals' => ['views' => $total, 'requests' => array_sum(array_column($rows, 'requests')), 'confirmed' => array_sum(array_column($rows, 'confirmed')), 'rate' => self::rate($counted, $total)],
        ];
    }

    /** @return list<\DateTimeImmutable> début des douze semaines qui finissent aujourd'hui, ou des douze derniers mois */
    private function getStarts(string $period): array
    {
        $today = $this->today();

        return array_map(static fn (int $i): \DateTimeImmutable => self::MONTHS === $period
            ? $today->modify('first day of this month')->modify("-$i months")
            : $today->modify('-'.($i * 7 + 6).' days'), range(self::BUCKETS - 1, 0));
    }

    private function today(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone(date_default_timezone_get()))->modify('midnight');
    }

    /** Sans vue, ou avec plus de demandes que de vues, un taux n'a pas de sens. */
    private static function rate(int $requests, int $views): ?float
    {
        return $views > 0 && $requests <= $views ? $requests / $views : null;
    }
}

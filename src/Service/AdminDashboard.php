<?php

namespace App\Service;

use App\Enum\ListingStatus;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** Chiffres du tableau de bord de l'administration (section 2.2 du cahier des charges). */
final class AdminDashboard
{
    private const RATE_PERIOD = '-90 days';

    public function __construct(private readonly Connection $db, private readonly ClockInterface $clock)
    {
    }

    /** @return array<string, int> tâches en attente */
    public function getTasks(): array
    {
        return array_map(intval(...), $this->db->fetchAssociative(<<<'SQL'
            SELECT
                (SELECT COUNT(*) FROM listings WHERE status = 'pending_review' AND deleted_at IS NULL) AS listings,
                (SELECT COUNT(*) FROM listing_reports WHERE status = 'open') AS reports,
                (SELECT COUNT(*) FROM booking_reports WHERE status = 'open') AS booking_reports,
                (SELECT COUNT(*) FROM reviews r WHERE r.status = 'pending' OR EXISTS (SELECT 1 FROM review_reports p WHERE p.review_id = r.id AND p.status = 'open')) AS reviews,
                (SELECT COUNT(*) FROM registration_numbers r JOIN properties p ON p.id = r.property_id WHERE r.status = 'declared' AND p.deleted_at IS NULL) AS registrations,
                (SELECT COUNT(*) FROM privacy_requests WHERE status = 'open') AS privacy
            SQL));
    }

    /**
     * Le revenu mensuel récurrent compte les abonnements actifs, avec les réductions permanentes. Un prix annuel est divisé par douze.
     *
     * @return array{listings: int, hosts: int, subscriptions: int, mrr: float}
     */
    public function getTotals(): array
    {
        $row = $this->db->fetchAssociative(<<<'SQL'
            SELECT
                (SELECT COUNT(*) FROM listings WHERE status = :published AND deleted_at IS NULL AND (expires_at IS NULL OR expires_at > :now)) AS listings,
                (SELECT COUNT(DISTINCT ur.user_id) FROM user_roles ur JOIN roles r ON r.id = ur.role_id AND r.code = 'owner' JOIN users u ON u.id = ur.user_id WHERE u.deleted_at IS NULL) AS hosts,
                COUNT(s.id) AS subscriptions,
                COALESCE(SUM(s.unit_price_amount_minor * (1 - CASE WHEN c.is_recurring THEN c.percent_off ELSE 0 END / 100.0) / (p.interval_count * CASE p.billing_interval WHEN 'year' THEN 12 ELSE 1 END)), 0) / 100 AS mrr
            FROM subscriptions s
            JOIN subscription_plans p ON p.id = s.subscription_plan_id
            JOIN currencies currency ON currency.id = s.currency_id AND currency.code = 'EUR'
            LEFT JOIN promotion_codes c ON c.id = s.promotion_code_id
            WHERE s.status = 'active'
            SQL, ['published' => ListingStatus::Published->value, 'now' => $this->now()]);

        return ['listings' => (int) $row['listings'], 'hosts' => (int) $row['hosts'], 'subscriptions' => (int) $row['subscriptions'], 'mrr' => round((float) $row['mrr'], 2)];
    }

    /**
     * Demandes des 90 derniers jours. Un taux est null sans demande terminée.
     *
     * @return array{confirmed: ?float, cancelled: ?float, hours: ?float} parts entre 0 et 1, délai moyen d'acceptation en heures
     */
    public function getRates(): array
    {
        $row = $this->db->fetchAssociative(<<<'SQL'
            SELECT
                COUNT(*) FILTER (WHERE confirmed_at IS NOT NULL)::float / NULLIF(COUNT(*) FILTER (WHERE status NOT IN ('draft', 'pending', 'awaiting_owner', 'accepted')), 0) AS confirmed,
                COUNT(*) FILTER (WHERE confirmed_at IS NOT NULL AND cancelled_at IS NOT NULL)::float / NULLIF(COUNT(*) FILTER (WHERE confirmed_at IS NOT NULL), 0) AS cancelled,
                AVG(EXTRACT(EPOCH FROM accepted_at - requested_at) / 3600) FILTER (WHERE booking_mode = 'request') AS hours
            FROM bookings WHERE requested_at >= :start
            SQL, ['start' => $this->now(self::RATE_PERIOD)]);

        return array_map(static fn (mixed $value): ?float => null === $value ? null : (float) $value, $row);
    }

    /** @return list<array{date: \DateTimeImmutable, value: float}> réservations confirmées sur douze mois */
    public function getBookings(): array
    {
        return $this->byMonth("SELECT to_char(confirmed_at, 'YYYY-MM'), COUNT(*) FROM bookings WHERE confirmed_at >= :start GROUP BY 1");
    }

    /** @return list<array{date: \DateTimeImmutable, value: float}> abonnements encaissés hors taxe, sans les sommes remboursées, en euros, sur douze mois */
    public function getRevenue(): array
    {
        return $this->byMonth("SELECT to_char(i.paid_at, 'YYYY-MM'), SUM(i.subtotal_minor - COALESCE((SELECT SUM(r.amount_minor - COALESCE(r.tax_amount_minor, 0)) FROM refunds r JOIN payment_transactions p ON p.id = r.payment_transaction_id WHERE p.invoice_id = i.id AND r.status <> 'failed'), 0)) / 100.0 FROM invoices i JOIN currencies c ON c.id = i.currency_id AND c.code = 'EUR' WHERE i.status = 'paid' AND i.subscription_id IS NOT NULL AND i.paid_at >= :start GROUP BY 1");
    }

    /** @return list<array{date: \DateTimeImmutable, value: float}> */
    private function byMonth(string $sql): array
    {
        // Une date Y-m-d est lue par PostgreSQL dans le fuseau de la connexion, le même que celui de PHP.
        $first = $this->clock->now()->setTimezone(new \DateTimeZone(date_default_timezone_get()))->modify('first day of this month midnight');
        $values = $this->db->fetchAllKeyValue($sql, ['start' => $first->modify('-11 months')->format('Y-m-d')]);
        $months = [];
        for ($i = 11; $i >= 0; --$i) {
            $date = $first->modify("-$i months");
            $months[] = ['date' => $date, 'value' => (float) ($values[$date->format('Y-m')] ?? 0)];
        }

        return $months;
    }

    private function now(string $change = '+0 days'): string
    {
        return $this->clock->now()->modify($change)->format(\DATE_ATOM);
    }
}

<?php

namespace App\Service;

use App\Entity\Audit\AuditLog;
use App\Entity\Billing\PaymentTransaction;
use App\Entity\Billing\Refund;
use App\Entity\Booking\Booking;
use App\Entity\Booking\BookingPriceLine;
use App\Entity\Booking\BookingStatusHistory;
use App\Enum\BookingStatus;
use Doctrine\ORM\EntityManagerInterface;

/** Recherche et consultation des réservations dans l'administration (section 11.4 du cahier des charges). */
final class BookingDirectory
{
    public const PAGE_SIZE = 50;

    private const FROM = <<<'SQL'
        FROM bookings b
        JOIN listings l ON l.id = b.listing_id
        JOIN owner_profiles o ON o.id = b.owner_profile_id
        JOIN users u ON u.id = b.guest_user_id
        JOIN currencies c ON c.id = b.currency_id
        LEFT JOIN user_profiles p ON p.user_id = u.id
        LEFT JOIN listing_translations t ON t.listing_id = l.id AND t.locale = l.publication_locale
        SQL;

    private const MATCHES = "concat_ws(' ', b.public_reference, l.public_reference, t.title, o.public_name, p.first_name, p.last_name, u.email) ILIKE :search";

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return array<string, int> nombre de réservations trouvées par état */
    public function countByStatus(string $search): array
    {
        return $this->em->getConnection()->fetchAllKeyValue('SELECT b.status, COUNT(*) '.self::FROM.' WHERE '.self::MATCHES.' GROUP BY b.status', ['search' => self::pattern($search)]);
    }

    /** @return list<array<string, mixed>> les demandes les plus récentes d'abord */
    public function search(string $search, ?BookingStatus $status, int $page): array
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT b.public_reference, b.status, b.checkin_date, b.checkout_date, b.requested_at, b.total_minor, c.code AS currency, c.minor_unit, l.public_reference AS listing, t.title, o.public_name AS owner, u.email, p.first_name, p.last_name '
            .self::FROM.' WHERE '.self::MATCHES.($status ? ' AND b.status = :status' : '').' ORDER BY b.requested_at DESC, b.id DESC LIMIT '.self::PAGE_SIZE.' OFFSET '.(($page - 1) * self::PAGE_SIZE),
            ['search' => self::pattern($search)] + ($status ? ['status' => $status->value] : []),
        );

        return array_map(static fn (array $row): array => [
            'reference' => $row['public_reference'],
            'status' => $row['status'],
            'checkin' => new \DateTimeImmutable($row['checkin_date']),
            'checkout' => new \DateTimeImmutable($row['checkout_date']),
            'requested_at' => new \DateTimeImmutable($row['requested_at']),
            'total' => $row['total_minor'] / 10 ** $row['minor_unit'],
            'currency' => $row['currency'],
            'listing' => $row['listing'],
            'title' => $row['title'],
            'owner' => $row['owner'],
            'guest' => trim($row['first_name'].' '.$row['last_name']) ?: $row['email'],
            'email' => $row['email'],
        ], $rows);
    }

    public function find(string $reference): ?Booking
    {
        return $this->em->getRepository(Booking::class)->findOneBy(['publicReference' => $reference]);
    }

    /** @return array{history: list<BookingStatusHistory>, lines: list<BookingPriceLine>, payments: list<PaymentTransaction>, refunds: list<Refund>, logs: list<AuditLog>} logs : annulations par un modérateur */
    public function getDetails(Booking $booking): array
    {
        $payments = $this->em->getRepository(PaymentTransaction::class)->findBy(['booking' => $booking], ['createdAt' => 'ASC']);

        return [
            // Deux changements dans la même seconde gardent leur ordre grâce à l'identifiant.
            'history' => $this->em->getRepository(BookingStatusHistory::class)->findBy(['booking' => $booking], ['createdAt' => 'ASC', 'id' => 'ASC']),
            'lines' => $this->em->getRepository(BookingPriceLine::class)->findBy(['booking' => $booking], ['sortOrder' => 'ASC']),
            'payments' => $payments,
            'refunds' => $this->em->getRepository(Refund::class)->findBy(['paymentTransaction' => $payments], ['id' => 'ASC']),
            'logs' => $this->em->getRepository(AuditLog::class)->findBy(['entityType' => 'booking', 'entityId' => $booking->id, 'action' => BookingManager::CANCELLED_BY_MODERATOR], ['id' => 'ASC']),
        ];
    }

    private static function pattern(string $search): string
    {
        return '%'.addcslashes($search, '\\%_').'%';
    }
}

<?php

namespace App\Service;

use App\Entity\Booking\AvailabilityBlock;
use App\Entity\Booking\Booking;
use App\Entity\Booking\BookingPriceLine;
use App\Entity\Catalog\Listing;
use App\Entity\Catalog\ListingFee;
use App\Entity\Catalog\ListingPriceRule;
use App\Entity\Catalog\ListingSeasonalPrice;
use App\Enum\BlockType;
use App\Enum\BookingStatus;
use App\Enum\FeeCalculation;
use App\Enum\PriceLineType;
use App\Enum\PricePeriod;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Psr\Clock\ClockInterface;

/** Disponibilité et prix d'un séjour. Les montants sont calculés en unités mineures de la devise de l'annonce. */
final class StayQuote
{
    /** Mêmes statuts que la contrainte bookings_no_overlap. */
    public const BLOCKING_STATUSES = [BookingStatus::Accepted, BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::Disputed];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ListingCatalog $catalog,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return array{error: 'minimum'|'maximum'|'unavailable', limit?: int}|array{error: null, nights: int, lines: list<array{weeks?: int, nights?: int, price: float|int, price_minor: int, amount: float|int, amount_minor: int}>, fees: list<array{label: string, amount: float|int, amount_minor: int}>, subtotal_minor: int, total: float|int, total_minor: int}
     */
    public function quote(Listing $listing, \DateTimeImmutable $checkin, \DateTimeImmutable $checkout, int $guests): array
    {
        $nights = $checkin->diff($checkout)->days;
        $seasons = $this->query('SELECT s FROM '.ListingSeasonalPrice::class.' s WHERE s.listing = :listing AND s.startDate < :checkout AND s.endDate > :checkin ORDER BY s.priority DESC', $this->parameters($listing, $checkin, $checkout))->getResult();
        $seasonOn = static fn (\DateTimeImmutable $date): ?ListingSeasonalPrice => array_find($seasons, static fn (ListingSeasonalPrice $s): bool => $s->startDate->format('Y-m-d') <= $date->format('Y-m-d') && $s->endDate->format('Y-m-d') > $date->format('Y-m-d'));

        // La saison du jour d'arrivée fixe la durée minimale.
        $minimum = $seasonOn($checkin)?->minimumNights ?? $listing->minimumStayNights ?? 1;
        if ($nights < $minimum) {
            return ['error' => 'minimum', 'limit' => $minimum];
        }
        if ($listing->maximumStayNights && $nights > $listing->maximumStayNights) {
            return ['error' => 'maximum', 'limit' => $listing->maximumStayNights];
        }
        if (!$this->isAvailable($listing, $checkin, $checkout)) {
            return ['error' => 'unavailable'];
        }

        $weekPrice = $this->findWeekPrice($listing, $checkin, intdiv($nights, 7));
        $weeks = 0;
        $nightsByPrice = [];
        for ($date = $checkin; $date < $checkout; $date = $date->modify('+1 day')) {
            // Une semaine qui touche une saison reste au prix par nuit : le tarif à la semaine ne connaît pas les saisons.
            if (null !== $weekPrice && $date->modify('+7 days') <= $checkout && !array_any(range(0, 6), static fn (int $i): bool => null !== $seasonOn($date->modify("+$i days")))) {
                ++$weeks;
                $date = $date->modify('+6 days');
                continue;
            }
            $price = $seasonOn($date)->amountMinor ?? $listing->priceAmountMinor;
            $nightsByPrice[$price] = ($nightsByPrice[$price] ?? 0) + 1;
        }

        $unit = 10 ** $listing->currency->minorUnit;
        $subtotal = 0;
        $lines = $fees = [];
        if ($weeks) {
            $subtotal = $weekPrice * $weeks;
            $lines[] = ['weeks' => $weeks, 'price' => $weekPrice / $unit, 'price_minor' => $weekPrice, 'amount' => $subtotal / $unit, 'amount_minor' => $subtotal];
        }
        foreach ($nightsByPrice as $price => $count) {
            $subtotal += $price * $count;
            $lines[] = ['nights' => $count, 'price' => $price / $unit, 'price_minor' => $price, 'amount' => $price * $count / $unit, 'amount_minor' => $price * $count];
        }
        $total = $subtotal;
        foreach ($this->findFees($listing, $checkin) as $fee) {
            $amount = match ($fee->calculationType) {
                FeeCalculation::Fixed => $fee->amountMinor,
                FeeCalculation::PerNight => $fee->amountMinor * $nights,
                FeeCalculation::PerGuest => $fee->amountMinor * $guests,
                FeeCalculation::Percentage => (int) round($subtotal * (float) $fee->percentage / 100),
            };
            $total += $amount;
            $fees[] = ['label' => $this->catalog->label($fee->feeType->translations, $fee->feeType->code), 'amount' => $amount / $unit, 'amount_minor' => $amount];
        }

        return ['error' => null, 'nights' => $nights, 'lines' => $lines, 'fees' => $fees, 'subtotal_minor' => $subtotal, 'total' => $total / $unit, 'total_minor' => $total];
    }

    /** @return list<BookingPriceLine> lignes à rattacher à une réservation */
    public static function toPriceLines(array $quote): array
    {
        return array_map(static function (array $item): BookingPriceLine {
            $line = new BookingPriceLine();
            $line->lineType = isset($item['label']) ? PriceLineType::Fee : PriceLineType::Nightly;
            $line->label = $item['label'] ?? (isset($item['weeks']) ? 'week' : 'night');
            $line->quantity = (string) ($item['weeks'] ?? $item['nights'] ?? 1);
            $line->unitAmountMinor = $item['price_minor'] ?? $item['amount_minor'];
            $line->totalAmountMinor = $item['amount_minor'];

            return $line;
        }, [...$quote['lines'], ...$quote['fees']]);
    }

    public function isAvailable(Listing $listing, \DateTimeImmutable $checkin, \DateTimeImmutable $checkout): bool
    {
        $blocks = $this->query('SELECT COUNT(b.id) FROM '.AvailabilityBlock::class.' b JOIN b.calendar c WHERE c.listing = :listing AND b.startDate < :checkout AND b.endDate > :checkin AND (b.blockType <> :hold OR b.expiresAt > :now)', $this->parameters($listing, $checkin, $checkout) + ['hold' => BlockType::Hold, 'now' => $this->clock->now()])->getSingleScalarResult();
        $bookings = $this->query('SELECT COUNT(b.id) FROM '.Booking::class.' b WHERE b.listing = :listing AND b.checkinDate < :checkout AND b.checkoutDate > :checkin AND b.status IN (:statuses)', $this->parameters($listing, $checkin, $checkout) + ['statuses' => self::BLOCKING_STATUSES])->getSingleScalarResult();

        return !$blocks && !$bookings;
    }

    /**
     * Nuits indisponibles à partir d'aujourd'hui. La date de fin est exclue.
     *
     * @param list<Listing> $listings
     *
     * @return array<string, list<array{string, string}>> périodes par référence d'annonce
     */
    public function findUnavailable(array $listings): array
    {
        $now = $this->clock->now();
        $parameters = ['listings' => $listings, 'today' => $now->format('Y-m-d')];
        $rows = [
            ...$this->query('SELECT l.publicReference AS reference, b.startDate AS start, b.endDate AS end FROM '.AvailabilityBlock::class.' b JOIN b.calendar c JOIN c.listing l WHERE l IN (:listings) AND b.endDate > :today AND (b.blockType <> :hold OR b.expiresAt > :now)', $parameters + ['hold' => BlockType::Hold, 'now' => $now])->getResult(),
            ...$this->query('SELECT l.publicReference AS reference, b.checkinDate AS start, b.checkoutDate AS end FROM '.Booking::class.' b JOIN b.listing l WHERE l IN (:listings) AND b.checkoutDate > :today AND b.status IN (:statuses)', $parameters + ['statuses' => self::BLOCKING_STATUSES])->getResult(),
        ];
        $periods = [];
        foreach ($rows as $row) {
            $periods[$row['reference']][] = [$row['start']->format('Y-m-d'), $row['end']->format('Y-m-d')];
        }

        return $periods;
    }

    /** Prix d'une semaine pour ce nombre de semaines, null sans tarif ou s'il coûte plus que sept nuits. */
    private function findWeekPrice(Listing $listing, \DateTimeImmutable $checkin, int $weeks): ?int
    {
        if (!$weeks) {
            return null;
        }
        $price = $this->query('SELECT MIN(r.amountMinor) FROM '.ListingPriceRule::class.' r WHERE r.listing = :listing AND r.priceUnit = :week AND r.currency = :currency AND (r.minimumQuantity IS NULL OR r.minimumQuantity <= :weeks) AND (r.maximumQuantity IS NULL OR r.maximumQuantity >= :weeks) AND (r.validFrom IS NULL OR r.validFrom <= :checkin) AND (r.validTo IS NULL OR r.validTo > :checkin)', ['listing' => $listing, 'week' => PricePeriod::Week, 'currency' => $listing->currency, 'weeks' => $weeks, 'checkin' => $checkin->format('Y-m-d')])->getSingleScalarResult();

        return null !== $price && $price < 7 * $listing->priceAmountMinor ? (int) $price : null;
    }

    /** @return list<ListingFee> */
    private function findFees(Listing $listing, \DateTimeImmutable $checkin): array
    {
        return $this->query('SELECT f, t FROM '.ListingFee::class.' f JOIN f.feeType t WHERE f.listing = :listing AND f.isMandatory = true AND (f.validFrom IS NULL OR f.validFrom <= :checkin) AND (f.validTo IS NULL OR f.validTo > :checkin) ORDER BY t.code', ['listing' => $listing, 'checkin' => $checkin->format('Y-m-d')])->getResult();
    }

    /** @param array<string, mixed> $parameters */
    private function query(string $dql, array $parameters): Query
    {
        $query = $this->em->createQuery($dql);
        foreach ($parameters as $name => $value) {
            // Sans type, Doctrine envoie l'heure sans fuseau, et PostgreSQL la lit dans le sien.
            $query->setParameter($name, $value, $value instanceof \DateTimeInterface ? Types::DATETIMETZ_IMMUTABLE : null);
        }

        return $query;
    }

    /** @return array<string, mixed> */
    private function parameters(Listing $listing, \DateTimeImmutable $checkin, \DateTimeImmutable $checkout): array
    {
        return ['listing' => $listing, 'checkin' => $checkin->format('Y-m-d'), 'checkout' => $checkout->format('Y-m-d')];
    }
}

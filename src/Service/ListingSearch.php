<?php

namespace App\Service;

use App\Enum\BlockType;
use App\Enum\BookingMode;
use App\Enum\ListingStatus;
use App\Enum\PricePeriod;
use App\Enum\ReviewStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Recherche dans les annonces publiées à la nuit. Elle donne des références, et {@see ListingCatalog} prépare l'affichage. */
final class ListingSearch
{
    /** Catégorie qui est un équipement, et pas un type de bien. */
    private const POOL = 'pool';

    /** Prix d'une nuit dans la devise :currency, null si un taux manque. */
    private const PRICE = 'l.price_amount_minor / POWER(10, currency.minor_unit) / CAST(CAST(:rates AS jsonb) ->> currency.code AS numeric) * CAST(CAST(:rates AS jsonb) ->> CAST(:currency AS text) AS numeric)';

    /**
     * Position publique : un carré d'environ un kilomètre. L'adresse exacte est donnée après la réservation.
     * La recherche par zone utilise aussi cette valeur, sinon des zones de plus en plus petites donneraient l'adresse.
     */
    private const LATITUDE = 'ROUND(COALESCE(address.latitude, city.latitude), 2)';
    private const LONGITUDE = 'ROUND(COALESCE(address.longitude, city.longitude), 2)';

    public function __construct(
        private readonly Connection $db,
        private readonly ExchangeRates $rates,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param string $currency devise des prix minimum et maximum
     *
     * @return array{total: int, references: list<string>}
     */
    public function search(SearchCriteria $criteria, string $currency, int $limit, int $offset = 0): array
    {
        $query = $this->filter($criteria, $currency);
        $total = (int) (clone $query)->select('COUNT(*)')->fetchOne();

        $query->select('l.public_reference')->setMaxResults($limit)->setFirstResult($offset);
        match ($criteria->sort) {
            'prix' => $query->orderBy(self::PRICE.' ASC NULLS LAST'),
            '-prix' => $query->orderBy(self::PRICE.' DESC NULLS LAST'),
            'note' => $query->orderBy('(SELECT AVG(r.rating) FROM reviews r WHERE r.listing_id = l.id AND r.status = :review) DESC NULLS LAST')->setParameter('review', ReviewStatus::Published->value),
            default => null,
        };
        if (str_ends_with($criteria->sort, 'prix')) {
            $this->setRates($query, $currency);
        }
        // La référence départage deux annonces égales : sans elle, une annonce pourrait être sur deux pages.
        $query->addOrderBy('l.published_at', 'DESC')->addOrderBy('l.public_reference');

        return ['total' => $total, 'references' => $offset < $total ? $query->fetchFirstColumn() : []];
    }

    /** @return list<array{reference: string, latitude: string, longitude: string, price: string, currency: string}> prix dans la devise de l'annonce */
    public function findPoints(SearchCriteria $criteria, string $currency, int $limit): array
    {
        return $this->filter($criteria, $currency)
            ->select('l.public_reference AS reference', self::LATITUDE.' AS latitude', self::LONGITUDE.' AS longitude', 'l.price_amount_minor / POWER(10, currency.minor_unit) AS price', 'currency.code AS currency')
            ->andWhere(self::LATITUDE.' IS NOT NULL', self::LONGITUDE.' IS NOT NULL')
            ->orderBy('l.published_at', 'DESC')->addOrderBy('l.public_reference')
            ->setMaxResults($limit)
            ->fetchAllAssociative();
    }

    /** @return array<string, string> code du pays par ville, dans l'ordre des noms */
    public function findDestinations(): array
    {
        $cities = array_column($this->findCities(), 'country', 'name');
        uksort($cities, (new \Collator($this->translator->getLocale()))->compare(...));

        return $cities;
    }

    /** @return array{types: list<string>, amenities: list<string>} codes utilisés par au moins une annonce */
    public function findChoices(): array
    {
        return [
            'types' => $this->createQuery()->select('DISTINCT type.code')->orderBy('type.code')->fetchFirstColumn(),
            'amenities' => $this->createQuery()->select('DISTINCT a.code')->join('p', 'property_amenities', 'pa', 'pa.property_id = p.id')->join('pa', 'amenities', 'a', 'a.id = pa.amenity_id')->fetchFirstColumn(),
        ];
    }

    /**
     * Pages des annonces pour le plan du site, une par langue du site dans laquelle l'annonce est écrite.
     *
     * @return list<array{reference: string, locale: string, updated_at: string, owner: ?string, city: string}>
     */
    public function findPages(): array
    {
        return $this->createQuery()
            ->select('l.public_reference AS reference', 'text.locale', 'l.updated_at', 'owner.slug AS owner', 'city.canonical_name AS city')
            ->join('l', 'listing_translations', 'text', 'text.listing_id = l.id AND text.locale IN (:locales)')
            ->join('l', 'owner_profiles', 'owner', 'owner.id = l.owner_profile_id')
            ->setParameter('locales', Regions::getLocales(), ArrayParameterType::STRING)
            ->orderBy('l.published_at', 'DESC')->addOrderBy('l.public_reference')->addOrderBy('text.locale')
            // Un plan du site contient 50 000 adresses au maximum. Au-delà, il faudra le diviser.
            ->setMaxResults(30000)
            ->fetchAllAssociative();
    }

    private function filter(SearchCriteria $criteria, string $currency): QueryBuilder
    {
        $query = $this->createQuery();
        if ('' !== $criteria->destination) {
            $place = self::normalize($criteria->destination);
            $cities = array_filter($this->findCities(), fn (array $city): bool => str_contains(self::normalize($city['name'].' '.\Locale::getDisplayRegion('-'.$city['country'], $this->translator->getLocale())), $place));
            $query->andWhere($cities ? 'address.city_id IN (:cities)' : '1 = 0');
            if ($cities) {
                $query->setParameter('cities', array_column($cities, 'id'), ArrayParameterType::STRING);
            }
        }
        if ($criteria->guests > 1) {
            $query->andWhere('COALESCE(p.max_guests, 1) >= :guests')->setParameter('guests', $criteria->guests);
        }
        if ($criteria->bedrooms) {
            $query->andWhere('p.bedroom_count >= :bedrooms')->setParameter('bedrooms', $criteria->bedrooms);
        }
        if ($criteria->isInstant) {
            $query->andWhere('l.booking_mode = :instant')->setParameter('instant', BookingMode::Instant->value);
        }
        $amenities = $criteria->amenities;
        if (self::POOL === $criteria->category) {
            $amenities = array_unique([...$amenities, self::POOL]);
        } elseif ('' !== $criteria->category) {
            $query->andWhere('type.code = :type')->setParameter('type', $criteria->category);
        }
        if ($amenities) {
            $query->andWhere('(SELECT COUNT(DISTINCT a.code) FROM property_amenities pa JOIN amenities a ON a.id = pa.amenity_id WHERE pa.property_id = p.id AND a.code IN (:amenities)) = :amenity_count')
                ->setParameter('amenities', array_values($amenities), ArrayParameterType::STRING)
                ->setParameter('amenity_count', \count($amenities));
        }
        foreach ([[$criteria->minPrice, '>='], [$criteria->maxPrice, '<=']] as $i => [$price, $operator]) {
            if (null !== $price) {
                $query->andWhere(self::PRICE." $operator :price$i")->setParameter("price$i", $price);
                $this->setRates($query, $currency);
            }
        }
        if ($criteria->zone) {
            [$south, $west, $north, $east] = $criteria->zone;
            $query->andWhere(self::LATITUDE.' BETWEEN :south AND :north', self::LONGITUDE.' BETWEEN :west AND :east')
                ->setParameter('south', $south)->setParameter('west', $west)->setParameter('north', $north)->setParameter('east', $east);
        }
        if ($criteria->checkin && $criteria->checkout) {
            $this->filterByStay($query, $criteria->checkin, $criteria->checkout);
        }

        return $query;
    }

    /** Mêmes règles que {@see StayQuote::quote()} : disponibilité, durée minimale et maximale. */
    private function filterByStay(QueryBuilder $query, \DateTimeImmutable $checkin, \DateTimeImmutable $checkout): void
    {
        $query
            ->andWhere('NOT EXISTS (SELECT 1 FROM availability_blocks b JOIN availability_calendars c ON c.id = b.calendar_id WHERE c.listing_id = l.id AND b.start_date < :checkout AND b.end_date > :checkin AND (b.block_type <> :hold OR b.expires_at > :now))')
            ->andWhere('NOT EXISTS (SELECT 1 FROM bookings b WHERE b.listing_id = l.id AND b.checkin_date < :checkout AND b.checkout_date > :checkin AND b.status IN (:blocking))')
            ->andWhere('COALESCE((SELECT s.minimum_nights FROM listing_seasonal_prices s WHERE s.listing_id = l.id AND s.start_date <= :checkin AND s.end_date > :checkin ORDER BY s.priority DESC LIMIT 1), l.minimum_stay_nights, 1) <= :nights')
            ->andWhere('COALESCE(NULLIF(l.maximum_stay_nights, 0), :nights) >= :nights')
            ->setParameter('checkin', $checkin->format('Y-m-d'))
            ->setParameter('checkout', $checkout->format('Y-m-d'))
            ->setParameter('nights', $checkin->diff($checkout)->days)
            ->setParameter('hold', BlockType::Hold->value)
            ->setParameter('blocking', array_column(StayQuote::BLOCKING_STATUSES, 'value'), ArrayParameterType::STRING);
    }

    private function setRates(QueryBuilder $query, string $currency): void
    {
        $query->setParameter('rates', json_encode($this->rates->getRates(), \JSON_THROW_ON_ERROR))->setParameter('currency', $currency);
    }

    /** Mêmes annonces que ListingCatalog::findPublished(). Une annonce sans texte ne peut pas être affichée. */
    private function createQuery(): QueryBuilder
    {
        return $this->db->createQueryBuilder()
            ->from('listings', 'l')
            ->join('l', 'properties', 'p', 'p.id = l.property_id')
            ->join('p', 'property_types', 'type', 'type.id = p.property_type_id')
            ->join('p', 'addresses', 'address', 'address.id = p.address_id')
            ->join('address', 'cities', 'city', 'city.id = address.city_id')
            ->join('address', 'countries', 'country', 'country.id = address.country_id')
            ->join('l', 'currencies', 'currency', 'currency.id = l.currency_id')
            ->where('l.status = :status', 'l.deleted_at IS NULL', 'l.expires_at IS NULL OR l.expires_at > :now', 'l.price_period = :period', 'l.price_amount_minor IS NOT NULL')
            ->andWhere('EXISTS (SELECT 1 FROM listing_translations t WHERE t.listing_id = l.id)')
            ->setParameter('status', ListingStatus::Published->value)
            ->setParameter('period', PricePeriod::Night->value)
            ->setParameter('now', $this->clock->now()->format(\DATE_ATOM));
    }

    /** @return list<array{id: string, name: string, country: string}> villes d'au moins une annonce */
    private function findCities(): array
    {
        return $this->createQuery()->select('DISTINCT city.id', 'city.canonical_name AS name', 'country.iso2 AS country')->fetchAllAssociative();
    }

    /** « Malé, Maldives » et « male maldives » désignent le même lieu. */
    private static function normalize(string $text): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', transliterator_transliterate('NFD; [:Mn:] Remove; NFC; Lower', $text)));
    }
}

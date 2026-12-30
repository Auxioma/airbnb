<?php

namespace App\Service;

use App\Entity\Account\OwnerProfile;
use App\Entity\Booking\AvailabilityCalendar;
use App\Entity\Catalog\Amenity;
use App\Entity\Catalog\Listing;
use App\Entity\Catalog\ListingMedia;
use App\Entity\Catalog\PropertyAmenity;
use App\Entity\Catalog\PropertyType;
use App\Entity\Reference\Address;
use App\Entity\Social\Review;
use App\Enum\ListingStatus;
use App\Enum\MediaStatus;
use App\Enum\PricePeriod;
use App\Enum\ReviewStatus;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Annonces publiées à la nuit, préparées pour les templates du site public. */
final class ListingCatalog
{
    /** Onglets des catégories, dans cet ordre (demande du 24 décembre 2026). Les rangées de l'accueil gardent toutes les catégories. */
    private const TABS = ['apartment', 'hotel', 'house', 'pool', 'residence', 'room', 'studio'];

    private const TYPE_ICONS = [
        'apartment' => 'la-city',
        'house' => 'la-home',
        'villa' => 'la-landmark',
        'studio' => 'la-door-open',
        'room' => 'la-bed',
        'guest_house' => 'la-coffee',
        'cottage' => 'la-tree',
        'hotel' => 'la-hotel',
        'residence' => 'la-building',
    ];

    public const AMENITY_ICONS = [
        'kitchen' => 'la-utensils',
        'wifi' => 'la-wifi',
        'parking' => 'la-parking',
        'air_conditioning' => 'la-snowflake',
        'tv' => 'la-tv',
        'workspace' => 'la-laptop',
        'pool' => 'la-swimming-pool',
        'breakfast' => 'la-coffee',
        'restaurant' => 'la-concierge-bell',
        'washer' => 'la-tshirt',
        'dryer' => 'la-wind',
        'heating' => 'la-thermometer-half',
        'garden' => 'la-leaf',
        'terrace' => 'la-sun',
        'barbecue' => 'la-fire',
        'hot_tub' => 'la-hot-tub',
        'gym' => 'la-dumbbell',
        'elevator' => 'la-sort',
        'wheelchair_access' => 'la-wheelchair',
        'crib' => 'la-baby',
        'ev_charger' => 'la-charging-station',
        'smoke_detector' => 'la-bell',
        'co_detector' => 'la-exclamation-triangle',
        'fire_extinguisher' => 'la-fire-extinguisher',
        'first_aid_kit' => 'la-first-aid',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return array<string, mixed>|null */
    public function find(string $reference): ?array
    {
        $listings = $this->findPublished($reference);

        return $this->toViews($listings)[0] ?? null;
    }

    /** @return list<array<string, mixed>> */
    public function findByOwner(OwnerProfile $owner): array
    {
        return $this->toViews($this->findPublished(owner: $owner));
    }

    /**
     * @param list<string> $references
     *
     * @return list<array<string, mixed>> dans l'ordre des références
     */
    public function findByReferences(array $references): array
    {
        $listings = $references ? array_column($this->toViews($this->findPublished($references)), null, 'id') : [];

        return array_values(array_intersect_key(array_replace(array_flip($references), $listings), $listings));
    }

    /**
     * @param list<string> $codes
     *
     * @return array<string, array{icon: string, label: string}> par code
     */
    public function findTypes(array $codes): array
    {
        $types = [];
        foreach ($this->em->getRepository(PropertyType::class)->findBy(['code' => $codes], ['code' => 'ASC']) as $type) {
            $types[$type->code] = $this->type($type);
        }

        return $types;
    }

    /**
     * @param list<string> $codes
     *
     * @return array<string, array{icon: string, label: string}> par code
     */
    public function findAmenities(array $codes): array
    {
        $amenities = [];
        foreach ($this->em->getRepository(Amenity::class)->findBy(['code' => $codes], ['sortOrder' => 'ASC', 'code' => 'ASC']) as $amenity) {
            $amenities[$amenity->code] = $this->amenity($amenity);
        }

        return $amenities;
    }

    /**
     * @param array{types: list<string>, amenities: list<string>} $choices
     *
     * @return array<string, array{icon: string, label: string}> onglets, par code
     */
    public function findTabs(array $choices): array
    {
        $categories = $this->findTypes(array_intersect($choices['types'], self::TABS)) + $this->findAmenities(array_intersect($choices['amenities'], self::TABS));

        return array_intersect_key(array_replace(array_flip(self::TABS), $categories), $categories);
    }

    /**
     * @param string|list<string>|null $reference
     *
     * @return list<Listing>
     */
    private function findPublished(string|array|null $reference = null, ?OwnerProfile $owner = null): array
    {
        $query = $this->em->createQueryBuilder()
            ->select('l', 't', 'p', 'type', 'a', 'city', 'country', 'currency', 'owner')
            ->from(Listing::class, 'l')
            ->leftJoin('l.translations', 't')
            ->join('l.property', 'p')
            ->join('p.propertyType', 'type')
            ->join('p.address', 'a')
            ->join('a.city', 'city')
            ->join('a.country', 'country')
            ->join('l.currency', 'currency')
            ->join('l.ownerProfile', 'owner')
            ->where('l.status = :status', 'l.deletedAt IS NULL', 'l.expiresAt IS NULL OR l.expiresAt > :now', 'l.pricePeriod = :period', 'l.priceAmountMinor IS NOT NULL')
            ->orderBy('l.publishedAt', 'DESC')
            ->addOrderBy('l.publicReference')
            ->setParameter('status', ListingStatus::Published)
            ->setParameter('now', new \DateTimeImmutable(), Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('period', PricePeriod::Night);
        if (null !== $reference) {
            $query->andWhere('l.publicReference IN (:reference)')->setParameter('reference', $reference);
        }
        if (null !== $owner) {
            $query->andWhere('l.ownerProfile = :owner')->setParameter('owner', $owner);
        }

        return $query->getQuery()->getResult();
    }

    /**
     * @param list<Listing> $listings
     *
     * @return list<array<string, mixed>>
     */
    public function toViews(array $listings): array
    {
        if (!$listings) {
            return [];
        }

        $photos = $amenities = $reviews = $calendars = [];
        foreach ($this->em->createQuery('SELECT m, a FROM '.ListingMedia::class.' m JOIN m.mediaAsset a WHERE m.listing IN (:listings) AND a.status = :status ORDER BY m.isCover DESC, m.sortOrder')->setParameter('listings', $listings)->setParameter('status', MediaStatus::Ready)->getResult() as $media) {
            $photos[(string) $media->listing->id][] = $media->mediaAsset->storageKey;
        }
        $properties = array_map(static fn (Listing $l) => $l->property, $listings);
        foreach ($this->em->createQuery('SELECT pa, a, t FROM '.PropertyAmenity::class.' pa JOIN pa.amenity a LEFT JOIN a.translations t WHERE pa.property IN (:properties) ORDER BY a.sortOrder, a.code')->setParameter('properties', $properties)->getResult() as $link) {
            $amenities[(string) $link->property->id][$link->amenity->code] = $this->amenity($link->amenity);
        }
        foreach ($this->em->createQuery('SELECT r, b, u, p FROM '.Review::class.' r JOIN r.booking b JOIN r.authorUser u LEFT JOIN u.profile p WHERE r.listing IN (:listings) AND r.status = :status ORDER BY r.publishedAt DESC')->setParameter('listings', $listings)->setParameter('status', ReviewStatus::Published)->getResult() as $review) {
            $reviews[(string) $review->listing->id][] = $review;
        }
        foreach ($this->em->getRepository(AvailabilityCalendar::class)->findBy(['listing' => $listings]) as $calendar) {
            $calendars[(string) $calendar->listing->id] = $calendar;
        }

        $views = [];
        foreach ($listings as $listing) {
            $id = (string) $listing->id;
            $property = $listing->property;
            $translation = $listing->translate($this->translator->getLocale());
            if (!$translation) {
                continue;
            }
            $type = $property->propertyType;
            $propertyAmenities = $amenities[(string) $property->id] ?? [];
            $listingReviews = $reviews[$id] ?? [];
            $categories = [$type->code => $this->type($type)];
            if (isset($propertyAmenities['pool'])) {
                $categories['pool'] = $propertyAmenities['pool'];
            }
            $views[] = [
                'id' => $listing->publicReference,
                'entity' => $listing,
                'title' => $translation->title,
                'description' => $translation->description,
                'host' => $listing->ownerProfile->publicName,
                'host_description' => $listing->ownerProfile->description,
                'host_slug' => $listing->ownerProfile->slug,
                'city' => $property->address->city->canonicalName,
                'country' => $property->address->country->iso2,
                'position' => $this->position($property->address),
                'price' => $listing->priceAmountMinor / 10 ** $listing->currency->minorUnit,
                'currency' => $listing->currency->code,
                'space' => $property->guestSpace?->label(),
                'area' => $property->getLivingAreaInSquareMeters(),
                'neighborhood' => $translation->locationDescription,
                'allowed' => $property->allowed,
                'house_rules' => $property->houseRules,
                'safety' => $property->safetyNotices ?? [],
                'guests' => $property->maxGuests ?? 1,
                'bedrooms' => $property->bedroomCount ?? 0,
                'beds' => $property->bedCount ?? 0,
                'baths' => (int) ceil((float) $property->bathroomCount),
                'categories' => $categories,
                'amenities' => $propertyAmenities,
                'favorite' => $listing->isFeatured,
                'photos' => $photos[$id] ?? [],
                'checkin_time' => ($calendars[$id] ?? null)?->defaultCheckinTime,
                'checkout_time' => ($calendars[$id] ?? null)?->defaultCheckoutTime,
                'reviews' => $listingReviews,
                'rating' => $listingReviews ? array_sum(array_map(static fn (Review $r): int => $r->rating, $listingReviews)) / \count($listingReviews) : null,
            ];
        }

        return $views;
    }

    /** @return array{float, float}|null position publique, comme dans {@see ListingSearch} */
    private function position(Address $address): ?array
    {
        $place = null !== $address->latitude ? $address : $address->city;

        return null === $place->latitude || null === $place->longitude ? null : [round((float) $place->latitude, 2), round((float) $place->longitude, 2)];
    }

    /** @return array{icon: string, label: string} */
    public function amenity(Amenity $amenity): array
    {
        return ['icon' => self::AMENITY_ICONS[$amenity->code] ?? 'la-check', 'label' => $this->label($amenity->translations, $amenity->code)];
    }

    /** @return array{icon: string, label: string} */
    private function type(PropertyType $type): array
    {
        return ['icon' => self::TYPE_ICONS[$type->code] ?? 'la-home', 'label' => $this->label($type->translations, $type->code)];
    }

    /** Les référentiels sont en français et en anglais. Pour les autres langues, le texte français sert d'identifiant de traduction. */
    public function label(Collection $translations, string $code): string
    {
        $name = $translations[$this->translator->getLocale()]->name ?? null;

        return $name ?? $this->translator->trans($translations['fr']->name ?? $code);
    }
}

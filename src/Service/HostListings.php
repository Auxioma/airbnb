<?php

namespace App\Service;

use App\Entity\Account\OwnerProfile;
use App\Entity\Account\Role;
use App\Entity\Account\User;
use App\Entity\Account\UserRole;
use App\Entity\Booking\AvailabilityCalendar;
use App\Entity\Catalog\Amenity;
use App\Entity\Catalog\Establishment;
use App\Entity\Catalog\FeeType;
use App\Entity\Catalog\Listing;
use App\Entity\Catalog\ListingFee;
use App\Entity\Catalog\ListingMedia;
use App\Entity\Catalog\ListingPriceRule;
use App\Entity\Catalog\ListingPurpose;
use App\Entity\Catalog\ListingSeasonalPrice;
use App\Entity\Catalog\ListingTranslation;
use App\Entity\Catalog\Property;
use App\Entity\Catalog\PropertyAmenity;
use App\Entity\Catalog\PropertyType;
use App\Entity\Reference\Address;
use App\Entity\Reference\Country;
use App\Entity\Reference\Currency;
use App\Enum\AreaUnit;
use App\Enum\BookingMode;
use App\Enum\FeeCalculation;
use App\Enum\GuestSpace;
use App\Enum\ListingStatus;
use App\Enum\PricePeriod;
use App\Enum\TranslationStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Création et modification des annonces par leur hôte. */
final class HostListings
{
    /** Types loués à la chambre quand l'hôte n'a pas encore choisi entre logement entier et chambre. */
    private const ROOM_TYPES = ['room', 'guest_house', 'hotel'];

    /** Biens loués à la nuit. Les terrains, bureaux et commerces n'utilisent pas ce formulaire. */
    private const TYPES = ['apartment', 'house', 'villa', 'studio', 'room', 'guest_house', 'cottage', 'hotel', 'residence'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ListingCatalog $catalog,
        private readonly ListingPhotos $photos,
        private readonly Addresses $addresses,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly Subscriptions $subscriptions,
        private readonly RegistrationNumbers $registrations,
        private readonly ListingCurrencies $currencies,
        #[Autowire('%app.review_new_listings%')]
        private readonly bool $reviewNewListings,
    ) {
    }

    /** @return array{types: array<string, string>, amenities: array<string, string>, countries: array<string, string>, currencies: array<string, string>, limits: array<string, array{min: int, max: int, cleaning: int}>} libellés par code, devise par pays et limites de prix par devise */
    public function getChoices(?Listing $listing = null): array
    {
        $types = $amenities = $countries = [];
        foreach ($this->em->getRepository(PropertyType::class)->findBy(['code' => self::TYPES, 'isActive' => true], ['sortOrder' => 'ASC']) as $type) {
            $types[$type->code] = $this->catalog->label($type->translations, $type->code);
        }
        foreach ($this->em->getRepository(Amenity::class)->findBy([], ['sortOrder' => 'ASC', 'code' => 'ASC']) as $amenity) {
            $amenities[$amenity->code] = $this->catalog->label($amenity->translations, $amenity->code);
        }
        $locale = $this->translator->getLocale();
        foreach ($this->em->createQuery('SELECT c.iso2 FROM '.Country::class.' c WHERE c.isActive = true')->getSingleColumnResult() as $code) {
            $countries[$code] = \Locale::getDisplayRegion('-'.$code, $locale);
        }
        (new \Collator($locale))->asort($countries);

        $currencies = $this->currencies->findByCountries(array_keys($countries));
        if ($listing?->currency) {
            // Sans changement de pays, un prix enregistré garde sa devise.
            $currencies[$listing->property->address->country->iso2] = $listing->currency->code;
            if ($this->hasOtherPrices($listing)) {
                $currencies = array_fill_keys(array_keys($currencies), $listing->currency->code);
            }
        }
        $limits = [];
        foreach (array_unique($currencies) as $code) {
            $limits[$code] = $this->currencies->getLimits($code);
        }

        return ['types' => $types, 'amenities' => $amenities, 'countries' => $countries, 'currencies' => $currencies, 'limits' => $limits];
    }

    /** @return array<string, mixed> valeurs du formulaire */
    public function getData(Listing $listing): array
    {
        $property = $listing->property;
        $address = $property->address;
        $calendar = $this->findCalendar($listing);
        $translation = $listing->translations[$listing->publicationLocale] ?? null;
        $unit = 10 ** ($listing->currency->minorUnit ?? 2);
        $weekRule = $this->findWeekRule($listing);
        $cleaningFee = $this->findCleaningFee($listing);
        $establishment = null === $property->allowed ? $this->em->getRepository(Establishment::class)->findOneBy(['ownerProfile' => $listing->ownerProfile]) : null;

        return [
            'title' => $translation->title ?? '',
            'description' => $translation->description ?? '',
            'type' => $property->propertyType->code,
            'street' => $address->addressLine1 ?? '',
            'postal' => $address->postalCode ?? '',
            'city' => $address->city->canonicalName ?? '',
            'country' => $address->country->iso2,
            'space' => $property->guestSpace->value ?? (\in_array($property->propertyType->code, self::ROOM_TYPES, true) ? GuestSpace::PrivateRoom : GuestSpace::Entire)->value,
            'area' => $property->getLivingAreaInSquareMeters(),
            'neighborhood' => $translation->locationDescription ?? '',
            'allowed' => $property->allowed ?? ($establishment ? HostEstablishments::getAllowed($establishment) : ['children']),
            'house_rules' => $property->houseRules ?? $establishment->houseRules ?? '',
            'safety' => $property->safetyNotices ?? [],
            'guests' => $property->maxGuests ?? 1,
            'bedrooms' => $property->bedroomCount ?? 0,
            'beds' => $property->bedCount ?? 1,
            'baths' => (int) ceil((float) $property->bathroomCount),
            'amenities' => array_map(static fn (PropertyAmenity $link): string => $link->amenity->code, $this->em->getRepository(PropertyAmenity::class)->findBy(['property' => $property])),
            'price' => ($listing->priceAmountMinor ?? 0) / $unit,
            'week_price' => $weekRule ? $weekRule->amountMinor / $unit : null,
            'cleaning' => $cleaningFee ? $cleaningFee->amountMinor / $unit : null,
            'mode' => $listing->bookingMode->value ?? BookingMode::Request->value,
            'minimum' => $listing->minimumStayNights ?? 1,
            'maximum' => $listing->maximumStayNights ?? 365,
            'checkin_time' => $calendar?->defaultCheckinTime?->format('H:i') ?? '',
            'checkout_time' => $calendar?->defaultCheckoutTime?->format('H:i') ?? '',
            'registration' => $this->registrations->find($property)->number ?? '',
        ];
    }

    /** @return list<ListingMedia> la photo principale d'abord */
    public function getPhotos(Listing $listing): array
    {
        return $this->em->getRepository(ListingMedia::class)->findBy(['listing' => $listing], ['isCover' => 'DESC', 'sortOrder' => 'ASC']);
    }

    public function hasEnoughPhotos(Listing $listing): bool
    {
        return \count($this->getPhotos($listing)) >= ListingPhotos::MIN_COUNT;
    }

    /** @param array<string, mixed> $data données validées, avec les mêmes clés que getData(), et le code de la devise dans "currency" */
    public function save(User $user, ?OwnerProfile $owner, ?Listing $listing, array $data): Listing
    {
        $listing ??= $this->create($user, $owner);
        $property = $listing->property;
        $property->propertyType = $this->em->getRepository(PropertyType::class)->findOneBy(['code' => $data['type']]);
        $property->guestSpace = GuestSpace::from($data['space']);
        $property->allowed = $data['allowed'];
        $property->houseRules = $data['house_rules'] ?: null;
        $property->safetyNotices = $data['safety'];
        if ($data['area'] !== $property->getLivingAreaInSquareMeters()) {
            $property->livingAreaValue = null === $data['area'] ? null : (string) $data['area'];
            $property->livingAreaUnit = null === $data['area'] ? null : AreaUnit::M2;
        }
        $property->maxGuests = $data['guests'];
        $property->bedroomCount = $data['bedrooms'];
        $property->bedCount = $data['beds'];
        // Le formulaire arrondit 1,5 à 2 : sans changement, la valeur précise est gardée.
        if ($data['baths'] !== (int) ceil((float) $property->bathroomCount)) {
            $property->bathroomCount = (string) $data['baths'];
        }
        $this->saveAddress($property, $data);
        $listing->country = $property->address->country;
        $listing->currency = $this->em->getRepository(Currency::class)->findOneBy(['code' => $data['currency']]);
        $listing->priceAmountMinor = $data['price'] * 10 ** $listing->currency->minorUnit;
        $listing->bookingMode = BookingMode::from($data['mode']);
        $listing->minimumStayNights = $data['minimum'];
        $listing->maximumStayNights = $data['maximum'];
        $this->saveText($listing, $data['title'], $data['description']);
        $listing->translations[$listing->publicationLocale]->locationDescription = $data['neighborhood'] ?: null;
        $this->em->persist($property);
        $this->em->persist($listing);

        $this->saveAmenities($property, $data['amenities']);
        $this->saveWeekPrice($listing, $data['week_price']);
        $this->saveCleaningFee($listing, $data['cleaning']);
        $this->saveTimes($listing, $data['checkin_time'], $data['checkout_time']);
        $this->registrations->save($property, $data['registration'], $user);
        $this->em->flush();

        return $listing;
    }

    /**
     * Une suppression ne fait jamais passer l'annonce sous ListingPhotos::MIN_COUNT : les photos en trop dans $removed restent.
     *
     * @param list<UploadedFile> $files
     * @param list<string>       $removed identifiants de ListingMedia
     * @param list<string>       $order   identifiants dans l'ordre voulu
     *
     * @return list<string> noms des fichiers refusés
     */
    public function savePhotos(User $user, Listing $listing, array $files, array $removed, string $cover, array $order = []): array
    {
        $photos = ListingPhotos::sort($this->getPhotos($listing), $order);
        $kept = array_values(array_filter($photos, static fn (ListingMedia $m): bool => !\in_array((string) $m->id, $removed, true)));
        $refused = $added = [];
        $limit = $this->subscriptions->getPhotoLimit($listing->ownerProfile);
        foreach ($files as $file) {
            if (\count($kept) >= $limit || !$asset = $this->photos->store($file, $user)) {
                $refused[] = $file->getClientOriginalName();
                continue;
            }
            $media = new ListingMedia();
            $media->listing = $listing;
            $media->mediaAsset = $added[] = $asset;
            $kept[] = $media;
            $this->em->persist($asset);
            $this->em->persist($media);
        }
        foreach ($photos as $media) {
            if (\count($kept) >= ListingPhotos::MIN_COUNT) {
                break;
            }
            if (!\in_array($media, $kept, true)) {
                $kept[] = $media;
            }
        }
        foreach ($kept as $i => $media) {
            $media->sortOrder = $i;
        }
        $orphans = [];
        foreach ($photos as $media) {
            if (!\in_array($media, $kept, true)) {
                $this->em->remove($media);
                if ($this->photos->isUploaded($media->mediaAsset)) {
                    $orphans[] = $media->mediaAsset;
                }
            }
        }

        try {
            $this->em->wrapInTransaction(function () use ($photos, $kept, $cover, $orphans): void {
                // listing_media_cover n'accepte qu'une photo principale, même pendant la mise à jour.
                $main = array_find($kept, static fn (ListingMedia $m): bool => (string) $m->id === $cover) ?? $kept[0] ?? null;
                foreach ($photos as $media) {
                    $media->isCover = $media->isCover && $media === $main;
                }
                $this->em->flush();
                if ($main) {
                    $main->isCover = true;
                }
                array_map($this->em->remove(...), $orphans);
            });
        } catch (\Throwable $e) {
            array_map($this->photos->deleteFile(...), $added);
            throw $e;
        }
        array_map($this->photos->deleteFile(...), $orphans);

        return $refused;
    }

    /** @return bool faux si l'annonce n'a ni assez de photos, ni place dans un abonnement, ou si son état ne dépend pas de l'hôte */
    public function setPublished(Listing $listing, bool $published): bool
    {
        if (!$published) {
            if (ListingStatus::Published !== $listing->status) {
                return false;
            }
            $listing->status = ListingStatus::Archived;
            $this->subscriptions->release($listing);
        } else {
            if (!\in_array($listing->status, [ListingStatus::Draft, ListingStatus::Archived, ListingStatus::Rejected], true) || !$this->hasEnoughPhotos($listing) || !$this->subscriptions->cover($listing)) {
                return false;
            }
            // Une annonce refusée repasse toujours devant le modérateur. Une annonce déjà acceptée revient en ligne sans attendre.
            if (ListingStatus::Rejected === $listing->status || ($this->reviewNewListings && !$listing->publishedAt)) {
                $listing->status = ListingStatus::PendingReview;
            } else {
                $listing->status = ListingStatus::Published;
                $listing->publishedAt ??= $this->clock->now();
            }
        }
        $this->em->flush();

        return true;
    }

    /** Copie en brouillon, sans les dates bloquées, les réservations ni les avis. */
    public function duplicate(User $user, Listing $source): Listing
    {
        $reference = self::newReference();
        $property = $this->copy($source->property, ['internalReference' => $reference]);
        $listing = $this->copy($source, [
            'property' => $property,
            'publicReference' => $reference,
            'status' => ListingStatus::Draft,
            'publishedAt' => null,
            'expiresAt' => null,
            'isFeatured' => false,
            'isVerified' => false,
        ]);
        foreach ($source->translations as $translation) {
            $title = mb_substr($translation->title, 0, 76).' (2)';
            $listing->translations[$translation->locale] = $this->copy($translation, ['listing' => $listing, 'title' => $title, 'slug' => self::slug($title.' '.$reference)]);
        }
        foreach ($this->em->getRepository(PropertyAmenity::class)->findBy(['property' => $source->property]) as $link) {
            $this->copy($link, ['property' => $property]);
        }
        foreach ([ListingPriceRule::class, ListingSeasonalPrice::class, ListingFee::class, AvailabilityCalendar::class] as $class) {
            foreach ($this->em->getRepository($class)->findBy(['listing' => $source]) as $item) {
                $this->copy($item, ['listing' => $listing]);
            }
        }
        $added = [];
        try {
            foreach ($this->getPhotos($source) as $media) {
                $asset = $this->photos->copy($media->mediaAsset, $user);
                if ($asset !== $media->mediaAsset) {
                    $added[] = $asset;
                    $this->em->persist($asset);
                }
                $this->copy($media, ['listing' => $listing, 'mediaAsset' => $asset]);
            }
            $this->em->flush();
        } catch (\Throwable $e) {
            array_map($this->photos->deleteFile(...), $added);
            throw $e;
        }

        return $listing;
    }

    /**
     * @template T of object
     *
     * @param T                    $source
     * @param array<string, mixed> $changes valeurs différentes dans la copie
     *
     * @return T
     */
    private function copy(object $source, array $changes): object
    {
        $metadata = $this->em->getClassMetadata($source::class);
        $class = $metadata->getName();
        $copy = new $class();
        foreach ([...$metadata->getFieldNames(), ...$metadata->getAssociationNames()] as $name) {
            if (\in_array($name, ['id', 'createdAt', 'updatedAt'], true) || $metadata->isCollectionValuedAssociation($name)) {
                continue;
            }
            $copy->$name = \array_key_exists($name, $changes) ? $changes[$name] : $source->$name;
        }
        $this->em->persist($copy);

        return $copy;
    }

    private static function newReference(): string
    {
        return 'L-'.strtoupper(bin2hex(random_bytes(5)));
    }

    /** Un compte devient hôte quand il crée son premier établissement ou sa première annonce. */
    public function grantHostRole(User $user): void
    {
        if ($user->isHost()) {
            return;
        }
        $userRole = new UserRole();
        $userRole->user = $user;
        $userRole->role = $this->em->getRepository(Role::class)->findOneBy(['code' => Role::HOST]);
        $user->userRoles->add($userRole);
        $this->em->persist($userRole);
    }

    private function create(User $user, ?OwnerProfile $owner): Listing
    {
        $this->grantHostRole($user);
        if (!$owner) {
            $owner = new OwnerProfile();
            $owner->user = $user;
            $owner->publicName = $user->profile->firstName ?? $this->translator->trans('Voyageur');
            $this->em->persist($owner);
        }
        $listing = new Listing();
        $listing->publicReference = self::newReference();
        $listing->ownerProfile = $owner;
        $listing->organization = $owner->organization;
        $listing->listingPurpose = $this->em->getRepository(ListingPurpose::class)->findOneBy(['code' => 'short_term_rent']);
        $listing->publicationLocale = $this->translator->getLocale();
        $listing->pricePeriod = PricePeriod::Night;
        $listing->property = new Property();
        $listing->property->ownerProfile = $owner;
        $listing->property->internalReference = $listing->publicReference;

        return $listing;
    }

    private function saveAddress(Property $property, array $data): void
    {
        if (isset($property->address) && $this->addresses->matches($property->address, $data)) {
            return;
        }
        $shared = $this->em->getRepository(Establishment::class)->findOneBy(['ownerProfile' => $property->ownerProfile])?->address;
        if ($shared && $this->addresses->matches($shared, $data)) {
            $property->address = $shared;

            return;
        }
        // Les logements d'un établissement partagent une adresse : une nouvelle adresse ne change que celui-ci.
        $property->address = new Address();
        $this->addresses->fill($property->address, $data);
    }

    /** Le flush revient à l'appelant. */
    public function saveText(Listing $listing, string $title, string $description): void
    {
        $translation = $listing->translations[$listing->publicationLocale] ?? null;
        if ($translation && $translation->title === $title && $translation->description === $description) {
            return;
        }
        if (!$translation) {
            $translation = new ListingTranslation();
            $translation->listing = $listing;
            $translation->locale = $listing->publicationLocale;
            $translation->translationStatus = TranslationStatus::Published;
            $listing->translations[$listing->publicationLocale] = $translation;
        } else {
            foreach ($listing->translations as $other) {
                if ($other !== $translation) {
                    $other->translationStatus = TranslationStatus::ReviewRequired;
                }
            }
        }
        $translation->title = $title;
        $translation->slug = self::slug($title.' '.$listing->publicReference);
        $translation->description = $description;
        $translation->shortDescription = mb_substr($description, 0, 500);
    }

    /** @param list<string> $codes */
    private function saveAmenities(Property $property, array $codes): void
    {
        foreach ($this->em->getRepository(PropertyAmenity::class)->findBy(['property' => $property]) as $link) {
            $key = array_search($link->amenity->code, $codes, true);
            if (false === $key) {
                $this->em->remove($link);
            } else {
                unset($codes[$key]);
            }
        }
        foreach ($this->em->getRepository(Amenity::class)->findBy(['code' => array_values($codes)]) as $amenity) {
            $link = new PropertyAmenity();
            $link->property = $property;
            $link->amenity = $amenity;
            $this->em->persist($link);
        }
    }

    private function saveWeekPrice(Listing $listing, ?int $price): void
    {
        $rule = $this->findWeekRule($listing);
        if (null === $price) {
            if ($rule) {
                $this->em->remove($rule);
            }

            return;
        }
        if (!$rule) {
            $rule = new ListingPriceRule();
            $rule->listing = $listing;
            $rule->priceUnit = PricePeriod::Week;
            $this->em->persist($rule);
        }
        $rule->currency = $listing->currency;
        $rule->amountMinor = $price * 10 ** $listing->currency->minorUnit;
    }

    private function saveCleaningFee(Listing $listing, ?int $amount): void
    {
        $fee = $this->findCleaningFee($listing);
        if (!$amount) {
            if ($fee) {
                $this->em->remove($fee);
            }

            return;
        }
        if (!$fee) {
            $fee = new ListingFee();
            $fee->listing = $listing;
            $fee->feeType = $this->em->getRepository(FeeType::class)->findOneBy(['code' => 'cleaning']);
            $fee->calculationType = FeeCalculation::Fixed;
            $this->em->persist($fee);
        }
        $fee->currency = $listing->currency;
        $fee->amountMinor = $amount * 10 ** $listing->currency->minorUnit;
    }

    private function saveTimes(Listing $listing, string $checkin, string $checkout): void
    {
        if (!$calendar = $this->findCalendar($listing)) {
            $calendar = new AvailabilityCalendar();
            $calendar->listing = $listing;
            $this->em->persist($calendar);
        }
        $calendar->timezoneName = $listing->property->address->timezoneName ?? 'UTC';
        $calendar->defaultCheckinTime = $checkin ? new \DateTimeImmutable($checkin) : null;
        $calendar->defaultCheckoutTime = $checkout ? new \DateTimeImmutable($checkout) : null;
    }

    private function findCalendar(Listing $listing): ?AvailabilityCalendar
    {
        return $this->em->getRepository(AvailabilityCalendar::class)->findOneBy(['listing' => $listing]);
    }

    /** Des prix absents du formulaire (saisons, autres frais) ne peuvent pas changer de devise avec lui. */
    private function hasOtherPrices(Listing $listing): bool
    {
        return $this->em->getRepository(ListingSeasonalPrice::class)->count(['listing' => $listing])
            || $this->em->getRepository(ListingPriceRule::class)->count(['listing' => $listing]) > ($this->findWeekRule($listing) ? 1 : 0)
            || $this->em->getRepository(ListingFee::class)->count(['listing' => $listing]) > ($this->findCleaningFee($listing) ? 1 : 0);
    }

    private function findWeekRule(Listing $listing): ?ListingPriceRule
    {
        return $this->em->getRepository(ListingPriceRule::class)->findOneBy(['listing' => $listing, 'priceUnit' => PricePeriod::Week, 'validFrom' => null, 'validTo' => null], ['createdAt' => 'ASC']);
    }

    private function findCleaningFee(Listing $listing): ?ListingFee
    {
        $type = $this->em->getRepository(FeeType::class)->findOneBy(['code' => 'cleaning']);

        return $this->em->getRepository(ListingFee::class)->findOneBy(['listing' => $listing, 'feeType' => $type, 'calculationType' => FeeCalculation::Fixed, 'validFrom' => null, 'validTo' => null]);
    }

    public static function slug(string $text): string
    {
        return mb_substr((new AsciiSlugger())->slug($text)->lower()->toString(), 0, 200);
    }
}

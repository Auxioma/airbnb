<?php

namespace App\Service;

use App\Entity\Account\Organization;
use App\Entity\Account\OrganizationMember;
use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\Booking\AvailabilityCalendar;
use App\Entity\Catalog\Amenity;
use App\Entity\Catalog\Establishment;
use App\Entity\Catalog\EstablishmentMedia;
use App\Entity\Catalog\Listing;
use App\Entity\Catalog\Property;
use App\Entity\Catalog\PropertyType;
use App\Entity\Reference\Address;
use App\Enum\OrganizationRole;
use App\Enum\OrganizationType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Intl\Languages;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Création et modification des établissements par leur administrateur. */
final class HostEstablishments
{
    private const TYPES = ['hotel', 'guest_house', 'cottage', 'residence', 'villa', 'house'];

    /** Langues proposées en plus de celles du site. */
    private const OTHER_LANGUAGES = ['ar', 'ja', 'ru', 'tr', 'uk'];

    private const RULES = ['children' => 'childrenAllowed', 'pets' => 'petsAllowed', 'smoking' => 'smokingAllowed', 'events' => 'eventsAllowed'];

    private const TIMES = ['checkin_time' => 'checkinFrom', 'checkin_end' => 'checkinUntil', 'checkout_time' => 'checkoutUntil', 'quiet_start' => 'quietFrom', 'quiet_end' => 'quietUntil'];

    /** @param list<string> $locales */
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HostListings $listings,
        private readonly Addresses $addresses,
        private readonly ListingPhotos $photos,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        #[Autowire('%kernel.enabled_locales%')]
        private readonly array $locales,
    ) {
    }

    /** @return array{types: array<string, string>, amenities: array<string, string>, countries: array<string, string>, languages: array<string, string>} libellés par code */
    public function getChoices(): array
    {
        $choices = $this->listings->getChoices();
        $choices['types'] = array_intersect_key($choices['types'], array_flip(self::TYPES));
        $locale = $this->translator->getLocale();
        $languages = [];
        foreach ([...$this->locales, ...self::OTHER_LANGUAGES] as $code) {
            $languages[$code] = mb_ucfirst(Languages::getName($code, $locale));
        }
        (new \Collator($locale))->asort($languages);

        return [...$choices, 'languages' => $languages];
    }

    public function find(OwnerProfile $owner): ?Establishment
    {
        return $this->em->getRepository(Establishment::class)->findOneBy(['ownerProfile' => $owner]);
    }

    /**
     * @param list<OwnerProfile> $owners
     *
     * @return array<string, Establishment> indexés par id du propriétaire
     */
    public function findAll(array $owners): array
    {
        $establishments = [];
        foreach ($this->em->getRepository(Establishment::class)->findBy(['ownerProfile' => $owners]) as $establishment) {
            $establishments[(string) $establishment->ownerProfile->id] = $establishment;
        }

        return $establishments;
    }

    /** @return array<string, mixed> valeurs du formulaire */
    public function getData(User $user, ?OwnerProfile $owner): array
    {
        $establishment = $owner ? $this->find($owner) : null;
        $organization = $owner?->organization;
        $address = $owner ? $establishment->address ?? $this->findSharedAddress($owner) : null;
        $data = [
            'name' => $owner->publicName ?? '',
            'description' => $owner->description ?? '',
            'type' => $establishment->propertyType->code ?? '',
            'units' => $establishment?->unitCount,
            'stars' => $establishment?->starRating,
            'year' => $establishment?->openingYear,
            'languages' => $establishment->spokenLanguages ?? [$this->translator->getLocale()],
            'street' => $address->addressLine1 ?? '',
            'street2' => $address->addressLine2 ?? '',
            'postal' => $address->postalCode ?? '',
            'city' => $address->city->canonicalName ?? '',
            'country' => $address->country->iso2 ?? 'FR',
            'neighborhood' => $establishment->neighborhood ?? '',
            'directions' => $establishment->directions ?? '',
            'email' => $establishment->contactEmail ?? $user->email,
            'phone' => $establishment->contactPhone ?? '',
            'website' => $organization->websiteUrl ?? '',
            'amenities' => $establishment ? $establishment->amenities->map(static fn (Amenity $a): string => $a->code)->getValues() : [],
            'rules' => $establishment->houseRules ?? '',
            'legal_type' => $organization->organizationType->value ?? OrganizationType::OwnerBusiness->value,
            'legal_name' => $organization->legalName ?? '',
            'registration' => $organization->registrationNumber ?? '',
        ];
        foreach (self::RULES as $field => $property) {
            $data[$field] = $establishment ? $establishment->$property : 'children' === $field;
        }
        foreach (self::TIMES as $field => $property) {
            $data[$field] = $establishment ? $establishment->$property?->format('H:i') ?? '' : ['checkin_time' => '16:00', 'checkout_time' => '10:00'][$field] ?? '';
        }

        return $data;
    }

    /** @return array<string, mixed> valeurs communes d'un nouveau logement, avec les clés de HostListings::getData() */
    public function getListingDefaults(OwnerProfile $owner): array
    {
        if (!$establishment = $this->find($owner)) {
            return [];
        }
        $address = $establishment->address;

        return [
            'type' => $establishment->propertyType->code,
            'street' => $address->addressLine1 ?? '',
            'postal' => $address->postalCode ?? '',
            'city' => $address->city->canonicalName ?? '',
            'country' => $address->country->iso2,
            'amenities' => $establishment->amenities->map(static fn (Amenity $a): string => $a->code)->getValues(),
            'checkin_time' => $establishment->checkinFrom?->format('H:i') ?? '',
            'checkout_time' => $establishment->checkoutUntil?->format('H:i') ?? '',
            'allowed' => self::getAllowed($establishment),
            'house_rules' => $establishment->houseRules ?? '',
            'neighborhood' => $establishment->neighborhood ?? '',
        ];
    }

    /** @return list<string> */
    public static function getAllowed(Establishment $establishment): array
    {
        return array_keys(array_filter(self::RULES, static fn (string $property): bool => $establishment->$property));
    }

    /** @param array<string, mixed> $data données validées, avec les mêmes clés que getData() */
    public function save(User $user, ?OwnerProfile $owner, array $data): Establishment
    {
        $owner ??= $this->createOwner($user, $data);
        $owner->publicName = $data['name'];
        $owner->description = $data['description'];

        if (!$establishment = $this->find($owner)) {
            $establishment = new Establishment();
            $establishment->ownerProfile = $owner;
            $establishment->address = $this->findSharedAddress($owner) ?? new Address();
        }
        $address = $establishment->address;
        if (!isset($address->country) || !$this->addresses->matches($address, $data)) {
            $this->addresses->fill($address, $data);
            $this->updateListings($address);
        }
        $address->addressLine2 = $data['street2'] ?: null;

        $organization = $owner->organization;
        $organization->displayName = $data['name'];
        $organization->legalName = $data['legal_name'] ?: $data['name'];
        $organization->organizationType = OrganizationType::from($data['legal_type']);
        $organization->registrationCountry = $address->country;
        $organization->registrationNumber = $data['registration'] ?: null;
        $organization->websiteUrl = $data['website'] ?: null;

        $establishment->propertyType = $this->em->getRepository(PropertyType::class)->findOneBy(['code' => $data['type']]);
        $establishment->unitCount = $data['units'];
        $establishment->starRating = $data['stars'];
        $establishment->openingYear = $data['year'];
        $establishment->spokenLanguages = $data['languages'];
        $establishment->neighborhood = $data['neighborhood'] ?: null;
        $establishment->directions = $data['directions'] ?: null;
        $establishment->contactEmail = $data['email'];
        $establishment->contactPhone = $data['phone'];
        $establishment->houseRules = $data['rules'] ?: null;
        foreach (self::RULES as $field => $property) {
            $establishment->$property = $data[$field];
        }
        foreach (self::TIMES as $field => $property) {
            // Doctrine compare les objets : une heure inchangée garde le sien.
            if (($establishment->$property?->format('H:i') ?? '') !== $data[$field]) {
                $establishment->$property = $data[$field] ? new \DateTimeImmutable('1970-01-01 '.$data[$field]) : null;
            }
        }
        $amenities = $this->em->getRepository(Amenity::class)->findBy(['code' => $data['amenities']]);
        foreach ($establishment->amenities as $amenity) {
            if (!\in_array($amenity, $amenities, true)) {
                $establishment->amenities->removeElement($amenity);
            }
        }
        foreach ($amenities as $amenity) {
            if (!$establishment->amenities->contains($amenity)) {
                $establishment->amenities->add($amenity);
            }
        }
        $this->em->persist($establishment);
        $this->em->flush();

        return $establishment;
    }

    /**
     * @param list<UploadedFile> $files
     * @param list<string>       $removed identifiants de EstablishmentMedia
     *
     * @return list<string> noms des fichiers refusés
     */
    public function savePhotos(User $user, Establishment $establishment, array $files, array $removed, string $cover, array $order = []): array
    {
        $kept = $orphans = $refused = $added = [];
        foreach (ListingPhotos::sort($establishment->photos->getValues(), $order) as $media) {
            if (!\in_array((string) $media->id, $removed, true)) {
                $kept[] = $media;
                continue;
            }
            $this->em->remove($media);
            if ($this->photos->isUploaded($media->mediaAsset)) {
                $orphans[] = $media->mediaAsset;
                $this->em->remove($media->mediaAsset);
            }
        }
        foreach ($files as $file) {
            if (\count($kept) >= ListingPhotos::MAX_COUNT || !$asset = $this->photos->store($file, $user)) {
                $refused[] = $file->getClientOriginalName();
                continue;
            }
            $media = new EstablishmentMedia();
            $media->establishment = $establishment;
            $media->mediaAsset = $added[] = $asset;
            $kept[] = $media;
            $this->em->persist($asset);
            $this->em->persist($media);
        }
        usort($kept, static fn (EstablishmentMedia $a, EstablishmentMedia $b): int => ((string) $b->id === $cover) <=> ((string) $a->id === $cover));
        foreach ($kept as $i => $media) {
            $media->sortOrder = $i;
        }

        try {
            $this->em->flush();
        } catch (\Throwable $e) {
            array_map($this->photos->deleteFile(...), $added);
            throw $e;
        }
        array_map($this->photos->deleteFile(...), $orphans);

        return $refused;
    }

    private function createOwner(User $user, array $data): OwnerProfile
    {
        $this->listings->grantHostRole($user);
        $organization = new Organization();
        $member = new OrganizationMember();
        $member->organization = $organization;
        $member->user = $user;
        $member->role = OrganizationRole::Admin;
        $member->joinedAt = $this->clock->now();

        $owner = new OwnerProfile();
        $owner->organization = $organization;
        $owner->slug = mb_substr(HostListings::slug($data['name']), 0, 180) ?: 'etablissement';
        if ($this->em->getRepository(OwnerProfile::class)->count(['slug' => $owner->slug])) {
            $owner->slug .= '-'.bin2hex(random_bytes(4));
        }
        array_map($this->em->persist(...), [$organization, $member, $owner]);

        return $owner;
    }

    /** Un établissement créé avant la table establishments a son adresse dans ses logements. */
    private function findSharedAddress(OwnerProfile $owner): ?Address
    {
        return $this->em->getRepository(Property::class)->findOneBy(['ownerProfile' => $owner, 'deletedAt' => null], ['internalReference' => 'ASC'])?->address;
    }

    /** Le pays des annonces et le fuseau des calendriers sont des copies de l'adresse. */
    private function updateListings(Address $address): void
    {
        $listings = $this->em->createQuery('SELECT l FROM '.Listing::class.' l JOIN l.property p WHERE p.address = :address')->setParameter('address', $address->id, 'uuid')->getResult();
        foreach ($listings as $listing) {
            $listing->country = $address->country;
        }
        foreach ($this->em->getRepository(AvailabilityCalendar::class)->findBy(['listing' => $listings]) as $calendar) {
            $calendar->timezoneName = $address->timezoneName ?? 'UTC';
        }
    }
}

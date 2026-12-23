<?php

namespace App\DataFixtures;

use App\Entity\Account\Organization;
use App\Entity\Account\OrganizationMember;
use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\Account\UserAddress;
use App\Entity\Account\UserContactMethod;
use App\Entity\Account\UserProfile;
use App\Entity\Billing\Invoice;
use App\Entity\Billing\InvoiceLine;
use App\Entity\Billing\PaymentProvider;
use App\Entity\Billing\PaymentTransaction;
use App\Entity\Billing\ProviderWebhookEvent;
use App\Entity\Billing\Refund;
use App\Entity\Billing\Subscription;
use App\Entity\Billing\SubscriptionItem;
use App\Entity\Billing\SubscriptionPlan;
use App\Entity\Billing\SubscriptionPlanTranslation;
use App\Entity\Booking\AvailabilityBlock;
use App\Entity\Booking\AvailabilityCalendar;
use App\Entity\Booking\Booking;
use App\Entity\Booking\BookingPriceLine;
use App\Entity\Booking\BookingStatusHistory;
use App\Entity\Catalog\Amenity;
use App\Entity\Catalog\Establishment;
use App\Entity\Catalog\FeeType;
use App\Entity\Catalog\Listing;
use App\Entity\Catalog\ListingFee;
use App\Entity\Catalog\ListingMedia;
use App\Entity\Catalog\ListingMediaTranslation;
use App\Entity\Catalog\ListingPriceRule;
use App\Entity\Catalog\ListingSeasonalPrice;
use App\Entity\Catalog\ListingTranslation;
use App\Entity\Catalog\MediaAsset;
use App\Entity\Catalog\Property;
use App\Entity\Catalog\PropertyType;
use App\Entity\Compliance\OwnerDeclaration;
use App\Entity\Reference\Address;
use App\Entity\Reference\City;
use App\Entity\Reference\Country;
use App\Entity\Reference\Currency;
use App\Entity\Reference\ExchangeRateSource;
use App\Entity\Reference\ReferenceImport;
use App\Entity\Reference\Subdivision;
use App\Entity\Reference\TranslationJob;
use App\Entity\Social\Conversation;
use App\Entity\Social\Message;
use App\Entity\Social\ReviewTranslation;
use App\Enum\AddressType;
use App\Enum\AreaUnit;
use App\Enum\BillingInterval;
use App\Enum\BlockType;
use App\Enum\BookingMode;
use App\Enum\BookingStatus;
use App\Enum\ContactType;
use App\Enum\DeclarationStatus;
use App\Enum\FeeCalculation;
use App\Enum\InvoiceStatus;
use App\Enum\ListingStatus;
use App\Enum\MediaStatus;
use App\Enum\OrganizationStatus;
use App\Enum\OrganizationType;
use App\Enum\PaymentPurpose;
use App\Enum\PaymentStatus;
use App\Enum\PriceLineType;
use App\Enum\PricePeriod;
use App\Enum\RefundStatus;
use App\Enum\SubscriptionItemStatus;
use App\Enum\SubscriptionStatus;
use App\Enum\TranslationStatus;
use App\Enum\UserStatus;
use App\Enum\VerificationStatus;
use App\Enum\WebhookStatus;
use App\Service\ListingCatalog;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Champs facultatifs et états que les autres fixtures ne remplissent pas.
 * Seules les données de démonstration sont modifiées.
 */
final class DetailFixtures extends Fixture implements DependentFixtureInterface
{
    /** Annonces jamais visibles : modèle, état, période du prix, prix en euros, titre français, titre anglais, état de la traduction. */
    private const LISTINGS = [
        'DEMO-12-2' => ['DEMO-12-1', ListingStatus::Rejected, PricePeriod::Month, 1200, 'Chambre au mois', 'Room by the month', TranslationStatus::Untranslated],
        'DEMO-10-2' => ['DEMO-10-1', ListingStatus::Suspended, PricePeriod::Week, 480, 'Chambre à la semaine', 'Room by the week', TranslationStatus::MachineTranslated],
        'DEMO-06-3' => ['DEMO-06-1', ListingStatus::Expired, PricePeriod::Total, 900, 'Studio pour le festival', 'Studio for the festival', TranslationStatus::ReviewRequired],
        'DEMO-07-2' => ['DEMO-07-1', ListingStatus::Archived, PricePeriod::Year, 9600, 'Logement à l’année', 'Home by the year', TranslationStatus::Reviewed],
        'DEMO-11-2' => ['DEMO-11-1', ListingStatus::Archived, PricePeriod::Night, 90, 'Ancienne bergerie', 'Old sheepfold', TranslationStatus::Published],
    ];

    /** Quartier en anglais. Le texte français est celui de la fiche de l'établissement. */
    private const NEIGHBORHOODS = [
        'trois-lanternes-bleues' => 'The hotel is in the old town of Cancale, five minutes on foot from the harbour.',
        'maison-corvelune' => 'The house is among walnut trees, two kilometres from the medieval centre of Sarlat.',
        'pre-tournelou' => 'The cottages are on a working farm, between Aurillac and the Cantal mountains.',
        'domaine-vaubrisane' => 'The estate is among the vines, six kilometres from the Apt market.',
        'combe-orsaline' => 'The refuge is at an altitude of 1,700 metres, near the ski slopes and the footpaths.',
        'port-azelin' => 'The residence is on the canal, between the Sète market hall and the fishing port.',
        'ferme-haldebrouck' => 'The farm is at the foot of Mont Cassel, among the hop fields.',
        'casa-morvelhal' => 'The house is inside the walls of Évora, four minutes on foot from the Roman temple.',
        'sant-orvello' => 'The hotel is in the Sassi, the old district carved into the rock.',
        'pension-tannelried' => 'The guesthouse is at the edge of the Black Forest. A footpath starts at the door.',
        'masia-riudelves' => 'The farm stands alone in the fields, ten minutes by car from Girona.',
        'auberge-rossignel' => 'The inn is on the main street of the village, on the Alsace wine route.',
    ];

    /** Type => type parent, description française, description anglaise. */
    private const TYPES = [
        'apartment' => [null, 'Logement complet dans un immeuble.', 'Entire home in a building.'],
        'house' => [null, 'Logement complet et indépendant.', 'Entire detached home.'],
        'villa' => ['house', 'Maison avec jardin ou piscine.', 'House with a garden or a pool.'],
        'studio' => ['apartment', 'Logement d’une seule pièce.', 'One-room home.'],
        'room' => [null, 'Chambre dans un logement partagé.', 'Room in a shared home.'],
        'guest_house' => ['house', 'Chambre chez l’habitant, avec petit-déjeuner.', 'Room in the host’s home, with breakfast.'],
        'cottage' => ['house', 'Maison meublée à la campagne.', 'Furnished house in the countryside.'],
        'land' => [null, 'Terrain nu ou à bâtir.', 'Bare or building land.'],
        'office' => [null, 'Local pour une activité de bureau.', 'Premises for office work.'],
        'shop' => [null, 'Local ouvert au public.', 'Premises open to the public.'],
        'hotel' => [null, 'Établissement avec réception et service.', 'Establishment with a reception and service.'],
        'residence' => [null, 'Ensemble de logements meublés.', 'Group of furnished homes.'],
    ];

    /** Pays => langue, indicatif, nom officiel en français et en anglais. */
    private const COUNTRIES = [
        'FR' => ['fr', '+33', 'République française', 'French Republic'],
        'PT' => ['pt', '+351', 'République portugaise', 'Portuguese Republic'],
        'IT' => ['it', '+39', 'République italienne', 'Italian Republic'],
        'DE' => ['de', '+49', 'République fédérale d’Allemagne', 'Federal Republic of Germany'],
        'ES' => ['es', '+34', 'Royaume d’Espagne', 'Kingdom of Spain'],
        'IE' => ['en', '+353', 'Irlande', 'Ireland'],
    ];

    /** Ville => code ISO 3166-2 du département, nom. */
    private const DEPARTMENTS = [
        'Cancale' => ['FR-35', 'Ille-et-Vilaine'],
        'Sarlat-la-Canéda' => ['FR-24', 'Dordogne'],
        'Aurillac' => ['FR-15', 'Cantal'],
        'Apt' => ['FR-84', 'Vaucluse'],
        'Briançon' => ['FR-05', 'Hautes-Alpes'],
        'Sète' => ['FR-34', 'Hérault'],
        'Cassel' => ['FR-59', 'Nord'],
    ];

    private const BIOS = [
        'camille.fontarel@example.com' => ['Camille F.', '1988-04-12', 'Je voyage en famille, surtout au bord de la mer.'],
        'lukas.brennwald@example.com' => ['Lukas B.', '1991-09-03', 'Je cherche des logements près des sentiers de randonnée.'],
        'sofia.marelli@example.com' => ['Sofia M.', '1985-01-27', 'J’aime les petites villes et leurs marchés.'],
        'owen.hartwell@example.com' => ['Owen H.', '1979-11-18', 'Je travaille à distance et je reste souvent une semaine.'],
        'nadia.perrault@example.com' => ['Nadia P.', '1996-06-08', 'Je prépare mon premier voyage sur le site.'],
        'compte.suspendu@example.com' => ['Axel D.', '1983-02-21', 'Compte de démonstration suspendu.'],
    ];

    private ObjectManager $em;
    private \DateTimeImmutable $now;
    private Currency $currency;

    public function __construct(#[Autowire('%kernel.project_dir%/assets')] private readonly string $assetDir)
    {
    }

    public function getDependencies(): array
    {
        return [EstablishmentFixtures::class, UserFixtures::class, BillingFixtures::class, BookingFixtures::class, ReferenceFixtures::class, ModerationFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $this->em = $manager;
        if ($this->find(Listing::class, ['publicReference' => array_key_first(self::LISTINGS)])) {
            return;
        }
        $this->now = new \DateTimeImmutable();
        $this->currency = $this->get(Currency::class, ['code' => 'EUR']);

        $this->completeReferences();
        $this->completeEstablishments();
        $this->completeListings();
        $this->addHiddenListings();
        $manager->flush();
        $this->addPricesAndBlocks();
        $this->completeUsers();
        $this->addOrganizations();
        $this->addSubscriptions();
        $this->addPayments();
        $this->completeBookings();
        $manager->flush();
    }

    private function completeReferences(): void
    {
        foreach (self::TYPES as $code => [$parent, $french, $english]) {
            $type = $this->get(PropertyType::class, ['code' => $code]);
            $type->parent ??= $parent ? $this->get(PropertyType::class, ['code' => $parent]) : null;
            foreach (['fr' => $french, 'en' => $english] as $locale => $description) {
                if ($translation = $type->translations[$locale] ?? null) {
                    $translation->description ??= $description;
                }
            }
        }
        foreach ($this->em->getRepository(Amenity::class)->findAll() as $amenity) {
            $amenity->icon ??= ListingCatalog::AMENITY_ICONS[$amenity->code] ?? null;
        }
        foreach (self::COUNTRIES as $iso2 => [$locale, $phone, $french, $english]) {
            $country = $this->get(Country::class, ['iso2' => $iso2]);
            $country->defaultLocale ??= $locale;
            $country->phoneCallingCode ??= $phone;
            foreach (['fr' => $french, 'en' => $english] as $code => $name) {
                if ($translation = $country->translations[$code] ?? null) {
                    $translation->officialName ??= $name;
                }
            }
        }
        foreach (self::DEPARTMENTS as $cityName => [$code, $name]) {
            $city = $this->get(City::class, ['canonicalName' => $cityName]);
            if ($city->subdivision && !$this->find(Subdivision::class, ['code' => $code])) {
                $this->create(Subdivision::class, ['country' => $city->country, 'parent' => $city->subdivision, 'code' => $code, 'level' => 2, 'name' => $name]);
            }
        }
        $this->get(ExchangeRateSource::class, ['code' => 'demo'])->sourceUrl ??= 'https://taux.example.com';
        foreach ($this->em->getRepository(TranslationJob::class)->findBy(['entityType' => 'listing', 'provider' => null]) as $job) {
            $job->provider = 'demo';
        }
        $this->create(ReferenceImport::class, ['reference' => 'demo', 'source' => 'fixtures', 'sourceVersion' => '1', 'addedCount' => 0, 'updatedCount' => 0, 'disabledCount' => 0, 'method' => 'fixtures', 'errors' => ['Erreur de démonstration.'], 'importedAt' => $this->now->modify('-1 month')]);
    }

    private function completeEstablishments(): void
    {
        $responseTime = 15;
        foreach (array_keys(self::NEIGHBORHOODS) as $slug) {
            $owner = $this->get(OwnerProfile::class, ['slug' => $slug]);
            $owner->responseTimeMinutes ??= $responseTime;
            $responseTime += 15;
            $address = $this->get(Establishment::class, ['ownerProfile' => $owner])->address;
            $address->formattedAddress ??= \sprintf('%s, %s %s, %s', $address->addressLine1, $address->postalCode, $address->city->canonicalName, $address->country->iso2);
        }
        foreach (['domaine-vaubrisane' => OrganizationType::Company, 'port-azelin' => OrganizationType::Agency, 'auberge-rossignel' => OrganizationType::Other] as $slug => $type) {
            $this->get(OwnerProfile::class, ['slug' => $slug])->organization->organizationType = $type;
        }

        $address = $this->get(Establishment::class, ['ownerProfile' => $this->get(OwnerProfile::class, ['slug' => 'port-azelin'])])->address;
        $address->addressLine2 ??= 'Bâtiment B';
        $address->addressLine3 ??= 'Accueil au rez-de-chaussée';
        $address->buildingName ??= 'Port Azelin';
        $address->dependentLocality ??= 'Quartier Haut';

        // L'envoi d'un rappel ne concerne que les déclarations en cours : celle-ci a expiré.
        $declaration = $this->get(OwnerDeclaration::class, ['status' => DeclarationStatus::Expired, 'ownerProfile' => $this->get(OwnerProfile::class, ['slug' => 'casa-morvelhal'])]);
        $declaration->remindedAt ??= $declaration->expiresAt->modify('-30 days');
    }

    private function completeListings(): void
    {
        $landUnits = AreaUnit::cases();
        $landAreas = ['m2' => '800', 'ft2' => '9000', 'acre' => '2', 'hectare' => '1.5'];
        $landNumber = 0;
        foreach ($this->findDemoListings() as $listing) {
            $property = $listing->property;
            $type = $property->propertyType->code;
            $establishment = $this->get(Establishment::class, ['ownerProfile' => $listing->ownerProfile]);
            $property->roomCount ??= (string) ($property->bedroomCount + 1);
            $property->constructionYear ??= $establishment->openingYear;
            $property->parkingSpaces ??= $establishment->amenities->exists(static fn (int $i, Amenity $a): bool => 'parking' === $a->code) ? 1 : 0;
            if (\in_array($type, ['house', 'villa', 'cottage'], true)) {
                $property->floorCount ??= 2;
                $property->landAreaUnit ??= $landUnits[$landNumber++ % \count($landUnits)];
                $property->landAreaValue ??= $landAreas[$property->landAreaUnit->value];
            } else {
                $property->floorNumber ??= '1';
            }

            foreach ($listing->translations as $translation) {
                $translation->locationDescription ??= 'fr' === $translation->locale ? $establishment->neighborhood : self::NEIGHBORHOODS[$listing->ownerProfile->slug];
                if ('fr' !== $translation->locale) {
                    $translation->translatedAt ??= $this->now;
                }
            }
            foreach ($this->em->getRepository(ListingMedia::class)->findBy(['listing' => $listing]) as $media) {
                $media->caption ??= $media->isCover ? 'Vue principale' : 'Vue du logement';
                $media->mediaAsset->originalFilename ??= basename($media->mediaAsset->storageKey);
                $media->mediaAsset->checksum ??= hash_file('sha256', $this->assetDir.'/'.$media->mediaAsset->storageKey);
                foreach ($this->em->getRepository(ListingMediaTranslation::class)->findBy(['listingMedia' => $media]) as $translation) {
                    $translation->caption ??= $media->isCover ? 'Main view' : 'View of the home';
                }
            }
        }
    }

    private function addHiddenListings(): void
    {
        $slugger = new AsciiSlugger('fr');
        foreach (self::LISTINGS as $reference => [$model, $status, $period, $price, $french, $english, $translationStatus]) {
            $model = $this->get(Listing::class, ['publicReference' => $model]);
            $owner = $model->ownerProfile;
            $deletedAt = 'DEMO-11-2' === $reference ? $this->now->modify('-1 month') : null;
            $wasPublished = ListingStatus::Rejected !== $status;
            $property = $this->create(Property::class, [
                'ownerProfile' => $owner, 'address' => $model->property->address, 'propertyType' => $model->property->propertyType, 'internalReference' => $reference,
                'bedroomCount' => 1, 'bedCount' => 1, 'bathroomCount' => '1', 'roomCount' => '2', 'floorNumber' => '2', 'maxGuests' => 2,
                'livingAreaValue' => '300', 'livingAreaUnit' => AreaUnit::Ft2, 'isFurnished' => true, 'deletedAt' => $deletedAt,
            ]);
            $listing = $this->create(Listing::class, [
                'publicReference' => $reference, 'property' => $property, 'ownerProfile' => $owner, 'organization' => $owner->organization,
                'listingPurpose' => $model->listingPurpose, 'status' => $status, 'publicationLocale' => 'fr', 'country' => $model->country,
                'currency' => $this->currency, 'priceAmountMinor' => $price * 100, 'pricePeriod' => $period, 'bookingMode' => BookingMode::Contact,
                'publishedAt' => $wasPublished ? $this->now->modify('-8 months') : null,
                'expiresAt' => ListingStatus::Expired === $status ? $this->now->modify('-2 months') : null,
                'deletedAt' => $deletedAt,
            ]);
            foreach (['fr' => [$french, TranslationStatus::Published], 'en' => [$english, $translationStatus]] as $locale => [$title, $state]) {
                $this->create(ListingTranslation::class, [
                    'listing' => $listing, 'locale' => $locale, 'title' => $title, 'slug' => $slugger->slug($owner->slug.' '.$title)->lower()->toString(),
                    'description' => $title.'.', 'translationStatus' => $state,
                ]);
            }
            $this->create(ListingMedia::class, [
                'listing' => $listing, 'mediaAsset' => $this->get(ListingMedia::class, ['listing' => $model, 'isCover' => true])->mediaAsset,
                'isCover' => true, 'altText' => $owner->publicName.', photo 1',
            ]);
            $this->create(AvailabilityCalendar::class, [
                'listing' => $listing, 'timezoneName' => $model->property->address->timezoneName,
                'defaultCheckinTime' => new \DateTimeImmutable('16:00'), 'defaultCheckoutTime' => new \DateTimeImmutable('10:00'),
            ]);
        }

        foreach (['en-attente' => MediaStatus::Pending, 'refusee' => MediaStatus::Rejected] as $name => $status) {
            // Ces deux fichiers n'existent pas : aucune annonce ne les utilise.
            $this->create(MediaAsset::class, [
                'storageProvider' => 'demo', 'storageKey' => 'demo/'.$name.'.jpg', 'originalFilename' => $name.'.jpg', 'mimeType' => 'image/jpeg', 'fileSize' => 0,
                'status' => $status, 'createdBy' => $this->get(User::class, ['emailNormalized' => 'auberge-rossignel@example.com']),
            ]);
        }
    }

    private function addPricesAndBlocks(): void
    {
        $listing = $this->get(Listing::class, ['publicReference' => 'DEMO-10-2']);
        $start = $this->now->modify('first day of next month midnight');
        $period = ['validFrom' => $start, 'validTo' => $start->modify('+1 year')];
        foreach ([[PricePeriod::Night, 80], [PricePeriod::Month, 1500], [PricePeriod::Year, 15000], [PricePeriod::Total, 2000]] as [$unit, $amount]) {
            $this->create(ListingPriceRule::class, ['listing' => $listing, 'currency' => $this->currency, 'amountMinor' => $amount * 100, 'priceUnit' => $unit] + $period);
        }
        foreach ([['linen', FeeCalculation::PerGuest, 800], ['pet', FeeCalculation::PerNight, 500], ['service', FeeCalculation::Percentage, null]] as [$type, $calculation, $amount]) {
            $this->create(ListingFee::class, [
                'listing' => $listing, 'feeType' => $this->get(FeeType::class, ['code' => $type]), 'calculationType' => $calculation, 'amountMinor' => $amount,
                'percentage' => null === $amount ? '5' : null, 'currency' => null === $amount ? null : $this->currency, 'isMandatory' => false,
            ] + $period);
        }
        // En été, les villas se louent à la semaine.
        $this->get(ListingSeasonalPrice::class, ['listing' => $this->get(Listing::class, ['publicReference' => 'DEMO-04-1'])])->minimumNights ??= 7;

        $calendar = $this->get(AvailabilityCalendar::class, ['listing' => $listing]);
        $user = $this->get(User::class, ['emailNormalized' => 'pension-tannelried@example.com']);
        $this->create(AvailabilityBlock::class, ['calendar' => $calendar, 'startDate' => $start, 'endDate' => $start->modify('+5 days'), 'blockType' => BlockType::Unavailable, 'reason' => 'Fermeture exceptionnelle', 'createdBy' => $user]);
        $this->create(AvailabilityBlock::class, ['calendar' => $calendar, 'startDate' => $start->modify('+10 days'), 'endDate' => $start->modify('+12 days'), 'blockType' => BlockType::Hold, 'expiresAt' => $this->now->modify('+1 day')]);
        // Séjour terminé : le blocage ne change pas les dates libres.
        $booking = $this->get(Booking::class, ['publicReference' => 'TM-DE0007']);
        $this->create(AvailabilityBlock::class, ['calendar' => $this->get(AvailabilityCalendar::class, ['listing' => $booking->listing]), 'startDate' => $booking->checkinDate, 'endDate' => $booking->checkoutDate, 'blockType' => BlockType::Booking, 'booking' => $booking]);
    }

    private function completeUsers(): void
    {
        $photo = $this->em->getRepository(MediaAsset::class)->findOneBy(['storageProvider' => 'asset_mapper', 'status' => MediaStatus::Ready]);
        foreach (self::BIOS as $email => [$name, $birthDate, $bio]) {
            $user = $this->get(User::class, ['emailNormalized' => $email]);
            $user->lastLoginAt ??= UserStatus::Active === $user->status ? $this->now->modify('-1 day') : null;
            $profile = $user->profile;
            $profile->displayName ??= $name;
            $profile->birthDate ??= new \DateTimeImmutable($birthDate);
            $profile->bio ??= $bio;
            $profile->profilePhotoMedia ??= $photo;
        }
        foreach (array_keys(self::NEIGHBORHOODS) as $slug) {
            $profile = $this->get(User::class, ['emailNormalized' => $slug.'@example.com'])->profile;
            $profile->displayName ??= $profile->firstName;
        }

        $camille = $this->get(User::class, ['emailNormalized' => 'camille.fontarel@example.com']);
        $billing = $this->get(UserAddress::class, ['user' => $camille])->address;
        $billing->buildingNumber ??= '14';
        $billing->streetName ??= 'rue des Tilleuls';
        $billing->sortingCode ??= 'CEDEX 03';
        $this->create(UserAddress::class, ['user' => $camille, 'address' => $billing, 'addressType' => AddressType::Residence, 'isPrimary' => true]);
        $mail = $this->create(Address::class, ['country' => $billing->country, 'addressLine1' => 'Boîte postale 12', 'postalCode' => '69003']);
        $this->create(UserAddress::class, ['user' => $camille, 'address' => $mail, 'addressType' => AddressType::Correspondence, 'isPrimary' => true]);
        $this->create(UserContactMethod::class, ['user' => $camille, 'type' => ContactType::Other, 'valueNormalized' => 'https://social.example.com/camille', 'isPrimary' => true]);

        // Compte fermé, sans mot de passe : il ne peut pas se connecter.
        $closed = $this->create(User::class, ['email' => 'compte.ferme@example.com', 'status' => UserStatus::Closed, 'deletedAt' => $this->now->modify('-2 months')]);
        $closed->profile = new UserProfile();
        $closed->profile->user = $closed;
        $closed->profile->firstName = 'Compte';
        $closed->profile->lastName = 'Fermé';

        // Propriétaire sans organisation, refusé.
        $this->create(OwnerProfile::class, [
            'user' => $this->get(User::class, ['emailNormalized' => 'compte.suspendu@example.com']), 'publicName' => 'Axel Dormont', 'slug' => 'axel-dormont',
            'description' => 'Particulier dont la vérification a été refusée.', 'verificationStatus' => VerificationStatus::Rejected,
        ]);
        foreach (['gestion.lanternes@example.com' => ['listings', 'bookings', 'messages'], 'compta.vaubrisane@example.com' => ['invoices'], 'ancien.azelin@example.com' => ['bookings']] as $email => $permissions) {
            $this->get(OrganizationMember::class, ['user' => $this->get(User::class, ['emailNormalized' => $email])])->permissions ??= $permissions;
        }
    }

    private function addOrganizations(): void
    {
        $country = $this->get(Country::class, ['iso2' => 'FR']);
        foreach (['Agence Démo Suspendue' => [OrganizationType::Agency, OrganizationStatus::Suspended], 'Société Démo En Attente' => [OrganizationType::Company, OrganizationStatus::Pending], 'Société Démo Fermée' => [OrganizationType::Company, OrganizationStatus::Closed]] as $name => [$type, $status]) {
            $this->create(Organization::class, ['legalName' => $name, 'displayName' => $name, 'organizationType' => $type, 'registrationCountry' => $country, 'status' => $status]);
        }
    }

    private function addSubscriptions(): void
    {
        $plan = $this->create(SubscriptionPlan::class, [
            'code' => 'demo_annuel', 'billingInterval' => BillingInterval::Year, 'currency' => $this->currency, 'priceAmountMinor' => 19000,
            'listingQuota' => 5, 'photoQuota' => 20, 'trialDays' => 14,
            // Une offre inactive n'est pas proposée à la vente.
            'isActive' => false,
        ]);
        foreach (['fr' => ['Démonstration annuelle', 'Douze mois pour le prix de dix.'], 'en' => ['Yearly demo', 'Twelve months for the price of ten.']] as $locale => [$name, $description]) {
            $this->create(SubscriptionPlanTranslation::class, ['subscriptionPlan' => $plan, 'locale' => $locale, 'name' => $name, 'description' => $description]);
        }

        // État => établissement, début, fin de la période, annonce.
        $subscriptions = [
            [SubscriptionStatus::Pending, 'masia-riudelves', 'now', '+1 year', null],
            [SubscriptionStatus::Trialing, 'auberge-rossignel', '-4 days', '+1 year', 'DEMO-12-2'],
            [SubscriptionStatus::PastDue, 'ferme-haldebrouck', '-13 months', '-1 month', 'DEMO-07-2'],
            [SubscriptionStatus::Suspended, 'pension-tannelried', '-14 months', '-2 months', 'DEMO-10-2'],
            [SubscriptionStatus::Expired, 'port-azelin', '-15 months', '-3 months', 'DEMO-06-3'],
        ];
        foreach ($subscriptions as [$status, $slug, $start, $end, $listing]) {
            $start = $this->now->modify($start);
            $end = $this->now->modify($end);
            $subscription = $this->create(Subscription::class, [
                'ownerProfile' => $this->get(OwnerProfile::class, ['slug' => $slug]), 'subscriptionPlan' => $plan, 'status' => $status, 'currency' => $this->currency,
                'unitPriceAmountMinor' => $plan->priceAmountMinor, 'startedAt' => $start, 'currentPeriodStart' => $start, 'currentPeriodEnd' => $end,
                'trialEndsAt' => SubscriptionStatus::Trialing === $status ? $start->modify('+14 days') : null,
                'provider' => BillingFixtures::PROVIDER, 'providerSubscriptionId' => 'demo_sub_'.$status->value,
            ]);
            if ($listing) {
                $hasEnded = SubscriptionStatus::Expired === $status;
                $this->create(SubscriptionItem::class, [
                    'subscription' => $subscription, 'listing' => $this->get(Listing::class, ['publicReference' => $listing]), 'startedAt' => $start,
                    'endedAt' => $hasEnded ? $end : null, 'status' => $hasEnded ? SubscriptionItemStatus::Ended : SubscriptionItemStatus::Active,
                ]);
            }
        }
    }

    private function addPayments(): void
    {
        $provider = $this->get(PaymentProvider::class, ['code' => BillingFixtures::PROVIDER]);
        $camille = $this->get(User::class, ['emailNormalized' => 'camille.fontarel@example.com']);
        $address = $this->get(UserAddress::class, ['user' => $camille, 'addressType' => AddressType::Billing])->address;
        $invoice = $this->create(Invoice::class, [
            'publicNumber' => 'DEMO-F-0005', 'customerUser' => $camille, 'currency' => $this->currency, 'subtotalMinor' => 5000, 'taxTotalMinor' => 1000, 'totalMinor' => 6000,
            'status' => InvoiceStatus::Paid, 'issuedAt' => $this->now->modify('-10 days'), 'dueAt' => $this->now->modify('+20 days'), 'paidAt' => $this->now->modify('-9 days'),
            'billingAddressSnapshot' => ['name' => 'Camille Fontarel', 'line1' => $address->addressLine1, 'postalCode' => $address->postalCode, 'city' => null, 'country' => $address->country->iso2],
        ]);
        $this->create(InvoiceLine::class, ['invoice' => $invoice, 'description' => 'Carte cadeau de démonstration', 'quantity' => '1', 'unitAmountMinor' => 5000, 'taxRate' => '20', 'taxAmountMinor' => 1000, 'lineTotalMinor' => 6000]);

        // Sans réservation, le site n'interroge pas Stripe sur les paiements en attente.
        foreach ([PaymentStatus::Pending, PaymentStatus::Authorized, PaymentStatus::Succeeded] as $status) {
            $payment = $this->create(PaymentTransaction::class, [
                'publicReference' => 'P-DEMO-'.$status->value, 'payerUser' => $camille, 'purpose' => PaymentPurpose::Other,
                'invoice' => PaymentStatus::Succeeded === $status ? $invoice : null, 'currency' => $this->currency, 'amountMinor' => 6000, 'status' => $status,
                'provider' => $provider, 'providerTransactionId' => 'demo_other_'.$status->value, 'idempotencyKey' => 'demo-other-'.$status->value,
            ]);
        }
        foreach ([RefundStatus::Failed, RefundStatus::Pending] as $status) {
            $this->create(Refund::class, ['paymentTransaction' => $payment, 'amountMinor' => 1000, 'reason' => 'Geste commercial', 'status' => $status, 'providerRefundId' => 'demo_refund_'.$status->value, 'idempotencyKey' => 'demo-refund-'.$status->value]);
        }
        foreach ([[WebhookStatus::Received, 0], [WebhookStatus::Failed, 3]] as [$status, $attempts]) {
            // Les événements restent quand les comptes de démonstration sont supprimés.
            $identity = ['provider' => $provider, 'providerEventId' => 'demo_event_'.$status->value];
            if (!$this->find(ProviderWebhookEvent::class, $identity)) {
                $this->create(ProviderWebhookEvent::class, $identity + ['eventType' => 'charge.refund.updated', 'payload' => ['object' => 'demo_refund_'.$status->value], 'status' => $status, 'attemptCount' => $attempts, 'receivedAt' => $this->now]);
            }
        }
    }

    private function completeBookings(): void
    {
        $reasons = [
            BookingStatus::Rejected->value => 'Logement indisponible à ces dates.',
            BookingStatus::Expired->value => 'Le paiement n’est pas arrivé à temps.',
            BookingStatus::CancelledByGuest->value => 'Le voyageur a changé de dates.',
            BookingStatus::CancelledByOwner->value => 'Travaux urgents dans le logement.',
        ];
        foreach ($this->em->createQuery('SELECT b FROM '.Booking::class.' b WHERE b.publicReference LIKE :demo')->setParameter('demo', 'TM-DE00%')->getResult() as $booking) {
            foreach ($this->em->getRepository(BookingStatusHistory::class)->findBy(['booking' => $booking]) as $history) {
                $history->reason ??= $reasons[$history->toStatus->value] ?? null;
            }
            $nightly = $this->em->getRepository(BookingPriceLine::class)->findBy(['booking' => $booking, 'lineType' => PriceLineType::Nightly]);
            if (1 === \count($nightly)) {
                $nightly[0]->periodStart ??= $booking->checkinDate;
                $nightly[0]->periodEnd ??= $booking->checkoutDate;
            }
        }
        $this->get(Booking::class, ['publicReference' => 'TM-DE0012'])->depositMinor ??= 50000;

        // Un séjour terminé avec une remise et une taxe. Le paiement garde le même montant que la réservation.
        $booking = $this->get(Booking::class, ['publicReference' => 'TM-DE0001']);
        if (!$booking->taxTotalMinor) {
            $booking->subtotalMinor -= 1000;
            $booking->taxTotalMinor = intdiv($booking->subtotalMinor * 5, 100);
            $booking->totalMinor = $booking->subtotalMinor + $booking->feesTotalMinor + $booking->taxTotalMinor;
            $this->get(PaymentTransaction::class, ['booking' => $booking, 'status' => PaymentStatus::Succeeded])->amountMinor = $booking->totalMinor;
            foreach ([[PriceLineType::Discount, 'Remise', -1000, null, 8], [PriceLineType::Tax, 'Taxe de séjour', $booking->taxTotalMinor, '5', 9]] as [$type, $label, $amount, $rate, $order]) {
                $this->create(BookingPriceLine::class, ['booking' => $booking, 'lineType' => $type, 'label' => $label, 'quantity' => '1', 'unitAmountMinor' => $amount, 'totalAmountMinor' => $amount, 'currency' => $booking->currency, 'taxRate' => $rate, 'sortOrder' => $order]);
            }
        }

        $conversation = $this->get(Conversation::class, ['booking' => $this->get(Booking::class, ['publicReference' => 'TM-DE0010'])]);
        $message = $this->em->getRepository(Message::class)->findOneBy(['conversation' => $conversation, 'senderUser' => $conversation->guestUser], ['sentAt' => 'ASC']);
        $message->editedAt ??= $message->sentAt->modify('+5 minutes');
        $this->create(Message::class, ['conversation' => $conversation, 'senderUser' => $conversation->guestUser, 'body' => 'Message envoyé par erreur.', 'sentAt' => $message->sentAt->modify('+10 minutes'), 'deletedAt' => $message->sentAt->modify('+11 minutes')]);

        $statuses = TranslationStatus::cases();
        $reviews = $this->em->createQuery('SELECT t FROM '.ReviewTranslation::class.' t JOIN t.review r JOIN r.booking b WHERE b.publicReference LIKE :demo ORDER BY b.publicReference')->setParameter('demo', 'TM-DE00%')->getResult();
        foreach ($reviews as $i => $translation) {
            $translation->translationStatus = $statuses[$i % \count($statuses)];
        }
    }

    /** @return list<Listing> */
    private function findDemoListings(): array
    {
        return $this->em->createQuery('SELECT l FROM '.Listing::class.' l JOIN l.ownerProfile o WHERE l.publicReference LIKE :demo AND o.slug IN (:slugs) ORDER BY l.publicReference')
            ->setParameter('demo', 'DEMO-%')->setParameter('slugs', array_keys(self::NEIGHBORHOODS))->getResult();
    }

    /**
     * @template T of object
     *
     * @param class-string<T>      $class
     * @param array<string, mixed> $values
     *
     * @return T
     */
    private function create(string $class, array $values): object
    {
        $entity = new $class();
        foreach ($values as $property => $value) {
            $entity->$property = $value;
        }
        $this->em->persist($entity);

        return $entity;
    }

    /**
     * @template T of object
     *
     * @param class-string<T>      $class
     * @param array<string, mixed> $criteria
     *
     * @return T|null
     */
    private function find(string $class, array $criteria): ?object
    {
        return $this->em->getRepository($class)->findOneBy($criteria);
    }

    /**
     * @template T of object
     *
     * @param class-string<T>      $class
     * @param array<string, mixed> $criteria
     *
     * @return T
     */
    private function get(string $class, array $criteria): object
    {
        return $this->find($class, $criteria) ?? throw new \RuntimeException(\sprintf('Donnée de démonstration absente : %s (%s).', $class, implode(', ', array_keys($criteria))));
    }
}

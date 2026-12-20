<?php

namespace App\DataFixtures;

use App\Command\ImportReferenceCommand;
use App\Entity\Account\Organization;
use App\Entity\Account\OrganizationMember;
use App\Entity\Account\OwnerProfile;
use App\Entity\Account\Role;
use App\Entity\Account\User;
use App\Entity\Account\UserProfile;
use App\Entity\Account\UserRole;
use App\Entity\Billing\Subscription;
use App\Entity\Billing\SubscriptionItem;
use App\Entity\Billing\SubscriptionPlan;
use App\Entity\Billing\SubscriptionPlanTranslation;
use App\Entity\Booking\AvailabilityBlock;
use App\Entity\Booking\AvailabilityCalendar;
use App\Entity\Catalog\Amenity;
use App\Entity\Catalog\FeeType;
use App\Entity\Catalog\Listing;
use App\Entity\Catalog\ListingFee;
use App\Entity\Catalog\ListingMedia;
use App\Entity\Catalog\ListingPurpose;
use App\Entity\Catalog\ListingSeasonalPrice;
use App\Entity\Catalog\ListingTranslation;
use App\Entity\Catalog\MediaAsset;
use App\Entity\Catalog\Property;
use App\Entity\Catalog\PropertyAmenity;
use App\Entity\Catalog\PropertyType;
use App\Entity\Reference\Address;
use App\Entity\Reference\City;
use App\Entity\Reference\Country;
use App\Entity\Reference\Currency;
use App\Enum\AreaUnit;
use App\Enum\BillingInterval;
use App\Enum\BlockType;
use App\Enum\BookingMode;
use App\Enum\FeeCalculation;
use App\Enum\ListingStatus;
use App\Enum\MediaStatus;
use App\Enum\OrganizationRole;
use App\Enum\OrganizationStatus;
use App\Enum\OrganizationType;
use App\Enum\PricePeriod;
use App\Enum\SubscriptionStatus;
use App\Enum\TranslationStatus;
use App\Enum\UserStatus;
use App\Enum\VerificationStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Établissements indépendants fictifs, donc absents d'Airbnb et de Booking.com.
 * Les villes existent. Les noms, adresses, comptes et tarifs sont inventés.
 *
 * Un établissement déjà chargé est ignoré : la commande peut être relancée avec --append.
 */
final class EstablishmentFixtures extends Fixture
{
    public const PASSWORD = 'demo-trouvemoi';

    private const PLAN = 'demo_etablissements';

    /**
     * Une annonce correspond à une seule unité louable, car la base refuse
     * deux séjours confirmés aux mêmes dates pour la même annonce.
     *
     * Unité : type, titre fr, titre en, description fr, description en, prix par nuit en euros,
     * chambres, lits, salles de bain, voyageurs, surface en m², photos.
     */
    private const ESTABLISHMENTS = [
        'trois-lanternes-bleues' => [
            'name' => 'Hôtel des Trois Lanternes Bleues', 'owner' => ['Maëlle', 'Kerverec'],
            'description' => 'Hôtel familial de bord de mer, ouvert toute l’année.',
            'country' => 'FR', 'city' => 'Cancale', 'postal' => '35260', 'street' => '3 venelle des Lanternes', 'position' => ['48.676000', '-1.852000'], 'timezone' => 'Europe/Paris',
            'amenities' => ['wifi', 'tv', 'parking'], 'mode' => BookingMode::Instant, 'minimum' => 1,
            'units' => [
                ['hotel', 'Chambre double vue sur la baie', 'Double room with bay view', 'Chambre au deuxième étage avec une fenêtre sur la baie. Le petit-déjeuner est servi au rez-de-chaussée.', 'Second-floor room with a window over the bay. Breakfast is served on the ground floor.', 98, 1, 1, 1, 2, 18, ['ocean', 'lit', 'bain']],
                ['hotel', 'Chambre familiale côté jardin', 'Family room on the garden side', 'Un lit double et deux lits simples, côté jardin. La chambre est au calme.', 'One double bed and two single beds on the garden side. The room is quiet.', 134, 1, 3, 1, 4, 28, ['salon-bleu', 'lit', 'bain']],
                ['hotel', 'Petite chambre sous les toits', 'Small attic room', 'Chambre mansardée pour une personne. L’accès se fait par un escalier, sans ascenseur.', 'Attic room for one person. Access is by stairs, there is no lift.', 69, 1, 1, 1, 1, 11, ['studio', 'lit', 'bain']],
            ],
        ],
        'maison-corvelune' => [
            'name' => 'Maison Corvelune', 'owner' => ['Hélène', 'Vaysselade'],
            'description' => 'Chambres d’hôtes dans une maison en pierre du Périgord noir.',
            'country' => 'FR', 'city' => 'Sarlat-la-Canéda', 'postal' => '24200', 'street' => '12 chemin de Corvelune', 'position' => ['44.889000', '1.216000'], 'timezone' => 'Europe/Paris',
            'amenities' => ['wifi', 'parking', 'pool'], 'mode' => BookingMode::Request, 'minimum' => 2,
            'units' => [
                ['guest_house', 'Chambre Noyer, entrée indépendante', 'Walnut room with private entrance', 'Chambre de plain-pied avec une entrée indépendante et une petite terrasse.', 'Ground-floor room with a private entrance and a small terrace.', 86, 1, 1, 1, 2, 22, ['maison', 'lit', 'bain']],
                ['guest_house', 'Suite Pigeonnier sur deux niveaux', 'Two-level dovecote suite', 'Ancien pigeonnier : le salon est en bas et la chambre à l’étage.', 'Former dovecote: the sitting room is downstairs and the bedroom is upstairs.', 118, 1, 2, 1, 3, 35, ['salon', 'lit', 'bain']],
            ],
        ],
        'pre-tournelou' => [
            'name' => 'Gîtes du Pré Tournelou', 'owner' => ['Bastien', 'Cantarel'],
            'description' => 'Deux gîtes ruraux sur une exploitation en activité.',
            'country' => 'FR', 'city' => 'Aurillac', 'postal' => '15000', 'street' => 'Lieu-dit Tournelou', 'position' => ['44.926000', '2.444000'], 'timezone' => 'Europe/Paris',
            'amenities' => ['kitchen', 'parking', 'tv'], 'mode' => BookingMode::Request, 'minimum' => 3,
            'units' => [
                ['cottage', 'Gîte de l’étable, six personnes', 'Converted cowshed for six', 'Ancienne étable rénovée avec une grande cuisine et un poêle à bois.', 'Renovated cowshed with a large kitchen and a wood stove.', 112, 3, 4, 2, 6, 95, ['maison-rouge', 'cuisine', 'salon', 'lit', 'bain']],
                ['cottage', 'Petit gîte du four à pain', 'Small bread-oven cottage', 'Maisonnette pour deux personnes, à côté de l’ancien four à pain.', 'Cottage for two people, next to the old bread oven.', 64, 1, 1, 1, 2, 34, ['maison', 'cuisine', 'lit', 'bain']],
            ],
        ],
        'domaine-vaubrisane' => [
            'name' => 'Domaine de Vaubrisane', 'owner' => ['Clément', 'Autheman'],
            'description' => 'Villas avec piscine au milieu des vignes du Luberon.',
            'country' => 'FR', 'city' => 'Apt', 'postal' => '84400', 'street' => '480 route de Vaubrisane', 'position' => ['43.876000', '5.396000'], 'timezone' => 'Europe/Paris',
            'amenities' => ['kitchen', 'wifi', 'parking', 'air_conditioning', 'pool'], 'mode' => BookingMode::Request, 'minimum' => 4,
            'units' => [
                ['villa', 'Villa des Ocres, piscine privée', 'Ochre villa with private pool', 'Quatre chambres, une piscine privée et une terrasse ombragée.', 'Four bedrooms, a private pool and a shaded terrace.', 340, 4, 5, 3, 8, 180, ['villa-piscine', 'salon', 'cuisine', 'lit', 'bain']],
                ['villa', 'Villa des Amandiers', 'Almond tree villa', 'Trois chambres de plain-pied et un bassin de nage.', 'Three ground-floor bedrooms and a lap pool.', 265, 3, 4, 2, 6, 130, ['resort', 'salon-bleu', 'cuisine', 'lit', 'bain']],
            ],
        ],
        'combe-orsaline' => [
            'name' => 'Refuge de la Combe Orsaline', 'owner' => ['Noé', 'Barthalay'],
            'description' => 'Chalets de montagne, fermés en avril pour entretien.', 'closed_in_april' => true,
            'country' => 'FR', 'city' => 'Briançon', 'postal' => '05100', 'street' => 'Piste de la Combe Orsaline', 'position' => ['44.899000', '6.643000'], 'timezone' => 'Europe/Paris',
            'amenities' => ['kitchen', 'parking'], 'mode' => BookingMode::Request, 'minimum' => 2,
            'units' => [
                ['house', 'Chalet Mélèze, huit couchages', 'Larch chalet sleeping eight', 'Chalet en bois avec quatre chambres et un local à skis.', 'Wooden chalet with four bedrooms and a ski room.', 228, 4, 6, 2, 8, 125, ['cabane', 'salon', 'cuisine', 'lit', 'bain']],
                ['house', 'Cabane de la lisière', 'Cabin at the edge of the forest', 'Cabane pour trois personnes, accessible à pied depuis le parking.', 'Cabin for three people, reached on foot from the car park.', 92, 1, 2, 1, 3, 30, ['foret', 'lit', 'bain']],
            ],
        ],
        'port-azelin' => [
            'name' => 'Résidence Port Azelin', 'owner' => ['Inès', 'Cabrolier'],
            'description' => 'Petite résidence de vacances près des canaux.',
            'country' => 'FR', 'city' => 'Sète', 'postal' => '34200', 'street' => '27 quai Azelin', 'position' => ['43.403000', '3.697000'], 'timezone' => 'Europe/Paris',
            'amenities' => ['kitchen', 'wifi', 'air_conditioning', 'tv'], 'mode' => BookingMode::Instant, 'minimum' => 2,
            'units' => [
                ['residence', 'Deux-pièces avec balcon sur le canal', 'One-bedroom flat with canal balcony', 'Appartement au premier étage avec un balcon sur le canal.', 'First-floor flat with a balcony over the canal.', 104, 1, 2, 1, 4, 42, ['appart', 'cuisine', 'lit', 'bain']],
                ['studio', 'Studio du pêcheur', 'Fisherman’s studio', 'Studio avec une kitchenette, à dix minutes à pied de la plage.', 'Studio with a kitchenette, ten minutes on foot from the beach.', 72, 0, 1, 1, 2, 24, ['studio', 'plage', 'bain']],
            ],
        ],
        'ferme-haldebrouck' => [
            'name' => 'Ferme Haldebrouck', 'owner' => ['Margaux', 'Vandewalle'],
            'description' => 'Ancienne ferme flamande transformée en lieu de séjour et de travail.',
            'country' => 'FR', 'city' => 'Cassel', 'postal' => '59670', 'street' => '5 chemin Haldebrouck', 'position' => ['50.800000', '2.486000'], 'timezone' => 'Europe/Paris',
            'amenities' => ['kitchen', 'wifi', 'parking', 'workspace'], 'mode' => BookingMode::Request, 'minimum' => 2,
            'units' => [
                ['apartment', 'Loft de la grange', 'Barn loft', 'Loft avec une grande table de travail et une connexion filaire.', 'Loft with a large work table and a wired connection.', 96, 1, 2, 1, 4, 70, ['loft', 'cuisine', 'lit', 'bain']],
            ],
        ],
        'casa-morvelhal' => [
            'name' => 'Casa Morvelhal', 'owner' => ['Duarte', 'Sequeira'],
            'description' => 'Maison d’hôtes dans le centre ancien.',
            'country' => 'PT', 'city' => 'Évora', 'postal' => '7000', 'street' => 'Travessa do Morvelhal 8', 'position' => ['38.571000', '-7.909000'], 'timezone' => 'Europe/Lisbon',
            'amenities' => ['wifi', 'air_conditioning'], 'mode' => BookingMode::Request, 'minimum' => 2,
            'units' => [
                ['guest_house', 'Chambre sur le patio', 'Patio room', 'Chambre au rez-de-chaussée qui s’ouvre sur un patio commun.', 'Ground-floor room that opens onto a shared patio.', 74, 1, 1, 1, 2, 20, ['salon-bleu', 'lit', 'bain']],
                ['apartment', 'Appartement sous la terrasse', 'Flat below the terrace', 'Deux chambres et un accès à la terrasse du toit.', 'Two bedrooms and access to the roof terrace.', 115, 2, 3, 1, 5, 68, ['appart', 'lit', 'bain']],
            ],
        ],
        'sant-orvello' => [
            'name' => 'Albergo Sant’Orvello', 'owner' => ['Ilaria', 'Montefusco'],
            'description' => 'Petit hôtel de six chambres, dont une proposée ici.',
            'country' => 'IT', 'city' => 'Matera', 'postal' => '75100', 'street' => 'Vico Sant’Orvello 2', 'position' => ['40.666000', '16.604000'], 'timezone' => 'Europe/Rome',
            'amenities' => ['wifi', 'air_conditioning', 'tv'], 'mode' => BookingMode::Contact, 'minimum' => 1,
            'units' => [
                ['hotel', 'Chambre voûtée en pierre', 'Vaulted stone room', 'Chambre creusée dans la roche. La température y reste fraîche en été.', 'Room cut into the rock. It stays cool in summer.', 129, 1, 1, 1, 2, 26, ['studio', 'lit', 'bain']],
            ],
        ],
        // Les trois suivants ne sont pas publiés : ils servent à tester la modération et le paiement.
        'pension-tannelried' => [
            'name' => 'Pension Tannelried', 'owner' => ['Jonas', 'Ebersbach'],
            'description' => 'Pension en lisière de la Forêt-Noire.', 'status' => ListingStatus::PendingReview,
            'country' => 'DE', 'city' => 'Freiburg im Breisgau', 'postal' => '79098', 'street' => 'Tannelriedweg 14', 'position' => ['47.996000', '7.849000'], 'timezone' => 'Europe/Berlin',
            'amenities' => ['wifi', 'parking'], 'mode' => BookingMode::Request, 'minimum' => 2,
            'units' => [
                ['guest_house', 'Chambre double avec vue sur la forêt', 'Double room with forest view', 'Chambre avec un balcon en bois. Un sentier part devant la pension.', 'Room with a wooden balcony. A footpath starts in front of the guesthouse.', 82, 1, 1, 1, 2, 19, ['foret', 'lit', 'bain']],
            ],
        ],
        'masia-riudelves' => [
            'name' => 'Masia Riudelves', 'owner' => ['Laia', 'Puigcorbé'],
            'description' => 'Ferme catalane louée en entier.', 'status' => ListingStatus::PendingPayment,
            'country' => 'ES', 'city' => 'Girona', 'postal' => '17001', 'street' => 'Camí de Riudelves 1', 'position' => ['41.979000', '2.821000'], 'timezone' => 'Europe/Madrid',
            'amenities' => ['kitchen', 'parking', 'pool'], 'mode' => BookingMode::Request, 'minimum' => 3,
            'units' => [
                ['house', 'Ferme entière pour dix personnes', 'Entire farmhouse for ten', 'Cinq chambres, une piscine et une cuisine pour les grands groupes.', 'Five bedrooms, a pool and a kitchen for large groups.', 295, 5, 7, 3, 10, 240, ['maison', 'villa-piscine', 'cuisine', 'lit', 'bain']],
            ],
        ],
        'auberge-rossignel' => [
            'name' => 'Auberge Rossignel', 'owner' => ['Théo', 'Muhlbach'],
            'description' => 'Auberge de village dont l’annonce est en cours de rédaction.', 'status' => ListingStatus::Draft,
            'country' => 'FR', 'city' => 'Kaysersberg Vignoble', 'postal' => '68240', 'street' => '9 rue du Rossignel', 'position' => ['48.139000', '7.263000'], 'timezone' => 'Europe/Paris',
            'amenities' => ['wifi'], 'mode' => BookingMode::Request, 'minimum' => 1,
            'units' => [
                ['hotel', 'Chambre du vigneron', 'Winegrower’s room', 'Chambre au-dessus de la salle de l’auberge.', 'Room above the inn’s dining room.', 88, 1, 1, 1, 2, 17, ['salon', 'lit', 'bain']],
            ],
        ],
    ];

    private ObjectManager $em;
    private \DateTimeImmutable $now;
    private Currency $currency;
    private ListingPurpose $purpose;
    private SubscriptionPlan $plan;
    private string $passwordHash;

    public function __construct(
        private readonly ImportReferenceCommand $importReference,
        private readonly UserPasswordHasherInterface $hasher,
        #[Autowire('%kernel.project_dir%/assets/images/listings')] private readonly string $photoDir,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->em = $manager;
        $this->now = new \DateTimeImmutable();
        // Sans --append, la commande de fixtures vide aussi les référentiels.
        if (!$manager->getRepository(Country::class)->count([])) {
            ($this->importReference)(new SymfonyStyle(new ArrayInput([]), new NullOutput()));
        }
        $this->currency = $this->get(Currency::class, 'code', 'EUR');
        $this->purpose = $this->get(ListingPurpose::class, 'code', 'short_term_rent');
        $this->plan = $manager->getRepository(SubscriptionPlan::class)->findOneBy(['code' => self::PLAN]) ?? $this->createPlan();
        $this->passwordHash = $this->hasher->hashPassword(new User(), self::PASSWORD);

        $number = 0;
        foreach (self::ESTABLISHMENTS as $key => $data) {
            ++$number;
            if (!$user = $manager->getRepository(User::class)->findOneBy(['emailNormalized' => $key.'@example.com'])) {
                $this->createEstablishment($key, $data, $number);
            } elseif (
                // Les établissements chargés avant l'ajout du slug n'en ont pas.
                ($member = $manager->getRepository(OrganizationMember::class)->findOneBy(['user' => $user]))
                && $owner = $manager->getRepository(OwnerProfile::class)->findOneBy(['organization' => $member->organization, 'slug' => null])
            ) {
                $owner->slug = $key;
            }
            $manager->flush();
        }
    }

    private function createEstablishment(string $key, array $data, int $number): void
    {
        $status = $data['status'] ?? ListingStatus::Published;
        $country = $this->get(Country::class, 'iso2', $data['country']);
        $owner = $this->createOwner($key, $data, $country, $status);

        $address = new Address();
        $address->country = $country;
        $address->city = $this->findOrCreateCity($country, $data);
        $address->addressLine1 = $data['street'];
        $address->postalCode = $data['postal'];
        [$address->latitude, $address->longitude] = $data['position'];
        $address->timezoneName = $data['timezone'];
        $this->em->persist($address);

        $subscription = \in_array($status, [ListingStatus::Published, ListingStatus::PendingReview], true) ? $this->createSubscription($owner) : null;

        foreach ($data['units'] as $i => $unit) {
            $reference = \sprintf('DEMO-%02d-%d', $number, $i + 1);
            $property = $this->createProperty($owner, $address, $reference, $unit, $data['amenities']);
            $listing = $this->createListing($property, $reference, $unit, $data, $status);
            $this->addPhotos($listing, $unit[11]);
            $this->addPricesAndFees($listing);
            $this->addCalendar($listing, $data);

            if ($subscription) {
                $item = new SubscriptionItem();
                $item->subscription = $subscription;
                $item->listing = $listing;
                $item->startedAt = $subscription->startedAt;
                $this->em->persist($item);
            }
        }
    }

    private function createOwner(string $key, array $data, Country $country, ListingStatus $status): OwnerProfile
    {
        $user = new User();
        $user->email = $key.'@example.com';
        $user->passwordHash = $this->passwordHash;
        $user->status = UserStatus::Active;
        $user->emailVerifiedAt = $this->now;
        $profile = new UserProfile();
        $profile->user = $user;
        [$profile->firstName, $profile->lastName] = $data['owner'];
        $user->profile = $profile;

        $role = new UserRole();
        $role->user = $user;
        $role->role = $this->get(Role::class, 'code', 'owner');

        $organization = new Organization();
        $organization->legalName = $organization->displayName = $data['name'];
        $organization->organizationType = OrganizationType::OwnerBusiness;
        $organization->registrationCountry = $country;
        $organization->status = OrganizationStatus::Active;

        $member = new OrganizationMember();
        $member->organization = $organization;
        $member->user = $user;
        $member->role = OrganizationRole::Admin;
        $member->joinedAt = $this->now;

        $owner = new OwnerProfile();
        $owner->organization = $organization;
        $owner->publicName = $data['name'];
        $owner->slug = $key;
        $owner->description = $data['description'];
        $owner->verificationStatus = match ($status) {
            ListingStatus::Published => VerificationStatus::Verified,
            ListingStatus::PendingReview => VerificationStatus::Pending,
            default => VerificationStatus::Unverified,
        };

        array_map($this->em->persist(...), [$user, $role, $organization, $member, $owner]);

        return $owner;
    }

    private function findOrCreateCity(Country $country, array $data): City
    {
        if ($city = $this->em->getRepository(City::class)->findOneBy(['country' => $country, 'canonicalName' => $data['city']])) {
            return $city;
        }
        $city = new City();
        $city->country = $country;
        $city->canonicalName = $data['city'];
        $city->slug = self::slug($data['city']);
        [$city->latitude, $city->longitude] = $data['position'];
        $this->em->persist($city);

        return $city;
    }

    private function createProperty(OwnerProfile $owner, Address $address, string $reference, array $unit, array $amenities): Property
    {
        $property = new Property();
        $property->ownerProfile = $owner;
        $property->address = $address;
        $property->propertyType = $this->get(PropertyType::class, 'code', $unit[0]);
        $property->internalReference = $reference;
        $property->bedroomCount = $unit[6];
        $property->bedCount = $unit[7];
        $property->bathroomCount = (string) $unit[8];
        $property->maxGuests = $unit[9];
        $property->livingAreaValue = (string) $unit[10];
        $property->livingAreaUnit = AreaUnit::M2;
        $property->isFurnished = true;
        $this->em->persist($property);

        foreach ($amenities as $code) {
            $link = new PropertyAmenity();
            $link->property = $property;
            $link->amenity = $this->get(Amenity::class, 'code', $code);
            $this->em->persist($link);
        }

        return $property;
    }

    private function createListing(Property $property, string $reference, array $unit, array $data, ListingStatus $status): Listing
    {
        $owner = $property->ownerProfile;
        $listing = new Listing();
        $listing->publicReference = $reference;
        $listing->property = $property;
        $listing->ownerProfile = $owner;
        $listing->organization = $owner->organization;
        $listing->listingPurpose = $this->purpose;
        $listing->status = $status;
        $listing->publicationLocale = 'fr';
        $listing->country = $property->address->country;
        $listing->currency = $this->currency;
        $listing->priceAmountMinor = $unit[5] * 100;
        $listing->pricePeriod = PricePeriod::Night;
        $listing->minimumStayNights = $data['minimum'];
        $listing->maximumStayNights = 30;
        $listing->bookingMode = $data['mode'];
        $listing->publishedAt = ListingStatus::Published === $status ? $this->now : null;
        $listing->isVerified = VerificationStatus::Verified === $owner->verificationStatus;
        $this->em->persist($listing);

        foreach (['fr' => [$unit[1], $unit[3]], 'en' => [$unit[2], $unit[4]]] as $locale => [$title, $description]) {
            $translation = new ListingTranslation();
            $translation->listing = $listing;
            $translation->locale = $locale;
            $translation->title = $title;
            $translation->slug = self::slug($data['name'].' '.$title);
            $translation->shortDescription = $translation->description = $description;
            $translation->translationStatus = TranslationStatus::Published;
            $this->em->persist($translation);
        }

        return $listing;
    }

    private function addPhotos(Listing $listing, array $photos): void
    {
        foreach ($photos as $i => $photo) {
            $media = new ListingMedia();
            $media->listing = $listing;
            $media->mediaAsset = $this->findOrCreatePhoto($photo);
            $media->sortOrder = $i;
            $media->isCover = 0 === $i;
            $media->altText = \sprintf('%s, photo %d', $listing->ownerProfile->publicName, $i + 1);
            $this->em->persist($media);
        }
    }

    private function findOrCreatePhoto(string $name): MediaAsset
    {
        $identity = ['storageProvider' => 'asset_mapper', 'storageKey' => 'images/listings/'.$name.'.jpg'];
        if ($asset = $this->em->getRepository(MediaAsset::class)->findOneBy($identity)) {
            return $asset;
        }
        $file = $this->photoDir.'/'.$name.'.jpg';
        $asset = new MediaAsset();
        $asset->storageProvider = $identity['storageProvider'];
        $asset->storageKey = $identity['storageKey'];
        $asset->mimeType = 'image/jpeg';
        $asset->fileSize = filesize($file);
        [$asset->width, $asset->height] = getimagesize($file);
        $asset->status = MediaStatus::Ready;
        $this->em->persist($asset);
        // Une autre annonce du même établissement peut utiliser la même photo : la recherche doit la trouver.
        $this->em->flush();

        return $asset;
    }

    private function addPricesAndFees(Listing $listing): void
    {
        $season = new ListingSeasonalPrice();
        $season->listing = $listing;
        $season->currency = $this->currency;
        $season->startDate = $this->nextFirstDayOf('july');
        $season->endDate = $season->startDate->modify('+2 months');
        // Majoration de 25 %, arrondie à l'euro inférieur.
        $season->amountMinor = intdiv($listing->priceAmountMinor * 125, 10000) * 100;
        $this->em->persist($season);

        if ('hotel' === $listing->property->propertyType->code) {
            return;
        }
        $fee = new ListingFee();
        $fee->listing = $listing;
        $fee->feeType = $this->get(FeeType::class, 'code', 'cleaning');
        $fee->calculationType = FeeCalculation::Fixed;
        $fee->amountMinor = 1500 + 1000 * $listing->property->bedroomCount;
        $fee->currency = $this->currency;
        $this->em->persist($fee);
    }

    private function addCalendar(Listing $listing, array $data): void
    {
        $calendar = new AvailabilityCalendar();
        $calendar->listing = $listing;
        $calendar->timezoneName = $data['timezone'];
        $calendar->defaultCheckinTime = new \DateTimeImmutable('16:00');
        $calendar->defaultCheckoutTime = new \DateTimeImmutable('10:00');
        $this->em->persist($calendar);

        if ($data['closed_in_april'] ?? false) {
            $block = new AvailabilityBlock();
            $block->calendar = $calendar;
            $block->startDate = $this->nextFirstDayOf('april');
            $block->endDate = $block->startDate->modify('+1 month');
            $block->blockType = BlockType::Maintenance;
            $block->reason = 'Entretien annuel';
            $this->em->persist($block);
        }
    }

    private function createPlan(): SubscriptionPlan
    {
        $plan = new SubscriptionPlan();
        $plan->code = self::PLAN;
        $plan->billingInterval = BillingInterval::Month;
        $plan->currency = $this->currency;
        $plan->priceAmountMinor = 0;
        // Une offre inactive n'est pas proposée à la vente.
        $plan->isActive = false;
        $translation = new SubscriptionPlanTranslation();
        $translation->subscriptionPlan = $plan;
        $translation->locale = 'fr';
        $translation->name = 'Démonstration';
        $this->em->persist($plan);
        $this->em->persist($translation);

        return $plan;
    }

    private function createSubscription(OwnerProfile $owner): Subscription
    {
        $subscription = new Subscription();
        $subscription->ownerProfile = $owner;
        $subscription->subscriptionPlan = $this->plan;
        $subscription->status = SubscriptionStatus::Active;
        $subscription->currency = $this->currency;
        $subscription->unitPriceAmountMinor = $this->plan->priceAmountMinor;
        $subscription->startedAt = $subscription->currentPeriodStart = $this->now;
        $subscription->currentPeriodEnd = $this->now->modify('+1 month');
        $this->em->persist($subscription);

        return $subscription;
    }

    private function nextFirstDayOf(string $month): \DateTimeImmutable
    {
        $date = $this->now->modify('first day of '.$month.' midnight');

        return $date < $this->now ? $date->modify('+1 year') : $date;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function get(string $class, string $field, string $value): object
    {
        return $this->em->getRepository($class)->findOneBy([$field => $value])
            ?? throw new \RuntimeException(\sprintf('"%s" est absent de %s : lancez app:reference:import.', $value, $class));
    }

    private static function slug(string $text): string
    {
        return (new AsciiSlugger('fr'))->slug($text)->lower()->toString();
    }
}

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
use App\Entity\Compliance\OwnerDeclaration;
use App\Entity\Catalog\Establishment;
use App\Entity\Catalog\EstablishmentMedia;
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
use App\Enum\DeclarationStatus;
use App\Enum\FeeCalculation;
use App\Enum\ListingStatus;
use App\Enum\MediaStatus;
use App\Enum\OrganizationRole;
use App\Enum\OrganizationStatus;
use App\Enum\OrganizationType;
use App\Enum\PlatformCheck;
use App\Enum\PricePeriod;
use App\Enum\SubscriptionStatus;
use App\Enum\TranslationStatus;
use App\Enum\UserStatus;
use App\Enum\VerificationStatus;
use App\Service\ListingPhotos;
use App\Service\OwnerDeclarations;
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
    public const PASSWORD = '0000';

    /** Un établissement par hôte, de hote01 à hote99. */
    public const COUNT = 99;
    private const SEED = 1;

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

    /** Fiches des établissements. Les horaires d'arrivée et de départ sont ceux des calendriers : 16 h et 10 h. */
    private const DETAILS = [
        'trois-lanternes-bleues' => [
            'type' => 'hotel', 'units' => 3, 'stars' => 3, 'year' => 1964, 'languages' => ['fr', 'en', 'de'], 'allowed' => ['children', 'pets'],
            'amenities' => ['breakfast', 'heating', 'terrace', 'smoke_detector', 'fire_extinguisher', 'first_aid_kit'],
            'checkin_end' => '22:00', 'quiet' => ['22:00', '07:00'],
            'neighborhood' => 'L’hôtel est dans le vieux Cancale, à cinq minutes à pied du port. Des restaurants de fruits de mer sont ouverts toute l’année.',
            'directions' => 'En train, descendez à Saint-Malo puis prenez le bus vers Cancale. Le parking est derrière l’hôtel.',
            'rules' => 'Le petit-déjeuner est servi de 7 h 30 à 10 h. L’hôtel n’a pas d’ascenseur.',
        ],
        'maison-corvelune' => [
            'type' => 'guest_house', 'units' => 2, 'stars' => null, 'year' => 2011, 'languages' => ['fr', 'en', 'es'], 'allowed' => ['children'],
            'amenities' => ['breakfast', 'garden', 'terrace', 'heating', 'barbecue', 'smoke_detector', 'first_aid_kit'],
            'checkin_end' => '20:00', 'quiet' => ['22:00', '08:00'],
            'neighborhood' => 'La maison est entourée de noyers, à deux kilomètres du centre médiéval de Sarlat.',
            'directions' => 'En voiture, suivez le chemin de Corvelune jusqu’au portail bleu. La gare de Sarlat est à trois kilomètres.',
            'rules' => 'La piscine est ouverte de 9 h à 20 h, de mai à septembre. Les enfants y sont sous la surveillance d’un adulte.',
        ],
        'pre-tournelou' => [
            'type' => 'cottage', 'units' => 2, 'stars' => null, 'year' => 2006, 'languages' => ['fr', 'en'], 'allowed' => ['children', 'pets'],
            'amenities' => ['washer', 'heating', 'garden', 'barbecue', 'crib', 'smoke_detector', 'fire_extinguisher', 'first_aid_kit'],
            'checkin_end' => '21:00', 'quiet' => ['22:30', '07:00'],
            'neighborhood' => 'Les gîtes sont dans une ferme en activité, entre Aurillac et les monts du Cantal.',
            'directions' => 'Une voiture est nécessaire. La route est étroite sur le dernier kilomètre.',
            'rules' => 'Tenez les chiens en laisse près des vaches. Le bois pour le poêle est fourni.',
        ],
        'domaine-vaubrisane' => [
            'type' => 'villa', 'units' => 2, 'stars' => 4, 'year' => 2015, 'languages' => ['fr', 'en', 'it', 'nl'], 'allowed' => ['children'],
            'amenities' => ['washer', 'dryer', 'heating', 'garden', 'terrace', 'barbecue', 'ev_charger', 'smoke_detector', 'co_detector', 'fire_extinguisher', 'first_aid_kit'],
            'checkin_end' => '20:00', 'quiet' => ['22:00', '08:00'],
            'neighborhood' => 'Le domaine est au milieu des vignes, à six kilomètres du marché d’Apt.',
            'directions' => 'L’aéroport de Marseille est à une heure de route. La borne de recharge est à l’entrée du domaine.',
            'rules' => 'Les piscines sont sécurisées par une alarme. Ne cueillez pas le raisin.',
        ],
        'combe-orsaline' => [
            'type' => 'house', 'units' => 2, 'stars' => null, 'year' => 1998, 'languages' => ['fr', 'en', 'it'], 'allowed' => ['children', 'pets'],
            'amenities' => ['heating', 'terrace', 'washer', 'smoke_detector', 'co_detector', 'fire_extinguisher', 'first_aid_kit'],
            'checkin_end' => '19:00', 'quiet' => ['22:00', '07:00'],
            'neighborhood' => 'Le refuge est à 1 700 mètres d’altitude, près des pistes de ski et des sentiers.',
            'directions' => 'Les pneus neige sont obligatoires en hiver. La gare de Briançon est à huit kilomètres.',
            'rules' => 'Laissez les chaussures de ski dans le local. Le refuge est fermé en avril.',
        ],
        'port-azelin' => [
            'type' => 'residence', 'units' => 2, 'stars' => 3, 'year' => 2009, 'languages' => ['fr', 'en', 'es'], 'allowed' => ['children'],
            'amenities' => ['washer', 'elevator', 'terrace', 'heating', 'smoke_detector', 'fire_extinguisher'],
            'checkin_end' => '21:00', 'quiet' => ['22:00', '08:00'],
            'neighborhood' => 'La résidence est au bord du canal, entre les halles de Sète et le port de pêche.',
            'directions' => 'La gare de Sète est à douze minutes à pied. Le stationnement est payant sur le quai.',
            'rules' => 'Ne laissez rien sécher sur les balcons côté canal.',
        ],
        'ferme-haldebrouck' => [
            'type' => 'house', 'units' => 1, 'stars' => null, 'year' => 2018, 'languages' => ['fr', 'en', 'nl'], 'allowed' => ['children', 'pets', 'events'],
            'amenities' => ['washer', 'heating', 'garden', 'ev_charger', 'wheelchair_access', 'smoke_detector', 'co_detector', 'fire_extinguisher', 'first_aid_kit'],
            'checkin_end' => '21:00', 'quiet' => ['23:00', '07:00'],
            'neighborhood' => 'La ferme est au pied du mont Cassel, au milieu des houblonnières.',
            'directions' => 'La gare de Cassel est à trois kilomètres. La ferme prête deux vélos.',
            'rules' => 'Les réunions et les fêtes se terminent à 23 h. Prévenez-nous avant votre arrivée.',
        ],
        'casa-morvelhal' => [
            'type' => 'guest_house', 'units' => 2, 'stars' => null, 'year' => 2013, 'languages' => ['pt', 'en', 'es', 'fr'], 'allowed' => ['children'],
            'amenities' => ['breakfast', 'terrace', 'heating', 'smoke_detector', 'first_aid_kit'],
            'checkin_end' => '22:00', 'quiet' => ['22:00', '08:00'],
            'neighborhood' => 'La maison est dans les remparts d’Évora, à quatre minutes à pied du temple romain.',
            'directions' => 'Les voitures ne passent pas dans la ruelle. Un parking public gratuit est à 300 mètres.',
            'rules' => 'Le patio est commun aux deux logements.',
        ],
        'sant-orvello' => [
            'type' => 'hotel', 'units' => 6, 'stars' => 3, 'year' => 2003, 'languages' => ['it', 'en', 'fr'], 'allowed' => ['children'],
            'amenities' => ['breakfast', 'restaurant', 'heating', 'smoke_detector', 'fire_extinguisher', 'first_aid_kit'],
            'checkin_end' => '23:00', 'quiet' => ['23:00', '07:00'],
            'neighborhood' => 'L’hôtel est dans les Sassi, le quartier ancien creusé dans la roche.',
            'directions' => 'Le quartier est piéton. Nous venons chercher les bagages à la place la plus proche.',
            'rules' => 'L’accès comprend quarante marches.',
        ],
        'pension-tannelried' => [
            'type' => 'guest_house', 'units' => 1, 'stars' => null, 'year' => 1987, 'languages' => ['de', 'en', 'fr'], 'allowed' => ['children', 'pets'],
            'amenities' => ['breakfast', 'heating', 'garden', 'terrace', 'smoke_detector', 'first_aid_kit'],
            'checkin_end' => '21:00', 'quiet' => ['22:00', '07:00'],
            'neighborhood' => 'La pension est à la lisière de la Forêt-Noire. Un sentier part devant la porte.',
            'directions' => 'Le tramway s’arrête à dix minutes à pied. Le parking a quatre places.',
            'rules' => 'Laissez les chaussures de randonnée à l’entrée.',
        ],
        'masia-riudelves' => [
            'type' => 'house', 'units' => 1, 'stars' => null, 'year' => 1920, 'languages' => ['ca', 'es', 'en', 'fr'], 'allowed' => ['children', 'pets', 'events'],
            'amenities' => ['washer', 'dryer', 'heating', 'garden', 'barbecue', 'crib', 'smoke_detector', 'fire_extinguisher', 'first_aid_kit'],
            'checkin_end' => '20:00', 'quiet' => ['23:00', '08:00'],
            'neighborhood' => 'La ferme est isolée, au milieu des champs, à dix minutes en voiture de Girona.',
            'directions' => 'Le dernier kilomètre est une piste en terre. L’aéroport de Girona est à vingt minutes.',
            'rules' => 'La musique est interdite dehors après 23 h.',
        ],
        'auberge-rossignel' => [
            'type' => 'hotel', 'units' => 1, 'stars' => 2, 'year' => 1952, 'languages' => ['fr', 'de', 'en'], 'allowed' => ['children', 'pets'],
            'amenities' => ['breakfast', 'restaurant', 'heating', 'smoke_detector', 'fire_extinguisher'],
            'checkin_end' => '21:00', 'quiet' => ['22:00', '07:00'],
            'neighborhood' => 'L’auberge est dans la rue principale du village, sur la route des vins d’Alsace.',
            'directions' => 'Le bus depuis Colmar s’arrête à deux minutes à pied.',
            'rules' => 'Le restaurant est fermé le mardi.',
        ],
    ];

    /** État de la déclaration d'indépendance. Un établissement absent de la liste n'a rien déclaré. */
    private const DECLARATIONS = [
        'trois-lanternes-bleues' => DeclarationStatus::Declared,
        'maison-corvelune' => DeclarationStatus::Declared,
        'pre-tournelou' => DeclarationStatus::Declared,
        'domaine-vaubrisane' => DeclarationStatus::Withdrawn,
        'combe-orsaline' => DeclarationStatus::Declared,
        'port-azelin' => DeclarationStatus::Declared,
        'ferme-haldebrouck' => DeclarationStatus::Declared,
        'casa-morvelhal' => DeclarationStatus::Expired,
        // Rejetée par la recherche manuelle il y a 5 mois : le délai de 3 mois est passé, le propriétaire peut déclarer à nouveau.
        'pension-tannelried' => DeclarationStatus::Rejected,
        // Rejetée il y a 1 mois après un signalement (ModerationFixtures) : le propriétaire attend encore 2 mois.
        'masia-riudelves' => DeclarationStatus::Rejected,
        // Prend fin dans 20 jours : la page Établissement propose de renouveler, et app:declarations:process envoie le rappel.
        'auberge-rossignel' => DeclarationStatus::Declared,
    ];

    /** Âge des déclarations qui n'ont pas l'âge par défaut (2 mois, ou 13 mois pour une déclaration expirée). */
    private const DECLARED_AGO = [
        'pension-tannelried' => '-8 months',
        'auberge-rossignel' => '-11 months -10 days',
    ];

    private ObjectManager $em;
    private \DateTimeImmutable $now;
    private Currency $currency;
    private ListingPurpose $purpose;
    /** Photos qui complètent celles de l'unité. Les fichiers « -detail » sont des recadrages des autres photos. */
    private const INTERIORS = ['appart', 'appart-detail', 'bain', 'bain-detail', 'bain-detail-2', 'lit', 'lit-detail', 'lit-detail-2', 'loft', 'loft-detail', 'salon', 'salon-detail', 'salon-bleu', 'salon-bleu-detail', 'studio', 'studio-detail'];
    private const KITCHEN = ['cuisine', 'cuisine-detail'];
    private const SURROUNDINGS = ['foret', 'maison-rouge', 'ocean', 'plage'];

    private SubscriptionPlan $plan;
    private string $passwordHash;

    public function __construct(
        private readonly ImportReferenceCommand $importReference,
        private readonly UserPasswordHasherInterface $hasher,
        #[Autowire('%kernel.project_dir%/assets/images/listings')] private readonly string $photoDir,
    ) {
    }

    public static function email(int $number): string
    {
        return \sprintf('hote%02d@hote.hote', $number);
    }

    /** @return list<string> première annonce de chaque établissement publié */
    public static function publishedReferences(): array
    {
        $references = [];
        foreach (array_values(self::all()) as $i => $data) {
            if (ListingStatus::Published === ($data['status'] ?? ListingStatus::Published)) {
                $references[] = \sprintf('DEMO-%02d-1', $i + 1);
            }
        }

        return $references;
    }

    /** @return array<string, array<string, mixed>> les établissements écrits à la main, puis ceux tirés au hasard */
    private static function all(): array
    {
        return self::ESTABLISHMENTS + (new RandomData(self::SEED))->establishments(self::COUNT - \count(self::ESTABLISHMENTS));
    }

    public function load(ObjectManager $manager): void
    {
        $this->em = $manager;
        $this->now = new \DateTimeImmutable();
        // Sans --append, la commande de fixtures vide aussi les référentiels.
        if (!$manager->getRepository(Country::class)->count([])) {
            ($this->importReference)(new SymfonyStyle(new ArrayInput([]), new NullOutput()));
            // Sans cela, chaque flush() compare aussi les milliers de traductions des référentiels.
            $manager->clear();
        }
        $this->currency = $this->get(Currency::class, 'code', 'EUR');
        $this->purpose = $this->get(ListingPurpose::class, 'code', 'short_term_rent');
        $this->plan = $manager->getRepository(SubscriptionPlan::class)->findOneBy(['code' => self::PLAN]) ?? $this->createPlan();
        $this->passwordHash = $this->hasher->hashPassword(new User(), self::PASSWORD);

        $number = 0;
        foreach (self::all() as $key => $data) {
            ++$number;
            if (!$user = $manager->getRepository(User::class)->findOneBy(['emailNormalized' => self::email($number)])) {
                $this->createEstablishment($key, $data, $number);
            } else {
                $this->complete($key, $data, $number, $user);
            }
            $manager->flush();
        }
    }

    private function createEstablishment(string $key, array $data, int $number): void
    {
        $status = $data['status'] ?? ListingStatus::Published;
        $country = $this->get(Country::class, 'iso2', $data['country']);
        $owner = $this->createOwner($key, $data, $number, $country, $status);

        $address = new Address();
        $address->country = $country;
        $address->city = $this->findOrCreateCity($country, $data);
        $address->addressLine1 = $data['street'];
        $address->postalCode = $data['postal'];
        [$address->latitude, $address->longitude] = $data['position'];
        $address->timezoneName = $data['timezone'];
        $this->em->persist($address);

        $this->addEstablishment($key, $data, $number, $owner, $address);

        $subscription = \in_array($status, [ListingStatus::Published, ListingStatus::PendingReview], true) ? $this->createSubscription($owner) : null;

        foreach ($data['units'] as $i => $unit) {
            $reference = \sprintf('DEMO-%02d-%d', $number, $i + 1);
            $property = $this->createProperty($owner, $address, $reference, $unit, $data['amenities']);
            $listing = $this->createListing($property, $reference, $unit, $data, $status);
            $this->addPhotos($listing, self::photos($reference, $unit[11], $data['amenities']));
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

    private function createOwner(string $key, array $data, int $number, Country $country, ListingStatus $status): OwnerProfile
    {
        $user = new User();
        $user->email = self::email($number);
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
        $this->addDeclaration($key, $data, $owner, $user);

        return $owner;
    }

    /** Ajoute à un établissement déjà chargé ce que les versions précédentes des fixtures ne créaient pas. */
    private function complete(string $key, array $data, int $number, User $user): void
    {
        $member = $this->em->getRepository(OrganizationMember::class)->findOneBy(['user' => $user]);
        if (!$owner = $member ? $this->em->getRepository(OwnerProfile::class)->findOneBy(['organization' => $member->organization]) : null) {
            return;
        }
        $owner->slug ??= $key;
        if (!$this->em->getRepository(OwnerDeclaration::class)->count(['ownerProfile' => $owner])) {
            $this->addDeclaration($key, $data, $owner, $user);
        }
        foreach ($data['units'] as $i => $unit) {
            $reference = \sprintf('DEMO-%02d-%d', $number, $i + 1);
            if ($listing = $this->em->getRepository(Listing::class)->findOneBy(['publicReference' => $reference])) {
                $this->addPhotos($listing, self::photos($reference, $unit[11], $data['amenities']));
            }
        }
        $property = $this->em->getRepository(Property::class)->findOneBy(['ownerProfile' => $owner], ['internalReference' => 'ASC']);
        if ($property && !$this->em->getRepository(Establishment::class)->count(['ownerProfile' => $owner])) {
            $this->addEstablishment($key, $data, $number, $owner, $property->address);
        }
    }

    private function addEstablishment(string $key, array $data, int $number, OwnerProfile $owner, Address $address): void
    {
        $details = $data['details'] ?? self::DETAILS[$key];
        $establishment = new Establishment();
        $establishment->ownerProfile = $owner;
        $establishment->address = $address;
        $establishment->propertyType = $this->get(PropertyType::class, 'code', $details['type']);
        $establishment->unitCount = $details['units'];
        $establishment->starRating = $details['stars'];
        $establishment->openingYear = $details['year'];
        $establishment->spokenLanguages = $details['languages'];
        $establishment->neighborhood = $details['neighborhood'];
        $establishment->directions = $details['directions'];
        $establishment->contactEmail = self::email($number);
        // Numéros que l'Arcep réserve aux œuvres de fiction.
        $establishment->contactPhone = \sprintf('+33 1 99 00 10 %02d', $number);
        $owner->organization->websiteUrl ??= 'https://'.$key.'.example.com';
        $establishment->checkinFrom = new \DateTimeImmutable('16:00');
        $establishment->checkinUntil = new \DateTimeImmutable($details['checkin_end']);
        $establishment->checkoutUntil = new \DateTimeImmutable('10:00');
        $establishment->quietFrom = new \DateTimeImmutable($details['quiet'][0]);
        $establishment->quietUntil = new \DateTimeImmutable($details['quiet'][1]);
        $establishment->childrenAllowed = \in_array('children', $details['allowed'], true);
        $establishment->petsAllowed = \in_array('pets', $details['allowed'], true);
        $establishment->eventsAllowed = \in_array('events', $details['allowed'], true);
        $establishment->houseRules = $details['rules'];
        foreach ([...$data['amenities'], ...$details['amenities']] as $code) {
            $establishment->amenities->add($this->get(Amenity::class, 'code', $code));
        }
        $this->em->persist($establishment);

        // La photo principale de chaque logement d'abord.
        $photos = array_column($data['units'], 11);
        foreach (array_values(array_unique([...array_column($photos, 0), ...array_merge(...$photos)])) as $i => $photo) {
            $media = new EstablishmentMedia();
            $media->establishment = $establishment;
            $media->mediaAsset = $this->findOrCreatePhoto($photo);
            $media->sortOrder = $i;
            $this->em->persist($media);
        }
    }

    private function addDeclaration(string $key, array $data, OwnerProfile $owner, User $user): void
    {
        if (!$status = $data['declaration'] ?? self::DECLARATIONS[$key] ?? null) {
            return;
        }
        $declaration = new OwnerDeclaration();
        $declaration->ownerProfile = $owner;
        $declaration->status = $status;
        $declaration->textVersion = OwnerDeclarations::TEXT_VERSION;
        $declaration->declaredBy = $user;
        $declaration->declaredAt = $this->now->modify(self::DECLARED_AGO[$key] ?? (DeclarationStatus::Expired === $status ? '-13 months' : '-2 months'));
        $declaration->expiresAt = $declaration->declaredAt->modify('+12 months');
        if (DeclarationStatus::Withdrawn === $status) {
            $declaration->withdrawnAt = $this->now->modify('-1 week');
        }
        if ('pension-tannelried' === $key) {
            $declaration->checkedAt = $declaration->rejectedAt = $this->now->modify('-5 months');
            $declaration->checkResult = PlatformCheck::Found;
        }
        if ('masia-riudelves' === $key) {
            $declaration->rejectedAt = $this->now->modify('-1 month');
        }
        $this->em->persist($declaration);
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

    /**
     * @param list<string> $photos    photos propres à l'unité, la principale d'abord
     * @param list<string> $amenities
     *
     * @return list<string> de 6 à 20 photos différentes, toujours les mêmes pour une référence
     */
    private static function photos(string $reference, array $photos, array $amenities): array
    {
        $random = new RandomData(crc32($reference));
        $interiors = [...self::INTERIORS, ...(\in_array('kitchen', $amenities, true) ? self::KITCHEN : [])];
        $all = array_unique([...$photos, ...$random->shuffle($interiors), ...$random->shuffle(self::SURROUNDINGS)]);

        return \array_slice($all, 0, $random->number(ListingPhotos::MIN_COUNT, ListingPhotos::MAX_COUNT));
    }

    /** Complète aussi une annonce chargée quand elle n'avait que trois à cinq photos. */
    private function addPhotos(Listing $listing, array $photos): void
    {
        $existing = $this->em->getRepository(ListingMedia::class)->findBy(['listing' => $listing]);
        if (\count($existing) >= ListingPhotos::MIN_COUNT) {
            return;
        }
        $keys = array_map(static fn (ListingMedia $m): string => basename($m->mediaAsset->storageKey, '.jpg'), $existing);
        $order = $existing ? max(array_map(static fn (ListingMedia $m): int => $m->sortOrder, $existing)) + 1 : 0;
        foreach (array_values(array_diff($photos, $keys)) as $i => $photo) {
            $i += $order;
            $media = new ListingMedia();
            $media->listing = $listing;
            $media->mediaAsset = $this->findOrCreatePhoto($photo);
            $media->sortOrder = $i;
            $media->isCover = !$existing && 0 === $i;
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

<?php

namespace App\DataFixtures;

use App\Enum\BookingMode;
use App\Enum\BookingStatus;
use App\Enum\DeclarationStatus;
use App\Enum\ListingStatus;
use App\Enum\ReviewStatus;
use App\Enum\UserStatus;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Données tirées au hasard pour les comptes de démonstration.
 * La graine est fixe : chaque chargement donne les mêmes données, et la commande peut être relancée avec --append.
 */
final class RandomData
{
    private const FIRST_NAMES = ['Adèle', 'Alban', 'Amandine', 'Anouk', 'Antoine', 'Aurore', 'Basile', 'Béatrice', 'Capucine', 'Cédric', 'Chloé', 'Corentin', 'Damien', 'Delphine', 'Édouard', 'Éléonore', 'Émile', 'Estelle', 'Fabien', 'Flora', 'Gaspard', 'Gwenaëlle', 'Hugo', 'Irène', 'Jade', 'Joachim', 'Justine', 'Karim', 'Léa', 'Léon', 'Louise', 'Malik', 'Manon', 'Mathilde', 'Nora', 'Octave', 'Pauline', 'Quentin', 'Rachel', 'Romain', 'Salomé', 'Simon', 'Tiphaine', 'Ulysse', 'Valentine', 'Victor', 'Yasmine', 'Zoé'];
    private const LAST_NAMES = ['Aubertin', 'Barbezat', 'Belloc', 'Bonnefoy', 'Cazaux', 'Chardonnel', 'Coutelier', 'Dambrine', 'Delacourt', 'Desmoulins', 'Escoffier', 'Estrade', 'Fabrègue', 'Ferrandi', 'Fontanille', 'Gardanne', 'Garrigou', 'Guillemard', 'Hautecloque', 'Jourdain', 'Kermadec', 'Lacombe', 'Lamoureux', 'Lestrade', 'Malaval', 'Marchandeau', 'Mercadier', 'Montagnac', 'Noailles', 'Ollivier', 'Pellerin', 'Peyrolles', 'Quintard', 'Rambaud', 'Rouvière', 'Sabatier', 'Sauvageot', 'Tavernier', 'Tisserand', 'Vaillancourt', 'Vernet', 'Villedieu'];
    private const STREETS = ['rue des Acacias', 'rue du Moulin', 'chemin des Vignes', 'place de la Halle', 'route de la Forêt', 'impasse du Puits', 'allée des Cerisiers', 'rue de la Fontaine', 'chemin du Lavoir', 'quai des Bateliers'];

    /** Ville => pays, code postal, latitude, longitude, fuseau. */
    private const CITIES = [
        'Annecy' => ['FR', '74000', '45.899000', '6.129000', 'Europe/Paris'],
        'Arles' => ['FR', '13200', '43.677000', '4.631000', 'Europe/Paris'],
        'Bayeux' => ['FR', '14400', '49.277000', '-0.703000', 'Europe/Paris'],
        'Biarritz' => ['FR', '64200', '43.483000', '-1.559000', 'Europe/Paris'],
        'Colmar' => ['FR', '68000', '48.079000', '7.358000', 'Europe/Paris'],
        'Dinan' => ['FR', '22100', '48.454000', '-2.047000', 'Europe/Paris'],
        'Honfleur' => ['FR', '14600', '49.419000', '0.233000', 'Europe/Paris'],
        'La Rochelle' => ['FR', '17000', '46.160000', '-1.151000', 'Europe/Paris'],
        'Lyon' => ['FR', '69001', '45.764000', '4.836000', 'Europe/Paris'],
        'Nantes' => ['FR', '44000', '47.218000', '-1.554000', 'Europe/Paris'],
        'Nîmes' => ['FR', '30000', '43.837000', '4.360000', 'Europe/Paris'],
        'Strasbourg' => ['FR', '67000', '48.573000', '7.752000', 'Europe/Paris'],
        'Toulouse' => ['FR', '31000', '43.605000', '1.444000', 'Europe/Paris'],
        'Tours' => ['FR', '37000', '47.394000', '0.685000', 'Europe/Paris'],
        'Vannes' => ['FR', '56000', '47.658000', '-2.761000', 'Europe/Paris'],
        'Porto' => ['PT', '4000', '41.150000', '-8.611000', 'Europe/Lisbon'],
        'Bologna' => ['IT', '40121', '44.494000', '11.343000', 'Europe/Rome'],
        'Sevilla' => ['ES', '41001', '37.389000', '-5.984000', 'Europe/Madrid'],
        'Bamberg' => ['DE', '96047', '49.891000', '10.887000', 'Europe/Berlin'],
    ];

    /** Type d'établissement => début du nom, description, photos principales, unités (titre français, titre anglais, chambres, prix minimal, prix maximal). */
    private const TYPES = [
        'hotel' => ['Hôtel', 'Hôtel indépendant tenu par une famille.', ['ocean', 'studio', 'salon'], [['Chambre double', 'Double room', 1, 75, 150], ['Chambre familiale', 'Family room', 1, 110, 190]]],
        'guest_house' => ['Maison', 'Chambres d’hôtes avec petit-déjeuner.', ['maison', 'salon-bleu', 'salon'], [['Chambre côté jardin', 'Room on the garden side', 1, 60, 115], ['Suite sous les toits', 'Attic suite', 1, 85, 140]]],
        'cottage' => ['Gîte', 'Gîte rural au calme.', ['maison-rouge', 'maison', 'foret'], [['Gîte pour quatre personnes', 'Cottage for four', 2, 75, 130], ['Grand gîte familial', 'Large family cottage', 3, 110, 190]]],
        'villa' => ['Villa', 'Villa avec jardin et piscine.', ['villa-piscine', 'resort'], [['Villa entière avec piscine', 'Entire villa with pool', 4, 220, 420], ['Villa de plain-pied', 'Single-storey villa', 3, 180, 320]]],
        'house' => ['Domaine', 'Maison louée en entier.', ['cabane', 'maison', 'foret'], [['Maison entière', 'Entire house', 3, 120, 240], ['Petite maison indépendante', 'Small detached house', 1, 70, 120]]],
        'residence' => ['Résidence', 'Petite résidence de vacances.', ['appart', 'loft', 'studio'], [['Appartement avec balcon', 'Flat with balcony', 2, 85, 150], ['Studio équipé', 'Equipped studio', 0, 50, 90]]],
    ];
    private const NAMES = ['du Vieux Tilleul', 'des Trois Sources', 'de la Pierre Blanche', 'du Clos Fleuri', 'des Hirondelles', 'du Grand Chêne', 'de la Rivière', 'des Oliviers', 'du Pont Neuf', 'de la Colline', 'des Coquelicots', 'du Verger', 'de la Tour Ronde', 'des Mésanges', 'du Val Doré', 'de la Glycine', 'des Remparts', 'du Petit Port', 'de la Clairière', 'des Marronniers'];
    private const NEIGHBORHOODS = ['Le quartier est calme. Les commerces sont à cinq minutes à pied.', 'Le centre ancien et le marché sont à dix minutes à pied.', 'Le lieu est entouré de champs, à trois kilomètres du centre.', 'Des restaurants et une boulangerie sont dans la même rue.'];
    private const DIRECTIONS = ['La gare est à quinze minutes à pied. Un parking public est à 200 mètres.', 'Une voiture est utile. Le stationnement est gratuit devant l’entrée.', 'Le bus depuis la gare s’arrête à deux minutes à pied.', 'Suivez le panneau en bois au dernier carrefour.'];
    private const RULES = ['Merci de fermer le portail après votre passage.', 'Le tri des déchets est obligatoire.', 'Prévenez-nous si vous arrivez après 20 h.', 'Laissez les chaussures dans l’entrée.'];
    private const REVIEWS = [
        [5, 'Accueil chaleureux et logement très propre.', 'Warm welcome and very clean place.'],
        [5, 'Tout est conforme aux photos. Nous reviendrons.', 'Everything matches the pictures. We will come back.'],
        [4, 'Très bon séjour. Le lit est confortable.', 'Very good stay. The bed is comfortable.'],
        [4, 'Bien situé et calme la nuit.', 'Well located and quiet at night.'],
        [3, 'Logement correct, mais la douche est petite.', 'Decent place, but the shower is small.'],
        [2, 'Le chauffage ne marchait pas le premier soir.', 'The heating did not work on the first evening.'],
    ];

    private Randomizer $random;

    /** Chaque série a sa propre graine : changer la taille de l'une ne change pas les autres. */
    public function __construct(int $seed)
    {
        $this->random = new Randomizer(new Xoshiro256StarStar($seed));
    }

    /** @return array<string, array<string, mixed>> même forme qu'EstablishmentFixtures::ESTABLISHMENTS, avec la fiche dans "details" */
    public function establishments(int $count): array
    {
        $establishments = [];
        while (\count($establishments) < $count) {
            $type = $this->pick(array_keys(self::TYPES));
            [$prefix, $description, $photos, $units] = self::TYPES[$type];
            $city = $this->pick(array_keys(self::CITIES));
            [$country, $postal, $latitude, $longitude, $timezone] = self::CITIES[$city];
            $name = $prefix.' '.$this->pick(self::NAMES);
            // Un nom ne sert qu'une fois : les adresses des pages en dépendent.
            $key = (new AsciiSlugger('fr'))->slug($name)->lower()->toString();
            if (isset($establishments[$key])) {
                continue;
            }
            $amenities = ['wifi', ...$this->some(['kitchen', 'parking', 'tv', 'air_conditioning', 'workspace'], 2)];
            if ('villa' === $type) {
                $amenities[] = 'pool';
            }
            $units = \array_slice($units, 0, $this->random->getInt(1, 2));
            $establishments[$key] = [
                'name' => $name, 'owner' => $this->person(), 'description' => $description,
                'status' => $this->weighted([[ListingStatus::Published, 85], [ListingStatus::PendingReview, 8], [ListingStatus::Draft, 7]]),
                'declaration' => $this->chance(40) ? DeclarationStatus::Declared : null,
                'country' => $country, 'city' => $city, 'postal' => $postal, 'street' => $this->street(),
                'position' => [$this->near($latitude), $this->near($longitude)], 'timezone' => $timezone,
                'amenities' => $amenities, 'mode' => $this->pick([BookingMode::Instant, BookingMode::Request]), 'minimum' => $this->random->getInt(1, 3),
                'units' => array_map(fn (array $unit): array => $this->unit($type, $unit, $photos), $units),
                'details' => [
                    'type' => $type, 'units' => \count($units) + $this->random->getInt(0, 4), 'stars' => 'hotel' === $type ? $this->random->getInt(1, 4) : null,
                    'year' => $this->random->getInt(1950, 2024), 'languages' => ['fr', ...$this->some(['en', 'de', 'es', 'it', 'nl', 'pt'], 2)],
                    'allowed' => $this->some(['children', 'pets', 'events'], $this->random->getInt(1, 3)),
                    'amenities' => ['heating', 'smoke_detector', ...$this->some(['breakfast', 'washer', 'garden', 'terrace', 'barbecue', 'crib', 'ev_charger', 'fire_extinguisher', 'first_aid_kit'], 4)],
                    'checkin_end' => $this->pick(['20:00', '21:00', '22:00']), 'quiet' => ['22:00', $this->pick(['07:00', '08:00'])],
                    'neighborhood' => $this->pick(self::NEIGHBORHOODS), 'directions' => $this->pick(self::DIRECTIONS), 'rules' => $this->pick(self::RULES),
                ],
            ];
        }

        return $establishments;
    }

    /**
     * @param list<string> $references annonces que les voyageurs peuvent mettre en favori
     *
     * @return list<array{string, string, UserStatus, string, string, string, string, string, list<string>}> même forme que UserFixtures::TRAVELERS
     */
    public function travelers(int $count, array $references): array
    {
        $travelers = [];
        for ($i = 0; $i < $count; ++$i) {
            [$firstName, $lastName] = $this->person();
            [$locale, $currency, $country, $postal] = $this->pick([['fr', 'EUR', 'FR', '75011'], ['fr', 'EUR', 'FR', '33000'], ['fr', 'EUR', 'FR', '59000'], ['de', 'EUR', 'DE', '10115'], ['it', 'EUR', 'IT', '00184'], ['es', 'EUR', 'ES', '28004'], ['en', 'GBP', 'IE', 'D08']]);
            $status = $this->weighted([[UserStatus::Active, 92], [UserStatus::Pending, 4], [UserStatus::Suspended, 4]]);
            $travelers[] = [$firstName, $lastName, $status, $locale, $currency, $country, $this->street(), $postal, $this->some($references, $this->random->getInt(0, 4))];
        }

        return $travelers;
    }

    /** @return array{BookingStatus, int, int} état, arrivée en jours à partir d'aujourd'hui, nuits */
    public function stay(int $minimum): array
    {
        $status = $this->weighted([[BookingStatus::Completed, 50], [BookingStatus::Confirmed, 20], [BookingStatus::AwaitingOwner, 10], [BookingStatus::CancelledByGuest, 8], [BookingStatus::CancelledByOwner, 4], [BookingStatus::Rejected, 4], [BookingStatus::Expired, 4]]);
        $offset = BookingStatus::Completed === $status ? -$this->random->getInt(15, 300) : $this->random->getInt(10, 150);

        return [$status, $offset, $this->random->getInt($minimum, $minimum + 5)];
    }

    /** @return array{int, string, string, ReviewStatus} */
    public function review(): array
    {
        return [...$this->pick(self::REVIEWS), $this->weighted([[ReviewStatus::Published, 90], [ReviewStatus::Pending, 10]])];
    }

    public function number(int $minimum, int $maximum): int
    {
        return $this->random->getInt($minimum, $maximum);
    }

    /**
     * @template T
     *
     * @param non-empty-list<T> $values
     *
     * @return T
     */
    public function pick(array $values): mixed
    {
        return $values[$this->random->getInt(0, \count($values) - 1)];
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    public function shuffle(array $values): array
    {
        return $this->random->shuffleArray($values);
    }

    /** @return array<int, mixed> même forme que les unités d'EstablishmentFixtures::ESTABLISHMENTS */
    private function unit(string $type, array $unit, array $photos): array
    {
        [$french, $english, $bedrooms, $minimum, $maximum] = $unit;
        $guests = max(2, $bedrooms * 2 + $this->random->getInt(0, 1));
        $surface = 18 + $bedrooms * $this->random->getInt(12, 30);

        return [
            $type, $french, $english,
            \sprintf('%s pour %d personnes, %d m².', $french, $guests, $surface), \sprintf('%s for %d people, %d m².', $english, $guests, $surface),
            $this->random->getInt($minimum, $maximum), $bedrooms, max(1, $guests - 1), max(1, intdiv($bedrooms, 2)), $guests, $surface,
            [$this->pick($photos), ...($bedrooms > 1 ? ['cuisine'] : []), 'lit', 'bain'],
        ];
    }

    /** @return array{string, string} */
    private function person(): array
    {
        return [$this->pick(self::FIRST_NAMES), $this->pick(self::LAST_NAMES)];
    }

    private function street(): string
    {
        return $this->random->getInt(1, 98).' '.$this->pick(self::STREETS);
    }

    /** Position à deux kilomètres environ de la ville. */
    private function near(string $coordinate): string
    {
        return \sprintf('%.6F', (float) $coordinate + $this->random->getInt(-15000, 15000) / 1_000_000);
    }

    /** @return list<mixed> */
    private function some(array $values, int $count): array
    {
        return \array_slice($this->random->shuffleArray($values), 0, $count);
    }

    private function chance(int $percent): bool
    {
        return $this->random->getInt(1, 100) <= $percent;
    }

    /** @param non-empty-list<array{mixed, int}> $choices valeur et poids, pour un total de 100 */
    private function weighted(array $choices): mixed
    {
        $roll = $this->random->getInt(1, 100);
        foreach ($choices as [$value, $weight]) {
            if (0 >= $roll -= $weight) {
                break;
            }
        }

        return $value;
    }
}

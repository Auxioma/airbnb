<?php

namespace App\Command;

use App\Entity\Account\Role;
use App\Entity\Catalog\Amenity;
use App\Entity\Catalog\AmenityTranslation;
use App\Entity\Catalog\FeeType;
use App\Entity\Catalog\FeeTypeTranslation;
use App\Entity\Catalog\ListingPurpose;
use App\Entity\Catalog\ListingPurposeTranslation;
use App\Entity\Catalog\PropertyType;
use App\Entity\Catalog\PropertyTypeTranslation;
use App\Entity\Reference\Country;
use App\Entity\Reference\CountryTranslation;
use App\Entity\Reference\Currency;
use App\Entity\Reference\CurrencyTranslation;
use App\Entity\Reference\Locale;
use App\Entity\Reference\ReferenceImport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Currencies;
use Symfony\Component\Intl\Intl;
use Symfony\Component\Intl\Languages;

/**
 * Les pays, devises et langues viennent des données ICU de symfony/intl.
 * La commande ajoute ce qui manque et ne modifie jamais une ligne existante :
 * un libellé corrigé à la main est conservé.
 */
#[AsCommand('app:reference:import', 'Charge les langues, devises, pays et listes du catalogue')]
final class ImportReferenceCommand
{
    /** Code => [français, anglais]. Les autres langues utilisent la langue par défaut. */
    private const CATALOG = [
        ListingPurpose::class => [ListingPurposeTranslation::class, 'listingPurpose', [
            'sale' => ['Vente', 'Sale'],
            'long_term_rent' => ['Location longue durée', 'Long-term rental'],
            'short_term_rent' => ['Location courte durée', 'Short-term rental'],
            'room' => ['Chambre', 'Room'],
            'commercial' => ['Local professionnel', 'Commercial property'],
            'land' => ['Terrain', 'Land'],
            'other' => ['Autre', 'Other'],
        ]],
        PropertyType::class => [PropertyTypeTranslation::class, 'propertyType', [
            'apartment' => ['Appartement', 'Apartment'],
            'house' => ['Maison', 'House'],
            'villa' => ['Villa', 'Villa'],
            'studio' => ['Studio', 'Studio'],
            'room' => ['Chambre', 'Room'],
            'guest_house' => ['Chambre d’hôtes', 'Guest house'],
            'cottage' => ['Gîte', 'Holiday cottage'],
            'land' => ['Terrain', 'Land'],
            'office' => ['Bureau', 'Office'],
            'shop' => ['Commerce', 'Shop'],
            'hotel' => ['Hôtel', 'Hotel'],
            'residence' => ['Résidence', 'Residence'],
        ]],
        Amenity::class => [AmenityTranslation::class, 'amenity', [
            'kitchen' => ['Cuisine équipée', 'Equipped kitchen'],
            'wifi' => ['Wi-Fi', 'Wi-Fi'],
            'parking' => ['Parking gratuit', 'Free parking'],
            'air_conditioning' => ['Climatisation', 'Air conditioning'],
            'tv' => ['Télévision', 'TV'],
            'workspace' => ['Espace de travail', 'Workspace'],
            'pool' => ['Piscine', 'Pool'],
            'breakfast' => ['Petit-déjeuner', 'Breakfast'],
            'restaurant' => ['Restaurant', 'Restaurant'],
            'washer' => ['Lave-linge', 'Washing machine'],
            'dryer' => ['Sèche-linge', 'Tumble dryer'],
            'heating' => ['Chauffage', 'Heating'],
            'garden' => ['Jardin', 'Garden'],
            'terrace' => ['Terrasse ou balcon', 'Terrace or balcony'],
            'barbecue' => ['Barbecue', 'Barbecue'],
            'hot_tub' => ['Jacuzzi', 'Hot tub'],
            'gym' => ['Salle de sport', 'Gym'],
            'elevator' => ['Ascenseur', 'Lift'],
            'wheelchair_access' => ['Accès en fauteuil roulant', 'Wheelchair access'],
            'crib' => ['Lit bébé', 'Cot'],
            'ev_charger' => ['Borne de recharge électrique', 'Electric vehicle charger'],
            'smoke_detector' => ['Détecteur de fumée', 'Smoke alarm'],
            'co_detector' => ['Détecteur de monoxyde de carbone', 'Carbon monoxide alarm'],
            'fire_extinguisher' => ['Extincteur', 'Fire extinguisher'],
            'first_aid_kit' => ['Trousse de secours', 'First aid kit'],
        ]],
        FeeType::class => [FeeTypeTranslation::class, 'feeType', [
            'cleaning' => ['Ménage', 'Cleaning'],
            'linen' => ['Linge', 'Linen'],
            'service' => ['Service', 'Service'],
            'pet' => ['Animal', 'Pet'],
            'extra_guest' => ['Personne supplémentaire', 'Extra guest'],
            'other' => ['Autre', 'Other'],
        ]],
    ];

    private const ROLES = [
        'user' => 'Utilisateur',
        'owner' => 'Propriétaire',
        'agency_manager' => 'Gestionnaire d’agence',
        'agent' => 'Agent',
        'moderator' => 'Modérateur',
        'admin' => 'Administrateur',
        'support' => 'Support',
    ];

    private int $added = 0;

    /** @param list<string> $locales */
    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.enabled_locales%')] private readonly array $locales,
        #[Autowire('%kernel.default_locale%')] private readonly string $defaultLocale,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $icu = 'ICU '.Intl::getIcuDataVersion();
        $rows = [];
        $this->em->wrapInTransaction(function () use ($icu, &$rows): void {
            foreach ([
                'locales' => [$this->importLocales(...), 'symfony/intl', $icu],
                'currencies' => [$this->importCurrencies(...), 'symfony/intl', $icu],
                'countries' => [$this->importCountries(...), 'symfony/intl', $icu],
                'catalog' => [$this->importCatalog(...), self::class, '1'],
            ] as $name => [$import, $source, $version]) {
                $this->added = 0;
                $import();

                $log = new ReferenceImport();
                $log->reference = $name;
                $log->source = $source;
                $log->sourceVersion = $version;
                $log->addedCount = $this->added;
                $log->updatedCount = $log->disabledCount = 0;
                $log->method = 'code, ajout des lignes manquantes';
                $log->importedAt = new \DateTimeImmutable();
                $this->em->persist($log);
                $this->em->flush();
                $rows[] = [$name, $version, $this->added];
            }
        });
        $io->table(['Référentiel', 'Version', 'Lignes ajoutées'], $rows);

        return 0;
    }

    private function importLocales(): void
    {
        $existing = $this->indexBy(Locale::class, 'code');
        $hasDefault = array_any($existing, static fn (Locale $l): bool => $l->isDefault);
        foreach ($this->locales as $code) {
            if (isset($existing[$code])) {
                continue;
            }
            $locale = new Locale();
            $locale->code = $code;
            $locale->languageCode = \Locale::getPrimaryLanguage($code);
            $locale->regionCode = \Locale::getRegion($code) ?: null;
            $locale->scriptCode = \Locale::getScript($code) ?: null;
            $locale->nativeName = mb_ucfirst(Languages::getName($locale->languageCode, $code));
            $locale->englishName = Languages::getName($locale->languageCode, 'en');
            $locale->isDefault = !$hasDefault && $code === $this->defaultLocale;
            $this->add($locale);
        }
    }

    private function importCurrencies(): void
    {
        // symfony/intl contient aussi les anciennes devises : seules celles en cours dans un pays sont gardées.
        $codes = array_unique(array_merge(...array_map(Currencies::forCountry(...), Countries::getCountryCodes())));
        sort($codes);
        $existing = $this->indexBy(Currency::class, 'code');
        $hasDefault = array_any($existing, static fn (Currency $c): bool => $c->isDefault);
        foreach ($codes as $code) {
            if (!$currency = $existing[$code] ?? null) {
                $currency = new Currency();
                $currency->code = $code;
                $currency->numericCode = \sprintf('%03d', Currencies::getNumericCode($code));
                $currency->name = Currencies::getName($code, 'en');
                $currency->symbol = Currencies::getSymbol($code, 'en');
                $currency->minorUnit = Currencies::getFractionDigits($code);
                $currency->isDefault = !$hasDefault && 'EUR' === $code;
                $this->add($currency);
            }
            foreach ($this->missingLocales($currency) as $locale) {
                $translation = new CurrencyTranslation();
                $translation->currency = $currency;
                $translation->locale = $locale;
                $translation->displayName = Currencies::getName($code, $locale);
                $translation->displaySymbol = Currencies::getSymbol($code, $locale);
                $this->add($translation);
            }
        }
    }

    private function importCountries(): void
    {
        $existing = $this->indexBy(Country::class, 'iso2');
        foreach (Countries::getCountryCodes() as $code) {
            if (!$country = $existing[$code] ?? null) {
                $country = new Country();
                $country->iso2 = $code;
                $country->iso3 = Countries::getAlpha3Code($code);
                $country->numericCode = Countries::getNumericCode($code);
                $country->isSupportedForListings = $country->isSupportedForBookings = true;
                $country->defaultCurrencyCode = Currencies::forCountry($code)[0] ?? null;
                // Un pays à plusieurs fuseaux n'a pas de fuseau par défaut.
                $timezones = \DateTimeZone::listIdentifiers(\DateTimeZone::PER_COUNTRY, $code);
                $country->defaultTimezone = 1 === \count($timezones) ? $timezones[0] : null;
                $this->add($country);
            }
            foreach ($this->missingLocales($country) as $locale) {
                $translation = new CountryTranslation();
                $translation->country = $country;
                $translation->locale = $locale;
                $translation->name = Countries::getName($code, $locale);
                $this->add($translation);
            }
        }
    }

    private function importCatalog(): void
    {
        foreach (self::CATALOG as $class => [$translationClass, $owner, $items]) {
            $existing = $this->indexBy($class, 'code');
            foreach ($items as $code => [$fr, $en]) {
                if (!$item = $existing[$code] ?? null) {
                    $item = new $class();
                    $item->code = $code;
                    $this->add($item);
                }
                foreach (array_intersect_key(['fr' => $fr, 'en' => $en], array_flip($this->missingLocales($item))) as $locale => $name) {
                    $translation = new $translationClass();
                    $translation->$owner = $item;
                    $translation->locale = $locale;
                    $translation->name = $name;
                    $this->add($translation);
                }
            }
        }

        foreach (array_diff_key(self::ROLES, $this->indexBy(Role::class, 'code')) as $code => $name) {
            $role = new Role();
            $role->code = $code;
            $role->name = $name;
            $this->add($role);
        }
    }

    /** @return list<string> */
    private function missingLocales(object $entity): array
    {
        return array_values(array_diff($this->locales, $entity->translations->getKeys()));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return array<string, T>
     */
    private function indexBy(string $class, string $field): array
    {
        $query = $this->em->createQueryBuilder()->select('e')->from($class, 'e', "e.$field");
        if ($this->em->getClassMetadata($class)->hasAssociation('translations')) {
            $query->addSelect('t')->leftJoin('e.translations', 't');
        }

        return $query->getQuery()->getResult();
    }

    private function add(object $entity): void
    {
        $this->em->persist($entity);
        ++$this->added;
    }
}

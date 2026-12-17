<?php

namespace App\DataFixtures;

use App\Entity\Reference\Address;
use App\Entity\Reference\AddressTranslation;
use App\Entity\Reference\City;
use App\Entity\Reference\CityTranslation;
use App\Entity\Reference\Country;
use App\Entity\Reference\Currency;
use App\Entity\Reference\District;
use App\Entity\Reference\DistrictTranslation;
use App\Entity\Reference\ExchangeRate;
use App\Entity\Reference\ExchangeRateSource;
use App\Entity\Reference\MoneyConversionSnapshot;
use App\Entity\Reference\Subdivision;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\String\Slugger\AsciiSlugger;

/** Régions, quartiers et noms traduits des villes des établissements. Les taux de change sont inventés. */
final class ReferenceFixtures extends Fixture implements DependentFixtureInterface
{
    private const SOURCE = 'demo';

    /** Ville => pays, code ISO 3166-2, région, nom français, nom anglais. */
    private const CITIES = [
        'Cancale' => ['FR', 'FR-BRE', 'Bretagne', 'Cancale', 'Cancale'],
        'Sarlat-la-Canéda' => ['FR', 'FR-NAQ', 'Nouvelle-Aquitaine', 'Sarlat-la-Canéda', 'Sarlat-la-Canéda'],
        'Aurillac' => ['FR', 'FR-ARA', 'Auvergne-Rhône-Alpes', 'Aurillac', 'Aurillac'],
        'Apt' => ['FR', 'FR-PAC', 'Provence-Alpes-Côte d’Azur', 'Apt', 'Apt'],
        'Briançon' => ['FR', 'FR-PAC', 'Provence-Alpes-Côte d’Azur', 'Briançon', 'Briançon'],
        'Sète' => ['FR', 'FR-OCC', 'Occitanie', 'Sète', 'Sète'],
        'Cassel' => ['FR', 'FR-HDF', 'Hauts-de-France', 'Cassel', 'Cassel'],
        'Kaysersberg Vignoble' => ['FR', 'FR-GES', 'Grand Est', 'Kaysersberg Vignoble', 'Kaysersberg Vignoble'],
        'Évora' => ['PT', 'PT-07', 'Évora', 'Évora', 'Évora'],
        'Matera' => ['IT', 'IT-77', 'Basilicata', 'Matera', 'Matera'],
        'Freiburg im Breisgau' => ['DE', 'DE-BW', 'Baden-Württemberg', 'Fribourg-en-Brisgau', 'Freiburg im Breisgau'],
        'Girona' => ['ES', 'ES-CT', 'Catalunya', 'Gérone', 'Girona'],
    ];

    private const DISTRICTS = ['Sarlat-la-Canéda' => ['Centre ancien', 'Old town'], 'Sète' => ['Quartier Haut', 'Upper quarter']];

    public function getDependencies(): array
    {
        return [EstablishmentFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        if ($manager->getRepository(Subdivision::class)->findOneBy(['code' => 'FR-BRE'])) {
            return;
        }
        $slugger = new AsciiSlugger('fr');
        $subdivisions = [];
        foreach (self::CITIES as $name => [$iso2, $code, $region, $french, $english]) {
            $country = $manager->getRepository(Country::class)->findOneBy(['iso2' => $iso2]);
            $city = $manager->getRepository(City::class)->findOneBy(['country' => $country, 'canonicalName' => $name]);
            if (!isset($subdivisions[$code])) {
                $subdivision = $subdivisions[$code] = new Subdivision();
                $subdivision->country = $country;
                $subdivision->code = $code;
                $subdivision->level = 1;
                $subdivision->name = $region;
                $manager->persist($subdivision);
            }
            $city->subdivision = $subdivisions[$code];
            foreach (['fr' => $french, 'en' => $english] as $locale => $label) {
                $translation = new CityTranslation();
                $translation->city = $city;
                $translation->locale = $locale;
                $translation->name = $label;
                $translation->slug = $slugger->slug($label)->lower()->toString();
                $manager->persist($translation);
            }

            $address = $manager->getRepository(Address::class)->findOneBy(['city' => $city]);
            $address->subdivision = $city->subdivision;
            $translation = new AddressTranslation();
            $translation->address = $address;
            $translation->locale = 'en';
            $translation->formattedAddress = \sprintf('%s, %s %s, %s', $address->addressLine1, $address->postalCode, $english, $country->translations['en']->name ?? $iso2);
            $manager->persist($translation);

            if ($names = self::DISTRICTS[$name] ?? null) {
                $district = new District();
                $district->city = $city;
                $district->canonicalName = $names[0];
                $district->slug = $slugger->slug($names[0])->lower()->toString();
                $address->district = $district;
                $manager->persist($district);
                foreach (['fr' => $names[0], 'en' => $names[1]] as $locale => $label) {
                    $translation = new DistrictTranslation();
                    $translation->district = $district;
                    $translation->locale = $locale;
                    $translation->name = $label;
                    $translation->slug = $slugger->slug($label)->lower()->toString();
                    $manager->persist($translation);
                }
            }
        }
        $this->loadExchangeRates($manager);
        $manager->flush();
    }

    private function loadExchangeRates(ObjectManager $manager): void
    {
        $source = $manager->getRepository(ExchangeRateSource::class)->findOneBy(['code' => self::SOURCE]);
        if (!$source) {
            $source = new ExchangeRateSource();
            $source->code = self::SOURCE;
            $source->name = 'Taux de démonstration';
            // Une source inactive ne doit pas servir à convertir un vrai prix.
            $source->isActive = false;
            $manager->persist($source);
        }
        $now = new \DateTimeImmutable();
        $euro = $manager->getRepository(Currency::class)->findOneBy(['code' => 'EUR']);
        foreach (['USD' => '1.100000000000', 'GBP' => '0.850000000000', 'CHF' => '0.950000000000'] as $code => $value) {
            $currency = $manager->getRepository(Currency::class)->findOneBy(['code' => $code]);
            $rate = new ExchangeRate();
            $rate->baseCurrency = $euro;
            $rate->quoteCurrency = $currency;
            $rate->rate = $value;
            $rate->source = $source;
            $rate->rateDate = $now->modify('yesterday');
            $rate->fetchedAt = $now;
            $manager->persist($rate);

            $snapshot = new MoneyConversionSnapshot();
            $snapshot->sourceCurrency = $euro;
            $snapshot->targetCurrency = $currency;
            $snapshot->sourceAmountMinor = 10000;
            $snapshot->exchangeRate = $value;
            $snapshot->targetAmountMinor = (int) round(10000 * (float) $value);
            $snapshot->rateSource = $source;
            $snapshot->rateAt = $rate->rateDate;
            $manager->persist($snapshot);
        }
    }
}

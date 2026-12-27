<?php

namespace App\Service;

use App\Entity\Reference\Currency;
use App\Payment\StripeClient;
use Doctrine\ORM\EntityManagerInterface;

/** Devise des prix saisis par un hôte : celle du pays du logement. */
final class ListingCurrencies
{
    private const FALLBACK = 'EUR';
    /** Limites en euros, converties et arrondies dans les autres devises. */
    private const LIMITS = ['min' => 10, 'max' => 10000, 'cleaning' => 2000];
    /** Limites d'une devise dont le taux manque. */
    private const OPEN_LIMITS = ['min' => 1, 'max' => 1_000_000_000, 'cleaning' => 1_000_000_000];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ExchangeRates $rates,
    ) {
    }

    /**
     * @param list<string> $countries
     *
     * @return array<string, string> code de la devise par pays, l'euro si Stripe n'accepte pas la devise du pays
     */
    public function findByCountries(array $countries): array
    {
        $known = array_flip($this->em->createQuery('SELECT c.code FROM '.Currency::class.' c WHERE c.isActive = true')->getSingleColumnResult());
        $currencies = [];
        foreach ($countries as $country) {
            $code = DisplayCurrency::findByCountry($country);
            $currencies[$country] = null !== $code && isset($known[$code]) && StripeClient::supports($code) ? $code : self::FALLBACK;
        }

        return $currencies;
    }

    /** @return array{min: int, max: int, cleaning: int} en unités entières de la devise */
    public function getLimits(string $code): array
    {
        if (self::FALLBACK === $code) {
            return self::LIMITS;
        }
        $limits = [];
        foreach (self::LIMITS as $name => $euros) {
            if (null === $amount = $this->rates->convert($euros, self::FALLBACK, $code)) {
                return self::OPEN_LIMITS;
            }
            $limits[$name] = max(1, (int) round($amount, -(int) floor(log10($amount))));
        }

        return $limits;
    }
}

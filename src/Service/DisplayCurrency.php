<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Currencies;

/** Pays du visiteur et devise des prix affichés. L'hôte est payé dans la devise de l'annonce, et Stripe peut faire payer le voyageur dans sa devise. */
final class DisplayCurrency
{
    /** Région choisie, comme "be-fr" : elle sert aux adresses sans région. */
    private const REGION_KEY = 'region';
    /** Devises choisies par pays, à la place de celle du pays. */
    private const CURRENCIES_KEY = 'currencies';

    public function __construct(
        private readonly RequestStack $requests,
        private readonly ExchangeRates $rates,
    ) {
    }

    /** La devise du pays, sauf si le visiteur en a choisi une autre pour ce pays. */
    public function getCode(): string
    {
        $country = $this->getCountry();
        $code = $country ? $this->getChoice(self::CURRENCIES_KEY)[$country] ?? self::findByCountry($country) : null;

        return $code && $this->isAvailable($code) ? $code : 'EUR';
    }

    /** Le pays de l'adresse. Une page d'erreur n'en a pas : le navigateur le donne avec la langue ("zh_CN" donne CN, "zh" rien). */
    public function getCountry(): ?string
    {
        $request = $this->requests->getMainRequest();
        if ($country = $request?->attributes->get('_country')) {
            return strtoupper($country);
        }
        foreach ($request?->getLanguages() ?? [] as $language) {
            $country = \Locale::getRegion($language);
            if ($country && Countries::exists($country)) {
                return $country;
            }
        }

        return null;
    }

    public function getChosenRegion(): ?string
    {
        return $this->getChoice(self::REGION_KEY);
    }

    /** Choisir un pays remet sa devise. */
    public function chooseRegion(string $country, string $locale): void
    {
        $session = $this->requests->getSession();
        $session->set(self::REGION_KEY, Regions::toPath($country, $locale));
        $session->set(self::CURRENCIES_KEY, array_diff_key($session->get(self::CURRENCIES_KEY, []), [$country => true]));
    }

    public function chooseCurrency(string $code): void
    {
        if ($this->isAvailable($code) && $country = $this->getCountry()) {
            $session = $this->requests->getSession();
            $session->set(self::CURRENCIES_KEY, [$country => $code] + $session->get(self::CURRENCIES_KEY, []));
        }
    }

    public function isAvailable(string $code): bool
    {
        return isset($this->rates->getRates()[$code]);
    }

    public static function findByCountry(string $country): ?string
    {
        // Les données de symfony/intl s'arrêtent en 1984 pour le Mali, qui utilise depuis le franc CFA.
        return Currencies::forCountry($country)[0] ?? ('ML' === $country ? 'XOF' : null);
    }

    private function getChoice(string $key): string|array|null
    {
        $request = $this->requests->getMainRequest();

        // Lire la session d'un visiteur qui n'en a pas en créerait une.
        return $request?->hasPreviousSession() ? $request->getSession()->get($key) : null;
    }
}

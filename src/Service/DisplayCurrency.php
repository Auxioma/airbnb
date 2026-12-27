<?php

namespace App\Service;

use App\Entity\Account\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Currencies;

/** Pays du visiteur et devise des prix affichés. Le paiement reste dans la devise de l'annonce. */
final class DisplayCurrency
{
    public const COUNTRY_KEY = 'country';
    public const CURRENCY_KEY = 'currency';

    public function __construct(
        private readonly RequestStack $requests,
        private readonly Security $security,
        private readonly ExchangeRates $rates,
    ) {
    }

    /** Le choix du visiteur passe avant son compte, puis avant le pays réglé dans son navigateur. */
    public function getCode(): string
    {
        $user = $this->security->getUser();
        $country = $this->getCountry();
        $code = $this->getChoice(self::CURRENCY_KEY)
            ?? ($user instanceof User ? $user->preferredCurrency?->code : null)
            ?? ($country ? self::findByCountry($country) : null);

        return $code && $this->isAvailable($code) ? $code : 'EUR';
    }

    /** Le navigateur donne le pays avec la langue : "zh_CN" donne CN, "zh" ne donne rien. L'adresse IP n'est pas utilisée. */
    public function getCountry(): ?string
    {
        if ($country = $this->getChoice(self::COUNTRY_KEY)) {
            return $country;
        }
        foreach ($this->requests->getMainRequest()?->getLanguages() ?? [] as $language) {
            $country = \Locale::getRegion($language);
            if ($country && Countries::exists($country)) {
                return $country;
            }
        }

        return null;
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

    private function getChoice(string $key): ?string
    {
        $request = $this->requests->getMainRequest();

        // Lire la session d'un visiteur qui n'en a pas en créerait une.
        return $request?->hasPreviousSession() ? $request->getSession()->get($key) : null;
    }
}

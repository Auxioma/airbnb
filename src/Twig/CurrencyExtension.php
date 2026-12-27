<?php

namespace App\Twig;

use App\Service\DisplayCurrency;
use App\Service\ExchangeRates;
use App\Service\Regions;
use Symfony\Component\Intl\Currencies;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/** Prix convertis dans la devise du visiteur, à titre indicatif. */
final class CurrencyExtension
{
    public function __construct(
        private readonly DisplayCurrency $display,
        private readonly ExchangeRates $rates,
        private readonly LocaleExtension $format,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return array<string, list<array{country: string, locale: string, name: string, language: string}>> choix par continent */
    #[AsTwigFunction('regions')]
    public function getRegions(): array
    {
        $locale = $this->translator->getLocale();
        $collator = new \Collator($locale);
        $languages = $this->format->getLanguages();
        $regions = [];
        foreach (Regions::COUNTRIES as $continent => $countries) {
            $names = [];
            foreach (array_keys($countries) as $country) {
                $names[$country] = $this->format->getCountryName($country);
            }
            $collator->asort($names);
            $choices = [];
            foreach ($names as $country => $name) {
                foreach ($countries[$country] as $code) {
                    $choices[] = ['country' => $country, 'locale' => $code, 'name' => $name, 'language' => $languages[$code]];
                }
            }
            $regions[\Locale::getDisplayRegion('und-'.$continent, $locale)] = $choices;
        }

        return $regions;
    }

    #[AsTwigFunction('display_country')]
    public function getDisplayCountry(): ?string
    {
        return $this->display->getCountry();
    }

    #[AsTwigFunction('display_currency')]
    public function getDisplayCurrency(): string
    {
        return $this->display->getCode();
    }

    /** @return array<string, string> Code => nom dans la langue de la page */
    #[AsTwigFunction('currencies')]
    public function getCurrencies(): array
    {
        $locale = $this->translator->getLocale();
        $names = [];
        foreach (array_keys($this->rates->getRates()) as $code) {
            $names[$code] = mb_ucfirst(Currencies::getName($code, $locale));
        }
        (new \Collator($locale))->asort($names);

        return $names;
    }

    /** @return string|null null si le prix est déjà dans la devise du visiteur */
    #[AsTwigFilter('converted')]
    public function convert(float|int $amount, string $currency = 'EUR'): ?string
    {
        $target = $this->display->getCode();
        $converted = $target === $currency ? null : $this->rates->convert($amount, $currency, $target);

        return null === $converted ? null : '≈ '.$this->format->formatMoney(round($converted, $converted < 10 ? 2 : 0), $target);
    }

    #[AsTwigFilter('display_money')]
    public function formatDisplayMoney(float|int $amount, string $currency = 'EUR'): string
    {
        return $this->convert($amount, $currency) ?? $this->format->formatMoney($amount, $currency);
    }
}

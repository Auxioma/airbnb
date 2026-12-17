<?php

namespace App\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/** Dates, montants, pays et langues affichés dans la langue de la page. */
final class LocaleExtension
{
    /** Un exemple au moins pour chaque forme de pluriel des langues activées. */
    private const PLURAL_SAMPLES = [0, 1, 2, 3, 5, 7, 11, 20, 100];

    /** @param list<string> $locales */
    public function __construct(
        private readonly TranslatorInterface $translator,
        #[Autowire('%kernel.enabled_locales%')]
        private readonly array $locales,
    ) {
    }

    /** @return array<string, string> Code => nom de la langue dans cette langue */
    #[AsTwigFunction('languages')]
    public function getLanguages(): array
    {
        $languages = [];
        foreach ($this->locales as $locale) {
            $languages[$locale] = mb_ucfirst(\Locale::getDisplayLanguage($locale, $locale));
        }

        return $languages;
    }

    /**
     * Le JavaScript prend l'exemple de même pluriel que son nombre (Intl.PluralRules).
     *
     * @return list<array{int, string}>
     */
    #[AsTwigFunction('plural_samples')]
    public function getPluralSamples(string $message): array
    {
        return array_map(fn (int $count): array => [$count, $this->translator->trans($message, ['count' => $count])], self::PLURAL_SAMPLES);
    }

    /**
     * Noms affichés par le calendrier. Les navigateurs n'ont pas de données pour l'irlandais et le maltais.
     *
     * @return array{monthNames: list<string>, dayNames: list<string>, dayNamesMin: list<string>} à partir de janvier et de dimanche
     */
    #[AsTwigFunction('calendar_names')]
    public function getCalendarNames(): array
    {
        $names = fn (int $count, string $pattern, string $interval): array => array_map(
            fn (int $i): string => \IntlDateFormatter::formatObject(new \DateTimeImmutable("2023-01-01 +$i $interval"), $pattern, $this->getFormatLocale()),
            range(0, $count - 1),
        );

        return [
            'monthNames' => $names(12, 'LLLL', 'months'),
            'dayNames' => $names(7, 'cccc', 'days'),
            'dayNamesMin' => $names(7, 'ccc', 'days'),
        ];
    }

    /** @param string $skeleton Champs voulus (yMMMMd, MMMd...) : la langue décide de leur ordre */
    #[AsTwigFilter('local_date')]
    public function formatDate(\DateTimeInterface $date, string $skeleton): string
    {
        $locale = $this->getFormatLocale();
        $pattern = (new \IntlDatePatternGenerator($locale))->getBestPattern($skeleton);

        return (new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $date->getTimezone(), null, $pattern))->format($date);
    }

    #[AsTwigFilter('local_number')]
    public function formatNumber(float|int $number, int $decimals = 0): string
    {
        $formatter = new \NumberFormatter($this->getFormatLocale(), \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $decimals);

        return $formatter->format($number);
    }

    #[AsTwigFilter('money')]
    public function formatMoney(float|int $amount, string $currency = 'EUR'): string
    {
        $formatter = new \NumberFormatter($this->getFormatLocale(), \NumberFormatter::CURRENCY);
        $formatter->setTextAttribute(\NumberFormatter::CURRENCY_CODE, $currency);
        $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $amount == round($amount) ? 0 : 2);

        return $formatter->format($amount);
    }

    /** Un pays saisi par un hôte est un texte libre, il est rendu tel quel. */
    #[AsTwigFilter('country_name')]
    public function getCountryName(string $country): string
    {
        return preg_match('/^[A-Z]{2}$/', $country) ? \Locale::getDisplayRegion('-'.$country, $this->translator->getLocale()) : $country;
    }

    private function getFormatLocale(): string
    {
        $locale = $this->translator->getLocale();

        // "en" seul donne les formats américains.
        return 'en' === $locale ? 'en_GB' : $locale;
    }
}

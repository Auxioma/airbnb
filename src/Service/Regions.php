<?php

namespace App\Service;

/** Pays proposés au visiteur, avec les langues du site qu'on y parle. L'anglais remplace une langue absente du site. */
final class Regions
{
    /** Continent (code ONU M49, traduit par ICU) => pays => langues */
    public const COUNTRIES = [
        '150' => [
            'AL' => ['en'], 'AD' => ['es', 'fr'], 'AT' => ['de'], 'BA' => ['hr'], 'BE' => ['fr', 'nl', 'de'], 'BG' => ['bg'], 'CH' => ['de', 'fr', 'it'],
            'CY' => ['el', 'en'], 'CZ' => ['cs'], 'DE' => ['de'], 'DK' => ['da'], 'EE' => ['et'], 'ES' => ['es'], 'FI' => ['fi', 'sv'], 'FR' => ['fr'],
            'GB' => ['en'], 'GR' => ['el'], 'HR' => ['hr'], 'HU' => ['hu'], 'IE' => ['en', 'ga'], 'IS' => ['en'], 'IT' => ['it'], 'LI' => ['de'],
            'LT' => ['lt'], 'LU' => ['fr', 'de'], 'LV' => ['lv'], 'MC' => ['fr'], 'MD' => ['ro'], 'ME' => ['en'], 'MK' => ['en'], 'MT' => ['mt', 'en'],
            'NL' => ['nl'], 'NO' => ['en'], 'PL' => ['pl'], 'PT' => ['pt'], 'RO' => ['ro'], 'RS' => ['en'], 'SE' => ['sv'], 'SI' => ['sl'], 'SK' => ['sk'],
            'SM' => ['it'], 'UA' => ['en'],
        ],
        '003' => [
            'BS' => ['en'], 'CA' => ['en', 'fr'], 'CR' => ['es'], 'CU' => ['es'], 'DO' => ['es'], 'GP' => ['fr'], 'GT' => ['es'], 'HN' => ['es'], 'HT' => ['fr'],
            'JM' => ['en'], 'MQ' => ['fr'], 'MX' => ['es'], 'NI' => ['es'], 'PA' => ['es'], 'PR' => ['es', 'en'], 'SV' => ['es'], 'US' => ['en', 'es'],
        ],
        '005' => [
            'AR' => ['es'], 'BO' => ['es'], 'BR' => ['pt'], 'CL' => ['es'], 'CO' => ['es'], 'EC' => ['es'], 'GF' => ['fr'], 'PE' => ['es'], 'PY' => ['es'],
            'UY' => ['es'], 'VE' => ['es'],
        ],
        '142' => [
            'AE' => ['en'], 'AM' => ['en'], 'AZ' => ['en'], 'BH' => ['en'], 'CN' => ['zh'], 'GE' => ['en'], 'HK' => ['zh', 'en'], 'ID' => ['en'], 'IL' => ['en'],
            'IN' => ['en'], 'JO' => ['en'], 'JP' => ['en'], 'KH' => ['en'], 'KR' => ['en'], 'KW' => ['en'], 'KZ' => ['en'], 'LB' => ['fr', 'en'], 'LK' => ['en'],
            'MO' => ['zh', 'pt'], 'MV' => ['en'], 'MY' => ['en', 'zh'], 'NP' => ['en'], 'OM' => ['en'], 'PH' => ['en'], 'PK' => ['en'], 'QA' => ['en'],
            'SA' => ['en'], 'SG' => ['en', 'zh'], 'TH' => ['en'], 'TR' => ['en'], 'TW' => ['zh', 'en'], 'UZ' => ['en'], 'VN' => ['en'],
        ],
        '002' => [
            'AO' => ['pt'], 'BJ' => ['fr'], 'BF' => ['fr'], 'CD' => ['fr'], 'CG' => ['fr'], 'CI' => ['fr'], 'CM' => ['fr', 'en'], 'CV' => ['pt'], 'DZ' => ['fr'],
            'EG' => ['en'], 'ET' => ['en'], 'GA' => ['fr'], 'GH' => ['en'], 'GN' => ['fr'], 'KE' => ['en'], 'MA' => ['fr'], 'MG' => ['fr'], 'ML' => ['fr'],
            'MU' => ['en', 'fr'], 'MZ' => ['pt'], 'NA' => ['en'], 'NE' => ['fr'], 'NG' => ['en'], 'RE' => ['fr'], 'RW' => ['fr', 'en'], 'SC' => ['en', 'fr'],
            'SN' => ['fr'], 'TG' => ['fr'], 'TN' => ['fr'], 'TZ' => ['en'], 'UG' => ['en'], 'ZA' => ['en'], 'ZM' => ['en'], 'ZW' => ['en'],
        ],
        '009' => [
            'AU' => ['en'], 'FJ' => ['en'], 'NC' => ['fr'], 'NZ' => ['en'], 'PF' => ['fr'],
        ],
    ];

    /** Pays d'une langue quand le navigateur n'en donne pas, si son code n'est pas celui de la langue. */
    private const HOME_COUNTRIES = ['cs' => 'CZ', 'da' => 'DK', 'el' => 'GR', 'en' => 'GB', 'et' => 'EE', 'ga' => 'IE', 'sl' => 'SI', 'sv' => 'SE', 'zh' => 'CN'];

    /** @return list<string> */
    public static function getLocales(): array
    {
        return array_values(array_unique(array_merge(...array_map(static fn (array $countries): array => array_merge(...array_values($countries)), array_values(self::COUNTRIES)))));
    }

    public static function getHomeCountry(string $locale): string
    {
        return self::HOME_COUNTRIES[$locale] ?? strtoupper($locale);
    }

    /** Début d'adresse d'un pays et d'une langue, comme "be-fr". */
    public static function toPath(string $country, string $locale): string
    {
        return strtolower($country).'-'.$locale;
    }

    /**
     * Région qui correspond le mieux au navigateur.
     *
     * @param list<string> $languages langues du navigateur par préférence, comme "fr_BE"
     * @param string|null  $locale    langue imposée
     */
    public static function find(array $languages, ?string $locale = null): string
    {
        $countries = array_filter(array_map(\Locale::getRegion(...), $languages));
        foreach ($locale ? [$locale] : $languages as $language) {
            $code = \Locale::getPrimaryLanguage($language);
            $country = \Locale::getRegion($language);
            foreach ($country ? [$country, ...$countries] : $countries as $candidate) {
                if (self::has($candidate, $code)) {
                    return self::toPath($candidate, $code);
                }
            }
            if (\in_array($code, self::getLocales(), true)) {
                return self::toPath(self::getHomeCountry($code), $code);
            }
            // La langue n'est pas sur le site : le pays garde sa devise, dans la première langue proposée.
            foreach ($country ? self::COUNTRIES : [] as $continent) {
                if (isset($continent[$country])) {
                    return self::toPath($country, $continent[$country][0]);
                }
            }
        }

        return self::toPath('FR', 'fr');
    }

    public static function has(string $country, string $locale): bool
    {
        return array_any(self::COUNTRIES, static fn (array $countries): bool => \in_array($locale, $countries[$country] ?? [], true));
    }
}

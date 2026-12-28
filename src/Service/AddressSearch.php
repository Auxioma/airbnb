<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Adresses proposées par Google. Une erreur donne un résultat vide : l'hôte peut toujours écrire son adresse.
 *
 * @see https://developers.google.com/maps/documentation/places/web-service/place-autocomplete
 * @see https://developers.google.com/maps/documentation/geocoding/reference/rest/v4/geocode.location/geocodeLocation
 */
final class AddressSearch
{
    private const PLACES = 'https://places.googleapis.com/v1/places';
    private const GEOCODE = 'https://geocode.googleapis.com/v4/geocode/location/';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(GOOGLE_MAPS_API_KEY)%')]
        #[\SensitiveParameter]
        private readonly string $apiKey,
    ) {
    }

    public function isEnabled(): bool
    {
        return '' !== $this->apiKey;
    }

    /**
     * @param string $session identifiant commun à une recherche et au choix qui suit, que Google facture ensemble
     *
     * @return list<array{id: string, name: string, details: string}>
     */
    public function search(string $text, string $country, string $locale, string $session): array
    {
        $body = ['input' => $text, 'languageCode' => $locale, 'sessionToken' => $session];
        $mask = 'suggestions.placePrediction.placeId,suggestions.placePrediction.structuredFormat';
        $found = $country ? $this->request('POST', self::PLACES.':autocomplete', $mask, ['json' => $body + ['includedRegionCodes' => [strtolower($country)]]]) : [];
        // L'hôte n'a peut-être pas encore choisi le bon pays.
        if (null !== $found && !($found['suggestions'] ?? [])) {
            $found = $this->request('POST', self::PLACES.':autocomplete', $mask, ['json' => $body]);
        }
        $addresses = [];
        foreach ($found['suggestions'] ?? [] as $suggestion) {
            if ($id = $suggestion['placePrediction']['placeId'] ?? null) {
                $format = $suggestion['placePrediction']['structuredFormat'] ?? [];
                $addresses[] = ['id' => $id, 'name' => $format['mainText']['text'] ?? '', 'details' => $format['secondaryText']['text'] ?? ''];
            }
        }

        return $addresses;
    }

    /** @return array{street: string, postal: string, city: string, country: string}|null */
    public function find(string $id, string $locale, string $session): ?array
    {
        return self::toAddress($this->request('GET', self::PLACES.'/'.rawurlencode($id), 'postalAddress', ['query' => ['languageCode' => $locale, 'sessionToken' => $session]]) ?? []);
    }

    /** @return array{street: string, postal: string, city: string, country: string}|null adresse la plus proche */
    public function locate(float $latitude, float $longitude, string $locale): ?array
    {
        $found = $this->request('GET', self::GEOCODE.\sprintf('%.6F,%.6F', $latitude, $longitude), 'results.postalAddress', ['query' => ['languageCode' => $locale]]);
        $addresses = array_values(array_filter(array_map(self::toAddress(...), $found['results'] ?? [])));

        return array_find($addresses, static fn (array $a): bool => '' !== $a['street'] && '' !== $a['city']) ?? $addresses[0] ?? null;
    }

    private static function toAddress(array $result): ?array
    {
        $address = $result['postalAddress'] ?? [];
        if (!isset($address['regionCode'])) {
            return null;
        }

        return [
            'street' => $address['addressLines'][0] ?? '',
            'postal' => $address['postalCode'] ?? '',
            // Une ville-État comme Singapour n'a pas de localité.
            'city' => $address['locality'] ?? $address['administrativeArea'] ?? '',
            'country' => $address['regionCode'],
        ];
    }

    private function request(string $method, string $url, string $mask, array $options): ?array
    {
        if (!$this->isEnabled()) {
            return null;
        }
        try {
            return $this->httpClient->request($method, $url, $options + ['headers' => ['X-Goog-Api-Key' => $this->apiKey, 'X-Goog-FieldMask' => $mask], 'timeout' => 4, 'max_duration' => 6])->toArray();
        } catch (ExceptionInterface $e) {
            // Le message contient l'adresse appelée, donc la position de l'hôte : seul le code est gardé.
            $this->logger->warning('Google ne répond pas à une recherche d’adresse.', ['code' => $e->getCode(), 'type' => $e::class]);

            return null;
        }
    }
}

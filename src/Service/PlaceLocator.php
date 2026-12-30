<?php

namespace App\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Donne une position aux adresses qui n'en ont pas, avec Nominatim (OpenStreetMap).
 * Seuls le code postal, la ville et le pays sont envoyés : la carte publique n'a pas besoin de plus.
 * Google Places n'est pas utilisé ici : ses conditions limitent l'usage de ses positions sur une autre carte.
 *
 * @see https://operations.osmfoundation.org/policies/nominatim/
 */
final class PlaceLocator
{
    /** Une requête par seconde au maximum, demandé par Nominatim. */
    private const INTERVAL = 1.1;

    public function __construct(
        private readonly Connection $db,
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(GEOCODER_URL)%')]
        private readonly string $url,
        #[Autowire('%env(GEOCODER_USER_AGENT)%')]
        private readonly string $userAgent,
    ) {
    }

    public function isEnabled(): bool
    {
        return '' !== $this->userAgent;
    }

    /**
     * @return array{int, int} adresses trouvées, et adresses sans résultat
     *
     * @throws ExceptionInterface si le service ne répond pas. Les adresses déjà trouvées sont enregistrées.
     */
    public function locateListings(int $limit): array
    {
        $addresses = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT DISTINCT a.id, a.postal_code, city.canonical_name AS city, country.iso2 AS country
            FROM addresses a
            JOIN cities city ON city.id = a.city_id
            JOIN countries country ON country.id = a.country_id
            JOIN properties p ON p.address_id = a.id
            JOIN listings l ON l.property_id = p.id
            WHERE (a.latitude IS NULL OR a.longitude IS NULL) AND l.status = 'published' AND l.deleted_at IS NULL
            ORDER BY a.id
            SQL);
        $found = $missing = 0;
        foreach ($addresses as $address) {
            if ($found >= $limit) {
                break;
            }
            if ($position = $this->locate($address['postal_code'] ?? '', $address['city'], $address['country'])) {
                // La condition sur la ville protège une adresse modifiée pendant la requête.
                $found += $this->db->executeStatement('UPDATE addresses SET latitude = ?, longitude = ? WHERE id = ? AND city_id = (SELECT c.id FROM cities c WHERE c.id = addresses.city_id AND c.canonical_name = ?)', [...$position, $address['id'], $address['city']]);
            } else {
                ++$missing;
            }
        }

        return [$found, $missing];
    }

    /** @return array{string, string}|null latitude et longitude */
    private function locate(string $postal, string $city, string $country): ?array
    {
        // Une recherche sans résultat est gardée aussi : la commande ne la répète pas à chaque passage.
        return $this->cache->get('place_'.hash('xxh128', $postal."\0".$city."\0".$country), function (ItemInterface $item) use ($postal, $city, $country): ?array {
            $item->expiresAfter(30 * 86400);
            $place = ['city' => $city, 'countrycodes' => strtolower($country)];

            return ('' !== $postal ? $this->request($place + ['postalcode' => $postal]) : null) ?? $this->request($place);
        });
    }

    /**
     * @param array<string, string> $query
     *
     * @return array{string, string}|null
     */
    private function request(array $query): ?array
    {
        $this->clock->sleep(self::INTERVAL);
        try {
            $places = $this->httpClient->request('GET', $this->url, ['query' => $query + ['format' => 'jsonv2', 'limit' => '1'], 'headers' => ['User-Agent' => $this->userAgent], 'timeout' => 10])->toArray();
        } catch (ExceptionInterface $e) {
            $this->logger->warning('Le service de géocodage ne répond pas.', ['code' => $e->getCode(), 'type' => $e::class]);

            throw $e;
        }
        $place = $places[0] ?? null;

        return is_numeric($place['lat'] ?? null) && is_numeric($place['lon'] ?? null) ? [\sprintf('%.6F', $place['lat']), \sprintf('%.6F', $place['lon'])] : null;
    }
}

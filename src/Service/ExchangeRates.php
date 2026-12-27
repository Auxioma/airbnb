<?php

namespace App\Service;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Taux publiés par les banques centrales. L'API est gratuite et sans clé.
 *
 * @see https://frankfurter.dev/
 */
final class ExchangeRates implements ResetInterface
{
    private const SOURCE = 'frankfurter';
    private const URL = 'https://api.frankfurter.dev/v2/rates';
    /** Un taux plus ancien ne sert plus à convertir un prix. */
    private const MAX_AGE = '-7 days';

    /** @var array<string, float>|null */
    private ?array $rates = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return int nombre de taux ajoutés */
    public function import(): int
    {
        $rows = $this->httpClient->request('GET', self::URL, ['query' => ['base' => 'EUR'], 'timeout' => 15])->toArray();
        $currencies = $this->db->fetchAllKeyValue('SELECT code, id FROM currencies WHERE is_active');
        if (!isset($currencies['EUR'])) {
            throw new \RuntimeException('Aucune devise en base. Lancez d’abord app:reference:import.');
        }
        $now = $this->clock->now()->format(\DATE_ATOM);
        $added = $this->db->transactional(function (Connection $db) use ($rows, $currencies, $now): int {
            $db->executeStatement(
                'INSERT INTO exchange_rate_sources (id, code, name, source_url, is_active) VALUES (?, ?, ?, ?, TRUE) ON CONFLICT (code) DO NOTHING',
                [(string) Uuid::v7(), self::SOURCE, 'Frankfurter (banques centrales)', 'https://frankfurter.dev/'],
            );
            $source = $db->fetchOne('SELECT id FROM exchange_rate_sources WHERE code = ?', [self::SOURCE]);
            $added = 0;
            foreach ($rows as $row) {
                $code = $row['quote'] ?? null;
                $rate = $row['rate'] ?? null;
                // L'API donne aussi des cryptomonnaies et des métaux, absents de la table des devises.
                if ('EUR' === $code || !isset($currencies[$code]) || !is_numeric($rate) || $rate <= 0) {
                    continue;
                }
                $added += $db->executeStatement(
                    'INSERT INTO exchange_rates (id, base_currency_id, quote_currency_id, rate, source_id, rate_date, fetched_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT DO NOTHING',
                    [(string) Uuid::v7(), $currencies['EUR'], $currencies[$code], number_format((float) $rate, 12, '.', ''), $source, $row['date'], $now, $now],
                );
            }

            return $added;
        });
        $this->rates = null;

        return $added;
    }

    /** @return array<string, float> valeur d'un euro dans chaque devise, par code */
    public function getRates(): array
    {
        return $this->rates ??= ['EUR' => 1.0] + array_map(floatval(...), $this->db->fetchAllKeyValue(
            <<<'SQL'
                SELECT DISTINCT ON (q.code) q.code, r.rate
                FROM exchange_rates r
                JOIN exchange_rate_sources s ON s.id = r.source_id AND s.is_active
                JOIN currencies b ON b.id = r.base_currency_id AND b.code = 'EUR'
                JOIN currencies q ON q.id = r.quote_currency_id AND q.is_active
                WHERE r.rate_date >= ?
                ORDER BY q.code, r.rate_date DESC, r.fetched_at DESC
                SQL,
            [$this->clock->now()->modify(self::MAX_AGE)->format('Y-m-d')],
        ));
    }

    /** @return float|null null si le taux d'une des deux devises manque */
    public function convert(float $amount, string $from, string $to): ?float
    {
        $rates = $this->getRates();

        return isset($rates[$from], $rates[$to]) ? $amount / $rates[$from] * $rates[$to] : null;
    }

    public function reset(): void
    {
        $this->rates = null;
    }
}

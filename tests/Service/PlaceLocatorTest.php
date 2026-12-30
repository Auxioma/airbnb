<?php

namespace App\Tests\Service;

use App\Service\PlaceLocator;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

final class PlaceLocatorTest extends TestCase
{
    /** @var list<array<string, string>> */
    private array $queries = [];
    /** @var list<list<string>> */
    private array $updates = [];

    public function testAddressesOfTheSamePlaceNeedOneRequest(): void
    {
        $clock = new MockClock();
        $start = (float) $clock->now()->format('U.u');
        $locator = $this->create([new JsonMockResponse([['lat' => '48.6771721', 'lon' => '-1.8506953']])], [['a', '35260', 'Cancale', 'FR'], ['b', '35260', 'Cancale', 'FR']], $clock);

        $this->assertSame([2, 0], $locator->locateListings(10));
        $this->assertSame([['city' => 'Cancale', 'countrycodes' => 'fr', 'postalcode' => '35260', 'format' => 'jsonv2', 'limit' => '1']], $this->queries);
        $this->assertSame([['48.677172', '-1.850695', 'a', 'Cancale'], ['48.677172', '-1.850695', 'b', 'Cancale']], $this->updates);
        $this->assertGreaterThanOrEqual(1, (float) $clock->now()->format('U.u') - $start);
    }

    public function testUnknownPostalCodeFallsBackToTheCity(): void
    {
        $locator = $this->create([new JsonMockResponse([]), new JsonMockResponse([['lat' => '1.5', 'lon' => '2.5']])], [['a', '00000', 'Cancale', 'FR']]);
        $this->assertSame([1, 0], $locator->locateListings(10));
        $this->assertArrayNotHasKey('postalcode', $this->queries[1]);
    }

    public function testUnknownPlaceIsNotAskedAgain(): void
    {
        $locator = $this->create([new JsonMockResponse([])], [['a', null, 'Nulle-Part', 'FR']]);
        $this->assertSame([0, 1], $locator->locateListings(10));
        $this->assertSame([0, 1], $locator->locateListings(10));
        $this->assertCount(1, $this->queries);
    }

    public function testErrorStopsAndIsNotKept(): void
    {
        $locator = $this->create([new MockResponse('', ['http_code' => 429]), new JsonMockResponse([['lat' => '1', 'lon' => '2']])], [['a', null, 'Cancale', 'FR']]);
        try {
            $locator->locateListings(10);
            $this->fail('Une erreur était attendue.');
        } catch (ExceptionInterface) {
        }
        $this->assertSame([1, 0], $locator->locateListings(10));
    }

    /**
     * @param list<MockResponse>                              $responses
     * @param list<array{string, ?string, string, string}> $addresses
     */
    private function create(array $responses, array $addresses, MockClock $clock = new MockClock()): PlaceLocator
    {
        $db = $this->createStub(Connection::class);
        $db->method('fetchAllAssociative')->willReturn(array_map(static fn (array $a): array => array_combine(['id', 'postal_code', 'city', 'country'], $a), $addresses));
        $db->method('executeStatement')->willReturnCallback(function (string $sql, array $parameters): int {
            $this->updates[] = $parameters;

            return 1;
        });
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->queries[] = $options['query'];
            $this->assertContains('User-Agent: test', $options['headers']);

            return array_shift($responses);
        });

        return new PlaceLocator($db, $client, new ArrayAdapter(), $clock, new NullLogger(), 'https://geocoder.test/search', 'test');
    }
}

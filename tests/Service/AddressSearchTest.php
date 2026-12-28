<?php

namespace App\Tests\Service;

use App\Service\AddressSearch;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AddressSearchTest extends TestCase
{
    public function testSearchTriesOtherCountriesWhenTheChosenOneHasNothing(): void
    {
        $bodies = [];
        $search = $this->create(function (string $method, string $url, array $options) use (&$bodies): MockResponse {
            $bodies[] = json_decode($options['body'], true);
            $this->assertContains('X-Goog-Api-Key: cle', $options['headers']);

            return new JsonMockResponse(1 === \count($bodies) ? [] : ['suggestions' => [['placePrediction' => ['placeId' => 'abc', 'structuredFormat' => ['mainText' => ['text' => '1 Rue du Lac'], 'secondaryText' => ['text' => 'Genève, Suisse']]]]]]);
        });
        $this->assertSame([['id' => 'abc', 'name' => '1 Rue du Lac', 'details' => 'Genève, Suisse']], $search->search('1 rue du lac', 'FR', 'fr', 's'));
        $this->assertSame(['fr'], $bodies[0]['includedRegionCodes']);
        $this->assertArrayNotHasKey('includedRegionCodes', $bodies[1]);
    }

    public function testAddressIsSplitIntoFields(): void
    {
        $address = ['regionCode' => 'CH', 'postalCode' => '1204', 'locality' => 'Genève', 'addressLines' => ['Rue du Lac 1']];
        $expected = ['street' => 'Rue du Lac 1', 'postal' => '1204', 'city' => 'Genève', 'country' => 'CH'];
        $this->assertSame($expected, $this->create(new JsonMockResponse(['postalAddress' => $address]))->find('abc', 'fr', 's'));

        // Le premier résultat d'une position peut être un lieu sans rue.
        $results = ['results' => [['postalAddress' => ['regionCode' => 'CH', 'locality' => 'Genève']], ['postalAddress' => $address]]];
        $this->assertSame($expected, $this->create(function (string $method, string $url) use ($results): MockResponse {
            $this->assertStringStartsWith('https://geocode.googleapis.com/v4/geocode/location/46.204400,-6.143200', $url);

            return new JsonMockResponse($results);
        })->locate(46.2044, -6.1432, 'fr'));
    }

    public function testAnErrorGivesNoAddress(): void
    {
        $this->assertSame([], $this->create(new MockResponse('{}', ['http_code' => 403]))->search('1 rue', 'FR', 'fr', 's'));
        $this->assertNull($this->create(new MockResponse('', ['error' => 'réseau']))->find('abc', 'fr', 's'));
        $this->assertNull($this->create(new JsonMockResponse(['results' => []]))->locate(0, 0, 'fr'));
        $this->assertFalse((new AddressSearch(new MockHttpClient(), new NullLogger(), ''))->isEnabled());
    }

    private function create(callable|MockResponse $response): AddressSearch
    {
        return new AddressSearch(new MockHttpClient($response), new NullLogger(), 'cle');
    }
}

<?php

namespace App\Tests\Controller;

use App\Service\ListingCatalog;
use App\Service\ListingSearch;
use App\Service\SearchCriteria;
use App\Service\StayQuote;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class SearchTest extends WebTestCase
{
    private const PUBLISHED = "SELECT COUNT(DISTINCT l.id) FROM listings l JOIN properties p ON p.id = l.property_id JOIN property_types t ON t.id = p.property_type_id LEFT JOIN property_amenities pa ON pa.property_id = p.id LEFT JOIN amenities a ON a.id = pa.amenity_id WHERE l.status = 'published'";

    private KernelBrowser $client;

    public static function setUpBeforeClass(): void
    {
        self::bootKernel();
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('TRUNCATE users, organizations, locales, currencies, countries, listing_purposes, property_types, amenities, fee_types, roles, media_assets CASCADE');
        (new CommandTester((new Application(self::$kernel))->find('doctrine:fixtures:load')))->execute(['--append' => true], ['interactive' => false]);
        self::ensureKernelShutdown();
    }

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testPagesContainEachListingOnce(): void
    {
        $total = $this->db()->fetchOne(self::PUBLISHED);
        $found = [];
        $this->client->request('GET', '/fr-fr/logements');
        $this->assertSelectorCount(24, '[data-listing]');
        do {
            $crawler = $this->client->getCrawler();
            array_push($found, ...$crawler->filter('[data-listing] [data-favorite]')->extract(['data-favorite']));
            $next = $crawler->filter('.results-pages [rel="next"]');
            if ($next->count()) {
                $this->client->click($next->link());
                $this->assertResponseIsSuccessful();
            }
        } while ($next->count());

        $this->assertCount($total, $found);
        $this->assertCount($total, array_unique($found));
    }

    #[TestWith(['0'])]
    #[TestWith(['999'])]
    #[TestWith(['x'])]
    public function testUnknownPageIsNotFound(string $page): void
    {
        $this->client->request('GET', '/fr-fr/logements', ['page' => $page]);
        $this->assertResponseStatusCodeSame(404);
    }

    #[DataProvider('provideFilters')]
    public function testFilter(array $query, string $condition): void
    {
        $expected = $this->db()->fetchOne(self::PUBLISHED.' AND '.$condition);
        $this->assertGreaterThan(0, $expected);
        $this->assertLessThan($this->db()->fetchOne(self::PUBLISHED), $expected);

        $this->assertSame($expected, $this->countListings($query));
    }

    public static function provideFilters(): iterable
    {
        yield 'guests' => [['voyageurs' => 6], 'p.max_guests >= 6'];
        yield 'bedrooms' => [['chambres' => 3], 'p.bedroom_count >= 3'];
        yield 'type' => [['categorie' => 'hotel'], "t.code = 'hotel'"];
        yield 'pool' => [['categorie' => 'pool'], "a.code = 'pool'"];
        yield 'prices' => [['prix_min' => 80, 'prix_max' => 120], 'l.price_amount_minor BETWEEN 8000 AND 12000'];
        yield 'instant' => [['instantanee' => 1], "l.booking_mode = 'instant'"];
        yield 'all the amenities' => [['equipements' => ['wifi', 'pool']], "a.code = 'pool' AND EXISTS (SELECT 1 FROM property_amenities x JOIN amenities y ON y.id = x.amenity_id WHERE x.property_id = p.id AND y.code = 'wifi')"];
    }

    public function testDestinationIgnoresAccentsAndUsesTheLanguageOfThePage(): void
    {
        ['city' => $city, 'country' => $country] = $this->db()->fetchAssociative("SELECT c.canonical_name AS city, k.iso2 AS country FROM listings l JOIN properties p ON p.id = l.property_id JOIN addresses a ON a.id = p.address_id JOIN cities c ON c.id = a.city_id JOIN countries k ON k.id = a.country_id WHERE l.status = 'published' ORDER BY c.canonical_name ~ '[éèêëïôö]' DESC, c.canonical_name LIMIT 1");
        $expected = $this->countListings(['destination' => $city]);
        $this->assertGreaterThan(0, $expected);
        $this->assertSame($expected, $this->countListings(['destination' => ' '.mb_strtoupper(transliterator_transliterate('NFD; [:Mn:] Remove', $city)).', '.\Locale::getDisplayRegion('-'.$country, 'fr')]));

        $inGerman = $this->countListings(['destination' => \Locale::getDisplayRegion('-'.$country, 'de')], 'de-de');
        $this->assertGreaterThanOrEqual($expected, $inGerman);
        $this->assertSame($inGerman, $this->countListings(['destination' => \Locale::getDisplayRegion('-'.$country, 'fr')]));
        // Un caractère spécial du SQL reste un texte.
        $this->assertSame(0, $this->countListings(['destination' => "%' OR 1=1"]));
    }

    /** La recherche et le devis lisent les mêmes règles par deux chemins : ils doivent rester d'accord. */
    #[TestWith(['+20 days', 1])]
    #[TestWith(['+60 days', 3])]
    #[TestWith(['+200 days', 1])]
    #[TestWith(['season', 5])]
    #[TestWith(['+120 days', 40])]
    public function testStayGivesTheListingsThatHaveAQuote(string $start, int $nights): void
    {
        // Une saison des fixtures demande 7 nuits au minimum.
        $checkin = new \DateTimeImmutable('season' === $start ? $this->db()->fetchOne('SELECT start_date FROM listing_seasonal_prices WHERE minimum_nights = 7') : 'today '.$start);
        $checkout = $checkin->modify("+$nights days");
        $quote = self::getContainer()->get(StayQuote::class);
        $listings = self::getContainer()->get(ListingCatalog::class)->findByReferences($this->db()->fetchFirstColumn('SELECT public_reference FROM listings'));
        $expected = array_column(array_filter($listings, static fn (array $l): bool => null === $quote->quote($l['entity'], $checkin, $checkout, 1)['error']), 'id');
        $found = self::getContainer()->get(ListingSearch::class)->search(new SearchCriteria(checkin: $checkin, checkout: $checkout), 'EUR', 1000)['references'];

        $this->assertLessThan(\count($listings), \count($expected));
        $this->assertEqualsCanonicalizing($expected, $found);
        $this->assertSame(\count($expected), $this->countListings(['arrivee' => $checkin->format('d/m/Y'), 'depart' => $checkout->format('d/m/Y')]));
    }

    public function testSort(): void
    {
        $price = fn (string $sort): array => array_map(
            fn (string $reference): int => $this->db()->fetchOne('SELECT price_amount_minor FROM listings WHERE public_reference = ?', [$reference]),
            $this->client->request('GET', '/fr-fr/logements', ['tri' => $sort])->filter('[data-listing] [data-favorite]')->extract(['data-favorite']),
        );
        $ascending = $descending = $price('prix');
        sort($ascending);
        $this->assertSame($ascending, $descending);
        $this->assertEquals($this->db()->fetchOne("SELECT MIN(price_amount_minor) FROM listings WHERE status = 'published'"), $ascending[0]);
        $this->assertEquals($this->db()->fetchOne("SELECT MAX(price_amount_minor) FROM listings WHERE status = 'published'"), $price('-prix')[0]);

        $this->client->request('GET', '/fr-fr/logements', ['tri' => 'note']);
        $this->assertSelectorExists('[data-listing]:first-child .rating');
    }

    public function testFormKeepsTheChoicesAndTheLinksKeepTheFilters(): void
    {
        $this->client->request('GET', '/fr-fr/logements', ['categorie' => 'hotel', 'prix_max' => 500]);
        $this->client->submitForm('Rechercher', ['voyageurs' => 2], 'GET');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.category.is-active', 'Hôtel');
        $this->assertInputValueSame('prix_max', '500');
        $this->assertSelectorTextContains('.filters summary', '(1)');
        $this->assertSelectorExists('select[name="voyageurs"] option[value="2"][selected]');
        parse_str(parse_url($this->client->getCrawler()->filter('.category[href*="categorie=pool"]')->attr('href'), \PHP_URL_QUERY), $query);
        $this->assertEquals(['voyageurs' => '2', 'prix_max' => '500', 'categorie' => 'pool'], $query);
    }

    public function testOnlyUsefulPagesAreIndexed(): void
    {
        foreach (['' => false, '?categorie=hotel' => false, '?page=2' => false, '?tri=prix' => true, '?destination=Inconnue' => true] as $query => $isHidden) {
            $this->client->request('GET', '/fr-fr/logements'.$query);
            $this->assertSelectorCount((int) $isHidden, 'meta[name="robots"][content="noindex"]', $query);
        }
    }

    public function testUnreadableValuesAreIgnored(): void
    {
        $total = $this->countListings([]);
        $this->assertSame($total, $this->countListings(['destination' => ['x'], 'arrivee' => '32/01/2027', 'depart' => 'x', 'voyageurs' => '-1', 'prix_min' => 'abc', 'equipements' => 'wifi', 'tri' => 'x']));
        $this->assertSame($total, $this->countListings(['arrivee' => '01/01/2020', 'depart' => '05/01/2020', 'equipements' => [['wifi']]]));
    }

    public function testHomeLinksToTheSearch(): void
    {
        $crawler = $this->client->request('GET', '/fr-fr/');
        $this->assertLessThanOrEqual(12, max($crawler->filter('.home-row')->each(static fn ($row): int => $row->filter('[data-listing]')->count())));
        $this->client->click($crawler->filter('.destinations a')->link());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('[data-listing]');

        $this->client->request('GET', '/fr-fr/?destination=Nice');
        $this->assertResponseRedirects('/fr-fr/logements?destination=Nice', 301);
    }

    public function testMapGivesOnlyRoundedPositions(): void
    {
        $this->client->request('GET', '/fr-fr/logements/carte', ['voyageurs' => 6]);
        $this->assertResponseIsSuccessful();
        $points = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertCount($this->countListings(['voyageurs' => 6]), $points);
        foreach ($points as [$reference, $latitude, $longitude]) {
            $this->assertEqualsWithDelta([round($latitude, 2), round($longitude, 2)], [$latitude, $longitude], 1e-9, $reference);
        }

        $this->db()->executeStatement("UPDATE addresses SET latitude = 48.676543, longitude = -1.854321 WHERE id = (SELECT p.address_id FROM listings l JOIN properties p ON p.id = l.property_id WHERE l.public_reference = 'DEMO-01-1')");
        foreach (['/fr-fr/logement/DEMO-01-1', '/fr-fr/logements/carte', '/fr-fr/logements?carte=1', '/fr-fr/logements/carte/fiches?annonces=DEMO-01-1'] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseIsSuccessful();
            $this->assertStringNotContainsString('48.6765', $this->client->getResponse()->getContent());
            $this->assertStringNotContainsString('1.8543', $this->client->getResponse()->getContent());
        }
        $this->client->request('GET', '/fr-fr/logement/DEMO-01-1');
        $this->assertSame('[48.68,-1.85]', $this->client->getCrawler()->filter('[data-map]')->attr('data-position'));
    }

    /** Une zone très petite ne doit pas permettre de retrouver l'adresse. */
    public function testZoneUsesTheRoundedPosition(): void
    {
        $this->db()->executeStatement("UPDATE addresses SET latitude = 10.123456, longitude = 20.123456 WHERE id = (SELECT p.address_id FROM listings l JOIN properties p ON p.id = l.property_id WHERE l.public_reference = 'DEMO-01-1')");
        $this->assertSame(0, $this->countListings(['zone' => '10.1234,20.1234,10.1235,20.1235']));
        $this->assertGreaterThan(0, $this->countListings(['zone' => '10.119,20.119,10.121,20.121']));

        $total = $this->countListings([]);
        foreach (['x', '1,2,3', '50,1,40,2', '1,190,2,200'] as $zone) {
            $this->assertSame($total, $this->countListings(['zone' => $zone]), $zone);
        }
        $this->assertSame($this->countListings(['destination' => 'Cassel']), $this->countListings(['destination' => 'Cassel', 'zone' => '10,20,11,21']));
    }

    public function testMapIsShownOnRequest(): void
    {
        $crawler = $this->client->request('GET', '/fr-fr/logements?voyageurs=2');
        $this->assertSelectorNotExists('[data-map]');
        $crawler = $this->client->click($crawler->filter('.results-head a')->link());
        $this->assertSelectorExists('[data-map][data-points="/fr-fr/logements/carte?voyageurs=2&carte=1"]');
        $this->assertSelectorExists('meta[name="robots"][content="noindex"]');
        $this->assertStringContainsString('carte=1', $crawler->filter('.category[href*="categorie=hotel"]')->attr('href'));

        $crawler = $this->client->request('GET', '/fr-fr/logements/carte/fiches?annonces=DEMO-01-1,DEMO-02-1,INCONNUE');
        $this->assertCount(2, $crawler->filter('.map-cards a'));
    }

    private function countListings(array $query, string $region = 'fr-fr'): int
    {
        $this->client->request('GET', '/'.$region.'/logements', $query);
        $this->assertResponseIsSuccessful();

        return (int) $this->client->getCrawler()->filter('h1')->text();
    }

    private function db(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}

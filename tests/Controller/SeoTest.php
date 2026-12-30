<?php

namespace App\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** DEMO-10-1 attend la modération. */
final class SeoTest extends WebTestCase
{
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

    public function testSitemapContainsPagesThatExist(): void
    {
        $this->client->request('GET', '/robots.txt');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Sitemap: http://localhost/sitemap.xml', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/sitemap.xml');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string($this->client->getResponse()->getContent());
        $urls = [];
        foreach ($xml->url as $node) {
            $urls[] = (string) $node->loc;
        }
        $this->assertSame($urls, array_unique($urls));
        $this->assertContains('http://localhost/fr-fr/logement/DEMO-02-1', $urls);
        $this->assertContains('http://localhost/gb-en/logement/DEMO-02-1', $urls);
        // Pas de traduction allemande, et pas d'annonce en attente.
        $this->assertNotContains('http://localhost/de-de/logement/DEMO-02-1', $urls);
        $this->assertSame([], preg_grep('/DEMO-10-1$/', $urls));

        // Une adresse de chaque sorte.
        foreach (['#/de-de/$#', '#/zh$|/cn-zh/logements$#', '#/logement/#', '#/etablissement/#', '#destination=.*%#'] as $pattern) {
            $url = array_values(preg_grep($pattern, $urls))[0];
            $crawler = $this->client->request('GET', $url);
            $this->assertResponseIsSuccessful($url);
            $this->assertSame($url, $crawler->filter('link[rel="canonical"]')->attr('href'));
        }
    }

    public function testCanonicalKeepsOnlyUsefulParameters(): void
    {
        $canonical = fn (string $url): string => $this->client->request('GET', $url)->filter('link[rel="canonical"]')->attr('href');
        $this->assertSame('http://localhost/fr-fr/logement/DEMO-02-1', $canonical('/fr-fr/logement/DEMO-02-1?arrivee=01/07/2027&utm_source=x'));
        $this->assertSame('http://localhost/fr-fr/logements?categorie=hotel', $canonical('/fr-fr/logements?categorie=hotel&utm_source=x&page=1'));
        $this->assertSame('http://localhost/fr-fr/logements?page=2', $canonical('/fr-fr/logements?page=2'));
        $crawler = $this->client->getCrawler();
        $this->assertSame('http://localhost/de-de/logements?page=2', $crawler->filter('[hreflang="de-DE"]')->attr('href'));
        $this->assertSame('http://localhost/logements?page=2', $crawler->filter('[hreflang="x-default"]')->attr('href'));
    }

    public function testHiddenPagesHaveNoCanonical(): void
    {
        foreach (['/fr-fr/favoris', '/fr-fr/logements?tri=prix'] as $url) {
            $this->client->request('GET', $url);
            $this->assertSelectorExists('meta[name="robots"][content="noindex"]');
            $this->assertSelectorNotExists('link[rel="canonical"], link[rel="alternate"]');
        }
    }

    public function testListingIsDescribedWithoutItsAddress(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement("UPDATE listing_translations SET description = '</script><b>Calme</b> ' || repeat('é', 300) WHERE locale = 'fr' AND listing_id = (SELECT id FROM listings WHERE public_reference = 'DEMO-01-1')");
        $crawler = $this->client->request('GET', '/fr-fr/logement/DEMO-01-1');
        $description = $crawler->filter('meta[name="description"]')->attr('content');
        $this->assertStringStartsWith('Calme é', $description);
        $this->assertSame(160, mb_strlen($description));
        $this->assertStringStartsWith('http://localhost/', $crawler->filter('meta[property="og:image"]')->attr('content'));

        $data = json_decode($crawler->filter('script[type="application/ld+json"]')->text(null, false), true, flags: \JSON_THROW_ON_ERROR);
        $this->assertStringStartsWith('</script><b>Calme', $data['description']);
        $this->assertSame(['@type', 'addressLocality', 'addressCountry'], array_keys($data['address']));
        $this->assertGreaterThan(0, $data['aggregateRating']['reviewCount']);
        $this->assertTrue(array_is_list($data['amenityFeature']));
    }
}

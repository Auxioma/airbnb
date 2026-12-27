<?php

namespace App\Tests\Controller;

use App\Service\DisplayCurrency;
use App\Service\ExchangeRates;
use App\Service\Regions;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Intl\Countries;

final class RegionTest extends WebTestCase
{
    use ClockSensitiveTrait;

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
        self::getContainer()->get(Connection::class)->executeStatement('DELETE FROM exchange_rates r USING exchange_rate_sources s WHERE s.id = r.source_id AND s.is_active');
    }

    public function testImportKeepsKnownCurrenciesAndRunsTwice(): void
    {
        $this->assertSame(4, $this->import());
        $this->assertSame(0, $this->import());
        $rates = $this->createRates()->getRates();
        ksort($rates);
        $this->assertSame(['CHF' => 0.93, 'CNY' => 7.0, 'EUR' => 1.0, 'JPY' => 170.0, 'USD' => 1.5], $rates);
    }

    #[TestWith(['zh-CN,zh;q=0.9', '≈ ¥602'])]
    #[TestWith(['ja-JP', '≈ JP¥14,620'])]
    #[TestWith(['fr-FR,en-US;q=0.5', '86'])]
    #[TestWith(['fr', '86'])]
    public function testPriceFollowsTheCountryOfTheBrowser(string $languages, string $price): void
    {
        $this->import();
        $this->client->request('GET', '/logement/DEMO-02-1', server: ['HTTP_ACCEPT_LANGUAGE' => $languages]);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.booking__price', $price);
        '86' === $price && $this->assertSelectorTextNotContains('.booking__price', '≈');
        $this->assertNull($this->client->getCookieJar()->get('MOCKSESSID'), 'Afficher une page ne crée pas de session.');
    }

    public function testOldRatesAreNotUsed(): void
    {
        $this->import();
        self::mockTime('+9 days');
        $this->client->request('GET', '/cn-zh/logement/DEMO-02-1');
        $this->assertSelectorTextNotContains('.booking__price', '≈');
    }

    public function testCountrySetsLanguageAndCurrency(): void
    {
        $this->import();
        $crawler = $this->client->request('GET', '/fr-fr/logement/DEMO-02-1?a=b', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR']);
        $this->assertSelectorTextSame('#region-countries h2', 'Europe');
        $this->client->submit($crawler->filter('[value="CN-zh"]')->form());
        $this->assertResponseRedirects('/cn-zh/logement/DEMO-02-1?a=b', 303);
        $crawler = $this->client->followRedirect();
        $this->assertSelectorTextContains('.booking__price', '≈');
        $this->assertSelectorExists('[value="CN-zh"][aria-current]');

        // La devise se change seule, sans changer la langue.
        $this->client->submit($crawler->filter('[value="USD"]')->form());
        $this->assertResponseRedirects('/cn-zh/logement/DEMO-02-1?a=b', 303);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.booking__price', '129');

        // Une autre région garde sa propre devise, et une adresse sans région mène à la région choisie.
        $this->client->request('GET', '/fr-fr/logement/DEMO-02-1');
        $this->assertSelectorTextNotContains('.booking__price', '≈');
        $this->client->request('GET', '/logement/DEMO-02-1');
        $this->assertResponseRedirects('/cn-zh/logement/DEMO-02-1');
    }

    /** Suisse : même langue que la France, autre devise. */
    public function testCountryOfTheAddressGivesTheCurrency(): void
    {
        $this->import();
        $this->client->request('GET', '/ch-fr/logement/DEMO-02-1', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR']);
        $this->assertSelectorTextContains('.booking__price', '≈ 80');
        $this->assertSelectorTextContains('.booking__price', 'CHF');
        $this->assertSelectorExists('a[href="/ch-fr/"]');
        $this->assertSelectorNotExists('a[href^="/fr-fr/"]');
        $this->assertSelectorExists('link[hreflang="nl-BE"][href="http://localhost/be-nl/logement/DEMO-02-1"]');
        $this->assertSelectorExists('link[hreflang="x-default"][href="http://localhost/logement/DEMO-02-1"]');
    }

    #[TestWith(['/', 'fr-BE,en;q=0.5', '/be-fr/'])]
    #[TestWith(['/', 'ja-JP', '/jp-en/'])]
    #[TestWith(['/', 'de,en-US;q=0.5', '/de-de/'])]
    #[TestWith(['/', '', '/fr-fr/'])]
    #[TestWith(['/logement/DEMO-02-1?a=b', 'nl-BE', '/be-nl/logement/DEMO-02-1?a=b'])]
    #[TestWith(['/de', 'fr-CH', '/ch-de/'])]
    #[TestWith(['/en/logement/DEMO-02-1', 'fr-FR', '/gb-en/logement/DEMO-02-1'])]
    public function testAddressWithoutRegionLeadsToTheRegionOfTheBrowser(string $url, string $languages, string $target): void
    {
        $this->client->request('GET', $url, server: ['HTTP_ACCEPT_LANGUAGE' => $languages]);
        $this->assertResponseRedirects($target, 302);
    }

    #[TestWith(['/fr-de/'])]
    #[TestWith(['/xx-fr/'])]
    #[TestWith(['/fr-fr/inconnue'])]
    #[TestWith(['/inconnue'])]
    #[TestWith(['/BE-fr/'])]
    public function testUnknownRegionOrPageIsNotFound(string $url): void
    {
        $this->client->request('GET', $url);
        $this->assertResponseStatusCodeSame(404);
    }

    #[TestWith(['region', 'XX-fr'])]
    #[TestWith(['region', 'FR-zz'])]
    #[TestWith(['region', ''])]
    #[TestWith(['currency', 'BTC'])]
    public function testUnknownChoiceIsIgnored(string $field, string $value): void
    {
        $this->client->request('POST', '/fr-fr/region', [$field => $value, '_csrf_token' => 'csrf-token'], server: ['HTTP_REFERER' => 'http://localhost/fr-fr/favoris']);
        $this->assertResponseRedirects('/fr-fr/favoris', 303);
    }

    public function testOtherSitesAreRefused(): void
    {
        $this->client->request('POST', '/fr-fr/region', ['region' => 'FR-fr', '_csrf_token' => 'csrf-token'], server: ['HTTP_REFERER' => 'https://example.com/favoris']);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testEveryCountryHasACurrencyAndEveryLanguageACountry(): void
    {
        $languages = [];
        foreach (Regions::COUNTRIES as $countries) {
            foreach ($countries as $country => $codes) {
                $this->assertTrue(Countries::exists($country), $country);
                $this->assertNotNull(DisplayCurrency::findByCountry($country), $country);
                $languages = [...$languages, ...$codes];
            }
        }
        $languages = array_values(array_unique($languages));
        sort($languages);
        $this->assertSame(self::getContainer()->getParameter('kernel.enabled_locales'), $languages);
        foreach ($languages as $locale) {
            $this->assertTrue(Regions::has(Regions::getHomeCountry($locale), $locale), $locale);
        }
    }

    private function import(): int
    {
        return $this->createRates()->import();
    }

    private function createRates(): ExchangeRates
    {
        $date = date('Y-m-d');
        $rows = array_map(static fn (string $code, float $rate): array => ['date' => $date, 'base' => 'EUR', 'quote' => $code, 'rate' => $rate], ['USD', 'CNY', 'JPY', 'CHF', 'BTC'], [1.5, 7, 170, 0.93, 0.00001]);

        return new ExchangeRates(new MockHttpClient(new JsonMockResponse($rows)), self::getContainer()->get(Connection::class), self::getContainer()->get(ClockInterface::class));
    }
}

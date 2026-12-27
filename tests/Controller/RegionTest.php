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
        $this->assertSame(3, $this->import());
        $this->assertSame(0, $this->import());
        $rates = $this->createRates()->getRates();
        ksort($rates);
        $this->assertSame(['CNY' => 7.0, 'EUR' => 1.0, 'JPY' => 170.0, 'USD' => 1.5], $rates);
    }

    #[TestWith(['zh-CN,zh;q=0.9', '≈ 602'])]
    #[TestWith(['ja-JP', '≈ 14'])]
    #[TestWith(['fr-FR,en-US;q=0.5', '86'])]
    #[TestWith(['fr', '86'])]
    public function testPriceFollowsTheCountryOfTheBrowser(string $languages, string $price): void
    {
        $this->import();
        $this->client->request('GET', '/logement/DEMO-02-1', server: ['HTTP_ACCEPT_LANGUAGE' => $languages]);
        $this->assertSelectorTextContains('.booking__price', $price);
        '86' === $price && $this->assertSelectorTextNotContains('.booking__price', '≈');
        $this->assertNull($this->client->getCookieJar()->get('MOCKSESSID'), 'Afficher une page ne crée pas de session.');
    }

    public function testOldRatesAreNotUsed(): void
    {
        $this->import();
        self::mockTime('+9 days');
        $this->client->request('GET', '/logement/DEMO-02-1', server: ['HTTP_ACCEPT_LANGUAGE' => 'zh-CN']);
        $this->assertSelectorTextNotContains('.booking__price', '≈');
    }

    public function testCountrySetsLanguageAndCurrency(): void
    {
        $this->import();
        $crawler = $this->client->request('GET', '/logement/DEMO-02-1?a=b', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR']);
        $this->assertSelectorTextSame('#region-countries h2', 'Europe');
        $this->client->submit($crawler->filter('[value="CN-zh"]')->form());
        $this->assertResponseRedirects('/zh/logement/DEMO-02-1?a=b', 303);
        $crawler = $this->client->followRedirect();
        $this->assertSelectorTextContains('.booking__price', '≈');
        $this->assertSelectorExists('[value="CN-zh"][aria-current]');

        // La devise se change seule, sans changer la langue.
        $this->client->submit($crawler->filter('[value="USD"]')->form());
        $this->assertResponseRedirects('/zh/logement/DEMO-02-1?a=b', 303);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.booking__price', '129');

    }

    #[TestWith(['region', 'XX-fr'])]
    #[TestWith(['region', 'FR-zz'])]
    #[TestWith(['region', ''])]
    #[TestWith(['currency', 'BTC'])]
    public function testUnknownChoiceIsIgnored(string $field, string $value): void
    {
        $this->client->request('POST', '/region', [$field => $value, '_csrf_token' => 'csrf-token'], server: ['HTTP_REFERER' => 'http://localhost/favoris']);
        $this->assertResponseRedirects('/favoris', 303);
    }

    public function testOtherSitesAreRefused(): void
    {
        $this->client->request('POST', '/region', ['region' => 'FR-fr', '_csrf_token' => 'csrf-token'], server: ['HTTP_REFERER' => 'https://example.com/favoris']);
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
    }

    private function import(): int
    {
        return $this->createRates()->import();
    }

    private function createRates(): ExchangeRates
    {
        $date = date('Y-m-d');
        $rows = array_map(static fn (string $code, float $rate): array => ['date' => $date, 'base' => 'EUR', 'quote' => $code, 'rate' => $rate], ['USD', 'CNY', 'JPY', 'BTC'], [1.5, 7, 170, 0.00001]);

        return new ExchangeRates(new MockHttpClient(new JsonMockResponse($rows)), self::getContainer()->get(Connection::class), self::getContainer()->get(ClockInterface::class));
    }
}

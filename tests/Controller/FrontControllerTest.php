<?php

namespace App\Tests\Controller;

use App\DataFixtures\EstablishmentFixtures;
use App\Enum\ListingStatus;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** Les annonces viennent de {@see EstablishmentFixtures}. */
final class FrontControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    /** Le chargement des référentiels est long : il n'est fait qu'une fois. */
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

    public function testOnlyPublishedListingsAreVisible(): void
    {
        $published = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne("SELECT COUNT(*) FROM listings WHERE status = 'published'");
        $this->client->request('GET', '/fr-fr/');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorCount($published, '[data-results] [data-listing]');
        $this->assertSelectorTextNotContains('body', 'Tannelried');

        $this->client->request('GET', '/fr-fr/favoris');
        $this->assertSelectorCount($published, '[data-listing]');

        // DEMO-10 attend la modération.
        foreach (['DEMO-10-1', 'INCONNU'] as $reference) {
            $this->client->request('GET', '/fr-fr/logement/'.$reference);
            $this->assertResponseStatusCodeSame(404);
        }

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $setStatus = static fn (ListingStatus $status) => $em->getConnection()->update('listings', ['status' => $status->value], ['public_reference' => 'DEMO-01-1']);
        $setStatus(ListingStatus::Suspended);
        $this->client->request('GET', '/fr-fr/logement/DEMO-01-1');
        $setStatus(ListingStatus::Published);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testListingIsShownInTheLanguageOfThePage(): void
    {
        $this->client->request('GET', '/fr-fr/logement/DEMO-02-1');
        $this->assertSelectorTextSame('h1', 'Chambre Noyer, entrée indépendante');
        $this->assertSelectorTextContains('.host', 'Maison Corvelune');
        $this->assertSelectorTextSame('.amenities', 'Parking gratuitPiscineWi-Fi');
        $this->assertSelectorNotExists('#avis');

        $this->client->request('GET', '/gb-en/logement/DEMO-02-1');
        $this->assertSelectorTextSame('h1', 'Walnut room with private entrance');
        // Sans traduction, l'annonce reste dans sa langue de publication.
        $this->client->request('GET', '/de-de/logement/DEMO-02-1');
        $this->assertSelectorTextSame('h1', 'Chambre Noyer, entrée indépendante');
        $this->assertSelectorTextContains('.amenities', 'Kostenloser Parkplatz');
        $this->client->request('GET', '/cn-zh/logement/DEMO-02-1');
        $this->assertSelectorExists('html[lang="zh"]');
        $this->assertSelectorTextContains('.amenities', '免费停车位');
    }

    public function testEstablishmentPageListsItsPublishedUnits(): void
    {
        $this->client->request('GET', '/fr-fr/logement/DEMO-02-1');
        $this->client->clickLink('Maison Corvelune');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Maison Corvelune');
        $this->assertSelectorTextContains('.page-intro', 'Chambres d’hôtes dans une maison en pierre du Périgord noir.');
        $this->assertSelectorCount(2, '[data-listing][data-categories~="guest_house"]');

        $this->client->request('GET', '/fr-fr/etablissement/pre-tournelou');
        $this->assertSelectorCount(2, '[data-listing][data-categories~="cottage"]');

        // Pension Tannelried n'a aucune annonce publiée.
        foreach (['pension-tannelried', 'inconnu'] as $slug) {
            $this->client->request('GET', '/fr-fr/etablissement/'.$slug);
            $this->assertResponseStatusCodeSame(404);
        }
    }

    #[DataProvider('provideStays')]
    public function testQuote(string $reference, string $from, string $to, array $expected): void
    {
        $year = (int) date('Y') + 1;
        // Les saisons des fixtures sont l'année en cours tant que leur début n'est pas passé.
        $date = static function (string $monthDay) use ($year): string {
            [$month] = explode('-', $monthDay);
            $start = new \DateTimeImmutable(($year - 1).('04' === $month ? '-04-01' : '-07-01'));

            return (new \DateTimeImmutable(($start < new \DateTimeImmutable() ? $year : $year - 1).'-'.$monthDay))->format('d/m/Y');
        };
        $this->client->request('GET', '/fr-fr/logement/'.$reference.'/devis', ['arrivee' => $date($from), 'depart' => $date($to), 'voyageurs' => 2]);
        $this->assertResponseIsSuccessful();
        $text = preg_replace('/\s+/u', ' ', $this->client->getCrawler()->text());
        foreach ($expected as $part) {
            $this->assertStringContainsString($part, $text);
        }
    }

    public static function provideStays(): iterable
    {
        // 86 € la nuit, 107 € à partir du 1er juillet, et 25 € de ménage.
        yield 'season' => ['DEMO-02-1', '07-10', '07-12', ['2 nuits x 107 €', 'Ménage25 €', 'Total239 €']];
        yield 'two prices' => ['DEMO-02-1', '08-30', '09-02', ['2 nuits x 107 €', '1 nuit x 86 €', 'Total325 €']];
        yield 'week price' => ['DEMO-02-1', '09-10', '09-19', ['1 semaine x 516 €', '2 nuits x 86 €', 'Total713 €']];
        yield 'week in a season' => ['DEMO-02-1', '08-28', '09-04', ['4 nuits x 107 €', '3 nuits x 86 €', 'Total711 €']];
        yield 'too short' => ['DEMO-02-1', '07-10', '07-11', ['Séjour minimum : 2 nuits']];
        yield 'closed' => ['DEMO-05-1', '04-10', '04-14', ['Ces dates ne sont pas disponibles.']];
    }
}

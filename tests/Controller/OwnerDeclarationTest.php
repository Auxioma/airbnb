<?php

namespace App\Tests\Controller;

use App\DataFixtures\EstablishmentFixtures;
use App\Entity\Account\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

/** Déclarations de {@see EstablishmentFixtures} : DEMO-04 l'a retirée, DEMO-08 l'a laissée expirer, DEMO-09 n'en a pas. */
final class OwnerDeclarationTest extends WebTestCase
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
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
    }

    public function testBadgeAndFilterShowOnlyValidDeclarations(): void
    {
        $crawler = $this->client->request('GET', '/');
        // Le badge reste sur les annonces, mais n'a pas d'onglet (demande du 24 décembre 2026).
        // Un onglet sans annonce n'est pas affiché : on vérifie la liste et l'ordre.
        $tabs = $crawler->filter('.category-bar [data-category]')->each(static fn ($tab): string => $tab->attr('data-category'));
        $this->assertSame(array_values(array_intersect(['', 'apartment', 'hotel', 'house', 'pool', 'residence', 'room', 'studio'], $tabs)), $tabs);
        $this->assertNotContains('independent', $tabs);
        $declared = $this->db()->fetchOne("SELECT COUNT(*) FROM listings l WHERE l.status = 'published' AND EXISTS (SELECT 1 FROM owner_declarations d WHERE d.owner_profile_id = l.owner_profile_id AND d.status IN ('declared', 'contested') AND d.expires_at > NOW())");
        $this->assertGreaterThan(12, $declared);
        $this->assertSelectorCount($declared, '[data-results] [data-listing][data-categories~="independent"]');

        $this->client->request('GET', '/logement/DEMO-01-1');
        $this->assertSelectorTextContains('.independent-badge', 'Hors grandes plateformes');
        $this->assertSelectorTextContains('.independent-badge', 'n’est proposé ni sur Airbnb, ni sur Booking.com');

        $this->client->request('GET', '/etablissement/trois-lanternes-bleues');
        $this->assertSelectorExists('.independent-badge');

        foreach (['DEMO-04-1', 'DEMO-08-1', 'DEMO-09-1'] as $reference) {
            $this->client->request('GET', '/logement/'.$reference);
            $this->assertResponseIsSuccessful();
            $this->assertSelectorNotExists('.independent-badge');
        }
    }

    public function testDeclarationExpiresAfterTwelveMonths(): void
    {
        self::mockTime('+12 months +1 day');
        $this->client->request('GET', '/logement/DEMO-01-1');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('.independent-badge');
    }

    public function testOwnerDeclaresAndWithdraws(): void
    {
        // Il est déjà demain en Asie : la date affichée ne dépend pas du fuseau du serveur.
        $now = new \DateTimeImmutable('today 21:30 UTC');
        self::mockTime($now);
        $this->login('hote08@hote.hote');
        $this->client->request('GET', '/hote/etablissement');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('input[name="accept"]:not([checked])');

        // Sans la case cochée, rien n'est enregistré.
        $this->client->request('POST', '/hote/etablissement/'.$this->ownerId('casa-morvelhal').'/declarer', ['_csrf_token' => 'csrf-token']);
        $this->assertResponseRedirects('/hote/etablissement');
        $this->client->request('GET', '/logement/DEMO-08-1');
        $this->assertSelectorNotExists('.independent-badge');

        $this->client->request('POST', '/hote/etablissement/'.$this->ownerId('casa-morvelhal').'/declarer', ['_csrf_token' => 'csrf-token', 'accept' => '1']);
        $this->assertResponseRedirects('/hote/etablissement');
        $this->client->request('GET', '/logement/DEMO-08-1');
        $this->assertSelectorTextContains('.independent-badge', (new \IntlDateFormatter('fr', \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, 'Europe/Paris'))->format($now));
        $this->assertEquals(1, $this->db()->fetchOne("SELECT COUNT(*) FROM owner_declarations d JOIN owner_profiles o ON o.id = d.owner_profile_id WHERE o.slug = 'casa-morvelhal' AND d.status = 'declared' AND d.text_version IS NOT NULL AND d.declared_by_id IS NOT NULL"));

        $this->client->request('POST', '/hote/etablissement/'.$this->ownerId('casa-morvelhal').'/retirer', ['_csrf_token' => 'csrf-token']);
        $this->assertResponseRedirects('/hote/etablissement');
        $this->client->request('GET', '/logement/DEMO-08-1');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('.independent-badge');

        $this->assertSame(
            ['owner_declaration.declared', 'owner_declaration.withdrawn'],
            $this->db()->fetchFirstColumn("SELECT action FROM audit_logs WHERE entity_type = 'owner_declaration' ORDER BY created_at"),
        );
    }

    public function testOwnerCannotDeclareForAnotherEstablishment(): void
    {
        $this->login('hote02@hote.hote');
        $this->client->request('POST', '/hote/etablissement/'.$this->ownerId('sant-orvello').'/declarer', ['_csrf_token' => 'csrf-token', 'accept' => '1']);
        $this->assertResponseStatusCodeSame(404);
    }

    private function login(string $email): void
    {
        $this->client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]), 'main');
    }

    private function ownerId(string $slug): string
    {
        return $this->db()->fetchOne('SELECT id FROM owner_profiles WHERE slug = ?', [$slug]);
    }

    private function db(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}

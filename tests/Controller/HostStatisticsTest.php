<?php

namespace App\Tests\Controller;

use App\Entity\Account\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

/** hote02 gère DEMO-02-1 et DEMO-02-2. */
final class HostStatisticsTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const HOST = 'hote02@hote.hote';
    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Firefox/140.0';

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
        $this->db()->executeStatement('TRUNCATE listing_daily_views');
    }

    public function testOnlyRealVisitsAreCounted(): void
    {
        $this->visit();
        $this->visit();
        $this->assertNull($this->client->getCookieJar()->get('PHPSESSID') ?? $this->client->getCookieJar()->get('MOCKSESSID'));
        $this->visit(['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1)']);
        $this->visit(['HTTP_USER_AGENT' => '']);
        $this->visit(['HTTP_SEC_PURPOSE' => 'prefetch;prerender']);
        $this->assertEquals([['views' => 2]], $this->db()->fetchAllAssociative('SELECT views FROM listing_daily_views'));

        $this->login(self::HOST);
        $this->visit();
        $this->assertEquals(2, $this->db()->fetchOne('SELECT views FROM listing_daily_views'));
        $this->login('visiteur01@visiteur.visiteur');
        $this->visit();
        $this->assertEquals(3, $this->db()->fetchOne('SELECT views FROM listing_daily_views'));
    }

    public function testReportOfTheHost(): void
    {
        self::mockTime('2027-03-15 12:00 UTC');
        // Les deux premières lignes sont dans les douze semaines. La troisième est seulement dans les douze mois.
        foreach ([['DEMO-02-1', '2027-03-15', 30], ['DEMO-02-1', '2026-12-22', 10], ['DEMO-02-2', '2026-12-21', 5], ['DEMO-01-1', '2027-03-15', 1000]] as [$listing, $day, $views]) {
            $this->db()->executeStatement('INSERT INTO listing_daily_views (id, listing_id, day, views) SELECT gen_random_uuid(), id, ?, ? FROM listings WHERE public_reference = ?', [$day, $views, $listing]);
        }
        $this->db()->executeStatement("UPDATE bookings SET requested_at = '2020-01-01' WHERE owner_profile_id = (SELECT id FROM owner_profiles WHERE public_name = 'Maison Corvelune')");
        // Une demande confirmée après le début du comptage, une autre avant : seule la première entre dans le taux.
        $ids = $this->db()->fetchFirstColumn("SELECT id FROM bookings WHERE status = 'completed' ORDER BY id LIMIT 2");
        foreach (['2027-02-01', '2026-11-01'] as $i => $date) {
            // Annulées après leur confirmation : deux séjours aux mêmes dates sont alors permis.
            $this->db()->executeStatement("UPDATE bookings SET listing_id = l.id, owner_profile_id = l.owner_profile_id, status = 'cancelled_by_owner', completed_at = NULL, cancelled_at = NOW(), requested_at = ? FROM listings l WHERE l.public_reference = 'DEMO-02-1' AND bookings.id = ?", [$date, $ids[$i]]);
        }

        $this->login(self::HOST);
        $this->assertSame([['40', '1', '1', '2,5 %'], ['0', '0', '0', '–']], $this->rows(''));
        $this->assertSelectorTextContains('.stats', '40');
        $this->assertSame([['40', '2', '2', '2,5 %'], ['5', '0', '0', '0,0 %']], $this->rows('?periode=mois'));
        $this->assertSelectorCount(12, '.chart__bar');
        $this->assertSelectorTextNotContains('.host-space', '1 000');
    }

    public function testPageWorksWithoutData(): void
    {
        $this->login(self::HOST);
        $this->rows('');
        $this->assertSelectorTextContains('.stats', '–');
        $this->client->request('GET', '/fr-fr/hote/statistiques?periode=inconnue');
        $this->assertResponseIsSuccessful();
        $this->login('visiteur01@visiteur.visiteur');
        $this->client->request('GET', '/fr-fr/hote/statistiques');
        $this->assertResponseStatusCodeSame(403);
    }

    /** @return list<list<string>> */
    private function rows(string $query): array
    {
        $crawler = $this->client->request('GET', '/fr-fr/hote/statistiques'.$query);
        $this->assertResponseIsSuccessful();

        return $crawler->filter('[data-statistics]')->each(static fn ($row): array => $row->filter('.is-number')->each(static fn ($cell): string => trim(str_replace("\u{A0}", ' ', $cell->text()))));
    }

    private function visit(array $server = []): void
    {
        $this->client->request('GET', '/fr-fr/logement/DEMO-02-1', server: $server + ['HTTP_USER_AGENT' => self::BROWSER]);
        $this->assertResponseIsSuccessful();
    }

    private function login(string $email): void
    {
        $this->client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]), 'main');
    }

    private function db(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}

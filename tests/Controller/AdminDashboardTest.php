<?php

namespace App\Tests\Controller;

use App\Service\AdminDashboard;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

final class AdminDashboardTest extends WebTestCase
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
    }

    public function testPageShowsTheDataOfTheSite(): void
    {
        $this->loadPage();
        $this->assertSame($this->db()->fetchOne("SELECT COUNT(*) FROM listings WHERE status = 'pending_review'"), (int) $this->figure('Annonces à valider'));
        $this->assertSame('3', $this->figure('Annonces signalées'));
        $this->assertSame('4', $this->figure('Numéros à vérifier'));
        $this->client->clickLink($this->figure('Annonces à valider'));
        $this->assertResponseIsSuccessful();
    }

    public function testHeaderSearchesAndShowsTheTasks(): void
    {
        $this->loadPage();
        $this->assertSelectorTextContains('[data-tasks]', 'Annonces signalées');
        $this->assertSelectorTextNotContains('body', 'John Doe');

        $this->client->request('GET', '/admin/recherche', ['q' => ' demo-02-1 ']);
        $this->assertResponseRedirects('/admin/annonces/DEMO-02-1');
        $booking = $this->db()->fetchOne('SELECT public_reference FROM bookings LIMIT 1');
        $this->client->request('GET', '/admin/recherche', ['q' => strtolower($booking)]);
        $this->assertResponseRedirects('/admin/reservations/'.$booking);

        $this->client->request('GET', '/admin/recherche', ['q' => 'corvelune']);
        $this->assertSelectorCount(2, '[data-listing]');
        $this->assertSelectorCount(min(10, $this->db()->fetchOne("SELECT COUNT(*) FROM bookings b JOIN owner_profiles o ON o.id = b.owner_profile_id WHERE o.public_name = 'Maison Corvelune'")), '[data-booking]');
        foreach (['', '<script>'] as $search) {
            $this->client->request('GET', '/admin/recherche', ['q' => $search]);
            $this->assertResponseIsSuccessful();
            $this->assertSelectorNotExists('[data-listing]');
        }
    }

    public function testRecurringRevenueUsesMonthlyPricesAndPermanentDiscounts(): void
    {
        $this->db()->executeStatement("UPDATE subscriptions SET status = 'expired', promotion_code_id = NULL");
        // 190 € par an moins 10 %, puis 19 € par mois. Une réduction sur le premier paiement ne compte pas.
        foreach (['demo_annuel' => 'DEMO-PARTENAIRE', 'demo_mensuel' => 'DEMO-BIENVENUE'] as $plan => $code) {
            $this->db()->executeStatement("UPDATE subscriptions SET status = 'active', promotion_code_id = (SELECT id FROM promotion_codes WHERE code = ?) WHERE id = (SELECT s.id FROM subscriptions s JOIN subscription_plans p ON p.id = s.subscription_plan_id WHERE p.code = ? LIMIT 1)", [$code, $plan]);
        }
        $totals = self::getContainer()->get(AdminDashboard::class)->getTotals();
        $this->assertSame([2, 33.25], [$totals['subscriptions'], $totals['mrr']]);
    }

    public function testMonthsFollowTheTimezoneOfTheSite(): void
    {
        $this->db()->executeStatement("UPDATE bookings SET confirmed_at = '2020-01-01' WHERE confirmed_at IS NOT NULL");
        // Le 1er mars à Paris, encore le 28 février en temps universel. Le second est trop ancien.
        foreach (['2026-02-28 23:30:00+00', '2025-03-31 21:30:00+00'] as $i => $date) {
            $this->db()->executeStatement('UPDATE bookings SET confirmed_at = ? WHERE id = (SELECT id FROM bookings WHERE confirmed_at IS NOT NULL ORDER BY id LIMIT 1 OFFSET '.$i.')', [$date]);
        }
        self::mockTime('2026-03-15 12:00 UTC');
        $months = self::getContainer()->get(AdminDashboard::class)->getBookings();
        $this->assertCount(12, $months);
        $this->assertSame(['2025-04', '2026-03'], [$months[0]['date']->format('Y-m'), $months[11]['date']->format('Y-m')]);
        $this->assertSame([0.0, 1.0], [array_sum(array_column(\array_slice($months, 0, 11), 'value')), $months[11]['value']]);
    }

    public function testPageWorksWithoutData(): void
    {
        $this->db()->executeStatement('TRUNCATE bookings, subscriptions, invoices CASCADE');
        $this->loadPage();
        $this->assertSame('–', $this->figure('Demandes confirmées'));
        $this->assertSelectorCount(12, '[data-chart="revenue"] tbody tr');
    }

    private function loadPage(): void
    {
        $this->client->loginUser(self::getContainer()->get('security.user.provider.concrete.admins')->loadUserByIdentifier('admin'), 'admin');
        $this->client->request('GET', '/admin');
        $this->assertResponseIsSuccessful();
    }

    private function figure(string $label): string
    {
        return $this->client->getCrawler()->filter('[data-figure="'.$label.'"]')->text();
    }

    private function db(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}

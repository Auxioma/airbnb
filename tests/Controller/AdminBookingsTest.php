<?php

namespace App\Tests\Controller;

use App\Entity\Billing\OwnerPaymentAccount;
use App\Entity\Billing\PaymentTransaction;
use App\Entity\Booking\Booking;
use App\Enum\PaymentPurpose;
use App\Enum\PaymentStatus;
use App\Service\PaymentAccounts;
use App\Tests\FakeStripe;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class AdminBookingsTest extends WebTestCase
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
        FakeStripe::reset();
        $this->client = self::createClient();
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->client->loginUser(self::getContainer()->get('security.user.provider.concrete.admins')->loadUserByIdentifier('admin'), 'admin');
    }

    public function testSearchByReferenceListingHostOrGuest(): void
    {
        $booking = $this->db()->fetchAssociative("SELECT b.public_reference, l.public_reference AS listing, o.public_name, u.email FROM bookings b JOIN listings l ON l.id = b.listing_id JOIN owner_profiles o ON o.id = b.owner_profile_id JOIN users u ON u.id = b.guest_user_id WHERE b.status = 'confirmed' ORDER BY b.requested_at DESC LIMIT 1");
        foreach (['b.public_reference' => $booking['public_reference'], 'l.public_reference' => $booking['listing'], 'o.public_name' => $booking['public_name'], 'u.email' => $booking['email']] as $column => $search) {
            $this->client->request('GET', '/admin/reservations', ['q' => mb_strtolower($search)]);
            $this->assertResponseIsSuccessful();
            $this->assertSelectorExists('[data-booking="'.$booking['public_reference'].'"]', $column);
            $expected = $this->db()->fetchOne("SELECT COUNT(*) FROM bookings b JOIN listings l ON l.id = b.listing_id JOIN owner_profiles o ON o.id = b.owner_profile_id JOIN users u ON u.id = b.guest_user_id WHERE $column = ?", [$search]);
            $this->assertSelectorCount(min(50, $expected), '[data-booking]');
        }

        // Les caractères spéciaux de LIKE sont cherchés tels quels.
        $this->client->request('GET', '/admin/reservations', ['q' => '%']);
        $this->assertSelectorNotExists('[data-booking]');
    }

    public function testListIsPaginatedAndFilteredByStatus(): void
    {
        $total = $this->db()->fetchOne('SELECT COUNT(*) FROM bookings');
        $found = [];
        for ($page = 1; $page <= ceil($total / 50); ++$page) {
            $crawler = $this->client->request('GET', '/admin/reservations', ['page' => $page]);
            $found = [...$found, ...$crawler->filter('[data-booking]')->extract(['data-booking'])];
        }
        $this->assertCount($total, array_unique($found));

        $this->client->request('GET', '/admin/reservations', ['etat' => 'disputed']);
        $this->assertSelectorCount($this->db()->fetchOne("SELECT COUNT(*) FROM bookings WHERE status = 'disputed'"), '[data-booking]');
        $this->assertSelectorTextContains('[data-booking]', 'Litige');
    }

    public function testModeratorCancelsAPaidBooking(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $reference = $this->db()->fetchOne("SELECT public_reference FROM bookings WHERE status = 'confirmed' AND checkin_date > CURRENT_DATE ORDER BY checkin_date LIMIT 1");
        $this->pay($em->getRepository(Booking::class)->findOneBy(['publicReference' => $reference]));
        $em->clear();

        $this->client->request('GET', '/admin/reservations/'.$reference);
        $this->assertSelectorExists('[data-history]');
        $this->assertStringNotContainsString('annulée dans l’administration', $this->client->getCrawler()->text());
        $this->client->request('POST', '/admin/reservations/'.$reference.'/annuler', ['_csrf_token' => 'csrf-token', 'reason' => ' ']);
        $this->assertSame('confirmed', $this->statusOf($reference));

        $this->client->request('POST', '/admin/reservations/'.$reference.'/annuler', ['_csrf_token' => 'csrf-token', 'reason' => 'Logement fermé par la mairie']);
        $this->assertResponseRedirects('/admin/reservations/'.$reference);
        $this->assertSame('cancelled_by_owner', $this->statusOf($reference));
        $this->assertCount(1, FakeStripe::callsTo('POST /v1/refunds'));
        $log = $this->db()->fetchAssociative("SELECT actor_id, metadata FROM audit_logs WHERE action = 'booking.cancelled'");
        $this->assertNull($log['actor_id']);
        $this->assertEquals(['moderator' => 'admin', 'reason' => 'Logement fermé par la mairie'], json_decode($log['metadata'], true));

        self::consumeQueuedMessages();
        $texts = array_map(static fn ($email): string => html_entity_decode($email->getHtmlBody()), self::getMailerMessages());
        $this->assertCount(2, $texts);
        $this->assertStringContainsString('Notre équipe a annulé cette réservation.', $texts[1]);

        $this->client->request('GET', '/admin/reservations/'.$reference);
        $this->assertSelectorTextContains('[data-history]:last-child', 'Logement fermé par la mairie');
        $this->assertSelectorNotExists('[name="reason"]');
        $this->assertStringContainsString('annulée dans l’administration par admin.', $this->client->getCrawler()->text());

        // Une seconde demande ne rembourse pas deux fois.
        $this->client->request('POST', '/admin/reservations/'.$reference.'/annuler', ['_csrf_token' => 'csrf-token', 'reason' => 'Encore']);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[role="alert"]', 'Cette action n’est plus possible.');
        $this->assertCount(1, FakeStripe::callsTo('POST /v1/refunds'));
    }

    public function testEveryStatusHasAPage(): void
    {
        foreach ($this->db()->fetchFirstColumn('SELECT DISTINCT ON (status) public_reference FROM bookings') as $reference) {
            $this->client->request('GET', '/admin/reservations/'.$reference);
            $this->assertResponseIsSuccessful();
        }
        $this->client->request('GET', '/admin/reservations/TM-000000000000');
        $this->assertResponseStatusCodeSame(404);
    }

    private function pay(Booking $booking): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $provider = self::getContainer()->get(PaymentAccounts::class)->getProvider();
        if (!self::getContainer()->get(PaymentAccounts::class)->find($booking->ownerProfile)) {
            $account = new OwnerPaymentAccount();
            $account->ownerProfile = $booking->ownerProfile;
            $account->provider = $provider;
            $account->providerAccountId = 'acct_admin';
            $em->persist($account);
        }
        $this->db()->executeStatement('DELETE FROM refunds WHERE payment_transaction_id IN (SELECT id FROM payment_transactions WHERE booking_id = ?)', [$booking->id]);
        $this->db()->executeStatement('DELETE FROM payment_transactions WHERE booking_id = ?', [$booking->id]);
        FakeStripe::$sessions['cs_0'] = ['id' => 'cs_0'];
        FakeStripe::pay('cs_0');
        $payment = new PaymentTransaction();
        $payment->publicReference = 'P-TEST';
        $payment->payerUser = $booking->guestUser;
        $payment->purpose = PaymentPurpose::Booking;
        $payment->booking = $booking;
        $payment->currency = $booking->currency;
        $payment->amountMinor = $booking->totalMinor;
        $payment->status = PaymentStatus::Succeeded;
        $payment->provider = $provider;
        $payment->providerTransactionId = 'cs_0';
        $payment->idempotencyKey = 'test';
        $em->persist($payment);
        $em->flush();
    }

    private function statusOf(string $reference): string
    {
        return $this->db()->fetchOne('SELECT status FROM bookings WHERE public_reference = ?', [$reference]);
    }

    private function db(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}

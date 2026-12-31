<?php

namespace App\Tests\Controller;

use App\Entity\Account\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class BookingReportTest extends WebTestCase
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
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->db()->executeStatement('DELETE FROM booking_reports');
        self::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testGuestReportsAProblemAndGetsAnAnswer(): void
    {
        [$reference, $guest] = $this->findBooking("b.status = 'confirmed'");
        $this->logIn($guest);
        $this->report($reference, 'inconnu', 'Un texte assez long.');
        $this->client->followRedirect();
        $this->report($reference, 'access', 'Court');
        $this->client->followRedirect();
        $this->assertSelectorExists('#signaler details[open] .form-error');
        $this->assertSelectorTextSame('#signaler textarea', 'Court');
        $this->assertSame([], $this->findDetails());

        $this->report($reference, 'access', '<b>Personne</b> ne répond à la porte.');
        // Un seul signalement ouvert par réservation.
        $this->report($reference, 'other', 'Encore une fois.');
        $this->assertSame(['<b>Personne</b> ne répond à la porte.'], $this->findDetails());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('#signaler', '<b>Personne</b> ne répond à la porte.');
        $this->assertSelectorTextContains('#signaler .form-success', 'Un modérateur va examiner votre signalement.');
        $this->assertSelectorNotExists('#signaler form');

        $id = $this->db()->fetchOne('SELECT id FROM booking_reports');
        $this->logInAdmin();
        $this->client->request('GET', '/admin/moderation');
        $this->assertSelectorCount(1, '[data-booking-report]');
        $this->decide($id, 'confirmer', ' ');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[role="alert"]', 'Écrivez une réponse au voyageur.');
        $this->assertSame('open', $this->db()->fetchOne('SELECT status FROM booking_reports'));
        $this->decide($id, 'confirmer', 'L’hôte vous attend <b>à 18 h</b>.');
        $this->client->followRedirect();
        $this->assertSame('upheld', $this->db()->fetchOne('SELECT status FROM booking_reports'));
        $this->decide($id, 'classer', 'Une autre réponse.');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[role="alert"]', 'déjà traité');
        $this->assertSelectorNotExists('[data-booking-report]');
        $this->client->request('GET', '/admin/reservations/'.$reference);
        $this->assertSelectorTextContains('[data-booking-report]', 'Problème confirmé');
        // Le signalement ne change pas l'état de la réservation.
        $this->assertSame('confirmed', $this->db()->fetchOne('SELECT status FROM bookings WHERE public_reference = ?', [$reference]));

        self::consumeQueuedMessages();
        $emails = self::getMailerMessages();
        $this->assertCount(1, $emails);
        $this->assertSame($guest, $emails[0]->getTo()[0]->getAddress());
        $this->assertStringContainsString('à 18 h', $emails[0]->getHtmlBody());
        $this->assertStringNotContainsString('<b>à 18 h</b>', $emails[0]->getHtmlBody());

        $this->logIn($guest);
        $this->client->request('GET', '/fr-fr/voyages/'.$reference);
        $this->assertSelectorTextContains('#signaler', 'L’hôte vous attend <b>à 18 h</b>.');
        $this->report($reference, 'payment', 'Un second problème.');
        $this->assertCount(2, $this->findDetails());
    }

    public function testOnlyTheGuestOfAConfirmedBookingReports(): void
    {
        [$reference] = $this->findBooking("b.status = 'confirmed'");
        [$pending, $guest] = $this->findBooking("b.status = 'awaiting_owner'");
        $this->client->request('POST', '/fr-fr/voyages/'.$reference.'/signaler', ['_csrf_token' => 'csrf-token', 'reason' => 'other', 'details' => 'Un texte assez long.']);
        $this->assertResponseRedirects();
        $this->assertStringEndsWith('/connexion', $this->client->getResponse()->headers->get('Location'));

        $stranger = $this->db()->fetchOne("SELECT email FROM users WHERE status = 'active' AND email_verified_at IS NOT NULL AND email LIKE ? AND email <> (SELECT u.email FROM bookings b JOIN users u ON u.id = b.guest_user_id WHERE b.public_reference = ?) LIMIT 1", ['%@visiteur.visiteur', $reference]);
        foreach ([[$stranger, $reference], [$guest, $pending]] as [$email, $target]) {
            $this->logIn($email);
            $this->client->request('POST', '/fr-fr/voyages/'.$target.'/signaler', ['_csrf_token' => 'csrf-token', 'reason' => 'other', 'details' => 'Un texte assez long.']);
            $this->assertResponseStatusCodeSame(404);
        }
        $this->client->request('GET', '/fr-fr/voyages/'.$pending);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('#signaler');
        $this->assertSame([], $this->findDetails());
    }

    /** @return array{string, string} référence et e-mail du voyageur */
    private function findBooking(string $condition): array
    {
        return $this->db()->fetchNumeric("SELECT b.public_reference, u.email FROM bookings b JOIN users u ON u.id = b.guest_user_id WHERE $condition ORDER BY b.public_reference LIMIT 1");
    }

    private function report(string $reference, string $reason, string $details): void
    {
        $this->client->request('POST', '/fr-fr/voyages/'.$reference.'/signaler', ['_csrf_token' => 'csrf-token', 'reason' => $reason, 'details' => $details]);
        $this->assertResponseRedirects('/fr-fr/voyages/'.$reference.'#signaler', 303);
    }

    private function decide(string $id, string $decision, string $answer): void
    {
        $this->client->request('POST', '/admin/moderation/reservation/'.$id.'/'.$decision, ['_csrf_token' => 'csrf-token', 'answer' => $answer]);
        $this->assertResponseRedirects('/admin/moderation', 303);
    }

    /** @return list<string> */
    private function findDetails(): array
    {
        return $this->db()->fetchFirstColumn('SELECT details FROM booking_reports ORDER BY id');
    }

    private function logIn(string $email): void
    {
        $this->client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]), 'main');
    }

    private function logInAdmin(): void
    {
        $this->client->loginUser(self::getContainer()->get('security.user.provider.concrete.admins')->loadUserByIdentifier('admin'), 'admin');
    }

    private function db(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}

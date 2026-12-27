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

final class MessageTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const GUEST = 'visiteur01@visiteur.visiteur';
    private const OTHER_GUEST = 'visiteur03@visiteur.visiteur';
    /** Établissement de DEMO-02-1. */
    private const OWNER = 'hote02@hote.hote';
    private const OTHER_OWNER = 'hote08@hote.hote';

    private KernelBrowser $client;

    public static function setUpBeforeClass(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('TRUNCATE users, organizations, locales, currencies, countries, listing_purposes, property_types, amenities, fee_types, roles, media_assets, provider_webhook_events CASCADE');
        (new CommandTester((new Application(self::$kernel))->find('doctrine:fixtures:load')))->execute(['--append' => true], ['interactive' => false]);
        self::ensureKernelShutdown();
    }

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->db()->executeStatement("DELETE FROM conversations WHERE listing_id = (SELECT id FROM listings WHERE public_reference = 'DEMO-02-1')");
        self::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testGuestAndHostTalk(): void
    {
        $this->logIn(self::GUEST);
        $this->client->request('GET', '/fr-fr/logement/DEMO-02-1');
        $this->client->clickLink('Contacter l’hôte');
        $this->send("Bonjour <b>Hélène</b>,\nle jardin est-il clos ?");
        $thread = $this->client->getResponse()->headers->get('Location');
        $this->assertMatchesRegularExpression('#^/fr-fr/messages/[0-9a-f-]{36}$#', $thread);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.bubble--mine', 'Bonjour <b>Hélène</b>');

        $this->assertSame(1, $this->countUnread(self::OWNER, '/fr-fr/hote/messages'));
        $this->client->request('GET', str_replace('/messages/', '/hote/messages/', $thread));
        $this->assertSelectorTextContains('.bubble:not(.bubble--mine)', 'le jardin est-il clos');
        $this->send('Oui, il est clos.');
        $this->assertResponseRedirects(str_replace('/messages/', '/hote/messages/', $thread));

        $this->assertSame(1, $this->countUnread(self::GUEST, '/fr-fr/messages'));
        $this->client->request('GET', $thread);
        $this->assertSelectorTextContains('.bubble:not(.bubble--mine)', 'Oui, il est clos.');
        $this->assertSame(0, $this->countUnread(self::GUEST, '/fr-fr/messages'));

        // Le bouton de l'annonce ouvre la conversation existante.
        $this->client->request('GET', '/fr-fr/messages/logement/DEMO-02-1');
        $this->assertResponseRedirects($thread);
    }

    /** Les dates sont enregistrées à la seconde : la lecture et la réponse peuvent tomber dans la même seconde. */
    public function testReplyInTheSameSecondAsTheReadIsUnread(): void
    {
        self::mockTime();
        $thread = $this->write(self::GUEST, '/fr-fr/messages/logement/DEMO-02-1');
        $this->write(self::OWNER, str_replace('/messages/', '/hote/messages/', $thread));
        $this->assertSame(1, $this->countUnread(self::GUEST, '/fr-fr/messages'));

        $this->client->request('GET', $thread);
        $this->assertSame(0, $this->countUnread(self::GUEST, '/fr-fr/messages'));
    }

    public function testConversationIsPrivate(): void
    {
        $thread = $this->write(self::GUEST, '/fr-fr/messages/logement/DEMO-02-1');
        $otherOwner = $this->db()->fetchOne("SELECT u.email FROM users u JOIN organization_members m ON m.user_id = u.id JOIN owner_profiles o ON o.organization_id = m.organization_id JOIN listings l ON l.owner_profile_id = o.id WHERE l.public_reference = 'DEMO-01-1'");
        foreach ([self::OTHER_GUEST => $thread, $otherOwner => str_replace('/messages/', '/hote/messages/', $thread)] as $email => $url) {
            $this->logIn($email);
            $this->client->request('GET', $url);
            $this->assertResponseStatusCodeSame(404);
            $this->client->request('POST', $url, ['_csrf_token' => 'csrf-token', 'body' => 'Intrus']);
            $this->assertResponseStatusCodeSame(404);
        }
        // L'hôte passe par son espace.
        $this->logIn(self::OWNER);
        $this->client->request('GET', $thread);
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/fr-fr/messages/logement/DEMO-02-1');
        $this->assertResponseRedirects('/fr-fr/hote/messages');
    }

    public function testOneEmailForSeveralUnreadMessages(): void
    {
        $thread = $this->write(self::GUEST, '/fr-fr/messages/logement/DEMO-02-1');
        $this->write(self::GUEST, $thread);
        self::consumeQueuedMessages();

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertEmailAddressContains($email, 'To', self::OWNER);
        $this->assertEmailSubjectContains($email, 'Nouveau message de Camille');
        $this->assertEmailHtmlBodyContains($email, str_replace('/messages/', '/hote/messages/', $thread));
        $this->assertEmailHtmlBodyNotContains($email, 'Texte privé');
    }

    public function testHostWritesAboutABooking(): void
    {
        $reference = $this->db()->fetchOne("SELECT b.public_reference FROM bookings b JOIN listings l ON l.id = b.listing_id JOIN users u ON u.id = b.guest_user_id WHERE l.public_reference = 'DEMO-02-2' AND u.email = ?", [self::GUEST]);
        $this->db()->executeStatement('DELETE FROM conversations');
        $this->write(self::OWNER, '/fr-fr/hote/messages/reservation/'.$reference);
        $this->assertSame(1, $this->countUnread(self::GUEST, '/fr-fr/messages'));

        // L'espace hôte est fermé aux voyageurs, et la réservation est cachée aux autres hôtes.
        foreach ([self::OTHER_GUEST => 403, self::OTHER_OWNER => 404] as $email => $status) {
            $this->logIn($email);
            $this->client->request('GET', '/fr-fr/hote/messages/reservation/'.$reference);
            $this->assertResponseStatusCodeSame($status);
        }
    }

    public function testTooManyMessagesAreRefused(): void
    {
        $url = '/fr-fr/messages/logement/DEMO-02-1';
        for ($i = 0; $i < 30; ++$i) {
            $this->write(self::GUEST, $url);
        }
        $this->client->request('POST', $url, ['_csrf_token' => 'csrf-token', 'body' => 'De trop']);
        $this->assertResponseStatusCodeSame(429);
    }

    /** @return string adresse de la conversation */
    private function write(string $email, string $url): string
    {
        $this->logIn($email);
        $this->client->request('POST', $url, ['_csrf_token' => 'csrf-token', 'body' => 'Texte privé']);
        $this->assertResponseStatusCodeSame(303);

        return $this->client->getResponse()->headers->get('Location');
    }

    /** Le bouton n'a qu'une icône. */
    private function send(string $body): void
    {
        $this->client->submit($this->client->getCrawler()->filter('.inbox__thread form')->form(['body' => $body]));
    }

    private function countUnread(string $email, string $url): int
    {
        $this->logIn($email);
        $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();

        return $this->client->getCrawler()->filter('.inbox__list .is-unread')->count();
    }

    private function logIn(string $email): void
    {
        $this->client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]), 'main');
    }

    private function db(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}

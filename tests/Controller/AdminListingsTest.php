<?php

namespace App\Tests\Controller;

use App\Entity\Account\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** DEMO-02-1 est en ligne, DEMO-10-1 attend une validation. */
final class AdminListingsTest extends WebTestCase
{
    private const OWNER = 'hote02@hote.hote';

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
        $this->db()->executeStatement("DELETE FROM audit_logs WHERE entity_type LIKE 'listing%'");
        $this->db()->executeStatement('DELETE FROM listing_reports');
        self::getContainer()->get('cache.rate_limiter')->clear();
        $this->db()->executeStatement("UPDATE listings SET status = 'published', deleted_at = NULL WHERE public_reference = 'DEMO-02-1'");
        $this->loginAdmin();
    }

    public function testSearchAndFilter(): void
    {
        $crawler = $this->client->request('GET', '/admin/annonces');
        $this->assertStringContainsString('À valider', $crawler->filter('[data-listing]')->first()->text());
        foreach (['demo-02-1' => 1, 'corvelune' => 2, 'sarlat' => null, '%' => 0] as $search => $count) {
            $this->client->request('GET', '/admin/annonces', ['q' => $search]);
            null === $count ? $this->assertSelectorExists('[data-listing="DEMO-02-1"]') : $this->assertSelectorCount($count, '[data-listing]');
        }
        $this->client->request('GET', '/admin/annonces', ['etat' => 'pending_review']);
        $this->assertSelectorCount($this->db()->fetchOne("SELECT COUNT(*) FROM listings WHERE status = 'pending_review'"), '[data-listing]');
        foreach ($this->db()->fetchFirstColumn('SELECT DISTINCT ON (status) public_reference FROM listings WHERE deleted_at IS NULL') as $reference) {
            $this->client->request('GET', '/admin/annonces/'.$reference);
            $this->assertResponseIsSuccessful();
        }
    }

    public function testRejectedListingComesBackToTheModerator(): void
    {
        $this->decide('DEMO-10-1', 'refuser');
        $this->assertSame('pending_review', $this->statusOf('DEMO-10-1'));
        $this->decide('DEMO-10-1', 'refuser', 'Photos floues');
        $this->assertSame('rejected', $this->statusOf('DEMO-10-1'));
        $this->assertSame(['Votre annonce est refusée'], $this->receivedSubjects());
        $this->assertEmailHtmlBodyContains($this->getMailerMessage(), 'Photos floues');

        $this->login('hote10@hote.hote');
        $this->client->request('GET', '/fr-fr/hote/annonces');
        $this->assertStringContainsString('Motif : Photos floues', $this->client->getCrawler()->text());
        $this->client->request('POST', '/fr-fr/hote/annonces/DEMO-10-1/publier', ['_csrf_token' => 'csrf-token']);
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.form-success', 'Votre annonce est envoyée. Un modérateur va la vérifier.');
        $this->assertSame('pending_review', $this->statusOf('DEMO-10-1'));

        $this->loginAdmin();
        $this->decide('DEMO-10-1', 'valider');
        $this->assertSame('published', $this->statusOf('DEMO-10-1'));
        $this->client->request('GET', '/fr-fr/logement/DEMO-10-1');
        $this->assertResponseIsSuccessful();
        // Un second clic ne fait rien.
        $this->decide('DEMO-10-1', 'refuser', 'Trop tard');
        $this->assertSame('published', $this->statusOf('DEMO-10-1'));
    }

    public function testOnlyTheModeratorEndsASuspension(): void
    {
        $this->decide('DEMO-02-1', 'suspendre', 'Adresse inexacte');
        $this->assertSame('suspended', $this->statusOf('DEMO-02-1'));
        $this->client->request('GET', '/fr-fr/logement/DEMO-02-1');
        $this->assertResponseStatusCodeSame(404);

        $this->login(self::OWNER);
        foreach (['publier', 'masquer'] as $action) {
            $this->client->request('POST', '/fr-fr/hote/annonces/DEMO-02-1/'.$action, ['_csrf_token' => 'csrf-token']);
            $this->assertSame('suspended', $this->statusOf('DEMO-02-1'));
        }

        // La suspension du compte et la correction du texte ne changent pas cette règle.
        $this->loginAdmin();
        $this->client->request('POST', '/admin/annonces/DEMO-02-1/texte', ['_csrf_token' => 'csrf-token', 'title' => 'Chambre Tilleul', 'description' => 'Une chambre calme.', 'reason' => 'Numéro de téléphone dans le texte']);
        $user = $this->db()->fetchOne('SELECT id FROM users WHERE email = ?', [self::OWNER]);
        foreach (['suspendre', 'reactiver'] as $action) {
            $this->client->request('POST', '/admin/apps/hote/'.$user.'/'.$action, ['_csrf_token' => 'csrf-token']);
        }
        $this->assertSame('suspended', $this->statusOf('DEMO-02-1'));

        $this->client->request('GET', '/admin/annonces/DEMO-02-1');
        $this->assertAnySelectorTextContains('h2', 'Chambre Tilleul');
        $this->assertSelectorCount(2, '[data-log]');
        $this->decide('DEMO-02-1', 'reactiver');
        $this->assertSame('published', $this->statusOf('DEMO-02-1'));
        $previous = json_decode($this->db()->fetchOne("SELECT metadata FROM audit_logs WHERE action = 'listing.text_edited'"), true)['previous'];
        $this->assertNotSame('Chambre Tilleul', $previous['title']);
    }

    public function testReportsAreDecidedByTheModerator(): void
    {
        $this->client->request('GET', '/fr-fr/logement/DEMO-02-1');
        $this->assertSelectorTextContains('.listing-report', 'Connectez-vous pour signaler cette annonce.');

        $this->login('visiteur01@visiteur.visiteur');
        $this->report('scam', 'Trop court');
        $this->report('inconnu', 'Un texte assez long.');
        $this->report('scam', 'Court');
        $this->client->followRedirect();
        $this->assertSelectorExists('.listing-report[open] .form-error');
        // Un voyageur a un seul signalement ouvert par annonce.
        $this->report('scam', 'Encore une fois.');
        $this->assertSame(['Trop court'], $this->db()->fetchFirstColumn('SELECT details FROM listing_reports'));

        $this->login('visiteur03@visiteur.visiteur');
        $this->report('misleading', '<b>Photos</b> d’un autre logement.');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.form-success', 'Un modérateur va examiner votre signalement.');

        $this->loginAdmin();
        $this->client->request('GET', '/admin/moderation');
        $this->assertSelectorCount(2, '[data-listing-report]');
        $this->assertAnySelectorTextContains('[data-listing-report]', '<b>Photos</b> d’un autre logement.');
        $first = $this->db()->fetchOne("SELECT id FROM listing_reports WHERE reason = 'scam'");
        $this->client->request('POST', '/admin/moderation/annonce/'.$first.'/classer', ['_csrf_token' => 'csrf-token', 'note' => 'Rien trouvé']);
        $this->assertSame('published', $this->statusOf('DEMO-02-1'));
        $this->client->request('GET', '/admin/annonces/DEMO-02-1');
        $this->assertSelectorCount(1, '[data-listing-report]');

        $this->decide('DEMO-02-1', 'suspendre', 'Photos d’un autre logement');
        $this->assertSame(['dismissed', 'upheld'], $this->db()->fetchFirstColumn('SELECT status FROM listing_reports ORDER BY status'));
        $this->client->request('POST', '/admin/moderation/annonce/'.$first.'/classer', ['_csrf_token' => 'csrf-token']);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[role="alert"]', 'déjà traité');

        self::consumeQueuedMessages();
        $emails = [];
        foreach (self::getMailerMessages() as $email) {
            $emails[$email->getTo()[0]->getAddress()] = html_entity_decode($email->getHtmlBody());
        }
        $this->assertCount(3, $emails);
        $this->assertStringContainsString('L’annonce reste en ligne.', $emails['visiteur01@visiteur.visiteur']);
        // Ce voyageur lit le site en italien.
        $this->assertStringContainsString('ha rimosso l’annuncio', $emails['visiteur03@visiteur.visiteur']);
        // L'hôte ne sait pas qui a signalé son annonce.
        $this->assertStringNotContainsString('Sofia', $emails[self::OWNER]);
    }

    public function testListingWithCurrentBookingsIsNotDeleted(): void
    {
        $busy = $this->db()->fetchOne("SELECT l.public_reference FROM listings l JOIN bookings b ON b.listing_id = l.id WHERE b.status = 'confirmed' LIMIT 1");
        $this->decide($busy, 'supprimer', 'Doublon');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[role="alert"]', 'réservations en cours');

        $free = $this->db()->fetchOne("SELECT public_reference FROM listings l WHERE status = 'published' AND NOT EXISTS (SELECT 1 FROM bookings b WHERE b.listing_id = l.id) ORDER BY 1 LIMIT 1");
        $this->decide($free, 'supprimer', 'Doublon');
        $this->assertResponseRedirects('/admin/annonces');
        foreach (['/fr-fr/logement/', '/admin/annonces/'] as $url) {
            $this->client->request('GET', $url.$free);
            $this->assertResponseStatusCodeSame(404);
        }
        $this->assertEquals(0, $this->db()->fetchOne('SELECT COUNT(*) FROM subscription_items i JOIN listings l ON l.id = i.listing_id WHERE l.public_reference = ? AND i.ended_at IS NULL', [$free]));
    }

    private function report(string $reason, string $details): void
    {
        $this->client->request('POST', '/fr-fr/logement/DEMO-02-1/signaler', ['_csrf_token' => 'csrf-token', 'reason' => $reason, 'details' => $details]);
        $this->assertResponseStatusCodeSame(303);
    }

    private function decide(string $reference, string $action, string $reason = ''): void
    {
        $this->client->request('POST', '/admin/annonces/'.$reference.'/'.$action, ['_csrf_token' => 'csrf-token', 'reason' => $reason]);
        $this->assertResponseStatusCodeSame(303);
    }

    private function statusOf(string $reference): string
    {
        return $this->db()->fetchOne('SELECT status FROM listings WHERE public_reference = ?', [$reference]);
    }

    /** @return list<string> */
    private function receivedSubjects(): array
    {
        self::consumeQueuedMessages();

        return array_map(static fn ($email): string => $email->getSubject(), self::getMailerMessages());
    }

    private function login(string $email): void
    {
        $this->client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]), 'main');
    }

    private function loginAdmin(): void
    {
        $this->client->loginUser(self::getContainer()->get('security.user.provider.concrete.admins')->loadUserByIdentifier('admin'), 'admin');
    }

    private function db(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}

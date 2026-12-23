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
use Symfony\Component\Mime\Email;

/** Section 6.4 du cahier des charges des établissements indépendants. Chaque test utilise un autre établissement de {@see EstablishmentFixtures}. */
final class DeclarationModerationTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const TRAVELER = 'camille.fontarel@example.com';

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

    public function testReportKeepsTheBadgeAndInformsTheOwner(): void
    {
        $this->client->request('GET', '/logement/DEMO-02-1');
        $this->assertSelectorTextContains('.independent-badge', 'Connectez-vous pour signaler une erreur.');

        $this->report(self::TRAVELER, 'DEMO-02-1', ['details' => 'https://www.airbnb.example/rooms/1']);
        $this->assertResponseRedirects('/logement/DEMO-02-1');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[role="status"]', 'un modérateur décide');
        $this->assertSelectorExists('.independent-badge');
        $this->assertSame('contested', $this->declarationStatus('maison-corvelune'));

        self::consumeQueuedMessages();
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertEmailAddressContains($email, 'To', 'maison-corvelune@example.com');
        $this->assertEmailSubjectContains($email, 'Signalement de votre déclaration');
        $this->assertEmailHtmlBodyContains($email, '/hote/etablissement');
        $this->assertEmailHtmlBodyNotContains($email, 'Camille');

        // Un deuxième envoi du même voyageur ne crée pas de deuxième tâche.
        $this->report(self::TRAVELER, 'DEMO-02-1', ['details' => 'https://www.airbnb.example/rooms/1']);
        $this->assertEquals(1, $this->countReports('DEMO-02-1'));
    }

    public function testOnlyAValidDeclarationCanBeReported(): void
    {
        $this->report(self::TRAVELER, 'DEMO-04-1');
        $this->assertResponseStatusCodeSame(404);

        $this->report(self::TRAVELER, 'DEMO-05-1', ['details' => 'javascript:alert(1)']);
        $this->assertResponseRedirects('/logement/DEMO-05-1');
        $this->assertEquals(0, $this->countReports('DEMO-05-1'));

        $this->client->getCookieJar()->clear();
        $this->client->request('POST', '/logement/DEMO-05-1/signaler', ['_csrf_token' => 'csrf-token']);
        $this->assertResponseRedirects('/connexion');
    }

    public function testOwnerAnswersAndModeratorKeepsTheDeclaration(): void
    {
        $this->report(self::TRAVELER, 'DEMO-06-1');
        $report = $this->reportId('DEMO-06-1');

        $this->login('port-azelin@example.com');
        $this->client->request('GET', '/hote/etablissement');
        $this->assertSelectorTextContains('.declaration-report', 'un voyageur indique');
        $this->client->request('POST', '/hote/signalement/'.$report.'/repondre', ['_csrf_token' => 'csrf-token', 'response' => 'Nos logements ne sont loués qu’en direct.']);
        $this->assertResponseRedirects('/hote/etablissement');
        $this->client->request('GET', '/hote/etablissement');
        $this->assertSelectorTextContains('.declaration-report', 'Réponse envoyée le');

        $this->loginModerator();
        $this->client->request('GET', '/admin/moderation');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('[data-report="'.$report.'"]', 'Nos logements ne sont loués qu’en direct.');
        $this->client->request('POST', '/admin/moderation/signalement/'.$report.'/maintenir', ['_csrf_token' => 'csrf-token', 'note' => 'Aucune annonce trouvée.']);
        $this->assertResponseRedirects('/admin/moderation');

        $this->assertSame('declared', $this->declarationStatus('port-azelin'));
        $this->assertSame('dismissed', $this->db()->fetchOne('SELECT status FROM moderation_reports WHERE id = ?', [$report]));
        $this->assertSame(
            ['moderation_report.created', 'moderation_report.answered', 'moderation_report.dismissed'],
            $this->db()->fetchFirstColumn('SELECT action FROM audit_logs WHERE entity_id = ? ORDER BY id', [$report]),
        );
        $this->assertSame('admin', $this->db()->fetchOne("SELECT metadata->>'moderator' FROM audit_logs WHERE entity_id = ? AND action = 'moderation_report.dismissed'", [$report]));

        self::consumeQueuedMessages();
        $this->assertSame(['Votre signalement a été examiné'], array_keys($this->findEmails(self::TRAVELER)));
        $this->assertEmailHtmlBodyContains($this->findEmails(self::TRAVELER)['Votre signalement a été examiné'], 'Le badge reste affiché');
        $this->assertContains('Votre déclaration est maintenue', array_keys($this->findEmails('port-azelin@example.com')));
    }

    public function testModeratorRejectsTheDeclaration(): void
    {
        $this->report(self::TRAVELER, 'DEMO-07-1');
        $this->report('owen.hartwell@example.com', 'DEMO-07-1');

        $this->loginModerator();
        $this->client->request('POST', '/admin/moderation/signalement/'.$this->reportId('DEMO-07-1').'/rejeter', ['_csrf_token' => 'csrf-token', 'note' => 'Annonce trouvée sur Booking.com.']);
        $this->assertResponseRedirects('/admin/moderation');

        $this->assertSame('rejected', $this->declarationStatus('ferme-haldebrouck'));
        $this->assertSame(['upheld'], $this->db()->fetchFirstColumn("SELECT DISTINCT r.status FROM moderation_reports r JOIN listings l ON l.id = r.listing_id WHERE l.public_reference = 'DEMO-07-1'"));
        $this->client->request('GET', '/logement/DEMO-07-1');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('.independent-badge');

        self::consumeQueuedMessages();
        $this->assertSame(['Votre signalement a été examiné'], array_keys($this->findEmails(self::TRAVELER)));
        $this->assertEmailHtmlBodyContains($this->findEmails(self::TRAVELER)['Votre signalement a été examiné'], 'Le badge n’est plus affiché');
        // Ce voyageur a choisi l'anglais.
        $this->assertSame(['Your report was reviewed'], array_keys($this->findEmails('owen.hartwell@example.com')));
        $this->assertContains('Votre déclaration a été rejetée', array_keys($this->findEmails('ferme-haldebrouck@example.com')));
    }

    public function testOwnerWaitsThreeMonthsAfterARejection(): void
    {
        $owner = $this->db()->fetchOne("SELECT id FROM owner_profiles WHERE slug = 'domaine-vaubrisane'");
        $this->db()->executeStatement("UPDATE owner_declarations SET status = 'rejected', rejected_at = NOW() - INTERVAL '1 day' WHERE owner_profile_id = ?", [$owner]);

        $this->login('domaine-vaubrisane@example.com');
        $this->client->request('GET', '/hote/etablissement');
        $this->assertSelectorNotExists('input[name="accept"]');
        $this->assertSelectorTextContains('.declaration', 'Vous pourrez déclarer à nouveau à partir du');
        $this->client->request('POST', '/hote/etablissement/'.$owner.'/declarer', ['_csrf_token' => 'csrf-token', 'accept' => '1']);
        $this->assertResponseRedirects('/hote/etablissement');
        $this->assertSame('rejected', $this->declarationStatus('domaine-vaubrisane'));

        self::mockTime(new \DateTimeImmutable('+3 months'));
        $this->client->request('POST', '/hote/etablissement/'.$owner.'/declarer', ['_csrf_token' => 'csrf-token', 'accept' => '1']);
        $this->assertSame('declared', $this->declarationStatus('domaine-vaubrisane'));
    }

    public function testModeratorRecordsTheManualSearch(): void
    {
        $declaration = $this->db()->fetchOne("SELECT d.id FROM owner_declarations d JOIN owner_profiles o ON o.id = d.owner_profile_id WHERE o.slug = 'trois-lanternes-bleues'");
        $this->loginModerator();
        $this->client->request('GET', '/admin/moderation');
        $this->assertSelectorExists('[data-declaration="'.$declaration.'"]');

        $this->client->request('POST', '/admin/moderation/declaration/'.$declaration.'/verifier', ['_csrf_token' => 'csrf-token', 'result' => 'not_found']);
        $this->assertResponseRedirects('/admin/moderation');
        $this->client->request('GET', '/admin/moderation');
        $this->assertSelectorNotExists('[data-declaration="'.$declaration.'"]');
        $this->assertSame(['not_found', 'declared'], array_values($this->db()->fetchAssociative('SELECT check_result, status FROM owner_declarations WHERE id = ? AND checked_at IS NOT NULL', [$declaration])));

        $this->client->request('POST', '/admin/moderation/declaration/'.$declaration.'/verifier', ['_csrf_token' => 'csrf-token', 'result' => 'found']);
        $this->assertSame('rejected', $this->declarationStatus('trois-lanternes-bleues'));
        $this->assertSame(
            ['owner_declaration.checked', 'owner_declaration.checked', 'owner_declaration.rejected'],
            $this->db()->fetchFirstColumn('SELECT action FROM audit_logs WHERE entity_id = ? ORDER BY id', [$declaration]),
        );
    }

    /** Les fixtures donnent à DEMO-03 un signalement en cours. */
    public function testWithdrawalClosesTheOpenReports(): void
    {
        $this->assertSame('contested', $this->declarationStatus('pre-tournelou'));
        $this->login('pre-tournelou@example.com');
        $this->client->request('POST', '/hote/etablissement/'.$this->db()->fetchOne("SELECT id FROM owner_profiles WHERE slug = 'pre-tournelou'").'/retirer', ['_csrf_token' => 'csrf-token']);

        $this->assertSame('withdrawn', $this->declarationStatus('pre-tournelou'));
        $this->assertSame(['closed'], $this->db()->fetchFirstColumn("SELECT DISTINCT r.status FROM moderation_reports r JOIN listings l ON l.id = r.listing_id WHERE l.public_reference LIKE 'DEMO-03-%'"));
    }

    private function report(string $email, string $listing, array $data = []): void
    {
        $this->login($email);
        $this->client->request('POST', '/logement/'.$listing.'/signaler', ['_csrf_token' => 'csrf-token'] + $data);
    }

    private function countReports(string $listing): int
    {
        return $this->db()->fetchOne('SELECT COUNT(*) FROM moderation_reports r JOIN listings l ON l.id = r.listing_id WHERE l.public_reference = ?', [$listing]);
    }

    private function reportId(string $listing): string
    {
        return $this->db()->fetchOne('SELECT r.id FROM moderation_reports r JOIN listings l ON l.id = r.listing_id WHERE l.public_reference = ? ORDER BY r.id LIMIT 1', [$listing]);
    }

    private function declarationStatus(string $slug): string
    {
        return $this->db()->fetchOne('SELECT d.status FROM owner_declarations d JOIN owner_profiles o ON o.id = d.owner_profile_id WHERE o.slug = ? ORDER BY d.id DESC LIMIT 1', [$slug]);
    }

    /** @return array<string, Email> e-mails reçus, indexés par objet */
    private function findEmails(string $to): array
    {
        $emails = [];
        foreach ($this->getMailerMessages() as $email) {
            if ($email instanceof Email && $to === $email->getTo()[0]->getAddress()) {
                $emails[$email->getSubject()] = $email;
            }
        }

        return $emails;
    }

    private function login(string $email): void
    {
        $this->client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]), 'main');
    }

    private function loginModerator(): void
    {
        $this->client->loginUser(self::getContainer()->get('security.user.provider.concrete.admins')->loadUserByIdentifier('admin'), 'admin');
    }

    private function db(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}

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

/**
 * Règle IND-3. Les déclarations de {@see EstablishmentFixtures} ont 2 mois : elles prennent fin dans 10 mois.
 * Les dates sont absolues, car mockTime() ajoute une durée relative à l'heure déjà simulée.
 */
final class DeclarationReminderTest extends WebTestCase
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

    public function testReminderIsSentOnceThirtyDaysBeforeTheEnd(): void
    {
        self::mockTime(new \DateTimeImmutable('+9 months -1 day'));
        $this->process();
        self::consumeQueuedMessages();
        $this->assertEmailCount(0);

        self::mockTime(new \DateTimeImmutable('+9 months +1 day'));
        $this->process();
        $reminded = (int) $this->db()->fetchOne("SELECT COUNT(*) FROM owner_declarations WHERE reminded_at IS NOT NULL AND status IN ('declared', 'contested')");
        $this->assertGreaterThan(1, $reminded);
        self::consumeQueuedMessages();
        // Un e-mail par gestionnaire : un établissement peut en avoir plusieurs.
        $sent = \count($this->getMailerMessages());
        $this->assertGreaterThanOrEqual($reminded, $sent);
        $email = $this->findEmail('maison-corvelune@example.com');
        $this->assertEmailSubjectContains($email, 'Votre déclaration arrive à échéance');
        $this->assertEmailHtmlBodyContains($email, '/hote/etablissement');

        $this->process();
        self::consumeQueuedMessages();
        $this->assertEmailCount($sent);
        $this->assertEquals($reminded, $this->db()->fetchOne("SELECT COUNT(*) FROM audit_logs WHERE action = 'owner_declaration.reminded'"));
    }

    public function testOwnerRenewsBeforeTheEnd(): void
    {
        $this->login('combe-orsaline@example.com');
        $this->client->request('GET', '/hote/etablissement');
        $this->assertSelectorNotExists('input[name="accept"]');

        self::mockTime(new \DateTimeImmutable('+9 months +1 day'));
        $this->process();
        $this->client->request('GET', '/hote/etablissement');
        $this->assertSelectorExists('input[name="accept"]:not([checked])');
        $this->assertSelectorTextContains('.declaration button[type="submit"]', 'Renouveler la déclaration');
        $before = $this->expiresAt('combe-orsaline');

        // Sans la case cochée, la déclaration n'est pas renouvelée.
        $this->client->request('POST', '/hote/etablissement/'.$this->ownerId('combe-orsaline').'/declarer', ['_csrf_token' => 'csrf-token']);
        $this->assertSame($before, $this->expiresAt('combe-orsaline'));

        $this->client->request('POST', '/hote/etablissement/'.$this->ownerId('combe-orsaline').'/declarer', ['_csrf_token' => 'csrf-token', 'accept' => '1']);
        $this->assertResponseRedirects('/hote/etablissement');
        $this->assertGreaterThan($before, $this->expiresAt('combe-orsaline'));
        $this->assertEquals(1, $this->db()->fetchOne("SELECT COUNT(*) FROM owner_declarations d JOIN owner_profiles o ON o.id = d.owner_profile_id WHERE o.slug = 'combe-orsaline' AND d.status = 'declared' AND d.reminded_at IS NULL"));
        $this->assertEquals(1, $this->db()->fetchOne("SELECT COUNT(*) FROM audit_logs WHERE action = 'owner_declaration.renewed'"));

        self::mockTime(new \DateTimeImmutable('+10 months +1 day'));
        $this->process();
        $this->client->request('GET', '/logement/DEMO-05-1');
        $this->assertSelectorExists('.independent-badge');
    }

    public function testDeclarationExpiresAndClosesItsReports(): void
    {
        self::mockTime(new \DateTimeImmutable('+10 months +1 day'));
        $this->process();

        $this->assertSame('expired', $this->db()->fetchOne("SELECT d.status FROM owner_declarations d JOIN owner_profiles o ON o.id = d.owner_profile_id WHERE o.slug = 'pre-tournelou' ORDER BY d.id DESC LIMIT 1"));
        $this->assertSame(['closed'], $this->db()->fetchFirstColumn("SELECT r.status FROM moderation_reports r JOIN listings l ON l.id = r.listing_id WHERE l.public_reference = 'DEMO-03-1'"));
        $this->assertGreaterThan(0, $this->db()->fetchOne("SELECT COUNT(*) FROM audit_logs WHERE action = 'owner_declaration.expired'"));

        $this->client->request('GET', '/logement/DEMO-03-1');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('.independent-badge');
    }

    private function process(): void
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('app:declarations:process'));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
    }

    private function findEmail(string $to): Email
    {
        foreach ($this->getMailerMessages() as $email) {
            if ($email instanceof Email && $to === $email->getTo()[0]->getAddress()) {
                return $email;
            }
        }
        $this->fail('Aucun e-mail pour '.$to.'.');
    }

    private function login(string $email): void
    {
        $this->client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]), 'main');
    }

    private function ownerId(string $slug): string
    {
        return $this->db()->fetchOne('SELECT id FROM owner_profiles WHERE slug = ?', [$slug]);
    }

    private function expiresAt(string $slug): string
    {
        return $this->db()->fetchOne("SELECT d.expires_at FROM owner_declarations d JOIN owner_profiles o ON o.id = d.owner_profile_id WHERE o.slug = ? AND d.status IN ('declared', 'contested')", [$slug]);
    }

    private function db(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}

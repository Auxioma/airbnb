<?php

namespace App\Tests\Controller;

use App\Entity\Account\OrganizationMember;
use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Enum\OrganizationRole;
use App\Service\HostListings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class AdminContactsTest extends WebTestCase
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
    }

    public function testEachAccountIsInOneListOnly(): void
    {
        $this->addMember('visiteur02@visiteur.visiteur', 'port-azelin', new \DateTimeImmutable('-1 month'));
        $this->loginAdmin();
        $professionals = $this->findEmails('/admin/apps/contacts');
        $travelers = $this->findEmails('/admin/apps/utilisateurs');

        $this->assertSame($professionals, $this->findEmails('/admin/apps/hote'));
        $this->assertContains('hote02@hote.hote', $professionals);
        // Son profil de propriétaire est refusé : il n'a pas le rôle d'hôte.
        $this->assertContains('visiteur06@visiteur.visiteur', $travelers);
        $this->assertContains('visiteur01@visiteur.visiteur', $travelers);
        // Ancien employé : il ne gère plus d'établissement.
        $this->assertContains('visiteur02@visiteur.visiteur', $travelers);

        $all = [...$professionals, ...$travelers];
        sort($all);
        $expected = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchFirstColumn('SELECT email FROM users');
        sort($expected);
        $this->assertSame($expected, $all);
    }

    public function testProfessionalRowAndMenu(): void
    {
        $this->loginAdmin();
        $crawler = $this->client->request('GET', '/admin/apps/contacts');
        $row = $crawler->filter('[data-contact="hote02@hote.hote"]')->text();
        $this->assertStringContainsString('Maison Corvelune', $row);
        $this->assertStringContainsString('+33 1 99 00 10 02', $row);
        $this->assertStringContainsString('Sarlat-la-Canéda, France', $row);

        $links = $crawler->filter('.sidebar a')->extract(['href']);
        $this->assertSame(['/admin/apps/hote', '/admin/apps/utilisateurs', '/admin/apps/contacts'], \array_slice($links, -3));
        // Les pages de démonstration du thème ne sont pas dans le menu.
        $this->assertSelectorNotExists('a[href="/admin/apps/chat"]');
        $this->assertSame([], array_diff($crawler->filter('.sidebar li a')->extract(['href']), $crawler->filter('.horizontal-menu a')->extract(['href'])));
    }

    public function testSuspendedAccountIsLoggedOutUntilItIsReactivated(): void
    {
        $db = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $email = 'visiteur01@visiteur.visiteur';
        $this->loginUser($email);
        $this->client->request('GET', '/fr-fr/voyages');
        $this->assertResponseIsSuccessful();

        $this->loginAdmin();
        $this->submitStatus('/admin/apps/utilisateurs', $email, 'Suspendre');
        $this->assertResponseRedirects('/admin/apps/utilisateurs');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[role="status"]', $email.' est suspendu');
        $this->assertSelectorTextContains('[data-contact="'.$email.'"]', 'Suspendu');
        $this->client->request('GET', '/fr-fr/voyages');
        $this->assertResponseRedirects('/fr-fr/connexion');

        $this->submitStatus('/admin/apps/utilisateurs', $email, 'Réactiver');
        $this->loginUser($email);
        $this->client->request('GET', '/fr-fr/voyages');
        $this->assertResponseIsSuccessful();

        $this->assertSame(
            ['user.suspended', 'user.reactivated'],
            $db->fetchFirstColumn("SELECT action FROM audit_logs a JOIN users u ON u.id = a.entity_id WHERE u.email = ? AND a.metadata->>'moderator' = 'admin' ORDER BY a.id", [$email]),
        );
    }

    public function testClosedAccountCannotBeReactivated(): void
    {
        $db = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $id = $db->fetchOne("SELECT id FROM users WHERE email = 'visiteur07@visiteur.visiteur'");
        $path = '/admin/apps/utilisateurs/'.$id.'/reactiver';
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->client->request('POST', $path, ['_csrf_token' => 'csrf-token']);
        $this->assertResponseRedirects('/admin/connexion');

        $this->loginAdmin();
        $crawler = $this->client->request('GET', '/admin/apps/utilisateurs');
        $this->assertCount(0, $crawler->filter('[data-contact="visiteur07@visiteur.visiteur"] form'));
        $this->client->request('POST', $path, ['_csrf_token' => 'csrf-token']);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[role="alert"]', 'Rien n’a été modifié');
        $this->assertSame('closed', $db->fetchOne('SELECT status FROM users WHERE id = ?', [$id]));
    }

    public function testAccountCanBeEdited(): void
    {
        $db = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $this->loginAdmin();
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $edit = function (string $email): void {
            $crawler = $this->client->request('GET', '/admin/apps/contacts');
            $this->client->click($crawler->filter('[data-contact="'.$email.'"]')->selectLink('Modifier')->link());
            $this->assertResponseIsSuccessful();
        };

        $edit('hote05@hote.hote');
        foreach ([['email' => 'visiteur01@visiteur.visiteur'], ['email' => 'faux'], ['email' => 'noe@yopmail.com'], ['firstname' => ' '], ['phone' => 'abc']] as $invalid) {
            $this->client->submitForm('Enregistrer', $invalid + ['firstname' => 'Noé', 'email' => 'hote05@hote.hote', 'phone' => '']);
            $this->assertResponseStatusCodeSame(422);
            $this->assertSelectorExists('[role="alert"]');
        }
        $this->assertEquals(1, $db->fetchOne("SELECT COUNT(*) FROM users WHERE email = 'hote05@hote.hote'"));

        $this->client->submitForm('Enregistrer', ['firstname' => 'Noémie', 'lastname' => 'Barthe', 'email' => 'Noemie@example.com', 'phone' => '+33 6 39 98 00 50']);
        $this->assertResponseRedirects('/admin/apps/contacts');
        $crawler = $this->client->followRedirect();
        $row = $crawler->filter('[data-contact="Noemie@example.com"]')->text();
        $this->assertStringContainsString('Noémie Barthe', $row);
        $this->assertStringContainsString('+33639980050', $row);

        // Sans téléphone personnel, la liste affiche celui de l'établissement.
        $edit('Noemie@example.com');
        $this->client->submitForm('Enregistrer', ['phone' => '']);
        $this->assertStringContainsString('+33 1 99 00 10 05', $this->client->followRedirect()->filter('[data-contact="Noemie@example.com"]')->text());

        $this->assertSame(
            ['["email", "first_name", "last_name", "phone"]', '["phone"]'],
            $db->fetchFirstColumn("SELECT a.metadata->>'fields' FROM audit_logs a JOIN users u ON u.id = a.entity_id WHERE u.email = 'Noemie@example.com' AND a.action = 'user.updated' ORDER BY a.id"),
        );
    }

    public function testActionsReturnToTheHostList(): void
    {
        $email = 'hote06@hote.hote';
        $this->loginAdmin();
        $this->submitStatus('/admin/apps/hote', $email, 'Suspendre');
        $this->assertResponseRedirects('/admin/apps/hote');
        $crawler = $this->client->followRedirect();
        $this->assertStringContainsString('Suspendu', $crawler->filter('[data-contact="'.$email.'"]')->text());

        $this->client->click($crawler->filter('[data-contact="'.$email.'"]')->selectLink('Modifier')->link());
        $this->client->submitForm('Enregistrer', ['lastname' => 'Cabrol']);
        $this->assertResponseRedirects('/admin/apps/hote');
    }

    public function testListingsArePausedWhileNoManagerIsActive(): void
    {
        $db = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $statuses = static fn (): array => $db->fetchAllKeyValue("SELECT public_reference, status FROM listings WHERE public_reference LIKE 'DEMO-01-%' OR public_reference LIKE 'DEMO-08-%' ORDER BY public_reference");
        // Une annonce suspendue pour une autre raison, et une autre masquée par l'hôte.
        $db->executeStatement("UPDATE listings SET status = 'suspended' WHERE public_reference = 'DEMO-01-2'");
        $db->executeStatement("UPDATE listings SET status = 'archived' WHERE public_reference = 'DEMO-01-3'");
        $this->addMember('visiteur03@visiteur.visiteur', 'trois-lanternes-bleues');
        $before = $statuses();
        $this->loginAdmin();

        // L'hôtel a deux gestionnaires : le premier suspendu, le second gère encore les annonces.
        $this->submitStatus('/admin/apps/hote', 'hote01@hote.hote', 'Suspendre');
        $this->assertSame($before, $statuses());

        $this->submitStatus('/admin/apps/hote', 'visiteur03@visiteur.visiteur', 'Suspendre');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[role="status"]', 'Annonces mises en pause : 1.');
        $this->assertSame(['DEMO-01-1' => 'suspended'] + $before, $statuses());
        $this->client->request('GET', '/fr-fr/logement/DEMO-01-1');
        $this->assertResponseStatusCodeSame(404);

        // Le retour d'un seul gestionnaire suffit.
        $this->submitStatus('/admin/apps/hote', 'hote01@hote.hote', 'Réactiver');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[role="status"]', 'Annonces remises en ligne : 1.');
        $this->assertSame($before, $statuses());
        $this->client->request('GET', '/fr-fr/logement/DEMO-01-1');
        $this->assertResponseIsSuccessful();
    }

    public function testListsAreForAdministratorsOnly(): void
    {
        foreach (['/admin/apps/contacts', '/admin/apps/hote', '/admin/apps/utilisateurs'] as $path) {
            $this->client->request('GET', $path);
            $this->assertResponseRedirects('/admin/connexion');
        }
    }

    /** @return list<string> */
    private function findEmails(string $path): array
    {
        $crawler = $this->client->request('GET', $path);
        $this->assertResponseIsSuccessful();

        return $crawler->filter('[data-contact]')->extract(['data-contact']);
    }

    private function addMember(string $email, string $owner, ?\DateTimeImmutable $revokedAt = null): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $member = new OrganizationMember();
        $member->user = $em->getRepository(User::class)->findOneBy(['email' => $email]);
        $member->organization = $em->getRepository(OwnerProfile::class)->findOneBy(['slug' => $owner])->organization;
        $member->role = OrganizationRole::Manager;
        $member->joinedAt = new \DateTimeImmutable('-1 year');
        $member->revokedAt = $revokedAt;
        $em->persist($member);
        if (!$revokedAt) {
            self::getContainer()->get(HostListings::class)->grantHostRole($member->user);
        }
        $em->flush();
    }

    private function submitStatus(string $path, string $email, string $button): void
    {
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $crawler = $this->client->request('GET', $path);
        $this->client->submit($crawler->filter('[data-contact="'.$email.'"]')->selectButton($button)->form());
    }

    private function loginUser(string $email): void
    {
        $this->client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]));
    }

    private function loginAdmin(): void
    {
        $this->client->loginUser(self::getContainer()->get('security.user.provider.concrete.admins')->loadUserByIdentifier('admin'), 'admin');
    }
}

<?php

namespace App\Tests\Controller;

use App\DataFixtures\EstablishmentFixtures;
use App\Entity\Account\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PrivacyTest extends WebTestCase
{
    private const GUEST = 'visiteur01@visiteur.visiteur';
    private const HOST = 'hote02@hote.hote';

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
        $this->db()->executeStatement('DELETE FROM privacy_requests');
        self::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testUserDownloadsOnlyTheirData(): void
    {
        $this->login(self::GUEST);
        $this->client->request('POST', '/fr-fr/profil/donnees/telecharger', ['_csrf_token' => 'csrf-token']);
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Disposition', 'attachment; filename="mes-donnees.json"');
        $json = $this->client->getResponse()->getContent();
        $data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        $this->assertSame([self::GUEST, 'Camille'], [$data['compte']['email'], $data['compte']['prenom']]);
        foreach (['reservations' => 'bookings WHERE guest_user_id', 'favoris' => 'user_favorites WHERE user_id', 'paiements' => 'payment_transactions WHERE payer_user_id'] as $part => $table) {
            $this->assertCount($this->db()->fetchOne("SELECT COUNT(*) FROM $table = ?", [$this->idOf(self::GUEST)]), $data[$part]);
        }
        $this->assertNotEmpty($data['reservations']);
        $this->assertStringNotContainsString('password', $json);
        $this->assertStringNotContainsString('@hote.hote', $json);
        $this->assertEquals(1, $this->db()->fetchOne("SELECT COUNT(*) FROM audit_logs WHERE action = 'user.data_exported'"));
    }

    public function testDeletionNeedsThePassword(): void
    {
        $this->login(self::GUEST);
        $this->request('deletion', password: 'mauvais');
        $this->assertSelectorTextSame('.form-error', 'Le mot de passe est incorrect.');
        $this->request('rectification', '');
        $this->assertSelectorTextSame('.form-error', 'Expliquez votre demande en 2000 caractères au maximum.');
        $this->request('deletion', password: EstablishmentFixtures::PASSWORD);
        $this->assertSelectorTextSame('.form-success', 'Votre demande est enregistrée.');
        $this->request('deletion', password: EstablishmentFixtures::PASSWORD);
        $this->assertSelectorTextSame('.form-error', 'Vous avez déjà une demande de ce type en cours.');
        $id = $this->db()->fetchOne('SELECT id FROM privacy_requests');

        $this->login('visiteur02@visiteur.visiteur');
        $this->client->request('POST', '/fr-fr/profil/donnees/demande/'.$id.'/annuler', ['_csrf_token' => 'csrf-token']);
        $this->assertResponseStatusCodeSame(404);
        $this->login(self::GUEST);
        $this->client->request('GET', '/fr-fr/profil/donnees');
        $this->client->submitForm('Annuler la demande');
        $this->assertSame('cancelled', $this->db()->fetchOne('SELECT status FROM privacy_requests'));
    }

    public function testModeratorAnswers(): void
    {
        $this->login(self::GUEST);
        $this->request('access', 'Combien de temps gardez-vous mes messages ?');
        $id = $this->db()->fetchOne('SELECT id FROM privacy_requests');
        $this->loginAdmin();
        $this->client->request('GET', '/admin/confidentialite');
        $this->assertSelectorTextContains('[data-privacy-request="'.self::GUEST.'"]', 'Combien de temps');
        $this->client->request('POST', '/admin/confidentialite/'.$id.'/effacer', ['_csrf_token' => 'csrf-token', 'confirm' => '1']);
        $this->assertSame('open', $this->db()->fetchOne('SELECT status FROM privacy_requests'));
        $this->client->request('POST', '/admin/confidentialite/'.$id.'/repondre', ['_csrf_token' => 'csrf-token', 'decision' => 'Trois ans.']);
        $this->assertSame('completed', $this->db()->fetchOne('SELECT status FROM privacy_requests'));
        self::consumeQueuedMessages();
        $this->assertEmailSubjectContains($this->getMailerMessage(), 'Votre demande a été traitée');
        $this->assertEmailHtmlBodyContains($this->getMailerMessage(), 'Trois ans.');
    }

    public function testErasedTravelerLeavesNoPersonalData(): void
    {
        $id = $this->mark(self::GUEST);
        $this->db()->executeStatement("UPDATE messages SET body = 'zzmarque message' WHERE sender_user_id = ?", [$id]);
        $this->db()->executeStatement("UPDATE bookings SET status = 'confirmed', confirmed_at = requested_at, cancelled_at = NULL, completed_at = NULL WHERE id = (SELECT id FROM bookings WHERE guest_user_id = ? AND status = 'completed' LIMIT 1)", [$id]);
        $this->login('zzmarque@example.com');
        $this->request('deletion', 'zzmarque raison', EstablishmentFixtures::PASSWORD);
        $request = $this->db()->fetchOne('SELECT id FROM privacy_requests');

        $this->loginAdmin();
        $this->client->request('GET', '/admin/confidentialite');
        $this->assertSelectorTextContains('[data-privacy-request]', 'Le voyageur a une réservation en cours.');
        $this->erase($request);
        $this->assertNotEmpty($this->findMark());

        $this->db()->executeStatement("UPDATE bookings SET status = 'completed', completed_at = NOW() WHERE guest_user_id = ? AND status IN ('pending', 'awaiting_owner', 'accepted', 'confirmed', 'disputed')", [$id]);
        $bookings = $this->db()->fetchOne('SELECT COUNT(*) FROM bookings');
        $reviews = $this->db()->fetchOne('SELECT COUNT(*) FROM reviews');
        $this->erase($request);
        $this->assertSame([], $this->findMark());
        $this->assertSame([$bookings, $reviews], [$this->db()->fetchOne('SELECT COUNT(*) FROM bookings'), $this->db()->fetchOne('SELECT COUNT(*) FROM reviews')]);
        $this->assertSame('closed', $this->db()->fetchOne('SELECT status FROM users WHERE id = ?', [$id]));
        self::consumeQueuedMessages();
        $emails = self::getMailerMessages();
        $this->assertSame(['zzmarque@example.com', 'Votre compte est supprimé'], [end($emails)->getTo()[0]->getAddress(), end($emails)->getSubject()]);

        // Les pages qui montrent encore ses réservations et ses avis fonctionnent.
        $booking = $this->db()->fetchOne('SELECT public_reference FROM bookings WHERE guest_user_id = ? LIMIT 1', [$id]);
        foreach (['/admin/reservations/'.$booking, '/admin/confidentialite', '/admin/apps/utilisateurs', '/fr-fr/logement/DEMO-01-1'] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseIsSuccessful($url);
        }
        $this->login(self::HOST);
        foreach (['/fr-fr/hote', '/fr-fr/hote/reservations', '/fr-fr/hote/messages'] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseIsSuccessful($url);
        }
    }

    public function testErasedHostLeavesTheSite(): void
    {
        $id = $this->mark(self::HOST);
        $owner = $this->db()->fetchOne('SELECT o.id FROM owner_profiles o JOIN organization_members m ON m.organization_id = o.organization_id WHERE m.user_id = ?', [$id]);
        $this->db()->executeStatement("UPDATE establishments SET contact_email = 'zzmarque@example.com', contact_phone = 'zzmarque', directions = 'zzmarque' WHERE owner_profile_id = ?", [$owner]);
        $this->db()->executeStatement("UPDATE addresses SET address_line_1 = 'zzmarque' WHERE id IN (SELECT address_id FROM properties WHERE owner_profile_id = ?)", [$owner]);
        $this->db()->executeStatement("UPDATE bookings SET status = 'expired' WHERE owner_profile_id = ? AND status IN ('pending', 'awaiting_owner', 'accepted', 'confirmed', 'disputed')", [$owner]);
        $file = self::getContainer()->getParameter('kernel.project_dir').'/public/uploads/listings/test-effacement.jpg';
        @mkdir(\dirname($file), 0777, true);
        touch($file);
        $asset = $this->db()->fetchOne("INSERT INTO media_assets (id, storage_provider, storage_key, mime_type, file_size, status, created_at) VALUES (gen_random_uuid(), 'local', 'uploads/listings/test-effacement.jpg', 'image/jpeg', 1, 'ready', NOW()) RETURNING id");
        $this->db()->executeStatement("INSERT INTO listing_media (id, listing_id, media_asset_id, sort_order, is_cover) SELECT gen_random_uuid(), id, ?, 99, false FROM listings WHERE public_reference = 'DEMO-02-1'", [$asset]);
        $this->login('zzmarque@example.com');
        $this->request('deletion', password: EstablishmentFixtures::PASSWORD);
        $this->loginAdmin();
        $this->erase($this->db()->fetchOne('SELECT id FROM privacy_requests'));

        $this->assertSame([], $this->findMark());
        $this->assertFileDoesNotExist($file);
        $this->client->request('GET', '/fr-fr/logement/DEMO-02-1');
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin/reservations?q=corvelune');
        $this->assertResponseIsSuccessful();
    }

    /** Met un texte reconnaissable dans les données personnelles. */
    private function mark(string $email): string
    {
        $id = $this->idOf($email);
        $this->db()->executeStatement("UPDATE users SET email = 'zzmarque@example.com', email_normalized = 'zzmarque@example.com', preferred_locale_id = NULL WHERE id = ?", [$id]);
        $this->db()->executeStatement("UPDATE user_profiles SET first_name = 'zzmarque', last_name = 'zzmarque', display_name = 'zzmarque', bio = 'zzmarque' WHERE user_id = ?", [$id]);
        $this->db()->executeStatement("UPDATE user_contact_methods SET value_normalized = 'zzmarque' WHERE user_id = ?", [$id]);
        $this->db()->executeStatement("UPDATE addresses SET address_line_1 = 'zzmarque' WHERE id IN (SELECT address_id FROM user_addresses WHERE user_id = ?)", [$id]);
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return $id;
    }

    /** @return list<string> colonnes de toute la base où le texte est encore présent */
    private function findMark(): array
    {
        $found = [];
        foreach ($this->db()->fetchAllAssociative("SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = 'public' AND data_type IN ('text', 'character varying', 'jsonb')") as ['table_name' => $table, 'column_name' => $column]) {
            if ($this->db()->fetchOne("SELECT 1 FROM \"$table\" WHERE \"$column\"::text ILIKE '%zzmarque%' LIMIT 1")) {
                $found[] = "$table.$column";
            }
        }

        return $found;
    }

    private function request(string $type, string $message = '', string $password = ''): void
    {
        $this->client->request('POST', '/fr-fr/profil/donnees/demande', ['_csrf_token' => 'csrf-token', 'type' => $type, 'message' => $message, 'password' => $password]);
        $this->assertResponseRedirects('/fr-fr/profil/donnees');
        $this->client->followRedirect();
    }

    private function erase(string $request): void
    {
        $this->client->request('POST', '/admin/confidentialite/'.$request.'/effacer', ['_csrf_token' => 'csrf-token', 'confirm' => '1']);
        $this->assertResponseRedirects('/admin/confidentialite');
    }

    private function idOf(string $email): string
    {
        return $this->db()->fetchOne('SELECT id FROM users WHERE email = ?', [$email]);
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

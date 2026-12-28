<?php

namespace App\Tests\Controller;

use App\Entity\Account\User;
use App\Entity\Account\UserProfile;
use App\Enum\UserStatus;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Parcours du propriétaire : section 7.3 du cahier des charges des établissements indépendants. */
final class HostEstablishmentTest extends WebTestCase
{
    private KernelBrowser $client;
    /** @var list<string> */
    private array $files = [];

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
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $user = new User();
        $user->email = uniqid('hote').'@example.com';
        $user->passwordHash = '';
        $user->status = UserStatus::Active;
        $user->profile = new UserProfile();
        $user->profile->user = $user;
        $user->profile->firstName = 'Inès';
        $em->persist($user);
        $em->flush();
        $this->client->loginUser($user, 'main');
    }

    protected function tearDown(): void
    {
        $public = self::getContainer()->getParameter('kernel.project_dir').'/public/';
        foreach ($this->db()->fetchFirstColumn("SELECT storage_key FROM media_assets WHERE storage_provider = 'local'") as $key) {
            @unlink($public.$key);
        }
        array_map('unlink', array_filter($this->files, 'is_file'));
        parent::tearDown();
    }

    public function testOwnerCreatesAnEstablishmentWithThreeUnitsAndOneAddress(): void
    {
        // Un visiteur n'a que ROLE_USER : seul le formulaire de création lui est ouvert.
        foreach (['/fr-fr/hote', '/de-de/hote/annonces', '/fr-fr/hote/messages', '/fr-fr/hote/etablissement'] as $path) {
            $this->client->request('GET', $path);
            $this->assertResponseStatusCodeSame(403);
        }
        $this->client->request('GET', '/fr-fr/');
        $this->assertSelectorTextSame('.site-header__host', 'Devenir hôte');
        $this->client->request('GET', '/fr-fr/devenir-hote');
        $this->client->clickLink('Ajouter un établissement');
        $this->assertResponseIsSuccessful();
        $id = $this->createEstablishment('Auberge du Test', [$this->photo(), $this->photo()]);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.establishment-head', '4 rue Inventée, 74000 Annecy, France');

        // Sans logement en ligne, l'administrateur est le seul à voir la page.
        $this->client->request('GET', '/fr-fr/etablissement/auberge-du-test');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorCount(2, '.gallery img');
        $text = $this->client->getCrawler()->filter('.establishment')->text();
        foreach (['Auberge du Test', 'Hôtel', 'français, italien', 'Petit-déjeuner', 'Animaux acceptés', 'Non-fumeur', '22:00', 'Pas de chaussures.', 'Près du lac.', '1998'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        foreach (['4 rue Inventée', '+33 1 99 00 10 11', 'RCS-TEST'] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }

        // Le formulaire d'un logement reprend l'adresse, les horaires et les équipements.
        $this->client->request('GET', '/fr-fr/hote/annonces/nouvelle?etablissement='.$id);
        $this->assertInputValueSame('street', '4 rue Inventée');
        $this->assertInputValueSame('checkin_time', '15:00');
        $this->assertCheckboxChecked('amenities[]');
        $form = $this->client->getCrawler()->selectButton('Publier l’annonce')->form(['space' => 'private_room', 'title' => 'Chambre 1', 'description' => 'Une chambre.', 'price' => '80']);
        $this->client->request('POST', $form->getUri(), $form->getPhpValues(), ['photos' => array_map(fn (): UploadedFile => $this->photo(), range(1, 6))]);
        $this->assertResponseRedirects('/fr-fr/hote/annonces');

        for ($i = 0; $i < 2; ++$i) {
            $reference = $this->db()->fetchOne("SELECT l.public_reference FROM listings l WHERE l.owner_profile_id = ? AND l.status = 'published'", [$id]);
            $this->client->request('POST', '/fr-fr/hote/annonces/'.$reference.'/dupliquer', ['_csrf_token' => 'csrf-token']);
            $this->assertResponseStatusCodeSame(303);
        }
        $this->assertEquals([3, 1], array_values($this->db()->fetchAssociative('SELECT COUNT(*) AS units, COUNT(DISTINCT address_id) AS addresses FROM properties WHERE owner_profile_id = ?', [$id])));

        $this->client->request('GET', '/fr-fr/deconnexion');
        self::ensureKernelShutdown();
        $visitor = self::createClient();
        $visitor->request('GET', '/fr-fr/etablissement/auberge-du-test');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorCount(1, '.listing-grid [data-listing]');
    }

    public function testAddressChangeAppliesToAllUnits(): void
    {
        $this->loginOwner();
        $id = $this->ownerId();
        $crawler = $this->client->request('GET', '/fr-fr/hote/etablissement/'.$id.'/modifier');
        $this->assertInputValueSame('street', '12 chemin de Corvelune');
        $this->client->submit($crawler->selectButton('Enregistrer')->form(['street' => '1 rua Inventada', 'postal' => '7000', 'city' => 'Évora', 'country' => 'PT']));
        $this->assertResponseRedirects('/fr-fr/hote/etablissement');
        $rows = $this->db()->fetchAllAssociative('SELECT DISTINCT a.address_line_1 AS street, c.iso2 AS country, cal.timezone_name AS zone FROM listings l JOIN properties p ON p.id = l.property_id JOIN addresses a ON a.id = p.address_id JOIN countries c ON c.id = l.country_id JOIN availability_calendars cal ON cal.listing_id = l.id WHERE l.owner_profile_id = ?', [$id]);
        $this->assertSame([['street' => '1 rua Inventada', 'country' => 'PT', 'zone' => 'Europe/Lisbon']], $rows);
        // L'adresse publique de la page ne change pas.
        $this->assertSame('maison-corvelune', $this->db()->fetchOne('SELECT slug FROM owner_profiles WHERE id = ?', [$id]));
    }

    public function testDuplicateKeepsThePricesAndItsOwnPhotos(): void
    {
        $this->loginOwner();
        $this->client->request('GET', '/fr-fr/hote/annonces');
        $this->client->submitForm('Dupliquer');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.form-success', 'dupliquée');
        $copy = $this->client->getRequest()->attributes->get('id');
        $prices = fn (string $reference): array => $this->db()->fetchAllAssociative('SELECT l.price_amount_minor, l.booking_mode, s.start_date, s.amount_minor, (SELECT COUNT(*) FROM listing_media m WHERE m.listing_id = l.id) AS photos, (SELECT COUNT(*) FROM listing_translations t WHERE t.listing_id = l.id) AS texts, (SELECT SUM(amount_minor) FROM listing_fees f WHERE f.listing_id = l.id) AS fees FROM listings l LEFT JOIN listing_seasonal_prices s ON s.listing_id = l.id WHERE l.public_reference = ? ORDER BY s.start_date', [$reference]);
        $this->assertNotEmpty($prices('DEMO-02-1'));
        $this->assertSame($prices('DEMO-02-1'), $prices($copy));
        $this->assertEquals(['draft', false, null], array_values($this->db()->fetchAssociative('SELECT status, is_verified, published_at FROM listings WHERE public_reference = ?', [$copy])));
    }

    public function testDeletingAPhotoOfTheCopyKeepsTheOriginal(): void
    {
        $id = $this->createEstablishment('Maison des Copies');
        $form = $this->client->request('GET', '/fr-fr/hote/annonces/nouvelle')->selectButton('Publier l’annonce')->form(['space' => 'private_room', 'title' => 'Chambre 1', 'description' => 'Une chambre.', 'price' => '80']);
        $this->client->request('POST', $form->getUri(), $form->getPhpValues(), ['photos' => array_map(fn (): UploadedFile => $this->photo(), range(1, 6))]);
        $reference = $this->db()->fetchOne('SELECT public_reference FROM listings WHERE owner_profile_id = ?', [$id]);
        $this->client->request('POST', '/fr-fr/hote/annonces/'.$reference.'/dupliquer', ['_csrf_token' => 'csrf-token']);
        $keys = $this->db()->fetchFirstColumn('SELECT a.storage_key FROM media_assets a JOIN listing_media m ON m.media_asset_id = a.id JOIN listings l ON l.id = m.listing_id WHERE l.owner_profile_id = ?', [$id]);
        $this->assertCount(12, array_unique($keys));
        foreach ($keys as $key) {
            $this->assertFileExists(self::getContainer()->getParameter('kernel.project_dir').'/public/'.$key);
        }
    }

    public function testPhotosAreReordered(): void
    {
        $id = $this->createEstablishment('Maison des Photos', [$this->photo(), $this->photo(), $this->photo()]);
        $media = fn (): array => $this->db()->fetchFirstColumn('SELECT m.id FROM establishment_media m JOIN establishments e ON e.id = m.establishment_id WHERE e.owner_profile_id = ? ORDER BY m.sort_order', [$id]);
        $order = [$media()[2], $media()[0], $media()[1]];
        $this->post('/fr-fr/hote/etablissement/'.$id.'/modifier', ['cover' => $order[0], 'order' => $order]);
        $this->assertSame($order, $media());
        [$first, $second, $third] = $media();
        $this->post('/fr-fr/hote/etablissement/'.$id.'/modifier', ['cover' => $third, 'removed' => [$first]]);
        $this->assertResponseRedirects('/fr-fr/hote/etablissement');
        $this->assertSame([$third, $second], $media());
        $this->assertEquals(2, $this->db()->fetchOne('SELECT COUNT(*) FROM media_assets WHERE created_by_id = (SELECT a.created_by_id FROM media_assets a JOIN establishment_media m ON m.media_asset_id = a.id WHERE m.id = ?)', [$second]));
    }

    public function testInvalidFormKeepsTheText(): void
    {
        $this->post('/fr-fr/hote/etablissement/nouveau', ['name' => 'Maison Fausse', 'city' => '', 'email' => 'faux', 'phone' => 'abc', 'website' => 'javascript:alert(1)', 'stars' => '9', 'type' => 'castle']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertInputValueSame('name', 'Maison Fausse');
        foreach (['city', 'email', 'phone', 'website', 'stars', 'type'] as $field) {
            $this->assertSelectorExists('#'.$field.'-error');
        }
        $this->assertEquals(0, $this->db()->fetchOne("SELECT COUNT(*) FROM organizations WHERE display_name = 'Maison Fausse'"));
    }

    public function testOtherUsersCannotSeeOrEditAnEstablishment(): void
    {
        $this->client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'hote01@hote.hote']), 'main');
        $this->client->request('GET', '/fr-fr/hote/etablissement/'.$this->ownerId().'/modifier');
        $this->assertResponseStatusCodeSame(404);
        $this->post('/fr-fr/hote/etablissement/'.$this->ownerId().'/modifier');
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/fr-fr/hote/annonces/DEMO-02-1/dupliquer', ['_csrf_token' => 'csrf-token']);
        $this->assertResponseStatusCodeSame(404);
        // DEMO-12 n'a pas d'annonce publiée.
        $this->client->request('GET', '/fr-fr/etablissement/auberge-rossignel');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testGuestGetsTheContactDetailsOnlyAfterConfirmation(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        foreach (['confirmed' => true, 'awaiting_owner' => false] as $status => $visible) {
            $row = $this->db()->fetchAssociative('SELECT b.public_reference AS reference, b.guest_user_id AS guest FROM bookings b WHERE b.status = ? LIMIT 1', [$status]);
            $this->client->loginUser($em->getRepository(User::class)->find($row['guest']), 'main');
            $this->client->request('GET', '/fr-fr/voyages/'.$row['reference']);
            $this->assertResponseIsSuccessful();
            $this->assertSame($visible, str_contains($this->client->getCrawler()->filter('.confirmation')->text(), '+33 1 99 00 10 '), $status);
        }
    }

    /** @param list<UploadedFile> $files */
    private function createEstablishment(string $name, array $files = []): string
    {
        $this->post('/fr-fr/hote/etablissement/nouveau', ['name' => $name], $files);
        $this->assertResponseRedirects('/fr-fr/hote/etablissement');

        return $this->db()->fetchOne('SELECT id FROM owner_profiles WHERE public_name = ?', [$name]);
    }

    /** @param list<UploadedFile> $files */
    private function post(string $url, array $data = [], array $files = []): void
    {
        $this->client->request('POST', $url, $data + [
            '_csrf_token' => 'csrf-token',
            'name' => 'Auberge du Test', 'type' => 'hotel', 'description' => 'Une auberge au bord de l’eau.', 'units' => '3', 'stars' => '2', 'year' => '1998',
            'street' => '4 rue Inventée', 'street2' => 'Bâtiment B', 'postal' => '74000', 'city' => 'Annecy', 'country' => 'FR', 'neighborhood' => 'Près du lac.', 'directions' => 'Gare à 10 minutes.',
            'email' => 'auberge@example.com', 'phone' => '+33 1 99 00 10 11', 'website' => 'https://example.com',
            'languages' => ['fr', 'it'], 'amenities' => ['wifi', 'breakfast'],
            'checkin_time' => '15:00', 'checkin_end' => '21:00', 'checkout_time' => '11:00',
            'children' => '1', 'pets' => '1', 'quiet_start' => '22:00', 'quiet_end' => '07:00', 'rules' => 'Pas de chaussures.',
            'legal_type' => 'company', 'legal_name' => 'Test SARL', 'registration' => 'RCS-TEST',
        ], ['photos' => $files]);
    }

    private function photo(): UploadedFile
    {
        $path = $this->files[] = tempnam(sys_get_temp_dir(), 'test');
        imagepng(imagecreatetruecolor(400, 300), $path);

        return new UploadedFile($path, 'photo.png', 'image/png', test: true);
    }

    private function loginOwner(): void
    {
        $this->client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'hote02@hote.hote']), 'main');
    }

    private function ownerId(): string
    {
        return $this->db()->fetchOne("SELECT id FROM owner_profiles WHERE slug = 'maison-corvelune'");
    }

    private function db(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}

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

final class HostListingTest extends WebTestCase
{
    private const OWNER = 'hote02@hote.hote';

    private KernelBrowser $client;
    /** @var list<string> */
    private array $files = [];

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

    public function testNewHostPublishesAListing(): void
    {
        $reference = $this->createListing(files: [$this->photo(2400, 1200), ...$this->photos(7)]);
        $this->assertResponseRedirects('/fr-fr/hote/annonces');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.host-listing', 'En ligne');
        $this->assertSelectorTextContains('.host-listing', 'Chalet des Essais');

        $this->client->request('GET', '/fr-fr/logement/'.$reference);
        $this->assertSelectorTextSame('h1', 'Chalet des Essais');
        $this->assertSelectorTextContains('.host', 'Inès');
        $this->assertSelectorTextNotContains('body', '12 rue Inventée');
        $this->assertSelectorCount(8, '.gallery img');
        $this->assertSelectorTextSame('.gallery__item:nth-child(6) .gallery__more', '+2');
        $this->client->request('GET', '/fr-fr/logements');
        $this->assertSelectorExists('[data-favorite="'.$reference.'"]');

        $photo = $this->db()->fetchAssociative('SELECT a.* FROM media_assets a JOIN listing_media m ON m.media_asset_id = a.id WHERE m.is_cover AND a.storage_provider = ?', ['local']);
        $this->assertSame([1920, 960], [(int) $photo['width'], (int) $photo['height']]);
        $file = self::getContainer()->getParameter('kernel.project_dir').'/public/'.$photo['storage_key'];
        $this->assertSame(\IMAGETYPE_JPEG, getimagesize($file)[2]);

        // 7 nuits au prix par semaine, 2 nuits au prix par nuit, et le ménage.
        $from = new \DateTimeImmutable('+40 days');
        $this->client->request('GET', '/fr-fr/logement/'.$reference.'/devis', ['arrivee' => $from->format('d/m/Y'), 'depart' => $from->modify('+9 days')->format('d/m/Y'), 'voyageurs' => 2]);
        $text = preg_replace('/\s+/u', ' ', $this->client->getCrawler()->text());
        foreach (['1 semaine x 600 €', '2 nuits x 100 €', 'Ménage40 €', 'Total840 €'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
    }

    public function testFormIsSplitIntoSteps(): void
    {
        $crawler = $this->client->request('GET', '/fr-fr/hote/annonces/nouvelle');
        $this->assertSelectorCount(18, '[data-step]');
        // Le pays, le mode de réservation et les compteurs ont déjà une valeur, le type de logement non.
        $this->assertSelectorExists('[name="mode"][value="request"][checked]');
        $this->assertSelectorNotExists('[name="type"][checked]');
        $this->assertInputValueSame('guests', '2');
        $this->assertNotEmpty($crawler->filter('[data-wizard]')->attr('data-wizard'));

        // Une erreur garde les choix et marque le champ de son étape.
        $this->createListing(['type' => 'inconnu', 'mode' => 'instant', 'guests' => '40']);
        $this->assertSelectorExists('[data-step] [name="type"][aria-invalid]');
        $this->assertSelectorExists('#guests[aria-invalid]');
        $this->assertSelectorExists('[name="mode"][value="instant"][checked]');
        $this->assertSelectorExists('[name="amenities[]"][value="pool"][checked]');

        // La page suivante supprime le brouillon du navigateur, une seule fois.
        $this->createListing(files: $this->photos(6));
        $this->client->followRedirect();
        $this->assertSelectorExists('[data-listing-created]');
        $this->client->request('GET', '/fr-fr/hote/annonces');
        $this->assertSelectorNotExists('[data-listing-created]');
    }

    public function testRulesAndSafetyAreShownToTheGuest(): void
    {
        $reference = $this->createListing(['space' => 'private_room', 'area' => '45', 'neighborhood' => 'Marché le samedi.', 'allowed' => ['pets', 'inconnu'], 'house_rules' => 'Pas de chaussures.', 'safety' => ['camera']], $this->photos(6));
        $page = fn (): string => $this->client->request('GET', '/fr-fr/logement/'.$reference)->filter('.listing-content')->text();
        $text = $page();
        foreach (['Chambre privée', '45 m²', 'Marché le samedi.', 'Animaux acceptés', 'Enfants non acceptés', 'Non-fumeur', 'Pas de chaussures.', 'Arrivée à partir de 15:00', 'Caméra de surveillance extérieure'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        $this->assertStringNotContainsString('Capteur de bruit', $text);

        // Le formulaire de modification reprend ces valeurs.
        $this->client->request('GET', '/fr-fr/hote/annonces/'.$reference);
        $this->client->submitForm('Enregistrer', ['area' => '']);
        $this->assertResponseRedirects('/fr-fr/hote/annonces');
        $this->assertSame(str_replace(' · 45 m²', '', $text), $page());

        $this->createListing(['space' => 'inconnu']);
        $this->assertSelectorExists('[data-step] [name="space"][aria-invalid]');
    }

    public function testAddressSearchIsOptional(): void
    {
        $url = '/fr-fr/adresse';
        $this->client->request('GET', '/fr-fr/hote/annonces/nouvelle');
        $this->assertSelectorNotExists('[data-address-search]');
        $this->client->request('POST', $url, ['_csrf_token' => 'csrf-token', 'text' => '1 rue du Lac']);
        $this->assertResponseStatusCodeSame(404);

        $key = $_ENV['GOOGLE_MAPS_API_KEY'];
        $_ENV['GOOGLE_MAPS_API_KEY'] = 'cle';
        try {
            $this->client->request('GET', '/fr-fr/hote/annonces/nouvelle');
            $this->assertSelectorExists('[data-address-search][data-url="'.$url.'"]');
            // Moins de trois lettres : Google n'est pas appelé.
            $this->client->request('POST', $url, ['_csrf_token' => 'csrf-token', 'text' => '1']);
            $this->assertSame('{"suggestions":[]}', $this->client->getResponse()->getContent());
            $this->client->request('POST', $url, ['_csrf_token' => 'csrf-token', 'latitude' => '91', 'longitude' => '0']);
            $this->assertSame('{"address":null}', $this->client->getResponse()->getContent());
        } finally {
            $_ENV['GOOGLE_MAPS_API_KEY'] = $key;
        }
    }

    public function testPriceIsInTheCurrencyOfTheCountry(): void
    {
        $this->addRate('CHF', '0.95');
        $crawler = $this->client->request('GET', '/fr-fr/hote/annonces/nouvelle');
        $this->assertSelectorTextSame('label[for="price"]', 'Prix par nuit (EUR)');
        $currencies = json_decode($crawler->filter('[data-currencies]')->attr('data-currencies'), true);
        $this->assertSame(['EUR', 'CHF'], [$currencies['FR'], $currencies['CH']]);

        $reference = $this->createListing(['country' => 'CH', 'city' => 'Genève', 'postal' => '1200'], $this->photos(6));
        $prices = fn (): array => $this->db()->fetchFirstColumn('SELECT c.code FROM listings l JOIN currencies c ON c.id = l.currency_id WHERE l.public_reference = :r UNION ALL SELECT c.code FROM listing_price_rules p JOIN listings l ON l.id = p.listing_id JOIN currencies c ON c.id = p.currency_id WHERE l.public_reference = :r UNION ALL SELECT c.code FROM listing_fees f JOIN listings l ON l.id = f.listing_id JOIN currencies c ON c.id = f.currency_id WHERE l.public_reference = :r', ['r' => $reference]);
        $this->assertSame(['CHF', 'CHF', 'CHF'], $prices());
        $this->client->request('GET', '/fr-fr/hote/annonces/'.$reference);
        $this->assertSelectorTextSame('label[for="price"]', 'Prix par nuit (CHF)');

        $this->post('/fr-fr/hote/annonces/'.$reference);
        $this->assertSame(['EUR', 'EUR', 'EUR'], $prices());
    }

    public function testSavedPriceKeepsItsCurrencyInTheSameCountry(): void
    {
        $reference = $this->createListing(['country' => 'CH'], $this->photos(6));
        // Annonce créée quand tous les prix étaient en euros.
        $this->db()->executeStatement("UPDATE listings SET currency_id = (SELECT id FROM currencies WHERE code = 'EUR') WHERE public_reference = ?", [$reference]);
        $this->post('/fr-fr/hote/annonces/'.$reference, ['country' => 'CH']);
        $this->assertSame('EUR', $this->db()->fetchOne('SELECT c.code FROM listings l JOIN currencies c ON c.id = l.currency_id WHERE l.public_reference = ?', [$reference]));
    }

    public function testPriceLimitsFollowTheExchangeRate(): void
    {
        $this->addRate('JPY', '170');
        $this->createListing(['country' => 'JP', 'price' => '100', 'week_price' => '', 'cleaning' => ''], [$this->photo()]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString('entre 2000 et 2000000', str_replace(["\u{202F}", "\u{A0}"], '', $this->client->getCrawler()->filter('#price-error')->text()));

        $reference = $this->createListing(['country' => 'JP', 'price' => '15000', 'week_price' => '90000', 'cleaning' => '5000'], $this->photos(6));
        $this->assertEquals(15000, $this->db()->fetchOne('SELECT price_amount_minor FROM listings WHERE public_reference = ?', [$reference]));
    }

    public function testHiddenListingIsNotPublic(): void
    {
        $reference = $this->createListing(files: $this->photos(6));
        $this->client->request('GET', '/fr-fr/hote/annonces');
        $this->client->submitForm('Masquer');
        $this->client->request('GET', '/fr-fr/logement/'.$reference);
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/fr-fr/hote/annonces');
        $this->client->submitForm('Publier');
        $this->client->request('GET', '/fr-fr/logement/'.$reference);
        $this->assertResponseIsSuccessful();
    }

    public function testInvalidFormKeepsTheText(): void
    {
        $this->createListing(['price' => '5', 'week_price' => '900', 'city' => '', 'minimum' => '8', 'maximum' => '3'], [$this->photo()]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextSame('#title', 'Chalet des Essais');
        foreach (['price', 'city', 'maximum'] as $field) {
            $this->assertSelectorExists('#'.$field.'-error');
        }
        $this->createListing(['week_price' => '700'], [$this->photo()]);
        $this->assertSelectorTextSame('#week_price-error', 'Indiquez un nombre entre 10 et 699.');
        $this->assertEquals(0, $this->db()->fetchOne("SELECT COUNT(*) FROM listings l JOIN owner_profiles o ON o.id = l.owner_profile_id JOIN users u ON u.id = o.user_id WHERE l.public_reference LIKE 'L-%' AND u.email = (SELECT MAX(email) FROM users WHERE email LIKE 'hote%')"));
    }

    public function testFileThatIsNotAPhotoIsRefused(): void
    {
        $path = $this->files[] = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, '<?php echo 1;');
        $reference = $this->createListing(files: [new UploadedFile($path, 'photo.jpg', 'image/jpeg', test: true)]);

        // L'annonce reste en brouillon, avec son texte.
        $this->assertResponseRedirects('/fr-fr/hote/annonces/'.$reference);
        $this->client->followRedirect();
        $this->assertAnySelectorTextSame('.form-error', 'Photo refusée : photo.jpg.');
        $this->assertAnySelectorTextSame('.form-error', 'Une annonce doit avoir au moins 6 photos.');
        $this->assertSame('draft', $this->db()->fetchOne('SELECT status FROM listings WHERE public_reference = ?', [$reference]));
        $this->client->request('GET', '/fr-fr/logement/'.$reference);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testListingNeedsSixPhotosToBePublished(): void
    {
        $reference = $this->createListing(files: $this->photos(5));
        $this->assertResponseRedirects('/fr-fr/hote/annonces/'.$reference);
        $status = fn (): string => $this->db()->fetchOne('SELECT status FROM listings WHERE public_reference = ?', [$reference]);
        $this->assertSame('draft', $status());

        $this->client->request('POST', '/fr-fr/hote/annonces/'.$reference.'/publier', ['_csrf_token' => 'csrf-token']);
        $this->client->followRedirect();
        $this->assertAnySelectorTextSame('.form-error', 'Une annonce doit avoir au moins 6 photos.');
        $this->assertSame('draft', $status());

        $this->post('/fr-fr/hote/annonces/'.$reference, [], $this->photos(1));
        $this->client->request('POST', '/fr-fr/hote/annonces/'.$reference.'/publier', ['_csrf_token' => 'csrf-token']);
        $this->assertSame('published', $status());
    }

    public function testListingHasTwentyPhotosAtMost(): void
    {
        $reference = $this->createListing(files: $this->photos(21));
        $this->client->followRedirect();
        $this->assertAnySelectorTextSame('.form-error', 'Photo refusée : photo.png.');
        $this->assertEquals(20, $this->db()->fetchOne('SELECT COUNT(*) FROM listing_media m JOIN listings l ON l.id = m.listing_id WHERE l.public_reference = ?', [$reference]));
    }

    public function testPhotosAreReplaced(): void
    {
        $reference = $this->createListing(files: $this->photos(7));
        $media = fn (): array => $this->db()->fetchAllAssociative('SELECT m.id, m.is_cover, a.storage_key FROM listing_media m JOIN media_assets a ON a.id = m.media_asset_id JOIN listings l ON l.id = m.listing_id WHERE l.public_reference = ? ORDER BY m.sort_order', [$reference]);
        $before = $media();
        [$first, $second] = $before;

        $this->post('/fr-fr/hote/annonces/'.$reference, ['cover' => $second['id'], 'removed' => [$first['id']], 'week_price' => '', 'cleaning' => '']);
        $this->assertResponseRedirects('/fr-fr/hote/annonces');
        $this->assertSame([array_replace($second, ['is_cover' => true]), ...\array_slice($before, 2)], $media());
        $public = self::getContainer()->getParameter('kernel.project_dir').'/public/';
        $this->assertFileDoesNotExist($public.$first['storage_key']);
        $this->assertFileExists($public.$second['storage_key']);
        $this->assertEquals(0, $this->db()->fetchOne('SELECT COUNT(*) FROM listing_price_rules r JOIN listings l ON l.id = r.listing_id WHERE l.public_reference = ?', [$reference]));

        // Il reste toujours 6 photos.
        $this->post('/fr-fr/hote/annonces/'.$reference, ['removed' => [$second['id']]]);
        $this->assertResponseRedirects('/fr-fr/hote/annonces/'.$reference);
        $this->client->followRedirect();
        $this->assertAnySelectorTextSame('.form-error', 'Une annonce doit avoir au moins 6 photos.');
        $this->assertCount(6, $media());
    }

    public function testPhotosAreReordered(): void
    {
        $reference = $this->createListing(files: $this->photos(7));
        $ids = fn (): array => $this->db()->fetchFirstColumn('SELECT m.id FROM listing_media m JOIN listings l ON l.id = m.listing_id WHERE l.public_reference = ? ORDER BY m.sort_order', [$reference]);
        $order = array_reverse($ids());
        $this->client->request('GET', '/fr-fr/hote/annonces/'.$reference);
        $this->assertSelectorCount(7, '[data-sortable] [name="order[]"]');

        // Un identifiant inconnu est ignoré, et une nouvelle photo se place à la fin.
        $this->post('/fr-fr/hote/annonces/'.$reference, ['order' => ['inconnu', ...$order], 'cover' => $order[0]], $this->photos(1));
        $this->assertSame($order, \array_slice($ids(), 0, 7));
        $this->assertCount(8, $ids());
        $this->assertSame($order[0], $this->db()->fetchOne('SELECT m.id FROM listing_media m JOIN listings l ON l.id = m.listing_id WHERE l.public_reference = ? AND m.is_cover', [$reference]));
    }

    public function testOwnerEditsOnlyTheirListings(): void
    {
        $this->client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'hote01@hote.hote']), 'main');
        $this->client->request('GET', '/fr-fr/hote/annonces/DEMO-02-1');
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/fr-fr/hote/annonces/DEMO-02-1/masquer', ['_csrf_token' => 'csrf-token']);
        $this->assertResponseStatusCodeSame(404);

        $this->client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => self::OWNER]), 'main');
        $this->client->request('GET', '/fr-fr/hote/annonces/DEMO-02-1');
        $this->client->submitForm('Enregistrer', ['city' => 'Domme', 'title' => 'Chambre Noyer']);
        $this->assertResponseRedirects('/fr-fr/hote/annonces');
        // L'autre logement du même établissement garde son adresse.
        $cities = $this->db()->fetchAllKeyValue("SELECT l.public_reference, c.canonical_name FROM listings l JOIN properties p ON p.id = l.property_id JOIN addresses a ON a.id = p.address_id JOIN cities c ON c.id = a.city_id WHERE l.public_reference LIKE 'DEMO-02-%' ORDER BY 1");
        $this->assertSame(['DEMO-02-1' => 'Domme', 'DEMO-02-2' => 'Sarlat-la-Canéda'], $cities);
        $this->assertSame('review_required', $this->db()->fetchOne("SELECT t.translation_status FROM listing_translations t JOIN listings l ON l.id = t.listing_id WHERE l.public_reference = 'DEMO-02-1' AND t.locale = 'en'"));
    }

    public function testNewListingWaitsForTheModerator(): void
    {
        $_SERVER['LISTING_REVIEW'] = '1';
        try {
            $reference = $this->createListing(files: $this->photos(6));
            $this->client->followRedirect();
            $this->assertSelectorTextSame('.form-success', 'Votre annonce est envoyée. Un modérateur va la vérifier.');
            $status = fn (): string => $this->db()->fetchOne('SELECT status FROM listings WHERE public_reference = ?', [$reference]);
            $this->assertSame('pending_review', $status());
            $this->client->request('GET', '/fr-fr/logement/'.$reference);
            $this->assertResponseStatusCodeSame(404);

            // Une annonce déjà acceptée revient en ligne sans nouvelle vérification.
            $this->db()->executeStatement("UPDATE listings SET status = 'published', published_at = NOW() WHERE public_reference = ?", [$reference]);
            foreach (['masquer', 'publier'] as $action) {
                $this->client->request('POST', '/fr-fr/hote/annonces/'.$reference.'/'.$action, ['_csrf_token' => 'csrf-token']);
            }
            $this->assertSame('published', $status());
        } finally {
            unset($_SERVER['LISTING_REVIEW']);
        }
    }

    public function testRegistrationNumberIsCheckedByAModerator(): void
    {
        $this->createListing(['registration' => 'abc!'], [$this->photo()]);
        $this->assertSelectorExists('#registration-error');
        $reference = $this->createListing(['registration' => ' 74010  000123-x4 '], $this->photos(6));
        $page = fn (): string => $this->client->request('GET', '/fr-fr/logement/'.$reference)->text();
        $this->assertStringContainsString('Numéro d’enregistrement : 74010 000123-X4', $page());
        // La copie est un autre logement : elle n'a pas de numéro.
        $this->client->request('POST', '/fr-fr/hote/annonces/'.$reference.'/dupliquer', ['_csrf_token' => 'csrf-token']);
        $this->client->followRedirect();
        $this->assertInputValueSame('registration', '');

        $id = $this->db()->fetchOne("SELECT id FROM registration_numbers WHERE number = '74010 000123-X4'");
        $decide = function (string $decision, string $number, string $reason = '') use ($id): void {
            $this->client->loginUser(self::getContainer()->get('security.user.provider.concrete.admins')->loadUserByIdentifier('admin'), 'admin');
            $this->client->request('POST', '/admin/moderation/enregistrement/'.$id.'/'.$decision, ['_csrf_token' => 'csrf-token', 'number' => $number, 'reason' => $reason]);
            $this->assertResponseRedirects('/admin/moderation');
        };
        $status = fn (): string => $this->db()->fetchOne('SELECT status FROM registration_numbers WHERE id = ?', [$id]);
        $this->client->loginUser(self::getContainer()->get('security.user.provider.concrete.admins')->loadUserByIdentifier('admin'), 'admin');
        $this->client->request('GET', '/admin/moderation');
        $this->assertSelectorTextContains('[data-registration="74010 000123-X4"]', $reference);
        // Le modérateur a lu un ancien numéro, puis oublie le motif.
        $decide('valider', '74010 AUTRE');
        $decide('refuser', '74010 000123-X4');
        $this->assertSame('declared', $status());
        $decide('refuser', '74010 000123-X4', 'Numéro inconnu');
        $this->assertSame('rejected', $status());
        self::consumeQueuedMessages();
        $this->assertEmailSubjectContains($this->getMailerMessage(), 'Numéro d’enregistrement refusé');
        $this->assertStringNotContainsString('74010 000123-X4', $page());

        $this->client->request('GET', '/fr-fr/hote/annonces/'.$reference);
        $this->assertStringContainsString('Numéro refusé : Numéro inconnu', $this->client->getCrawler()->text());
        $this->post('/fr-fr/hote/annonces/'.$reference, ['registration' => '74010 000999']);
        $this->assertSame('declared', $status());
        $decide('valider', '74010 000999');
        $this->assertSame('verified', $status());
        // Enregistrer l'annonce sans changer le numéro garde la vérification.
        $this->post('/fr-fr/hote/annonces/'.$reference, ['registration' => '74010 000999']);
        $this->assertSame('verified', $status());
    }

    /** @param list<UploadedFile> $files */
    private function createListing(array $data = [], array $files = []): string
    {
        $this->post('/fr-fr/hote/annonces/nouvelle', $data, $files);

        return (string) $this->db()->fetchOne("SELECT public_reference FROM listings WHERE public_reference LIKE 'L-%' ORDER BY created_at DESC, id DESC LIMIT 1");
    }

    /** @param list<UploadedFile> $files */
    private function post(string $url, array $data = [], array $files = []): void
    {
        $this->client->request('POST', $url, $data + [
            '_csrf_token' => 'csrf-token',
            'type' => 'house', 'space' => 'entire', 'title' => 'Chalet des Essais', 'description' => 'Un chalet en bois.',
            'street' => '12 rue Inventée', 'postal' => '74000', 'city' => 'Annecy', 'country' => 'FR',
            'guests' => '4', 'bedrooms' => '2', 'beds' => '3', 'baths' => '1', 'amenities' => ['wifi', 'pool'],
            'price' => '100', 'week_price' => '600', 'cleaning' => '40',
            'mode' => 'instant', 'minimum' => '2', 'maximum' => '30', 'checkin_time' => '15:00', 'checkout_time' => '11:00',
        ], ['photos' => $files]);
    }

    /** @return list<UploadedFile> */
    private function photos(int $count): array
    {
        return array_map(fn (): UploadedFile => $this->photo(300, 200), range(1, $count));
    }

    private function photo(int $width = 400, int $height = 300): UploadedFile
    {
        $path = $this->files[] = tempnam(sys_get_temp_dir(), 'test');
        imagepng(imagecreatetruecolor($width, $height), $path);

        return new UploadedFile($path, 'photo.png', 'image/png', test: true);
    }

    private function addRate(string $currency, string $rate): void
    {
        $this->db()->executeStatement("INSERT INTO exchange_rate_sources (id, code, name, is_active) VALUES (gen_random_uuid(), 'test', 'Test', TRUE) ON CONFLICT (code) DO NOTHING");
        $this->db()->executeStatement("INSERT INTO exchange_rates (id, base_currency_id, quote_currency_id, rate, source_id, rate_date, fetched_at, created_at) SELECT gen_random_uuid(), b.id, q.id, ?, s.id, CURRENT_DATE, NOW(), NOW() FROM currencies b, currencies q, exchange_rate_sources s WHERE b.code = 'EUR' AND q.code = ? AND s.code = 'test' ON CONFLICT DO NOTHING", [$rate, $currency]);
    }

    private function db(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}

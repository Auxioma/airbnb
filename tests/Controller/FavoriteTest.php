<?php

namespace App\Tests\Controller;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** DEMO-10-1 attend la modération. */
final class FavoriteTest extends WebTestCase
{
    private const USER = 'visiteur02@visiteur.visiteur';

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
        // Le jeton CSRF sans session est validé par l'origine de la requête.
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('DELETE FROM user_favorites');
    }

    public function testFavoritesAreSavedInTheAccount(): void
    {
        $this->logIn();
        // Le second envoi ne crée pas de doublon.
        for ($i = 0; $i < 2; ++$i) {
            $this->save(['ajouter' => ['DEMO-01-1', 'DEMO-02-1', 'DEMO-10-1', 'INCONNU']]);
            $this->assertResponseStatusCodeSame(204);
        }
        $this->assertSame(['DEMO-01-1', 'DEMO-02-1'], $this->readFavorites());
        $this->client->request('GET', '/fr-fr/favoris');
        $this->assertSelectorCount(2, '[data-favorites-page] [data-listing]');

        $this->save(['retirer' => 'DEMO-01-1']);
        $this->assertResponseStatusCodeSame(204);
        $this->assertSame(['DEMO-02-1'], $this->readFavorites());
    }

    public function testFavoritesOfAnotherAccountAreNotChanged(): void
    {
        $this->logIn();
        $this->save(['ajouter' => ['DEMO-01-1']]);
        $this->logIn('visiteur03@visiteur.visiteur');
        $this->assertSame([], $this->readFavorites());
        $this->save(['retirer' => 'DEMO-01-1']);

        $this->logIn();
        $this->assertSame(['DEMO-01-1'], $this->readFavorites());
    }

    public function testVisitorKeepsFavoritesInTheBrowser(): void
    {
        $this->client->request('GET', '/fr-fr/favoris');
        $this->assertSelectorNotExists('#favorites');
        $this->assertSelectorNotExists('[data-listing]');
        $this->client->request('GET', '/fr-fr/favoris?annonces=DEMO-02-1,DEMO-10-1,INCONNU,DEMO-01-1');
        $this->assertSame(['DEMO-02-1', 'DEMO-01-1'], $this->client->getCrawler()->filter('[data-favorites-page] [data-favorite]')->extract(['data-favorite']));
        $this->save(['ajouter' => ['DEMO-01-1']]);
        $this->assertResponseRedirects('/fr-fr/connexion');
    }

    public function testInvalidRequestsAreRejected(): void
    {
        $this->logIn();
        $this->save(['ajouter' => [['DEMO-01-1']]]);
        $this->assertResponseStatusCodeSame(400);
        $this->save(['ajouter' => array_fill(0, 201, 'DEMO-01-1')]);
        $this->assertResponseStatusCodeSame(400);
        $this->save(['ajouter' => ['DEMO-01-1']], ['HTTP_ORIGIN' => 'https://evil.test', 'HTTP_REFERER' => 'https://evil.test/']);
        $this->assertResponseStatusCodeSame(403);
        $this->assertSame([], $this->readFavorites());
    }

    private function logIn(string $email = self::USER): void
    {
        $this->client->loginUser(self::getContainer()->get(UserRepository::class)->findOneByEmail($email), 'main');
    }

    private function save(array $values, array $server = []): void
    {
        $this->client->request('POST', '/fr-fr/favoris', $values + ['_csrf_token' => 'csrf-token'], server: $server);
    }

    /** @return list<string> favoris que la page donne à app.js */
    private function readFavorites(): array
    {
        $this->client->request('GET', '/fr-fr/aide');

        return json_decode($this->client->getCrawler()->filter('#favorites')->text(), true)['references'];
    }
}

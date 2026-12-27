<?php

namespace App\Tests\Controller;

use App\Entity\Account\User;
use App\Enum\UserStatus;
use App\Repository\UserRepository;
use App\Service\LegalTerms;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;

final class AccountControllerTest extends WebTestCase
{
    private const PASSWORD = 'correct horse battery';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Le jeton CSRF sans session est validé par l'origine de la requête.
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('TRUNCATE users CASCADE');
        self::getContainer()->get('cache.global_clearer')->clearPool('cache.rate_limiter');
    }

    public function testRegistrationCreatesTheAccountAndLogsIn(): void
    {
        $this->register(' Ana@Example.com ');

        $this->assertResponseRedirects('/fr-fr/');
        $user = $this->findUser('ana@example.com');
        $this->assertSame(['Ana@Example.com', 'Ana', 'Diaz', UserStatus::Active], [$user->email, $user->profile->firstName, $user->profile->lastName, $user->status]);
        $this->assertTrue(password_verify(self::PASSWORD, $user->passwordHash));
        $this->assertNotNull($user->lastLoginAt);
        $this->client->request('GET', '/fr-fr/profil');
        $this->assertInputValueSame('email', 'Ana@Example.com');
    }

    public function testEmailCannotBeUsedTwice(): void
    {
        $this->register('ana@example.com');
        $this->client->restart();
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->register('ANA@example.com');

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextSame('.form-error', 'Un compte utilise déjà cette adresse e-mail.');
    }

    public function testShortPasswordIsRejected(): void
    {
        $this->register('ana@example.com', 'court');

        $this->assertResponseStatusCodeSame(422);
        $this->assertNull($this->findUser('ana@example.com'));
    }

    public function testLoginOpensTheRequestedPageInTheSameLanguage(): void
    {
        $this->createAccount();
        $this->client->request('GET', '/de-de/voyages');
        $this->assertResponseRedirects('/de-de/connexion');
        $this->login('/de-de/connexion', 'mauvais');
        $this->assertResponseRedirects('/de-de/connexion');
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.form-error', 'Fehlerhafte Zugangsdaten.');

        $this->login('/de-de/connexion', self::PASSWORD, 'ANA@example.com');
        $this->assertResponseRedirects('http://localhost/de-de/voyages');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    #[DataProvider('provideExternalTargets')]
    public function testExternalTargetIsIgnored(string $target): void
    {
        $this->createAccount();
        $this->client->request('GET', '/fr-fr/connexion?vers='.rawurlencode($target));
        $this->login('/fr-fr/connexion', self::PASSWORD);

        $this->assertResponseRedirects('/fr-fr/');
    }

    public static function provideExternalTargets(): iterable
    {
        yield ['https://evil.test'];
        yield ['//evil.test'];
        yield ['/\evil.test'];
    }

    public function testInternalTargetIsKeptAfterRegistration(): void
    {
        $this->register('ana@example.com', url: '/fr-fr/inscription?vers=/fr-fr/devenir-hote');

        $this->assertResponseRedirects('/fr-fr/devenir-hote');
    }

    /** À retirer quand app.legal_approved passe à true. */
    public function testDraftTermsAreNotAccepted(): void
    {
        $this->client->request('GET', '/fr-fr/inscription');
        $this->assertSelectorNotExists('[name="terms"]');
    }

    public function testTermsAreAcceptedOnceTheyAreApproved(): void
    {
        // Le remplacement du service dure tant que le noyau ne redémarre pas.
        $this->client->disableReboot();
        self::getContainer()->set(LegalTerms::class, new LegalTerms(new MockClock('2027-02-01 10:00 UTC'), true, '2027-01'));
        $this->client->request('GET', '/fr-fr/inscription');
        $this->assertSelectorExists('[name="terms"]:not([checked])');
        $data = ['_csrf_token' => 'csrf-token', 'firstname' => 'Ana', 'lastname' => 'Diaz', 'email' => 'ana@example.com', 'password' => self::PASSWORD];
        $this->client->request('POST', '/fr-fr/inscription', $data);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextSame('.form-error', 'Acceptez les conditions d’utilisation pour créer un compte.');
        $this->client->request('POST', '/fr-fr/inscription', $data + ['terms' => '1']);
        $this->assertResponseRedirects('/fr-fr/');
        $acceptance = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAssociative('SELECT a.version, a.accepted_at FROM terms_acceptances a JOIN users u ON u.id = a.user_id WHERE u.email = ?', ['ana@example.com']);
        $this->assertSame('2027-01', $acceptance['version']);
        $this->assertEquals(new \DateTimeImmutable('2027-02-01 10:00 UTC'), new \DateTimeImmutable($acceptance['accepted_at']));
    }

    public function testLoginIsThrottled(): void
    {
        $this->createAccount();
        for ($i = 0; $i < 6; ++$i) {
            $this->login('/fr-fr/connexion', 'mauvais');
        }
        $this->login('/fr-fr/connexion', self::PASSWORD);

        $this->assertResponseRedirects('/fr-fr/connexion');
    }

    public function testSuspensionEndsTheSession(): void
    {
        $user = $this->createAccount();
        $this->client->loginUser($user, 'main');
        $this->client->request('GET', '/fr-fr/voyages');
        $this->assertResponseIsSuccessful();

        $this->findUser('ana@example.com')->status = UserStatus::Suspended;
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->request('GET', '/fr-fr/voyages');
        $this->assertResponseRedirects('/fr-fr/connexion');
        $this->login('/fr-fr/connexion', self::PASSWORD);
        $this->assertResponseRedirects('/fr-fr/connexion');
    }

    public function testProfileIsSaved(): void
    {
        $this->createAccount();
        $this->login('/fr-fr/connexion', self::PASSWORD);
        $this->client->request('GET', '/fr-fr/profil');
        $this->client->submitForm('Enregistrer', ['firstname' => 'Anna', 'lastname' => '', 'email' => 'anna@example.com']);
        $this->assertResponseRedirects('/fr-fr/profil');
        $this->client->followRedirect();

        $this->assertSelectorTextSame('.profile__card h2', 'Anna');
        $this->assertNull($this->findUser('anna@example.com')->profile->lastName);
        $this->assertNull($this->findUser('ana@example.com'));
    }

    public function testFormFromAnotherSiteIsRejected(): void
    {
        $this->createAccount();
        $this->login('/fr-fr/connexion', self::PASSWORD);
        $this->client->request('POST', '/fr-fr/profil', ['firstname' => 'X', 'email' => 'x@example.com', '_csrf_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'https://evil.test', 'HTTP_REFERER' => 'https://evil.test/']);

        $this->assertResponseStatusCodeSame(403);
        $this->assertNotNull($this->findUser('ana@example.com'));
        $this->assertNull($this->findUser('x@example.com'));
    }

    public function testLogout(): void
    {
        $this->createAccount();
        $this->login('/fr-fr/connexion', self::PASSWORD);
        $this->client->request('GET', '/fr-fr/profil');
        $this->client->submit($this->client->getCrawler()->filter('.profile__links form')->form());
        $this->assertResponseRedirects('/fr-fr/');
        $this->client->request('GET', '/fr-fr/profil');

        $this->assertResponseRedirects('/fr-fr/connexion');
    }

    public function testAccountDoesNotOpenTheAdministration(): void
    {
        $this->createAccount();
        $this->login('/fr-fr/connexion', self::PASSWORD);
        $this->client->request('GET', '/admin');

        $this->assertResponseRedirects('/admin/connexion');
    }

    private function register(string $email, string $password = self::PASSWORD, string $url = '/fr-fr/inscription'): void
    {
        $this->client->request('GET', $url);
        $this->client->submit($this->client->getCrawler()->filter('.auth__card form')->form([
            'firstname' => 'Ana',
            'lastname' => 'Diaz',
            'email' => $email,
            'password' => $password,
        ]));
    }

    private function createAccount(): User
    {
        $this->register('ana@example.com');
        $this->client->getCookieJar()->clear();

        return $this->findUser('ana@example.com');
    }

    private function login(string $url, string $password, string $email = 'ana@example.com'): void
    {
        $this->client->request('GET', $url);
        $this->client->submit($this->client->getCrawler()->filter('.auth__card form')->form(['email' => $email, 'password' => $password]));
    }

    private function findUser(string $email): ?User
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(UserRepository::class)->findOneByEmail($email);
    }
}

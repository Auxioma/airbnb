<?php

namespace App\Tests\Controller;

use App\Entity\Account\User;
use App\Entity\Account\UserProfile;
use App\Enum\UserStatus;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class PasswordControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const OLD = 'correct horse battery';
    private const NEW = 'nouveau mot de passe';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Le jeton CSRF sans session est validé par l'origine de la requête.
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('TRUNCATE users CASCADE');
        self::getContainer()->get('cache.global_clearer')->clearPool('cache.rate_limiter');
        $user = new User();
        $user->email = 'ana@example.com';
        $user->passwordHash = password_hash(self::OLD, \PASSWORD_BCRYPT, ['cost' => 4]);
        $user->status = UserStatus::Active;
        $user->profile = new UserProfile();
        $user->profile->user = $user;
        $user->profile->firstName = 'Ana';
        $em->persist($user);
        $em->flush();
    }

    public function testForgottenPasswordIsReplacedAndLogsIn(): void
    {
        $this->client->request('GET', '/fr-fr/connexion');
        $this->client->clickLink('Mot de passe oublié ?');
        $this->client->submitForm('Recevoir un code', ['email' => ' ANA@example.com ']);
        $this->assertResponseRedirects('/fr-fr/mot-de-passe-oublie/verification');
        $code = $this->readCode();
        $this->client->followRedirect();

        // Un mot de passe trop court ne compte pas comme un essai du code.
        for ($i = 0; $i < 6; ++$i) {
            $this->reset($code, 'court');
            $this->assertResponseStatusCodeSame(422);
            $this->assertSelectorTextSame('.form-error', '8 caractères minimum.');
        }
        $this->reset('00000000');
        $this->assertSelectorTextSame('.form-error', 'Ce code n’est pas valable.');
        $this->assertPasswordIs(self::OLD);

        $this->client->submitForm('Modifier le mot de passe', ['code' => $code, 'password' => self::NEW]);
        $this->assertResponseRedirects('/fr-fr/');
        $this->assertPasswordIs(self::NEW);
        $this->assertNotNull($this->findUser()->emailVerifiedAt);
        $this->client->request('GET', '/fr-fr/profil');
        $this->assertResponseIsSuccessful();
    }

    public function testCodeIsUsedOnce(): void
    {
        $this->requestCode('ana@example.com');
        $code = $this->readCode();
        $this->reset($code);
        $this->client->request('POST', '/fr-fr/deconnexion', ['_csrf_token' => 'csrf-token']);
        $this->reset($code, 'encore un autre');

        $this->assertResponseRedirects('/fr-fr/mot-de-passe-oublie');
        $this->assertPasswordIs(self::NEW);
    }

    public function testUnknownAddressGetsTheSameAnswerWithoutEmail(): void
    {
        $this->requestCode('inconnu@example.com');
        $this->assertResponseRedirects('/fr-fr/mot-de-passe-oublie/verification');
        $this->assertEmailCount(0);
        $this->reset('ABCD2345');
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextSame('.form-error', 'Ce code n’est pas valable.');
    }

    public function testSuspendedAccountGetsNoCode(): void
    {
        $this->suspend();
        $this->requestCode('ana@example.com');

        $this->assertResponseRedirects('/fr-fr/mot-de-passe-oublie/verification');
        $this->assertEmailCount(0);
    }

    public function testAccountSuspendedAfterTheCodeKeepsItsPassword(): void
    {
        $this->requestCode('ana@example.com');
        $code = $this->readCode();
        $this->suspend();
        $this->reset($code);

        $this->assertResponseRedirects('/fr-fr/connexion');
        $this->assertPasswordIs(self::OLD);
    }

    public function testCodeExpires(): void
    {
        $clock = self::mockTime('2026-12-28 10:00 UTC');
        $this->requestCode('ana@example.com');
        $code = $this->readCode();
        $clock->sleep(15 * 60);
        $this->reset($code);

        $this->assertSelectorTextSame('.form-error', 'Ce code a expiré. Demandez un nouveau code.');
        $this->assertPasswordIs(self::OLD);
    }

    public function testNumberOfCodesIsTheSameForAnUnknownAddress(): void
    {
        foreach (['ana@example.com', 'inconnu@example.com'] as $email) {
            $this->requestCode($email);
            for ($i = 0; $i < 4; ++$i) {
                $this->client->request('POST', '/fr-fr/mot-de-passe-oublie/code', ['_csrf_token' => 'csrf-token']);
                $this->assertResponseRedirects('/fr-fr/mot-de-passe-oublie/verification');
            }
            $this->client->request('POST', '/fr-fr/mot-de-passe-oublie/code', ['_csrf_token' => 'csrf-token']);
            $this->assertResponseStatusCodeSame(422);
            $this->assertSelectorTextSame('.form-error', 'Trop de codes demandés. Réessayez dans une heure.');
        }
    }

    public function testResetEndsTheOtherSessions(): void
    {
        $this->client->loginUser($this->findUser(), 'main');
        $this->client->request('GET', '/fr-fr/profil');
        $this->assertResponseIsSuccessful();
        $cookies = $this->client->getCookieJar()->all();
        $this->client->getCookieJar()->clear();

        $this->requestCode('ana@example.com');
        $this->reset($this->readCode());
        $this->client->getCookieJar()->clear();
        array_map($this->client->getCookieJar()->set(...), $cookies);
        $this->client->request('GET', '/fr-fr/profil');

        $this->assertResponseRedirects('/fr-fr/connexion');
    }

    public function testPasswordIsChangedFromTheProfile(): void
    {
        $this->client->loginUser($this->findUser(), 'main');
        $this->change('mauvais', self::NEW);
        $this->assertSelectorTextSame('.form-error', 'Le mot de passe est incorrect.');
        $this->change(self::OLD, 'court');
        $this->assertSelectorTextSame('.form-error', '8 caractères minimum.');
        $this->assertPasswordIs(self::OLD);

        $this->change(self::OLD, self::NEW);
        $this->assertSelectorTextSame('.form-success', 'Votre mot de passe est modifié.');
        $this->assertPasswordIs(self::NEW);
        // La session de l'appareil utilisé reste ouverte.
        $this->client->request('GET', '/fr-fr/profil');
        $this->assertResponseIsSuccessful();
    }

    public function testCurrentPasswordCannotBeGuessed(): void
    {
        $this->client->loginUser($this->findUser(), 'main');
        for ($i = 0; $i < 10; ++$i) {
            $this->change('mauvais', self::NEW);
        }
        $this->change(self::OLD, self::NEW);

        $this->assertSelectorTextSame('.form-error', 'Trop d’essais. Réessayez dans une heure.');
        $this->assertPasswordIs(self::OLD);
    }

    private function requestCode(string $email): void
    {
        $this->client->request('POST', '/fr-fr/mot-de-passe-oublie', ['_csrf_token' => 'csrf-token', 'email' => $email]);
    }

    private function readCode(): string
    {
        preg_match('/>([A-Z\d]{8})</', array_last(self::getMailerMessages())->getHtmlBody(), $matches);

        return $matches[1];
    }

    private function reset(string $code, string $password = self::NEW): void
    {
        $this->client->request('POST', '/fr-fr/mot-de-passe-oublie/verification', ['_csrf_token' => 'csrf-token', 'code' => $code, 'password' => $password]);
    }

    private function change(string $current, string $new): void
    {
        $this->client->request('GET', '/fr-fr/profil');
        $this->client->submitForm('Modifier le mot de passe', ['current_password' => $current, 'new_password' => $new]);
        $this->client->followRedirect();
    }

    private function suspend(): void
    {
        $this->findUser()->status = UserStatus::Suspended;
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    private function assertPasswordIs(string $password): void
    {
        $this->assertTrue(password_verify($password, $this->findUser()->passwordHash));
    }

    private function findUser(): User
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(UserRepository::class)->findOneByEmail('ana@example.com');
    }
}

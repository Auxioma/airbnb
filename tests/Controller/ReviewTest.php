<?php

namespace App\Tests\Controller;

use App\Entity\Account\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\Event\MessageEvent;

/** visiteur02 a terminé un séjour dans DEMO-02-1, géré par hote02. */
final class ReviewTest extends WebTestCase
{
    private const GUEST = 'visiteur02@visiteur.visiteur';
    private const OTHER = 'visiteur04@visiteur.visiteur';
    private const HOST = 'hote02@hote.hote';
    private const TEXT = 'Séjour agréable <b>dans</b> un logement propre.';

    private KernelBrowser $client;
    private string $booking;
    /** E-mails de la dernière décision du modérateur. */
    private array $emails = [];
    private int $emailCount = 0;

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
        self::getContainer()->get('cache.rate_limiter')->clear();
        $this->db()->executeStatement('TRUNCATE reviews CASCADE');
        $this->booking = $this->db()->fetchOne("SELECT public_reference FROM bookings WHERE status IN ('completed', 'confirmed', 'disputed') AND confirmed_at IS NOT NULL ORDER BY public_reference LIMIT 1");
        $this->db()->executeStatement("UPDATE bookings b SET listing_id = l.id, owner_profile_id = l.owner_profile_id, guest_user_id = u.id, status = 'completed', completed_at = NOW(), checkin_date = CURRENT_DATE - 13, checkout_date = CURRENT_DATE - 10 FROM listings l, users u WHERE l.public_reference = 'DEMO-02-1' AND u.email = ? AND b.public_reference = ?", [self::GUEST, $this->booking]);
    }

    public function testReviewIsPublishedAfterModerationThenAnswered(): void
    {
        $this->login(self::GUEST);
        $this->write(0, self::TEXT);
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.trip-review .form-error', 'Choisissez une note et écrivez entre 10 et 2000 caractères.');
        $this->assertSelectorTextContains('.trip-review textarea', self::TEXT);
        $this->write(4, 'court');
        $this->write(6, self::TEXT);
        $this->assertSame(0, $this->countReviews());

        $this->write(4, self::TEXT);
        $this->assertResponseRedirects('/fr-fr/voyages/'.$this->booking);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.trip-review', 'Votre avis sera publié après vérification.');
        $this->assertSelectorNotExists('.trip-review form');
        $this->write(1, 'Un second avis sur le même séjour.');
        $this->assertSame(1, $this->countReviews());
        $this->client->request('GET', '/fr-fr/logement/DEMO-02-1');
        $this->assertSelectorNotExists('#avis');

        $this->loginAdmin();
        $this->client->request('GET', '/admin');
        $this->assertSelectorTextContains('[data-tasks]', 'Avis à vérifier');
        $this->client->request('GET', '/admin/avis');
        $this->assertSelectorTextContains('[data-review]', self::TEXT);
        $this->decide('publier');
        $this->assertCount(2, $this->emails);
        $this->assertEmailSubjectContains($this->emails[0], 'Ihre Bewertung ist veröffentlicht');
        $this->assertEmailAddressContains($this->emails[1], 'To', self::HOST);
        $this->decide('publier');
        $this->assertCount(0, $this->emails);

        $this->client->request('GET', '/fr-fr/logement/DEMO-02-1');
        $this->assertSelectorTextContains('#avis article', self::TEXT);
        $this->assertSelectorTextContains('#avis h2', '4');

        $this->login('hote03@hote.hote');
        $this->client->request('GET', '/fr-fr/hote/avis');
        $this->assertSelectorNotExists('[data-review]');
        $this->respond('Réponse écrite par un autre hôte.');
        $this->assertResponseStatusCodeSame(404);
        $this->login(self::HOST);
        $this->client->request('GET', '/fr-fr/hote/avis');
        $this->assertSelectorTextContains('[data-review]', self::TEXT);
        $this->respond('Merci pour votre visite.');
        $this->respond('Une seconde réponse, refusée.');
        $this->client->request('GET', '/gb-en/logement/DEMO-02-1');
        $this->assertSelectorTextContains('.review-response', 'Reply from the host');
        $this->assertSelectorTextContains('.review-response', 'Merci pour votre visite.');

        $this->loginAdmin();
        $this->decide('retirer-reponse');
        $this->client->request('GET', '/fr-fr/logement/DEMO-02-1');
        $this->assertSelectorNotExists('.review-response');
        $this->assertSelectorExists('#avis article');
    }

    public function testOnlyTheGuestOfARecentCompletedStayCanWrite(): void
    {
        $this->login(self::OTHER);
        $this->write(5, self::TEXT);
        $this->assertResponseStatusCodeSame(404);

        $this->login(self::GUEST);
        foreach (["status = 'confirmed', completed_at = NULL", "status = 'completed', completed_at = NOW(), checkin_date = CURRENT_DATE - 65, checkout_date = CURRENT_DATE - 62"] as $change) {
            $this->db()->executeStatement("UPDATE bookings SET $change WHERE public_reference = ?", [$this->booking]);
            $this->client->request('GET', '/fr-fr/voyages/'.$this->booking);
            $this->assertResponseIsSuccessful();
            $this->assertSelectorNotExists('.trip-review');
            $this->write(5, self::TEXT);
        }
        $this->assertSame(0, $this->countReviews());

        $this->db()->executeStatement('UPDATE bookings SET checkin_date = CURRENT_DATE - 60, checkout_date = CURRENT_DATE - 59 WHERE public_reference = ?', [$this->booking]);
        $this->write(5, self::TEXT);
        $this->assertSame(1, $this->countReviews());
    }

    public function testRefusalNeedsAReasonSentToTheAuthor(): void
    {
        $this->login(self::GUEST);
        $this->write(1, self::TEXT);
        $this->loginAdmin();
        $this->decide('refuser');
        $this->assertSame('pending', $this->db()->fetchOne('SELECT status FROM reviews'));
        $this->decide('refuser', 'Le texte cite une personne.');
        $this->assertCount(1, $this->emails);
        $this->assertEmailHtmlBodyContains($this->emails[0], 'Le texte cite une personne.');
        $this->login(self::GUEST);
        $this->client->request('GET', '/fr-fr/voyages/'.$this->booking);
        $this->assertSelectorTextContains('.trip-review', 'Le texte cite une personne.');
        $this->client->request('GET', '/fr-fr/logement/DEMO-02-1');
        $this->assertSelectorNotExists('#avis');
    }

    public function testReportedReviewIsKeptThenRemoved(): void
    {
        $this->login(self::GUEST);
        $this->write(2, self::TEXT);
        $this->login(self::OTHER);
        $this->report('fake');
        $this->assertResponseStatusCodeSame(404);
        $this->loginAdmin();
        $this->decide('publier');

        $this->login(self::OTHER);
        $this->report('inconnu');
        $this->report('fake');
        $this->report('fake');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.form-success', 'Un modérateur va examiner votre signalement.');
        $this->assertEquals(1, $this->db()->fetchOne('SELECT COUNT(*) FROM review_reports'));

        $this->loginAdmin();
        $this->client->request('GET', '/admin/avis');
        $this->assertSelectorTextContains('[data-review]', 'Faux avis');
        $this->decide('classer');
        $this->assertCount(1, $this->emails);
        $this->assertEmailAddressContains($this->emails[0], 'To', self::OTHER);
        $this->assertSame('published', $this->db()->fetchOne('SELECT status FROM reviews'));

        $this->login(self::OTHER);
        $this->report('offensive');
        $this->loginAdmin();
        $this->decide('refuser', 'Propos injurieux');
        $this->assertCount(2, $this->emails);
        $this->assertSame(['dismissed', 'upheld'], $this->db()->fetchFirstColumn('SELECT status FROM review_reports ORDER BY status'));
        $this->client->request('GET', '/fr-fr/logement/DEMO-02-1');
        $this->assertSelectorNotExists('#avis');
    }

    private function write(int $rating, string $body): void
    {
        $this->client->request('POST', '/fr-fr/voyages/'.$this->booking.'/avis', ['_csrf_token' => 'csrf-token', 'rating' => $rating, 'body' => $body]);
    }

    private function decide(string $action, string $reason = ''): void
    {
        $this->client->request('POST', '/admin/avis/'.$this->reviewId().'/'.$action, ['_csrf_token' => 'csrf-token', 'reason' => $reason]);
        $this->assertResponseRedirects('/admin/avis');
        self::consumeQueuedMessages();
        // Le journal des e-mails garde ceux des décisions précédentes.
        $sent = array_map(static fn (MessageEvent $event) => $event->getMessage(), array_values(array_filter(self::getMailerEvents(), static fn (MessageEvent $event): bool => !$event->isQueued())));
        $this->emails = \array_slice($sent, $this->emailCount);
        $this->emailCount = \count($sent);
    }

    private function respond(string $response): void
    {
        $this->client->request('POST', '/fr-fr/hote/avis/'.$this->reviewId().'/repondre', ['_csrf_token' => 'csrf-token', 'response' => $response]);
    }

    private function report(string $reason): void
    {
        $this->client->request('POST', '/fr-fr/avis/'.$this->reviewId().'/signaler', ['_csrf_token' => 'csrf-token', 'reason' => $reason, 'details' => 'Cette personne n’a pas dormi ici.']);
    }

    private function reviewId(): string
    {
        return $this->db()->fetchOne('SELECT id FROM reviews');
    }

    private function countReviews(): int
    {
        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM reviews');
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

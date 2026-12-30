<?php

namespace App\Tests\Controller;

use App\Entity\Account\User;
use App\Entity\Account\UserProfile;
use App\Entity\Billing\OwnerPaymentAccount;
use App\Entity\Catalog\Listing;
use App\Enum\UserStatus;
use App\Service\BookingManager;
use App\Service\PaymentAccounts;
use App\Tests\FakeStripe;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** DEMO-01-1 est en réservation instantanée, DEMO-02-1 sur demande, DEMO-09-1 en contact. */
final class BookingTest extends WebTestCase
{
    private const INSTANT = 'DEMO-01-1';
    private const ON_REQUEST = 'DEMO-02-1';
    private const OWNER = 'hote02@hote.hote';

    private KernelBrowser $client;
    private int $emailCount = 0;

    public static function setUpBeforeClass(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('TRUNCATE users, organizations, locales, currencies, countries, listing_purposes, property_types, amenities, fee_types, roles, media_assets, provider_webhook_events CASCADE');
        (new CommandTester((new Application(self::$kernel))->find('doctrine:fixtures:load')))->execute(['--append' => true], ['interactive' => false]);
        foreach (['alice', 'bob'] as $name) {
            $user = new User();
            $user->email = $name.'@example.com';
            $user->passwordHash = '';
            $user->status = UserStatus::Active;
            $user->profile = new UserProfile();
            $user->profile->user = $user;
            $user->profile->firstName = ucfirst($name);
            $em->persist($user);
        }
        $em->flush();
        self::ensureKernelShutdown();
    }

    protected function setUp(): void
    {
        FakeStripe::reset();
        $this->client = self::createClient();
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->db()->executeStatement('TRUNCATE bookings, owner_payment_accounts, provider_webhook_events CASCADE');
        $this->db()->executeStatement("DELETE FROM availability_blocks WHERE block_type = 'owner_block' AND reason IS NULL");
        foreach ([self::INSTANT, self::ON_REQUEST, 'DEMO-09-1'] as $reference) {
            $this->connectAccount($reference);
        }
        // La première requête utilise ce même EntityManager.
        self::getContainer()->get(EntityManagerInterface::class)->clear();
    }

    public function testInstantBookingIsPaidOnTheAccountOfTheOwner(): void
    {
        $reference = $this->book(self::INSTANT, 'alice');
        $this->assertStringStartsWith('https://checkout.stripe.com/', $this->client->getResponse()->headers->get('Location'));
        $this->assertSame('accepted', $this->statusOf($reference));

        [[, , $account, $body]] = FakeStripe::callsTo('POST /v1/checkout/sessions');
        $this->assertSame('acct_'.self::INSTANT, $account);
        $this->assertSame((string) $this->db()->fetchOne('SELECT total_minor FROM bookings'), $body['line_items'][0]['price_data']['unit_amount']);
        $this->assertArrayNotHasKey('payment_intent_data', $body, 'Aucune commission ni aucun transfert.');
        $this->assertGreaterThan(time() + 1800, (int) $body['expires_at']);

        FakeStripe::pay('cs_0');
        $this->webhook('evt_1', 'cs_0', self::INSTANT);
        $this->assertResponseStatusCodeSame(204);
        $this->webhook('evt_1', 'cs_0', self::INSTANT);
        $this->assertResponseStatusCodeSame(204);
        $this->assertSame('confirmed', $this->statusOf($reference));
        $this->assertEquals([['status' => 'processed', 'attempt_count' => 1]], $this->db()->fetchAllAssociative('SELECT status, attempt_count FROM provider_webhook_events'));
        $this->assertSame(['accepted', 'confirmed'], $this->db()->fetchFirstColumn('SELECT to_status FROM booking_status_history ORDER BY created_at, id'));

        $this->client->request('GET', '/fr-fr/voyages');
        $this->assertSelectorCount(1, '.trip .status--upcoming');
    }

    public function testGuestCanPayInTheirCurrencyAndHostKeepsTheirs(): void
    {
        $price = $this->db()->fetchOne('SELECT price_amount_minor FROM listings WHERE public_reference = ?', [self::INSTANT]);
        $this->db()->executeStatement("UPDATE listings SET currency_id = (SELECT id FROM currencies WHERE code = 'JPY'), price_amount_minor = 20000 WHERE public_reference = ?", [self::INSTANT]);
        try {
            $reference = $this->book(self::INSTANT, 'alice');
            [[, , , $body]] = FakeStripe::callsTo('POST /v1/checkout/sessions');
            $this->assertSame(['enabled' => 'true'], $body['adaptive_pricing']);
            $this->assertSame('jpy', $body['line_items'][0]['price_data']['currency']);
            // Le yen n'a pas de centimes, ni en base ni chez Stripe.
            $this->assertSame((string) $this->db()->fetchOne('SELECT total_minor FROM bookings'), $body['line_items'][0]['price_data']['unit_amount']);

            FakeStripe::pay('cs_0');
            $this->client->request('GET', '/fr-fr/voyages/'.$reference);
            $this->logIn($this->ownerOf(self::INSTANT));
            $this->client->request('GET', '/fr-fr/hote/revenus');
            $this->assertSelectorTextContains('.stats', 'JPY');
        } finally {
            $this->db()->executeStatement("UPDATE listings SET currency_id = (SELECT id FROM currencies WHERE code = 'EUR'), price_amount_minor = ? WHERE public_reference = ?", [$price, self::INSTANT]);
        }
    }

    public function testGuestAndHostReceiveEmails(): void
    {
        // Alice lit le site en allemand, l'hôte en français.
        $this->db()->executeStatement("UPDATE users SET preferred_locale_id = (SELECT id FROM locales WHERE code = 'de') WHERE email = 'alice@example.com'");
        $reference = $this->book(self::ON_REQUEST, 'alice');
        $emails = $this->receivedEmails();
        $this->assertSame(['Anfrage gesendet', 'Nouvelle demande de réservation'], array_column($emails, 0));
        $this->assertStringContainsString('/de-de/voyages/'.$reference, $emails[0][1]);
        $this->assertStringContainsString('Alice attend votre réponse avant le', $emails[1][1]);
        $this->assertStringContainsString('/fr-fr/hote/reservations', $emails[1][1]);

        $this->logIn(self::OWNER);
        $this->decide($reference, 'accepter');
        $this->assertCount(1, $this->receivedEmails());

        $this->logIn('alice@example.com');
        $this->client->request('POST', '/fr-fr/voyages/'.$reference.'/payer', ['_csrf_token' => 'csrf-token']);
        FakeStripe::pay('cs_0');
        $this->webhook('evt_1', 'cs_0', self::ON_REQUEST);
        $emails = $this->receivedEmails();
        $this->assertCount(2, $emails);
        $this->assertStringContainsString('Alice a payé 283', $emails[1][1]);

        $this->logIn(self::OWNER);
        $this->decide($reference, 'annuler');
        $this->assertCount(1, $this->receivedEmails());
    }

    public function testRefusedBookingSendsNoEmail(): void
    {
        $this->book(self::INSTANT, 'alice', total: 100);
        $this->assertSame([], $this->receivedEmails());
        // Une réservation immédiate non payée ne concerne pas encore l'hôte.
        $this->book(self::INSTANT, 'alice');
        $this->assertSame([], $this->receivedEmails());
    }

    public function testDatesAreBlockedForOtherGuests(): void
    {
        $this->book(self::INSTANT, 'alice');

        $this->book(self::INSTANT, 'bob');
        $this->assertResponseRedirects('/fr-fr/logement/'.self::INSTANT.'#reserver');
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.booking .form-error', 'Ces dates ne sont pas disponibles.');
        // Séjours qui se touchent : le départ et l'arrivée du même jour sont possibles.
        $this->book(self::INSTANT, 'bob', 5);
        $this->assertStringStartsWith('https://checkout.stripe.com/', $this->client->getResponse()->headers->get('Location'));
        $this->assertEquals(2, $this->db()->fetchOne('SELECT COUNT(*) FROM bookings'));

        // La recherche ne propose plus le logement pour ces dates.
        [$from] = $this->stay();
        foreach ([[3, false], [15, true]] as [$offset, $isFound]) {
            $checkin = $from->modify("+$offset days");
            $crawler = $this->client->request('GET', '/fr-fr/logements', ['destination' => $this->findCity(self::INSTANT), 'arrivee' => $checkin->format('d/m/Y'), 'depart' => $checkin->modify('+5 days')->format('d/m/Y')]);
            $this->assertCount((int) $isFound, $crawler->filter('[data-favorite="'.self::INSTANT.'"]'));
        }
    }

    public function testFormSentTwiceCreatesOneBookingAndOnePayment(): void
    {
        $this->book(self::INSTANT, 'alice');
        $this->book(self::INSTANT, 'alice');

        $this->assertResponseRedirects('https://checkout.stripe.com/c/cs_0');
        $this->assertEquals(1, $this->db()->fetchOne('SELECT COUNT(*) FROM bookings'));
        $this->assertCount(1, FakeStripe::$sessions);
    }

    public function testOwnerAnswersARequestBeforePayment(): void
    {
        $alice = $this->book(self::ON_REQUEST, 'alice');
        $this->assertResponseRedirects('/fr-fr/voyages/'.$alice);
        $bob = $this->book(self::ON_REQUEST, 'bob');
        $this->assertSame([], FakeStripe::$sessions);

        // Un voyageur ne peut pas accepter sa propre demande.
        $this->decide($bob, 'accepter');
        $this->assertResponseStatusCodeSame(403);

        $this->logIn(self::OWNER);
        $this->decide($alice, 'accepter');
        $this->assertSame('accepted', $this->statusOf($alice));
        // Les dates sont prises : la seconde demande ne peut plus être acceptée.
        $this->decide($bob, 'accepter');
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.form-error', 'Ces dates ne sont pas disponibles.');
        $this->assertSame('awaiting_owner', $this->statusOf($bob));
        $this->decide($bob, 'refuser');
        $this->assertSame('rejected', $this->statusOf($bob));

        $this->logIn('alice@example.com');
        $this->client->request('GET', '/fr-fr/voyages/'.$alice);
        $this->client->submit($this->client->getCrawler()->filter('[data-pay-form]')->form());
        $this->assertResponseRedirects('https://checkout.stripe.com/c/cs_0');
        FakeStripe::pay('cs_0');
        // Le voyageur revient avant le webhook.
        $this->client->request('GET', '/fr-fr/voyages/'.$alice);
        $this->assertSelectorTextContains('h1', 'Sarlat-la-Canéda est réservé');

        $this->logIn('bob@example.com');
        $this->client->request('GET', '/fr-fr/voyages/'.$alice);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testUnpaidBookingExpiresAndReleasesTheDates(): void
    {
        $reference = $this->book(self::INSTANT, 'alice');
        $this->expire();
        $this->assertSame(1, $this->release());
        $this->assertSame('expired', $this->statusOf($reference));
        // La page de paiement est fermée : personne ne peut payer un séjour expiré.
        $this->assertSame('expired', FakeStripe::$sessions['cs_0']['status']);

        $this->book(self::INSTANT, 'bob');
        $this->assertResponseRedirects('https://checkout.stripe.com/c/cs_1');
    }

    public function testPaymentMadeJustBeforeTheDeadlineIsKept(): void
    {
        $reference = $this->book(self::INSTANT, 'alice');
        FakeStripe::pay('cs_0');
        $this->expire();
        $this->assertSame(0, $this->release());
        $this->assertSame('confirmed', $this->statusOf($reference));
    }

    public function testDatesStayBlockedWhileStripeIsDown(): void
    {
        $reference = $this->book(self::INSTANT, 'alice');
        $this->expire();
        FakeStripe::$offline = true;
        $this->assertSame(0, $this->release());
        $this->assertSame('accepted', $this->statusOf($reference));
        $this->webhook('evt_1', 'cs_0', self::INSTANT);
        $this->assertResponseStatusCodeSame(500);

        FakeStripe::$offline = false;
        FakeStripe::pay('cs_0');
        $this->webhook('evt_1', 'cs_0', self::INSTANT);
        $this->assertSame('confirmed', $this->statusOf($reference));
    }

    public function testCancellationByTheOwnerRefundsTheGuest(): void
    {
        $reference = $this->book(self::INSTANT, 'alice');
        FakeStripe::pay('cs_0');
        $this->webhook('evt_1', 'cs_0', self::INSTANT);
        // Le voyageur ne peut plus annuler seul.
        $this->client->request('POST', '/fr-fr/voyages/'.$reference.'/annuler', ['_csrf_token' => 'csrf-token']);
        $this->assertSame('confirmed', $this->statusOf($reference));

        $this->logIn($this->ownerOf(self::INSTANT));
        $this->decide($reference, 'annuler');
        $this->assertSame('cancelled_by_owner', $this->statusOf($reference));
        $this->assertSame([['POST', '/v1/refunds', 'acct_'.self::INSTANT, ['payment_intent' => 'pi_cs_0']]], FakeStripe::callsTo('POST /v1/refunds'));
        $this->assertEquals(1, $this->db()->fetchOne("SELECT COUNT(*) FROM refunds r JOIN payment_transactions p ON p.id = r.payment_transaction_id WHERE r.status = 'succeeded' AND r.amount_minor = p.amount_minor"));
    }

    public function testGuestCancelsBeforePayment(): void
    {
        $reference = $this->book(self::INSTANT, 'alice');
        $this->client->request('GET', '/fr-fr/voyages/'.$reference);
        $this->client->submitForm('Annuler la réservation');
        $this->assertSame('cancelled_by_guest', $this->statusOf($reference));
        $this->assertSame('expired', FakeStripe::$sessions['cs_0']['status']);
    }

    public function testPriceChangedSinceThePageWasShown(): void
    {
        $this->book(self::INSTANT, 'alice', total: 100);
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.form-error', 'Le prix a changé. Vérifiez le nouveau total.');
        $this->assertEquals(0, $this->db()->fetchOne('SELECT COUNT(*) FROM bookings'));
    }

    public function testListingWithoutOnlinePaymentCannotBeBooked(): void
    {
        $this->db()->executeStatement("UPDATE owner_payment_accounts SET can_receive_payments = false WHERE provider_account_id <> 'acct_DEMO-09-1'");
        foreach ([self::INSTANT, 'DEMO-09-1'] as $listing) {
            $this->client->request('GET', '/fr-fr/logement/'.$listing);
            $this->assertSelectorNotExists('.booking button[type="submit"]');
            $this->book($listing, 'alice', total: 100);
            $this->assertResponseRedirects('/fr-fr/logement/'.$listing.'#reserver');
        }
        $this->assertEquals(0, $this->db()->fetchOne('SELECT COUNT(*) FROM bookings'));
    }

    public function testBookingRequiresAnAccount(): void
    {
        $this->client->request('GET', '/fr-fr/reservation/'.self::INSTANT.'?'.$this->query());
        $this->assertResponseRedirects('/fr-fr/connexion');
    }

    public function testWebhookWithABadSignatureOrAccountIsRefused(): void
    {
        $reference = $this->book(self::INSTANT, 'alice');
        FakeStripe::pay('cs_0');
        $this->webhook('evt_1', 'cs_0', self::INSTANT, 'mauvais-secret');
        $this->assertResponseStatusCodeSame(400);
        $this->webhook('evt_2', 'cs_0', self::INSTANT, age: 600);
        $this->assertResponseStatusCodeSame(400);
        $this->webhook('evt_3', 'cs_0', self::ON_REQUEST);
        $this->assertSame('accepted', $this->statusOf($reference));
        $this->assertSame('ignored', $this->db()->fetchOne('SELECT status FROM provider_webhook_events'));
    }

    public function testOwnerConnectsAStripeAccount(): void
    {
        $this->db()->executeStatement('TRUNCATE owner_payment_accounts');
        FakeStripe::$capability = 'restricted';
        $this->logIn(self::OWNER);
        $this->client->request('GET', '/fr-fr/hote/paiements');
        $this->client->submitForm('Connecter un compte Stripe');
        $this->assertResponseRedirects('https://accounts.stripe.com/r/acct_new');
        [[, , , $body]] = FakeStripe::callsTo('POST /v2/core/accounts');
        $this->assertSame(['fees_collector' => 'stripe', 'losses_collector' => 'stripe'], $body['defaults']['responsibilities']);

        $this->client->request('GET', '/fr-fr/hote/paiements');
        $this->assertSelectorTextContains('.payout', 'Inscription incomplète');
        FakeStripe::$capability = 'active';
        $this->client->request('GET', '/fr-fr/hote/paiements');
        $this->assertSelectorTextContains('.payout', 'Compte prêt');

        // Un autre utilisateur ne peut pas changer le compte qui reçoit l'argent.
        $owner = $this->db()->fetchOne('SELECT owner_profile_id FROM owner_payment_accounts');
        $this->logIn('alice@example.com');
        $this->client->request('POST', '/fr-fr/hote/paiements/'.$owner, ['_csrf_token' => 'csrf-token']);
        $this->assertResponseStatusCodeSame(403);
        $this->logIn('hote01@hote.hote');
        $this->client->request('POST', '/fr-fr/hote/paiements/'.$owner, ['_csrf_token' => 'csrf-token']);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testOwnerBlocksAndReopensANight(): void
    {
        [$from] = $this->stay();
        $url = '/fr-fr/hote/calendrier?logement='.self::ON_REQUEST.'&mois='.$from->format('Y-m');
        $this->logIn(self::OWNER);
        $post = fn (string $date) => $this->client->request('POST', $url, ['_csrf_token' => 'csrf-token', 'date' => $date]);
        $count = fn (): int => (int) $this->db()->fetchOne("SELECT COUNT(*) FROM availability_blocks b JOIN availability_calendars c ON c.id = b.calendar_id JOIN listings l ON l.id = c.listing_id WHERE l.public_reference = ? AND b.start_date = ?", [self::ON_REQUEST, $from->format('Y-m-d')]);

        $post($from->format('Y-m-d'));
        $this->assertSame(1, $count());
        $this->book(self::ON_REQUEST, 'alice', total: 28300);
        $this->assertResponseRedirects('/fr-fr/logement/'.self::ON_REQUEST.'#reserver');
        $this->logIn(self::OWNER);
        $post($from->format('Y-m-d'));
        $this->assertSame(0, $count());

        // Une nuit réservée ne peut pas être bloquée.
        $reference = $this->book(self::ON_REQUEST, 'alice');
        $this->logIn(self::OWNER);
        $this->decide($reference, 'accepter');
        $post($from->format('Y-m-d'));
        $this->assertSame(0, $count());
        $this->client->request('GET', $url);
        $this->assertSelectorTextContains('.day--booked', 'Alice');
    }

    /** Dernier contrôle, si un code futur oublie le verrou. */
    public function testDatabaseRefusesOverlappingBookings(): void
    {
        $this->book(self::INSTANT, 'alice');
        $this->expectExceptionMessage('bookings_no_overlap');
        $columns = implode(', ', array_diff($this->db()->fetchFirstColumn("SELECT column_name FROM information_schema.columns WHERE table_name = 'bookings' AND table_schema = 'public'"), ['id', 'public_reference']));
        $this->db()->executeStatement("INSERT INTO bookings (id, public_reference, $columns) SELECT gen_random_uuid(), 'TM-COPY', $columns FROM bookings");
    }

    /** @return array{\DateTimeImmutable, \DateTimeImmutable} */
    private function stay(int $offset = 0, int $nights = 3): array
    {
        $from = new \DateTimeImmutable('first monday of october next year');
        $from = $from->modify(\sprintf('+%d days', $offset));

        return [$from, $from->modify(\sprintf('+%d days', $nights))];
    }

    private function query(int $offset = 0, int $nights = 3): string
    {
        [$from, $to] = $this->stay($offset, $nights);

        return http_build_query(['arrivee' => $from->format('d/m/Y'), 'depart' => $to->format('d/m/Y'), 'voyageurs' => 2]);
    }

    /** @return string référence de la réservation du voyageur */
    private function book(string $listing, string $guest, int $offset = 0, ?int $total = null): string
    {
        $this->logIn($guest.'@example.com');
        $query = $this->query($offset, self::INSTANT === $listing ? 5 : 3);
        if (null === $total) {
            $this->client->request('GET', '/fr-fr/reservation/'.$listing.'?'.$query);
            $form = $this->client->getCrawler()->filter('[data-checkout-form] [name="total"]');
            // Séjour déjà pris : la page n'existe plus, mais le formulaire a pu être ouvert avant.
            $total = $form->count() ? (int) $form->attr('value') : 1;
        }
        $this->client->request('POST', '/fr-fr/reservation/'.$listing.'/confirmer?'.$query, ['_csrf_token' => 'csrf-token', 'total' => $total]);
        if (307 === $this->client->getResponse()->getStatusCode()) {
            $this->client->followRedirect();
        }

        return (string) $this->db()->fetchOne('SELECT b.public_reference FROM bookings b JOIN users u ON u.id = b.guest_user_id WHERE u.email = ? LIMIT 1', [$guest.'@example.com']);
    }

    /** @return list<array{string, string}> objet et contenu des e-mails envoyés depuis l'appel précédent */
    private function receivedEmails(): array
    {
        self::consumeQueuedMessages();
        $emails = array_map(static fn ($email): array => [$email->getSubject(), html_entity_decode($email->getHtmlBody())], self::getMailerMessages());
        $new = \array_slice($emails, $this->emailCount);
        $this->emailCount = \count($emails);

        return $new;
    }

    private function decide(string $reference, string $decision): void
    {
        $this->client->request('POST', '/fr-fr/hote/reservations/'.$reference.'/'.$decision, ['_csrf_token' => 'csrf-token']);
    }

    private function logIn(string $email): void
    {
        $this->client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]), 'main');
    }

    private function webhook(string $eventId, string $session, string $listing, string $secret = 'whsec_fake', int $age = 0): void
    {
        $payload = json_encode(['id' => $eventId, 'type' => 'checkout.session.completed', 'account' => 'acct_'.$listing, 'data' => ['object' => ['id' => $session]]]);
        $time = time() - $age;
        $this->client->request('POST', '/webhook/stripe', server: ['HTTP_STRIPE_SIGNATURE' => \sprintf('t=%d,v1=%s', $time, hash_hmac('sha256', $time.'.'.$payload, $secret))], content: $payload);
    }

    private function expire(): void
    {
        $this->db()->executeStatement("UPDATE bookings SET payment_due_at = NOW() - INTERVAL '1 minute'");
    }

    private function release(): int
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(BookingManager::class)->releaseExpired();
    }

    private function statusOf(string $reference): string
    {
        return $this->db()->fetchOne('SELECT status FROM bookings WHERE public_reference = ?', [$reference]);
    }

    private function ownerOf(string $listing): string
    {
        return $this->db()->fetchOne('SELECT u.email FROM listings l JOIN owner_profiles o ON o.id = l.owner_profile_id JOIN organization_members m ON m.organization_id = o.organization_id JOIN users u ON u.id = m.user_id WHERE l.public_reference = ?', [$listing]);
    }

    private function connectAccount(string $listing): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $account = new OwnerPaymentAccount();
        $account->ownerProfile = $em->getRepository(Listing::class)->findOneBy(['publicReference' => $listing])->ownerProfile;
        $account->provider = self::getContainer()->get(PaymentAccounts::class)->getProvider();
        $account->providerAccountId = 'acct_'.$listing;
        $account->canReceivePayments = true;
        $em->persist($account);
        $em->flush();
    }

    private function findCity(string $reference): string
    {
        return $this->db()->fetchOne('SELECT c.canonical_name FROM listings l JOIN properties p ON p.id = l.property_id JOIN addresses a ON a.id = p.address_id JOIN cities c ON c.id = a.city_id WHERE l.public_reference = ?', [$reference]);
    }

    private function db(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}

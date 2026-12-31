<?php

namespace App\Tests\Controller;

use App\Entity\Account\User;
use App\Service\Subscriptions;
use App\Tests\FakeStripe;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

/** Maison Corvelune a deux annonces en ligne : DEMO-02-1 et DEMO-02-2. */
final class SubscriptionTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const OWNER = 'hote02@hote.hote';

    private KernelBrowser $client;

    public static function setUpBeforeClass(): void
    {
        self::bootKernel();
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('TRUNCATE users, organizations, locales, currencies, countries, listing_purposes, property_types, amenities, fee_types, roles, media_assets, provider_webhook_events CASCADE');
        (new CommandTester((new Application(self::$kernel))->find('doctrine:fixtures:load')))->execute(['--append' => true], ['interactive' => false]);
        self::ensureKernelShutdown();
    }

    protected function setUp(): void
    {
        FakeStripe::reset();
        $this->client = self::createClient();
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->db()->executeStatement('TRUNCATE subscription_plans, promotion_codes, provider_webhook_events CASCADE');
        $this->db()->executeStatement("UPDATE listings SET status = 'published' WHERE public_reference IN ('DEMO-02-1', 'DEMO-02-2')");
    }

    public function testAdminManagesPlans(): void
    {
        $this->loginAdmin();
        $this->client->request('GET', '/admin/offres/nouvelle');
        $this->client->submitForm('Enregistrer', ['name' => 'Essentiel', 'price' => '0,50', 'photo_quota' => '3']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertInputValueSame('name', 'Essentiel');
        $this->assertSelectorExists('#price-error');
        $this->assertSelectorExists('#photo_quota-error');

        $this->createPlan('Essentiel', '19,90');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[data-plan="Essentiel"]', "19,90\u{A0}€ par mois");
        $this->assertSelectorTextContains('[data-plan="Essentiel"]', 'En vente');
        $this->assertSame('subscription_plan.created', $this->db()->fetchOne("SELECT action FROM audit_logs WHERE entity_type = 'subscription_plan'"));
    }

    public function testPublicationIsFreeWithoutAPlan(): void
    {
        $this->loginOwner();
        $this->toggle('DEMO-02-1', 'masquer');
        $this->toggle('DEMO-02-1', 'publier');
        $this->assertSame(['published', 'published'], $this->statuses());
        $this->client->request('GET', '/fr-fr/hote/abonnement');
        $this->assertSelectorTextContains('.host-empty', 'La publication est gratuite pour l’instant.');
    }

    public function testPublicationNeedsAPlaceInTheSubscription(): void
    {
        $plan = $this->createPlan('Une annonce', '19', ['listing_quota' => '1']);
        $this->loginOwner();
        // Une annonce déjà en ligne le reste, mais ne revient pas sans abonnement.
        $this->assertSame(['published', 'published'], $this->statuses());
        $this->toggle('DEMO-02-1', 'masquer');
        $this->toggle('DEMO-02-1', 'publier');
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.form-error', 'Pour publier cette annonce, choisissez un abonnement ou libérez une place.');
        $this->assertSame(['archived', 'published'], $this->statuses());

        $this->subscribe($plan);
        FakeStripe::subscribe('cs_0');
        $this->client->request('GET', '/fr-fr/hote/abonnement');
        $this->assertSelectorTextContains('.payout', 'Annonces en ligne : 1 / 1');
        $this->toggle('DEMO-02-1', 'publier');
        $this->assertSame(['archived', 'published'], $this->statuses());

        $this->toggle('DEMO-02-2', 'masquer');
        $this->toggle('DEMO-02-1', 'publier');
        $this->assertSame(['published', 'archived'], $this->statuses());
    }

    public function testCheckoutIsPaidToThePlatform(): void
    {
        $plan = $this->createPlan('Essentiel', '19', ['trial_days' => '14']);
        $this->loginOwner();
        $this->client->request('GET', '/fr-fr/hote/abonnement');
        $this->client->submitForm('Choisir cette offre');
        $this->assertResponseRedirects('https://checkout.stripe.com/c/cs_0');
        [[, , $account, $body]] = FakeStripe::callsTo('POST /v1/checkout/sessions');
        $this->assertNull($account);
        $this->assertSame('subscription', $body['mode']);
        $this->assertSame(['currency' => 'eur', 'unit_amount' => '1900', 'recurring' => ['interval' => 'month', 'interval_count' => '1'], 'product_data' => ['name' => 'Essentiel']], $body['line_items'][0]['price_data']);
        $this->assertSame('14', $body['subscription_data']['trial_period_days']);

        // Une seconde souscription ferme la première page de paiement.
        $this->subscribe($plan);
        $this->assertSame('expired', FakeStripe::$sessions['cs_0']['status']);
        $this->assertEquals(1, $this->db()->fetchOne('SELECT COUNT(*) FROM subscriptions'));

        FakeStripe::subscribe('cs_1');
        $this->client->request('GET', '/fr-fr/hote/abonnement');
        $this->assertSelectorTextContains('.payout', 'Actif');
        $this->subscribe($plan);
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.form-error', 'Cet établissement a déjà un abonnement en cours.');
        $this->assertCount(2, FakeStripe::callsTo('POST /v1/checkout/sessions'));
    }

    public function testInvoicesAreRecordedOnceAndExported(): void
    {
        $id = $this->startSubscription();
        $this->webhook('evt_1', 'invoice.paid', ['id' => 'in_1', 'parent' => ['subscription_details' => ['subscription' => $id]]]);
        $this->webhook('evt_2', 'invoice.paid', ['id' => 'in_1', 'parent' => ['subscription_details' => ['subscription' => $id]]]);
        $this->assertSame(['processed', 'processed'], $this->db()->fetchFirstColumn('SELECT status FROM provider_webhook_events'));
        $this->assertEquals([['subtotal_minor' => 1900, 'tax_total_minor' => 380, 'total_minor' => 2280, 'status' => 'paid']], $this->db()->fetchAllAssociative('SELECT subtotal_minor, tax_total_minor, total_minor, status FROM invoices'));
        $this->assertEquals(1, $this->db()->fetchOne("SELECT COUNT(*) FROM payment_transactions WHERE purpose = 'subscription' AND status = 'succeeded' AND amount_minor = 2280"));

        $this->client->request('GET', '/fr-fr/hote/abonnement');
        $this->client->clickLink('Télécharger');
        $this->assertResponseRedirects('https://invoice.stripe.com/in_'.$id.'_1');
        $url = $this->client->getRequest()->getPathInfo();
        $this->loginOwner('hote01@hote.hote');
        $this->client->request('GET', $url);
        $this->assertResponseStatusCodeSame(404);

        $this->db()->executeStatement("UPDATE invoices SET billing_address_snapshot = jsonb_set(billing_address_snapshot, '{name}', '\"=1+1\"')");
        $this->loginAdmin();
        $this->client->request('GET', '/admin/factures');
        $this->assertSelectorCount(1, '[data-invoice]');
        $this->client->request('GET', '/admin/factures/export');
        $this->assertStringContainsString(";Payée;'=1+1;\"1 rue du Test\";74000;Annecy;FR;19,00;3,80;22,80;EUR", $this->client->getResponse()->getContent());
        $this->client->request('GET', '/admin/abonnements', ['etat' => 'active']);
        $this->assertSelectorTextContains('[data-subscription="Maison Corvelune"]', 'Essentiel');
    }

    public function testAdminRefundsAnInvoiceInTwoParts(): void
    {
        $id = $this->startSubscription();
        $this->loginAdmin();
        $url = '/admin/factures/'.$this->db()->fetchOne('SELECT id FROM invoices');
        $this->client->request('GET', '/admin/factures');
        $this->client->click($this->client->getCrawler()->filter('[data-invoice] a')->link());
        $this->assertSame($url, $this->client->getRequest()->getPathInfo());
        $this->assertInputValueSame('amount', '22,80');
        foreach ([['22,81', 'Trop'], ['0', 'Zéro'], ['-5', 'Négatif'], ['5,001', 'Précis'], ['5', ' ']] as [$amount, $reason]) {
            $this->refund($url, $amount, $reason, 422);
        }
        $this->assertSame([], FakeStripe::callsTo('POST /v1/credit_notes'));

        $this->refund($url, '6', 'Une semaine <b>hors ligne</b>');
        $this->assertSame([['POST', '/v1/credit_notes', null, ['invoice' => 'in_'.$id.'_1', 'amount' => '600', 'refund_amount' => '600', 'email_type' => 'none', 'expand' => ['refunds.refund']]]], FakeStripe::callsTo('POST /v1/credit_notes'));
        $this->assertEquals([['amount_minor' => 600, 'tax_amount_minor' => 100, 'status' => 'succeeded', 'credit_note_number' => 'CN-1']], $this->db()->fetchAllAssociative('SELECT r.amount_minor, r.tax_amount_minor, r.status, r.credit_note_number FROM refunds r JOIN payment_transactions p ON p.id = r.payment_transaction_id JOIN invoices i ON i.id = p.invoice_id'));
        $this->assertEquals(['moderator' => 'admin', 'amount' => 600, 'reason' => 'Une semaine <b>hors ligne</b>', 'credit_note' => 'CN-1'], json_decode($this->db()->fetchOne("SELECT metadata FROM audit_logs WHERE action = 'subscription.refunded'"), true));
        // Sans la case cochée, l'abonnement continue.
        $this->assertSame('active', $this->db()->fetchOne('SELECT status FROM subscriptions'));
        $this->assertSame(['Remboursement de votre abonnement'], $this->receivedSubjects());
        $body = html_entity_decode($this->getMailerMessage()->getHtmlBody());
        $this->assertStringContainsString("remboursons 6\u{A0}€", $body);
        $this->assertStringContainsString('hors ligne', $body);

        $this->client->request('GET', '/admin/factures/export');
        $this->assertMatchesRegularExpression('/^CN-1;[^;]+;;Avoir;.*;-5,00;-1,00;-6,00;EUR;SUB_CS_0-1$/m', $this->client->getResponse()->getContent());
        $this->client->request('GET', $url);
        $this->assertInputValueSame('amount', '16,80');
        $this->refund($url, '16,81', 'Trop', 422);
        $this->refund($url, '16.80', 'Le reste');
        $this->client->followRedirect();
        $this->assertSelectorCount(2, '[data-refund]');
        $this->assertSelectorNotExists('[name="amount"]');
        $this->refund($url, '1', 'Encore', 422);
        $this->assertCount(2, FakeStripe::callsTo('POST /v1/credit_notes'));

        $this->loginOwner();
        $this->client->request('GET', '/fr-fr/hote/abonnement');
        $this->assertAnySelectorTextContains('.payout', 'Avoir CN-1');
        $creditNote = '/fr-fr/hote/abonnement/avoir/'.$this->db()->fetchOne("SELECT id FROM refunds WHERE credit_note_number = 'CN-1'");
        $this->client->request('GET', $creditNote);
        $this->assertResponseRedirects('https://pay.stripe.com/credit_notes/cn_1');
        $this->loginOwner('hote01@hote.hote');
        $this->client->request('GET', $creditNote);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testRefundCanStopTheSubscription(): void
    {
        $id = $this->startSubscription();
        $this->loginAdmin();
        $url = '/admin/factures/'.$this->db()->fetchOne('SELECT id FROM invoices');
        $this->client->request('GET', '/admin/offres');
        // Une coupure ne change rien : l'administrateur peut recommencer.
        FakeStripe::$offline = true;
        $this->refund($url, '22,80', 'Fermeture', stop: true);
        $this->assertSame(['published', 'published'], $this->statuses());
        $this->assertEquals(0, $this->db()->fetchOne('SELECT COUNT(*) FROM refunds'));

        $this->client->followRedirect();
        $this->assertSelectorTextContains('[role="alert"]', 'Recommencez avec le même montant.');
        FakeStripe::$offline = false;
        $this->refund($url, '22,80', 'Fermeture', stop: true);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[role="status"]', 'L’abonnement est arrêté');
        $this->assertCount(2, FakeStripe::callsTo('DELETE /v1/subscriptions/'.$id));
        $this->assertSame('cancelled', $this->db()->fetchOne('SELECT status FROM subscriptions'));
        $this->assertSame(['archived', 'archived'], $this->statuses());
        $this->assertEquals(1, $this->db()->fetchOne("SELECT COUNT(*) FROM refunds WHERE status = 'succeeded' AND amount_minor = 2280"));
    }

    public function testPlatformWebhookUpdatesTheRefund(): void
    {
        $this->startSubscription();
        $this->loginAdmin();
        $url = '/admin/factures/'.$this->db()->fetchOne('SELECT id FROM invoices');
        FakeStripe::$refundStatus = 'pending';
        $this->refund($url, '22,80', 'Fermeture');
        $this->assertSame('pending', $this->db()->fetchOne('SELECT status FROM refunds'));
        $this->webhook('evt_1', 'refund.failed', ['id' => 're_cn_1', 'status' => 'failed']);
        $this->assertSame('failed', $this->db()->fetchOne('SELECT status FROM refunds'));
        $this->client->request('GET', $url);
        $this->assertSelectorTextContains('[data-refund]', 'Remboursez l’hôte par virement.');
        // L'avoir est déjà émis : la somme n'est pas remboursée une seconde fois.
        $this->assertSelectorNotExists('[name="amount"]');
    }

    public function testDemoInvoiceCannotBeRefunded(): void
    {
        $this->db()->executeStatement("INSERT INTO invoices (id, customer_user_id, currency_id, public_number, subtotal_minor, tax_total_minor, total_minor, status, issued_at, paid_at, billing_address_snapshot, created_at) SELECT gen_random_uuid(), u.id, c.id, 'TEST-1', 100, 0, 100, 'paid', NOW(), NOW(), '{}', NOW() FROM users u, currencies c WHERE u.email = 'hote02@hote.hote' AND c.code = 'EUR'");
        $this->loginAdmin();
        $url = '/admin/factures/'.$this->db()->fetchOne("SELECT id FROM invoices WHERE public_number = 'TEST-1'");
        $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('[name="amount"]');
        $this->refund($url, '1', 'Test', 422);
    }

    public function testUnpaidSubscriptionSuspendsTheListingsAfterTheGracePeriod(): void
    {
        $id = $this->startSubscription();
        // Suspendue par un modérateur : le paiement ne la remet pas en ligne.
        $this->db()->executeStatement("UPDATE listings SET status = 'suspended' WHERE public_reference = 'DEMO-02-2'");
        FakeStripe::$subscriptions[$id]['status'] = 'past_due';
        $this->subscriptionEvent('evt_1', $id);
        $this->assertSame(['published', 'suspended'], $this->statuses());
        $this->assertSame(['Le paiement de votre abonnement a échoué'], $this->receivedSubjects());

        self::mockTime('+6 days');
        $this->process();
        $this->assertSame(['published', 'suspended'], $this->statuses());
        self::mockTime('+2 days');
        $this->process();
        $this->assertSame(['suspended', 'suspended'], $this->statuses());
        $this->assertSame('suspended', $this->db()->fetchOne('SELECT status FROM subscriptions'));

        FakeStripe::$subscriptions[$id]['status'] = 'active';
        $this->process();
        $this->assertSame(['published', 'suspended'], $this->statuses());
        $this->assertNull($this->db()->fetchOne('SELECT past_due_at FROM subscriptions'));
    }

    public function testCancellationKeepsTheListingsUntilTheEndOfThePeriod(): void
    {
        $id = $this->startSubscription();
        $this->client->request('GET', '/fr-fr/hote/abonnement');
        $this->client->submitForm('Résilier à la fin de la période');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.payout', 'Prend fin le');
        $this->client->submitForm('Reprendre l’abonnement');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.payout', 'Prochaine échéance le');
        $this->assertSame(['published', 'published'], $this->statuses());

        FakeStripe::$subscriptions[$id]['status'] = 'canceled';
        $this->subscriptionEvent('evt_1', $id);
        $this->assertSame(['archived', 'archived'], $this->statuses());
        $this->assertEquals(0, $this->db()->fetchOne('SELECT COUNT(*) FROM subscription_items WHERE ended_at IS NULL'));
        $this->assertEquals(1, $this->db()->fetchOne('SELECT COUNT(*) FROM invoices'));
        $this->client->request('GET', '/fr-fr/hote/abonnement');
        $this->assertSelectorExists('.payout button:contains("Choisir cette offre")');
    }

    public function testReminderIsSentOnceBeforeTheEndOfThePeriod(): void
    {
        $id = $this->startSubscription();
        $service = self::getContainer()->get(Subscriptions::class);
        $this->assertSame(0, $service->sendReminders());
        self::mockTime((new \DateTimeImmutable('@'.FakeStripe::$subscriptions[$id]['items']['data'][0]['current_period_end']))->modify('-6 days'));
        $service = self::getContainer()->get(Subscriptions::class);
        $this->assertSame(1, $service->sendReminders());
        $this->assertSame(0, $service->sendReminders());
        $this->assertSame(['Votre abonnement va être renouvelé'], $this->receivedSubjects());
        // Montant calculé par Stripe, réduction comprise.
        $this->assertStringContainsString('15,20', html_entity_decode($this->getMailerMessage()->getHtmlBody()));
    }

    public function testStripeFailureChangesNothing(): void
    {
        $id = $this->startSubscription();
        FakeStripe::$subscriptions[$id]['status'] = 'canceled';
        $this->db()->executeStatement("UPDATE subscriptions SET status = 'past_due'");
        FakeStripe::$offline = true;
        $this->assertSame(0, $this->process());
        $this->assertSame(['published', 'published'], $this->statuses());
        $this->assertSame('past_due', $this->db()->fetchOne('SELECT status FROM subscriptions'));
    }

    public function testPromotionCodeIsUsedOncePerOwner(): void
    {
        $plan = $this->createPlan('Essentiel', '19');
        $this->createPromotion(['code' => 'été', 'percent' => '120'], 422);
        $this->assertSelectorExists('#code-error');
        $this->assertSelectorExists('#percent-error');
        $this->createPromotion(['code' => 'bienvenue', 'max' => '1']);
        $this->createPromotion(['code' => 'BIENVENUE'], 422);

        $this->loginOwner();
        $this->subscribe($plan, 'AUTRE');
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.form-error', 'Ce code promotionnel n’est pas valable.');
        $this->assertSame([], FakeStripe::$sessions);

        $this->subscribe($plan, ' Bienvenue ');
        [[, , $account, $coupon]] = FakeStripe::callsTo('POST /v1/coupons');
        $this->assertNull($account);
        $this->assertSame(['name' => 'BIENVENUE', 'percent_off' => '20', 'duration' => 'once', 'max_redemptions' => '1'], $coupon);
        $this->assertSame([['coupon' => 'coupon_BIENVENUE']], FakeStripe::callsTo('POST /v1/checkout/sessions')[0][3]['discounts']);
        // La page abandonnée du même hôte ne compte pas comme une utilisation, mais elle bloque un autre hôte.
        $this->db()->executeStatement("UPDATE subscriptions SET owner_profile_id = (SELECT id FROM owner_profiles WHERE public_name = 'Casa Morvelhal')");
        $this->subscribe($plan, 'BIENVENUE');
        $this->assertCount(1, FakeStripe::$sessions);
        $this->db()->executeStatement("UPDATE subscriptions SET owner_profile_id = (SELECT id FROM owner_profiles WHERE public_name = 'Maison Corvelune')");
        $this->subscribe($plan, 'BIENVENUE');
        $this->assertCount(2, FakeStripe::$sessions);

        $id = FakeStripe::subscribe('cs_1');
        $this->client->request('GET', '/fr-fr/hote/abonnement');
        $this->assertSelectorTextContains('.payout', 'BIENVENUE : réduction de 20 % sur le premier paiement');
        FakeStripe::$subscriptions[$id]['status'] = 'canceled';
        $this->subscriptionEvent('evt_1', $id);
        $this->loginAdmin();
        $promotion = $this->db()->fetchOne('SELECT id FROM promotion_codes');
        // Un code utilisé garde sa réduction.
        $this->client->request('POST', '/admin/promotions/'.$promotion, ['_csrf_token' => 'csrf-token', 'code' => 'AUTRE', 'percent' => '90', 'max' => '', 'last_day' => '', 'active' => '1']);
        $this->assertEquals(['BIENVENUE', 20, null], array_values($this->db()->fetchAssociative('SELECT code, percent_off, max_redemptions FROM promotion_codes')));
        $this->loginOwner();
        $this->subscribe($plan, 'BIENVENUE');
        $this->assertCount(2, FakeStripe::$sessions);
    }

    public function testPromotionCodeEndsAfterItsLastDay(): void
    {
        $plan = $this->createPlan('Essentiel', '19');
        $this->createPromotion(['code' => 'BIENVENUE', 'last_day' => '2027-03-31', 'recurring' => '1']);
        $this->client->request('GET', '/admin/promotions');
        $this->assertSelectorTextContains('[data-promotion="BIENVENUE"]', '31 mars 2027');
        $this->loginOwner();
        self::mockTime(new \DateTimeImmutable('2027-04-01 00:01 Europe/Paris'));
        $this->subscribe($plan, 'BIENVENUE');
        $this->assertSame([], FakeStripe::$sessions);
        self::mockTime(new \DateTimeImmutable('2027-03-31 23:59 Europe/Paris'));
        $this->subscribe($plan, 'BIENVENUE');
        $this->assertCount(1, FakeStripe::$sessions);
        $this->assertSame('forever', FakeStripe::callsTo('POST /v1/coupons')[0][3]['duration']);
    }

    public function testOwnerCannotManageAnotherEstablishment(): void
    {
        $this->startSubscription();
        $owner = $this->db()->fetchOne("SELECT id FROM owner_profiles WHERE public_name = 'Maison Corvelune'");
        $this->loginOwner('hote01@hote.hote');
        $this->client->request('POST', '/fr-fr/hote/abonnement/'.$owner.'/resilier', ['_csrf_token' => 'csrf-token']);
        $this->assertResponseStatusCodeSame(404);
        $this->assertSame([], array_filter(FakeStripe::$calls, static fn (array $call): bool => isset($call[3]['cancel_at_period_end'])));
    }

    /** @return string identifiant de l'abonnement chez Stripe, avec les deux annonces en ligne */
    private function startSubscription(): string
    {
        $plan = $this->createPlan('Essentiel', '19');
        $this->loginOwner();
        $this->subscribe($plan);
        $id = FakeStripe::subscribe('cs_0');
        $this->webhook('evt_0', 'checkout.session.completed', ['id' => 'cs_0']);
        $this->assertSame('active', $this->db()->fetchOne('SELECT status FROM subscriptions'));
        $this->assertEquals(2, $this->db()->fetchOne('SELECT COUNT(*) FROM subscription_items'));
        $this->db()->executeStatement('DELETE FROM provider_webhook_events');

        return $id;
    }

    /** @return string identifiant de l'offre */
    private function createPlan(string $name, string $price, array $data = []): string
    {
        $this->loginAdmin();
        $this->client->request('POST', '/admin/offres/nouvelle', $data + ['_csrf_token' => 'csrf-token', 'name' => $name, 'price' => $price, 'interval' => 'month', 'listing_quota' => '', 'photo_quota' => '', 'trial_days' => '0', 'grace_days' => '7', 'active' => '1']);
        $this->assertResponseRedirects('/admin/offres');

        return $this->db()->fetchOne('SELECT id FROM subscription_plans');
    }

    private function createPromotion(array $data, int $status = 303): void
    {
        $this->loginAdmin();
        $this->client->request('POST', '/admin/promotions/nouvelle', $data + ['_csrf_token' => 'csrf-token', 'percent' => '20', 'max' => '', 'last_day' => '', 'active' => '1']);
        $this->assertResponseStatusCodeSame($status);
    }

    private function subscribe(string $plan, string $code = ''): void
    {
        $owner = $this->db()->fetchOne("SELECT id FROM owner_profiles WHERE public_name = 'Maison Corvelune'");
        $this->client->request('POST', '/fr-fr/hote/abonnement/'.$owner.'/souscrire/'.$plan, ['_csrf_token' => 'csrf-token', 'code' => $code]);
        $this->assertResponseStatusCodeSame(303);
    }

    private function toggle(string $listing, string $action): void
    {
        $this->client->request('POST', '/fr-fr/hote/annonces/'.$listing.'/'.$action, ['_csrf_token' => 'csrf-token']);
        $this->assertResponseStatusCodeSame(303);
    }

    private function refund(string $url, string $amount, string $reason, int $status = 303, bool $stop = false): void
    {
        $this->client->request('POST', $url, ['_csrf_token' => 'csrf-token', 'amount' => $amount, 'reason' => $reason] + ($stop ? ['stop' => '1'] : []));
        $this->assertResponseStatusCodeSame($status);
    }

    private function subscriptionEvent(string $eventId, string $id): void
    {
        $this->webhook($eventId, 'customer.subscription.updated', ['id' => $id]);
    }

    /** Événement de la plateforme : il n'a pas de compte connecté et porte l'autre secret. */
    private function webhook(string $eventId, string $type, array $object): void
    {
        $payload = json_encode(['id' => $eventId, 'type' => $type, 'data' => ['object' => $object]]);
        $time = time();
        $this->client->request('POST', '/webhook/stripe', server: ['HTTP_STRIPE_SIGNATURE' => \sprintf('t=%d,v1=%s', $time, hash_hmac('sha256', $time.'.'.$payload, 'whsec_platform'))], content: $payload);
        $this->assertResponseStatusCodeSame(204);
    }

    private function process(): int
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(Subscriptions::class)->process();
    }

    /** @return list<string> */
    private function receivedSubjects(): array
    {
        self::consumeQueuedMessages();

        return array_map(static fn ($email): string => $email->getSubject(), self::getMailerMessages());
    }

    /** @return list<string> */
    private function statuses(): array
    {
        return $this->db()->fetchFirstColumn("SELECT status FROM listings WHERE public_reference IN ('DEMO-02-1', 'DEMO-02-2') ORDER BY public_reference");
    }

    private function loginOwner(string $email = self::OWNER): void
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

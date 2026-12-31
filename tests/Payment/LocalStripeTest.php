<?php

namespace App\Tests\Payment;

use App\Payment\LocalStripe;
use App\Payment\StripeClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

/** Parcours complet de {@see StripeClient} sur le faux Stripe du dev. */
final class LocalStripeTest extends TestCase
{
    public function testOwnerConnectsAndGuestPays(): void
    {
        $local = new LocalStripe(new MockHttpClient(), new ArrayAdapter(), $this->urls(), '');
        $stripe = new StripeClient($local, new MockClock(), 'sk_local', '');

        $account = $stripe->createAccount('FR', 'account-1');
        $this->assertSame('https://localhost/hote/paiements', $stripe->createOnboardingUrl($account, 'https://localhost/hote/paiements', 'https://localhost/hote/paiements'));
        $this->assertTrue($stripe->canReceivePayments($account));

        $checkout = $stripe->createCheckout($account, 'R-1', 'Séjour', 12000, 'EUR', 'guest@example.com', new \DateTimeImmutable('+1 day'), 'https://localhost/voyage', 'https://localhost/voyage', 'checkout-1');
        $this->assertSame('/dev/paiement/'.$checkout['id'], $checkout['url']);
        $this->assertSame('unpaid', $stripe->getCheckout($account, $checkout['id'])['payment_status']);
        $this->assertSame(12000, $local->findSession($checkout['id'])['amount']);

        $local->pay($checkout['id']);
        $paid = $stripe->getCheckout($account, $checkout['id']);
        $this->assertSame(['complete', 'paid'], [$paid['status'], $paid['payment_status']]);
        $this->assertSame('succeeded', $stripe->refund($account, $paid['payment_intent']['id'], 'refund-1')['status']);
    }

    public function testCheckoutExpires(): void
    {
        $local = new LocalStripe(new MockHttpClient(), new ArrayAdapter(), $this->urls(), '');
        $stripe = new StripeClient($local, new MockClock(), 'sk_local', '');
        $checkout = $stripe->createCheckout('acct_local_1', 'R-2', 'Séjour', 5000, 'EUR', 'guest@example.com', new \DateTimeImmutable('+1 day'), 'https://localhost/voyage', 'https://localhost/voyage', 'checkout-2');

        $stripe->expireCheckout('acct_local_1', $checkout['id']);
        $this->assertSame('expired', $stripe->getCheckout('acct_local_1', $checkout['id'])['status']);
    }

    public function testFixturePaymentsCanBeRefunded(): void
    {
        $stripe = new StripeClient(new LocalStripe(new MockHttpClient(), new ArrayAdapter(), $this->urls(), ''), new MockClock(), 'sk_local', '');
        $intent = $stripe->getCheckout('acct_local_1', 'demo_checkout_3_0')['payment_intent']['id'];
        $this->assertSame('succeeded', $stripe->refund('acct_local_1', $intent, 'refund-3')['status']);
    }

    public function testSubscriptionIsPaidAndCancelled(): void
    {
        $local = new LocalStripe(new MockHttpClient(), new ArrayAdapter(), $this->urls(), '');
        $stripe = new StripeClient($local, new MockClock(), 'sk_local', '');
        $subscribe = static function (int $trialDays) use ($local, $stripe): string {
            $checkout = $stripe->createSubscriptionCheckout('S-1', 'Essentiel', 1900, 'EUR', 'month', 1, $trialDays, 'host@example.com', 'https://localhost/hote/abonnement', 'subscription-1');
            $local->pay($checkout['id']);

            return $stripe->getCheckout(null, $checkout['id'])['subscription'];
        };

        $id = $subscribe(0);
        $this->assertSame('active', $stripe->getSubscription($id)['status']);
        [$invoice] = $stripe->getInvoices($id);
        $this->assertSame(['paid', 1900], [$invoice['status'], $invoice['total']]);
        $this->assertStringStartsWith('/dev/paiement/cs_local_', $stripe->getInvoiceUrl($invoice['id']));
        $stripe->setCancelAtPeriodEnd($id, true);
        $this->assertTrue($stripe->getSubscription($id)['cancel_at_period_end']);

        foreach (['once' => 1900, 'forever' => 1520] as $duration => $next) {
            $coupon = $stripe->createCoupon('TEST', 20, 'forever' === $duration, 'coupon-1');
            $checkout = $stripe->createSubscriptionCheckout('S-2', 'Essentiel', 1900, 'EUR', 'month', 1, 0, 'host@example.com', 'https://localhost/hote/abonnement', 'subscription-2', $coupon);
            $local->pay($checkout['id']);
            $id = $stripe->getCheckout(null, $checkout['id'])['subscription'];
            $this->assertSame([1520, $next], [$stripe->getInvoices($id)[0]['total'], $stripe->getNextAmount($id)]);
        }

        $creditNote = $stripe->refundInvoice($stripe->getInvoices($id)[0]['id'], 500, 'refund-1');
        $this->assertSame([500, 'succeeded'], [$creditNote['total'], $creditNote['refunds'][0]['refund']['status']]);
        $stripe->cancelSubscription($id);
        $this->assertSame('canceled', $stripe->getSubscription($id)['status']);

        $trial = $subscribe(14);
        $this->assertSame('trialing', $stripe->getSubscription($trial)['status']);
        $this->assertSame([], $stripe->getInvoices($trial));
    }

    /** Une vraie clé envoie les requêtes à Stripe. */
    public function testRealKeyUsesTheRealClient(): void
    {
        $real = new MockHttpClient(static fn (string $method, string $url): MockResponse => new MockResponse('{"id":"acct_real"}'));
        $stripe = new StripeClient(new LocalStripe($real, new ArrayAdapter(), $this->urls(), 'sk_test_123'), new MockClock(), 'sk_test_123', '');
        $this->assertSame('acct_real', $stripe->createAccount('FR', 'account-1'));
    }

    private function urls(): UrlGeneratorInterface
    {
        return new class implements UrlGeneratorInterface {
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return '/dev/paiement/'.$parameters['id'];
            }

            public function setContext(RequestContext $context): void
            {
            }

            public function getContext(): RequestContext
            {
                return new RequestContext();
            }
        };
    }
}

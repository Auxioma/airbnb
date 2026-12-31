<?php

namespace App\Payment;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Faux Stripe pour le dev, branché sur {@see StripeClient} par config/services.yaml (when@dev).
 * Il répond seulement quand STRIPE_SECRET_KEY est vide. Avec une vraie clé, les requêtes partent chez Stripe.
 * Les comptes sont actifs dès leur création. Le paiement se fait sur la page /dev/paiement/{id}.
 * L'état est gardé en cache, car chaque requête du navigateur démarre un nouveau noyau.
 */
final class LocalStripe implements HttpClientInterface
{
    use DecoratorTrait;

    public function __construct(
        HttpClientInterface $client,
        #[Autowire(service: 'cache.app')] private readonly CacheItemPoolInterface $cache,
        private readonly UrlGeneratorInterface $urls,
        #[Autowire(env: 'STRIPE_SECRET_KEY')] #[\SensitiveParameter] private readonly string $realKey,
    ) {
        $this->client = $client;
    }

    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        if ('' !== $this->realKey) {
            return $this->client->request($method, $url, $options);
        }

        return (new MockHttpClient($this->respond(...)))->request($method, $url, $options);
    }

    /** @return array<string, mixed>|null */
    public function findSession(string $id): ?array
    {
        $item = $this->cache->getItem($this->key($id));

        return $item->isHit() ? $item->get() : null;
    }

    public function pay(string $id): void
    {
        $session = $this->findSession($id);
        if ('open' !== ($session['status'] ?? null)) {
            return;
        }
        if ($session['recurring'] ?? null) {
            $this->save(['status' => 'complete', 'payment_status' => 'paid', 'subscription' => $this->createSubscription($session)] + $session);
        } else {
            $this->save(['status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => ['id' => 'pi_'.$id, 'status' => 'succeeded']] + $session);
        }
    }

    private function createSubscription(array $session): string
    {
        $id = str_replace('cs_', 'sub_', $session['id']);
        $now = time();
        $trialEnd = $session['trial_days'] ? $now + $session['trial_days'] * 86400 : null;
        $this->save(self::addPeriod([
            'id' => $id,
            'status' => $trialEnd ? 'trialing' : 'active',
            'cancel_at_period_end' => false,
            'canceled_at' => null,
            'trial_end' => $trialEnd,
            'recurring' => $session['recurring'],
            'amount' => $session['amount'],
            'coupon' => $session['coupon'] ?? null,
            'invoices' => [],
        ], $now));

        return $id;
    }

    /** Commence une période. Après l'essai, elle est payée tout de suite. */
    private static function addPeriod(array $subscription, int $start): array
    {
        $isTrial = 'trialing' === $subscription['status'];
        $end = $isTrial ? $subscription['trial_end'] : strtotime(\sprintf('+%d %s', $subscription['recurring']['interval_count'], $subscription['recurring']['interval']), $start);
        $subscription['items'] = ['data' => [['current_period_start' => $start, 'current_period_end' => $end]]];
        if (!$isTrial) {
            $number = \count($subscription['invoices']) + 1;
            $total = self::nextTotal($subscription);
            $subscription['invoices'][] = [
                'id' => str_replace('sub_', 'in_', $subscription['id']).'_'.$number, 'number' => \sprintf('LOCAL-%s-%04d', strtoupper(substr($subscription['id'], -8)), $number),
                'status' => 'paid', 'total' => $total, 'total_excluding_tax' => $total, 'created' => $start, 'due_date' => null,
                'customer_name' => null, 'customer_address' => null, 'status_transitions' => ['paid_at' => $start],
            ];
        }

        return $subscription;
    }

    private static function nextTotal(array $subscription): int
    {
        $coupon = $subscription['coupon'] ?? null;
        $applies = $coupon && ('forever' === $coupon['duration'] || !$subscription['invoices']);

        return $subscription['amount'] - ($applies ? (int) round($subscription['amount'] * $coupon['percent_off'] / 100) : 0);
    }

    private function respondSubscription(string $id, array $body, bool $cancel): MockResponse
    {
        if (!$subscription = $this->findSession($id)) {
            return self::json(['error' => ['message' => 'No such subscription']], 404);
        }
        if (isset($body['cancel_at_period_end'])) {
            $subscription['cancel_at_period_end'] = 'true' === $body['cancel_at_period_end'];
        }
        if ($cancel) {
            $subscription = ['status' => 'canceled', 'canceled_at' => time()] + $subscription;
        }
        while ('canceled' !== $subscription['status'] && ($end = $subscription['items']['data'][0]['current_period_end']) <= time()) {
            $subscription = $subscription['cancel_at_period_end']
                ? ['status' => 'canceled', 'canceled_at' => $end] + $subscription
                : self::addPeriod(['status' => 'active'] + $subscription, $end);
        }

        return self::json($this->save($subscription));
    }

    private function respond(string $method, string $url, array $options): MockResponse
    {
        $path = parse_url($url, \PHP_URL_PATH);
        $body = [];
        if (\is_string($options['body'] ?? null) && '' !== $options['body']) {
            str_starts_with($options['body'], '{') ? $body = json_decode($options['body'], true) : parse_str($options['body'], $body);
        }

        if ('/v2/core/accounts' === $path) {
            return self::json(['id' => 'acct_local_'.bin2hex(random_bytes(6))]);
        }
        if ('/v2/core/account_links' === $path) {
            // Pas de dossier à remplir : le propriétaire revient tout de suite dans son espace.
            return self::json(['url' => $body['use_case']['account_onboarding']['return_url']]);
        }
        if (str_starts_with($path, '/v2/core/accounts/')) {
            return self::json(['configuration' => ['merchant' => ['capabilities' => ['card_payments' => ['status' => 'active']]]]]);
        }
        if (str_starts_with($path, '/v1/subscriptions/')) {
            return $this->respondSubscription(explode('/', $path)[3], $body, 'DELETE' === $method);
        }
        if ('/v1/coupons' === $path) {
            $coupon = $this->save(['id' => 'coupon_local_'.bin2hex(random_bytes(6)), 'percent_off' => (int) $body['percent_off'], 'duration' => $body['duration']]);

            return self::json($coupon);
        }
        if ('/v1/invoices/create_preview' === $path) {
            $subscription = $this->findSession($body['subscription']);

            return self::json(['total' => self::nextTotal($subscription)]);
        }
        if ('/v1/invoices' === $path) {
            return self::json(['data' => $this->findSession($options['query']['subscription'])['invoices'] ?? []]);
        }
        if (str_starts_with($path, '/v1/invoices/')) {
            return self::json(['hosted_invoice_url' => $this->urls->generate('app_dev_payment', ['id' => str_replace('in_', 'cs_', preg_replace('/_\d+$/', '', explode('/', $path)[3]))])]);
        }
        if ('/v1/credit_notes' === $path) {
            $id = bin2hex(random_bytes(6));
            $total = (int) $body['amount'];

            return self::json(['id' => 'cn_local_'.$id, 'number' => 'LOCAL-CN-'.strtoupper($id), 'total' => $total, 'total_excluding_tax' => $total, 'refunds' => [['refund' => ['id' => 're_local_'.$id, 'status' => 'succeeded']]]]);
        }
        if (str_starts_with($path, '/v1/credit_notes/')) {
            // Le faux Stripe ne crée pas de PDF.
            return self::json(['pdf' => null]);
        }
        if ('/v1/refunds' === $path) {
            return self::json(['id' => 're_'.$body['payment_intent'], 'status' => 'succeeded']);
        }
        if ('/v1/checkout/sessions' === $path) {
            $id = 'cs_local_'.bin2hex(random_bytes(8));
            $item = $body['line_items'][0]['price_data'];

            return self::json($this->save([
                'id' => $id,
                'url' => $this->urls->generate('app_dev_payment', ['id' => $id]),
                'status' => 'open',
                'payment_status' => 'unpaid',
                'payment_intent' => null,
                'label' => $item['product_data']['name'],
                'amount' => (int) $item['unit_amount'],
                'coupon' => isset($body['discounts']) ? $this->findSession($body['discounts'][0]['coupon']) : null,
                'currency' => $item['currency'],
                'success_url' => $body['success_url'],
                'cancel_url' => $body['cancel_url'],
                'subscription' => null,
                'recurring' => $item['recurring'] ?? null,
                'trial_days' => (int) ($body['subscription_data']['trial_period_days'] ?? 0),
            ]));
        }

        $id = explode('/', $path)[4] ?? '';
        // Les paiements réussis de BookingFixtures, pour qu'un remboursement fonctionne.
        $session = str_starts_with($id, 'demo_checkout_')
            ? ['id' => $id, 'url' => null, 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => ['id' => 'pi_'.$id, 'status' => 'succeeded']]
            : $this->findSession($id);
        if (!$session) {
            return self::json(['error' => ['message' => 'No such checkout session']], 404);
        }
        if (str_ends_with($path, '/expire')) {
            if ('open' !== $session['status']) {
                return self::json(['error' => ['message' => 'Only open sessions can be expired']], 400);
            }
            $session = $this->save(['status' => 'expired'] + $session);
        }

        return self::json($session);
    }

    private function save(array $session): array
    {
        $item = $this->cache->getItem($this->key($session['id']));
        $this->cache->save($item->set($session)->expiresAfter(isset($session['invoices']) ? null : 7 * 86400));

        return $session;
    }

    private function key(string $id): string
    {
        return 'local_stripe.'.preg_replace('/[^A-Za-z0-9_]/', '', $id);
    }

    private static function json(array $data, int $status = 200): MockResponse
    {
        return new MockResponse(json_encode($data), ['http_code' => $status, 'response_headers' => ['content-type' => 'application/json']]);
    }
}

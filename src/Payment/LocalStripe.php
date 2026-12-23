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
        if ('open' === ($session['status'] ?? null)) {
            $this->save(['status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => ['id' => 'pi_'.$id, 'status' => 'succeeded']] + $session);
        }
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
                'currency' => $item['currency'],
                'success_url' => $body['success_url'],
                'cancel_url' => $body['cancel_url'],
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
        $this->cache->save($item->set($session)->expiresAfter(7 * 86400));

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

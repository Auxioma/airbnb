<?php

namespace App\Tests;

use Symfony\Component\HttpClient\Response\MockResponse;

/** Remplace l'API de Stripe. L'état est statique, car le noyau redémarre entre deux requêtes. */
final class FakeStripe
{
    /** @var array<string, array<string, mixed>> */
    public static array $sessions = [];
    /** @var list<array{string, string, ?string, array<string, mixed>}> méthode, chemin, compte connecté, corps */
    public static array $calls = [];
    public static bool $offline = false;
    public static string $capability = 'active';

    public static function reset(): void
    {
        self::$sessions = self::$calls = [];
        self::$offline = false;
        self::$capability = 'active';
    }

    public static function pay(string $id): void
    {
        self::$sessions[$id] = ['status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => ['id' => 'pi_'.$id, 'status' => 'succeeded']] + self::$sessions[$id];
    }

    /** @return list<array{string, string, ?string, array<string, mixed>}> */
    public static function callsTo(string $path): array
    {
        return array_values(array_filter(self::$calls, static fn (array $c): bool => $c[0].' '.$c[1] === $path));
    }

    public function __invoke(string $method, string $url, array $options): MockResponse
    {
        $path = parse_url($url, \PHP_URL_PATH);
        $account = isset($options['normalized_headers']['stripe-account']) ? substr($options['normalized_headers']['stripe-account'][0], \strlen('Stripe-Account: ')) : null;
        $body = [];
        if (\is_string($options['body'] ?? null) && '' !== $options['body']) {
            str_starts_with($options['body'], '{') ? $body = json_decode($options['body'], true) : parse_str($options['body'], $body);
        }
        self::$calls[] = [$method, $path, $account, $body];
        if (self::$offline) {
            return new MockResponse('', ['error' => 'hors ligne']);
        }
        if ('/v2/core/accounts' === $path) {
            return self::json(['id' => 'acct_new']);
        }
        if ('/v2/core/account_links' === $path) {
            return self::json(['url' => 'https://accounts.stripe.com/r/'.$body['account']]);
        }
        if (str_starts_with($path, '/v2/core/accounts/')) {
            return self::json(['configuration' => ['merchant' => ['capabilities' => ['card_payments' => ['status' => self::$capability]]]]]);
        }
        if ('/v1/refunds' === $path) {
            return self::json(['id' => 're_'.$body['payment_intent'], 'status' => 'succeeded']);
        }
        if ('/v1/checkout/sessions' === $path) {
            $id = 'cs_'.\count(self::$sessions);
            self::$sessions[$id] = ['id' => $id, 'url' => 'https://checkout.stripe.com/c/'.$id, 'status' => 'open', 'payment_status' => 'unpaid', 'payment_intent' => null];

            return self::json(self::$sessions[$id]);
        }
        $id = explode('/', $path)[4];
        if (str_ends_with($path, '/expire')) {
            if ('open' !== self::$sessions[$id]['status']) {
                return self::json(['error' => ['message' => 'not open']], 400);
            }
            self::$sessions[$id]['status'] = 'expired';
        }

        return self::json(self::$sessions[$id]);
    }

    private static function json(array $data, int $status = 200): MockResponse
    {
        return new MockResponse(json_encode($data), ['http_code' => $status, 'response_headers' => ['content-type' => 'application/json']]);
    }
}

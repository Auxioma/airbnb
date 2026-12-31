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
    /** @var array<string, array<string, mixed>> */
    public static array $subscriptions = [];
    /** @var array<string, list<array<string, mixed>>> factures par abonnement */
    public static array $invoices = [];
    public static bool $offline = false;
    public static string $capability = 'active';
    public static string $refundStatus = 'succeeded';

    public static function reset(): void
    {
        self::$sessions = self::$calls = self::$subscriptions = self::$invoices = [];
        self::$offline = false;
        self::$capability = 'active';
        self::$refundStatus = 'succeeded';
    }

    public static function pay(string $id): void
    {
        self::$sessions[$id] = ['status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => ['id' => 'pi_'.$id, 'status' => 'succeeded']] + self::$sessions[$id];
    }

    /** Termine la page de paiement d'un abonnement et émet sa première facture. */
    public static function subscribe(string $session, string $status = 'active'): string
    {
        $id = 'sub_'.$session;
        self::$sessions[$session] = ['status' => 'complete', 'payment_status' => 'paid', 'subscription' => $id] + self::$sessions[$session];
        self::$subscriptions[$id] = [
            'id' => $id, 'status' => $status, 'cancel_at_period_end' => false, 'canceled_at' => null,
            'trial_end' => 'trialing' === $status ? strtotime('+14 days') : null,
            'items' => ['data' => [['current_period_start' => time(), 'current_period_end' => strtotime('+1 month')]]],
        ];
        self::$invoices[$id] = [];
        self::addInvoice($id, 'trialing' === $status ? 0 : 2280);

        return $id;
    }

    public static function addInvoice(string $subscription, int $total, string $status = 'paid'): string
    {
        $number = \count(self::$invoices[$subscription]) + 1;
        $id = 'in_'.$subscription.'_'.$number;
        self::$invoices[$subscription][] = [
            'id' => $id, 'number' => strtoupper($subscription).'-'.$number, 'status' => $status, 'total' => $total, 'total_excluding_tax' => intdiv($total * 5, 6),
            'created' => time(), 'due_date' => null, 'customer_name' => 'Client Facturé', 'customer_address' => ['line1' => '1 rue du Test', 'postal_code' => '74000', 'city' => 'Annecy', 'country' => 'FR'],
            'status_transitions' => ['paid_at' => 'paid' === $status ? time() : null],
        ];

        return $id;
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
        if (str_starts_with($path, '/v1/subscriptions/')) {
            $id = explode('/', $path)[3];
            if ('DELETE' === $method) {
                self::$subscriptions[$id]['status'] = 'canceled';
            }
            if (isset($body['cancel_at_period_end'])) {
                self::$subscriptions[$id]['cancel_at_period_end'] = 'true' === $body['cancel_at_period_end'];
            }

            return self::json(self::$subscriptions[$id]);
        }
        if ('/v1/coupons' === $path) {
            return self::json(['id' => 'coupon_'.$body['name']]);
        }
        if ('/v1/invoices/create_preview' === $path) {
            return self::json(['total' => 1520]);
        }
        if ('/v1/invoices' === $path) {
            return self::json(['data' => self::$invoices[$options['query']['subscription']]]);
        }
        if (str_starts_with($path, '/v1/invoices/')) {
            return self::json(['hosted_invoice_url' => 'https://invoice.stripe.com/'.explode('/', $path)[3]]);
        }
        if ('/v1/credit_notes' === $path) {
            $number = \count(self::callsTo('POST /v1/credit_notes'));

            return self::json(['id' => 'cn_'.$number, 'number' => 'CN-'.$number, 'total' => (int) $body['amount'], 'total_excluding_tax' => intdiv($body['amount'] * 5, 6), 'refunds' => [['refund' => ['id' => 're_cn_'.$number, 'status' => self::$refundStatus]]]]);
        }
        if (str_starts_with($path, '/v1/credit_notes/')) {
            return self::json(['pdf' => 'https://pay.stripe.com/credit_notes/'.explode('/', $path)[3]]);
        }
        if ('/v1/refunds' === $path) {
            return self::json(['id' => 're_'.$body['payment_intent'], 'status' => 'succeeded']);
        }
        if ('/v1/checkout/sessions' === $path) {
            $id = 'cs_'.\count(self::$sessions);
            self::$sessions[$id] = ['id' => $id, 'url' => 'https://checkout.stripe.com/c/'.$id, 'status' => 'open', 'payment_status' => 'unpaid', 'payment_intent' => null, 'subscription' => null];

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

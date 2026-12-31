<?php

namespace App\Payment;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Séjours : Stripe Connect en paiement direct : l'en-tête Stripe-Account crée le paiement
 * sur le compte du propriétaire. L'argent n'entre jamais sur le compte de la
 * plateforme. Aucune commission (application_fee_amount) n'est demandée.
 *
 * Abonnements des propriétaires : sans cet en-tête, le paiement va sur le compte de la plateforme.
 *
 * @see https://docs.stripe.com/connect/direct-charges
 */
final class StripeClient
{
    public const PROVIDER = 'stripe';

    private const API_VERSION = '2026-11-18.endive';
    private const SIGNATURE_TOLERANCE = 300;

    /**
     * Devises acceptées pour un paiement, les mêmes dans les pays d'Europe.
     *
     * @see https://docs.stripe.com/currencies#presentment-currencies
     */
    private const CURRENCIES = <<<'CODES'
        USD AED AFN ALL AMD ANG AOA ARS AUD AWG AZN BAM BBD BDT BIF BMD BND BOB BRL BSD BWP BYN BZD CAD CDF
        CHF CLP CNY COP CRC CVE CZK DJF DKK DOP DZD EGP ETB EUR FJD FKP GBP GEL GIP GMD GNF GTQ GYD HKD HNL
        HTG HUF IDR ILS INR ISK JMD JPY KES KGS KHR KMF KRW KYD KZT LAK LBP LKR LRD LSL MAD MDL MGA MKD MMK
        MNT MOP MUR MVR MWK MXN MYR MZN NAD NGN NIO NOK NPR NZD PAB PEN PGK PHP PKR PLN PYG QAR RON RSD RUB
        RWF SAR SBD SCR SEK SGD SHP SLE SOS SRD STD SZL THB TJS TOP TRY TTD TWD TZS UAH UGX UYU UZS VND VUV
        WST XAF XCD XCG XOF XPF YER ZAR ZMW
        CODES;

    /**
     * Devises sans centimes chez Stripe. ISK et UGX n'en ont pas non plus, mais Stripe les compte avec deux décimales.
     *
     * @see https://docs.stripe.com/currencies#zero-decimal
     */
    private const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ClockInterface $clock,
        #[Autowire(env: 'STRIPE_SECRET_KEY')] #[\SensitiveParameter] private readonly string $secretKey,
        #[Autowire(env: 'STRIPE_WEBHOOK_SECRET')] #[\SensitiveParameter] private readonly string $webhookSecret,
        #[Autowire(env: 'STRIPE_PLATFORM_WEBHOOK_SECRET')] #[\SensitiveParameter] private readonly string $platformWebhookSecret = '',
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== $this->secretKey;
    }

    public static function supports(string $currency): bool
    {
        return \in_array($currency, preg_split('/\s+/', self::CURRENCIES), true);
    }

    /**
     * Convertit un montant de la base, compté avec $minorUnit décimales, vers les unités de Stripe.
     * Les deux diffèrent pour HUF ou ISK : 0 décimale en base, 2 chez Stripe.
     */
    public static function toAmount(int $amountMinor, int $minorUnit, string $currency): int
    {
        return (int) round($amountMinor * 10 ** ((\in_array($currency, self::ZERO_DECIMAL, true) ? 0 : 2) - $minorUnit));
    }

    /**
     * Seul le pays est transmis : une plateforme française doit passer par un "account token"
     * pour envoyer le nom ou l'e-mail du propriétaire. Il les saisit lui-même chez Stripe.
     *
     * @see https://docs.stripe.com/connect/account-tokens
     */
    public function createAccount(string $country, string $idempotencyKey): string
    {
        return $this->request('POST', '/v2/core/accounts', ['json' => [
            'identity' => ['country' => strtolower($country)],
            'configuration' => ['merchant' => ['capabilities' => ['card_payments' => ['requested' => true]]]],
            // Stripe prélève ses frais sur le propriétaire et porte le risque de solde négatif.
            'defaults' => ['responsibilities' => ['fees_collector' => 'stripe', 'losses_collector' => 'stripe']],
            'dashboard' => 'full',
        ]], idempotencyKey: $idempotencyKey)['id'];
    }

    /** Page de Stripe où le propriétaire remplit son dossier. L'adresse ne sert qu'une fois. */
    public function createOnboardingUrl(string $account, string $returnUrl, string $refreshUrl): string
    {
        return $this->request('POST', '/v2/core/account_links', ['json' => [
            'account' => $account,
            'use_case' => ['type' => 'account_onboarding', 'account_onboarding' => ['return_url' => $returnUrl, 'refresh_url' => $refreshUrl]],
        ]])['url'];
    }

    public function canReceivePayments(string $account): bool
    {
        $data = $this->request('GET', '/v2/core/accounts/'.rawurlencode($account), ['query' => ['include' => ['configuration.merchant']]]);

        return 'active' === ($data['configuration']['merchant']['capabilities']['card_payments']['status'] ?? null);
    }

    /**
     * Les moyens de paiement proposés (carte, Wero...) sont ceux que le propriétaire active chez Stripe.
     * Avec Adaptive Pricing, le voyageur peut payer dans sa devise locale. Stripe ajoute ses frais de change
     * au prix du voyageur. Le propriétaire reçoit $amountMinor dans $currency, et un remboursement garde le même taux.
     *
     * @see https://docs.stripe.com/connect/currencies/adaptive-pricing
     *
     * @param int $amountMinor en unités de Stripe, voir toAmount()
     *
     * @return array{id: string, url: string}
     */
    public function createCheckout(string $account, string $reference, string $label, int $amountMinor, string $currency, string $email, \DateTimeImmutable $expiresAt, string $successUrl, string $cancelUrl, string $idempotencyKey): array
    {
        return $this->request('POST', '/v1/checkout/sessions', ['body' => [
            'mode' => 'payment',
            'line_items' => [['quantity' => 1, 'price_data' => [
                'currency' => strtolower($currency),
                'unit_amount' => $amountMinor,
                'product_data' => ['name' => $label],
            ]]],
            'adaptive_pricing' => ['enabled' => 'true'],
            'client_reference_id' => $reference,
            'customer_email' => $email,
            'expires_at' => $expiresAt->getTimestamp(),
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ]], $account, $idempotencyKey);
    }

    /** @return array{id: string, url: string} */
    public function createSubscriptionCheckout(string $reference, string $label, int $amountMinor, string $currency, string $interval, int $intervalCount, int $trialDays, string $email, string $returnUrl, string $idempotencyKey, ?string $coupon = null): array
    {
        return $this->request('POST', '/v1/checkout/sessions', ['body' => [
            'mode' => 'subscription',
            'line_items' => [['quantity' => 1, 'price_data' => [
                'currency' => strtolower($currency),
                'unit_amount' => $amountMinor,
                'recurring' => ['interval' => $interval, 'interval_count' => $intervalCount],
                'product_data' => ['name' => $label],
            ]]],
            'client_reference_id' => $reference,
            'customer_email' => $email,
            // La facture doit porter l'adresse du client.
            'billing_address_collection' => 'required',
            'success_url' => $returnUrl,
            'cancel_url' => $returnUrl,
        ] + ($trialDays ? ['subscription_data' => ['trial_period_days' => $trialDays]] : []) + ($coupon ? ['discounts' => [['coupon' => $coupon]]] : [])], idempotencyKey: $idempotencyKey);
    }

    /** @param bool $forever faux : la réduction ne porte que sur le premier paiement */
    public function createCoupon(string $name, int $percentOff, bool $forever, string $idempotencyKey): string
    {
        return $this->request('POST', '/v1/coupons', ['body' => ['name' => $name, 'percent_off' => $percentOff, 'duration' => $forever ? 'forever' : 'once', 'max_redemptions' => 1]], idempotencyKey: $idempotencyKey)['id'];
    }

    public function getNextAmount(string $subscription): int
    {
        return $this->request('POST', '/v1/invoices/create_preview', ['body' => ['subscription' => $subscription]])['total'];
    }

    /** @return array<string, mixed> */
    public function getSubscription(string $id): array
    {
        return $this->request('GET', '/v1/subscriptions/'.rawurlencode($id), []);
    }

    public function setCancelAtPeriodEnd(string $id, bool $cancel): void
    {
        $this->request('POST', '/v1/subscriptions/'.rawurlencode($id), ['body' => ['cancel_at_period_end' => $cancel ? 'true' : 'false']]);
    }

    /** Arrêt immédiat, sans prorata : un remboursement se fait à part. */
    public function cancelSubscription(string $id): void
    {
        $this->request('DELETE', '/v1/subscriptions/'.rawurlencode($id), []);
    }

    /** @return list<array<string, mixed>> les dernières factures d'un abonnement */
    public function getInvoices(string $subscription): array
    {
        return $this->request('GET', '/v1/invoices', ['query' => ['subscription' => $subscription, 'limit' => 100]])['data'];
    }

    /** Page de Stripe où le client télécharge la facture, ou la paie. */
    public function getInvoiceUrl(string $id): ?string
    {
        return $this->request('GET', '/v1/invoices/'.rawurlencode($id), [])['hosted_invoice_url'] ?? null;
    }

    /**
     * Émet un avoir et rembourse la même somme, prise sur le solde de la plateforme.
     *
     * @see https://docs.stripe.com/api/credit_notes/create
     *
     * @return array{id: string, number: string, total: int, total_excluding_tax: ?int, refunds: list<array{refund: array{id: string, status: string}}>}
     */
    public function refundInvoice(string $invoice, int $amountMinor, string $idempotencyKey): array
    {
        // Le site envoie son propre e-mail, dans la langue de l'hôte.
        return $this->request('POST', '/v1/credit_notes', ['body' => ['invoice' => $invoice, 'amount' => $amountMinor, 'refund_amount' => $amountMinor, 'email_type' => 'none', 'expand' => ['refunds.refund']]], idempotencyKey: $idempotencyKey);
    }

    /** Fichier PDF de l'avoir. */
    public function getCreditNoteUrl(string $id): ?string
    {
        return $this->request('GET', '/v1/credit_notes/'.rawurlencode($id), [])['pdf'] ?? null;
    }

    /** @return array{status: string, payment_status: string, url: ?string, payment_intent: ?array{id: string, status: string}, subscription: ?string} */
    public function getCheckout(?string $account, string $id): array
    {
        return $this->request('GET', '/v1/checkout/sessions/'.rawurlencode($id), ['query' => ['expand' => ['payment_intent']]], $account);
    }

    public function expireCheckout(?string $account, string $id): void
    {
        $this->request('POST', '/v1/checkout/sessions/'.rawurlencode($id).'/expire', [], $account);
    }

    /** Remboursement total, pris sur le solde du propriétaire. @return array{id: string, status: string} */
    public function refund(string $account, string $paymentIntent, string $idempotencyKey): array
    {
        return $this->request('POST', '/v1/refunds', ['body' => ['payment_intent' => $paymentIntent]], $account, $idempotencyKey);
    }

    /**
     * @return array<string, mixed>|null null si la signature est invalide ou trop ancienne
     *
     * @see https://docs.stripe.com/webhooks#verify-manually
     */
    public function readEvent(string $payload, string $signatureHeader): ?array
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = explode('=', trim($part), 2) + [1 => ''];
            if ('t' === $key) {
                $timestamp = $value;
            } elseif ('v1' === $key) {
                $signatures[] = $value;
            }
        }
        if (!ctype_digit((string) $timestamp) || abs($this->clock->now()->getTimestamp() - (int) $timestamp) > self::SIGNATURE_TOLERANCE) {
            return null;
        }
        // Stripe envoie les événements des comptes connectés et ceux de la plateforme avec deux secrets différents.
        $expected = array_map(static fn (string $secret): string => hash_hmac('sha256', $timestamp.'.'.$payload, $secret), array_filter([$this->webhookSecret, $this->platformWebhookSecret]));
        if (!array_any($signatures, static fn (string $s): bool => array_any($expected, static fn (string $e): bool => hash_equals($e, $s)))) {
            return null;
        }
        $event = json_decode($payload, true);

        return \is_array($event) && isset($event['id'], $event['type']) ? $event : null;
    }

    private function request(string $method, string $path, array $options, ?string $account = null, ?string $idempotencyKey = null): array
    {
        if (!$this->isConfigured()) {
            throw new PaymentException('STRIPE_SECRET_KEY est vide.', true);
        }
        $options += ['auth_bearer' => $this->secretKey, 'timeout' => 20];
        $options['headers'] = array_filter([
            'Stripe-Version' => self::API_VERSION,
            'Stripe-Account' => $account,
            'Idempotency-Key' => $idempotencyKey,
        ]);

        try {
            return $this->httpClient->request($method, 'https://api.stripe.com'.$path, $options)->toArray();
        } catch (HttpExceptionInterface $e) {
            $status = $e->getResponse()->getStatusCode();
            $error = $e->getResponse()->toArray(false)['error'] ?? [];
            // 409 : une requête avec la même clé est en cours, son résultat est inconnu.
            throw new PaymentException(\sprintf('Stripe %d (%s) : %s', $status, $path, $error['message'] ?? $error['code'] ?? ''), $status < 500 && !\in_array($status, [409, 429], true), $e);
        } catch (ExceptionInterface $e) {
            throw new PaymentException('Stripe ne répond pas : '.$e->getMessage(), false, $e);
        }
    }
}

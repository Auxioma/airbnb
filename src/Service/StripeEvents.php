<?php

namespace App\Service;

use App\Entity\Billing\PaymentTransaction;
use App\Entity\Billing\ProviderWebhookEvent;
use App\Entity\Billing\Refund;
use App\Enum\RefundStatus;
use App\Enum\WebhookStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/** Traite les événements Stripe des comptes des propriétaires et de la plateforme. Un événement reçu deux fois n'a qu'un effet. */
final class StripeEvents
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PaymentAccounts $accounts,
        private readonly BookingManager $bookings,
        private readonly Subscriptions $subscriptions,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @param array<string, mixed> $event événement dont la signature est vérifiée */
    public function handle(array $event): void
    {
        $provider = $this->accounts->getProvider();
        $object = $event['data']['object'] ?? [];
        // Le reste de l'événement contient des données personnelles du voyageur.
        $payload = ['account' => $event['account'] ?? null, 'object' => $object['id'] ?? null];
        $this->em->getConnection()->executeStatement(
            'INSERT INTO provider_webhook_events (id, provider_id, provider_event_id, event_type, payload, received_at) VALUES (gen_random_uuid(), ?, ?, ?, ?, ?) ON CONFLICT (provider_id, provider_event_id) DO NOTHING',
            [(string) $provider->id, $event['id'], $event['type'], json_encode($payload), $this->clock->now()->format('Y-m-d H:i:sO')],
        );
        $record = $this->em->getRepository(ProviderWebhookEvent::class)->findOneBy(['provider' => $provider, 'providerEventId' => $event['id']]);
        if (\in_array($record->status, [WebhookStatus::Processed, WebhookStatus::Ignored], true)) {
            return;
        }
        ++$record->attemptCount;
        $record->status = WebhookStatus::Failed;
        $this->em->flush();

        $record->status = $this->apply($event['type'], $object, $payload['account']) ? WebhookStatus::Processed : WebhookStatus::Ignored;
        $record->processedAt = $this->clock->now();
        $this->em->flush();
    }

    private function apply(string $type, array $object, ?string $account): bool
    {
        if (null !== $account && str_starts_with($type, 'checkout.session.')) {
            $payment = $this->em->getRepository(PaymentTransaction::class)->findOneBy(['provider' => $this->accounts->getProvider(), 'providerTransactionId' => $object['id']]);
            if (!$payment?->booking || !$this->isFrom($account, $payment)) {
                return false;
            }
            // L'état est relu chez Stripe, car les événements peuvent arriver dans le désordre.
            $this->bookings->synchronise($payment->booking);

            return true;
        }
        if (\in_array($type, ['refund.updated', 'refund.failed'], true)) {
            $refund = $this->em->getRepository(Refund::class)->findOneBy(['providerRefundId' => $object['id']]);
            if (!$refund || !$this->isFrom($account, $refund->paymentTransaction)) {
                return false;
            }
            $refund->status = SubscriptionRefunds::toStatus($object['status'] ?? null) ?? $refund->status;
            if (RefundStatus::Failed === $refund->status) {
                $this->logger->critical(null === $account ? 'Le remboursement {id} a échoué : la plateforme doit rembourser l’hôte par virement.' : 'Le remboursement {id} a échoué : le propriétaire doit rembourser le voyageur.', ['id' => $object['id']]);
            }

            return true;
        }

        return null === $account && $this->applyToSubscription($type, $object);
    }

    /** Les événements de la plateforme ne concernent que les abonnements des propriétaires. */
    private function applyToSubscription(string $type, array $object): bool
    {
        $id = match (true) {
            str_starts_with($type, 'checkout.session.'), str_starts_with($type, 'customer.subscription.') => $object['id'] ?? null,
            str_starts_with($type, 'invoice.') => $object['parent']['subscription_details']['subscription'] ?? null,
            default => null,
        };
        $subscription = null === $id ? null : $this->subscriptions->findByProviderId($id);
        if (!$subscription) {
            return false;
        }
        $this->subscriptions->synchronise($subscription);

        return true;
    }

    /** @param string|null $account null pour la plateforme, qui encaisse seulement les abonnements */
    private function isFrom(?string $account, PaymentTransaction $payment): bool
    {
        if (null === $account || !$payment->booking) {
            return null === $account && null !== $payment->subscription;
        }

        return $account === $this->accounts->find($payment->booking->ownerProfile)?->providerAccountId;
    }
}

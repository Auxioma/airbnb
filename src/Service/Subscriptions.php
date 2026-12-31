<?php

namespace App\Service;

use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\Audit\AuditLog;
use App\Entity\Billing\Invoice;
use App\Entity\Billing\InvoiceLine;
use App\Entity\Billing\PaymentTransaction;
use App\Entity\Billing\Subscription;
use App\Entity\Billing\SubscriptionItem;
use App\Entity\Billing\SubscriptionPlan;
use App\Entity\Catalog\Listing;
use App\Enum\InvoiceStatus;
use App\Enum\ListingStatus;
use App\Enum\PaymentPurpose;
use App\Enum\PaymentStatus;
use App\Enum\SubscriptionItemStatus;
use App\Enum\SubscriptionNoticeType;
use App\Enum\SubscriptionStatus as Status;
use App\Message\SubscriptionNotice;
use App\Payment\PaymentException;
use App\Payment\StripeClient;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Abonnements de publication, payés à la plateforme par le propriétaire.
 *
 * Stripe décide de l'état d'un abonnement : ce service le relit et l'applique aux annonces.
 * Une annonce en ligne occupe une place de l'abonnement. Tant qu'aucune offre n'est en
 * vente, la publication est gratuite. Une annonce mise en ligne avant la première offre le reste.
 *
 * Toute action verrouille d'abord le propriétaire.
 */
final class Subscriptions
{
    /** États qui permettent de publier. */
    private const OPEN = [Status::Trialing, Status::Active, Status::PastDue];
    private const REMINDER = '+7 days';
    /** Annonce retirée parce que l'abonnement est impayé. */
    private const PAUSED = 'listing.unpaid';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StripeClient $stripe,
        private readonly PaymentAccounts $accounts,
        private readonly Promotions $promotions,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly MessageBusInterface $bus,
    ) {
    }

    /** @return list<SubscriptionPlan> offres en vente */
    public function findPlans(): array
    {
        return $this->em->getRepository(SubscriptionPlan::class)->findBy(['isActive' => true], ['priceAmountMinor' => 'ASC', 'code' => 'ASC']);
    }

    public function isRequired(): bool
    {
        return 0 < $this->em->getRepository(SubscriptionPlan::class)->count(['isActive' => true]);
    }

    public function findCurrent(OwnerProfile $owner): ?Subscription
    {
        return $this->em->getRepository(Subscription::class)->findOneBy(['ownerProfile' => $owner, 'status' => [...self::OPEN, Status::Suspended]], ['startedAt' => 'DESC']);
    }

    /** @return list<Invoice> */
    public function findInvoices(OwnerProfile $owner): array
    {
        return $this->em->createQuery('SELECT i FROM '.Invoice::class.' i JOIN i.subscription s WHERE s.ownerProfile = :owner AND i.status <> :draft ORDER BY i.issuedAt DESC')
            ->setParameter('owner', $owner)->setParameter('draft', InvoiceStatus::Draft)->getResult();
    }

    /** L'essai n'est donné qu'une fois par propriétaire. */
    public function canTry(OwnerProfile $owner): bool
    {
        return 0 === $this->em->createQuery('SELECT COUNT(s.id) FROM '.Subscription::class.' s WHERE s.ownerProfile = :owner AND s.trialEndsAt IS NOT NULL')
            ->setParameter('owner', $owner)->getSingleScalarResult();
    }

    public function countListings(Subscription $subscription): int
    {
        return $this->em->getRepository(SubscriptionItem::class)->count(['subscription' => $subscription, 'endedAt' => null]);
    }

    public function getPhotoLimit(OwnerProfile $owner): int
    {
        return min(ListingPhotos::MAX_COUNT, $this->findCurrent($owner)->subscriptionPlan->photoQuota ?? ListingPhotos::MAX_COUNT);
    }

    /** @return string adresse de la page de paiement */
    public function subscribe(OwnerProfile $owner, SubscriptionPlan $plan, User $user, string $returnUrl, string $label, string $code = ''): string
    {
        // Le propriétaire a peut-être payé sur une page ouverte avant.
        $this->synchronisePending($owner);

        return $this->locked($owner, function () use ($owner, $plan, $user, $returnUrl, $label, $code): string {
            if (!$plan->isActive) {
                throw new SubscriptionException(SubscriptionException::PLAN_CLOSED);
            }
            if ($this->findCurrent($owner)) {
                throw new SubscriptionException(SubscriptionException::ALREADY_SUBSCRIBED);
            }
            $promotion = '' === trim($code) ? null : $this->promotions->redeem($code, $owner);
            // Une seule page de paiement reste ouverte : le propriétaire ne peut pas payer deux abonnements.
            foreach ($this->findPending($owner) as $pending) {
                $this->stripe->expireCheckout(null, $pending->providerCheckoutId);
                $this->em->remove($pending);
            }

            $now = $this->clock->now();
            $subscription = new Subscription();
            $subscription->ownerProfile = $owner;
            $subscription->subscriptionPlan = $plan;
            $subscription->subscribedBy = $user;
            $subscription->currency = $plan->currency;
            $subscription->unitPriceAmountMinor = $plan->priceAmountMinor;
            $subscription->startedAt = $subscription->currentPeriodStart = $now;
            $subscription->currentPeriodEnd = $now->modify(\sprintf('+%d %s', $plan->intervalCount, $plan->billingInterval->value));
            $subscription->provider = StripeClient::PROVIDER;
            $subscription->promotionCode = $promotion;
            // Un coupon par souscription : une modification du code ne change pas un abonnement en cours.
            $coupon = $promotion ? $this->stripe->createCoupon($promotion->code, $promotion->percentOff, $promotion->isRecurring, 'coupon-'.$subscription->id) : null;
            $checkout = $this->stripe->createSubscriptionCheckout((string) $subscription->id, $label, $plan->priceAmountMinor, $plan->currency->code, $plan->billingInterval->value, $plan->intervalCount, $this->canTry($owner) ? $plan->trialDays : 0, $user->email, $returnUrl, 'subscription-'.$subscription->id, $coupon);
            $subscription->providerCheckoutId = $checkout['id'];
            $this->em->persist($subscription);

            return $checkout['url'];
        });
    }

    /** Demande les souscriptions non terminées à Stripe, par exemple au retour de la page de paiement. */
    public function synchronisePending(OwnerProfile $owner): void
    {
        foreach ($this->findPending($owner) as $subscription) {
            $this->synchronise($subscription);
        }
    }

    /** L'abonnement s'arrête à la fin de la période payée, ou reprend avant cette date. */
    public function setCancelled(Subscription $subscription, bool $cancelled): void
    {
        if (!$this->isStoppable($subscription)) {
            return;
        }
        $this->stripe->setCancelAtPeriodEnd($subscription->providerSubscriptionId, $cancelled);
        $this->synchronise($subscription);
    }

    /** L'abonnement s'arrête tout de suite et ses annonces ne sont plus couvertes. */
    public function stop(Subscription $subscription): void
    {
        if ($this->isStoppable($subscription)) {
            $this->stripe->cancelSubscription($subscription->providerSubscriptionId);
            $this->synchronise($subscription);
        }
    }

    public function isStoppable(Subscription $subscription): bool
    {
        return $this->isManaged($subscription) && \in_array($subscription->status, [...self::OPEN, Status::Suspended], true);
    }

    /** Les abonnements de démonstration n'existent pas chez Stripe. */
    public function isManaged(Subscription $subscription): bool
    {
        return StripeClient::PROVIDER === $subscription->provider && null !== $subscription->providerSubscriptionId;
    }

    /** Relit l'abonnement et ses factures chez Stripe. Peut être appelé plusieurs fois. */
    public function synchronise(Subscription $subscription): void
    {
        if (StripeClient::PROVIDER !== $subscription->provider) {
            return;
        }
        $this->locked($subscription->ownerProfile, function () use ($subscription): void {
            // Une autre requête a pu supprimer cette souscription avant le verrou.
            if (!$this->em->getConnection()->fetchOne('SELECT 1 FROM subscriptions WHERE id = ?', [(string) $subscription->id])) {
                return;
            }
            $this->em->refresh($subscription);
            $id = $subscription->providerSubscriptionId;
            if (!$id) {
                $checkout = $this->stripe->getCheckout(null, $subscription->providerCheckoutId);
                if ('expired' === $checkout['status']) {
                    $this->em->remove($subscription);

                    return;
                }
                if ('complete' !== $checkout['status'] || !$checkout['subscription']) {
                    return;
                }
                $id = $checkout['subscription'];
            }
            // Tout est lu avant la première modification : une coupure ne laisse pas un état partiel.
            $data = $this->stripe->getSubscription($id);
            $invoices = $this->stripe->getInvoices($id);
            $subscription->providerSubscriptionId = $id;
            $this->apply($subscription, $data);
            foreach ($invoices as $data) {
                $this->recordInvoice($subscription, $data);
            }
        });
    }

    /** Montant du prochain paiement, avec la réduction et la taxe. */
    public function getNextAmount(Subscription $subscription): int
    {
        return $this->isManaged($subscription) ? $this->stripe->getNextAmount($subscription->providerSubscriptionId) : $subscription->unitPriceAmountMinor;
    }

    /** @return string|null page de Stripe où la facture se télécharge ou se paie */
    public function getInvoiceUrl(Invoice $invoice): ?string
    {
        return $this->stripe->getInvoiceUrl($invoice->providerInvoiceId);
    }

    public function findByProviderId(string $id): ?Subscription
    {
        return $this->em->createQuery('SELECT s FROM '.Subscription::class.' s WHERE s.provider = :provider AND (s.providerSubscriptionId = :id OR s.providerCheckoutId = :id)')
            ->setParameter('provider', StripeClient::PROVIDER)->setParameter('id', $id)->getOneOrNullResult();
    }

    /**
     * Relit les abonnements dont l'état a pu changer sans webhook, et retire les annonces à la fin de la période de grâce.
     *
     * @return int nombre d'abonnements relus
     */
    public function process(): int
    {
        $subscriptions = $this->em->createQuery('SELECT s FROM '.Subscription::class.' s WHERE s.provider = :provider AND (s.status IN (:waiting) OR (s.status IN (:open) AND s.currentPeriodEnd <= :now))')
            ->setParameter('provider', StripeClient::PROVIDER)
            ->setParameter('waiting', [Status::Pending, Status::PastDue, Status::Suspended])
            ->setParameter('open', self::OPEN)
            ->setParameter('now', $this->clock->now(), Types::DATETIMETZ_IMMUTABLE)->getResult();
        $count = 0;
        foreach ($subscriptions as $subscription) {
            try {
                $this->synchronise($subscription);
                ++$count;
            } catch (PaymentException $e) {
                $this->logger->error('Abonnement {id} non relu : {message}', ['id' => (string) $subscription->id, 'message' => $e->getMessage()]);
            }
        }

        return $count;
    }

    /** @return int nombre de rappels envoyés avant la fin d'une période */
    public function sendReminders(): int
    {
        $now = $this->clock->now();
        $subscriptions = $this->em->createQuery('SELECT s FROM '.Subscription::class.' s WHERE s.provider = :provider AND s.status IN (:statuses) AND s.currentPeriodEnd > :now AND s.currentPeriodEnd <= :limit AND (s.remindedAt IS NULL OR s.remindedAt < s.currentPeriodStart)')
            ->setParameter('provider', StripeClient::PROVIDER)->setParameter('statuses', [Status::Trialing, Status::Active])
            ->setParameter('now', $now, Types::DATETIMETZ_IMMUTABLE)->setParameter('limit', $now->modify(self::REMINDER), Types::DATETIMETZ_IMMUTABLE)->getResult();
        foreach ($subscriptions as $subscription) {
            $subscription->remindedAt = $now;
            $this->em->flush();
            $this->notify($subscription, SubscriptionNoticeType::Renewal);
        }

        return \count($subscriptions);
    }

    /** @return bool vrai si l'annonce peut être mise en ligne. Elle occupe alors une place de l'abonnement. */
    public function cover(Listing $listing): bool
    {
        return $this->locked($listing->ownerProfile, function () use ($listing): bool {
            $item = $this->em->getRepository(SubscriptionItem::class)->findOneBy(['listing' => $listing, 'endedAt' => null]);
            if (!$item) {
                $current = $this->findCurrent($listing->ownerProfile);
                if ($current && \in_array($current->status, self::OPEN, true) && 0 !== $this->countFreePlaces($current)) {
                    $this->addItem($current, $listing);

                    return true;
                }
            } elseif (\in_array($item->subscription->status, self::OPEN, true)) {
                return true;
            }

            return !$this->isRequired();
        });
    }

    /** Libère la place d'une annonce masquée. */
    public function release(Listing $listing): void
    {
        if ($item = $this->em->getRepository(SubscriptionItem::class)->findOneBy(['listing' => $listing, 'endedAt' => null])) {
            $this->endItem($item);
        }
    }

    /** @param array<string, mixed> $data abonnement lu chez Stripe */
    private function apply(Subscription $subscription, array $data): void
    {
        $now = $this->clock->now();
        $previous = $subscription->status;
        $period = $data['items']['data'][0];
        $subscription->currentPeriodStart = self::date($period['current_period_start']);
        $subscription->currentPeriodEnd = self::date($period['current_period_end']);
        $subscription->trialEndsAt = isset($data['trial_end']) ? self::date($data['trial_end']) : null;
        $subscription->cancelAtPeriodEnd = $data['cancel_at_period_end'];
        $subscription->pastDueAt = \in_array($data['status'], ['past_due', 'unpaid'], true) ? $subscription->pastDueAt ?? $now : null;
        $subscription->status = match ($data['status']) {
            'trialing' => Status::Trialing,
            'active' => Status::Active,
            'past_due' => $subscription->pastDueAt->modify(\sprintf('+%d days', $subscription->subscriptionPlan->graceDays)) <= $now ? Status::Suspended : Status::PastDue,
            'unpaid', 'paused' => Status::Suspended,
            'canceled' => Status::Cancelled,
            'incomplete_expired' => Status::Expired,
            default => Status::Pending,
        };
        if (Status::Cancelled === $subscription->status) {
            $subscription->cancelledAt ??= isset($data['canceled_at']) ? self::date($data['canceled_at']) : $now;
        }

        match ($subscription->status) {
            Status::Trialing, Status::Active, Status::PastDue => $this->resumeListings($subscription, Status::Pending === $previous),
            Status::Suspended => $this->pauseListings($subscription),
            Status::Cancelled, Status::Expired => $this->endCoverage($subscription),
            Status::Pending => null,
        };
        $notice = match ($subscription->status) {
            Status::PastDue => SubscriptionNoticeType::PastDue,
            Status::Suspended => SubscriptionNoticeType::Suspended,
            Status::Cancelled => SubscriptionNoticeType::Ended,
            default => null,
        };
        if ($notice && $previous !== $subscription->status) {
            $this->notify($subscription, $notice);
        }
    }

    private function resumeListings(Subscription $subscription, bool $isNew): void
    {
        foreach ($this->findItems($subscription) as $item) {
            if ($this->isPaused($item->listing)) {
                $item->listing->status = ListingStatus::Published;
                $this->log($item->listing, 'listing.paid', $subscription);
            }
        }
        if (!$isNew) {
            return;
        }
        // Les annonces déjà en ligne prennent les premières places.
        $listings = $this->em->createQuery('SELECT l FROM '.Listing::class.' l WHERE l.ownerProfile = :owner AND l.status = :status AND l.deletedAt IS NULL AND l NOT IN (SELECT IDENTITY(i.listing) FROM '.SubscriptionItem::class.' i WHERE i.endedAt IS NULL) ORDER BY l.publishedAt')
            ->setParameter('owner', $subscription->ownerProfile)->setParameter('status', ListingStatus::Published)
            ->setMaxResults($this->countFreePlaces($subscription))->getResult();
        foreach ($listings as $listing) {
            $this->addItem($subscription, $listing);
        }
    }

    private function pauseListings(Subscription $subscription): void
    {
        foreach ($this->findItems($subscription) as $item) {
            if (ListingStatus::Published === $item->listing->status) {
                $item->listing->status = ListingStatus::Suspended;
                $this->log($item->listing, self::PAUSED, $subscription);
            }
        }
    }

    /** L'hôte peut remettre ses annonces en ligne avec un nouvel abonnement. Elles y restent si aucune offre n'est en vente. */
    private function endCoverage(Subscription $subscription): void
    {
        $status = $this->isRequired() ? ListingStatus::Archived : ListingStatus::Published;
        foreach ($this->findItems($subscription) as $item) {
            if (ListingStatus::Published === $item->listing->status || $this->isPaused($item->listing)) {
                $item->listing->status = $status;
                $this->log($item->listing, 'listing.subscription_ended', $subscription);
            }
            $this->endItem($item);
        }
    }

    /** Une annonce suspendue pour une autre raison le reste. */
    private function isPaused(Listing $listing): bool
    {
        return ListingStatus::Suspended === $listing->status
            && self::PAUSED === $this->em->getRepository(AuditLog::class)->findOneBy(['entityType' => 'listing', 'entityId' => $listing->id], ['id' => 'DESC'])?->action;
    }

    /** @return list<SubscriptionItem> */
    private function findItems(Subscription $subscription): array
    {
        return $this->em->getRepository(SubscriptionItem::class)->findBy(['subscription' => $subscription, 'endedAt' => null]);
    }

    /** @return list<Subscription> */
    private function findPending(OwnerProfile $owner): array
    {
        return $this->em->getRepository(Subscription::class)->findBy(['ownerProfile' => $owner, 'status' => Status::Pending, 'provider' => StripeClient::PROVIDER, 'providerSubscriptionId' => null]);
    }

    /** @return int|null null sans limite */
    private function countFreePlaces(Subscription $subscription): ?int
    {
        $quota = $subscription->subscriptionPlan->listingQuota;

        return null === $quota ? null : max(0, $quota - $this->countListings($subscription));
    }

    private function addItem(Subscription $subscription, Listing $listing): void
    {
        $item = new SubscriptionItem();
        $item->subscription = $subscription;
        $item->listing = $listing;
        $item->startedAt = $this->clock->now();
        $this->em->persist($item);
    }

    private function endItem(SubscriptionItem $item): void
    {
        $item->status = SubscriptionItemStatus::Ended;
        $item->endedAt = max($this->clock->now(), $item->startedAt);
    }

    /**
     * Stripe numérote la facture et calcule la taxe : les montants sont recopiés.
     *
     * @param array<string, mixed> $data
     */
    private function recordInvoice(Subscription $subscription, array $data): void
    {
        // La facture d'un essai gratuit est à zéro.
        if ('draft' === $data['status'] || !$data['total'] || !$data['number']) {
            return;
        }
        $invoice = $this->em->getRepository(Invoice::class)->findOneBy(['providerInvoiceId' => $data['id']]);
        if (!$invoice) {
            $owner = $subscription->ownerProfile;
            $address = $data['customer_address'] ?? [];
            $invoice = new Invoice();
            $invoice->providerInvoiceId = $data['id'];
            $invoice->publicNumber = $data['number'];
            $invoice->subscription = $subscription;
            $invoice->customerOrganization = $owner->organization;
            $invoice->customerUser = $owner->organization ? null : $owner->user;
            $invoice->currency = $subscription->currency;
            $invoice->subtotalMinor = $data['total_excluding_tax'] ?? $data['total'];
            $invoice->totalMinor = $data['total'];
            $invoice->taxTotalMinor = $invoice->totalMinor - $invoice->subtotalMinor;
            $invoice->issuedAt = self::date($data['created']);
            $invoice->dueAt = isset($data['due_date']) ? self::date($data['due_date']) : null;
            $invoice->billingAddressSnapshot = ['name' => $data['customer_name'] ?? $owner->publicName, 'line1' => $address['line1'] ?? null, 'postalCode' => $address['postal_code'] ?? null, 'city' => $address['city'] ?? null, 'country' => $address['country'] ?? null];
            $this->em->persist($invoice);

            $line = new InvoiceLine();
            $line->invoice = $invoice;
            $line->description = 'Abonnement '.($subscription->subscriptionPlan->translations['fr']->name ?? $subscription->subscriptionPlan->code);
            $line->quantity = '1';
            $line->unitAmountMinor = $invoice->subtotalMinor;
            $line->taxAmountMinor = $invoice->taxTotalMinor;
            $line->lineTotalMinor = $invoice->totalMinor;
            $line->sourceType = 'subscription';
            $line->sourceId = $subscription->id;
            $this->em->persist($line);
        }
        $wasPaid = InvoiceStatus::Paid === $invoice->status;
        $invoice->status = match ($data['status']) {
            'paid' => InvoiceStatus::Paid,
            'void' => InvoiceStatus::Void,
            default => InvoiceStatus::Issued,
        };
        if (InvoiceStatus::Paid !== $invoice->status || $wasPaid) {
            return;
        }
        $invoice->paidAt = self::date($data['status_transitions']['paid_at'] ?? $data['created']);
        if (!$subscription->subscribedBy) {
            return;
        }
        $payment = new PaymentTransaction();
        $payment->publicReference = 'P-'.strtoupper(bin2hex(random_bytes(6)));
        $payment->payerUser = $subscription->subscribedBy;
        $payment->purpose = PaymentPurpose::Subscription;
        $payment->subscription = $subscription;
        $payment->invoice = $invoice;
        $payment->currency = $invoice->currency;
        $payment->amountMinor = $invoice->totalMinor;
        $payment->status = PaymentStatus::Succeeded;
        $payment->provider = $this->accounts->getProvider();
        $payment->providerTransactionId = $data['id'];
        $payment->idempotencyKey = 'invoice-'.$data['id'];
        $this->em->persist($payment);
    }

    private function log(Listing $listing, string $action, Subscription $subscription): void
    {
        $log = new AuditLog();
        $log->action = $action;
        $log->entityType = 'listing';
        $log->entityId = $listing->id;
        $log->outcome = 'success';
        $log->metadata = ['subscription' => (string) $subscription->id];
        $this->em->persist($log);
    }

    private function notify(Subscription $subscription, SubscriptionNoticeType $type): void
    {
        $this->bus->dispatch(new SubscriptionNotice((string) $subscription->id, $type));
    }

    private static function date(int $timestamp): \DateTimeImmutable
    {
        return new \DateTimeImmutable('@'.$timestamp);
    }

    /** Pas de wrapInTransaction() : il ferme l'EntityManager, même après un simple refus. */
    private function locked(OwnerProfile $owner, callable $action): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $this->em->lock($owner, LockMode::PESSIMISTIC_WRITE);
            $result = $action();
            $this->em->flush();
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }
    }
}

<?php

namespace App\Service;

use App\Entity\Audit\AuditLog;
use App\Entity\Billing\Invoice;
use App\Entity\Billing\PaymentTransaction;
use App\Entity\Billing\Refund;
use App\Enum\OrganizationRole;
use App\Enum\PaymentPurpose;
use App\Enum\PaymentStatus;
use App\Enum\RefundStatus;
use App\Payment\StripeClient;
use App\Twig\LocaleExtension;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Remboursements des abonnements, pris sur le compte Stripe de la plateforme (section 11.3 du cahier des charges).
 *
 * L'hôte gère les remboursements des séjours : voir {@see BookingManager}.
 */
final class SubscriptionRefunds
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StripeClient $stripe,
        private readonly Subscriptions $subscriptions,
        private readonly HostBookings $hosts,
        private readonly Notifier $notifier,
        private readonly LocaleExtension $format,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @param list<Invoice> $invoices
     *
     * @return array<string, list<Refund>> remboursements par identifiant de facture, les plus anciens d'abord
     */
    public function findByInvoice(array $invoices): array
    {
        $refunds = $this->em->createQuery('SELECT r, p FROM '.Refund::class.' r JOIN r.paymentTransaction p WHERE p.invoice IN (:invoices) ORDER BY r.createdAt, r.id')
            ->setParameter('invoices', $invoices)->getResult();
        $byInvoice = [];
        foreach ($refunds as $refund) {
            $byInvoice[(string) $refund->paymentTransaction->invoice->id][] = $refund;
        }

        return $byInvoice;
    }

    /** @return list<Refund> avoirs émis pendant un mois */
    public function findCreditNotes(\DateTimeImmutable $month): array
    {
        return $this->em->createQuery('SELECT r, p, i FROM '.Refund::class.' r JOIN r.paymentTransaction p JOIN p.invoice i WHERE r.creditNoteNumber IS NOT NULL AND r.createdAt >= :start AND r.createdAt < :end ORDER BY r.createdAt, r.id')
            ->setParameter('start', $month, Types::DATETIMETZ_IMMUTABLE)->setParameter('end', $month->modify('+1 month'), Types::DATETIMETZ_IMMUTABLE)->getResult();
    }

    /** @return int montant qui peut encore être remboursé */
    public function getRemaining(Invoice $invoice): int
    {
        $payment = $this->findPayment($invoice);

        return $payment ? $payment->amountMinor - $this->sum($this->findRefunds($payment)) : 0;
    }

    /**
     * @param int $amountMinor taxe comprise
     *
     * @return bool faux si le montant dépasse ce qui reste à rembourser
     */
    public function refund(Invoice $invoice, int $amountMinor, string $reason, string $moderator): bool
    {
        $payment = $this->findPayment($invoice);
        if (!$payment) {
            return false;
        }
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            // Deux remboursements en même temps ne dépassent pas le montant payé.
            $this->em->lock($payment, LockMode::PESSIMISTIC_WRITE);
            $previous = $this->findRefunds($payment);
            if ($amountMinor < 1 || $amountMinor > $payment->amountMinor - $this->sum($previous)) {
                $connection->rollBack();

                return false;
            }
            $refund = new Refund();
            $refund->paymentTransaction = $payment;
            $refund->amountMinor = $amountMinor;
            $refund->reason = $reason;
            // Après une coupure, un nouvel essai retrouve le même avoir chez Stripe.
            $refund->idempotencyKey = 'refund-'.$payment->id.'-'.\count($previous);
            $creditNote = $this->stripe->refundInvoice($invoice->providerInvoiceId, $amountMinor, $refund->idempotencyKey);
            $refund->providerCreditNoteId = $creditNote['id'];
            $refund->creditNoteNumber = $creditNote['number'];
            $refund->taxAmountMinor = $creditNote['total'] - ($creditNote['total_excluding_tax'] ?? $creditNote['total']);
            $result = $creditNote['refunds'][0]['refund'];
            $refund->providerRefundId = $result['id'];
            $refund->status = self::toStatus($result['status']) ?? RefundStatus::Pending;
            $this->em->persist($refund);

            $log = new AuditLog();
            $log->action = 'subscription.refunded';
            $log->entityType = 'invoice';
            $log->entityId = $invoice->id;
            $log->outcome = RefundStatus::Failed === $refund->status ? 'failure' : 'success';
            $log->metadata = ['moderator' => $moderator, 'amount' => $amountMinor, 'reason' => $reason, 'credit_note' => $refund->creditNoteNumber];
            $this->em->persist($log);
            $this->em->flush();
            $connection->commit();
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }
        if (RefundStatus::Failed !== $refund->status) {
            $this->notify($invoice, $refund);
        }

        return true;
    }

    public function getCreditNoteUrl(Refund $refund): ?string
    {
        return $this->stripe->getCreditNoteUrl($refund->providerCreditNoteId);
    }

    /** @return RefundStatus|null null si l'état de Stripe ne change rien */
    public static function toStatus(?string $status): ?RefundStatus
    {
        return match ($status) {
            'succeeded' => RefundStatus::Succeeded,
            'failed', 'canceled' => RefundStatus::Failed,
            default => null,
        };
    }

    /** Les paiements de démonstration n'existent pas chez Stripe. */
    private function findPayment(Invoice $invoice): ?PaymentTransaction
    {
        if (!$invoice->providerInvoiceId || !$invoice->subscription || !$this->subscriptions->isManaged($invoice->subscription)) {
            return null;
        }

        return $this->em->getRepository(PaymentTransaction::class)->findOneBy(['invoice' => $invoice, 'purpose' => PaymentPurpose::Subscription, 'status' => PaymentStatus::Succeeded]);
    }

    /** @return list<Refund> */
    private function findRefunds(PaymentTransaction $payment): array
    {
        return $this->em->getRepository(Refund::class)->findBy(['paymentTransaction' => $payment]);
    }

    /**
     * Un remboursement échoué compte aussi : son avoir est déjà émis, et Stripe refuse un second avoir pour la même somme.
     *
     * @param list<Refund> $refunds
     */
    private function sum(array $refunds): int
    {
        return array_sum(array_map(static fn (Refund $r): int => $r->amountMinor, $refunds));
    }

    private function notify(Invoice $invoice, Refund $refund): void
    {
        $owner = $invoice->subscription->ownerProfile;
        foreach ($this->hosts->findManagers($owner, [OrganizationRole::Admin]) as $manager) {
            $this->notifier->send($manager, fn (): array => [
                'title' => $this->translator->trans('Remboursement de votre abonnement'),
                'text' => $this->translator->trans('Nous vous remboursons {amount}. Le délai dépend de votre moyen de paiement.', [
                    'amount' => $this->format->formatMoney($refund->amountMinor / 10 ** $invoice->currency->minorUnit, $invoice->currency->code),
                ]),
                'rows' => [
                    $this->translator->trans('Établissement') => $owner->publicName,
                    $this->translator->trans('Motif') => $refund->reason,
                ],
                'button' => $this->translator->trans('Abonnement'),
                'route' => 'app_host_subscriptions',
            ]);
        }
    }
}

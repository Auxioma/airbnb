<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Entity\Audit\AuditLog;
use App\Entity\Billing\OwnerPaymentAccount;
use App\Entity\Billing\PaymentTransaction;
use App\Entity\Billing\Refund;
use App\Entity\Booking\Booking;
use App\Entity\Booking\BookingStatusHistory;
use App\Entity\Catalog\Listing;
use App\Enum\BookingMode;
use App\Enum\BookingStatus as Status;
use App\Enum\PaymentPurpose;
use App\Enum\PaymentStatus;
use App\Enum\RefundStatus;
use App\Message\BookingStatusChanged;
use App\Payment\PaymentException;
use App\Payment\StripeClient;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Seul endroit où une réservation change d'état.
 *
 * - Réservation instantanée : accepted (dates bloquées, paiement en cours), puis confirmed.
 * - Sur demande : awaiting_owner (dates libres), accepted, puis confirmed.
 *
 * Toute action verrouille d'abord l'annonce. Deux actions sur le même logement
 * passent donc l'une après l'autre. La contrainte bookings_no_overlap reste le
 * dernier contrôle.
 */
final class BookingManager
{
    /** Action dans audit_logs. */
    public const CANCELLED_BY_MODERATOR = 'booking.cancelled';

    private const RESPONSE_DELAY = '+24 hours';
    /** Stripe demande au moins 30 minutes. La marge permet de renvoyer la requête après une coupure. */
    private const MINIMUM_PAYMENT_DELAY = '+35 minutes';

    private const TRANSITIONS = [
        'draft' => [Status::AwaitingOwner, Status::Accepted],
        'awaiting_owner' => [Status::Accepted, Status::Rejected, Status::Expired, Status::CancelledByGuest],
        'accepted' => [Status::Confirmed, Status::Expired, Status::CancelledByGuest, Status::CancelledByOwner],
        'confirmed' => [Status::CancelledByOwner, Status::Completed],
    ];

    /** Paiement refusé par Stripe pendant l'action en cours, à enregistrer après l'annulation de la transaction. */
    private ?PaymentTransaction $refusedPayment = null;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StayQuote $quote,
        private readonly PaymentAccounts $accounts,
        private readonly StripeClient $stripe,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly MessageBusInterface $bus,
    ) {
    }

    /** @param int $expectedTotalMinor total affiché au voyageur quand il a validé */
    public function create(Listing $listing, User $guest, \DateTimeImmutable $checkin, \DateTimeImmutable $checkout, int $guests, int $expectedTotalMinor): Booking
    {
        $this->releaseExpired($listing);

        return $this->locked($listing, function () use ($listing, $guest, $checkin, $checkout, $guests, $expectedTotalMinor): Booking {
            if (!$this->accounts->isBookable($listing)) {
                throw new BookingException(BookingException::CLOSED);
            }
            // Un formulaire envoyé deux fois ne crée qu'une réservation.
            $existing = $this->em->createQuery('SELECT b FROM '.Booking::class.' b WHERE b.listing = :listing AND b.guestUser = :guest AND b.checkinDate = :checkin AND b.checkoutDate = :checkout AND b.status IN (:statuses)')
                ->setParameter('listing', $listing)->setParameter('guest', $guest)
                ->setParameter('checkin', $checkin->format('Y-m-d'))->setParameter('checkout', $checkout->format('Y-m-d'))
                ->setParameter('statuses', [Status::AwaitingOwner, Status::Accepted, Status::Confirmed])
                ->setMaxResults(1)->getOneOrNullResult();
            if ($existing) {
                return $existing;
            }

            $quote = $this->quote->quote($listing, $checkin, $checkout, $guests);
            if ($quote['error']) {
                throw new BookingException(BookingException::UNAVAILABLE);
            }
            if ($quote['total_minor'] !== $expectedTotalMinor) {
                throw new BookingException(BookingException::PRICE_CHANGED);
            }

            $now = $this->clock->now();
            $booking = new Booking();
            $booking->publicReference = 'TM-'.strtoupper(bin2hex(random_bytes(6)));
            $booking->listing = $listing;
            $booking->ownerProfile = $listing->ownerProfile;
            $booking->guestUser = $guest;
            $booking->bookingMode = $listing->bookingMode;
            $booking->checkinDate = $checkin;
            $booking->checkoutDate = $checkout;
            $booking->guestCount = $guests;
            $booking->listingTimezone = $listing->property->address->timezoneName ?? $listing->country->defaultTimezone ?? 'UTC';
            $booking->currency = $listing->currency;
            $booking->subtotalMinor = $quote['subtotal_minor'];
            $booking->feesTotalMinor = $quote['total_minor'] - $quote['subtotal_minor'];
            $booking->totalMinor = $quote['total_minor'];
            $booking->requestedAt = $now;
            $this->em->persist($booking);
            $this->addPriceLines($booking, $quote);

            if (BookingMode::Instant === $listing->bookingMode) {
                $booking->acceptedAt = $now;
                $booking->paymentDueAt = $now->modify(self::MINIMUM_PAYMENT_DELAY);
                $this->move($booking, Status::Accepted, $guest);
            } else {
                $booking->ownerResponseDueAt = $this->deadline($booking);
                $this->move($booking, Status::AwaitingOwner, $guest);
            }

            return $booking;
        });
    }

    public function accept(Booking $booking, User $by): void
    {
        $this->releaseExpired($booking->listing);
        $this->lockedBooking($booking, function () use ($booking, $by): void {
            $this->assertStatus($booking, Status::AwaitingOwner);
            if (!$this->quote->isAvailable($booking->listing, $booking->checkinDate, $booking->checkoutDate)) {
                throw new BookingException(BookingException::UNAVAILABLE);
            }
            $booking->acceptedAt = $this->clock->now();
            $booking->paymentDueAt = $this->deadline($booking);
            $this->move($booking, Status::Accepted, $by);
        });
    }

    public function reject(Booking $booking, User $by): void
    {
        $this->lockedBooking($booking, function () use ($booking, $by): void {
            $this->assertStatus($booking, Status::AwaitingOwner);
            $this->move($booking, Status::Rejected, $by);
        });
    }

    /** Le voyageur peut annuler tant qu'il n'a pas payé. */
    public function cancelByGuest(Booking $booking, User $by): void
    {
        $this->synchronise($booking);
        $this->lockedBooking($booking, function () use ($booking, $by): void {
            $this->assertStatus($booking, Status::AwaitingOwner, Status::Accepted);
            $this->closePayment($booking);
            $this->move($booking, Status::CancelledByGuest, $by);
            $booking->cancelledAt = $this->clock->now();
        });
    }

    /** Si le voyageur a payé, il est remboursé en totalité depuis le compte du propriétaire. */
    public function cancelByOwner(Booking $booking, User $by): void
    {
        $this->cancelAndRefund($booking, $by, 'Annulation par le propriétaire');
    }

    /** Mêmes effets que cancelByOwner(). Le modérateur n'est pas un utilisateur de la base : son nom va dans le journal. */
    public function cancelByModerator(Booking $booking, string $moderator, string $reason): void
    {
        $this->cancelAndRefund($booking, null, $reason, function () use ($booking, $moderator, $reason): void {
            $log = new AuditLog();
            $log->action = self::CANCELLED_BY_MODERATOR;
            $log->entityType = 'booking';
            $log->entityId = $booking->id;
            $log->outcome = 'success';
            $log->metadata = ['moderator' => $moderator, 'reason' => $reason];
            $this->em->persist($log);
        });
    }

    private function cancelAndRefund(Booking $booking, ?User $by, string $reason, ?\Closure $after = null): void
    {
        $this->synchronise($booking);
        $this->lockedBooking($booking, function () use ($booking, $by, $reason, $after): void {
            $this->assertStatus($booking, Status::Accepted, Status::Confirmed);
            if (Status::Confirmed === $booking->status) {
                $this->refund($this->findPayment($booking, PaymentStatus::Succeeded) ?? throw new PaymentException('Aucun paiement à rembourser.', true), $reason);
            } else {
                $this->closePayment($booking);
            }
            $this->move($booking, Status::CancelledByOwner, $by, $by ? null : $reason);
            $booking->cancelledAt = $this->clock->now();
            $after?->__invoke();
        });
    }

    /** @return string|null adresse de la page de paiement, null si la réservation est déjà payée */
    public function startPayment(Booking $booking, string $returnUrl, string $label): ?string
    {
        $this->synchronise($booking);

        // La ligne de paiement est enregistrée avant l'appel : après une coupure, la même clé
        // d'idempotence est renvoyée et Stripe ne crée pas une seconde page de paiement.
        $payment = $this->lockedBooking($booking, function () use ($booking): ?PaymentTransaction {
            if (Status::Confirmed === $booking->status) {
                return null;
            }
            $this->assertStatus($booking, Status::Accepted);
            if ($booking->paymentDueAt <= $this->clock->now()) {
                throw new BookingException(BookingException::TOO_LATE);
            }
            if ($payment = $this->findPayment($booking, PaymentStatus::Pending)) {
                return $payment;
            }
            $booking->paymentDueAt = max($booking->paymentDueAt, $this->clock->now()->modify(self::MINIMUM_PAYMENT_DELAY));
            $payment = new PaymentTransaction();
            $payment->publicReference = 'P-'.strtoupper(bin2hex(random_bytes(6)));
            $payment->payerUser = $booking->guestUser;
            $payment->purpose = PaymentPurpose::Booking;
            $payment->booking = $booking;
            $payment->currency = $booking->currency;
            $payment->amountMinor = $booking->totalMinor;
            $payment->provider = $this->accounts->getProvider();
            $payment->idempotencyKey = 'checkout-'.$payment->id;
            $this->em->persist($payment);

            return $payment;
        });
        if (!$payment) {
            return null;
        }

        return $this->lockedBooking($booking, function () use ($booking, $payment, $returnUrl, $label): string {
            $this->em->refresh($payment);
            $account = $this->accountOf($booking);
            if ($payment->providerTransactionId) {
                return $this->stripe->getCheckout($account, $payment->providerTransactionId)['url'] ?? throw new BookingException(BookingException::TOO_LATE);
            }
            try {
                $checkout = $this->stripe->createCheckout($account, $booking->publicReference, $label, StripeClient::toAmount($payment->amountMinor, $payment->currency->minorUnit, $payment->currency->code), $payment->currency->code, $booking->guestUser->email, $booking->paymentDueAt, $returnUrl, $returnUrl, $payment->idempotencyKey);
            } catch (PaymentException $e) {
                if ($e->isRefused) {
                    $this->refusedPayment = $payment;
                }
                throw $e;
            }
            $payment->providerTransactionId = $checkout['id'];

            return $checkout['url'];
        });
    }

    /** Demande à Stripe l'état du paiement et l'applique. Peut être appelé plusieurs fois. */
    public function synchronise(Booking $booking): void
    {
        $this->lockedBooking($booking, fn () => $this->applyPayment($booking));
    }

    /**
     * Libère les dates des demandes sans réponse et des réservations non payées.
     * Si Stripe ne répond pas, les dates restent bloquées : le voyageur a peut-être payé.
     */
    public function releaseExpired(?Listing $listing = null): int
    {
        $query = $this->em->createQueryBuilder()->select('b')->from(Booking::class, 'b')
            ->where('(b.status = :awaiting AND b.ownerResponseDueAt <= :now) OR (b.status = :accepted AND b.paymentDueAt <= :now)')
            ->setParameter('awaiting', Status::AwaitingOwner)
            ->setParameter('accepted', Status::Accepted)
            ->setParameter('now', $this->clock->now(), Types::DATETIMETZ_IMMUTABLE);
        if ($listing) {
            $query->andWhere('b.listing = :listing')->setParameter('listing', $listing);
        }

        $count = 0;
        foreach ($query->getQuery()->getResult() as $booking) {
            try {
                $count += $this->lockedBooking($booking, function () use ($booking): int {
                    $this->applyPayment($booking);
                    $due = match ($booking->status) {
                        Status::AwaitingOwner => $booking->ownerResponseDueAt,
                        Status::Accepted => $booking->paymentDueAt,
                        default => null,
                    };
                    if (!$due || $due > $this->clock->now()) {
                        return 0;
                    }
                    $this->closePayment($booking);
                    $this->move($booking, Status::Expired, null);

                    return 1;
                });
            } catch (PaymentException $e) {
                $this->logger->error('Réservation {reference} non libérée : {message}', ['reference' => $booking->publicReference, 'message' => $e->getMessage()]);
            }
        }

        return $count;
    }

    /** Termine les séjours dont la date de départ est passée. */
    public function completePast(): int
    {
        $bookings = $this->em->createQuery('SELECT b FROM '.Booking::class.' b WHERE b.status = :status AND b.checkoutDate < :today')
            ->setParameter('status', Status::Confirmed)->setParameter('today', $this->clock->now()->format('Y-m-d'))->getResult();
        foreach ($bookings as $booking) {
            $this->lockedBooking($booking, function () use ($booking): void {
                if (Status::Confirmed === $booking->status) {
                    $this->move($booking, Status::Completed, null);
                    $booking->completedAt = $this->clock->now();
                }
            });
        }

        return \count($bookings);
    }

    private function applyPayment(Booking $booking): void
    {
        $payment = $this->findPayment($booking, PaymentStatus::Pending);
        if (!$payment?->providerTransactionId) {
            return;
        }
        $checkout = $this->stripe->getCheckout($this->accountOf($booking), $payment->providerTransactionId);
        if ('paid' === $checkout['payment_status']) {
            if (Status::Accepted === $booking->status) {
                $this->move($booking, Status::Confirmed, null);
                $booking->confirmedAt = $this->clock->now();
            } else {
                $this->refund($payment, 'Paiement reçu après la fin de la réservation');
            }
            $payment->status = PaymentStatus::Succeeded;
        } elseif ('expired' === $checkout['status']) {
            $payment->status = PaymentStatus::Cancelled;
        } elseif ('complete' === $checkout['status']) {
            // Certains moyens de paiement (prélèvement...) répondent plusieurs jours après.
            if ('processing' === ($checkout['payment_intent']['status'] ?? null)) {
                $booking->paymentDueAt = max($booking->paymentDueAt, $this->clock->now()->modify('+1 day'));
            } else {
                $payment->status = PaymentStatus::Failed;
            }
        }
    }

    /** Ferme la page de paiement, pour que personne ne paie une réservation annulée. */
    private function closePayment(Booking $booking): void
    {
        if (!$payment = $this->findPayment($booking, PaymentStatus::Pending)) {
            return;
        }
        // Sans identifiant, l'adresse de la page n'a jamais été donnée au voyageur.
        if ($payment->providerTransactionId) {
            // Stripe refuse si le voyageur vient de payer : l'annulation échoue alors aussi.
            $this->stripe->expireCheckout($this->accountOf($booking), $payment->providerTransactionId);
        }
        $payment->status = PaymentStatus::Cancelled;
    }

    private function refund(PaymentTransaction $payment, string $reason): void
    {
        $account = $this->accountOf($payment->booking);
        $intent = $this->stripe->getCheckout($account, $payment->providerTransactionId)['payment_intent']['id'];
        $refund = new Refund();
        $refund->paymentTransaction = $payment;
        $refund->amountMinor = $payment->amountMinor;
        $refund->reason = $reason;
        $refund->idempotencyKey = 'refund-'.$payment->id;
        $result = $this->stripe->refund($account, $intent, $refund->idempotencyKey);
        if (\in_array($result['status'], ['failed', 'canceled'], true)) {
            throw new PaymentException('Le remboursement a échoué.', true);
        }
        $refund->providerRefundId = $result['id'];
        $refund->status = 'succeeded' === $result['status'] ? RefundStatus::Succeeded : RefundStatus::Pending;
        $this->em->persist($refund);
    }

    private function findPayment(Booking $booking, PaymentStatus $status): ?PaymentTransaction
    {
        return $this->em->getRepository(PaymentTransaction::class)->findOneBy(['booking' => $booking, 'status' => $status], ['createdAt' => 'DESC']);
    }

    private function accountOf(Booking $booking): string
    {
        $account = $this->accounts->find($booking->ownerProfile);

        return $account instanceof OwnerPaymentAccount ? $account->providerAccountId : throw new PaymentException('Le propriétaire n’a pas de compte de paiement.', true);
    }

    private function addPriceLines(Booking $booking, array $quote): void
    {
        foreach (StayQuote::toPriceLines($quote) as $i => $line) {
            $line->booking = $booking;
            $line->currency = $booking->currency;
            $line->sortOrder = $i;
            $this->em->persist($line);
        }
    }

    /** 24 heures, sans dépasser la fin du jour d'arrivée. */
    private function deadline(Booking $booking): \DateTimeImmutable
    {
        $arrival = new \DateTimeImmutable($booking->checkinDate->format('Y-m-d').' 23:59', new \DateTimeZone($booking->listingTimezone));

        return min($this->clock->now()->modify(self::RESPONSE_DELAY), $arrival);
    }

    private function move(Booking $booking, Status $to, ?User $by, ?string $reason = null): void
    {
        if (!\in_array($to, self::TRANSITIONS[$booking->status->value] ?? [], true)) {
            throw new \LogicException(\sprintf('Transition interdite : %s vers %s.', $booking->status->value, $to->value));
        }
        $history = new BookingStatusHistory();
        $history->booking = $booking;
        $history->fromStatus = $booking->status;
        $history->toStatus = $to;
        $history->changedBy = $by;
        $history->reason = $reason;
        $this->em->persist($history);
        $booking->status = $to;
        $this->bus->dispatch(new BookingStatusChanged((string) $booking->id, $to));
    }

    private function assertStatus(Booking $booking, Status ...$statuses): void
    {
        if (!\in_array($booking->status, $statuses, true)) {
            throw new BookingException(BookingException::TOO_LATE);
        }
    }

    private function lockedBooking(Booking $booking, callable $action): mixed
    {
        return $this->locked($booking->listing, function () use ($booking, $action): mixed {
            $this->em->refresh($booking);

            return $action();
        });
    }

    /**
     * Pas de wrapInTransaction() : il ferme l'EntityManager, même après un simple refus.
     */
    private function locked(Listing $listing, callable $action): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            // refresh() relit aussi le prix et le statut, qui ont pu changer avant le verrou.
            $this->em->refresh($listing, LockMode::PESSIMISTIC_WRITE);
            $result = $action();
            $this->em->flush();
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            if ($refused = $this->refusedPayment) {
                $this->refusedPayment = null;
                $connection->update('payment_transactions', ['status' => PaymentStatus::Failed->value], ['id' => $refused->id], ['id' => 'uuid']);
            }
            // bookings_no_overlap
            if ($e instanceof DriverException && '23P01' === $e->getSQLState()) {
                throw new BookingException(BookingException::UNAVAILABLE, 0, $e);
            }
            throw $e;
        }
    }
}

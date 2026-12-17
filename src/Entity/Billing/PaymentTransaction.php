<?php

namespace App\Entity\Billing;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use App\Entity\Booking\Booking;
use App\Entity\Reference\Currency;
use App\Entity\TimestampableTrait;
use App\Enum\PaymentPurpose;
use App\Enum\PaymentStatus;
use Doctrine\ORM\Mapping as ORM;

/** Paiement d'un abonnement ou d'un séjour, jamais des deux. Aucune donnée de carte n'est conservée. */
#[ORM\Entity]
#[ORM\Table(name: 'payment_transactions')]
#[ORM\UniqueConstraint(name: 'payment_transactions_provider', columns: ['provider_id', 'provider_transaction_id'])]
#[ORM\Index(name: 'payment_transactions_status_created_at_idx', columns: ['status', 'created_at'])]
#[ORM\HasLifecycleCallbacks]
class PaymentTransaction extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\Column(length: 40, unique: true)]
    public string $publicReference;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public User $payerUser;

    #[ORM\Column(length: 30)]
    public PaymentPurpose $purpose;

    #[ORM\ManyToOne]
    public ?Subscription $subscription = null;

    #[ORM\ManyToOne]
    public ?Booking $booking = null;

    #[ORM\ManyToOne]
    public ?Invoice $invoice = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Currency $currency;

    #[ORM\Column(type: 'bigint')]
    public int $amountMinor;

    #[ORM\Column(length: 30, options: ['default' => PaymentStatus::Pending])]
    public PaymentStatus $status = PaymentStatus::Pending;

    #[ORM\ManyToOne]
    public ?PaymentProvider $provider = null;

    #[ORM\Column(length: 180, nullable: true)]
    public ?string $providerTransactionId = null;

    #[ORM\Column(length: 120, unique: true)]
    public string $idempotencyKey;
}

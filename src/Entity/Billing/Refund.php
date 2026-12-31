<?php

namespace App\Entity\Billing;

use App\Entity\AbstractEntity;
use App\Entity\TimestampableTrait;
use App\Enum\RefundStatus;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'refunds')]
#[ORM\HasLifecycleCallbacks]
class Refund extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public PaymentTransaction $paymentTransaction;

    #[ORM\Column(type: 'bigint')]
    public int $amountMinor;

    /** Part de la taxe dans le montant, connue pour un abonnement. */
    #[ORM\Column(type: 'bigint', nullable: true)]
    public ?int $taxAmountMinor = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $reason = null;

    #[ORM\Column(length: 30, options: ['default' => RefundStatus::Pending])]
    public RefundStatus $status = RefundStatus::Pending;

    #[ORM\Column(length: 180, nullable: true)]
    public ?string $providerRefundId = null;

    /** Avoir qui corrige la facture d'un abonnement. */
    #[ORM\Column(length: 50, nullable: true)]
    public ?string $creditNoteNumber = null;

    #[ORM\Column(length: 180, nullable: true)]
    public ?string $providerCreditNoteId = null;

    #[ORM\Column(length: 120, unique: true)]
    public string $idempotencyKey;
}

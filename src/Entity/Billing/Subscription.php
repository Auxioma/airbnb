<?php

namespace App\Entity\Billing;

use App\Entity\AbstractEntity;
use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\Reference\Currency;
use App\Entity\TimestampableTrait;
use App\Enum\SubscriptionStatus;
use Doctrine\ORM\Mapping as ORM;

/** Le prix est copié du forfait à la souscription : une modification du forfait ne le change pas. */
#[ORM\Entity]
#[ORM\Table(name: 'subscriptions')]
#[ORM\UniqueConstraint(name: 'subscriptions_provider', columns: ['provider', 'provider_subscription_id'])]
#[ORM\Index(name: 'subscriptions_status_current_period_end_idx', columns: ['status', 'current_period_end'])]
#[ORM\HasLifecycleCallbacks]
class Subscription extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public OwnerProfile $ownerProfile;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public SubscriptionPlan $subscriptionPlan;

    /** Personne qui a souscrit : elle est le payeur des factures. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?User $subscribedBy = null;

    #[ORM\Column(length: 30, options: ['default' => SubscriptionStatus::Pending])]
    public SubscriptionStatus $status = SubscriptionStatus::Pending;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Currency $currency;

    #[ORM\Column(type: 'bigint')]
    public int $unitPriceAmountMinor;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $startedAt;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $currentPeriodStart;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $currentPeriodEnd;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $trialEndsAt = null;

    #[ORM\Column(options: ['default' => false])]
    public bool $cancelAtPeriodEnd = false;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(length: 50, nullable: true)]
    public ?string $provider = null;

    #[ORM\Column(length: 180, nullable: true)]
    public ?string $providerSubscriptionId = null;

    #[ORM\ManyToOne]
    public ?PromotionCode $promotionCode = null;

    /** Page de paiement ouverte à la souscription. */
    #[ORM\Column(length: 180, nullable: true)]
    public ?string $providerCheckoutId = null;

    /** Début de la période de grâce. */
    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $pastDueAt = null;

    /** Date du rappel envoyé avant l'échéance de la période en cours. */
    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $remindedAt = null;
}

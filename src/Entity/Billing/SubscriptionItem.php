<?php

namespace App\Entity\Billing;

use App\Entity\AbstractEntity;
use App\Entity\Catalog\Listing;
use App\Enum\SubscriptionItemStatus;
use Doctrine\ORM\Mapping as ORM;

/** Annonce couverte par un abonnement. Une annonce n'a qu'une couverture en cours. */
#[ORM\Entity]
#[ORM\Table(name: 'subscription_items')]
#[ORM\UniqueConstraint(name: 'subscription_items_active', columns: ['listing_id'], options: ['where' => '(ended_at IS NULL)'])]
class SubscriptionItem extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Subscription $subscription;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Listing $listing;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $startedAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $endedAt = null;

    #[ORM\Column(length: 30, options: ['default' => SubscriptionItemStatus::Active])]
    public SubscriptionItemStatus $status = SubscriptionItemStatus::Active;
}

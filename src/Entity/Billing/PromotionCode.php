<?php

namespace App\Entity\Billing;

use App\Entity\AbstractEntity;
use App\Entity\TimestampableTrait;
use Doctrine\ORM\Mapping as ORM;

/** Réduction sur un abonnement de publication. Un code ne concerne jamais le prix d'un séjour. */
#[ORM\Entity]
#[ORM\Table(name: 'promotion_codes')]
#[ORM\HasLifecycleCallbacks]
class PromotionCode extends AbstractEntity
{
    use TimestampableTrait;

    /** En majuscules. */
    #[ORM\Column(length: 40, unique: true)]
    public string $code;

    #[ORM\Column(type: 'smallint')]
    public int $percentOff;

    /** Faux : la réduction ne porte que sur le premier paiement. */
    #[ORM\Column]
    public bool $isRecurring = false;

    /** Null : sans limite. */
    #[ORM\Column(nullable: true)]
    public ?int $maxRedemptions = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column]
    public bool $isActive = true;
}

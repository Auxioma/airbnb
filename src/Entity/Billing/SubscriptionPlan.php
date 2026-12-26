<?php

namespace App\Entity\Billing;

use App\Entity\AbstractEntity;
use App\Entity\Reference\Currency;
use App\Entity\TimestampableTrait;
use App\Enum\BillingInterval;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Forfait de publication payé par le propriétaire. */
#[ORM\Entity]
#[ORM\Table(name: 'subscription_plans')]
#[ORM\HasLifecycleCallbacks]
class SubscriptionPlan extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\Column(length: 60, unique: true)]
    public string $code;

    #[ORM\Column(length: 30)]
    public BillingInterval $billingInterval;

    #[ORM\Column(type: 'smallint', options: ['default' => 1])]
    public int $intervalCount = 1;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Currency $currency;

    #[ORM\Column(type: 'bigint')]
    public int $priceAmountMinor;

    #[ORM\Column(nullable: true)]
    public ?int $listingQuota = null;

    #[ORM\Column(nullable: true)]
    public ?int $photoQuota = null;

    #[ORM\Column(type: 'smallint', options: ['default' => 0])]
    public int $trialDays = 0;

    /** Jours entre un paiement refusé et le retrait des annonces. */
    #[ORM\Column(type: 'smallint', options: ['default' => 7])]
    public int $graceDays = 7;

    #[ORM\Column(options: ['default' => true])]
    public bool $isActive = true;

    /** @var Collection<string, SubscriptionPlanTranslation> indexée par langue */
    #[ORM\OneToMany(targetEntity: SubscriptionPlanTranslation::class, mappedBy: 'subscriptionPlan', cascade: ['persist'], indexBy: 'locale')]
    public private(set) Collection $translations;

    public function __construct()
    {
        parent::__construct();
        $this->translations = new ArrayCollection();
    }
}

<?php

namespace App\Entity\Billing;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'subscription_plan_translations')]
#[ORM\UniqueConstraint(name: 'subscription_plan_translations_locale', columns: ['subscription_plan_id', 'locale'])]
class SubscriptionPlanTranslation extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public SubscriptionPlan $subscriptionPlan;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(length: 120)]
    public string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $description = null;
}

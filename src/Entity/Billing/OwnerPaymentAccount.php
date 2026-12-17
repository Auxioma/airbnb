<?php

namespace App\Entity\Billing;

use App\Entity\AbstractEntity;
use App\Entity\Account\OwnerProfile;
use App\Entity\TimestampableTrait;
use Doctrine\ORM\Mapping as ORM;

/** Compte du propriétaire chez le prestataire. Les voyageurs paient directement sur ce compte. */
#[ORM\Entity]
#[ORM\Table(name: 'owner_payment_accounts')]
#[ORM\UniqueConstraint(name: 'owner_payment_accounts_owner', columns: ['owner_profile_id', 'provider_id'])]
#[ORM\UniqueConstraint(name: 'owner_payment_accounts_account', columns: ['provider_id', 'provider_account_id'])]
#[ORM\HasLifecycleCallbacks]
class OwnerPaymentAccount extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public OwnerProfile $ownerProfile;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public PaymentProvider $provider;

    #[ORM\Column(length: 180)]
    public string $providerAccountId;

    #[ORM\Column(options: ['default' => false])]
    public bool $canReceivePayments = false;
}

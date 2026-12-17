<?php

namespace App\Entity\Account;

use App\Entity\AbstractEntity;
use App\Entity\Reference\Address;
use App\Enum\AddressType;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'user_addresses')]
#[ORM\UniqueConstraint(name: 'user_addresses_unique', columns: ['user_id', 'address_id', 'address_type'])]
#[ORM\UniqueConstraint(name: 'user_addresses_primary', columns: ['user_id', 'address_type'], options: ['where' => 'is_primary'])]
class UserAddress extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Address $address;

    #[ORM\Column(length: 30)]
    public AddressType $addressType;

    #[ORM\Column(options: ['default' => false])]
    public bool $isPrimary = false;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

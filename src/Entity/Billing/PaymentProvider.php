<?php

namespace App\Entity\Billing;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'payment_providers')]
class PaymentProvider extends AbstractEntity
{
    #[ORM\Column(length: 50, unique: true)]
    public string $code;

    #[ORM\Column(length: 120)]
    public string $name;

    #[ORM\Column(options: ['default' => true])]
    public bool $isActive = true;
}

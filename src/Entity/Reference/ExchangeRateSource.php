<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'exchange_rate_sources')]
class ExchangeRateSource extends AbstractEntity
{
    #[ORM\Column(length: 50, unique: true)]
    public string $code;

    #[ORM\Column(length: 120)]
    public string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $sourceUrl = null;

    #[ORM\Column(options: ['default' => true])]
    public bool $isActive = true;
}

<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

/** Conversion conservée pour expliquer un montant affiché ou calculé. */
#[ORM\Entity]
#[ORM\Table(name: 'money_conversion_snapshots')]
class MoneyConversionSnapshot extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Currency $sourceCurrency;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Currency $targetCurrency;

    #[ORM\Column(type: 'bigint')]
    public int $sourceAmountMinor;

    #[ORM\Column(type: 'decimal', precision: 24, scale: 12)]
    public string $exchangeRate;

    #[ORM\Column(type: 'bigint')]
    public int $targetAmountMinor;

    #[ORM\ManyToOne]
    public ?ExchangeRateSource $rateSource = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $rateAt;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

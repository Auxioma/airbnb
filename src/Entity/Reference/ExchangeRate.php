<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

/** Une unité de la devise de base vaut "rate" unités de la devise cotée. */
#[ORM\Entity]
#[ORM\Table(name: 'exchange_rates')]
#[ORM\UniqueConstraint(name: 'exchange_rates_daily', columns: ['base_currency_id', 'quote_currency_id', 'rate_date', 'source_id'])]
class ExchangeRate extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Currency $baseCurrency;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Currency $quoteCurrency;

    #[ORM\Column(type: 'decimal', precision: 24, scale: 12)]
    public string $rate;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public ExchangeRateSource $source;

    #[ORM\Column(type: 'date_immutable')]
    public \DateTimeImmutable $rateDate;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $fetchedAt;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

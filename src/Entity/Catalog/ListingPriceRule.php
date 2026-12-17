<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use App\Entity\Reference\Currency;
use App\Enum\PricePeriod;
use Doctrine\ORM\Mapping as ORM;

/** Prix applicable sur [validFrom, validTo). */
#[ORM\Entity]
#[ORM\Table(name: 'listing_price_rules')]
class ListingPriceRule extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Listing $listing;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Currency $currency;

    #[ORM\Column(type: 'bigint')]
    public int $amountMinor;

    #[ORM\Column(length: 30)]
    public PricePeriod $priceUnit;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    public ?\DateTimeImmutable $validFrom = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    public ?\DateTimeImmutable $validTo = null;

    #[ORM\Column(nullable: true)]
    public ?int $minimumQuantity = null;

    #[ORM\Column(nullable: true)]
    public ?int $maximumQuantity = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use App\Entity\Reference\Currency;
use App\Enum\FeeCalculation;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'listing_fees')]
class ListingFee extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Listing $listing;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public FeeType $feeType;

    #[ORM\Column(length: 30)]
    public FeeCalculation $calculationType;

    #[ORM\Column(type: 'bigint', nullable: true)]
    public ?int $amountMinor = null;

    #[ORM\Column(type: 'decimal', precision: 8, scale: 5, nullable: true)]
    public ?string $percentage = null;

    #[ORM\ManyToOne]
    public ?Currency $currency = null;

    #[ORM\Column(options: ['default' => true])]
    public bool $isMandatory = true;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    public ?\DateTimeImmutable $validFrom = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    public ?\DateTimeImmutable $validTo = null;
}

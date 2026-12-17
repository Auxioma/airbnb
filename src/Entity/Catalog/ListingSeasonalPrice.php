<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use App\Entity\Reference\Currency;
use Doctrine\ORM\Mapping as ORM;

/** Prix sur [startDate, endDate). La plus grande priorité l'emporte. Deux saisons de même priorité ne se chevauchent pas. */
#[ORM\Entity]
#[ORM\Table(name: 'listing_seasonal_prices')]
class ListingSeasonalPrice extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Listing $listing;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Currency $currency;

    #[ORM\Column(type: 'date_immutable')]
    public \DateTimeImmutable $startDate;

    #[ORM\Column(type: 'date_immutable')]
    public \DateTimeImmutable $endDate;

    #[ORM\Column(type: 'bigint')]
    public int $amountMinor;

    #[ORM\Column(type: 'smallint', nullable: true)]
    public ?int $minimumNights = null;

    #[ORM\Column(type: 'smallint', options: ['default' => 0])]
    public int $priority = 0;
}

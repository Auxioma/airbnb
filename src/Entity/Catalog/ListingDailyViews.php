<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

/** Nombre d'affichages d'une annonce par jour. Rien n'est enregistré sur la personne qui l'a vue. */
#[ORM\Entity]
#[ORM\Table(name: 'listing_daily_views')]
#[ORM\UniqueConstraint(name: 'listing_daily_views_unique', columns: ['listing_id', 'day'])]
class ListingDailyViews extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Listing $listing;

    #[ORM\Column(type: 'date_immutable')]
    public \DateTimeImmutable $day;

    #[ORM\Column]
    public int $views = 0;
}

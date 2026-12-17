<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'listing_media_translations')]
#[ORM\UniqueConstraint(name: 'listing_media_translations_locale', columns: ['listing_media_id', 'locale'])]
class ListingMediaTranslation extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public ListingMedia $listingMedia;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $caption = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $altText = null;
}

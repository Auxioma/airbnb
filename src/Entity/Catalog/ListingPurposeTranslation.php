<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'listing_purpose_translations')]
#[ORM\UniqueConstraint(name: 'listing_purpose_translations_locale', columns: ['listing_purpose_id', 'locale'])]
class ListingPurposeTranslation extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public ListingPurpose $listingPurpose;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(length: 120)]
    public string $name;
}

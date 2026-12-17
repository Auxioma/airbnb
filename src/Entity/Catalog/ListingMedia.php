<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'listing_media')]
#[ORM\UniqueConstraint(name: 'listing_media_unique', columns: ['listing_id', 'media_asset_id'])]
#[ORM\UniqueConstraint(name: 'listing_media_cover', columns: ['listing_id'], options: ['where' => 'is_cover'])]
class ListingMedia extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Listing $listing;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public MediaAsset $mediaAsset;

    #[ORM\Column(options: ['default' => 0])]
    public int $sortOrder = 0;

    #[ORM\Column(options: ['default' => false])]
    public bool $isCover = false;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $caption = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $altText = null;

    /** @var Collection<string, ListingMediaTranslation> indexée par langue */
    #[ORM\OneToMany(targetEntity: ListingMediaTranslation::class, mappedBy: 'listingMedia', cascade: ['persist'], indexBy: 'locale')]
    public private(set) Collection $translations;

    public function __construct()
    {
        parent::__construct();
        $this->translations = new ArrayCollection();
    }
}

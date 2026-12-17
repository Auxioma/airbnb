<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'listing_purposes')]
class ListingPurpose extends AbstractEntity
{
    #[ORM\Column(length: 40, unique: true)]
    public string $code;

    #[ORM\Column(options: ['default' => true])]
    public bool $isActive = true;

    /** @var Collection<string, ListingPurposeTranslation> indexée par langue */
    #[ORM\OneToMany(targetEntity: ListingPurposeTranslation::class, mappedBy: 'listingPurpose', cascade: ['persist'], indexBy: 'locale')]
    public private(set) Collection $translations;

    public function __construct()
    {
        parent::__construct();
        $this->translations = new ArrayCollection();
    }
}

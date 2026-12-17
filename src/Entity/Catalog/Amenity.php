<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'amenities')]
class Amenity extends AbstractEntity
{
    #[ORM\Column(length: 60, unique: true)]
    public string $code;

    #[ORM\Column(length: 60, nullable: true)]
    public ?string $icon = null;

    #[ORM\Column(options: ['default' => true])]
    public bool $isActive = true;

    #[ORM\Column(options: ['default' => 0])]
    public int $sortOrder = 0;

    /** @var Collection<string, AmenityTranslation> indexée par langue */
    #[ORM\OneToMany(targetEntity: AmenityTranslation::class, mappedBy: 'amenity', cascade: ['persist'], indexBy: 'locale')]
    public private(set) Collection $translations;

    public function __construct()
    {
        parent::__construct();
        $this->translations = new ArrayCollection();
    }
}

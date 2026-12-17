<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'property_types')]
class PropertyType extends AbstractEntity
{
    #[ORM\Column(length: 60, unique: true)]
    public string $code;

    #[ORM\ManyToOne]
    public ?PropertyType $parent = null;

    #[ORM\Column(options: ['default' => true])]
    public bool $isActive = true;

    #[ORM\Column(options: ['default' => 0])]
    public int $sortOrder = 0;

    /** @var Collection<string, PropertyTypeTranslation> indexée par langue */
    #[ORM\OneToMany(targetEntity: PropertyTypeTranslation::class, mappedBy: 'propertyType', cascade: ['persist'], indexBy: 'locale')]
    public private(set) Collection $translations;

    public function __construct()
    {
        parent::__construct();
        $this->translations = new ArrayCollection();
    }
}

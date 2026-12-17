<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Quartier, arrondissement ou secteur. */
#[ORM\Entity]
#[ORM\Table(name: 'districts')]
class District extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public City $city;

    #[ORM\Column(length: 180)]
    public string $canonicalName;

    #[ORM\Column(length: 200, nullable: true)]
    public ?string $slug = null;

    #[ORM\Column(options: ['default' => true])]
    public bool $isActive = true;

    /** @var Collection<string, DistrictTranslation> indexée par langue */
    #[ORM\OneToMany(targetEntity: DistrictTranslation::class, mappedBy: 'district', cascade: ['persist'], indexBy: 'locale')]
    public private(set) Collection $translations;

    public function __construct()
    {
        parent::__construct();
        $this->translations = new ArrayCollection();
    }
}

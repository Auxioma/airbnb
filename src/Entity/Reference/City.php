<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cities')]
#[ORM\Index(name: 'cities_country_canonical_name_idx', columns: ['country_id', 'canonical_name'])]
class City extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Country $country;

    #[ORM\ManyToOne]
    public ?Subdivision $subdivision = null;

    #[ORM\Column(length: 180)]
    public string $canonicalName;

    #[ORM\Column(length: 200, nullable: true)]
    public ?string $slug = null;

    #[ORM\Column(type: 'decimal', precision: 9, scale: 6, nullable: true)]
    public ?string $latitude = null;

    #[ORM\Column(type: 'decimal', precision: 9, scale: 6, nullable: true)]
    public ?string $longitude = null;

    #[ORM\Column(length: 32, unique: true, nullable: true)]
    public ?string $externalGeonameId = null;

    #[ORM\Column(options: ['default' => true])]
    public bool $isActive = true;

    /** @var Collection<string, CityTranslation> indexée par langue */
    #[ORM\OneToMany(targetEntity: CityTranslation::class, mappedBy: 'city', cascade: ['persist'], indexBy: 'locale')]
    public private(set) Collection $translations;

    public function __construct()
    {
        parent::__construct();
        $this->translations = new ArrayCollection();
    }
}

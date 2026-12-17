<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use App\Entity\TimestampableTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Pays ou territoire ISO 3166-1. */
#[ORM\Entity]
#[ORM\Table(name: 'countries')]
#[ORM\HasLifecycleCallbacks]
class Country extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\Column(length: 2, unique: true, options: ['fixed' => true])]
    public string $iso2;

    #[ORM\Column(length: 3, nullable: true, options: ['fixed' => true])]
    public ?string $iso3 = null;

    #[ORM\Column(length: 3, nullable: true, options: ['fixed' => true])]
    public ?string $numericCode = null;

    #[ORM\Column(length: 3, nullable: true, options: ['fixed' => true])]
    public ?string $defaultCurrencyCode = null;

    #[ORM\Column(length: 35, nullable: true)]
    public ?string $defaultLocale = null;

    #[ORM\Column(length: 64, nullable: true)]
    public ?string $defaultTimezone = null;

    #[ORM\Column(length: 8, nullable: true)]
    public ?string $phoneCallingCode = null;

    #[ORM\Column(options: ['default' => true])]
    public bool $isActive = true;

    #[ORM\Column(options: ['default' => false])]
    public bool $isSupportedForListings = false;

    #[ORM\Column(options: ['default' => false])]
    public bool $isSupportedForBookings = false;

    /** @var Collection<string, CountryTranslation> indexée par langue */
    #[ORM\OneToMany(targetEntity: CountryTranslation::class, mappedBy: 'country', cascade: ['persist'], indexBy: 'locale')]
    public private(set) Collection $translations;

    public function __construct()
    {
        parent::__construct();
        $this->translations = new ArrayCollection();
    }
}

<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use App\Entity\TimestampableTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Adresse postale de n'importe quel pays : seul le pays est obligatoire. */
#[ORM\Entity]
#[ORM\Table(name: 'addresses')]
#[ORM\Index(name: 'addresses_country_postal_code_idx', columns: ['country_id', 'postal_code'])]
#[ORM\Index(name: 'addresses_latitude_longitude_idx', columns: ['latitude', 'longitude'])]
#[ORM\HasLifecycleCallbacks]
class Address extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Country $country;

    #[ORM\ManyToOne]
    public ?Subdivision $subdivision = null;

    #[ORM\ManyToOne]
    public ?City $city = null;

    #[ORM\ManyToOne]
    public ?District $district = null;

    #[ORM\Column(name: 'address_line_1', length: 200, nullable: true)]
    public ?string $addressLine1 = null;

    #[ORM\Column(name: 'address_line_2', length: 200, nullable: true)]
    public ?string $addressLine2 = null;

    #[ORM\Column(name: 'address_line_3', length: 200, nullable: true)]
    public ?string $addressLine3 = null;

    #[ORM\Column(length: 150, nullable: true)]
    public ?string $buildingName = null;

    #[ORM\Column(length: 50, nullable: true)]
    public ?string $buildingNumber = null;

    #[ORM\Column(length: 180, nullable: true)]
    public ?string $streetName = null;

    #[ORM\Column(length: 30, nullable: true)]
    public ?string $postalCode = null;

    #[ORM\Column(length: 150, nullable: true)]
    public ?string $dependentLocality = null;

    #[ORM\Column(length: 30, nullable: true)]
    public ?string $sortingCode = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $formattedAddress = null;

    #[ORM\Column(type: 'decimal', precision: 9, scale: 6, nullable: true)]
    public ?string $latitude = null;

    #[ORM\Column(type: 'decimal', precision: 9, scale: 6, nullable: true)]
    public ?string $longitude = null;

    #[ORM\Column(length: 64, nullable: true)]
    public ?string $timezoneName = null;

    /** @var Collection<string, AddressTranslation> indexée par langue */
    #[ORM\OneToMany(targetEntity: AddressTranslation::class, mappedBy: 'address', cascade: ['persist'], indexBy: 'locale')]
    public private(set) Collection $translations;

    public function __construct()
    {
        parent::__construct();
        $this->translations = new ArrayCollection();
    }
}

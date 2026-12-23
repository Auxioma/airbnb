<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use App\Entity\Account\OwnerProfile;
use App\Entity\Reference\Address;
use App\Entity\TimestampableTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Informations communes à tous les logements d'un établissement. Le nom et la description sont dans OwnerProfile. */
#[ORM\Entity]
#[ORM\Table(name: 'establishments')]
#[ORM\HasLifecycleCallbacks]
class Establishment extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public OwnerProfile $ownerProfile;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public PropertyType $propertyType;

    /** Adresse partagée avec les logements de l'établissement. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Address $address;

    #[ORM\Column(type: 'smallint', nullable: true)]
    public ?int $unitCount = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    public ?int $starRating = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    public ?int $openingYear = null;

    /** @var list<string> codes de langue ISO 639 */
    #[ORM\Column(type: 'jsonb')]
    public array $spokenLanguages = [];

    #[ORM\Column(length: 180)]
    public string $contactEmail;

    #[ORM\Column(length: 30)]
    public string $contactPhone;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $neighborhood = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $directions = null;

    #[ORM\Column(type: 'time_immutable', nullable: true)]
    public ?\DateTimeImmutable $checkinFrom = null;

    #[ORM\Column(type: 'time_immutable', nullable: true)]
    public ?\DateTimeImmutable $checkinUntil = null;

    #[ORM\Column(type: 'time_immutable', nullable: true)]
    public ?\DateTimeImmutable $checkoutUntil = null;

    #[ORM\Column(type: 'time_immutable', nullable: true)]
    public ?\DateTimeImmutable $quietFrom = null;

    #[ORM\Column(type: 'time_immutable', nullable: true)]
    public ?\DateTimeImmutable $quietUntil = null;

    #[ORM\Column]
    public bool $childrenAllowed = true;

    #[ORM\Column]
    public bool $petsAllowed = false;

    #[ORM\Column]
    public bool $smokingAllowed = false;

    #[ORM\Column]
    public bool $eventsAllowed = false;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $houseRules = null;

    /** @var Collection<int, Amenity> */
    #[ORM\ManyToMany(targetEntity: Amenity::class)]
    #[ORM\JoinTable(name: 'establishment_amenities')]
    #[ORM\OrderBy(['sortOrder' => 'ASC', 'code' => 'ASC'])]
    public private(set) Collection $amenities;

    /** @var Collection<int, EstablishmentMedia> la photo principale d'abord */
    #[ORM\OneToMany(targetEntity: EstablishmentMedia::class, mappedBy: 'establishment')]
    #[ORM\OrderBy(['sortOrder' => 'ASC'])]
    public private(set) Collection $photos;

    public function __construct()
    {
        parent::__construct();
        $this->amenities = new ArrayCollection();
        $this->photos = new ArrayCollection();
    }
}

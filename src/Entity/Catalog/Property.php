<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use App\Entity\Account\OwnerProfile;
use App\Entity\Reference\Address;
use App\Entity\TimestampableTrait;
use App\Enum\AreaUnit;
use App\Enum\GuestSpace;
use Doctrine\ORM\Mapping as ORM;

/** Bien immobilier, indépendant de sa publication. */
#[ORM\Entity]
#[ORM\Table(name: 'properties')]
#[ORM\UniqueConstraint(name: 'properties_reference', columns: ['owner_profile_id', 'internal_reference'])]
#[ORM\HasLifecycleCallbacks]
class Property extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public OwnerProfile $ownerProfile;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Address $address;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public PropertyType $propertyType;

    #[ORM\Column(length: 30, nullable: true)]
    public ?GuestSpace $guestSpace = null;

    /** @var list<'children'|'pets'|'smoking'|'events'>|null ce que l'hôte autorise, null s'il ne l'a pas encore indiqué */
    #[ORM\Column(type: 'jsonb', nullable: true)]
    public ?array $allowed = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $houseRules = null;

    /** @var list<'camera'|'noise'|'weapon'>|null */
    #[ORM\Column(type: 'jsonb', nullable: true)]
    public ?array $safetyNotices = null;

    #[ORM\Column(length: 80, nullable: true)]
    public ?string $internalReference = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    public ?int $bedroomCount = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    public ?int $bedCount = null;

    #[ORM\Column(type: 'decimal', precision: 4, scale: 1, nullable: true)]
    public ?string $bathroomCount = null;

    #[ORM\Column(type: 'decimal', precision: 5, scale: 1, nullable: true)]
    public ?string $roomCount = null;

    #[ORM\Column(length: 20, nullable: true)]
    public ?string $floorNumber = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    public ?int $floorCount = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    public ?int $constructionYear = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 3, nullable: true)]
    public ?string $livingAreaValue = null;

    #[ORM\Column(length: 30, nullable: true)]
    public ?AreaUnit $livingAreaUnit = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 3, nullable: true)]
    public ?string $landAreaValue = null;

    #[ORM\Column(length: 30, nullable: true)]
    public ?AreaUnit $landAreaUnit = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    public ?int $maxGuests = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    public ?int $parkingSpaces = null;

    #[ORM\Column(nullable: true)]
    public ?bool $isFurnished = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $deletedAt = null;

    public function getLivingAreaInSquareMeters(): ?int
    {
        return null === $this->livingAreaValue ? null : max(1, (int) round((float) $this->livingAreaValue * match ($this->livingAreaUnit) {
            AreaUnit::Ft2 => 0.092903,
            AreaUnit::Acre => 4046.86,
            AreaUnit::Hectare => 10000,
            default => 1,
        }));
    }
}

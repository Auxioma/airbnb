<?php

namespace App\Entity\Booking;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use App\Enum\BlockType;
use Doctrine\ORM\Mapping as ORM;

/** Nuits indisponibles sur [startDate, endDate). Deux blocages d'un calendrier ne se chevauchent pas. Une réservation acceptée doit créer un blocage "booking", sinon la base ne la compare pas aux blocages du propriétaire. */
#[ORM\Entity]
#[ORM\Table(name: 'availability_blocks')]
class AvailabilityBlock extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public AvailabilityCalendar $calendar;

    #[ORM\Column(type: 'date_immutable')]
    public \DateTimeImmutable $startDate;

    #[ORM\Column(type: 'date_immutable')]
    public \DateTimeImmutable $endDate;

    #[ORM\Column(length: 30)]
    public BlockType $blockType;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public ?Booking $booking = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $reason = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $expiresAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?User $createdBy = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

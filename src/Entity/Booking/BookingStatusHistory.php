<?php

namespace App\Entity\Booking;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use App\Enum\BookingStatus;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'booking_status_history')]
class BookingStatusHistory extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Booking $booking;

    #[ORM\Column(length: 30, nullable: true)]
    public ?BookingStatus $fromStatus = null;

    #[ORM\Column(length: 30)]
    public BookingStatus $toStatus;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?User $changedBy = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $reason = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

<?php

namespace App\Entity\Booking;

use App\Entity\AbstractEntity;
use App\Entity\Catalog\Listing;
use App\Entity\TimestampableTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'availability_calendars')]
#[ORM\HasLifecycleCallbacks]
class AvailabilityCalendar extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Listing $listing;

    #[ORM\Column(length: 64)]
    public string $timezoneName;

    #[ORM\Column(type: 'time_immutable', nullable: true)]
    public ?\DateTimeImmutable $defaultCheckinTime = null;

    #[ORM\Column(type: 'time_immutable', nullable: true)]
    public ?\DateTimeImmutable $defaultCheckoutTime = null;
}

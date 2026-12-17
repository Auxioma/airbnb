<?php

namespace App\Entity\Booking;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

/** Conditions acceptées par le voyageur, dans la langue affichée. */
#[ORM\Entity]
#[ORM\Table(name: 'booking_terms_snapshots')]
class BookingTermsSnapshot extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Booking $booking;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(length: 40)]
    public string $rulesVersion;

    #[ORM\Column(type: 'text')]
    public string $content;

    #[ORM\Column(length: 128, nullable: true)]
    public ?string $contentHash = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $acceptedAt;
}

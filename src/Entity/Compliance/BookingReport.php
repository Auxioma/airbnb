<?php

namespace App\Entity\Compliance;

use App\Entity\AbstractEntity;
use App\Entity\Booking\Booking;
use App\Entity\TimestampableTrait;
use App\Enum\BookingReportReason;
use App\Enum\ReportStatus;
use Doctrine\ORM\Mapping as ORM;

/** Problème signalé par le voyageur sur sa réservation. */
#[ORM\Entity]
#[ORM\Table(name: 'booking_reports')]
// Un seul signalement ouvert par réservation. La condition est écrite comme PostgreSQL la réécrit.
#[ORM\UniqueConstraint(name: 'booking_reports_open', columns: ['booking_id'], options: ['where' => "((status)::text = 'open'::text)"])]
#[ORM\Index(name: 'booking_reports_status_idx', columns: ['status', 'created_at'])]
#[ORM\HasLifecycleCallbacks]
class BookingReport extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Booking $booking;

    #[ORM\Column(length: 40)]
    public BookingReportReason $reason;

    /** Jamais montré à l'hôte. */
    #[ORM\Column(type: 'text')]
    public string $details;

    #[ORM\Column(length: 30)]
    public ReportStatus $status = ReportStatus::Open;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $decidedAt = null;

    /** Réponse du modérateur, envoyée au voyageur. */
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $answer = null;
}

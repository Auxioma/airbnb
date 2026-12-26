<?php

namespace App\Entity\Compliance;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use App\Entity\Catalog\Listing;
use App\Entity\TimestampableTrait;
use App\Enum\ListingReportReason;
use App\Enum\ReportStatus;
use Doctrine\ORM\Mapping as ORM;

/** Signalement d'une annonce par un voyageur. {@see ModerationReport} concerne seulement la déclaration d'indépendance. */
#[ORM\Entity]
#[ORM\Table(name: 'listing_reports')]
// Un seul signalement ouvert par voyageur et par annonce. La condition est écrite comme PostgreSQL la réécrit.
#[ORM\UniqueConstraint(name: 'listing_reports_open', columns: ['listing_id', 'reporter_id'], options: ['where' => "((status)::text = 'open'::text)"])]
#[ORM\Index(name: 'listing_reports_status_idx', columns: ['status', 'created_at'])]
#[ORM\HasLifecycleCallbacks]
class ListingReport extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Listing $listing;

    /** Jamais montré à l'hôte. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?User $reporter = null;

    #[ORM\Column(length: 40)]
    public ListingReportReason $reason;

    #[ORM\Column(type: 'text')]
    public string $details;

    #[ORM\Column(length: 30)]
    public ReportStatus $status = ReportStatus::Open;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $decidedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $decisionNote = null;
}

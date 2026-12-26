<?php

namespace App\Entity\Social;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use App\Entity\TimestampableTrait;
use App\Enum\ReportStatus;
use App\Enum\ReviewReportReason;
use Doctrine\ORM\Mapping as ORM;

/** Signalement d'un avis, ou de la réponse de l'hôte, par une personne connectée. */
#[ORM\Entity]
#[ORM\Table(name: 'review_reports')]
// Un seul signalement ouvert par personne et par avis. La condition est écrite comme PostgreSQL la réécrit.
#[ORM\UniqueConstraint(name: 'review_reports_open', columns: ['review_id', 'reporter_id'], options: ['where' => "((status)::text = 'open'::text)"])]
#[ORM\Index(name: 'review_reports_status_idx', columns: ['status', 'created_at'])]
#[ORM\HasLifecycleCallbacks]
class ReviewReport extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Review $review;

    /** Jamais montré à l'auteur de l'avis ni à l'hôte. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?User $reporter = null;

    #[ORM\Column(length: 40)]
    public ReviewReportReason $reason;

    #[ORM\Column(type: 'text')]
    public string $details;

    #[ORM\Column(length: 30)]
    public ReportStatus $status = ReportStatus::Open;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $decidedAt = null;
}

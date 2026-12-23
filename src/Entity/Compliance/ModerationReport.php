<?php

namespace App\Entity\Compliance;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use App\Entity\Catalog\Listing;
use App\Entity\TimestampableTrait;
use App\Enum\ReportReason;
use App\Enum\ReportStatus;
use Doctrine\ORM\Mapping as ORM;

/** Signalement d'une déclaration par un voyageur. C'est la tâche du modérateur tant qu'il est ouvert. */
#[ORM\Entity]
#[ORM\Table(name: 'moderation_reports')]
// Un voyageur ne peut avoir qu'un signalement ouvert par déclaration. La condition est écrite comme PostgreSQL la réécrit.
#[ORM\UniqueConstraint(name: 'moderation_reports_open', columns: ['declaration_id', 'reporter_id'], options: ['where' => "((status)::text = 'open'::text)"])]
#[ORM\Index(name: 'moderation_reports_status_idx', columns: ['status'])]
#[ORM\HasLifecycleCallbacks]
class ModerationReport extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public OwnerDeclaration $declaration;

    /** Annonce depuis laquelle le voyageur a fait le signalement. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Listing $listing;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?User $reporter = null;

    #[ORM\Column(length: 40)]
    public ReportReason $reason = ReportReason::OtherPlatform;

    /** Lien vers l'annonce sur l'autre plateforme, donné par le voyageur. */
    #[ORM\Column(length: 500, nullable: true)]
    public ?string $details = null;

    #[ORM\Column(length: 30)]
    public ReportStatus $status = ReportStatus::Open;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $ownerResponse = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $ownerRespondedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $decidedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $decisionNote = null;
}

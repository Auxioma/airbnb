<?php

namespace App\Entity\Compliance;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use App\Enum\PrivacyRequestStatus;
use App\Enum\PrivacyRequestType;
use Doctrine\ORM\Mapping as ORM;

/** Demande d'un utilisateur sur ses données (RGPD, section 19.2 du cahier des charges de la base). */
#[ORM\Entity]
#[ORM\Table(name: 'privacy_requests')]
// Une seule demande ouverte de chaque type. La condition est écrite comme PostgreSQL la réécrit.
#[ORM\UniqueConstraint(name: 'privacy_requests_open', columns: ['requester_id', 'type'], options: ['where' => "((status)::text = 'open'::text)"])]
#[ORM\Index(name: 'privacy_requests_status_due_at_idx', columns: ['status', 'due_at'])]
class PrivacyRequest extends AbstractEntity
{
    /** Le compte reste dans la base, anonyme, après une suppression. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public User $requester;

    #[ORM\Column(length: 30)]
    public PrivacyRequestType $type;

    #[ORM\Column(length: 30)]
    public PrivacyRequestStatus $status = PrivacyRequestStatus::Open;

    /** Effacé avec le compte. */
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $message = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $receivedAt;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $dueAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $closedAt = null;

    /** Réponse envoyée à l'utilisateur. */
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $decision = null;
}

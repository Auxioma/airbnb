<?php

namespace App\Entity\Compliance;

use App\Entity\AbstractEntity;
use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\TimestampableTrait;
use App\Enum\DeclarationStatus;
use App\Enum\DeclarationType;
use App\Enum\PlatformCheck;
use Doctrine\ORM\Mapping as ORM;

/** Déclaration datée d'un propriétaire. TrouveMoi ne garantit pas son exactitude. */
#[ORM\Entity]
#[ORM\Table(name: 'owner_declarations')]
// Une seule déclaration en cours par propriétaire. La condition est écrite comme PostgreSQL la réécrit, sinon le schéma n'est jamais à jour.
#[ORM\UniqueConstraint(name: 'owner_declarations_active', columns: ['owner_profile_id', 'type'], options: ['where' => "((status)::text = ANY ((ARRAY['declared'::character varying, 'contested'::character varying])::text[]))"])]
#[ORM\HasLifecycleCallbacks]
class OwnerDeclaration extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public OwnerProfile $ownerProfile;

    #[ORM\Column(length: 40)]
    public DeclarationType $type = DeclarationType::NotOnMajorPlatforms;

    #[ORM\Column(length: 30)]
    public DeclarationStatus $status = DeclarationStatus::Declared;

    /** Version du texte accepté, pour retrouver ce que le propriétaire a lu. */
    #[ORM\Column(length: 20)]
    public string $textVersion;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?User $declaredBy = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $declaredAt;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $expiresAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $withdrawnAt = null;

    /** Date du rappel envoyé avant l'échéance (règle IND-3). Remis à null au renouvellement. */
    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $remindedAt = null;

    /** Date de la recherche manuelle du modérateur (section 6.4). */
    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $checkedAt = null;

    #[ORM\Column(length: 20, nullable: true)]
    public ?PlatformCheck $checkResult = null;

    /** Point de départ du délai avant une nouvelle déclaration. */
    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $rejectedAt = null;

    public function showsBadge(\DateTimeImmutable $now): bool
    {
        return $this->status->showsBadge() && $this->expiresAt > $now;
    }
}

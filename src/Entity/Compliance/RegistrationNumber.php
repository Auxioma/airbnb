<?php

namespace App\Entity\Compliance;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use App\Entity\Catalog\Property;
use App\Entity\TimestampableTrait;
use App\Enum\RegistrationStatus;
use Doctrine\ORM\Mapping as ORM;

/** Numéro donné au logement par sa commune ou son pays. Les anciennes valeurs sont dans audit_logs. */
#[ORM\Entity]
#[ORM\Table(name: 'registration_numbers')]
#[ORM\Index(name: 'registration_numbers_status_idx', columns: ['status', 'declared_at'])]
#[ORM\HasLifecycleCallbacks]
class RegistrationNumber extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Property $property;

    #[ORM\Column(length: 40)]
    public string $number;

    #[ORM\Column(length: 30)]
    public RegistrationStatus $status = RegistrationStatus::Declared;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?User $declaredBy = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $declaredAt;

    /** Date de la décision du modérateur. */
    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $checkedAt = null;

    /** Motif d'un refus, montré à l'hôte. */
    #[ORM\Column(length: 255, nullable: true)]
    public ?string $rejectionReason = null;
}

<?php

namespace App\Entity\Account;

use App\Entity\AbstractEntity;
use App\Entity\TimestampableTrait;
use App\Enum\VerificationStatus;
use Doctrine\ORM\Mapping as ORM;

/** Propriétaire qui publie : soit un particulier, soit une organisation. */
#[ORM\Entity]
#[ORM\Table(name: 'owner_profiles')]
#[ORM\HasLifecycleCallbacks]
class OwnerProfile extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\OneToOne]
    public ?User $user = null;

    #[ORM\OneToOne]
    public ?Organization $organization = null;

    #[ORM\Column(length: 180)]
    public string $publicName;

    /** Adresse de la page publique d'un établissement. Un particulier n'a pas de page. */
    #[ORM\Column(length: 200, unique: true, nullable: true)]
    public ?string $slug = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $description = null;

    #[ORM\Column(length: 30, options: ['default' => VerificationStatus::Unverified])]
    public VerificationStatus $verificationStatus = VerificationStatus::Unverified;

    #[ORM\Column(nullable: true)]
    public ?int $responseTimeMinutes = null;
}

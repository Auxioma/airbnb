<?php

namespace App\Entity\Account;

use App\Entity\AbstractEntity;
use App\Entity\Catalog\MediaAsset;
use App\Entity\TimestampableTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'user_profiles')]
#[ORM\HasLifecycleCallbacks]
class UserProfile extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\OneToOne(inversedBy: 'profile')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public User $user;

    #[ORM\Column(length: 120, nullable: true)]
    public ?string $firstName = null;

    #[ORM\Column(length: 120, nullable: true)]
    public ?string $lastName = null;

    #[ORM\Column(length: 160, nullable: true)]
    public ?string $displayName = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    public ?\DateTimeImmutable $birthDate = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?MediaAsset $profilePhotoMedia = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $bio = null;
}

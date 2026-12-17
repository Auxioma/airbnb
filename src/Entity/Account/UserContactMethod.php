<?php

namespace App\Entity\Account;

use App\Entity\AbstractEntity;
use App\Enum\ContactType;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'user_contact_methods')]
#[ORM\UniqueConstraint(name: 'user_contact_methods_primary', columns: ['user_id', 'type'], options: ['where' => 'is_primary'])]
class UserContactMethod extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public User $user;

    #[ORM\Column(length: 30)]
    public ContactType $type;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $valueEncrypted = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $valueNormalized = null;

    #[ORM\Column(options: ['default' => false])]
    public bool $isVerified = false;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $verifiedAt = null;

    #[ORM\Column(options: ['default' => false])]
    public bool $isPrimary = false;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

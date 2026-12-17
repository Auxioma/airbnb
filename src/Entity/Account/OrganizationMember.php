<?php

namespace App\Entity\Account;

use App\Entity\AbstractEntity;
use App\Enum\OrganizationRole;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'organization_members')]
#[ORM\UniqueConstraint(name: 'organization_members_active', columns: ['organization_id', 'user_id'], options: ['where' => '(revoked_at IS NULL)'])]
class OrganizationMember extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Organization $organization;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public User $user;

    #[ORM\Column(length: 30)]
    public OrganizationRole $role;

    #[ORM\Column(type: 'jsonb', nullable: true)]
    public ?array $permissions = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $joinedAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $revokedAt = null;
}

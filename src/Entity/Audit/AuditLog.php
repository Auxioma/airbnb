<?php

namespace App\Entity\Audit;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/** Trace d'une action sensible. Ne jamais y mettre de mot de passe, de jeton, de carte ou de document d'identité. */
#[ORM\Entity]
#[ORM\Table(name: 'audit_logs')]
#[ORM\Index(name: 'audit_logs_entity_type_entity_created_at_idx', columns: ['entity_type', 'entity_id', 'created_at'])]
#[ORM\Index(name: 'audit_logs_created_at_idx', columns: ['created_at'])]
class AuditLog extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?User $actor = null;

    #[ORM\Column(length: 80)]
    public string $action;

    #[ORM\Column(length: 80)]
    public string $entityType;

    #[ORM\Column(type: 'uuid', nullable: true)]
    public ?Uuid $entityId = null;

    #[ORM\Column(length: 30)]
    public string $outcome;

    #[ORM\Column(type: 'jsonb', nullable: true)]
    public ?array $metadata = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

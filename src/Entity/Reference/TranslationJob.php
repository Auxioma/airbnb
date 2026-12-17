<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use App\Enum\JobStatus;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/** Suivi d'une demande de traduction. Le texte traduit va dans la table de traduction. */
#[ORM\Entity]
#[ORM\Table(name: 'translation_jobs')]
#[ORM\Index(name: 'translation_jobs_entity_type_entity_idx', columns: ['entity_type', 'entity_id'])]
#[ORM\Index(name: 'translation_jobs_status_idx', columns: ['status'])]
class TranslationJob extends AbstractEntity
{
    #[ORM\Column(length: 80)]
    public string $entityType;

    #[ORM\Column(type: 'uuid')]
    public Uuid $entityId;

    #[ORM\Column(length: 35)]
    public string $sourceLocale;

    #[ORM\Column(length: 35)]
    public string $targetLocale;

    #[ORM\Column(length: 30, options: ['default' => JobStatus::Pending])]
    public JobStatus $status = JobStatus::Pending;

    #[ORM\Column(length: 80, nullable: true)]
    public ?string $provider = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $requestedAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $errorMessage = null;
}

<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

/** Chargement d'un référentiel : source, version et résultat. */
#[ORM\Entity]
#[ORM\Table(name: 'reference_imports')]
#[ORM\Index(name: 'reference_imports_reference_imported_at_idx', columns: ['reference', 'imported_at'])]
class ReferenceImport extends AbstractEntity
{
    #[ORM\Column(length: 60)]
    public string $reference;

    #[ORM\Column(length: 120)]
    public string $source;

    #[ORM\Column(length: 60)]
    public string $sourceVersion;

    #[ORM\Column]
    public int $addedCount;

    #[ORM\Column]
    public int $updatedCount;

    #[ORM\Column]
    public int $disabledCount;

    #[ORM\Column(length: 120)]
    public string $method;

    #[ORM\Column(type: 'jsonb', nullable: true)]
    public ?array $errors = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $importedAt;
}

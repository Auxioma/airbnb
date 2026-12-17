<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use App\Enum\MediaStatus;
use Doctrine\ORM\Mapping as ORM;

/** Métadonnées d'un fichier. Le fichier est dans le stockage de médias. */
#[ORM\Entity]
#[ORM\Table(name: 'media_assets')]
#[ORM\UniqueConstraint(name: 'media_assets_key', columns: ['storage_provider', 'storage_key'])]
class MediaAsset extends AbstractEntity
{
    #[ORM\Column(length: 40)]
    public string $storageProvider;

    #[ORM\Column(type: 'text')]
    public string $storageKey;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $originalFilename = null;

    #[ORM\Column(length: 120)]
    public string $mimeType;

    #[ORM\Column(type: 'bigint')]
    public int $fileSize;

    #[ORM\Column(nullable: true)]
    public ?int $width = null;

    #[ORM\Column(nullable: true)]
    public ?int $height = null;

    #[ORM\Column(length: 128, nullable: true)]
    public ?string $checksum = null;

    #[ORM\Column(length: 30, options: ['default' => MediaStatus::Pending])]
    public MediaStatus $status = MediaStatus::Pending;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?User $createdBy = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

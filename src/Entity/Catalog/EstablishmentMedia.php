<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

/** Photo d'un établissement. La première, selon sortOrder, est la photo principale. */
#[ORM\Entity]
#[ORM\Table(name: 'establishment_media')]
#[ORM\UniqueConstraint(name: 'establishment_media_unique', columns: ['establishment_id', 'media_asset_id'])]
class EstablishmentMedia extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'photos')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Establishment $establishment;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public MediaAsset $mediaAsset;

    #[ORM\Column]
    public int $sortOrder = 0;
}

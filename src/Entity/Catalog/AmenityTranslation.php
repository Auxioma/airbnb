<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'amenity_translations')]
#[ORM\UniqueConstraint(name: 'amenity_translations_locale', columns: ['amenity_id', 'locale'])]
class AmenityTranslation extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Amenity $amenity;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(length: 120)]
    public string $name;
}

<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'property_type_translations')]
#[ORM\UniqueConstraint(name: 'property_type_translations_locale', columns: ['property_type_id', 'locale'])]
class PropertyTypeTranslation extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public PropertyType $propertyType;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(length: 120)]
    public string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $description = null;
}

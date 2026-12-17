<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'city_translations')]
#[ORM\UniqueConstraint(name: 'city_translations_locale', columns: ['city_id', 'locale'])]
class CityTranslation extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public City $city;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(length: 180)]
    public string $name;

    #[ORM\Column(length: 200, nullable: true)]
    public ?string $slug = null;
}

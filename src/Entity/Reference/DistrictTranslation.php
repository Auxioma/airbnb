<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'district_translations')]
#[ORM\UniqueConstraint(name: 'district_translations_locale', columns: ['district_id', 'locale'])]
class DistrictTranslation extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public District $district;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(length: 180)]
    public string $name;

    #[ORM\Column(length: 200, nullable: true)]
    public ?string $slug = null;
}

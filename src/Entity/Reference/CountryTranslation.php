<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'country_translations')]
#[ORM\UniqueConstraint(name: 'country_translations_locale', columns: ['country_id', 'locale'])]
class CountryTranslation extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Country $country;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(length: 150)]
    public string $name;

    #[ORM\Column(length: 200, nullable: true)]
    public ?string $officialName = null;
}

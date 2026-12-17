<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use App\Enum\TextDirection;
use Doctrine\ORM\Mapping as ORM;

/** Langue de contenu ou d'interface, identifiée par un tag BCP 47. */
#[ORM\Entity]
#[ORM\Table(name: 'locales')]
#[ORM\UniqueConstraint(name: 'locales_one_default', columns: ['is_default'], options: ['where' => 'is_default'])]
class Locale extends AbstractEntity
{
    #[ORM\Column(length: 35, unique: true)]
    public string $code;

    #[ORM\Column(length: 8)]
    public string $languageCode;

    #[ORM\Column(length: 8, nullable: true)]
    public ?string $regionCode = null;

    #[ORM\Column(length: 8, nullable: true)]
    public ?string $scriptCode = null;

    #[ORM\Column(length: 100)]
    public string $nativeName;

    #[ORM\Column(length: 100, nullable: true)]
    public ?string $englishName = null;

    #[ORM\Column(length: 30, options: ['default' => TextDirection::Ltr])]
    public TextDirection $textDirection = TextDirection::Ltr;

    #[ORM\Column(options: ['default' => true])]
    public bool $isActive = true;

    #[ORM\Column(options: ['default' => false])]
    public bool $isDefault = false;
}

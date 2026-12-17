<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'currency_translations')]
#[ORM\UniqueConstraint(name: 'currency_translations_locale', columns: ['currency_id', 'locale'])]
class CurrencyTranslation extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Currency $currency;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(length: 100)]
    public string $displayName;

    #[ORM\Column(length: 12, nullable: true)]
    public ?string $displaySymbol = null;
}

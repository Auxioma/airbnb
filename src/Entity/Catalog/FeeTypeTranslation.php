<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'fee_type_translations')]
#[ORM\UniqueConstraint(name: 'fee_type_translations_locale', columns: ['fee_type_id', 'locale'])]
class FeeTypeTranslation extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public FeeType $feeType;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(length: 120)]
    public string $name;
}

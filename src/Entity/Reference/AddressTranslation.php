<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'address_translations')]
#[ORM\UniqueConstraint(name: 'address_translations_locale', columns: ['address_id', 'locale'])]
class AddressTranslation extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Address $address;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(type: 'text')]
    public string $formattedAddress;
}

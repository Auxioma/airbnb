<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

/** Division administrative. Le sens de "level" dépend du pays. */
#[ORM\Entity]
#[ORM\Table(name: 'subdivisions')]
#[ORM\UniqueConstraint(name: 'subdivisions_code', columns: ['country_id', 'code'])]
class Subdivision extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Country $country;

    #[ORM\ManyToOne]
    public ?Subdivision $parent = null;

    #[ORM\Column(length: 32, nullable: true)]
    public ?string $code = null;

    #[ORM\Column(type: 'smallint')]
    public int $level;

    #[ORM\Column(length: 150)]
    public string $name;

    #[ORM\Column(options: ['default' => true])]
    public bool $isActive = true;
}

<?php

namespace App\Entity\Reference;

use App\Entity\AbstractEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Devise ISO 4217. "minorUnit" est le nombre de décimales (0 pour JPY, 3 pour KWD). */
#[ORM\Entity]
#[ORM\Table(name: 'currencies')]
#[ORM\UniqueConstraint(name: 'currencies_one_default', columns: ['is_default'], options: ['where' => 'is_default'])]
class Currency extends AbstractEntity
{
    #[ORM\Column(length: 3, unique: true, options: ['fixed' => true])]
    public string $code;

    #[ORM\Column(length: 3, nullable: true, options: ['fixed' => true])]
    public ?string $numericCode = null;

    #[ORM\Column(length: 100)]
    public string $name;

    #[ORM\Column(length: 12, nullable: true)]
    public ?string $symbol = null;

    #[ORM\Column(type: 'smallint')]
    public int $minorUnit;

    #[ORM\Column(options: ['default' => true])]
    public bool $isActive = true;

    #[ORM\Column(options: ['default' => false])]
    public bool $isDefault = false;

    /** @var Collection<string, CurrencyTranslation> indexée par langue */
    #[ORM\OneToMany(targetEntity: CurrencyTranslation::class, mappedBy: 'currency', cascade: ['persist'], indexBy: 'locale')]
    public private(set) Collection $translations;

    public function __construct()
    {
        parent::__construct();
        $this->translations = new ArrayCollection();
    }
}

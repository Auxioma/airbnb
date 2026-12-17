<?php

namespace App\Entity\Account;

use App\Entity\AbstractEntity;
use App\Entity\Reference\Currency;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'user_currency_preferences')]
#[ORM\UniqueConstraint(name: 'user_currency_preferences_unique', columns: ['user_id', 'currency_id'])]
#[ORM\UniqueConstraint(name: 'user_currency_preferences_primary', columns: ['user_id'], options: ['where' => 'is_primary'])]
class UserCurrencyPreference extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Currency $currency;

    #[ORM\Column(options: ['default' => true])]
    public bool $isPrimary = true;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

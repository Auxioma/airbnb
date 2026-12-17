<?php

namespace App\Entity\Account;

use App\Entity\AbstractEntity;
use App\Entity\Reference\Locale;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'user_locale_preferences')]
#[ORM\UniqueConstraint(name: 'user_locale_preferences_unique', columns: ['user_id', 'locale_id'])]
#[ORM\UniqueConstraint(name: 'user_locale_preferences_primary', columns: ['user_id'], options: ['where' => 'is_primary'])]
class UserLocalePreference extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Locale $locale;

    #[ORM\Column(options: ['default' => false])]
    public bool $isPrimary = false;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

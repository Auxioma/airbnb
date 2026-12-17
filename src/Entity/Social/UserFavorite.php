<?php

namespace App\Entity\Social;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use App\Entity\Catalog\Listing;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'user_favorites')]
#[ORM\UniqueConstraint(name: 'user_favorites_unique', columns: ['user_id', 'listing_id'])]
class UserFavorite extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Listing $listing;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

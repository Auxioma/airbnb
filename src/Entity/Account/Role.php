<?php

namespace App\Entity\Account;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

/** Rôle de la plateforme. L'accès à une annonce ou à une réservation vérifie aussi son propriétaire. */
#[ORM\Entity]
#[ORM\Table(name: 'roles')]
class Role extends AbstractEntity
{
    /** Ce rôle donne ROLE_HOTE. */
    public const HOST = 'owner';

    #[ORM\Column(length: 40, unique: true)]
    public string $code;

    #[ORM\Column(length: 120)]
    public string $name;
}

<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\MappedSuperclass]
abstract class AbstractEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    public protected(set) Uuid $id;

    public function __construct()
    {
        $this->id = Uuid::v7();
    }
}

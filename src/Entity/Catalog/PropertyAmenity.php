<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'property_amenities')]
#[ORM\UniqueConstraint(name: 'property_amenities_unique', columns: ['property_id', 'amenity_id'])]
class PropertyAmenity extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Property $property;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Amenity $amenity;
}

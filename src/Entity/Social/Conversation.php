<?php

namespace App\Entity\Social;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use App\Entity\Booking\Booking;
use App\Entity\Catalog\Listing;
use App\Entity\TimestampableTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'conversations')]
#[ORM\UniqueConstraint(name: 'conversations_listing_guest', columns: ['listing_id', 'guest_user_id'])]
#[ORM\HasLifecycleCallbacks]
class Conversation extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Listing $listing = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Booking $booking = null;

    /** Les autres participants gèrent l'annonce. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public User $guestUser;
}

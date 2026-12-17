<?php

namespace App\Entity\Booking;

use App\Entity\AbstractEntity;
use App\Entity\Account\OwnerProfile;
use App\Entity\Account\User;
use App\Entity\Catalog\Listing;
use App\Entity\Reference\Currency;
use App\Entity\TimestampableTrait;
use App\Enum\BookingMode;
use App\Enum\BookingStatus;
use Doctrine\ORM\Mapping as ORM;

/** Séjour sur [checkinDate, checkoutDate). Les montants acceptés ne suivent pas le prix de l'annonce. */
#[ORM\Entity]
#[ORM\Table(name: 'bookings')]
#[ORM\Index(name: 'bookings_listing_checkin_date_checkout_date_idx', columns: ['listing_id', 'checkin_date', 'checkout_date'])]
#[ORM\Index(name: 'bookings_status_owner_response_due_at_idx', columns: ['status', 'owner_response_due_at'])]
#[ORM\Index(name: 'bookings_status_payment_due_at_idx', columns: ['status', 'payment_due_at'])]
#[ORM\HasLifecycleCallbacks]
class Booking extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\Column(length: 40, unique: true)]
    public string $publicReference;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Listing $listing;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public OwnerProfile $ownerProfile;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public User $guestUser;

    #[ORM\Column(length: 30, options: ['default' => BookingStatus::Draft])]
    public BookingStatus $status = BookingStatus::Draft;

    #[ORM\Column(length: 30)]
    public BookingMode $bookingMode;

    #[ORM\Column(type: 'date_immutable')]
    public \DateTimeImmutable $checkinDate;

    #[ORM\Column(type: 'date_immutable')]
    public \DateTimeImmutable $checkoutDate;

    #[ORM\Column(type: 'smallint')]
    public int $guestCount;

    #[ORM\Column(length: 64)]
    public string $listingTimezone;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Currency $currency;

    #[ORM\Column(type: 'bigint')]
    public int $subtotalMinor;

    #[ORM\Column(type: 'bigint', options: ['default' => 0])]
    public int $feesTotalMinor = 0;

    #[ORM\Column(type: 'bigint', options: ['default' => 0])]
    public int $taxTotalMinor = 0;

    #[ORM\Column(type: 'bigint', nullable: true)]
    public ?int $depositMinor = null;

    #[ORM\Column(type: 'bigint')]
    public int $totalMinor;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $ownerResponseDueAt = null;

    /** Les dates sont libérées si le voyageur n'a pas payé à cette heure. */
    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $paymentDueAt = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $requestedAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $acceptedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $confirmedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $completedAt = null;
}

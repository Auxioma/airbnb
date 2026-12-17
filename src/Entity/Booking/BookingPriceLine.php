<?php

namespace App\Entity\Booking;

use App\Entity\AbstractEntity;
use App\Entity\Reference\Currency;
use App\Enum\PriceLineType;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'booking_price_lines')]
class BookingPriceLine extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Booking $booking;

    #[ORM\Column(length: 30)]
    public PriceLineType $lineType;

    #[ORM\Column(length: 255)]
    public string $label;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
    public string $quantity;

    #[ORM\Column(type: 'bigint')]
    public int $unitAmountMinor;

    #[ORM\Column(type: 'bigint')]
    public int $totalAmountMinor;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Currency $currency;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    public ?\DateTimeImmutable $periodStart = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    public ?\DateTimeImmutable $periodEnd = null;

    #[ORM\Column(type: 'decimal', precision: 8, scale: 5, nullable: true)]
    public ?string $taxRate = null;

    #[ORM\Column(options: ['default' => 0])]
    public int $sortOrder = 0;
}

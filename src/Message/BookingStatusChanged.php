<?php

namespace App\Message;

use App\Enum\BookingStatus;

final readonly class BookingStatusChanged
{
    public function __construct(
        public string $bookingId,
        public BookingStatus $status,
    ) {
    }
}

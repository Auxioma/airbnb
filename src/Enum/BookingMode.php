<?php

namespace App\Enum;

enum BookingMode: string
{
    case Request = 'request';
    case Instant = 'instant';
    case Contact = 'contact';
}

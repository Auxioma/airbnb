<?php

namespace App\Enum;

enum PaymentPurpose: string
{
    case Subscription = 'subscription';
    case Booking = 'booking';
    case Other = 'other';
}

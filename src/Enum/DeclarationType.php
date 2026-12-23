<?php

namespace App\Enum;

enum DeclarationType: string
{
    /** Aucune unité n'est proposée sur Airbnb ni sur Booking.com. */
    case NotOnMajorPlatforms = 'not_on_major_platforms';
}

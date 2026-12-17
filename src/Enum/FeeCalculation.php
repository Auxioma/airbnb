<?php

namespace App\Enum;

enum FeeCalculation: string
{
    case Fixed = 'fixed';
    case PerNight = 'per_night';
    case PerGuest = 'per_guest';
    case Percentage = 'percentage';
}

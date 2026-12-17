<?php

namespace App\Enum;

enum PricePeriod: string
{
    case Night = 'night';
    case Week = 'week';
    case Month = 'month';
    case Year = 'year';
    case Total = 'total';
}

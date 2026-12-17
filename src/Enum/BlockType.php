<?php

namespace App\Enum;

enum BlockType: string
{
    case OwnerBlock = 'owner_block';
    case Maintenance = 'maintenance';
    case Unavailable = 'unavailable';
    case Booking = 'booking';
    case Hold = 'hold';
}

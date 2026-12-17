<?php

namespace App\Enum;

enum BookingStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case AwaitingOwner = 'awaiting_owner';
    case Accepted = 'accepted';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case CancelledByGuest = 'cancelled_by_guest';
    case CancelledByOwner = 'cancelled_by_owner';
    case Completed = 'completed';
    case Disputed = 'disputed';
}

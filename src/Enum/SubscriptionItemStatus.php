<?php

namespace App\Enum;

enum SubscriptionItemStatus: string
{
    case Active = 'active';
    case Ended = 'ended';
}

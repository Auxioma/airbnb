<?php

namespace App\Enum;

enum SubscriptionNoticeType: string
{
    case Renewal = 'renewal';
    case PastDue = 'past_due';
    case Suspended = 'suspended';
    case Ended = 'ended';
}

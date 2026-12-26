<?php

namespace App\Message;

use App\Enum\SubscriptionNoticeType;

final readonly class SubscriptionNotice
{
    public function __construct(public string $subscriptionId, public SubscriptionNoticeType $type)
    {
    }
}

<?php

namespace App\Message;

final readonly class MessagePosted
{
    public function __construct(public string $messageId)
    {
    }
}

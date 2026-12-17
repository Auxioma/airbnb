<?php

namespace App\Enum;

enum MessageType: string
{
    case Text = 'text';
    case System = 'system';
}

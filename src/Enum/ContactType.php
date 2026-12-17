<?php

namespace App\Enum;

enum ContactType: string
{
    case Email = 'email';
    case Phone = 'phone';
    case Other = 'other';
}

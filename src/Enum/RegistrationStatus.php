<?php

namespace App\Enum;

enum RegistrationStatus: string
{
    case Declared = 'declared';
    case Verified = 'verified';
    case Rejected = 'rejected';
}

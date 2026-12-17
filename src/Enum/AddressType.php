<?php

namespace App\Enum;

enum AddressType: string
{
    case Billing = 'billing';
    case Residence = 'residence';
    case Correspondence = 'correspondence';
}

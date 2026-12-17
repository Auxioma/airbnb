<?php

namespace App\Enum;

enum OrganizationType: string
{
    case Agency = 'agency';
    case Company = 'company';
    case OwnerBusiness = 'owner_business';
    case Other = 'other';
}

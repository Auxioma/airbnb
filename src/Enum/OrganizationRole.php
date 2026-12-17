<?php

namespace App\Enum;

enum OrganizationRole: string
{
    case Admin = 'admin';
    case Manager = 'manager';
    case Agent = 'agent';
    case Accountant = 'accountant';
}

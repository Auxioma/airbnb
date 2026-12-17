<?php

namespace App\Enum;

enum PriceLineType: string
{
    case Nightly = 'nightly';
    case Fee = 'fee';
    case Tax = 'tax';
    case Discount = 'discount';
}

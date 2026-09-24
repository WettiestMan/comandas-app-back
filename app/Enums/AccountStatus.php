<?php

namespace App\Enums;

enum AccountStatus: string
{
    case Open = 'OPEN';
    case PartiallyPaid = 'PARTIALLY_PAID';
    case Paid = 'PAID';
    case Cancelled = 'CANCELLED';
}

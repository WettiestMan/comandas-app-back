<?php

namespace App\Enums;

enum PurchaseStatus: string
{
    case Draft = 'DRAFT';
    case Ordered = 'ORDERED';
    case Received = 'RECEIVED';
    case Cancelled = 'CANCELLED';
}

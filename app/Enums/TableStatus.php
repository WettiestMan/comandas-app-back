<?php

namespace App\Enums;

enum TableStatus: string
{
    case Available = 'AVAILABLE';
    case Occupied = 'OCCUPIED';
    case PaymentPending = 'PAYMENT_PENDING';
    case OutOfService = 'OUT_OF_SERVICE';
}

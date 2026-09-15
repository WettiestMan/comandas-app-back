<?php

namespace App\Enums;

enum PaymentMethodCode: string
{
    case Cash = 'CASH';
    case Card = 'CARD';
    case Transfer = 'TRANSFER';
    case Other = 'OTHER';
}

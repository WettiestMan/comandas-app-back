<?php

namespace App\Enums;

enum WasteReason: string
{
    case Expired = 'EXPIRED';
    case Damaged = 'DAMAGED';
    case Preparation = 'PREPARATION';
    case Other = 'OTHER';
}

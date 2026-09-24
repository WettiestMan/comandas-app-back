<?php

namespace App\Enums;

enum InventoryMovementType: string
{
    case In = 'IN';
    case Out = 'OUT';
    case Adjustment = 'ADJUSTMENT';
    case Waste = 'WASTE';
}

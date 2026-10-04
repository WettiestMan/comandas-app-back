<?php

namespace App\Enums;

enum InventoryReceiptOrigin: string
{
    case Purchase = 'PURCHASE';
    case Replenishment = 'REPLENISHMENT';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'Compra',
            self::Replenishment => 'Reposición de proveedor',
        };
    }
}

<?php

namespace App\Enums;

enum InventoryMovementReason: string
{
    case Consumption = 'CONSUMPTION';
    case Waste = 'WASTE';
    case WasteDocumented = 'WASTE_DOCUMENTED';
    case Reversal = 'REVERSAL';
    case Adjustment = 'ADJUSTMENT';
    case Receipt = 'RECEIPT';
    case Initial = 'INITIAL';
    case Out = 'OUT';

    public function label(): string
    {
        return match ($this) {
            self::Consumption => 'Consumo de preparación',
            self::Waste => 'Merma',
            self::WasteDocumented => 'Pérdida de preparación',
            self::Reversal => 'Reverso',
            self::Adjustment => 'Ajuste',
            self::Receipt => 'Ingreso',
            self::Initial => 'Saldo inicial',
            self::Out => 'Salida',
        };
    }
}

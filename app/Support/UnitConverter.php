<?php

namespace App\Support;

use App\Exceptions\BusinessConflictException;
use App\Models\Unit;

final class UnitConverter
{
    public static function convert(float $quantity, Unit $from, Unit $to): float
    {
        if ((int) $from->id === (int) $to->id) {
            return self::qty($quantity);
        }

        if ($from->type !== $to->type) {
            throw new BusinessConflictException(
                "No hay conversión entre {$from->abbreviation} y {$to->abbreviation}.",
            );
        }

        $fromBase = self::canonical($from);
        $toBase = self::canonical($to);
        if ($fromBase['base_id'] !== $toBase['base_id']) {
            throw new BusinessConflictException(
                "Falta una conversión configurada entre {$from->abbreviation} y {$to->abbreviation}.",
            );
        }
        if ($toBase['factor'] == 0.0) {
            throw new BusinessConflictException("La conversión de {$to->abbreviation} no es válida.");
        }

        return self::qty($quantity * $fromBase['factor'] / $toBase['factor']);
    }

    /**
     * @return array{base_id: int, factor: float}
     */
    private static function canonical(Unit $unit): array
    {
        $factor = (float) ($unit->conversion_factor ?: 1);
        if ($factor <= 0) {
            throw new BusinessConflictException("La conversión de {$unit->abbreviation} no es válida.");
        }

        if ($unit->base_unit_id) {
            return [
                'base_id' => (int) $unit->base_unit_id,
                'factor' => $factor,
            ];
        }

        return [
            'base_id' => (int) $unit->id,
            'factor' => 1.0,
        ];
    }

    public static function qty(float $quantity): float
    {
        return round($quantity, 4);
    }
}

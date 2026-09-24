<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class CorrelativeCode
{
    public static function next(string $prefix, string $table, string $column = 'code', int $pad = 3): string
    {
        $pattern = '/^'.preg_quote($prefix, '/').'-(\d+)$/i';
        $max = 0;

        foreach (DB::table($table)->where($column, 'like', $prefix.'-%')->pluck($column) as $code) {
            if (is_string($code) && preg_match($pattern, $code, $matches)) {
                $max = max($max, (int) $matches[1]);
            }
        }

        do {
            $max++;
            $candidate = $prefix.'-'.str_pad((string) $max, $pad, '0', STR_PAD_LEFT);
        } while (DB::table($table)->where($column, $candidate)->exists());

        return $candidate;
    }

    public static function nextSku(string $category): string
    {
        return self::next(self::skuPrefix($category), 'products', 'sku');
    }

    public static function skuPrefix(string $category): string
    {
        return match ($category) {
            'Platos Fuertes / Fondos' => 'PLT',
            'Entradas y Piques' => 'ENT',
            'Bebidas y Coctelería' => 'BEB',
            'Postres' => 'POS',
            default => 'SKU',
        };
    }

    public static function nextReason(string $kind): string
    {
        if ($kind === 'waste') {
            return self::next('MER', 'waste_reasons');
        }

        return self::next('CAN', 'cancellation_reasons');
    }
}

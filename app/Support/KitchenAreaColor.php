<?php

namespace App\Support;

final class KitchenAreaColor
{
    public static function toContract(?string $color, ?string $slug = null): string
    {
        $named = strtolower((string) $color);
        if (in_array($named, SettingsCatalog::KITCHEN_AREA_COLORS, true)) {
            return $named;
        }

        return match ($slug) {
            'cocina-caliente', 'hot' => 'red',
            'cocina-fria', 'cold' => 'blue',
            'barra', 'bar' => 'green',
            default => 'red',
        };
    }
}

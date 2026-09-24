<?php

namespace App\Support;

final class SettingsCatalog
{
    public const KITCHEN_AREA_COLORS = ['red', 'blue', 'green', 'orange', 'purple', 'amber'];

    public const ORDER_STATUS_COLORS = ['blue', 'orange', 'green', 'slate', 'red', 'purple'];

    public const WAREHOUSE_TYPES = ['GENERAL', 'COCINA', 'BAR'];

    public const SUPPLY_UNITS = ['kg', 'L', 'und'];

    public const DISH_CATEGORIES = [
        'Platos Fuertes / Fondos',
        'Entradas y Piques',
        'Bebidas y Coctelería',
        'Postres',
    ];

    public const DISH_MODIFIERS = [
        'Término de Cocción',
        'Acompañamiento Extra',
        'Restricciones de Ingredientes',
        'Nivel de Picante',
    ];

    public const DISH_ALLERGENS = [
        'Wheat Gluten',
        'Shell Mariscos',
        'Fish Pescado',
        'Milk Lácteos',
        'Egg Huevo',
        'Nut Maní / Frutos Secos',
        'Bean Soya',
    ];

    public const SUPPLY_CATEGORIES = [
        'Carnes y Aves',
        'Abarrotes y Condimentos',
        'Verduras y Hortalizas',
        'Pescados y Mariscos',
        'Lácteos y Huevos',
        'Licores y Bebidas',
    ];

    public const REASON_KINDS = ['cancellation', 'waste'];

    public const WEEKDAY_LABELS = [
        0 => 'Domingo',
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
    ];
}

<?php

namespace App\Http\Requests\Inventory;

use App\Models\Restaurant;
use Closure;

final class InventoryMovementDateRules
{
    /**
     * @return list<string|Closure>
     */
    public static function occurredOn(): array
    {
        return [
            'required',
            'date_format:Y-m-d',
            function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || $value !== self::businessToday()) {
                    $fail('Por ahora solo se pueden registrar movimientos con la fecha de hoy.');
                }
            },
        ];
    }

    public static function businessToday(): string
    {
        $timezone = Restaurant::query()->value('timezone') ?: 'America/Lima';

        return now($timezone)->toDateString();
    }
}

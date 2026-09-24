<?php

namespace App\Support;

class Money
{
    public static function round(float|int|string $value): float
    {
        return round((float) $value, 2);
    }

    public static function add(float|int|string ...$values): float
    {
        $sum = 0.0;
        foreach ($values as $value) {
            $sum += (float) $value;
        }

        return self::round($sum);
    }

    public static function subtract(float|int|string $left, float|int|string $right): float
    {
        return self::round((float) $left - (float) $right);
    }
}

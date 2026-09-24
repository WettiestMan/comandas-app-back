<?php

namespace App\Support;

use Carbon\CarbonInterface;

class ApiDate
{
    public static function iso(?CarbonInterface $date): ?string
    {
        if ($date === null) {
            return null;
        }

        return $date->copy()->timezone('America/Lima')->toIso8601String();
    }
}

<?php

namespace App\Enums;

enum ModifierSelectionType: string
{
    case Single = 'SINGLE';
    case Multiple = 'MULTIPLE';

    public function toContract(): string
    {
        return match ($this) {
            self::Single => 'single',
            self::Multiple => 'multiple',
        };
    }
}

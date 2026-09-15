<?php

namespace App\Support;

final class SettingsReasonId
{
    public static function encode(string $kind, int|string $id): string
    {
        return $kind === 'waste' ? 'w-'.$id : (string) $id;
    }

    /**
     * @return array{kind: string, id: int}
     */
    public static function decode(string $value): array
    {
        if (str_starts_with($value, 'w-')) {
            return ['kind' => 'waste', 'id' => (int) substr($value, 2)];
        }

        if (str_starts_with($value, 'c-')) {
            return ['kind' => 'cancellation', 'id' => (int) substr($value, 2)];
        }

        return ['kind' => 'cancellation', 'id' => (int) $value];
    }
}

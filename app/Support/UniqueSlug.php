<?php

namespace App\Support;

use Illuminate\Support\Str;

final class UniqueSlug
{
    /**
     * @param  callable(string): bool  $exists
     */
    public static function make(string $source, callable $exists, string $fallback = 'item'): string
    {
        $base = Str::slug($source) ?: $fallback;
        $candidate = $base;
        $suffix = 2;

        while ($exists($candidate)) {
            $candidate = $base.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * @param  callable(string): bool  $exists
     */
    public static function copy(string $source, callable $exists): string
    {
        $base = (Str::slug($source) ?: 'item').'-copia';
        $candidate = $base;
        $suffix = 2;

        while ($exists($candidate)) {
            $candidate = $base.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }
}
